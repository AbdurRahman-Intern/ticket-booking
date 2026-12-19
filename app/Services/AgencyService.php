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

/**
 * Creating agencies and user accounts (there is no public registration).
 *
 * Every agency starts here: it gets a wallet (balance 0) that DepositService and WalletService
 * later fill and spend, plus an administrator user who is invited by email.
 */
class AgencyService
{
    /**
     * Create an agency together with its wallet, its first administrator and an optional fee rule.
     *
     * @param  array<string, mixed>  $data  validated form input
     * @return Agency the new agency
     */
    public function register(array $data): Agency
    {
        // All or nothing: no agency without a wallet and an administrator.
        [$agency, $admin] = DB::transaction(function () use ($data) {
            // Create the agency record with a generated unique code.
            $agency = Agency::create([
                'code' => 'ATA-'.Reference::code(),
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

            // Every agency needs a wallet from day one, empty, in the chosen currency (minor units).
            $agency->wallet()->create(['currency' => $data['currency'], 'available_minor' => 0, 'reserved_minor' => 0]);

            // Create the agency's administrator and give them every permission.
            $admin = $this->createUser($data['admin_name'], $data['admin_email'], $agency->id, Role::AgencyAdmin);
            $admin->syncPermissions(array_map(fn (Permission $p) => $p->value, Permission::cases()));

            // "0" is a real fee (free bookings); only a blank field uses the global rules.
            if (($data['service_fee'] ?? '') !== '') {
                // Agency-specific booking fee, stored as integer minor units via Money::parse().
                FeeRule::create([
                    'name' => "Booking fee - {$agency->name}", 'kind' => 'booking', 'scope' => 'agency', 'agency_id' => $agency->id,
                    'type' => 'fixed', 'value' => Money::parse($data['service_fee']), 'currency' => $data['currency'],
                ]);
            }

            // Record who created the agency (filed under the new agency's id).
            AuditLogger::log('agency.created', $agency->code, ['name' => $agency->name], $agency->id);

            return [$agency, $admin];
        });

        // Sent after the commit, so we never invite someone to a rolled-back account.
        $this->invite($admin);

        return $agency;
    }

    /**
     * Create a user with a role. They cannot log in until they accept the invitation.
     *
     * @param  string  $name  full name
     * @param  string  $email  email address (saved in lower case)
     * @param  int|null  $agencyId  agency they belong to, or null for platform staff
     * @param  Role  $role  the role to assign
     * @return User the saved user
     */
    public function createUser(string $name, string $email, ?int $agencyId, Role $role): User
    {
        // forceFill is used because agency_id is not mass-assignable (it must never come from a form).
        $user = (new User)->forceFill([
            'name' => $name,
            'email' => Str::lower($email),
            'agency_id' => $agencyId,
            // Unusable random password until the person follows their invitation.
            'password' => Str::password(40),
        ]);
        $user->save();
        // Give the role (a set of permissions) to the new user.
        $user->assignRole($role->value);

        return $user;
    }

    /**
     * Email the user an invitation link to choose their own password.
     *
     * Errors are caught so a mail problem does not stop account creation.
     *
     * @param  User  $user  the person to invite
     * @return bool true if the invitation was sent, false if sending failed
     */
    public function invite(User $user): bool
    {
        // Create a password-reset token and send it in the invitation email.
        try {
            $user->notify(new AccountInvitation(Password::broker()->createToken($user)));

            return true;
        } catch (Throwable $exception) {
            report($exception); // the account exists; the invitation can be resent

            return false;
        }
    }
}
