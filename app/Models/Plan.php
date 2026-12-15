<?php

namespace App\Models;

use App\Domain\Billing\PlanFeaturePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'name',
        'price_cents',
        'currency',
        'description',
        'is_active',
        'archived_at',
        'features',
        'trial_days',
    ];

    protected $casts = [
        'price_cents' => 'integer',
        'is_active' => 'boolean',
        'archived_at' => 'datetime',
        'features' => AsArrayObject::class,
        'trial_days' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (Plan $plan): void {
            $plan->features = PlanFeaturePolicy::normalize($plan->features);
        });
    }

    public function attributesToArray(): array
    {
        $attributes = parent::attributesToArray();
        $attributes['features'] = PlanFeaturePolicy::normalize($attributes['features'] ?? null);

        return $attributes;
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->whereNull('archived_at');
    }
}
