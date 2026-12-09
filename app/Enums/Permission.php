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

    public function label(): string
    {
        return ucfirst(strtolower(preg_replace('/(?<!^)[A-Z]/', ' $0', $this->name)));
    }

    /** Permissions an administrator may delegate to an employee. @return list<self> */
    public static function delegable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $p) => ! in_array($p, [self::ManageEmployees, self::ManageAgency, self::RegisterDeposits], true)));
    }
}
