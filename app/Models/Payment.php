<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_REFUNDED = 'refunded';
    public const STATUS_PARTIALLY_REFUNDED = 'partially_refunded';

    protected $fillable = [
        'organization_id',
        'event_id',
        'attendee_id',
        'ticket_order_id',
        'ticket_upgrade_id',
        'donation_id',
        'merchandise_order_id',
        'payment_gateway_id',
        'reference',
        'provider_reference',
        'provider_tracking_id',
        'amount',
        'currency',
        'status',
        'payment_method',
        'description',
        'initiated_at',
        'paid_at',
        'fulfilled_at',
        'failed_at',
        'cancelled_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'initiated_at' => 'datetime',
            'last_reconciled_at' => 'datetime',
            'next_reconcile_at' => 'datetime',
            'reconciliation_attempts' => 'integer',
            'reconciliation_consecutive_failures' => 'integer',
            'last_reconciliation_failed_at' => 'datetime',
            'reconciliation_review_required_at' => 'datetime',
            'paid_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'failed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'metadata' => 'array',
            'registration_financial_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $payment): void {
            if ($payment->isDirty('registration_financial_snapshot')) {
                throw new \LogicException('Registration financial snapshots cannot be modified.');
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(
            Organization::class
        );
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(
            Event::class
        );
    }

    public function attendee(): BelongsTo
    {
        return $this->belongsTo(
            Attendee::class
        );
    }

    public function ticketOrder(): BelongsTo
    {
        return $this->belongsTo(
            TicketOrder::class
        );
    }

    public function ticketUpgrade(): BelongsTo
    {
        return $this->belongsTo(
            TicketUpgrade::class
        );
    }

    public function merchandiseOrder(): BelongsTo
    {
        return $this->belongsTo(MerchandiseOrder::class);
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(
            Donation::class
        );
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(
            PaymentGateway::class,
            'payment_gateway_id'
        );
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(
            PaymentTransaction::class
        );
    }

    public function scopeCompleted(
        Builder $query
    ): Builder {
        return $query->where(
            'status',
            self::STATUS_COMPLETED
        );
    }

    public function isCompleted(): bool
    {
        return $this->status
            === self::STATUS_COMPLETED;
    }

    public function isFulfilled(): bool
    {
        return filled(
            $this->fulfilled_at
        );
    }

    public function isPending(): bool
    {
        return $this->status
            === self::STATUS_PENDING;
    }

    public function isProcessing(): bool
    {
        return $this->status
            === self::STATUS_PROCESSING;
    }

    public function isFailed(): bool
    {
        return $this->status
            === self::STATUS_FAILED;
    }
}
