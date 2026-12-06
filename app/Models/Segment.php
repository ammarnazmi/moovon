<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Unguarded]
class Segment extends Model
{
    public $timestamps = false;

    public function line(): BelongsTo
    {
        return $this->belongsTo(Line::class);
    }
}
