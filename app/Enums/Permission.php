<?php

namespace App\Enums;

/**
 * Every ability an agency user can hold. Agency administrators get all of them;
 * employees get only the ones their administrator ticks.
 */
enum Permission: string
{
    case SearchFlights = 'flights.search';
    case ManagePassengers = 'passengers.manage';
    case ViewBookings = 'bookings.view';
    case CreateBookings = 'bookings.create';
    case IssueTickets = 'tickets.issue';
    case PrintTickets = 'tickets.print';
    case ViewWallet = 'wallet.view';
    case RegisterDeposits = 'deposits.create';
    case RequestRefunds = 'refunds.request';
    case ManageEmployees = 'employees.manage';
    case ViewReports = 'reports.view';
    case ManageAgency = 'agency.manage';

    /**
     * A readable name for screens, made from the case name ("ViewWallet" -> "View wallet").
     *
     * @return string the label
     */
    public function label(): string
    {
        // Put a space before every capital letter except the first, then lower-case and capitalise.
        return ucfirst(strtolower(preg_replace('/(?<!^)[A-Z]/', ' $0', $this->name)));
    }

    /**
     * Permissions an administrator may delegate to an employee.
     *
     * Managing employees, managing the agency and registering deposits (money) are reserved for admins.
     *
     * @return list<self> the permissions that can be given to employees
     */
    public static function delegable(): array
    {
        // Take every case, drop the three admin-only ones, and renumber the list.
        return array_values(array_filter(self::cases(), fn (self $p) => ! in_array($p, [self::ManageEmployees, self::ManageAgency, self::RegisterDeposits], true)));
    }
}
