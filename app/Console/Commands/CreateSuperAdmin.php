<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Services\AgencyService;
use Database\Seeders\RolesSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/** php artisan aet:create-admin  (the safe way to create the owner in production) */
class CreateSuperAdmin extends Command
{
    protected $signature = 'aet:create-admin';

    protected $description = 'Create the platform owner account';

    public function handle(AgencyService $agencies): int
    {
        $this->call('db:seed', ['--class' => RolesSeeder::class, '--force' => true]);

        $data = ['name' => $this->ask('Name'), 'email' => $this->ask('Email'), 'password' => $this->secret('Password (12+ characters)')];
        $validator = Validator::make($data, ['name' => 'required', 'email' => 'required|email|unique:users', 'password' => 'required|min:12']);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $user = $agencies->createUser($data['name'], $data['email'], null, Role::SuperAdmin);
        $user->forceFill(['password' => $data['password'], 'email_verified_at' => now()])->save();
        $this->info('Super Admin created. Enable two-factor authentication after signing in.');

        return self::SUCCESS;
    }
}
