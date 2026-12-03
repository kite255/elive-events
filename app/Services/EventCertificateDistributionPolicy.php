<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventCertificate;
use App\Models\User;

final class EventCertificateDistributionPolicy
{
    public function allows(Event $event, EventCertificate $certificate, User $actor, string $channel, string $activation, ?string $version = null): bool
    {
        $settings = $event->certificateSettings()->first();
        return (bool) config('queue.certificate_distribution_enabled', false)
            && $settings && $settings->enabled && ! $event->isCancelled()
            && in_array($settings->distribution_mode, ['automatic', 'scheduled'], true)
            && in_array($channel, ['email', 'sms'], true)
            && $settings->{'distribution_'.$channel}
            && (int) $settings->distribution_actor_id === (int) $actor->id
            && $settings->distribution_enabled_at
            && filled($version) && $settings->distribution_version === $version
            && $settings->distribution_enabled_at->toDateTimeString() === $activation
            && (int) $certificate->event_id === (int) $event->id
            && $certificate->status === EventCertificate::STATUS_ISSUED
            && ! $certificate->revoked_at && $certificate->issued_at
            && $certificate->issued_at->gte($settings->distribution_enabled_at)
            && ($settings->distribution_mode === 'automatic'
                || ($settings->distribution_scheduled_at && $settings->distribution_scheduled_at->lte(now())));
    }
}
