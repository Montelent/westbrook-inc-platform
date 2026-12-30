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
];
