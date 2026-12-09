<?php

namespace App\Enums;

enum BookingStatus: string
{
    case Pending = 'pending';               // funds held, supplier not yet answered
    case Reserved = 'reserved';             // PNR exists, NOT yet a ticket
    case Ticketing = 'ticketing';           // issue request in flight
    case Ticketed = 'ticketed';             // confirmed, money captured
    case Reconciliation = 'reconciliation'; // supplier result unknown: do not retry
    case Failed = 'failed';                 // definitely failed, funds released
    case Cancelled = 'cancelled';           // reservation cancelled, funds released
    case Refunded = 'refunded';
}
