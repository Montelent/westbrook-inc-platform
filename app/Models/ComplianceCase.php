<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class ComplianceCase extends Model
{
    protected $fillable = [
        'uuid', 'case_code', 'category', 'subject_type', 'subject_reference', 'title', 'summary', 'severity', 'status',
        'created_by', 'assigned_to', 'assigned_by', 'assigned_at', 'assignment_note',
        'status_changed_by', 'status_changed_at', 'status_change_note', 'closed_by', 'closed_at', 'closure_note',
    ];

    protected function casts(): array
    {
        return ['assigned_at' => 'datetime', 'status_changed_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (ComplianceCase $case): void {
            $original = $case->getOriginal('status');
            $dirty = array_keys($case->getDirty());
            $assignment = $original !== 'closed' && $case->status === $original
                && $case->assigned_to !== null && $case->assigned_by !== null && $case->assigned_at !== null
                && strlen(trim((string) $case->assignment_note)) >= 8
                && count(array_diff($dirty, ['assigned_to', 'assigned_by', 'assigned_at', 'assignment_note', 'updated_at'])) === 0;
            $allowedTransitions = [
                'open' => ['in_review'],
                'in_review' => ['awaiting_information', 'resolved'],
                'awaiting_information' => ['in_review', 'resolved'],
            ];
            $progression = in_array($case->status, $allowedTransitions[$original] ?? [], true)
                && $case->status_changed_by !== null && $case->status_changed_by === $case->assigned_to && $case->status_changed_at !== null
                && strlen(trim((string) $case->status_change_note)) >= 8
                && count(array_diff($dirty, ['status', 'status_changed_by', 'status_changed_at', 'status_change_note', 'updated_at'])) === 0;
            $closure = $original === 'resolved' && $case->status === 'closed'
                && $case->closed_by !== null && $case->closed_by !== $case->created_by
                && ($case->assigned_to === null || $case->closed_by !== $case->assigned_to)
                && $case->closed_at !== null && strlen(trim((string) $case->closure_note)) >= 8
                && count(array_diff($dirty, ['status', 'closed_by', 'closed_at', 'closure_note', 'updated_at'])) === 0;

            if (! $assignment && ! $progression && ! $closure) {
                throw new LogicException('Compliance cases may only change through controlled workflow transitions.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Compliance cases are retained for audit and cannot be deleted.');
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ComplianceCaseNote::class);
    }
}
