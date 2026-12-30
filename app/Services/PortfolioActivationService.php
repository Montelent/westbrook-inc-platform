<?php

namespace App\Services;

use App\Models\InvestmentPortfolio;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PortfolioActivationService
{
    public function submit(string $portfolioUuid, User $actor, Request $request): InvestmentPortfolio
    {
        abort_unless($actor->hasPermissionTo('portfolio.manage') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);

        return DB::transaction(function () use ($portfolioUuid, $actor, $request): InvestmentPortfolio {
            $portfolio = InvestmentPortfolio::query()->lockForUpdate()->where('uuid', $portfolioUuid)->firstOrFail();
            abort_unless(in_array($portfolio->status, ['draft', 'rejected'], true), 409, 'Only draft or rejected portfolios can be submitted.');
            $portfolio->forceFill([
                'status' => 'in_review',
                'submitted_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'portfolio.submitted', 'Investment portfolio submitted for independent approval.', null, [
                'portfolio_uuid' => $portfolio->uuid,
                'portfolio_code' => $portfolio->portfolio_code,
            ]);

            return $portfolio;
        });
    }

    public function review(string $portfolioUuid, string $decision, string $note, User $actor, Request $request): InvestmentPortfolio
    {
        abort_unless($actor->hasPermissionTo('portfolio.approve') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($portfolioUuid, $decision, $note, $actor, $request): InvestmentPortfolio {
            $portfolio = InvestmentPortfolio::query()->lockForUpdate()->where('uuid', $portfolioUuid)->firstOrFail();
            abort_unless($portfolio->status === 'in_review', 409, 'Only submitted portfolios can be reviewed.');
            abort_unless($portfolio->created_by !== $actor->id, 403, 'The portfolio creator cannot approve their own portfolio.');

            $portfolio->forceFill([
                'status' => $decision === 'approve' ? 'active' : 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'portfolio.'.$portfolio->status, 'Investment portfolio approval decision recorded.', null, [
                'portfolio_uuid' => $portfolio->uuid,
                'portfolio_code' => $portfolio->portfolio_code,
                'decision' => $portfolio->status,
            ]);

            return $portfolio;
        });
    }
}
