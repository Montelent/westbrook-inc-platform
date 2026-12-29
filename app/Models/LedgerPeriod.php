<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LedgerPeriod extends Model
{
    protected $fillable = ['uuid', 'label', 'starts_on', 'ends_on', 'status', 'opened_by', 'closed_by', 'closed_at'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'closed_at' => 'datetime'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(JournalEntry::class, 'period_id');
    }
}
