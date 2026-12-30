<?php

namespace App\Data;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final readonly class MarketDataQuote
{
    public function __construct(
        public string $providerReference,
        public string $quoteCurrencyCode,
        public ?string $lastPrice,
        public ?string $bidPrice,
        public ?string $askPrice,
        public ?string $volume,
        public CarbonImmutable $observedAt,
        public string $payloadHash,
    ) {
        if (trim($providerReference) === '' || strlen($providerReference) > 180) {
            throw new InvalidArgumentException('Provider reference must contain 1 to 180 characters.');
        }

        if (! preg_match('/^[A-Z]{3}$/', strtoupper($quoteCurrencyCode))) {
            throw new InvalidArgumentException('Quote currency must be a three-letter currency code.');
        }

        if (! preg_match('/^[a-f0-9]{64}$/', $payloadHash)) {
            throw new InvalidArgumentException('Payload hash must be a lowercase SHA-256 digest.');
        }

        if ($lastPrice === null && ($bidPrice === null || $askPrice === null)) {
            throw new InvalidArgumentException('A quote must contain a last price or both bid and ask prices.');
        }
    }

    public function toObservationInput(string $instrumentUuid, string $providerCode): array
    {
        return [
            'instrument_uuid' => $instrumentUuid,
            'provider_code' => $providerCode,
            'provider_reference' => $this->providerReference,
            'quote_currency_code' => strtoupper($this->quoteCurrencyCode),
            'last_price' => $this->lastPrice,
            'bid_price' => $this->bidPrice,
            'ask_price' => $this->askPrice,
            'volume' => $this->volume,
            'observed_at' => $this->observedAt->toIso8601String(),
            'payload_hash' => $this->payloadHash,
        ];
    }
}
