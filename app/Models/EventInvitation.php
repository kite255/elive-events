<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventInvitation extends Model
{
    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'registration_fee_snapshot' => 'decimal:2',
            'registration_price_locked_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'accepted_at' => 'datetime',
            'declined_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $invitation): void {
            if ($invitation->isDirty(['registration_fee_snapshot', 'registration_currency_snapshot', 'registration_price_locked_at', 'event_id', 'attendee_category_id'])) {
                throw new \LogicException('Invitation pricing and category are immutable.');
            }
        });
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AttendeeCategory::class, 'attendee_category_id');
    }

    public function attendee(): BelongsTo
    {
        return $this->belongsTo(Attendee::class);
    }

    public function isPending(): bool
    {
        return $this->revoked_at === null
            && $this->accepted_at === null
            && $this->declined_at === null
            && $this->attendee_id === null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }
}
