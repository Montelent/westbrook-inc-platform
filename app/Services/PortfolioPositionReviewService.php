<?php

namespace App\Services;

use App\Models\PortfolioPositionReview;
use App\Models\PortfolioPositionSnapshot;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PortfolioPositionReviewService
{
    public function review(string $snapshotUuid, string $decision, string $note, User $actor, Request $request): PortfolioPositionReview
    {
        abort_unless($actor->hasPermissionTo('portfolio.positions.review') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
        abort_unless(in_array($decision, ['accept', 'quarantine'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($snapshotUuid, $decision, $note, $actor, $request): PortfolioPositionReview {
            $snapshot = PortfolioPositionSnapshot::query()->lockForUpdate()->where('uuid', $snapshotUuid)->firstOrFail();
            abort_unless($snapshot->recorded_by !== $actor->id, 403, 'The snapshot recorder cannot review their own record.');
            abort_unless(! $snapshot->review()->exists(), 409, 'This position snapshot already has a final review.');

            $review = PortfolioPositionReview::create([
                'uuid' => (string) Str::uuid(),
                'position_snapshot_id' => $snapshot->id,
                'decision' => $decision === 'accept' ? 'accepted' : 'quarantined',
                'note' => $note,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'portfolio.position.snapshot.'.$review->decision, 'Portfolio position snapshot review recorded.', null, [
                'snapshot_uuid' => $snapshot->uuid,
                'portfolio_uuid' => $snapshot->portfolio->uuid,
                'review_uuid' => $review->uuid,
                'decision' => $review->decision,
            ]);

            return $review;
        });
    }
}
