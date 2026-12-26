<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffInvitation extends Model
{
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected $fillable = ['uuid', 'name', 'email', 'role_ids', 'token_hash', 'requested_by', 'approved_by', 'status', 'reason', 'expires_at', 'accepted_at', 'sent_at'];

    protected function casts(): array
    {
        return ['role_ids' => 'array', 'expires_at' => 'datetime', 'accepted_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
