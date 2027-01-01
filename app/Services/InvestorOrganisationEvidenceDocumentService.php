<?php

namespace App\Services;

use App\Contracts\EvidenceMalwareScanner;
use App\Contracts\EvidenceMalwareScanResult;
use App\Models\InvestorOrganisationAccount;
use App\Models\InvestorOrganisationEvidence;
use App\Models\InvestorOrganisationEvidenceDocument;
use App\Models\InvestorOrganisationEvidenceDocumentAccessLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class InvestorOrganisationEvidenceDocumentService
{
    private const MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

    public function workspace(User $actor): array
    {
        $organisationIds = InvestorOrganisationAccount::query()
            ->where('status','approved')
            ->whereHas('memberships',fn ($q) => $q->where('user_id',$actor->id)->where('status','approved'))
            ->pluck('id');

        return [
            'documents' => InvestorOrganisationEvidenceDocument::with([
                'organisation:id,uuid,organisation_code,legal_name',
                'evidence:id,uuid,evidence_type,description,status',
                'uploader:id,name',
                'reviewer:id,name',
            ])->whereIn('organisation_account_id',$organisationIds)->latest()->limit(250)->get(),
            'evidence' => InvestorOrganisationEvidence::with('organisation:id,uuid,organisation_code,legal_name')
                ->whereIn('organisation_account_id',$organisationIds)->whereIn('status',['in_review','accepted'])->latest()->limit(200)
                ->get(['id','uuid','organisation_account_id','evidence_type','description','status']),
            'accessHistory' => $actor->can('investor.organisations.manage.own')
                ? InvestorOrganisationEvidenceDocumentAccessLog::with(['document:id,uuid,original_filename,organisation_account_id','actor:id,name'])
                    ->whereHas('document',fn($q)=>$q->whereIn('organisation_account_id',$organisationIds))
                    ->latest('created_at')->limit(500)->get() : [],
            'pendingReviews' => $actor->can('investor.organisations.evidence.documents.review')
                ? InvestorOrganisationEvidenceDocument::with(['organisation:id,uuid,organisation_code,legal_name','evidence:id,description,evidence_type','uploader:id,name'])
                    ->whereIn('scan_status',['pending','review_required'])->latest()->limit(100)->get() : [],
        ];
    }

    public function upload(string $evidenceUuid, UploadedFile $file, User $actor, Request $request): InvestorOrganisationEvidenceDocument
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.manage.own'),403);
        $mime=$file->getMimeType();
        abort_unless(in_array($mime,self::MIME_TYPES,true),422,'Only PDF, JPEG and PNG evidence files are accepted.');
        abort_unless($file->isValid(),422,'The uploaded file is invalid.');

        $evidence=InvestorOrganisationEvidence::with(['organisation','retentionRecord'])->where('uuid',$evidenceUuid)->firstOrFail();
        $this->assertAdministrator($evidence->organisation,$actor);
        abort_unless(! $evidence->retentionRecord || $evidence->retentionRecord->lifecycle_status==='retained',409,'Evidence under archive or disposal governance cannot receive new documents.');
        abort_unless(in_array($evidence->status,['in_review','accepted'],true),409,'Documents can only be attached to evidence under review or accepted evidence.');
        $disk=config('filesystems.evidence_disk','evidence_private');
        $extension=strtolower($file->guessExtension() ?: 'bin');
        $filename=(string) Str::uuid().'.'.$extension;
        $directory='organisation-evidence/'.$evidence->organisation->uuid.'/'.$evidence->uuid;
        $path=$file->storeAs($directory,$filename,$disk);
        abort_unless(is_string($path) && $path!=='',500,'Private evidence storage failed.');

        try {
            $document = DB::transaction(function () use ($evidence,$file,$actor,$request,$disk,$path,$mime,$extension): InvestorOrganisationEvidenceDocument {
                $locked=InvestorOrganisationEvidence::whereKey($evidence->id)->lockForUpdate()->firstOrFail();
                $version=(int) InvestorOrganisationEvidenceDocument::where('organisation_evidence_id',$locked->id)->max('version')+1;
                $original=basename(str_replace('\\','/',$file->getClientOriginalName()));
                $original=preg_replace('/[\x00-\x1F\x7F]/u','',$original) ?: 'evidence-document';
                $original=Str::limit($original,255,'');
                $document=InvestorOrganisationEvidenceDocument::create([
                    'uuid'=>(string) Str::uuid(),'organisation_account_id'=>$locked->organisation_account_id,
                    'organisation_evidence_id'=>$locked->id,'version'=>$version,
                    'storage_disk'=>$disk,'storage_path'=>$path,'original_filename'=>$original,
                    'detected_mime'=>$mime,'extension'=>$extension,'size_bytes'=>$file->getSize(),
                    'content_sha256'=>hash_file('sha256',$file->getRealPath()),
                    'scan_status'=>'pending','document_status'=>'quarantined','uploaded_by'=>$actor->id,
                ]);
                $this->log($document,$actor,$request,'upload');
                app(GovernanceAudit::class)->record($request,$actor->id,null,'investor.organisation.evidence.document.uploaded','Private evidence document uploaded into quarantine.',null,[
                    'document_uuid'=>$document->uuid,'evidence_uuid'=>$locked->uuid,'version'=>$version,'sha256'=>$document->content_sha256,
                ]);
                return $document;
            });
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($path);
            throw $exception;
        }

        $this->runAutomatedScan($document, $actor, $request);

        return $document->refresh();
    }

    public function review(string $uuid,string $decision,string $scanMethod,?string $scanReference,string $note,User $actor,Request $request): void
    {
        abort_unless($actor->status==='active' && $actor->can('investor.organisations.evidence.documents.review'),403);
        abort_unless(in_array($decision,['clean','infected','review_required'],true),422);
        if ($decision==='clean') {
            abort_unless(filled($scanMethod) && filled($scanReference),422,'A scan method and external scan/report reference are required before release.');
        }
        DB::transaction(function () use ($uuid,$decision,$scanMethod,$scanReference,$note,$actor,$request): void {
            $document=InvestorOrganisationEvidenceDocument::with('organisation')->where('uuid',$uuid)->lockForUpdate()->firstOrFail();
            if ($decision==='clean') abort_unless($document->malware_scan_status==='clean',409,'A configured malware scanner must report clean before independent release review.');
            abort_unless(in_array($document->scan_status,['pending','review_required'],true) && $document->uploaded_by!==$actor->id,409);
            abort_unless(! $document->organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->exists(),403);
            $document->forceFill([
                'scan_status'=>$decision,'document_status'=>$decision==='clean'?'available':'quarantined',
                'scan_method'=>$decision==='clean'?trim($scanMethod):null,
                'scan_reference'=>$decision==='clean'?trim((string)$scanReference):null,
                'reviewed_by'=>$actor->id,'reviewed_at'=>now(),'review_note'=>trim($note),
            ])->save();
            $this->log($document,$actor,$request,'scan_review_'.$decision);
            app(GovernanceAudit::class)->record($request,$actor->id,$document->uploaded_by,'investor.organisation.evidence.document.'.$decision,'Evidence document quarantine review recorded.',null,[
                'document_uuid'=>$document->uuid,'scan_method'=>$document->scan_method,'scan_reference'=>$document->scan_reference,'note'=>trim($note),
            ]);
        });
    }

    public function download(string $uuid,User $actor,Request $request): StreamedResponse
    {
        abort_unless($actor->status==='active',403);
        $document=InvestorOrganisationEvidenceDocument::with(['evidence.retentionRecord'])->where('uuid',$uuid)->firstOrFail();
        abort_unless($document->organisation()->where('status','approved')->whereHas('memberships',fn($q)=>$q->where('user_id',$actor->id)->where('status','approved'))->exists(),404);
        abort_unless($document->scan_status==='clean' && $document->document_status==='available',423,'This document remains quarantined pending an external malware scan review.');
        abort_unless($document->evidence && $document->evidence->status==='accepted',423,'The associated evidence has not been accepted.');
        $retention=$document->evidence->retentionRecord;
        abort_unless(! $retention || ! in_array($retention->lifecycle_status,['archived','disposal_requested','disposal_authorised','disposed'],true),423,'Document access is suspended for archived evidence and during or after governed disposal.');
        abort_unless(Storage::disk($document->storage_disk)->exists($document->storage_path),404);
        $this->log($document,$actor,$request,'download');
        app(GovernanceAudit::class)->record($request,$actor->id,$document->uploaded_by,'investor.organisation.evidence.document.downloaded','Private evidence document downloaded by an approved organisation member.',null,['document_uuid'=>$document->uuid,'evidence_uuid'=>$document->evidence->uuid]);
        return Storage::disk($document->storage_disk)->download($document->storage_path,$document->original_filename,[
            'Content-Type'=>$document->detected_mime,
            'X-Content-Type-Options'=>'nosniff',
            'Cache-Control'=>'private, no-store, max-age=0',
            'Content-Disposition'=>'attachment; filename="'.addslashes($document->original_filename).'"',
        ]);
    }


    private function runAutomatedScan(InvestorOrganisationEvidenceDocument $document, User $actor, Request $request): void
    {
        /** @var EvidenceMalwareScanResult $result */
        $result = app(EvidenceMalwareScanner::class)->scan($document);
        $document->forceFill([
            'malware_scan_status' => $result->status,
            'scanner_provider' => $result->provider,
            'scanner_reference' => $result->reference,
            'malware_scanned_at' => $result->status === 'unavailable' ? null : now(),
            'malware_scan_message' => $result->message,
        ])->save();

        $this->log($document, $actor, $request, 'automated_scan_'.$result->status);
        app(GovernanceAudit::class)->record($request, $actor->id, $document->uploaded_by,
            'investor.organisation.evidence.document.automated_scan_'.$result->status,
            'Automated evidence malware scan result recorded.', null, [
                'document_uuid' => $document->uuid,
                'scanner_provider' => $result->provider,
                'scanner_reference' => $result->reference,
                'malware_scan_status' => $result->status,
            ]);
    }

    private function assertAdministrator(InvestorOrganisationAccount $organisation,User $actor): void
    {
        abort_unless($organisation->status==='approved',409);
        $membership=$organisation->memberships()->where('user_id',$actor->id)->where('status','approved')->first();
        abort_unless($membership && in_array($membership->access_role,['owner','administrator'],true),403);
    }

    private function log(InvestorOrganisationEvidenceDocument $document,User $actor,Request $request,string $action): void
    {
        InvestorOrganisationEvidenceDocumentAccessLog::create([
            'uuid'=>(string) Str::uuid(),'document_id'=>$document->id,'actor_id'=>$actor->id,'action'=>$action,
            'ip_address'=>$request->ip(),'user_agent_hash'=>$request->userAgent()?hash('sha256',$request->userAgent()):null,
            'created_at'=>now(),
        ]);
    }
}
