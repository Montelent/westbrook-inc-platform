<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class CreatePlatformAdministrator extends Command
{
    protected $signature = 'platform:admin:create {email? : Administrator email address}';

    protected $description = 'Create a platform administrator interactively';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) ($this->argument('email') ?: $this->ask('Administrator email'))));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->components->error('A valid email address is required.');

            return self::FAILURE;
        }
        if (User::where('email', $email)->exists()) {
            $this->components->error('An account with that email already exists.');

            return self::FAILURE;
        }
        $name = trim((string) $this->ask('Administrator full name'));
        if ($name === '') {
            $this->components->error('A name is required.');

            return self::FAILURE;
        }
        $password = (string) $this->secret('Choose a strong password (minimum 14 characters)');
        $confirmation = (string) $this->secret('Confirm password');
        $validator = validator(['password' => $password], ['password' => ['required', Password::min(14)->mixedCase()->numbers()->symbols()]]);
        if ($validator->fails() || ! hash_equals($password, $confirmation)) {
            $this->components->error($validator->errors()->first('password') ?: 'Passwords do not match.');

            return self::FAILURE;
        }
        $role = Role::where('slug', 'super-admin')->first();
        if (! $role) {
            $this->components->error('System roles are missing. Run the RolePermissionSeeder first.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($email, $name, $password, $role): void {
            $user = User::create(['name' => $name, 'email' => $email, 'password' => Hash::make($password), 'status' => 'active', 'email_verified_at' => now()]);
            $user->roles()->attach($role);
        });
        $this->components->info('Administrator created. Configure and confirm TOTP before accessing privileged workspaces.');

        return self::SUCCESS;
    }
}
