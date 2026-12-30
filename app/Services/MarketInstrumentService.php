<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\MarketInstrument;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MarketInstrumentService
{
    public function create(array $input, User $actor, Request $request): MarketInstrument
    {
        abort_unless($actor->hasPermissionTo('market.instruments.manage') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
        $input['quote_currency_code'] = is_string($input['quote_currency_code'] ?? null)
            ? strtoupper(trim($input['quote_currency_code']))
            : ($input['quote_currency_code'] ?? null);
        $data = validator($input, [
            'symbol' => ['required', 'string', 'min:1', 'max:40', 'regex:/^[A-Za-z0-9._:\/-]+$/'],
            'name' => ['required', 'string', 'min:2', 'max:180'],
            'asset_class' => ['required', 'in:equity,fund,bond,index,fx_pair,commodity,crypto,other'],
            'venue' => ['nullable', 'string', 'max:80'],
            'quote_currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'provider_symbol' => ['nullable', 'string', 'max:100'],
        ])->validate();
        $data['symbol'] = strtoupper($data['symbol']);
        $data['quote_currency_code'] = strtoupper($data['quote_currency_code']);

        return DB::transaction(function () use ($data, $actor, $request): MarketInstrument {
            $currency = Currency::query()->lockForUpdate()->findOrFail($data['quote_currency_code']);
            abort_unless($currency->is_active, 422, 'Quote currency must be active.');
            $instrument = MarketInstrument::create([
                ...$data,
                'uuid' => (string) Str::uuid(),
                'created_by' => $actor->id,
                'is_active' => true,
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'market.instrument.created', 'Market instrument registered.', null, [
                'instrument_uuid' => $instrument->uuid,
                'symbol' => $instrument->symbol,
                'asset_class' => $instrument->asset_class,
            ]);

            return $instrument;
        });
    }
}
