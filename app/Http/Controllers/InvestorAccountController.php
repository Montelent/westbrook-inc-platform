<?php

namespace App\Http\Controllers;

use App\Models\InvestorProfile;
use App\Models\User;
use App\Services\InvestorAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvestorAccountController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('investor.portal.access'), 403);
        $profile = InvestorProfile::query()->with('reviewer:id,name')->where('user_id', $user->id)->first();

        $filters = $request->validate(['status' => ['nullable', 'in:draft,in_review,approved,rejected,suspended']]);\n\n        $managementProfiles = $user->can('investor.profiles.read')
            ? InvestorProfile::query()->with(['user:id,name,email', 'reviewer:id,name'])
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->orderByRaw("CASE WHEN status = 'in_review' THEN 0 WHEN status = 'draft' THEN 1 ELSE 2 END")
                ->orderByDesc('created_at')->paginate(25)->withQueryString()
            : null;

        $reviewers = $user->can('investor.profiles.review')
            ? User::query()->where('status', 'active')->select(['id', 'name'])->orderBy('name')->get()
            : [];

        return Inertia::render('Portals/Investor', [
            'profile' => $profile,
            'managementProfiles' => $managementProfiles,
            'reviewers' => $reviewers,
            'permissions' => [
                'create' => $user->can('investor.profile.create.own'),
                'submit' => $user->can('investor.profile.submit.own'),
                'managementRead' => $user->can('investor.profiles.read'),
                'review' => $user->can('investor.profiles.review'),
                'suspend' => $user->can('investor.profiles.suspend'),
            ],
        ]);
    }

    public function create(Request $request, InvestorAccountService $service): RedirectResponse
    {
        $service->createProfile($request->all(), $request->user(), $request);

        return back()->with('success', 'Investor profile saved as a draft.');
    }

    public function update(Request $request, string $profile, InvestorAccountService $service): RedirectResponse
    {
        $data = $request->validate([
            'investor_type' => ['required', 'in:individual,institutional'],
            'legal_name' => ['required', 'string', 'min:2', 'max:180'],
            'organisation_name' => ['nullable', 'string', 'max:180', 'required_if:investor_type,institutional'],
            'country_code' => ['required', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            'contact_phone' => ['required', 'string', 'min:7', 'max:32'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->updateDraft($profile, $data, $data['note'], $request->user(), $request);

        return back()->with('success', 'Investor profile draft updated.');
    }

    public function submit(Request $request, string $profile, InvestorAccountService $service): RedirectResponse
    {
        $service->submit($profile, $request->user(), $request);

        return back()->with('success', 'Investor profile submitted for management review.');
    }

    public function review(Request $request, string $profile, InvestorAccountService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->review($profile, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Investor profile review recorded.');
    }

    public function suspend(Request $request, string $profile, InvestorAccountService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:500']]);
        $service->suspend($profile, $data['reason'], $request->user(), $request);

        return back()->with('success', 'Investor profile suspended.');
    }
}
