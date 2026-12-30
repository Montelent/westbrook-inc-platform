<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Market data freshness windows
    |--------------------------------------------------------------------------
    |
    | These are operational warning thresholds, not exchange calendars or
    | valuation rules. Configure thresholds for the asset classes used by the
    | institution. A missing threshold falls back to the default below.
    |
    */
    'freshness' => [
        'default_minutes' => (int) env('MARKET_DATA_FRESHNESS_DEFAULT_MINUTES', 1440),
        'asset_class_minutes' => [
            'equity' => (int) env('MARKET_DATA_FRESHNESS_EQUITY_MINUTES', 30),
            'fund' => (int) env('MARKET_DATA_FRESHNESS_FUND_MINUTES', 1440),
            'bond' => (int) env('MARKET_DATA_FRESHNESS_BOND_MINUTES', 1440),
            'index' => (int) env('MARKET_DATA_FRESHNESS_INDEX_MINUTES', 30),
            'fx_pair' => (int) env('MARKET_DATA_FRESHNESS_FX_MINUTES', 15),
            'commodity' => (int) env('MARKET_DATA_FRESHNESS_COMMODITY_MINUTES', 60),
            'crypto' => (int) env('MARKET_DATA_FRESHNESS_CRYPTO_MINUTES', 10),
            'other' => (int) env('MARKET_DATA_FRESHNESS_OTHER_MINUTES', 1440),
        ],
    ],
];
