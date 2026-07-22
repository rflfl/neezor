<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashTransaction extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'created_by',
        'type',
        'payment_method',
        'amount',
        'description',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'type' => 'string',
        'payment_method' => 'string',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
