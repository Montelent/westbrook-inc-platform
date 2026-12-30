<?php

namespace App\Services;

use App\Models\MarketDataObservation;
use Carbon\CarbonImmutable;

final class MarketDataFreshnessService
{
    /**
     * Classify an observation for display only. This never accepts, rejects,
     * values or otherwise changes the underlying observation.
     *
     * @return array{status: string, age_seconds: int, threshold_minutes: int}
     */
    public function classify(MarketDataObservation $observation): array
    {
        $assetClass = $observation->instrument?->asset_class ?? 'other';
        $threshold = (int) config(
            "market-data.freshness.asset_class_minutes.{$assetClass}",
            config('market-data.freshness.default_minutes', 1440),
        );
        $threshold = max(1, $threshold);
        $observedAt = CarbonImmutable::instance($observation->observed_at);
        $ageSeconds = max(0, $observedAt->diffInSeconds(CarbonImmutable::now()));

        return [
            'status' => $ageSeconds <= $threshold * 60 ? 'fresh' : 'stale',
            'age_seconds' => $ageSeconds,
            'threshold_minutes' => $threshold,
        ];
    }
}
