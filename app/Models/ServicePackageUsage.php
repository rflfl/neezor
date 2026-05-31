<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePackageUsage extends Model
{
    use HasFactory;

    protected $table = 'service_package_usages';

    public $timestamps = false;

    protected $fillable = [
        'package_purchase_id',
        'appointment_id',
        'daily_entry_id',
        'used_at',
        'created_at',
    ];

    protected $casts = [
        'used_at' => 'datetime',
    ];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(ServicePackagePurchase::class, 'package_purchase_id');
    }
}
