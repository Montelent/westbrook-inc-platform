<?php

namespace App\Services;

use App\Models\InvestorOrganisationEvidenceRetentionRecord;
use App\Models\InvestorOrganisationAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvestorOrganisationEvidenceRetentionReportService
{
    public function workspace(User $actor): array
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.evidence.retention.reports.read'), 403);
        $ids = InvestorOrganisationAccount::query()
            ->where('status','approved')
            ->whereHas('memberships', fn ($q) => $q->where('user_id',$actor->id)->where('status','approved'))
            ->pluck('id');

        $base = InvestorOrganisationEvidenceRetentionRecord::query()->whereIn('organisation_account_id',$ids);
        $today = today()->toDateString();
        $soon = today()->addDays(30)->toDateString();

        $summary = [
            'total' => (clone $base)->count(),
            'overdue' => (clone $base)->whereDate('retention_until','<',$today)->whereNotIn('lifecycle_status',['disposed'])->count(),
            'dueSoon' => (clone $base)->whereBetween('retention_until',[$today,$soon])->where('lifecycle_status','retained')->count(),
            'legalHolds' => (clone $base)->where('legal_hold',true)->count(),
            'archiveRequested' => (clone $base)->where('lifecycle_status','archive_requested')->count(),
            'archived' => (clone $base)->where('lifecycle_status','archived')->count(),
            'disposalPending' => (clone $base)->whereIn('lifecycle_status',['disposal_requested','disposal_authorised'])->count(),
            'disposed' => (clone $base)->where('lifecycle_status','disposed')->count(),
        ];

        $records = (clone $base)->with([
            'organisation:id,organisation_code,legal_name',
            'evidence:id,uuid,evidence_type,description',
            'policy:id,policy_code,title,retention_days',
            'events.actor:id,name',
        ])->latest()->limit(500)->get();

        return compact('summary','records');
    }

    public function export(User $actor): StreamedResponse
    {
        abort_unless($actor->status === 'active' && $actor->can('investor.organisations.evidence.retention.reports.read'), 403);
        $ids = InvestorOrganisationAccount::query()
            ->where('status','approved')
            ->whereHas('memberships', fn ($q) => $q->where('user_id',$actor->id)->where('status','approved'))
            ->pluck('id');
        $records = InvestorOrganisationEvidenceRetentionRecord::query()
            ->with(['organisation:id,organisation_code','evidence:id,evidence_type','policy:id,policy_code'])
            ->whereIn('organisation_account_id',$ids)->orderBy('id')->lazyById(500);

        return response()->streamDownload(function () use ($records): void {
            $out = fopen('php://output','w');
            fputcsv($out,['record_uuid','organisation_code','evidence_type','policy_code','retention_until','legal_hold','lifecycle_status','disposed_at','created_at']);
            foreach ($records as $record) {
                $cells = [$record->uuid,$record->organisation?->organisation_code,$record->evidence?->evidence_type,$record->policy?->policy_code,$record->retention_until?->toDateString(),$record->legal_hold?'yes':'no',$record->lifecycle_status,$record->disposed_at?->toISOString(),$record->created_at?->toISOString()];
                fputcsv($out,array_map(static function ($value): string {
                    $value=(string)($value ?? '');
                    return preg_match('/^[=+@\-\t\r]/u',$value) ? "'".$value : $value;
                },$cells));
            }
            fclose($out);
        },'evidence-retention-governance.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
