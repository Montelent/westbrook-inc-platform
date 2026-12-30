<?php

namespace App\Http\Controllers\Management;

use App\Models\Currency;
use App\Models\InvestmentPortfolio;
use App\Models\PortfolioCashAccount;
use App\Services\PortfolioCashService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortfolioCashController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('portfolio.cash.read'), 403);

        return Inertia::render('Portfolios/Cash', [
            'accounts' => PortfolioCashAccount::query()
                ->with([
                    'portfolio:id,uuid,portfolio_code,name,status',
                    'currency:code,name',
                    'snapshots' => fn ($snapshots) => $snapshots->with('review')->latest('as_of_at')->limit(20),
                ])
                ->orderBy('currency_code')
                ->get(),
            'portfolios' => InvestmentPortfolio::query()->where('status', 'active')->orderBy('portfolio_code')->get(['uuid', 'portfolio_code', 'name', 'base_currency_code']),
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'permissions' => [
                'manage' => $user->can('portfolio.cash.manage'),
                'record' => $user->can('portfolio.cash.record'),
                'review' => $user->can('portfolio.cash.review'),
            ],
        ]);
    }

    public function createAccount(Request $request, PortfolioCashService $service): RedirectResponse
    {
        $service->createAccount($request->all(), $request->user(), $request);

        return back()->with('success', 'Masked portfolio cash account reference created.');
    }

    public function recordSnapshot(Request $request, string $account, PortfolioCashService $service): RedirectResponse
    {
        $service->recordSnapshot($request->all(), $account, $request->user(), $request);

        return back()->with('success', 'Cash balance snapshot recorded for independent review.');
    }

    public function reviewSnapshot(Request $request, string $snapshot, PortfolioCashService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accept,quarantine'],
            'note' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $service->reviewSnapshot($snapshot, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Cash balance review recorded.');
    }
}
