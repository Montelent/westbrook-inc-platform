<?php

namespace Tests\\Feature;

use App\\Models\\MarketObservationReview;
use App\\Models\\Role;
use App\\Models\\User;
use App\\Services\\MarketDataObservationService;
use App\\Services\\MarketInstrumentService;
use App\\Services\\MarketObservationReviewService;
use Database\\Seeders\\CurrencySeeder;
use Database\\Seeders\\RolePermissionSeeder;
use Illuminate\\Database\\QueryException;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Hash;
use Symfony\\Component\\HttpKernel\\Exception\\HttpException;
use Tests\\TestCase;

class MarketObservationReviewTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role): User
    {
        $user = User::create([
            'name' => 'Market Review Test User',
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
            'recorder' => $this->user('market-recorder@example.test', 'risk-officer'),
            'reviewer' => $this->user('market-reviewer@example.test', 'management'),
        ];
    }

    private function observation(User $recorder): \\App\\Models\\MarketDataObservation
    {
        $instrument = app(MarketInstrumentService::class)->create([
            'symbol' => 'NVDA', 'name' => 'NVIDIA Corporation', 'asset_class' => 'equity',
            'quote_currency_code' => 'USD',
        ], $recorder, $this->request());

        return app(MarketDataObservationService::class)->record([
            'instrument_uuid' => $instrument->uuid, 'provider_code' => 'test-feed',
            'provider_reference' => 'nvda-review-'.uniqid('', true), 'quote_currency_code' => 'USD',
            'last_price' => '145.50', 'observed_at' => now()->toIso8601String(),
            'payload_hash' => hash('sha256', 'nvda-sample'),
        ], $recorder, $this->request());
    }

    public function test_observation_requires_independent_quality_review(): void
    {
        $actors = $this->actors();
        $observation = $this->observation($actors['recorder']);

        $review = app(MarketObservationReviewService::class)->review(
            $observation->uuid, 'accept', 'Provider provenance and timestamp checked.', $actors['reviewer'], $this->request()
        );

        $this->assertSame('accepted', $review->decision);
        $this->assertSame($actors['reviewer']->id, $review->reviewed_by);
        $this->assertSame('accepted', $observation->fresh()->review?->decision);
    }

    public function test_recorder_cannot_review_own_observation_and_review_is_final(): void
    {
        $actors = $this->actors();
        $observation = $this->observation($actors['recorder']);

        try {
            app(MarketObservationReviewService::class)->review(
                $observation->uuid, 'accept', 'Self review is not permitted.', $actors['recorder'], $this->request()
            );
            $this->fail('Recorder must not review their own observation.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $service = app(MarketObservationReviewService::class);
        $service->review($observation->uuid, 'quarantine', 'Provider observation has inconsistent source details.', $actors['reviewer'], $this->request());

        $this->expectException(HttpException::class);
        $service->review($observation->uuid, 'accept', 'Trying to overwrite final review.', $actors['reviewer'], $this->request());
    }

    public function test_postgres_rejects_direct_review_mutation_and_deletion(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-only market observation review guard.');
        }

        $actors = $this->actors();
        $observation = $this->observation($actors['recorder']);
        $review = app(MarketObservationReviewService::class)->review(
            $observation->uuid, 'accept', 'Provider provenance and timestamp checked.', $actors['reviewer'], $this->request()
        );

        try {
            DB::transaction(fn () => DB::table('market_observation_reviews')->where('id', $review->id)->update(['decision' => 'quarantined']));
            $this->fail('PostgreSQL must reject review mutation.');
        } catch (QueryException) {
            $this->assertDatabaseHas('market_observation_reviews', ['id' => $review->id, 'decision' => 'accepted']);
        }

        try {
            DB::transaction(fn () => DB::table('market_observation_reviews')->where('id', $review->id)->delete());
            $this->fail('PostgreSQL must reject review deletion.');
        } catch (QueryException) {
            $this->assertDatabaseHas('market_observation_reviews', ['id' => $review->id]);
        }
    }
}
