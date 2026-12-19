<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Sends notifications. A mail problem must never undo a financial operation.
 *
 * Called after deposits, refunds and ticketing are finished, to tell platform admins
 * or an agency's admins that something needs attention or has happened.
 */
class Notifier
{
    /**
     * Notify all active platform admins (users who belong to no agency).
     *
     * @param  string  $title  short heading
     * @param  string  $message  body text
     * @param  string  $path  page in the app the notification links to
     */
    public function admins(string $title, string $message, string $path): void
    {
        // Platform staff are the users without an agency.
        $this->send(User::whereNull('agency_id')->where('is_active', true)->get(), $title, $message, $path);
    }

    /**
     * Notify the active agency admins of one agency.
     *
     * @param  int  $agencyId  the agency to notify
     * @param  string  $title  short heading
     * @param  string  $message  body text
     * @param  string  $path  page in the app the notification links to
     */
    public function agency(int $agencyId, string $title, string $message, string $path): void
    {
        // Only active users with the agency-admin role receive it.
        $users = User::where('agency_id', $agencyId)->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('name', Role::AgencyAdmin->value))
            ->get();

        $this->send($users, $title, $message, $path);
    }

    /**
     * Deliver the notification and swallow any error.
     *
     * @param  iterable  $users  the recipients
     * @param  string  $title  short heading
     * @param  string  $message  body text
     * @param  string  $path  page in the app the notification links to
     */
    private function send(iterable $users, string $title, string $message, string $path): void
    {
        // Wrapped in try/catch: a broken mail server must not make a deposit or refund fail.
        try {
            Notification::send($users, new SystemNotification($title, $message, $path));
        } catch (Throwable $exception) {
            // Log the problem for developers but let the caller carry on.
            report($exception);
        }
    }
}
