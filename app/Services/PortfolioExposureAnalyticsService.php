<?php

namespace App\Services;

use App\Models\InvestmentPortfolio;
use App\Models\PortfolioValuationRun;
use Illuminate\Support\Facades\DB;

class PortfolioExposureAnalyticsService
{
    /**
     * Calculate concentration views from the latest accepted indicative valuation.
     * No cash-flow, liability, liquidity, duration or market-risk model is implied.
     */
    public function forPortfolio(InvestmentPortfolio $portfolio): ?array
    {
        $run = PortfolioValuationRun::query()
            ->where('portfolio_id', $portfolio->id)
            ->where('status', 'complete')
            ->whereHas('review', fn ($query) => $query->where('decision', 'accepted'))
            ->with('review')
            ->orderByDesc('valuation_date')
            ->orderByDesc('generated_at')
            ->first();

        if (! $run) {
            return null;
        }

        $total = (string) $run->total_market_value;
        $isZero = ! preg_match('/[1-9]/', $total);

        $holdingsQuery = DB::table('portfolio_valuation_lines as line')
            ->join('market_instruments as instrument', 'instrument.id', '=', 'line.instrument_id')
            ->where('line.valuation_run_id', $run->id)
            ->select('instrument.id', 'instrument.symbol', 'instrument.name', 'instrument.asset_class', 'line.quote_currency_code')
            ->selectRaw('SUM(line.converted_market_value_amount) AS amount')
            ->groupBy('instrument.id', 'instrument.symbol', 'instrument.name', 'instrument.asset_class', 'line.quote_currency_code')
            ->orderByDesc('amount')
            ->limit(10);

        if (! $isZero) {
            $holdingsQuery->selectRaw('ROUND((SUM(line.converted_market_value_amount) / CAST(? AS NUMERIC)) * 100, 4) AS weight_percent', [$total]);
        }

        $holdings = $holdingsQuery->get()->map(fn ($item): array => [
            'instrument_id' => $item->id,
            'symbol' => $item->symbol,
            'name' => $item->name,
            'asset_class' => $item->asset_class,
            'source_currency_code' => $item->quote_currency_code,
            'amount' => (string) $item->amount,
            'weight_percent' => $isZero ? null : (string) $item->weight_percent,
        ])->all();

        $assetClassQuery = DB::table('portfolio_valuation_lines as line')
            ->join('market_instruments as instrument', 'instrument.id', '=', 'line.instrument_id')
            ->where('line.valuation_run_id', $run->id)
            ->selectRaw("COALESCE(instrument.asset_class, 'unclassified') AS category")
            ->selectRaw('SUM(line.converted_market_value_amount) AS amount')
            ->groupBy('instrument.asset_class')
            ->orderByDesc('amount');

        if (! $isZero) {
            $assetClassQuery->selectRaw('ROUND((SUM(line.converted_market_value_amount) / CAST(? AS NUMERIC)) * 100, 4) AS weight_percent', [$total]);
        }

        $assetClasses = $assetClassQuery->get()->map(fn ($item): array => [
            'category' => $item->category,
            'amount' => (string) $item->amount,
            'weight_percent' => $isZero ? null : (string) $item->weight_percent,
        ])->all();

        $currencyQuery = DB::table('portfolio_valuation_lines')
            ->where('valuation_run_id', $run->id)
            ->select('quote_currency_code as category')
            ->selectRaw('SUM(converted_market_value_amount) AS amount')
            ->groupBy('quote_currency_code')
            ->orderByDesc('amount');

        if (! $isZero) {
            $currencyQuery->selectRaw('ROUND((SUM(converted_market_value_amount) / CAST(? AS NUMERIC)) * 100, 4) AS weight_percent', [$total]);
        }

        $currencies = $currencyQuery->get()->map(fn ($item): array => [
            'category' => $item->category,
            'amount' => (string) $item->amount,
            'weight_percent' => $isZero ? null : (string) $item->weight_percent,
        ])->all();

        $concentration = null;
        $maxWeight = null;
        if (! $isZero) {
            $concentrationResult = DB::selectOne(
                'SELECT SUM(POWER((exposure.amount / CAST(? AS NUMERIC)) * 100, 2)) AS hhi,
                    MAX((exposure.amount / CAST(? AS NUMERIC)) * 100) AS max_weight
                FROM (
                    SELECT SUM(converted_market_value_amount) AS amount
                    FROM portfolio_valuation_lines
                    WHERE valuation_run_id = ?
                    GROUP BY instrument_id
                ) AS exposure',
                [$total, $total, $run->id],
            );
            $concentration = $concentrationResult->hhi === null ? null : (string) $concentrationResult->hhi;
            $maxWeight = $concentrationResult->max_weight === null ? null : (string) $concentrationResult->max_weight;
        }

        return [
            'valuation_run_uuid' => $run->uuid,
            'valuation_date' => $run->valuation_date->toDateString(),
            'base_currency_code' => $run->base_currency_code,
            'total_market_value' => $total,
            'holdings' => $holdings,
            'asset_classes' => $assetClasses,
            'source_currencies' => $currencies,
            'instrument_hhi' => $concentration,
            'max_single_instrument_weight' => $maxWeight,
        ];
    }
}
