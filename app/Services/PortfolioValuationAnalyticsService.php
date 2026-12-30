<?php

namespace App\Services;

use App\Models\InvestmentPortfolio;
use App\Models\PortfolioValuationRun;
use Illuminate\Support\Facades\DB;

class PortfolioValuationAnalyticsService
{
    /**
     * Return accepted valuation history and a simple change in recorded position value.
     * This is not a cash-flow-adjusted investment return.
     *
     * @return array{history: \Illuminate\Support\Collection, latest: ?PortfolioValuationRun, previous: ?PortfolioValuationRun, change_amount: ?string, change_percent: ?string}
     */
    public function forPortfolio(InvestmentPortfolio $portfolio): array
    {
        $history = PortfolioValuationRun::query()
            ->where('portfolio_id', $portfolio->id)
            ->where('status', 'complete')
            ->whereHas('review', fn ($query) => $query->where('decision', 'accepted'))
            ->with('review')
            ->orderByDesc('valuation_date')
            ->orderByDesc('generated_at')
            ->limit(50)
            ->get()
            ->groupBy(fn (PortfolioValuationRun $run): string => $run->valuation_date->toDateString())
            ->map(fn ($sameDate) => $sameDate->first())
            ->values()
            ->take(12);

        $latest = $history->first();
        $previous = $history->get(1);
        $changeAmount = null;
        $changePercent = null;

        if ($latest && $previous) {
            $change = DB::selectOne(
                'SELECT CAST(? AS NUMERIC) - CAST(? AS NUMERIC) AS change_amount,
                    CASE WHEN CAST(? AS NUMERIC) = 0 THEN NULL
                    ELSE ((CAST(? AS NUMERIC) - CAST(? AS NUMERIC)) / CAST(? AS NUMERIC)) * 100 END AS change_percent',
                [
                    $latest->total_market_value,
                    $previous->total_market_value,
                    $previous->total_market_value,
                    $latest->total_market_value,
                    $previous->total_market_value,
                    $previous->total_market_value,
                ],
            );
            $changeAmount = (string) $change->change_amount;
            $changePercent = $change->change_percent === null ? null : (string) $change->change_percent;
        }

        return [
            'history' => $history,
            'latest' => $latest,
            'previous' => $previous,
            'change_amount' => $changeAmount,
            'change_percent' => $changePercent,
        ];
    }
}
