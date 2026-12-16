<?php

namespace App\Models;

use App\Enums\Billing\PaymentMethod;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'organization_id',
        'plan_id',
        'price_cents',
        'scheduled_price_cents',
        'status',
        'trial_ends_at',
        'current_period_start',
        'current_period_end',
        'last_charge_at',
        'last_payment_status',
        'last_payment_failure_at',
        'next_charge_at',
        'provider',
        'provider_subscription_id',
        'payment_method',
        'asaas_pix_authorization_id',
        'cancel_at_period_end',
        'cancel_scheduled_at',
        'plan_changed_by_user_id',
        'scheduled_plan_id',
        'scheduled_plan_starts_at',
    ];

    protected $casts = [
        'price_cents' => 'integer',
        'scheduled_price_cents' => 'integer',
        'trial_ends_at' => 'datetime',
        'current_period_start' => 'datetime',
        'current_period_end' => 'datetime',
        'last_charge_at' => 'datetime',
        'last_payment_failure_at' => 'datetime',
        'next_charge_at' => 'datetime',
        'status' => 'string',
        'last_payment_status' => 'string',
        'cancel_at_period_end' => 'boolean',
        'cancel_scheduled_at' => 'datetime',
        'scheduled_plan_starts_at' => 'datetime',
        'payment_method' => 'string',
    ];

    protected static function booted(): void
    {
        static::creating(function (Subscription $subscription): void {
            $subscription->price_cents ??= Plan::on($subscription->getConnectionName())->whereKey($subscription->plan_id)->value('price_cents');
            if ($subscription->scheduled_plan_id !== null) {
                $subscription->scheduled_price_cents ??= Plan::on($subscription->getConnectionName())->whereKey($subscription->scheduled_plan_id)->value('price_cents');
            }
        });
    }

    public function billingPriceCents(): ?int
    {
        return $this->price_cents ?? $this->plan?->price_cents;
    }

    public function scheduledBillingPriceCents(): ?int
    {
        return $this->scheduled_price_cents ?? $this->scheduledPlan?->price_cents;
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function planChangedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'plan_changed_by_user_id');
    }

    public function scheduledPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'scheduled_plan_id');
    }

    public function scopeExpiredTrial(Builder $query): void
    {
        $query->where('status', 'trialing')->where('trial_ends_at', '<', now());
    }

    /**
     * Resolve the current PaymentMethod for this subscription.
     * Nullable legacy rows (v0.5.0 Pix Automático) default to PixAutomatico
     * to keep the public API consistent: null === pix_automatico for display.
     */
    public function subscriptionMethod(): PaymentMethod
    {
        $value = $this->payment_method;

        if ($value === null || $value === '') {
            return PaymentMethod::PixAutomatico;
        }

        return PaymentMethod::from($value);
    }
}
