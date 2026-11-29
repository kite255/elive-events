<?php

namespace App\Services;

use App\Models\EventCertificate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

final class EventCertificateDistributionProcessor
{
    public function process(int $limit = 100): array
    {
        $counts = ['considered' => 0, 'queued' => 0, 'blocked' => 0];
        if (! config('queue.certificate_distribution_enabled', false)) {
            return $counts;
        }

        $limit = max(1, min(100, $limit));
        $policy = app(EventCertificateDistributionPolicy::class);
        $access = app(EventCertificateAccess::class);
        // Scan a bounded number of eligible candidates. Existing channel records
        // (including ambiguous submissions) always exclude that channel.
        foreach (['email', 'sms'] as $channel) {
            $items = DB::table('event_certificates as c')
                ->join('event_certificate_settings as s', 's.event_id', '=', 'c.event_id')
                ->where('s.enabled', true)->where('s.distribution_'.$channel, true)
                ->whereNotNull('s.distribution_actor_id')->whereNotNull('s.distribution_enabled_at')
                ->where('c.status', 'issued')->whereNull('c.revoked_at')
                ->whereColumn('c.issued_at', '>=', 's.distribution_enabled_at')
                ->where(fn ($q) => $q->where('s.distribution_mode', 'automatic')
                    ->orWhere(fn ($q) => $q->where('s.distribution_mode', 'scheduled')->where('s.distribution_scheduled_at', '<=', now())))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('event_certificate_deliveries as d')
                    ->whereColumn('d.event_certificate_id', 'c.id')->where('d.channel', $channel))
                ->orderBy('c.id')->limit($limit)->get(['c.id', 'c.event_id', 's.distribution_actor_id', 's.distribution_enabled_at']);

            foreach ($items as $item) {
                $counts['considered']++;
                try {
                    $actor = User::query()->findOrFail($item->distribution_actor_id);
                    $event = $access->authorize($actor, $item->event_id);
                    $certificate = EventCertificate::query()->findOrFail($item->id);
                    $activation = (string) $item->distribution_enabled_at;
                    if (! $policy->allows($event, $certificate, $actor, $channel, $activation)) {
                        $counts['blocked']++;
                        continue;
                    }
                    app(EventCertificateDeliveryQueue::class)->queue($actor, $event->id, $certificate->id, $channel, $activation);
                    $counts['queued']++;
                } catch (Throwable $exception) {
                    // Never log raw contacts, download URLs or provider credentials.
                    $counts['blocked']++;
                }
            }
        }

        return $counts;
    }
}
