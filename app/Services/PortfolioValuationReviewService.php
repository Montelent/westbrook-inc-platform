<?php

namespace App\Services;

use App\Models\PortfolioValuationReview;
use App\Models\PortfolioValuationRun;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PortfolioValuationReviewService
{
    public function review(string $runUuid, string $decision, string $note, User $actor, Request $request): PortfolioValuationReview
    {
        abort_unless($actor->hasPermissionTo('portfolio.valuation.review') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
        abort_unless(in_array($decision, ['accept', 'quarantine'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($runUuid, $decision, $note, $actor, $request): PortfolioValuationReview {
            $run = PortfolioValuationRun::query()->lockForUpdate()->where('uuid', $runUuid)->firstOrFail();
            abort_unless($run->status === 'complete', 422, 'Only complete valuation runs can receive independent review.');
            abort_unless($run->created_by !== $actor->id, 403, 'The valuation-run creator cannot review their own run.');
            abort_unless(! $run->review()->exists(), 409, 'This valuation run already has a final review.');

            $review = PortfolioValuationReview::create([
                'uuid' => (string) Str::uuid(),
                'valuation_run_id' => $run->id,
                'decision' => $decision === 'accept' ? 'accepted' : 'quarantined',
                'note' => $note,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'portfolio.valuation.'.$review->decision, 'Independent indicative valuation review recorded.', null, [
                'portfolio_uuid' => $run->portfolio->uuid,
                'valuation_run_uuid' => $run->uuid,
                'review_uuid' => $review->uuid,
                'decision' => $review->decision,
            ]);

            return $review;
        });
    }
}
