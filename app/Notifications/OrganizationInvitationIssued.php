<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrganizationInvitationIssued extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $organizationName)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('AgriScope organization invitation')
            ->line("You have been invited to {$this->organizationName}.")
            ->line('Sign in or register using this email address and verify it to review your invitation.')
            ->action('View my invitations', route('access-requests.index'));
    }
}
