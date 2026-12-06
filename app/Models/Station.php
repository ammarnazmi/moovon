<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Unguarded]
class Station extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'string';

    public function line(): BelongsTo
    {
        return $this->belongsTo(Line::class);
    }
}
