<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\PlatformActivityNotification;

class PlatformNotificationService
{
    public function send(
        User $recipient,
        string $eventKey,
        string $title,
        string $body,
        string $actionUrl,
        string $subjectType,
        string $subjectReference,
    ): void {
        if ($recipient->status !== 'active') {
            return;
        }

        abort_unless(str_starts_with($actionUrl, '/') && ! str_starts_with($actionUrl, '//'), 422, 'Notification actions must use an internal relative path.');

        $recipient->notify(new PlatformActivityNotification(
            $eventKey,
            mb_substr($title, 0, 160),
            mb_substr($body, 0, 500),
            $actionUrl,
            mb_substr($subjectType, 0, 40),
            mb_substr($subjectReference, 0, 120),
        ));
    }

    /**
     * @param  iterable<User>  $recipients
     */
    public function sendToMany(
        iterable $recipients,
        string $eventKey,
        string $title,
        string $body,
        string $actionUrl,
        string $subjectType,
        string $subjectReference,
    ): void {
        $seen = [];
        foreach ($recipients as $recipient) {
            if (isset($seen[$recipient->id])) {
                continue;
            }
            $seen[$recipient->id] = true;
            $this->send($recipient, $eventKey, $title, $body, $actionUrl, $subjectType, $subjectReference);
        }
    }
}
