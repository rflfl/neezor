<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportRow extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['values' => 'array', 'reasons' => 'array'];
}
