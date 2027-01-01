<?php

namespace App\Providers;

use App\Auth\ActiveUserProvider;
use App\Contracts\EvidenceMalwareScanner;
use App\Services\HttpEvidenceMalwareScanner;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Auth::provider('active-eloquent', fn ($app, array $config) => new ActiveUserProvider($app['hash'], $config['model']));
        $this->app->singleton(EvidenceMalwareScanner::class, HttpEvidenceMalwareScanner::class);
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        DB::prohibitDestructiveCommands(app()->isProduction());
        Password::defaults(fn () => Password::min(14)->mixedCase()->numbers()->symbols());
        Gate::before(function (User $user, string $ability): ?bool {
            if ($user->hasRole('super-admin')) {
                return true;
            }

            return $user->hasPermissionTo($ability) ? true : null;
        });
    }
}
