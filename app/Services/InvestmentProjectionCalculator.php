<?php

namespace App\Services;

class InvestmentProjectionCalculator
{
    public function calculate(array $input, int $minorUnits = 2): array
    {
        $initialCapital = (float) $input['initial_capital'];
        $monthlyContribution = (float) $input['monthly_contribution'];
        $annualReturnRate = (float) $input['annual_return_rate'];
        $annualFeeRate = (float) $input['annual_management_fee_rate'];
        $profitShareRate = (float) $input['profit_share_rate'];
        $months = (int) $input['duration_months'];

        $monthlyReturnRate = ($annualReturnRate / 100) / 12;
        $monthlyFeeRate = ($annualFeeRate / 100) / 12;
        $balance = $initialCapital;
        $grossBalance = $initialCapital;
        $totalManagementFees = 0.0;
        $yearlyProjection = [];

        for ($month = 1; $month <= $months; $month++) {
            $openingBalance = $balance;
            $managementFee = max(0, $openingBalance) * $monthlyFeeRate;
            $balance = $openingBalance + ($openingBalance * $monthlyReturnRate) - $managementFee + $monthlyContribution;
            $grossBalance = $grossBalance + ($grossBalance * $monthlyReturnRate) + $monthlyContribution;
            $totalManagementFees += $managementFee;

            if ($month % 12 === 0 || $month === $months) {
                $yearlyProjection[] = [
                    'month' => $month,
                    'period' => $month % 12 === 0 ? 'Year '.(int) ($month / 12) : 'Month '.$month,
                    'projected_value_before_profit_share' => round($balance, $minorUnits),
                    'gross_projected_value' => round($grossBalance, $minorUnits),
                    'cumulative_management_fees' => round($totalManagementFees, $minorUnits),
                ];
            }
        }

        $totalContributions = $initialCapital + ($monthlyContribution * $months);
        $profitBeforeProfitShare = $balance - $totalContributions;
        $profitShare = max(0, $profitBeforeProfitShare) * ($profitShareRate / 100);
        $finalProjectedValue = $balance - $profitShare;
        $netProjectedGain = $finalProjectedValue - $totalContributions;

        return [
            'currency_code' => $input['currency_code'],
            'initial_capital' => round($initialCapital, $minorUnits),
            'monthly_contribution' => round($monthlyContribution, $minorUnits),
            'duration_months' => $months,
            'annual_return_rate' => $annualReturnRate,
            'annual_management_fee_rate' => $annualFeeRate,
            'profit_share_rate' => $profitShareRate,
            'total_contributions' => round($totalContributions, $minorUnits),
            'gross_projected_value' => round($grossBalance, $minorUnits),
            'projected_value_before_profit_share' => round($balance, $minorUnits),
            'estimated_management_fees' => round($totalManagementFees, $minorUnits),
            'estimated_profit_share' => round($profitShare, $minorUnits),
            'estimated_total_fees' => round($totalManagementFees + $profitShare, $minorUnits),
            'estimated_net_gain' => round($netProjectedGain, $minorUnits),
            'final_projected_value' => round($finalProjectedValue, $minorUnits),
            'estimated_net_return_percent' => $totalContributions > 0 ? round(($netProjectedGain / $totalContributions) * 100, 4) : 0,
            'yearly_projection' => $yearlyProjection,
            'assumptions' => [
                'monthly_compounding',
                'monthly_contributions_assumed_at_month_end',
                'management_fee_applied_monthly_to_opening_balance',
                'profit_share_applied_only_to_positive_gain_after_management_fees',
                'no_tax_inflation_or_fx_adjustment',
            ],
        ];
    }
}
