<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServicePackagePurchase extends Model
{
    use HasFactory, BelongsToOrganization;

    protected $fillable = [
        'customer_id',
        'package_template_id',
        'sessions_total',
        'sessions_remaining',
        'purchase_date',
    ];

    protected $casts = [
        'sessions_total' => 'integer',
        'sessions_remaining' => 'integer',
        'purchase_date' => 'date',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ServicePackageTemplate::class, 'package_template_id');
    }

    public function usages(): HasMany
    {
        return $this->hasMany(ServicePackageUsage::class, 'package_purchase_id');
    }
}
