<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

#[Unguarded]
class Line extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'string';
}
