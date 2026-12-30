<?php

namespace App\Data;

use DateTimeImmutable;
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
        public DateTimeImmutable $observedAt,
        public string $payloadHash,
    ) {
        if (trim($this->providerReference) === '' || strlen($this->providerReference) > 180) {
            throw new InvalidArgumentException('Provider reference must contain 1 to 180 characters.');
        }

        if (! preg_match('/^[A-Z]{3}$/', $this->quoteCurrencyCode)) {
            throw new InvalidArgumentException('Quote currency must be an uppercase ISO-style three-letter code.');
        }

        if ($this->lastPrice === null && ($this->bidPrice === null || $this->askPrice === null)) {
            throw new InvalidArgumentException('A quote requires a last price or both bid and ask prices.');
        }

        foreach (['lastPrice', 'bidPrice', 'askPrice'] as $field) {
            $value = $this->{$field};
            if ($value !== null && (! is_numeric($value) || (float) $value <= 0)) {
                throw new InvalidArgumentException('Prices must be positive decimal values.');
            }
        }

        if ($this->bidPrice !== null && $this->askPrice !== null && (float) $this->bidPrice > (float) $this->askPrice) {
            throw new InvalidArgumentException('Bid price cannot exceed ask price.');
        }

        if ($this->volume !== null && (! is_numeric($this->volume) || (float) $this->volume < 0)) {
            throw new InvalidArgumentException('Volume cannot be negative.');
        }

        if (! preg_match('/^[a-f0-9]{64}$/', $this->payloadHash)) {
            throw new InvalidArgumentException('Payload hash must be a lowercase SHA-256 digest.');
        }
    }
}
