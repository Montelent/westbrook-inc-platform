<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Management\TradingController;
use App\Models\TraderActivityRecord;
use App\Models\TraderMandateAssignment;
use App\Models\TraderProfile;
use App\Services\TraderActivityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TraderActivityController
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('trading.access'), 403);
        $user = $request->user();
        $profile = TraderProfile::query()->where('user_id', $user->id)->first();
        $managementRead = $user->can('trading.activity.management.read');
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', 'in:draft,in_review,verified,rejected'],
            'currency_code' => ['nullable', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        $filters['currency_code'] = isset($filters['currency_code']) ? strtoupper($filters['currency_code']) : null;

        $ownRecords = $profile
            ? TraderActivityRecord::query()->with(['mandate:id,uuid,mandate_code,name', 'assignment:id,uuid,effective_from,effective_to'])
                ->where('trader_profile_id', $profile->id)
                ->orderByDesc('trade_date')->orderByDesc('executed_at')->limit(100)->get()
            : collect();

        $managementQuery = TraderActivityRecord::query()->with([
            'profile:id,uuid,trader_code,user_id',
            'profile.user:id,name,email',
            'mandate:id,uuid,mandate_code,name',
            'assignment:id,uuid,effective_from,effective_to',
            'creator:id,name',
            'reviewer:id,name',
        ]);
        foreach (['from' => 'trade_date >= ?', 'to' => 'trade_date <= ?'] as $key => $unused) {
            if (! empty($filters[$key])) {
                $operator = $key === 'from' ? '>=' : '<=';
                $managementQuery->where('trade_date', $operator, $filters[$key]);
            }
        }
        if (! empty($filters['status'])) {
            $managementQuery->where('status', $filters['status']);
        }
        if (! empty($filters['currency_code'])) {
            $managementQuery->where('currency_code', $filters['currency_code']);
        }
        $managementRecords = $managementRead
            ? $managementQuery->orderByDesc('trade_date')->orderByDesc('executed_at')->limit(200)->get()
            : collect();

        $summary = $managementRead
            ? TraderActivityRecord::query()
                ->selectRaw('currency_code, status, COUNT(*) AS record_count')
                ->when(! empty($filters['from']), fn ($query) => $query->whereDate('trade_date', '>=', $filters['from']))
                ->when(! empty($filters['to']), fn ($query) => $query->whereDate('trade_date', '<=', $filters['to']))
                ->when(! empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
                ->when(! empty($filters['currency_code']), fn ($query) => $query->where('currency_code', $filters['currency_code']))
                ->groupBy('currency_code', 'status')->orderBy('currency_code')->orderBy('status')->get()
            : collect();

        $assignments = $profile && $profile->status === 'approved'
            ? TraderMandateAssignment::query()->with('mandate:id,uuid,mandate_code,name')
                ->where('trader_profile_id', $profile->id)->where('status', 'active')
                ->whereDate('effective_from', '<=', now()->toDateString())
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', now()->toDateString()))
                ->whereHas('mandate', fn ($query) => $query->where('status', 'approved'))
                ->orderByDesc('effective_from')->get()
            : collect();

        return Inertia::render('Portals/TraderActivity', [
            'profile' => $profile,
            'assignments' => $assignments,
            'ownRecords' => $ownRecords,
            'managementRecords' => $managementRecords,
            'summary' => $summary,
            'filters' => $filters,
            'permissions' => [
                'createOwn' => $user->can('trading.activity.create.own'),
                'submitOwn' => $user->can('trading.activity.submit.own'),
                'managementRead' => $managementRead,
                'verify' => $user->can('trading.activity.verify'),
            ],
        ]);
    }

    public function create(Request $request, TraderActivityService $service): RedirectResponse
    {
        $service->create($request->all(), $request->user(), $request);

        return back()->with('success', 'Trader activity saved as a draft.');
    }

    public function updateDraft(Request $request, string $activity, TraderActivityService $service): RedirectResponse
    {
        $data = $request->all();
        $note = $request->validate(['update_note' => ['required', 'string', 'min:8', 'max:500']])['update_note'];
        unset($data['update_note']);
        $service->updateDraft($activity, $data, $note, $request->user(), $request);

        return back()->with('success', 'Trader activity draft updated.');
    }

    public function submit(Request $request, string $activity, TraderActivityService $service): RedirectResponse
    {
        $service->submit($activity, $request->user(), $request);

        return back()->with('success', 'Activity submitted for independent source review.');
    }

    public function review(Request $request, string $activity, TraderActivityService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:verify,reject'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->review($activity, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Independent activity review recorded.');
    }
}
