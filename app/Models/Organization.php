<?php

namespace App\Models;

use App\Multitenancy\OrganizationSlugService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Organization extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'status',
        'plan',
        'provider_customer_id',
        'billing_document',
        'loyalty_enabled',
        'loyalty_points_per_currency_unit',
        'cnpj',
        'phone',
        'email',
        'logo_path',
        'address_zip_code',
        'address_street',
        'address_number',
        'address_complement',
        'address_neighborhood',
        'address_city',
        'address_state',
    ];

    protected $appends = [
        'logo_url',
    ];

    protected $casts = [
        'status' => 'string',
        'plan' => 'string',
        'loyalty_enabled' => 'boolean',
        'loyalty_points_per_currency_unit' => 'decimal:2',
    ];

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    /**
     * Normalize the slug on assignment so every code path
     * (registration, seeders, factories, future admin controllers)
     * writes a DNS-safe subdomain identifier, regardless of how
     * the value was supplied.
     */
    public function setSlugAttribute(?string $value): void
    {
        $this->attributes['slug'] = app(OrganizationSlugService::class)->normalize($value);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function professionals(): HasMany
    {
        return $this->hasMany(Professional::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function dailyServiceEntries(): HasMany
    {
        return $this->hasMany(DailyServiceEntry::class);
    }

    public function cashTransactions(): HasMany
    {
        return $this->hasMany(CashTransaction::class);
    }

    public function monthlyExpenses(): HasMany
    {
        return $this->hasMany(MonthlyExpense::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
