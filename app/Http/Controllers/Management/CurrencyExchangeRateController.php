<?php

namespace App\Http\Controllers\Management;

use App\Models\Currency;
use App\Models\CurrencyExchangeRate;
use App\Services\CurrencyExchangeRateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CurrencyExchangeRateController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('fx.rates.read'), 403);
        $filters = $request->validate([
            'base_currency_code' => ['nullable', 'regex:/^[A-Za-z]{3}$/'],
            'quote_currency_code' => ['nullable', 'regex:/^[A-Za-z]{3}$/'],
            'status' => ['nullable', 'in:draft,in_review,verified,rejected'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $filters['base_currency_code'] = isset($filters['base_currency_code']) ? strtoupper($filters['base_currency_code']) : null;
        $filters['quote_currency_code'] = isset($filters['quote_currency_code']) ? strtoupper($filters['quote_currency_code']) : null;

        $rates = CurrencyExchangeRate::query()->with([
            'baseCurrency:code,name,minor_units',
            'quoteCurrency:code,name,minor_units',
            'creator:id,name',
            'reviewer:id,name',
        ])
            ->when(! empty($filters['base_currency_code']), fn ($query) => $query->where('base_currency_code', $filters['base_currency_code']))
            ->when(! empty($filters['quote_currency_code']), fn ($query) => $query->where('quote_currency_code', $filters['quote_currency_code']))
            ->when(! empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(! empty($filters['from']), fn ($query) => $query->whereDate('effective_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($query) => $query->whereDate('effective_at', '<=', $filters['to']))
            ->orderByDesc('effective_at')->orderByDesc('created_at')->limit(200)->get();

        return Inertia::render('Finance/CurrencyRates', [
            'rates' => $rates,
            'currentUserId' => $user->id,
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name', 'minor_units']),
            'filters' => $filters,
            'permissions' => [
                'create' => $user->can('fx.rates.create'),
                'submit' => $user->can('fx.rates.submit'),
                'review' => $user->can('fx.rates.review'),
            ],
        ]);
    }

    public function create(Request $request, CurrencyExchangeRateService $service): RedirectResponse
    {
        $service->create($request->all(), $request->user(), $request);

        return back()->with('success', 'FX reference rate saved as a draft.');
    }

    public function updateDraft(Request $request, string $rate, CurrencyExchangeRateService $service): RedirectResponse
    {
        $data = $request->all();
        $note = $request->validate(['update_note' => ['required', 'string', 'min:8', 'max:500']])['update_note'];
        unset($data['update_note']);
        $service->updateDraft($rate, $data, $note, $request->user(), $request);

        return back()->with('success', 'FX reference-rate draft updated.');
    }

    public function submit(Request $request, string $rate, CurrencyExchangeRateService $service): RedirectResponse
    {
        $service->submit($rate, $request->user(), $request);

        return back()->with('success', 'FX reference rate submitted for independent review.');
    }

    public function review(Request $request, string $rate, CurrencyExchangeRateService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:verify,reject'],
            'note' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $service->review($rate, $data['decision'], $data['note'], $request->user(), $request);

        return back()->with('success', 'Independent FX reference-rate review recorded.');
    }
}
