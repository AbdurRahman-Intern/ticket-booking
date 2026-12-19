<?php

namespace App\Enums;

/**
 * The life-cycle state of a Booking. The state decides what happens to the wallet money:
 * held while Pending/Reserved/Ticketing/Reconciliation, captured at Ticketed, released at
 * Failed/Cancelled and paid back at Refunded. The text after "=" is what is stored in the database.
 */
enum BookingStatus: string
{
    case Pending = 'pending';               // funds held, supplier not yet answered
    case Reserved = 'reserved';             // PNR exists, NOT yet a ticket
    case Ticketing = 'ticketing';           // issue request in flight
    case Ticketed = 'ticketed';             // confirmed, money captured
    case Reconciliation = 'reconciliation'; // supplier result unknown: do not retry
    case Failed = 'failed';                 // definitely failed, funds released
    case Cancelled = 'cancelled';           // reservation cancelled, funds released
    case Refunded = 'refunded';        // ticketed booking whose money went back to the wallet
}
