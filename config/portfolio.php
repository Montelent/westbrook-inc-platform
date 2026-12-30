<?php

return [
    /*
    |----------------------------------------------------------------------
    | Portfolio source-data controls
    |----------------------------------------------------------------------
    |
    | A position snapshot older than this number of calendar days is treated
    | as stale for an indicative valuation run. This is a conservative
    | operational default, not an accounting policy or market calendar.
    |
    */
    'valuation' => [
        'position_max_age_days' => (int) env('PORTFOLIO_POSITION_MAX_AGE_DAYS', 1),
        'fx_max_age_hours' => (int) env('PORTFOLIO_FX_MAX_AGE_HOURS', 24),
    ],
    'pre_trade' => [
        'cash_max_age_minutes' => (int) env('PORTFOLIO_PRETRADE_CASH_MAX_AGE_MINUTES', 1440),
        'market_data_max_age_minutes' => (int) env('PORTFOLIO_PRETRADE_MARKET_MAX_AGE_MINUTES', 60),
        'position_max_age_days' => (int) env('PORTFOLIO_PRETRADE_POSITION_MAX_AGE_DAYS', 1),
        'valuation_max_age_days' => (int) env('PORTFOLIO_PRETRADE_VALUATION_MAX_AGE_DAYS', 1),
        'fx_max_age_hours' => (int) env('PORTFOLIO_PRETRADE_FX_MAX_AGE_HOURS', 24),
    ],
];
