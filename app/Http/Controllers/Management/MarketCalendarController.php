<?php

namespace App\Http\Controllers\Management;

use App\Models\Currency;
use App\Models\MarketCalendarEvent;
use App\Services\MarketCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MarketCalendarController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('market.calendar.read'), 403);
        $management = $user->can('market.calendar.manage');
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'event_type' => ['nullable', 'in:economic_release,central_bank,earnings,market_holiday,investment_maturity'],
        ]);

        $events = MarketCalendarEvent::query()
            ->with(['creator:id,name', 'review.reviewer:id,name'])
            ->when(! $management, fn ($query) => $query->where('status', 'scheduled')->whereHas('review', fn ($review) => $review->where('decision', 'accepted')))
            ->when(! empty($filters['from']), fn ($query) => $query->whereDate('scheduled_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($query) => $query->whereDate('scheduled_at', '<=', $filters['to']))
            ->when(! empty($filters['event_type']), fn ($query) => $query->where('event_type', $filters['event_type']))
            ->orderBy('scheduled_at')
            ->limit(500)
            ->get();

        return Inertia::render('MarketCalendar/Index', [
            'events' => $events,
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'filters' => $filters,
            'permissions' => [
                'manage' => $user->can('market.calendar.manage'),
                'review' => $user->can('market.calendar.review'),
            ],
        ]);
    }

    public function create(Request $request, MarketCalendarService $service): RedirectResponse
    {
        $service->create($request->all(), $request->user(), $request);

        return back()->with('success', 'Market calendar event recorded for independent review.');
    }

    public function review(Request $request, string $event, MarketCalendarService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accept,quarantine'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->review($event, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Market calendar event review recorded.');
    }

    public function cancel(Request $request, string $event, MarketCalendarService $service): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:8', 'max:1000']]);
        $service->cancel($event, $data['note'], $request->user(), $request);

        return back()->with('success', 'Market calendar event cancelled.');
    }
}
