<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CashRegister extends Model
{
    use BelongsToOrganization, HasFactory, SoftDeletes;

    public const STATE_OPEN = 'open';

    public const STATE_STALE = 'stale';

    public const STATE_CLOSED = 'closed';

    protected $fillable = [
        'opened_by',
        'closed_by',
        'open_date',
        'open_time',
        'opening_amount',
        'expected_amount',
        'counted_amount',
        'difference_amount',
        'status',
        'closing_note',
    ];

    protected $casts = [
        'opening_amount' => 'decimal:2',
        'expected_amount' => 'decimal:2',
        'counted_amount' => 'decimal:2',
        'difference_amount' => 'decimal:2',
        'open_date' => 'date',
        'open_time' => 'datetime:H:i',
    ];

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function dailyServiceEntries()
    {
        return $this->hasMany(DailyServiceEntry::class);
    }

    public function cashTransactions()
    {
        return $this->hasMany(CashTransaction::class);
    }
}
