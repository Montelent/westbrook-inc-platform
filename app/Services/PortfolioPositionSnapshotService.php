<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\InvestmentPortfolio;
use App\Models\MarketInstrument;
use App\Models\PortfolioPositionSnapshot;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PortfolioPositionSnapshotService
{
    public function record(array $input, string $portfolioUuid, User $actor, Request $request): PortfolioPositionSnapshot
    {
        abort_unless($actor->hasPermissionTo('portfolio.positions.record') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);

        $input['book_cost_currency_code'] = is_string($input['book_cost_currency_code'] ?? null)
            ? strtoupper(trim($input['book_cost_currency_code']))
            : ($input['book_cost_currency_code'] ?? null);
        $data = validator($input, [
            'instrument_uuid' => ['required', 'uuid', 'exists:market_instruments,uuid'],
            'as_of_date' => ['required', 'date', 'before_or_equal:today'],
            'quantity' => ['required', 'numeric', 'gte:0', 'decimal:0,10'],
            'book_cost_amount' => ['nullable', 'numeric', 'gte:0', 'decimal:0,8'],
            'book_cost_currency_code' => ['nullable', 'required_with:book_cost_amount', 'prohibited_without:book_cost_amount', 'string', 'size:3', 'exists:currencies,code'],
            'source_type' => ['required', 'in:manual,provider,custodian'],
            'source_reference' => ['required', 'string', 'min:2', 'max:160'],
            'payload_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])->validate();

        return DB::transaction(function () use ($data, $portfolioUuid, $actor, $request): PortfolioPositionSnapshot {
            $portfolio = InvestmentPortfolio::query()->lockForUpdate()->where('uuid', $portfolioUuid)->firstOrFail();
            abort_unless(in_array($portfolio->status, ['draft', 'active'], true), 422, 'Positions can only be recorded for draft or active portfolios.');
            $instrument = MarketInstrument::query()->lockForUpdate()->where('uuid', $data['instrument_uuid'])->firstOrFail();
            abort_unless($instrument->is_active, 422, 'Market instrument is inactive.');

            if (isset($data['book_cost_currency_code'])) {
                $currency = Currency::query()->lockForUpdate()->findOrFail($data['book_cost_currency_code']);
                abort_unless($currency->is_active, 422, 'Book-cost currency must be active.');
            }

            $snapshot = PortfolioPositionSnapshot::create([
                'uuid' => (string) Str::uuid(),
                'portfolio_id' => $portfolio->id,
                'instrument_id' => $instrument->id,
                'as_of_date' => $data['as_of_date'],
                'quantity' => $data['quantity'],
                'book_cost_amount' => $data['book_cost_amount'] ?? null,
                'book_cost_currency_code' => $data['book_cost_currency_code'] ?? null,
                'source_type' => $data['source_type'],
                'source_reference' => $data['source_reference'],
                'payload_hash' => $data['payload_hash'],
                'quality_status' => 'unreviewed',
                'recorded_by' => $actor->id,
                'received_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'portfolio.position.snapshot.recorded', 'A portfolio position snapshot was recorded.', null, [
                'portfolio_uuid' => $portfolio->uuid,
                'instrument_uuid' => $instrument->uuid,
                'snapshot_uuid' => $snapshot->uuid,
                'as_of_date' => $snapshot->as_of_date->toDateString(),
                'source_type' => $snapshot->source_type,
                'source_reference' => $snapshot->source_reference,
            ]);

            return $snapshot;
        });
    }
}
