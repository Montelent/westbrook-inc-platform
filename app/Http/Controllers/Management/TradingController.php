<?php

namespace App\Http\Controllers\Management;

use App\Models\TraderMandateAssignment;
use App\Models\TraderProfile;
use App\Models\TradingMandate;
use App\Models\InvestmentPortfolio;
use App\Services\TraderPortalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TradingController
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('trading.access'), 403);
        $user = $request->user();
        $profile = TraderProfile::query()->with('reviewer:id,name')->where('user_id', $user->id)->first();
        $assignments = $profile && $profile->status === 'approved'
            ? TraderMandateAssignment::query()->with(['mandate:id,uuid,mandate_code,name,description,strategy_reference,permitted_instruments,effective_from,effective_to,status', 'portfolio:id,uuid,portfolio_code,name,base_currency_code,status'])
                ->where('trader_profile_id', $profile->id)
                ->where('status', 'active')
                ->whereHas('portfolio', fn ($query) => $query->where('status', 'active'))
                ->whereDate('effective_from', '<=', now()->toDateString())
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', now()->toDateString()))
                ->whereHas('mandate', fn ($query) => $query->where('status', 'approved'))
                ->orderByDesc('effective_from')->get()
            : collect();

        $management = $user->can('trading.management.read');

        return Inertia::render('Portals/Trading', [
            'profile' => $profile,
            'myAssignments' => $assignments,
            'managementProfiles' => $management
                ? TraderProfile::query()->with(['user:id,name,email', 'reviewer:id,name'])->orderByDesc('created_at')->get()
                : [],
            'portfolios' => $management
                ? InvestmentPortfolio::query()->where('status', 'active')->orderBy('portfolio_code')->get(['id', 'uuid', 'portfolio_code', 'name', 'base_currency_code'])
                : [],
            'mandates' => $management
                ? TradingMandate::query()->with(['creator:id,name', 'reviewer:id,name'])->withCount('assignments')->orderByDesc('created_at')->get()
                : [],
            'managementAssignments' => $management
                ? TraderMandateAssignment::query()->with([
                    'profile:id,uuid,trader_code,user_id,status',
                    'profile.user:id,name,email',
                    'mandate:id,uuid,mandate_code,name,status',
                    'portfolio:id,uuid,portfolio_code,name,base_currency_code,status',
                    'creator:id,name',
                    'reviewer:id,name',
                ])->orderByDesc('created_at')->get()
                : [],
            'permissions' => [
                'createProfile' => $user->can('trading.profile.create.own'),
                'submitProfile' => $user->can('trading.profile.submit.own'),
                'managementRead' => $management,
                'profileReview' => $user->can('trading.profiles.review'),
                'profileSuspend' => $user->can('trading.profiles.suspend'),
                'mandateManage' => $user->can('trading.mandates.manage'),
                'mandateReview' => $user->can('trading.mandates.review'),
                'assignmentManage' => $user->can('trading.assignments.manage'),
                'assignmentReview' => $user->can('trading.assignments.review'),
            ],
        ]);
    }

    public function createProfile(Request $request, TraderPortalService $service): RedirectResponse
    {
        $service->createProfile($request->all(), $request->user(), $request);

        return back()->with('success', 'Trader profile saved as a draft.');
    }

    public function reviseProfile(Request $request, string $profile, TraderPortalService $service): RedirectResponse
    {
        $data = $request->validate([
            'specialization' => ['required', 'string', 'min:3', 'max:120'],
            'experience_summary' => ['required', 'string', 'min:8', 'max:1000'],
            'strategy_description' => ['required', 'string', 'min:8', 'max:1000'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->reviseRejectedProfile($profile, $data, $data['note'], $request->user(), $request);

        return back()->with('success', 'Rejected trader profile revised as a new draft.');
    }

    public function updateDraftProfile(Request $request, string $profile, TraderPortalService $service): RedirectResponse
    {
        $data = $request->validate([
            'specialization' => ['required', 'string', 'min:3', 'max:120'],
            'experience_summary' => ['required', 'string', 'min:8', 'max:1000'],
            'strategy_description' => ['required', 'string', 'min:8', 'max:1000'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->updateDraftProfile($profile, $data, $data['note'], $request->user(), $request);

        return back()->with('success', 'Trader profile draft updated.');
    }

    public function submitProfile(Request $request, string $profile, TraderPortalService $service): RedirectResponse
    {
        $service->submitProfile($profile, $request->user(), $request);

        return back()->with('success', 'Trader profile submitted for independent review.');
    }

    public function reviewProfile(Request $request, string $profile, TraderPortalService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->reviewProfile($profile, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Trader profile review recorded.');
    }

    public function suspendProfile(Request $request, string $profile, TraderPortalService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:500']]);
        $service->suspendProfile($profile, $data['reason'], $request->user(), $request);

        return back()->with('success', 'Trader profile suspended.');
    }

    public function createMandate(Request $request, TraderPortalService $service): RedirectResponse
    {
        $service->createMandate($request->all(), $request->user(), $request);

        return back()->with('success', 'Trading mandate saved as a draft.');
    }

    public function updateDraftMandate(Request $request, string $mandate, TraderPortalService $service): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['required', 'string', 'min:8', 'max:1000'],
            'strategy_reference' => ['nullable', 'string', 'max:160'],
            'permitted_instruments' => ['required', 'array', 'min:1', 'max:50'],
            'permitted_instruments.*' => ['required', 'string', 'min:1', 'max:40'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->updateDraftMandate($mandate, $data, $data['note'], $request->user(), $request);

        return back()->with('success', 'Trading mandate draft updated.');
    }

    public function submitMandate(Request $request, string $mandate, TraderPortalService $service): RedirectResponse
    {
        $service->submitMandate($mandate, $request->user(), $request);

        return back()->with('success', 'Trading mandate submitted for independent approval.');
    }

    public function reviewMandate(Request $request, string $mandate, TraderPortalService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->reviewMandate($mandate, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Trading mandate review recorded.');
    }

    public function retireMandate(Request $request, string $mandate, TraderPortalService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:500']]);
        $service->retireMandate($mandate, $data['reason'], $request->user(), $request);

        return back()->with('success', 'Trading mandate retired.');
    }

    public function createAssignment(Request $request, TraderPortalService $service): RedirectResponse
    {
        $service->createAssignment($request->all(), $request->user(), $request);

        return back()->with('success', 'Trader mandate assignment saved as a draft.');
    }

    public function updateDraftAssignment(Request $request, string $assignment, TraderPortalService $service): RedirectResponse
    {
        $data = $request->validate([
            'profile_uuid' => ['required', 'uuid', 'exists:trader_profiles,uuid'],
            'mandate_uuid' => ['required', 'uuid', 'exists:trading_mandates,uuid'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->updateDraftAssignment($assignment, $data, $data['note'], $request->user(), $request);

        return back()->with('success', 'Trader mandate assignment draft updated.');
    }

    public function submitAssignment(Request $request, string $assignment, TraderPortalService $service): RedirectResponse
    {
        $service->submitAssignment($assignment, $request->user(), $request);

        return back()->with('success', 'Trader mandate assignment submitted for independent review.');
    }

    public function reviewAssignment(Request $request, string $assignment, TraderPortalService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->reviewAssignment($assignment, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Trader mandate assignment review recorded.');
    }

    public function revokeAssignment(Request $request, string $assignment, TraderPortalService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:500']]);
        $service->revokeAssignment($assignment, $data['reason'], $request->user(), $request);

        return back()->with('success', 'Trader mandate assignment revoked.');
    }
}
