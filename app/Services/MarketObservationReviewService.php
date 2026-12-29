<?php

namespace App\\Services;

use App\\Models\\MarketDataObservation;
use App\\Models\\MarketObservationReview;
use App\\Models\\User;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;

class MarketObservationReviewService
{
    public function review(string $uuid, string $decision, string $note, User $actor, Request $request): MarketObservationReview
    {
        abort_unless($actor->hasPermissionTo('market.observations.review') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
        abort_unless(in_array($decision, ['accept', 'quarantine'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($uuid, $decision, $note, $actor, $request): MarketObservationReview {
            $observation = MarketDataObservation::query()->lockForUpdate()->where('uuid', $uuid)->firstOrFail();
            abort_unless($observation->recorded_by !== $actor->id, 403, 'The observation recorder cannot review their own observation.');
            abort_unless(! $observation->review()->exists(), 409, 'This observation already has a final quality review.');

            $review = MarketObservationReview::create([
                'uuid' => (string) Str::uuid(),
                'observation_id' => $observation->id,
                'decision' => $decision === 'accept' ? 'accepted' : 'quarantined',
                'note' => $note,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);
            app(GovernanceAudit::class)->record($request, $actor->id, null, 'market.observation.'.$review->decision, 'Market-data observation quality review recorded.', null, [
                'observation_uuid' => $observation->uuid,
                'review_uuid' => $review->uuid,
                'decision' => $review->decision,
            ]);

            return $review;
        });
    }
}
