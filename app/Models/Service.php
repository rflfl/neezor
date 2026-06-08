<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Service extends Model
{
    use HasFactory, SoftDeletes, BelongsToOrganization;

    protected static function booted(): void
    {
        static::saving(function ($service) {
            $prof = (float) $service->professional_percentage;
            $salon = (float) $service->salon_percentage;

            if (round($prof + $salon, 2) !== 100.00) {
                throw new \InvalidArgumentException('A soma dos percentuais deve ser 100%.');
            }
        });
    }

    protected $fillable = [
        'name',
        'duration_minutes',
        'price',
        'professional_percentage',
        'salon_percentage',
        'active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'professional_percentage' => 'decimal:2',
        'salon_percentage' => 'decimal:2',
        'duration_minutes' => 'integer',
        'active' => 'boolean',
    ];

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function dailyServiceEntries()
    {
        return $this->hasMany(DailyServiceEntry::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ServiceCategory::class, 'service_category_service')
            ->withTimestamps();
    }
}
