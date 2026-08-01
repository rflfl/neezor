<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Services\AvailabilityChecker;
use Illuminate\Database\Eloquent\Builder;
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
        'series_id',
        'daily_service_entry_id',
    ];

    protected $appends = ['session_number', 'sessions_total', 'has_conflict', 'is_first_session', 'outside_availability'];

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

    public function seriesSiblings(): HasMany
    {
        return $this->hasMany(self::class, 'series_id', 'series_id');
    }

    public function scopeInSeries(Builder $query, ?string $seriesId): Builder
    {
        if (! $seriesId) {
            return $query->whereNull('series_id');
        }

        return $query->where('series_id', $seriesId);
    }

    public function getSessionNumberAttribute(): ?int
    {
        if (array_key_exists('session_number', $this->attributes) && $this->attributes['session_number'] !== null) {
            return (int) $this->attributes['session_number'];
        }

        if (! $this->series_id) {
            return null;
        }

        $orderedIds = static::query()
            ->where('series_id', $this->series_id)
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

        if (! $this->series_id) {
            return null;
        }

        return (int) static::query()
            ->where('series_id', $this->series_id)
            ->count();
    }

    public function getIsFirstSessionAttribute(): bool
    {
        if (! $this->series_id) {
            return false;
        }

        if (array_key_exists('is_first_session', $this->attributes) && $this->attributes['is_first_session'] !== null) {
            return (bool) $this->attributes['is_first_session'];
        }

        $earlierSibling = static::query()
            ->where('series_id', $this->series_id)
            ->where(function ($q) {
                $q->where('appointment_date', '<', $this->normalizeAppointmentDateStr())
                    ->orWhere(function ($q2) {
                        $q2->where('appointment_date', '=', $this->normalizeAppointmentDateStr())
                            ->where('starts_at', '<', $this->normalizeStartsAtStr());
                    })
                    ->orWhere(function ($q3) {
                        $q3->where('appointment_date', '=', $this->normalizeAppointmentDateStr())
                            ->where('starts_at', '=', $this->normalizeStartsAtStr())
                            ->where('id', '<', $this->id);
                    });
            })
            ->whereNull('deleted_at')
            ->exists();

        return ! $earlierSibling;
    }

    public function getHasConflictAttribute(): bool
    {
        if (! $this->series_id) {
            return false;
        }

        if (array_key_exists('has_conflict', $this->attributes) && $this->attributes['has_conflict'] !== null) {
            return (bool) $this->attributes['has_conflict'];
        }

        return $this->computeHasConflict();
    }

    public function getOutsideAvailabilityAttribute(): bool
    {
        if (array_key_exists('outside_availability', $this->attributes) && $this->attributes['outside_availability'] !== null) {
            return (bool) $this->attributes['outside_availability'];
        }

        return ! app(AvailabilityChecker::class)->isAvailable(
            $this->professional,
            $this->normalizeAppointmentDateStr(),
            $this->normalizeStartsAtStr(),
            $this->normalizeEndsAtStr(),
            excludeAppointmentId: $this->id,
        );
    }

    public function computeHasConflict(): bool
    {
        return static::query()
            ->where('professional_id', $this->professional_id)
            ->whereDate('appointment_date', $this->normalizeAppointmentDateStr())
            ->where('starts_at', '<', $this->normalizeEndsAtStr())
            ->where('ends_at', '>', $this->normalizeStartsAtStr())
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

    private function normalizeEndsAtStr(): string
    {
        return $this->ends_at instanceof \DateTimeInterface
            ? $this->ends_at->format('H:i')
            : (string) $this->ends_at;
    }
}
