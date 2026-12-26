<?php

namespace App\Notifications;

use App\Models\StaffInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly StaffInvitation $invitation,
        private readonly string $plainTextToken,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('staff-invitations.accept', [
            'invitation' => $this->invitation->id,
            'token' => $this->plainTextToken,
        ]);

        return (new MailMessage)
            ->subject('Invitation to WESTBROOK INC.')
            ->greeting('You have been invited to WESTBROOK INC.')
            ->line('An authorized administrator has invited you to create your staff account.')
            ->line('This invitation expires in 48 hours and can only be used once.')
            ->action('Accept staff invitation', $url)
            ->line('Your account will remain pending until an administrator completes activation approval.')
            ->line('If you were not expecting this invitation, you can safely ignore this email.');
    }
}
