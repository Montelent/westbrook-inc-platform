<?php

use Laravel\Fortify\Features;

return [
    'guard' => env('FORTIFY_GUARD', 'web'), 'passwords' => env('FORTIFY_PASSWORDS', 'users'),
    'username' => env('FORTIFY_USERNAME', 'email'), 'email' => env('FORTIFY_EMAIL', 'email'),
    'lowercase_usernames' => true, 'home' => '/dashboard', 'prefix' => '', 'domain' => null,
    'middleware' => ['web'], 'views' => true,
    'limiters' => ['login' => 'login', 'two-factor' => 'two-factor'],
    'features' => [
        Features::resetPasswords(),
        Features::emailVerification(),
        Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
    ],
];
