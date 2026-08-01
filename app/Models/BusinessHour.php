<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BusinessHour extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'day_of_week',
        'is_closed',
        'opens_at',
        'closes_at',
    ];

    protected $casts = [
        'day_of_week' => 'integer',
        'is_closed' => 'boolean',
        'opens_at' => 'datetime:H:i',
        'closes_at' => 'datetime:H:i',
    ];
}
