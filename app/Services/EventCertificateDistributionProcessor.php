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
                ->leftJoin('event_certificate_distribution_attempts as a', function ($join) use ($channel) {
                    $join->on('a.event_certificate_id', '=', 'c.id')->where('a.channel', '=', $channel)
                        ->on('a.activation', '=', 's.distribution_enabled_at');
                })
                ->where(fn ($q) => $q->whereNull('a.checked_at')->orWhere('a.checked_at', '<=', now()->subMinutes(15)))
                ->where('s.enabled', true)->where('s.distribution_'.$channel, true)
                ->whereNotNull('s.distribution_version')->whereNotNull('s.distribution_actor_id')->whereNotNull('s.distribution_enabled_at')
                ->where('c.status', 'issued')->whereNull('c.revoked_at')
                ->whereColumn('c.issued_at', '>=', 's.distribution_enabled_at')
                ->where(fn ($q) => $q->where('s.distribution_mode', 'automatic')
                    ->orWhere(fn ($q) => $q->where('s.distribution_mode', 'scheduled')->where('s.distribution_scheduled_at', '<=', now())))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('event_certificate_deliveries as d')
                    ->whereColumn('d.event_certificate_id', 'c.id')->where('d.channel', $channel))
                ->orderByRaw('CASE WHEN a.checked_at IS NULL THEN 0 ELSE 1 END')->orderBy('a.checked_at')->orderBy('c.id')->limit($limit)->get(['c.id', 'c.event_id', 's.distribution_actor_id', 's.distribution_enabled_at', 's.distribution_version']);

            foreach ($items as $item) {
                $counts['considered']++;
                $attemptKey = ['event_certificate_id' => $item->id, 'channel' => $channel];
                $attempts = DB::table('event_certificate_distribution_attempts');
                $attempts->upsert([array_merge($attemptKey, [
                    'activation' => $item->distribution_enabled_at, 'checked_at' => now(), 'status' => 'blocked', 'reason_code' => 'check_interrupted',
                ])], ['event_certificate_id', 'channel'], ['activation', 'checked_at', 'status', 'reason_code']);
                $reason = 'authorization_unavailable';
                try {
                    $actor = User::query()->findOrFail($item->distribution_actor_id);
                    $event = $access->authorize($actor, $item->event_id);
                    $certificate = EventCertificate::query()->findOrFail($item->id);
                    $activation = (string) $item->distribution_enabled_at;
                    $reason = 'policy_unavailable';
                    if (! $policy->allows($event, $certificate, $actor, $channel, $activation, $item->distribution_version)) {
                        $counts['blocked']++;
                        $this->recordBlocked($item, $channel, $reason);
                        continue;
                    }
                    $reason = 'attendee_unavailable';
                    $attendee = $event->attendees()->whereKey($certificate->attendee_id)->firstOrFail();
                    if ($attendee->full_name !== ($certificate->issuance_snapshot['attendee_name'] ?? null)) {
                        $reason = 'identity_changed';
                        throw new \RuntimeException('Identity changed.');
                    }
                    $contact = trim((string) ($channel === 'email' ? $attendee->email : $attendee->phone));
                    if ($contact === '') {
                        $reason = $channel === 'email' ? 'missing_email' : 'missing_phone';
                        throw new \RuntimeException('Missing contact.');
                    }
                    $reason = $channel === 'email' ? 'invalid_email' : 'invalid_phone';
                    if ($channel === 'email') {
                        \Illuminate\Support\Facades\Validator::make(['recipient' => $contact], ['recipient' => ['required', 'email:rfc', 'max:254']])->validate();
                    } elseif (! preg_match('/^255[67][0-9]{8}$/D', app(SmsService::class)->normalizeRecipient($contact))) {
                        throw new \RuntimeException('Invalid contact.');
                    }
                    $reason = 'reservation_or_dispatch_unconfirmed';
                    app(EventCertificateDeliveryQueue::class)->queue($actor, $event->id, $certificate->id, $channel, $activation, $item->distribution_version);
                    $counts['queued']++;
                    (clone $attempts)->where($attemptKey)->where('activation', $activation)->update(['status' => 'queued', 'reason_code' => null]);
                } catch (Throwable $exception) {
                    // Never log raw contacts, download URLs or provider credentials.
                    $this->recordBlocked($item, $channel, $reason);
                    $counts['blocked']++;
                }
            }
        }

        return $counts;
    }
    private function recordBlocked(object $item, string $channel, string $reason): void
    {
        DB::transaction(function () use ($item, $channel, $reason): void {
            // Do not describe an existing delivery as a blocked recipient.
            if (DB::table('event_certificate_deliveries')->where('event_certificate_id', $item->id)->where('channel', $channel)->exists()) {
                return;
            }
            $updated = DB::table('event_certificate_distribution_attempts')
                ->where('event_certificate_id', $item->id)->where('channel', $channel)
                ->where('activation', $item->distribution_enabled_at)->where('status', 'blocked')
                ->update(['reason_code' => $reason]);
            if (! $updated) {
                return;
            }
            $audit = new \App\Models\EventCertificateAudit;
            $audit->forceFill([
                'event_certificate_id' => $item->id,
                'actor_id' => User::query()->whereKey($item->distribution_actor_id)->value('id'),
                'action' => 'distribution_blocked',
                'metadata' => ['channel' => $channel, 'activation' => (string) $item->distribution_enabled_at, 'reason_code' => $reason],
            ])->save();
        });
    }
}
