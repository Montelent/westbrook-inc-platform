<?php

namespace App\\Services;

use App\\Models\\AuditLog;
use Illuminate\\Http\\Request;

class GovernanceAudit
{
    public function record(Request $request, ?int $actorId, ?int $subjectId, string $event, ?string $reason, ?array $before = null, ?array $after = null): AuditLog
    {
        return AuditLog::create([
            'actor_id' => $actorId,
            'subject_id' => $subjectId,
            'event' => $event,
            'reason' => $reason,
            'before_state' => $before,
            'after_state' => $after,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'occurred_at' => now(),
        ]);
    }
}
