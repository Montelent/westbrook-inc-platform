<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Services\InvestmentProjectionCalculator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InvestmentProjectionController
{
    public function index(): Response
    {
        return Inertia::render('Public/InvestmentProjection', [
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name', 'minor_units']),
            'inputs' => null,
            'result' => null,
        ]);
    }

    public function calculate(Request $request, InvestmentProjectionCalculator $calculator): Response
    {
        $data = $request->validate([
            'initial_capital' => ['required', 'numeric', 'gte:0', 'max:1000000000000'],
            'monthly_contribution' => ['required', 'numeric', 'gte:0', 'max:100000000000'],
            'annual_return_rate' => ['required', 'numeric', 'between:-100,100'],
            'annual_management_fee_rate' => ['required', 'numeric', 'between:0,10'],
            'profit_share_rate' => ['required', 'numeric', 'between:0,100'],
            'duration_months' => ['required', 'integer', 'between:1,600'],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)],
        ]);

        $currency = Currency::query()->where('code', $data['currency_code'])->where('is_active', true)->firstOrFail();
        $result = $calculator->calculate($data, (int) $currency->minor_units);

        return Inertia::render('Public/InvestmentProjection', [
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['code', 'name', 'minor_units']),
            'inputs' => $data,
            'result' => $result,
        ]);
    }
}
