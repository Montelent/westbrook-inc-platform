<?php

namespace App\\Services;

use App\\Models\\Currency;
use App\\Models\\InvestmentPortfolio;
use App\\Models\\InvestorProfile;
use App\\Models\\User;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;

class InvestmentPortfolioService
{
    public function create(array $input, User $actor, Request $request): InvestmentPortfolio
    {
        abort_unless($actor->hasPermissionTo('portfolio.manage') || $actor->hasRole('super-admin'), 403);
        abort_unless($actor->status === 'active', 403);

        $input['base_currency_code'] = is_string($input['base_currency_code'] ?? null)
            ? strtoupper(trim($input['base_currency_code']))
            : ($input['base_currency_code'] ?? null);
        $data = validator($input, [
            'investor_profile_uuid' => ['required', 'uuid', 'exists:investor_profiles,uuid'],
            'name' => ['required', 'string', 'min:2', 'max:180'],
            'mandate_type' => ['required', 'in:discretionary,advisory,model,fund'],
            'base_currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
        ])->validate();

        return DB::transaction(function () use ($data, $actor, $request): InvestmentPortfolio {
            $profile = InvestorProfile::query()->lockForUpdate()->where('uuid', $data['investor_profile_uuid'])->firstOrFail();
            abort_unless($profile->status === 'approved', 422, 'Only approved investor profiles can be assigned an investment portfolio.');
            $currency = Currency::query()->lockForUpdate()->findOrFail($data['base_currency_code']);
            abort_unless($currency->is_active, 422, 'Portfolio base currency must be active.');

            $portfolio = InvestmentPortfolio::create([
                'uuid' => (string) Str::uuid(),
                'portfolio_code' => 'WB-PF-'.strtoupper(Str::random(12)),
                'investor_profile_id' => $profile->id,
                'name' => $data['name'],
                'mandate_type' => $data['mandate_type'],
                'base_currency_code' => $currency->code,
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);

            app(GovernanceAudit::class)->record($request, $actor->id, null, 'portfolio.created', 'An investment portfolio draft was created.', null, [
                'portfolio_uuid' => $portfolio->uuid,
                'portfolio_code' => $portfolio->portfolio_code,
                'investor_profile_uuid' => $profile->uuid,
                'mandate_type' => $portfolio->mandate_type,
                'base_currency_code' => $portfolio->base_currency_code,
            ]);

            return $portfolio;
        });
    }
}
