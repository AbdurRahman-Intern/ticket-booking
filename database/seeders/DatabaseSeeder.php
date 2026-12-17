<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Agency;
use App\Models\Airline;
use App\Models\Airport;
use App\Models\Announcement;
use App\Models\FeeRule;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AgencyService;
use App\Services\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Reference data plus DEMO accounts. Demo accounts are never created in production.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesSeeder::class);
        $this->referenceData();

        if (app()->isProduction()) {
            $this->command?->warn('Production: no demo accounts. Run php artisan aet:create-admin');

            return;
        }

        if (User::where('email', 'owner@aet.test')->exists()) {
            return; // already seeded
        }

        // Taken from .env, or generated and printed once. Never hard-coded.
        $password = env('DEMO_PASSWORD') ?: Str::password(14, symbols: false);

        $this->account('Platform Owner', 'owner@aet.test', null, Role::SuperAdmin, $password);

        $kabul = $this->agency('Demo Kabul Travel', 'Kabul', 'ATA-DEMO01');
        $herat = $this->agency('Demo Herat Voyages', 'Herat', 'ATA-DEMO02');

        $admin = $this->account('Kabul Admin', 'admin@kabul.test', $kabul->id, Role::AgencyAdmin, $password);
        $admin->syncPermissions(array_column(Permission::cases(), 'value'));
        $employee = $this->account('Kabul Employee', 'staff@kabul.test', $kabul->id, Role::AgencyEmployee, $password);
        $employee->syncPermissions(['flights.search', 'bookings.view', 'bookings.create', 'passengers.manage']);
        $other = $this->account('Herat Admin', 'admin@herat.test', $herat->id, Role::AgencyAdmin, $password);
        $other->syncPermissions(array_column(Permission::cases(), 'value'));

        // Opening balances go through the ledger, like any real money.
        app(WalletService::class)->deposit($kabul, 500_000, 'seed:kabul', 'Demo opening deposit');
        app(WalletService::class)->deposit($herat, 150_000, 'seed:herat', 'Demo opening deposit');

        Announcement::create(['title' => 'Welcome to ATAFlights', 'body' => 'All flights currently shown are demonstration data.']);

        $this->command?->info("Demo accounts: owner@aet.test, admin@kabul.test, staff@kabul.test, admin@herat.test");
        $this->command?->info("Demo password: {$password}");
    }

    private function referenceData(): void
    {
        Supplier::firstOrCreate(['code' => 'mock'], ['name' => 'Demonstration Provider', 'driver' => 'mock', 'is_active' => true]);
        // Duffel is installed but OFF and has no credentials: an owner adds their own test token in the admin area.
        Supplier::firstOrCreate(['code' => 'duffel'], ['name' => 'Duffel', 'driver' => 'duffel', 'base_url' => 'https://api.duffel.com', 'auth_method' => 'api_key', 'environment' => 'sandbox', 'is_active' => false]);

        $airports = [
            ['KBL', 'Kabul International', 'Kabul', 'Afghanistan'], ['KDH', 'Ahmad Shah Baba International', 'Kandahar', 'Afghanistan'],
            ['HEA', 'Herat International', 'Herat', 'Afghanistan'], ['MZR', 'Mazar-e-Sharif International', 'Mazar-e-Sharif', 'Afghanistan'],
            ['DXB', 'Dubai International', 'Dubai', 'United Arab Emirates'], ['SHJ', 'Sharjah International', 'Sharjah', 'United Arab Emirates'],
            ['DOH', 'Hamad International', 'Doha', 'Qatar'], ['IST', 'Istanbul Airport', 'Istanbul', 'Turkey'],
            ['DEL', 'Indira Gandhi International', 'Delhi', 'India'], ['ISB', 'Islamabad International', 'Islamabad', 'Pakistan'],
            ['IKA', 'Imam Khomeini International', 'Tehran', 'Iran'], ['TAS', 'Tashkent International', 'Tashkent', 'Uzbekistan'],
            ['JED', 'King Abdulaziz International', 'Jeddah', 'Saudi Arabia'], ['FRA', 'Frankfurt Airport', 'Frankfurt', 'Germany'],
            ['LHR', 'Heathrow', 'London', 'United Kingdom'],
        ];
        foreach ($airports as [$code, $name, $city, $country]) {
            Airport::firstOrCreate(['iata_code' => $code], compact('name', 'city', 'country'));
        }

        $this->call(DuffelTestAirportsSeeder::class);

        foreach (['X1' => 'Demo Silk Air', 'X2' => 'Demo Pamir Airways', 'X3' => 'Demo Caspian Wings', 'X4' => 'Demo Gulf Connect'] as $code => $name) {
            Airline::firstOrCreate(['iata_code' => $code], ['name' => $name]);
        }

        FeeRule::firstOrCreate(['name' => 'Standard booking fee'], ['kind' => 'booking', 'scope' => 'global', 'type' => 'fixed', 'value' => 500, 'currency' => 'USD']);
        FeeRule::firstOrCreate(['name' => 'Standard booking fee (AFN)'], ['kind' => 'booking', 'scope' => 'global', 'type' => 'fixed', 'value' => 35000, 'currency' => 'AFN']);
    }

    private function agency(string $name, string $city, string $code): Agency
    {
        $agency = Agency::create([
            'code' => $code, 'name' => $name, 'city' => $city, 'country' => 'Afghanistan', 'contact_name' => 'Demo Contact',
            'email' => Str::slug($name).'@example.com', 'phone' => '+93 000 000 000', 'status' => 'active', 'show_publicly' => true,
        ]);
        $agency->wallet()->create(['currency' => 'USD', 'available_minor' => 0, 'reserved_minor' => 0]);

        return $agency->load('wallet');
    }

    private function account(string $name, string $email, ?int $agencyId, Role $role, string $password): User
    {
        $user = app(AgencyService::class)->createUser($name, $email, $agencyId, $role);
        $user->forceFill(['password' => $password, 'email_verified_at' => now()])->save();

        return $user;
    }
}
