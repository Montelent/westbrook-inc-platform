<?php

namespace Database\Seeders;

use App\Models\Currency;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'NGN' => ['name' => 'Nigerian Naira', 'minor_units' => 2],
            'USD' => ['name' => 'US Dollar', 'minor_units' => 2],
            'GBP' => ['name' => 'Pound Sterling', 'minor_units' => 2],
            'EUR' => ['name' => 'Euro', 'minor_units' => 2],
        ] as $code => $attributes) {
            Currency::updateOrCreate(['code' => $code], [...$attributes, 'is_active' => true]);
        }
    }
}
