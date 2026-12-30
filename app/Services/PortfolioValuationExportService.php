<?php

namespace App\Services;

use App\Models\InvestmentPortfolio;
use App\Models\PortfolioValuationRun;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PortfolioValuationExportService
{
    public function download(string $portfolioUuid, string $runUuid, User $actor, Request $request): StreamedResponse
    {
        abort_unless($actor->hasPermissionTo('portfolio.reports.export') || $actor->hasRole('super-admin'), 403);

        $portfolio = InvestmentPortfolio::query()->where('uuid', $portfolioUuid)->firstOrFail();
        $run = PortfolioValuationRun::query()
            ->where('uuid', $runUuid)
            ->where('portfolio_id', $portfolio->id)
            ->where('status', 'complete')
            ->whereHas('review', fn ($query) => $query->where('decision', 'accepted'))
            ->with(['review.reviewer', 'lines.instrument', 'lines.positionSnapshot', 'lines.marketObservation', 'lines.referenceRate'])
            ->firstOrFail();

        app(GovernanceAudit::class)->record($request, $actor->id, null, 'portfolio.valuation.exported', 'Accepted indicative valuation exported for audit.', null, [
            'portfolio_uuid' => $portfolio->uuid,
            'valuation_run_uuid' => $run->uuid,
            'valuation_date' => $run->valuation_date->toDateString(),
            'line_count' => $run->lines()->count(),
        ]);

        $filename = 'portfolio-'.$portfolio->portfolio_code.'-valuation-'.$run->valuation_date->toDateString().'.csv';

        return response()->streamDownload(function () use ($portfolio, $run): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                return;
            }

            fputcsv($output, [
                'portfolio_code', 'portfolio_name', 'valuation_run_uuid', 'valuation_date',
                'base_currency_code', 'methodology_code', 'methodology_version', 'run_status',
                'run_review_decision', 'run_reviewed_at', 'run_reviewer',
                'instrument_symbol', 'instrument_name', 'asset_class', 'position_snapshot_uuid',
                'position_as_of_date', 'quantity', 'market_observation_uuid', 'provider_code',
                'provider_reference', 'observed_at', 'unit_price', 'quote_currency_code',
                'market_value_quote_currency', 'fx_rate_id', 'fx_base_currency_code',
                'fx_quote_currency_code', 'fx_rate', 'fx_effective_at',
                'converted_market_value_base_currency', 'line_status',
            ], ',', '"', '\\');

            foreach ($run->lines as $line) {
                $instrument = $line->instrument;
                $observation = $line->marketObservation;
                $rate = $line->referenceRate;

                fputcsv($output, [
                    $this->safeText($portfolio->portfolio_code),
                    $this->safeText($portfolio->name),
                    $run->uuid,
                    $run->valuation_date->toDateString(),
                    $run->base_currency_code,
                    $run->methodology_code,
                    $run->methodology_version,
                    $run->status,
                    $run->review->decision,
                    $run->review->reviewed_at?->toIso8601String(),
                    $this->safeText($run->review->reviewer?->name ?? ''),
                    $this->safeText($instrument?->symbol ?? ''),
                    $this->safeText($instrument?->name ?? ''),
                    $this->safeText($instrument?->asset_class ?? ''),
                    $line->positionSnapshot?->uuid,
                    $line->positionSnapshot?->as_of_date?->toDateString(),
                    (string) $line->quantity,
                    $observation?->uuid,
                    $this->safeText($observation?->provider_code ?? ''),
                    $this->safeText($observation?->provider_reference ?? ''),
                    $observation?->observed_at?->toIso8601String(),
                    $line->unit_price,
                    $line->quote_currency_code,
                    $line->market_value_amount,
                    $line->fx_rate_id,
                    $rate?->base_currency_code,
                    $rate?->quote_currency_code,
                    $line->fx_rate,
                    $line->fx_effective_at?->toIso8601String(),
                    $line->converted_market_value_amount,
                    $line->status,
                ], ',', '"', '\\');
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function safeText(string $value): string
    {
        return preg_match('/^[=+@\-\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
