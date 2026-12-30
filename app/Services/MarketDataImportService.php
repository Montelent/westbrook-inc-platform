<?php

namespace App\Services;

use App\Models\MarketInstrument;
use App\Models\MarketDataObservation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MarketDataImportService
{
    public function __construct(
        private readonly MarketDataProviderRegistry $providers,
        private readonly MarketDataObservationService $observations,
    ) {}

    public function importQuote(string $providerCode, MarketInstrument $instrument, User $actor, Request $request): MarketDataObservation
    {
        abort_unless($instrument->is_active, 422, 'Market instrument is inactive.');
        abort_unless(is_string($instrument->provider_symbol) && trim($instrument->provider_symbol) !== '', 422, 'A provider symbol must be configured before importing this instrument.');

        $adapter = $this->providers->get($providerCode);
        $quote = $adapter->fetchQuote($instrument->provider_symbol);

        abort_unless(strtolower($adapter->code()) === strtolower($providerCode), 422, 'Provider adapter identity mismatch.');
        abort_unless(strtoupper($quote->quoteCurrencyCode) === strtoupper($instrument->quote_currency_code), 422, 'Provider quote currency does not match the instrument.');

        return DB::transaction(fn (): MarketDataObservation => $this->observations->record(
            $quote->toObservationInput($instrument->uuid, strtolower($adapter->code())),
            $actor,
            $request,
        ));
    }
}
