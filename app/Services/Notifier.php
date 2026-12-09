<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Sends notifications. A mail problem must never undo a financial operation. */
class Notifier
{
    public function admins(string $title, string $message, string $path): void
    {
        $this->send(User::whereNull('agency_id')->where('is_active', true)->get(), $title, $message, $path);
    }

    public function agency(int $agencyId, string $title, string $message, string $path): void
    {
        $users = User::where('agency_id', $agencyId)->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('name', Role::AgencyAdmin->value))
            ->get();

        $this->send($users, $title, $message, $path);
    }

    private function send(iterable $users, string $title, string $message, string $path): void
    {
        try {
            Notification::send($users, new SystemNotification($title, $message, $path));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
