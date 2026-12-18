<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PublicDemoCredentials extends Notification
{
    /** @param array<string, string> $passwords */
    public function __construct(public array $passwords, public string $mailer) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->mailer($this->mailer)
            ->subject('AgriScope initial account credentials')
            ->line('The following initial AgriScope accounts have been created. Keep these credentials private.');

        foreach ($this->passwords as $name => $password) {
            $message->line("{$name}@example.test: {$password}");
        }

        return $message->action('Sign in to AgriScope', route('login'));
    }
}
