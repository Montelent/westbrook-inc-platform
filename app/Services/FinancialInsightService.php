<?php

namespace App\Services;

use App\Data\FinancialInsightPrompt;
use App\Models\FinancialInsightDraft;
use App\Models\FinancialInsightReview;
use App\Models\InvestmentPortfolio;
use App\Models\PortfolioValuationRun;
use App\Models\TradingOperationsException;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FinancialInsightService
{
    public function __construct(private readonly FinancialInsightProviderRegistry $providers) {}

    public function generatePortfolioSummary(string $portfolioUuid, User $actor, Request $request): FinancialInsightDraft
    {
        $this->authorize($actor, 'financial.insights.generate');
        $portfolio = InvestmentPortfolio::query()->where('uuid', $portfolioUuid)->firstOrFail();
        abort_unless($portfolio->status === 'active', 422, 'Financial insight generation requires an active portfolio.');
        $context = $this->portfolioContext($portfolio);
        $content = $this->deterministicSummary($context);

        return $this->persistDraft($portfolio, 'portfolio_summary', 'deterministic', 'westbrook.rules', 'rules-v1', 'deterministic-summary-v1', $content, $context, $actor, $request);
    }

    public function generateWithProvider(string $portfolioUuid, string $providerCode, User $actor, Request $request): FinancialInsightDraft
    {
        $this->authorize($actor, 'financial.insights.generate');
        abort_unless(config('financial-intelligence.allow_external_ai') === true, 403, 'External AI insight generation is disabled until the organisation approves a provider and data-processing configuration.');

        $portfolio = InvestmentPortfolio::query()->where('uuid', $portfolioUuid)->firstOrFail();
        abort_unless($portfolio->status === 'active', 422, 'Financial insight generation requires an active portfolio.');
        $context = $this->portfolioContext($portfolio);
        $prompt = new FinancialInsightPrompt(
            'Summarise only the supplied verified portfolio facts. Do not invent figures, predict returns, recommend transactions or change financial records. Clearly distinguish valuation movement from investment performance.',
            $context,
            (string) config('financial-intelligence.prompt_version', 'portfolio-summary-v1'),
        );
        $result = $this->providers->get($providerCode)->generate($prompt);
        abort_unless($result->providerCode === $providerCode && strlen(trim($result->modelName)) >= 1 && strlen($result->modelName) <= 120 && strlen(trim($result->content)) >= 40 && strlen($result->content) <= 12000, 422, 'AI provider returned an invalid or incomplete insight.');

        return $this->persistDraft($portfolio, 'portfolio_summary', 'ai', $result->providerCode, $result->modelName, $prompt->promptVersion, trim($result->content), $context, $actor, $request);
    }

    public function review(string $draftUuid, string $decision, string $note, User $actor, Request $request): FinancialInsightReview
    {
        $this->authorize($actor, 'financial.insights.review');
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($draftUuid, $decision, $note, $actor, $request): FinancialInsightReview {
            $draft = FinancialInsightDraft::query()->where('uuid', $draftUuid)->firstOrFail();
            $draft = FinancialInsightDraft::query()->lockForUpdate()->findOrFail($draft->id);
            abort_unless($draft->generated_by !== $actor->id, 403, 'The insight author cannot review their own draft.');
            abort_unless($draft->status === 'draft' && ! $draft->review()->exists(), 409, 'This insight draft already has a final review.');

            $review = FinancialInsightReview::create([
                'uuid' => (string) Str::uuid(),
                'financial_insight_draft_id' => $draft->id,
                'decision' => $decision === 'approve' ? 'approved' : 'rejected',
                'note' => trim($note),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);
            $draft->forceFill(['status' => $review->decision])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'financial.insight.'.$review->decision, 'Financial insight draft independently reviewed.', null, [
                'insight_uuid' => $draft->uuid,
                'portfolio_uuid' => $draft->portfolio->uuid,
                'decision' => $review->decision,
                'generation_type' => $draft->generation_type,
                'provider_code' => $draft->provider_code,
            ]);

            return $review;
        });
    }

    public function providerCodes(): array
    {
        return $this->providers->codes();
    }

    private function portfolioContext(InvestmentPortfolio $portfolio): array
    {
        $current = PortfolioValuationRun::query()
            ->with('review')
            ->where('portfolio_id', $portfolio->id)
            ->where('status', 'complete')
            ->whereHas('review', fn ($query) => $query->where('decision', 'accepted'))
            ->orderByDesc('valuation_date')
            ->orderByDesc('id')
            ->first();
        abort_unless($current, 422, 'An independently accepted complete portfolio valuation is required before an insight can be generated.');

        $previous = PortfolioValuationRun::query()
            ->with('review')
            ->where('portfolio_id', $portfolio->id)
            ->where('status', 'complete')
            ->whereDate('valuation_date', '<', $current->valuation_date)
            ->whereHas('review', fn ($query) => $query->where('decision', 'accepted'))
            ->orderByDesc('valuation_date')
            ->orderByDesc('id')
            ->first();

        $openExceptions = TradingOperationsException::query()
            ->where('portfolio_id', $portfolio->id)
            ->whereIn('status', ['open', 'in_review'])
            ->count();
        $criticalExceptions = TradingOperationsException::query()
            ->where('portfolio_id', $portfolio->id)
            ->where('severity', 'critical')
            ->whereIn('status', ['open', 'in_review'])
            ->count();

        return [
            'portfolio_uuid' => $portfolio->uuid,
            'portfolio_code' => $portfolio->portfolio_code,
            'currency_code' => $current->base_currency_code,
            'current_valuation_run_uuid' => $current->uuid,
            'current_valuation_date' => $current->valuation_date->toDateString(),
            'current_total_market_value' => (string) $current->total_market_value,
            'previous_valuation_run_uuid' => $previous?->uuid,
            'previous_valuation_date' => $previous?->valuation_date?->toDateString(),
            'previous_total_market_value' => $previous ? (string) $previous->total_market_value : null,
            'open_operations_exceptions' => $openExceptions,
            'critical_operations_exceptions' => $criticalExceptions,
        ];
    }

    private function deterministicSummary(array $context): string
    {
        $currency = $context['currency_code'];
        $current = number_format((float) $context['current_total_market_value'], 2, '.', ',');
        $summary = 'As of '.$context['current_valuation_date'].', the latest independently accepted portfolio valuation for '.$context['portfolio_code'].' is '.$currency.' '.$current.'. ';

        if ($context['previous_total_market_value'] !== null) {
            $previous = (float) $context['previous_total_market_value'];
            $currentValue = (float) $context['current_total_market_value'];
            $difference = $currentValue - $previous;
            $percentage = $previous != 0.0 ? ($difference / abs($previous)) * 100 : null;
            $summary .= 'The prior accepted valuation dated '.$context['previous_valuation_date'].' was '.$currency.' '.number_format($previous, 2, '.', ',').'. The valuation movement is '.$currency.' '.number_format($difference, 2, '.', ',');
            if ($percentage !== null) {
                $summary .= ' ('.number_format($percentage, 2, '.', ',').'%). ';
            } else {
                $summary .= '. ';
            }
            $summary .= 'This is a change in reported asset value, not a time-weighted or money-weighted investment return; it may include cash flows, market price changes, FX movements and other adjustments. ';
        } else {
            $summary .= 'No earlier accepted valuation is available for comparison, so no valuation movement is calculated. ';
        }

        $summary .= 'There are '.$context['open_operations_exceptions'].' open trading operations exceptions, including '.$context['critical_operations_exceptions'].' critical exceptions. This is an operational indicator and not a measure of investment risk or expected loss.';

        return $summary;
    }

    private function persistDraft(
        InvestmentPortfolio $portfolio,
        string $type,
        string $generationType,
        string $providerCode,
        string $modelName,
        string $promptVersion,
        string $content,
        array $context,
        User $actor,
        Request $request,
    ): FinancialInsightDraft {
        $hash = hash('sha256', json_encode($context, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($portfolio, $type, $generationType, $providerCode, $modelName, $promptVersion, $content, $context, $hash, $actor, $request): FinancialInsightDraft {
            $draft = FinancialInsightDraft::create([
                'uuid' => (string) Str::uuid(),
                'portfolio_id' => $portfolio->id,
                'insight_type' => $type,
                'generation_type' => $generationType,
                'provider_code' => $providerCode,
                'model_name' => $modelName,
                'prompt_version' => $promptVersion,
                'content' => $content,
                'source_snapshot' => $context,
                'source_hash' => $hash,
                'status' => 'draft',
                'generated_by' => $actor->id,
                'generated_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'financial.insight.draft.created', 'Financial insight draft created with source provenance.', null, [
                'insight_uuid' => $draft->uuid,
                'portfolio_uuid' => $portfolio->uuid,
                'generation_type' => $generationType,
                'provider_code' => $providerCode,
                'source_hash' => $hash,
            ]);

            return $draft;
        });
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasPermissionTo($permission) || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
    }
}
