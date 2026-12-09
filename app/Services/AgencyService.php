<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Agency;
use App\Models\FeeRule;
use App\Models\User;
use App\Notifications\AccountInvitation;
use App\Support\Money;
use App\Support\Reference;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

/** Creating agencies and user accounts (there is no public registration). */
class AgencyService
{
    /** @param array<string, mixed> $data validated form input */
    public function register(array $data): Agency
    {
        // All or nothing: no agency without a wallet and an administrator.
        [$agency, $admin] = DB::transaction(function () use ($data) {
            $agency = Agency::create([
                'code' => 'AET-'.Reference::code(),
                'name' => $data['name'],
                'logo_path' => $data['logo_path'] ?? null,
                'contact_name' => $data['contact_name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'country' => $data['country'],
                'city' => $data['city'],
                'address' => $data['address'] ?? null,
                'license_number' => $data['license_number'] ?? null,
                'website' => $data['website'] ?? null,
                'status' => $data['status'] ?? 'active',
                'show_publicly' => (bool) ($data['show_publicly'] ?? false),
            ]);

            $agency->wallet()->create(['currency' => $data['currency'], 'available_minor' => 0, 'reserved_minor' => 0]);

            $admin = $this->createUser($data['admin_name'], $data['admin_email'], $agency->id, Role::AgencyAdmin);
            $admin->syncPermissions(array_map(fn (Permission $p) => $p->value, Permission::cases()));

            // "0" is a real fee (free bookings); only a blank field uses the global rules.
            if (($data['service_fee'] ?? '') !== '') {
                FeeRule::create([
                    'name' => "Booking fee - {$agency->name}", 'kind' => 'booking', 'scope' => 'agency', 'agency_id' => $agency->id,
                    'type' => 'fixed', 'value' => Money::parse($data['service_fee']), 'currency' => $data['currency'],
                ]);
            }

            AuditLogger::log('agency.created', $agency->code, ['name' => $agency->name], $agency->id);

            return [$agency, $admin];
        });

        // Sent after the commit, so we never invite someone to a rolled-back account.
        $this->invite($admin);

        return $agency;
    }

    public function createUser(string $name, string $email, ?int $agencyId, Role $role): User
    {
        $user = (new User)->forceFill([
            'name' => $name,
            'email' => Str::lower($email),
            'agency_id' => $agencyId,
            // Unusable random password until the person follows their invitation.
            'password' => Str::password(40),
        ]);
        $user->save();
        $user->assignRole($role->value);

        return $user;
    }

    public function invite(User $user): bool
    {
        try {
            $user->notify(new AccountInvitation(Password::broker()->createToken($user)));

            return true;
        } catch (Throwable $exception) {
            report($exception); // the account exists; the invitation can be resent

            return false;
        }
    }
}
