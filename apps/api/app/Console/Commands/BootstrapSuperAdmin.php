<?php

namespace App\Console\Commands;

use App\Enums\PlatformRole;
use App\Enums\PlatformStaffStatus;
use App\Models\PlatformStaff;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class BootstrapSuperAdmin extends Command
{
    protected $signature = 'platform:bootstrap-super-admin';

    protected $description = 'Create the first local SaaS Super Admin';

    public function handle(): int
    {
        if (!app()->environment('local')) {
            $this->error('Bootstrap is allowed only locally.');

            return self::FAILURE;
        }

        // Prevent creating a second bootstrap Super Admin.
        if (PlatformStaff::query()
            ->where('role', PlatformRole::SuperAdmin->value)
            ->exists()) {
            $this->error('A Super Admin already exists.');

            return self::FAILURE;
        }

        if (!$this->confirm('Create the first Super Admin?', false)) {
            return self::SUCCESS;
        }

        $name = trim((string) $this->ask('Full name'));

        $email = Str::lower(
            trim((string) $this->ask('Email address'))
        );

        $password = (string) $this->secret('Password');

        $confirmation = (string) $this->secret(
            'Confirm password'
        );

        if ($password !== $confirmation) {
            $this->error('Passwords do not match.');

            return self::FAILURE;
        }

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'password' => [
                'required',
                Password::min(12)
                    ->mixedCase()
                    ->numbers()
                    ->symbols(),
            ],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        if (!$this->confirm(
            'I confirm that I control this email address.',
            false
        )) {
            $this->error('Email ownership confirmation required.');

            return self::FAILURE;
        }

        DB::transaction(function () use (
            $name,
            $email,
            $password
        ): void {
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
            ]);

            $user->forceFill([
                'email_verified_at' => now(),
            ])->save();

            $user->platformStaff()->create([
                'role' => PlatformRole::SuperAdmin->value,
                'status' => PlatformStaffStatus::Active->value,
            ]);
        });

        $this->info('Super Admin created successfully.');

        return self::SUCCESS;
    }
}
