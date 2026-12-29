<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Fortify::loginView(fn () => Inertia::render('Auth/Login'));
        Fortify::requestPasswordResetLinkView(fn () => Inertia::render('Auth/ForgotPassword'));
        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('Auth/ResetPassword', ['email' => $request->email, 'token' => $request->route('token')]));
        Fortify::verifyEmailView(fn () => Inertia::render('Auth/VerifyEmail'));
        Fortify::twoFactorChallengeView(fn () => Inertia::render('Auth/TwoFactorChallenge'));
        Fortify::confirmPasswordView(fn () => Inertia::render('Auth/ConfirmPassword'));
        RateLimiter::for('login', function (Request $request): array {
            $identity = Str::transliterate(Str::lower((string) $request->input(Fortify::username())));

            return [Limit::perMinute(5)->by('login:'.$identity.'|'.$request->ip()), Limit::perMinute(20)->by('login-ip:'.$request->ip())];
        });
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by('two-factor:'.$request->session()->get('login.id').'|'.$request->ip()));
    }
}
