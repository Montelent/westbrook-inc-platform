<?php

namespace Tests\\Feature;

use App\\Models\\Currency;
use App\\Models\\MarketDataObservation;
use App\\Models\\MarketInstrument;
use App\\Models\\Role;
use App\\Models\\User;
use App\\Services\\MarketDataObservationService;
use App\\Services\\MarketInstrumentService;
use Database\\Seeders\\CurrencySeeder;
use Database\\Seeders\\RolePermissionSeeder;
use Illuminate\\Database\\QueryException;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Hash;
use Tests\\TestCase;

class MarketDataFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role): User
    {
        $user = User::create([
            'name' => 'Market Data Test User',
            'email' => $email,
            'password' => Hash::make('StrongPassword!234'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->roles()->attach(Role::where('slug', $role)->firstOrFail());

        return $user;
    }

    private function request(): Request
    {
        return Request::create('/market-data', 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);
    }

    private function actors(): array
    {
        $this->seed([RolePermissionSeeder::class, CurrencySeeder::class]);

        return [
            'risk' => $this->user('market-risk@example.test', 'risk-officer'),
            'manager' => $this->user('market-manager@example.test', 'management'),
            'trader' => $this->user('market-trader@example.test', 'trader'),
        ];
    }

    public function test_market_instrument_and_immutable_observation_can_be_recorded_with_provenance(): void
    {
        $actors = $this->actors();
        $instrument = app(MarketInstrumentService::class)->create([
            'symbol' => 'aapl',
            'name' => 'Apple Inc.',
            'asset_class' => 'equity',
            'venue' => 'NASDAQ',
            'quote_currency_code' => 'usd',
            'provider_symbol' => 'AAPL.US',
        ], $actors['risk'], $this->request());

        $this->assertSame('AAPL', $instrument->symbol);
        $observation = app(MarketDataObservationService::class)->record([
            'instrument_uuid' => $instrument->uuid,
            'provider_code' => 'test-feed',
            'provider_reference' => 'quote-20261229-aapl-001',
            'quote_currency_code' => 'USD',
            'last_price' => '255.120000000000',
            'bid_price' => '255.100000000000',
            'ask_price' => '255.140000000000',
            'volume' => '12000.00000000',
            'observed_at' => now()->subMinute()->toIso8601String(),
            'payload_hash' => hash('sha256', 'sample-provider-payload'),
        ], $actors['risk'], $this->request());

        $this->assertSame('unreviewed', $observation->quality_status);
        $this->assertSame('255.120000000000', $observation->last_price);
        $this->assertSame($instrument->id, $observation->instrument_id);
        $this->assertNotNull($observation->received_at);
    }

    public function test_trader_cannot_register_instruments_or_ingest_observations(): void
    {
        $actors = $this->actors();

        $this->expectException(\\Symfony\\Component\\HttpKernel\\Exception\\HttpException::class);
        app(MarketInstrumentService::class)->create([
            'symbol' => 'MSFT', 'name' => 'Microsoft', 'asset_class' => 'equity',
            'quote_currency_code' => 'USD',
        ], $actors['trader'], $this->request());
    }

    public function test_observation_rejects_inconsistent_currency_and_invalid_bid_ask(): void
    {
        $actors = $this->actors();
        $instrument = app(MarketInstrumentService::class)->create([
            'symbol' => 'EURUSD', 'name' => 'Euro US Dollar', 'asset_class' => 'fx_pair',
            'quote_currency_code' => 'USD',
        ], $actors['risk'], $this->request());

        try {
            app(MarketDataObservationService::class)->record([
                'instrument_uuid' => $instrument->uuid, 'provider_code' => 'test-feed',
                'provider_reference' => 'quote-bad-currency', 'quote_currency_code' => 'EUR',
                'last_price' => '1.08', 'observed_at' => now()->toIso8601String(),
                'payload_hash' => hash('sha256', 'bad-currency'),
            ], $actors['risk'], $this->request());
            $this->fail('Observation quote currency must match the instrument.');
        } catch (\\Symfony\\Component\\HttpKernel\\Exception\\HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }

        $this->expectException(\\Symfony\\Component\\HttpKernel\\Exception\\HttpException::class);
        app(MarketDataObservationService::class)->record([
            'instrument_uuid' => $instrument->uuid, 'provider_code' => 'test-feed',
            'provider_reference' => 'quote-bad-spread', 'quote_currency_code' => 'USD',
            'bid_price' => '1.09', 'ask_price' => '1.08',
            'observed_at' => now()->toIso8601String(), 'payload_hash' => hash('sha256', 'bad-spread'),
        ], $actors['risk'], $this->request());
    }

    public function test_duplicate_provider_reference_and_observation_mutation_are_rejected(): void
    {
        $actors = $this->actors();
        $instrument = app(MarketInstrumentService::class)->create([
            'symbol' => 'SPX', 'name' => 'S&P 500 Index', 'asset_class' => 'index',
            'quote_currency_code' => 'USD',
        ], $actors['risk'], $this->request());
        $payload = [
            'instrument_uuid' => $instrument->uuid, 'provider_code' => 'test-feed',
            'provider_reference' => 'unique-observation-1', 'quote_currency_code' => 'USD',
            'last_price' => '6000.50', 'observed_at' => now()->toIso8601String(),
            'payload_hash' => hash('sha256', 'spx-sample'),
        ];
        $observation = app(MarketDataObservationService::class)->record($payload, $actors['risk'], $this->request());

        try {
            app(MarketDataObservationService::class)->record($payload, $actors['risk'], $this->request());
            $this->fail('Provider references must be unique.');
        } catch (QueryException) {
            $this->assertDatabaseCount('market_data_observations', 1);
        }

        $this->expectException(\\LogicException::class);
        $observation->update(['last_price' => '6100.00']);
    }

    public function test_market_data_management_screen_is_permission_gated(): void
    {
        $actors = $this->actors();
        $actors['manager']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $actors['trader']->forceFill([
            'two_factor_secret' => Crypt::encryptString('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($actors['manager'])->get('/market-data')->assertOk()
            ->assertInertia(fn ($page) => $page->component('MarketData/Index')->where('permissions.manageInstruments', false));
        $this->actingAs($actors['trader'])->get('/market-data')->assertForbidden();
    }

    public function test_postgres_rejects_direct_market_observation_mutation_and_deletion(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-only market observation guard.');
        }

        $actors = $this->actors();
        $instrument = app(MarketInstrumentService::class)->create([
            'symbol' => 'TSLA', 'name' => 'Tesla Inc.', 'asset_class' => 'equity',
            'quote_currency_code' => 'USD',
        ], $actors['risk'], $this->request());
        $observation = app(MarketDataObservationService::class)->record([
            'instrument_uuid' => $instrument->uuid, 'provider_code' => 'test-feed',
            'provider_reference' => 'tsla-postgres-guard', 'quote_currency_code' => 'USD',
            'last_price' => '450.00', 'observed_at' => now()->toIso8601String(),
            'payload_hash' => hash('sha256', 'tsla-payload'),
        ], $actors['risk'], $this->request());

        try {
            DB::transaction(fn () => DB::table('market_data_observations')->where('id', $observation->id)->update(['last_price' => '451.00']));
            $this->fail('PostgreSQL must reject direct market observation mutation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('market_data_observations', ['id' => $observation->id, 'last_price' => '450.000000000000']);
        }

        try {
            DB::transaction(fn () => DB::table('market_data_observations')->where('id', $observation->id)->delete());
            $this->fail('PostgreSQL must reject market observation deletion.');
        } catch (QueryException) {
            $this->assertDatabaseHas('market_data_observations', ['id' => $observation->id]);
        }
    }
}
