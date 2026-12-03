<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventCertificateSetting extends Model
{
    protected $attributes = ['enabled' => false, 'eligibility_rule' => 'checked_in', 'distribution_mode' => 'manual', 'distribution_email' => false, 'distribution_sms' => false];
    protected $fillable = ['enabled', 'eligibility_rule'];
    public const RULES = ['registered', 'confirmed', 'checked_in', 'manual'];

    public const DISTRIBUTION_MODES = ['manual', 'automatic', 'scheduled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'distribution_email' => 'boolean', 'distribution_sms' => 'boolean',
            'distribution_scheduled_at' => 'datetime', 'distribution_enabled_at' => 'datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
