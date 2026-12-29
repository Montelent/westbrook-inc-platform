<?php

namespace App\\Services;

use App\\Models\\MarketDataObservation;
use App\\Models\\MarketInstrument;
use App\\Models\\User;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;

class MarketDataObservationService
{
    public function record(array $input, User $actor, Request $request): MarketDataObservation
    {
        abort_unless($actor->hasPermissionTo('market.observations.ingest') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
        $data = validator($input, [
            'instrument_uuid' => ['required', 'uuid', 'exists:market_instruments,uuid'],
            'provider_code' => ['required', 'string', 'alpha_dash:ascii', 'min:2', 'max:60'],
            'provider_reference' => ['required', 'string', 'min:2', 'max:180'],
            'quote_currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'last_price' => ['nullable', 'numeric', 'gt:0', 'decimal:0,12'],
            'bid_price' => ['nullable', 'numeric', 'gt:0', 'decimal:0,12'],
            'ask_price' => ['nullable', 'numeric', 'gt:0', 'decimal:0,12'],
            'volume' => ['nullable', 'numeric', 'gte:0', 'decimal:0,8'],
            'observed_at' => ['required', 'date'],
            'payload_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])->validate();

        abort_if(empty($data['last_price']) && (empty($data['bid_price']) || empty($data['ask_price'])), 422, 'Provide a last price or both bid and ask prices.');
        abort_if(isset($data['bid_price'], $data['ask_price']) && (float) $data['bid_price'] > (float) $data['ask_price'], 422, 'Bid price cannot exceed ask price.');
        $data['quote_currency_code'] = strtoupper($data['quote_currency_code']);

        return DB::transaction(function () use ($data, $actor, $request): MarketDataObservation {
            $instrument = MarketInstrument::query()->lockForUpdate()->where('uuid', $data['instrument_uuid'])->firstOrFail();
            abort_unless($instrument->is_active, 422, 'Market instrument is inactive.');
            abort_unless($instrument->quote_currency_code === $data['quote_currency_code'], 422, 'Observation currency must match the instrument quote currency.');
            $observation = MarketDataObservation::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'instrument_id' => $instrument->id,
                'received_at' => now(),
                'quality_status' => 'unreviewed',
                'recorded_by' => $actor->id,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'market.observation.recorded', 'A market-data observation was recorded.', null, [
                'observation_uuid' => $observation->uuid,
                'instrument_uuid' => $instrument->uuid,
                'provider_code' => $observation->provider_code,
                'observed_at' => $observation->observed_at->toIso8601String(),
            ]);

            return $observation;
        });
    }
}
