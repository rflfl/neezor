<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Professional extends Model
{
    use BelongsToOrganization, HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'phone',
        'email',
        'default_commission_percentage',
        'active',
        'user_id',
    ];

    protected $casts = [
        'default_commission_percentage' => 'decimal:2',
        'active' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function dailyServiceEntries()
    {
        return $this->hasMany(DailyServiceEntry::class);
    }

    public function timeBlocks()
    {
        return $this->hasMany(ProfessionalTimeBlock::class);
    }
}
