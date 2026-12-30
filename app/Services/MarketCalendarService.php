<?php

namespace App\Services;

use App\Models\MarketCalendarEvent;
use App\Models\MarketCalendarEventReview;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class MarketCalendarService
{
    public function create(array $input, User $actor, Request $request): MarketCalendarEvent
    {
        $this->authorize($actor, 'market.calendar.manage');
        $data = validator($input, [
            'event_type' => ['required', 'in:economic_release,central_bank,earnings,market_holiday,investment_maturity'],
            'title' => ['required', 'string', 'min:3', 'max:180'],
            'description' => ['required', 'string', 'min:8', 'max:1000'],
            'country_code' => ['nullable', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'currency_code' => ['nullable', 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)],
            'scheduled_at' => ['required', 'date'],
            'is_all_day' => ['required', 'boolean'],
            'impact' => ['required', 'in:low,medium,high,critical'],
            'source_type' => ['required', 'in:manual,public_notice,provider_report'],
            'source_reference' => ['required', 'string', 'min:2', 'max:180'],
            'payload_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): MarketCalendarEvent {
            $event = MarketCalendarEvent::create([
                'uuid' => (string) Str::uuid(),
                'event_type' => $data['event_type'],
                'title' => trim($data['title']),
                'description' => trim($data['description']),
                'country_code' => isset($data['country_code']) ? strtoupper($data['country_code']) : null,
                'currency_code' => isset($data['currency_code']) ? strtoupper($data['currency_code']) : null,
                'scheduled_at' => $data['scheduled_at'],
                'is_all_day' => (bool) $data['is_all_day'],
                'impact' => $data['impact'],
                'source_type' => $data['source_type'],
                'source_reference' => trim($data['source_reference']),
                'payload_hash' => $data['payload_hash'],
                'status' => 'scheduled',
                'created_by' => $actor->id,
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'market.calendar.event.created', 'Market calendar event recorded for independent review.', null, [
                'event_uuid' => $event->uuid,
                'event_type' => $event->event_type,
                'scheduled_at' => $event->scheduled_at->toIso8601String(),
                'source_reference' => $event->source_reference,
            ]);

            return $event;
        });
    }

    public function review(string $eventUuid, string $decision, string $note, User $actor, Request $request): MarketCalendarEventReview
    {
        $this->authorize($actor, 'market.calendar.review');
        abort_unless(in_array($decision, ['accept', 'quarantine'], true), 422);
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A review note of at least 8 characters is required.');

        return DB::transaction(function () use ($eventUuid, $decision, $note, $actor, $request): MarketCalendarEventReview {
            $event = MarketCalendarEvent::query()->lockForUpdate()->where('uuid', $eventUuid)->firstOrFail();
            abort_unless($event->created_by !== $actor->id, 403, 'The event creator cannot review their own event.');
            abort_unless(! $event->review()->exists(), 409, 'This calendar event already has a final review.');

            $review = MarketCalendarEventReview::create([
                'uuid' => (string) Str::uuid(),
                'market_calendar_event_id' => $event->id,
                'decision' => $decision === 'accept' ? 'accepted' : 'quarantined',
                'note' => trim($note),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'market.calendar.event.'.$review->decision, 'Independent market calendar event review recorded.', null, [
                'event_uuid' => $event->uuid,
                'review_uuid' => $review->uuid,
                'decision' => $review->decision,
            ]);

            return $review;
        });
    }

    public function cancel(string $eventUuid, string $note, User $actor, Request $request): MarketCalendarEvent
    {
        $this->authorize($actor, 'market.calendar.manage');
        abort_unless(strlen(trim($note)) >= 8 && strlen($note) <= 1000, 422, 'A cancellation note of at least 8 characters is required.');

        return DB::transaction(function () use ($eventUuid, $note, $actor, $request): MarketCalendarEvent {
            $event = MarketCalendarEvent::query()->lockForUpdate()->where('uuid', $eventUuid)->firstOrFail();
            abort_unless($event->status === 'scheduled', 409, 'Only scheduled calendar events can be cancelled.');
            $event->forceFill(['status' => 'cancelled'])->save();

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'market.calendar.event.cancelled', 'Market calendar event cancelled.', null, [
                'event_uuid' => $event->uuid,
                'cancellation_note' => trim($note),
            ]);

            return $event;
        });
    }

    private function authorize(User $actor, string $permission): void
    {
        abort_unless($actor->hasPermissionTo($permission) || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);
    }
}
