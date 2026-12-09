<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invites a new user to choose their own password. We never email passwords.
 * The link uses Laravel's expiring, single-use password reset token.
 */
class AccountInvitation extends Notification
{
    public function __construct(private string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);

        return (new MailMessage)
            ->subject('Your AET Tickets account')
            ->greeting("Hello {$notifiable->name},")
            ->line('An account has been created for you on AET Tickets.')
            ->action('Set your password', $url)
            ->line('The link expires soon. If it does, use "Forgot your password?" on the login page.');
    }
}
