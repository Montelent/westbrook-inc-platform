<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['code', 'name', 'minor_units', 'is_active'];

    protected function casts(): array
    {
        return ['minor_units' => 'integer', 'is_active' => 'boolean'];
    }
}
