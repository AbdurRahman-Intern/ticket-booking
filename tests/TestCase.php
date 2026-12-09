<?php

namespace Tests;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Agency;
use App\Models\User;
use App\Services\WalletService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /** Roles, mock supplier, airports and fee rules. */
    protected function seedPlatform(): void
    {
        $this->seed(RolesSeeder::class);
        $this->app['env'] = 'production'; // reference data only, no demo accounts
        // Run directly: db:seed would stop to ask for confirmation in "production".
        app(DatabaseSeeder::class)->run();
        $this->app['env'] = 'testing';
    }

    protected function makeAgency(int $balance = 0, string $name = 'Test Agency'): Agency
    {
        $agency = Agency::create([
            'code' => 'AET-'.Str::upper(Str::random(6)), 'name' => $name, 'contact_name' => 'Contact', 'email' => 'a@example.com',
            'phone' => '1', 'country' => 'Afghanistan', 'city' => 'Kabul', 'status' => 'active',
        ]);
        $agency->wallet()->create(['currency' => 'USD', 'available_minor' => 0, 'reserved_minor' => 0]);

        if ($balance > 0) {
            app(WalletService::class)->deposit($agency->load('wallet'), $balance, 'test:'.Str::uuid(), 'Test deposit');
        }

        return $agency->load('wallet');
    }

    /** @param list<string>|null $permissions null = all (agency administrator) */
    protected function makeAgencyUser(Agency $agency, ?array $permissions = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['agency_id' => $agency->id])->save();
        $user->assignRole($permissions === null ? Role::AgencyAdmin->value : Role::AgencyEmployee->value);
        $user->syncPermissions($permissions ?? array_column(Permission::cases(), 'value'));

        return $user;
    }

    protected function makeOwner(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::SuperAdmin->value);

        return $user;
    }
}
