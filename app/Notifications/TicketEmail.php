<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Emails the itinerary and ticket numbers. Passport details are never included. */
class TicketEmail extends Notification
{
    public function __construct(private Booking $booking) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $demo = $this->booking->is_demo ? 'DEMONSTRATION - NOT A VALID TICKET - ' : '';
        $mail = (new MailMessage)->subject("{$demo}Your itinerary {$this->booking->reference}")
            ->line("{$demo}Airline PNR: {$this->booking->pnr}");

        foreach ($this->booking->offer['slices'] as $slice) {
            foreach ($slice['segments'] as $s) {
                $mail->line("{$s['flightNumber']}: {$s['origin']} {$s['departAt']} to {$s['destination']} {$s['arriveAt']}");
            }
        }

        foreach ($this->booking->tickets()->with('passenger')->get() as $ticket) {
            $mail->line("{$ticket->passenger->first_name} {$ticket->passenger->last_name}: {$ticket->ticket_number}");
        }

        return $mail;
    }
}
