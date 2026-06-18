<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Appointment extends Model
{
    use BelongsToOrganization, HasFactory, SoftDeletes;

    protected $fillable = [
        'customer_id',
        'professional_id',
        'service_id',
        'appointment_date',
        'starts_at',
        'ends_at',
        'status',
        'service_price',
        'professional_percentage',
        'professional_amount',
        'salon_amount',
        'notes',
        'package_purchase_id',
        'package_session_used',
        'daily_service_entry_id',
    ];

    protected $appends = ['session_number', 'sessions_total', 'has_conflict'];

    protected $casts = [
        'appointment_date' => 'date',
        'starts_at' => 'datetime:H:i',
        'ends_at' => 'datetime:H:i',
        'service_price' => 'decimal:2',
        'professional_percentage' => 'decimal:2',
        'professional_amount' => 'decimal:2',
        'salon_amount' => 'decimal:2',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function dailyServiceEntry(): HasOne
    {
        return $this->hasOne(DailyServiceEntry::class);
    }

    public function packagePurchase(): BelongsTo
    {
        return $this->belongsTo(ServicePackagePurchase::class, 'package_purchase_id');
    }

    public function packageUsages(): HasMany
    {
        return $this->hasMany(ServicePackageUsage::class, 'appointment_id');
    }

    public function getSessionNumberAttribute(): ?int
    {
        if (array_key_exists('session_number', $this->attributes) && $this->attributes['session_number'] !== null) {
            return (int) $this->attributes['session_number'];
        }

        if (! $this->package_purchase_id) {
            return null;
        }

        $orderedIds = static::query()
            ->where('package_purchase_id', $this->package_purchase_id)
            ->orderBy('appointment_date')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $position = array_search($this->id, $orderedIds, true);

        return $position === false ? null : $position + 1;
    }

    public function getSessionsTotalAttribute(): ?int
    {
        if (array_key_exists('sessions_total', $this->attributes) && $this->attributes['sessions_total'] !== null) {
            return (int) $this->attributes['sessions_total'];
        }

        if (! $this->package_purchase_id) {
            return null;
        }

        return $this->packagePurchase?->sessions_total;
    }

    public function getHasConflictAttribute(): bool
    {
        if (! $this->package_purchase_id) {
            return false;
        }

        if (array_key_exists('has_conflict', $this->attributes) && $this->attributes['has_conflict'] !== null) {
            return (bool) $this->attributes['has_conflict'];
        }

        return $this->computeHasConflict();
    }

    public function computeHasConflict(): bool
    {
        return static::query()
            ->where('professional_id', $this->professional_id)
            ->whereDate('appointment_date', $this->normalizeAppointmentDateStr())
            ->where('starts_at', $this->normalizeStartsAtStr())
            ->where('id', '!=', $this->id)
            ->whereNull('deleted_at')
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->exists();
    }

    private function normalizeAppointmentDateStr(): string
    {
        return $this->appointment_date instanceof \DateTimeInterface
            ? $this->appointment_date->format('Y-m-d')
            : (string) $this->appointment_date;
    }

    private function normalizeStartsAtStr(): string
    {
        return $this->starts_at instanceof \DateTimeInterface
            ? $this->starts_at->format('H:i')
            : (string) $this->starts_at;
    }
}
