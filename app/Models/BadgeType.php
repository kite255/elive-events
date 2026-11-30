<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BadgeType extends Model
{
    protected $fillable = [
        'event_id',
        'name',
        'width',
        'height',
        'background_path',
        'design_config',
        'is_default',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'design_config' => 'array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (BadgeType $badgeType): void {
            if ($badgeType->attendees()->exists() || $badgeType->templates()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'badge_type' => 'This badge type is in use. Deactivate it instead of deleting it.',
                ]);
            }
        });
    }

    public function templates(): HasMany
    {
        return $this->hasMany(BadgeTemplate::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(Attendee::class);
    }
}