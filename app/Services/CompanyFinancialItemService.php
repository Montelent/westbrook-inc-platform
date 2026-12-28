<?php

namespace App\Services;

use App\Models\CompanyFinancialItem;
use App\Models\CompanyFinancialItemEvidence;
use App\Models\Currency;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\LedgerPeriod;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class CompanyFinancialItemService
{
    public function create(array $input, User $actor, Request $request): CompanyFinancialItem
    {
        $this->authorize($actor, 'finance.company_items.create');
        $data = validator($input, [
            'item_type' => ['required', 'in:revenue,expense'],
            'category' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string', 'min:3', 'max:500'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'period_id' => ['required', 'integer', 'exists:ledger_periods,id'],
            'currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'amount' => ['required', 'regex:/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/D'],
            'primary_account_id' => ['required', 'integer', 'exists:ledger_accounts,id'],
            'counter_account_id' => ['required', 'integer', 'different:primary_account_id', 'exists:ledger_accounts,id'],
            'source_reference' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
            'revision_of_uuid' => ['nullable', 'uuid', 'exists:company_financial_items,uuid'],
        ])->validate();
        abort_unless(preg_match('/[1-9]/', $data['amount']) === 1, 422, 'The amount must be greater than zero.');
        $revisionOfUuid = $data['revision_of_uuid'] ?? null;
        unset($data['revision_of_uuid']);
        $payloadHash = hash('sha256', json_encode([...$data, 'revision_of_uuid' => $revisionOfUuid], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($data, $revisionOfUuid, $payloadHash, $actor, $request): CompanyFinancialItem {
            $existing = CompanyFinancialItem::where('idempotency_key', $data['idempotency_key'])->first();

            if ($existing) {
                abort_unless(hash_equals($existing->payload_hash, $payloadHash), 409, 'This idempotency key was already used with a different item.');

                return $existing;
            }
            $revisionParent = null;
            if (! empty($revisionOfUuid)) {
                $revisionParent = CompanyFinancialItem::query()->lockForUpdate()->where('uuid', $revisionOfUuid)->firstOrFail();
                abort_unless($revisionParent->status === 'rejected' && $revisionParent->created_by === $actor->id, 403, 'Only the original maker may revise their own rejected item.');
                abort_unless($revisionParent->revision()->exists() === false, 409, 'A revision already exists for this rejected item. Revise the latest rejected revision instead.');
            }

            $period = LedgerPeriod::query()->lockForUpdate()->findOrFail($data['period_id']);
            abort_unless($period->status === 'open' && $data['effective_date'] >= $period->starts_on->toDateString() && $data['effective_date'] <= $period->ends_on->toDateString(), 422, 'Choose an open accounting period containing the effective date.');
            $currency = Currency::where('code', strtoupper($data['currency_code']))->first();
            abort_unless($currency && $currency->is_active, 422, 'The selected currency is inactive.');
            $accounts = LedgerAccount::query()->whereIn('id', [$data['primary_account_id'], $data['counter_account_id']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $primary = $accounts->get($data['primary_account_id']);
            $counter = $accounts->get($data['counter_account_id']);
            abort_unless($primary && $counter && $primary->status === 'active' && $counter->status === 'active' && $primary->is_control === false && $counter->is_control === false, 422, 'Both accounts must be active, non-control ledger accounts.');
            $revenue = $data['item_type'] === 'revenue';
            abort_unless($primary->account_type === ($revenue ? 'income' : 'expense'), 422, 'The primary account must be an income account for revenue or an expense account for expenses.');
            abort_unless(in_array($counter->account_type, $revenue ? ['asset'] : ['liability'], true), 422, 'The counter-account must be an asset for revenue or a liability for expenses.');
            abort_unless($primary->normal_balance === ($revenue ? 'credit' : 'debit'), 422, 'The primary account has an incompatible normal balance.');
            abort_unless($counter->normal_balance === ($revenue ? 'debit' : 'credit'), 422, 'The counter-account has an incompatible normal balance.');

            foreach ([$primary, $counter] as $account) {
                abort_unless(in_array($account->currency_policy, ['single', 'multi'], true), 422, 'An account has an invalid currency policy.');

                if ($account->currency_policy === 'single') {
                    abort_unless($account->currency_code === strtoupper($data['currency_code']), 422, 'The selected currency does not match a single-currency account.');
                }
            }
            $item = CompanyFinancialItem::create([
                ...$data, 'uuid' => (string) Str::uuid(), 'currency_code' => strtoupper($data['currency_code']),
                'status' => 'draft', 'payload_hash' => $payloadHash, 'created_by' => $actor->id,
                'revision_of_id' => $revisionParent?->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'finance.company_item.created', 'Company revenue or expense item created.', null, [
                'item_uuid' => $item->uuid, 'item_type' => $item->item_type, 'amount' => $item->amount,
                'currency_code' => $item->currency_code, 'period_id' => $item->period_id, 'revision_of_item_uuid' => $revisionParent?->uuid,
            ]);

            return $item;
        });
    }

    public function uploadEvidence(string $uuid, UploadedFile $file, User $actor, Request $request): CompanyFinancialItemEvidence
    {
        $this->authorize($actor, 'finance.company_items.evidence.upload');

        $item = CompanyFinancialItem::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($item->status === 'draft' && $item->created_by === $actor->id, 409, 'Evidence can only be added by the maker while the item is a draft.');

        abort_unless($file->isValid() && $file->getSize() > 0 && $file->getSize() <= 5 * 1024 * 1024, 422, 'Evidence files must be valid and no larger than 5 MB.');
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $extension = match ($mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };
        abort_unless($extension !== null, 422, 'Only PDF, JPEG, PNG and WebP evidence files are accepted.');

        $sha256 = hash_file('sha256', $file->getRealPath());
        abort_unless(is_string($sha256), 422, 'The evidence file could not be verified.');
        $filename = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename($file->getClientOriginalName())) ?: 'evidence';
        $filename = mb_substr($filename, 0, 180);
        $evidenceUuid = (string) Str::uuid();
        $directory = 'company-financial-items/'.$uuid;
        $storagePath = $directory.'/'.$evidenceUuid.'.'.$extension;

        try {

            return DB::transaction(function () use ($uuid, $file, $actor, $request, $mime, $extension, $sha256, $filename, $evidenceUuid, $directory, $storagePath): CompanyFinancialItemEvidence {
                $lockedItem = CompanyFinancialItem::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
                abort_unless($lockedItem->status === 'draft' && $lockedItem->created_by === $actor->id, 409, 'Evidence can only be added by the maker while the item is a draft.');
                abort_unless($lockedItem->evidence()->where('sha256', $sha256)->exists() === false, 409, 'This evidence file is already attached to the item.');

                $stored = Storage::disk('local')->putFileAs($directory, $file, $evidenceUuid.'.'.$extension);

                if ($stored === false) {

                    throw new RuntimeException('The private evidence file could not be stored.');
                }

                $evidence = CompanyFinancialItemEvidence::create([
                    'uuid' => $evidenceUuid,
                    'company_financial_item_id' => $lockedItem->id,
                    'disk' => 'local',
                    'storage_path' => $storagePath,
                    'original_filename' => $filename,
                    'mime_type' => $mime,
                    'file_size' => $file->getSize(),
                    'sha256' => $sha256,
                    'uploaded_by' => $actor->id,
                    'created_at' => now(),
                ]);

                app(GovernanceAudit::class)->record($request, $actor->id, null, 'finance.company_item.evidence_uploaded', 'Private evidence attached to a company financial item.', null, [
                    'item_uuid' => $lockedItem->uuid,
                    'evidence_uuid' => $evidence->uuid,
                    'sha256' => $sha256,
                    'file_size' => $evidence->file_size,
                ]);

                return $evidence;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storagePath);

            throw $exception;
        }
    }

    public function submit(string $uuid, User $actor, Request $request): CompanyFinancialItem
    {
        $this->authorize($actor, 'finance.company_items.submit');

        return DB::transaction(function () use ($uuid, $actor, $request): CompanyFinancialItem {
            $item = CompanyFinancialItem::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($item->status === 'draft' && $item->created_by === $actor->id, 409, 'Only the maker can submit their own draft.');
            $item->forceFill(['status' => 'in_review', 'submitted_at' => now()])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'finance.company_item.submitted', 'Company financial item submitted for independent review.', null, ['item_uuid' => $item->uuid]);

            return $item;
        });
    }

    public function review(string $uuid, string $decision, string $note, User $actor, Request $request): CompanyFinancialItem
    {
        $this->authorize($actor, 'finance.company_items.approve');
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);

        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): CompanyFinancialItem {
            $item = CompanyFinancialItem::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($item->status === 'in_review', 409, 'This item is not awaiting review.');
            abort_if($item->created_by === $actor->id, 403, 'The maker cannot review their own item.');
            $item->forceFill(['status' => $decision === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $note])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'finance.company_item.'.$item->status, $note, ['status' => 'in_review'], ['item_uuid' => $item->uuid, 'status' => $item->status, 'maker_id' => $item->created_by]);

            return $item;
        });
    }

    public function cancel(string $uuid, string $reason, User $actor, Request $request): CompanyFinancialItem
    {
        $this->authorize($actor, 'finance.company_items.cancel');
        abort_unless(strlen(trim($reason)) >= 8 && strlen($reason) <= 500, 422, 'A cancellation reason of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $reason, $actor, $request): CompanyFinancialItem {
            $item = CompanyFinancialItem::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless(in_array($item->status, ['draft', 'rejected'], true) && $item->created_by === $actor->id, 409, 'Only the maker can cancel their own draft or rejected item.');
            $item->forceFill([
                'status' => 'cancelled',
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'finance.company_item.cancelled', $reason, ['status' => $item->getOriginal('status')], [
                'item_uuid' => $item->uuid,
                'item_type' => $item->item_type,
                'amount' => $item->amount,
                'currency_code' => $item->currency_code,
            ]);

            return $item;
        });
    }

    public function createJournal(string $uuid, User $actor, Request $request, JournalPostingService $journals): JournalEntry
    {
        $this->authorize($actor, 'finance.company_items.post');

        return DB::transaction(function () use ($uuid, $actor, $request, $journals): JournalEntry {
            $item = CompanyFinancialItem::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($item->status === 'approved', 409, 'Only an approved item can be sent to the ledger.');

            if ($item->journal_entry_id) {

                return JournalEntry::with('lines')->findOrFail($item->journal_entry_id);
            }
            $amount = (string) $item->amount;
            $revenue = $item->item_type === 'revenue';
            $lines = $revenue ? [
                ['ledger_account_id' => $item->counter_account_id, 'currency_code' => $item->currency_code, 'debit' => $amount, 'credit' => '0', 'description' => 'Company revenue receivable'],
                ['ledger_account_id' => $item->primary_account_id, 'currency_code' => $item->currency_code, 'debit' => '0', 'credit' => $amount, 'description' => 'Company revenue'],
            ] : [
                ['ledger_account_id' => $item->primary_account_id, 'currency_code' => $item->currency_code, 'debit' => $amount, 'credit' => '0', 'description' => 'Company expense'],
                ['ledger_account_id' => $item->counter_account_id, 'currency_code' => $item->currency_code, 'debit' => '0', 'credit' => $amount, 'description' => 'Company expense payable'],
            ];
            $journal = $journals->createDraft([
                'description' => 'Company '.$item->item_type.': '.$item->description,
                'effective_date' => $item->effective_date->toDateString(),
                'idempotency_key' => 'company-item-'.$item->uuid,
                'source_type' => 'company_financial_item',
                'source_reference' => $item->uuid,
                'lines' => $lines,
            ], $actor, $request);
            $item->forceFill(['journal_entry_id' => $journal->id])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'finance.company_item.journal_created', 'Ledger draft created for approved company financial item.', null, ['item_uuid' => $item->uuid, 'journal_uuid' => $journal->uuid]);

            return $journal;
        });
    }

    public function markPosted(string $uuid, User $actor, Request $request): CompanyFinancialItem
    {
        $this->authorize($actor, 'finance.company_items.post');

        return DB::transaction(function () use ($uuid, $actor, $request): CompanyFinancialItem {
            $item = CompanyFinancialItem::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($item->status === 'approved' && $item->journal_entry_id, 409, 'The approved item must first have a ledger journal.');
            $journal = JournalEntry::query()->lockForUpdate()->findOrFail($item->journal_entry_id);
            abort_unless($journal->status === 'posted', 409, 'The linked journal must complete its separate approval and posting workflow first.');
            $item->forceFill(['status' => 'posted'])->save();
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'finance.company_item.posted', 'Company financial item linked to a posted ledger journal.', ['status' => 'approved'], ['item_uuid' => $item->uuid, 'journal_uuid' => $journal->uuid]);

            return $item;
        });
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasRole('super-admin') || $actor->hasPermissionTo($permission), 403, 'You are not authorized to perform this company finance operation.');
    }
}
