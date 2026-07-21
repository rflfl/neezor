<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DailyServiceEntry extends Model
{
    use BelongsToOrganization, HasFactory, SoftDeletes;

    protected $fillable = [
        'customer_id',
        'professional_id',
        'service_id',
        'cash_register_id',
        'appointment_id',
        'service_date',
        'gross_amount',
        'original_appointment_price',
        'professional_percentage',
        'professional_amount',
        'salon_amount',
        'original_amount',
        'loyalty_points_earned',
        'loyalty_points_redeemed',
        'loyalty_discount_amount',
        'payment_status',
        'payment_method',
        'notes',
    ];

    protected $casts = [
        'service_date' => 'date',
        'gross_amount' => 'decimal:2',
        'original_appointment_price' => 'decimal:2',
        'professional_percentage' => 'decimal:2',
        'professional_amount' => 'decimal:2',
        'salon_amount' => 'decimal:2',
        'original_amount' => 'decimal:2',
        'loyalty_discount_amount' => 'decimal:2',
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

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
