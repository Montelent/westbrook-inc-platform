<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\CurrencyExchangeRate;
use App\Models\Role;
use App\Models\User;
use App\Services\CurrencyExchangeRateService;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CurrencyExchangeRateWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, array $roles): User
    {
        $user = User::create([
            'name' => 'FX Test User',
            'email' => $email,
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        foreach ($roles as $slug) {
            $user->roles()->attach(Role::where('slug', $slug)->firstOrFail());
        }

        return $user;
    }

    private function actors(): array
    {
        $this->seed([RolePermissionSeeder::class, CurrencySeeder::class]);

        return [
            'finance' => $this->user('fx-finance@example.test', ['finance']),
            'financeOther' => $this->user('fx-finance-other@example.test', ['finance']),
            'manager' => $this->user('fx-manager@example.test', ['management']),
            'trader' => $this->user('fx-trader@example.test', ['trader']),
        ];
    }

    private function request(): Request
    {
        return Request::create('/finance/currency-rates', 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);
    }

    private function payload(): array
    {
        return [
            'base_currency_code' => 'ngn',
            'quote_currency_code' => 'usd',
            'rate' => '1540.250000000001',
            'effective_at' => now()->format('Y-m-d H:i:s'),
            'source_type' => 'published_reference',
            'source_reference' => 'FX-REFERENCE-2026-12-29',
            'source_note' => 'Reference observation copied from the cited published source.',
        ];
    }

    private function rate(User $maker): CurrencyExchangeRate
    {
        return app(CurrencyExchangeRateService::class)->create($this->payload(), $maker, $this->request());
    }

    public function test_fx_rate_uses_explicit_base_quote_convention_and_exact_decimal_precision(): void
    {
        $actors = $this->actors();
        $rate = $this->rate($actors['finance']);

        $this->assertSame('draft', $rate->status);
        $this->assertSame('NGN', $rate->base_currency_code);
        $this->assertSame('USD', $rate->quote_currency_code);
        $this->assertSame('1540.250000000001', $rate->rate);
    }

    public function test_fx_rate_requires_independent_maker_checker_review(): void
    {
        $actors = $this->actors();
        $service = app(CurrencyExchangeRateService::class);
        $rate = $this->rate($actors['finance']);
        $submitted = $service->submit($rate->uuid, $actors['finance'], $this->request());
        $this->assertSame('in_review', $submitted->status);

        $actors['finance']->roles()->attach(Role::where('slug', 'management')->firstOrFail());
        try {
            $service->review($rate->uuid, 'verify', 'Maker cannot independently verify own rate.', $actors['finance'], $this->request());
            $this->fail('FX rate maker must not verify own rate.');
        } catch (HttpException) {
            $this->assertSame('in_review', $rate->fresh()->status);
        }

        $verified = $service->review($rate->uuid, 'verify', 'Source reference reviewed independently.', $actors['manager'], $this->request());
        $this->assertSame('verified', $verified->status);
        $this->assertSame($actors['manager']->id, $verified->reviewed_by);
    }

    public function test_rejected_rate_is_not_mutated_and_new_observation_is_required_for_correction(): void
    {
        $actors = $this->actors();
        $service = app(CurrencyExchangeRateService::class);
        $rate = $this->rate($actors['finance']);
        $service->submit($rate->uuid, $actors['finance'], $this->request());
        $rejected = $service->review($rate->uuid, 'reject', 'Source details were insufficient for verification.', $actors['manager'], $this->request());
        $this->assertSame('rejected', $rejected->status);

        $this->expectException(HttpException::class);
        $service->updateDraft($rate->uuid, $this->payload(), 'Attempted edit after rejection.', $actors['finance'], $this->request());
    }

    public function test_inactive_or_identical_currency_pairs_are_rejected(): void
    {
        $actors = $this->actors();
        $sameCurrency = $this->payload();
        $sameCurrency['quote_currency_code'] = 'NGN';
        try {
            app(CurrencyExchangeRateService::class)->create($sameCurrency, $actors['finance'], $this->request());
            $this->fail('Identical base and quote currencies must be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('currency_exchange_rates', 0);
        }

        Currency::query()->where('code', 'USD')->update(['is_active' => false]);
        $this->expectException(HttpException::class);
        app(CurrencyExchangeRateService::class)->create($this->payload(), $actors['finance'], $this->request());
    }

    public function test_only_finance_and_management_roles_can_access_fx_reference_rates(): void
    {
        $actors = $this->actors();
        $rate = $this->rate($actors['finance']);
        $actors['finance']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $actors['manager']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $actors['trader']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($actors['finance'])->get('/finance/currency-rates')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Finance/CurrencyRates')
                ->has('rates', 1)
                ->where('rates.0.uuid', $rate->uuid)
                ->where('permissions.create', true)
                ->where('permissions.review', false)
            );

        $this->actingAs($actors['manager'])->get('/finance/currency-rates')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Finance/CurrencyRates')
                ->where('permissions.create', false)
                ->where('permissions.review', true)
            );

        $this->actingAs($actors['trader'])->get('/finance/currency-rates')->assertForbidden();
    }

    public function test_postgres_rejects_direct_mutation_of_verified_rates(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-only FX rate guard.');
        }

        $actors = $this->actors();
        $service = app(CurrencyExchangeRateService::class);
        $rate = $this->rate($actors['finance']);
        $service->submit($rate->uuid, $actors['finance'], $this->request());
        $service->review($rate->uuid, 'verify', 'Source reference independently reviewed.', $actors['manager'], $this->request());

        try {
            DB::transaction(fn () => DB::table('currency_exchange_rates')->where('id', $rate->id)->update(['rate' => '1600.000000000000']));
            $this->fail('PostgreSQL must reject direct verified FX rate mutation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('currency_exchange_rates', ['id' => $rate->id, 'rate' => '1540.250000000001', 'status' => 'verified']);
        }
    }
}
