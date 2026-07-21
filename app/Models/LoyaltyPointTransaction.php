<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyPointTransaction extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'customer_id',
        'daily_service_entry_id',
        'actor_id',
        'type',
        'points',
        'reason',
    ];

    protected $casts = [
        'type' => 'string',
        'points' => 'integer',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function dailyServiceEntry(): BelongsTo
    {
        return $this->belongsTo(DailyServiceEntry::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
