<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class PlatformActivityNotification extends Notification
{
    public function __construct(
        public readonly string $eventKey,
        public readonly string $title,
        public readonly string $body,
        public readonly string $actionUrl,
        public readonly string $subjectType,
        public readonly string $subjectReference,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'event_key' => $this->eventKey,
            'title' => $this->title,
            'body' => $this->body,
            'action_url' => $this->actionUrl,
            'subject_type' => $this->subjectType,
            'subject_reference' => $this->subjectReference,
            'occurred_at' => now()->toIso8601String(),
        ];
    }
}
