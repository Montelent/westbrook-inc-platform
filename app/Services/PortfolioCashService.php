<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\InvestmentPortfolio;
use App\Models\PortfolioCashAccount;
use App\Models\PortfolioCashBalanceReview;
use App\Models\PortfolioCashBalanceSnapshot;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PortfolioCashService
{
    public function createAccount(array $input, User $actor, Request $request): PortfolioCashAccount
    {
        $this->authorize($actor, 'portfolio.cash.manage');
        $data = validator($input, [
            'portfolio_uuid' => ['required', 'uuid', 'exists:investment_portfolios,uuid'],
            'currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'custodian_name' => ['required', 'string', 'min:2', 'max:180'],
            'account_reference_masked' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[*Xx0-9A-Za-z-]+$/', 'regex:/[*Xx]/'],
            'account_type' => ['required', 'in:operating,settlement,reserve'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): PortfolioCashAccount {
            $portfolio = InvestmentPortfolio::query()->lockForUpdate()->where('uuid', $data['portfolio_uuid'])->firstOrFail();
            $currency = Currency::query()->lockForUpdate()->where('code', $data['currency_code'])->firstOrFail();
            abort_unless($portfolio->status === 'active' && $currency->is_active, 422, 'An active portfolio and currency are required.');

            $account = PortfolioCashAccount::create([
                'uuid' => (string) Str::uuid(),
                'portfolio_id' => $portfolio->id,
                'currency_code' => $currency->code,
                'custodian_name' => $data['custodian_name'],
                'account_reference_masked' => $data['account_reference_masked'],
                'account_type' => $data['account_type'],
                'status' => 'active',
                'created_by' => $actor->id,
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'portfolio.cash_account.created', 'Portfolio cash account reference created.', null, [
                'portfolio_uuid' => $portfolio->uuid,
                'cash_account_uuid' => $account->uuid,
                'currency_code' => $account->currency_code,
                'custodian_name' => $account->custodian_name,
            ]);

            return $account;
        });
    }

    public function recordSnapshot(array $input, string $accountUuid, User $actor, Request $request): PortfolioCashBalanceSnapshot
    {
        $this->authorize($actor, 'portfolio.cash.record');
        $data = validator($input, [
            'as_of_at' => ['required', 'date', 'before_or_equal:now'],
            'ledger_balance' => ['required', 'numeric', 'decimal:0,10'],
            'available_balance' => ['required', 'numeric', 'gte:0', 'decimal:0,10'],
            'source_type' => ['required', 'in:manual,provider,statement'],
            'source_reference' => ['required', 'string', 'min:2', 'max:180'],
            'payload_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])->validate();

        return DB::transaction(function () use ($data, $accountUuid, $actor, $request): PortfolioCashBalanceSnapshot {
            $account = PortfolioCashAccount::query()->lockForUpdate()->where('uuid', $accountUuid)->firstOrFail();
            abort_unless($account->status === 'active' && $account->portfolio->status === 'active', 422, 'Only active portfolio cash accounts can receive balance snapshots.');

            $snapshot = PortfolioCashBalanceSnapshot::create([
                'uuid' => (string) Str::uuid(),
                'cash_account_id' => $account->id,
                'as_of_at' => $data['as_of_at'],
                'ledger_balance' => $data['ledger_balance'],
                'available_balance' => $data['available_balance'],
                'source_type' => $data['source_type'],
                'source_reference' => $data['source_reference'],
                'payload_hash' => $data['payload_hash'],
                'recorded_by' => $actor->id,
                'received_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'portfolio.cash_balance.recorded', 'Portfolio cash balance snapshot recorded for independent review.', null, [
                'portfolio_uuid' => $account->portfolio->uuid,
                'cash_account_uuid' => $account->uuid,
                'snapshot_uuid' => $snapshot->uuid,
                'as_of_at' => $snapshot->as_of_at->toIso8601String(),
                'currency_code' => $account->currency_code,
            ]);

            return $snapshot;
        });
    }

    public function reviewSnapshot(string $snapshotUuid, string $decision, string $note, User $actor, Request $request): PortfolioCashBalanceReview
    {
        $this->authorize($actor, 'portfolio.cash.review');
        abort_unless($actor->status === 'active', 403);
        abort_unless(in_array($decision, ['accept', 'quarantine'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($snapshotUuid, $decision, $note, $actor, $request): PortfolioCashBalanceReview {
            $snapshot = PortfolioCashBalanceSnapshot::query()->lockForUpdate()->where('uuid', $snapshotUuid)->firstOrFail();
            abort_unless($snapshot->recorded_by !== $actor->id, 403, 'The snapshot recorder cannot review their own record.');
            abort_unless(! $snapshot->review()->exists(), 409, 'This cash balance snapshot already has a final review.');

            $review = PortfolioCashBalanceReview::create([
                'uuid' => (string) Str::uuid(),
                'cash_balance_snapshot_id' => $snapshot->id,
                'decision' => $decision === 'accept' ? 'accepted' : 'quarantined',
                'note' => $note,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'portfolio.cash_balance.'.$review->decision, 'Independent cash balance review recorded.', null, [
                'cash_account_uuid' => $snapshot->account->uuid,
                'snapshot_uuid' => $snapshot->uuid,
                'review_uuid' => $review->uuid,
                'decision' => $review->decision,
            ]);

            return $review;
        });
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasPermissionTo($permission) || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
    }
}
