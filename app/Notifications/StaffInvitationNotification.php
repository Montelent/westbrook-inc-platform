<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $acceptUrl,
        public readonly string $inviterName,
        public readonly string $expiresAt,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Invitation to WESTBROOK INC.')
            ->greeting('You have been invited to WESTBROOK INC.')
            ->line('An authorized administrator has provisioned access for this email address.')
            ->line('Invited by: '.$this->inviterName)
            ->action('Accept invitation', $this->acceptUrl)
            ->line('This single-use invitation expires '.$this->expiresAt.'.')
            ->line('If you were not expecting this invitation, you can ignore this email.');
    }
}
