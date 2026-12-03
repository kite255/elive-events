<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

final class EventCertificateSmsDeliverySync
{
    public function sync(?int $eventId = null, int $limit = 20, ?int $certificateId = null): array
    {
        if ($eventId !== null) {
            Event::query()->whereKey($eventId)->firstOrFail();
        }
        if ($certificateId !== null) {
            abort_unless($eventId !== null && \App\Models\EventCertificate::query()->where('event_id', $eventId)->whereKey($certificateId)->exists(), 404);
        }
        $limit = max(1, min(20, $limit));
        $counts = ['checked' => 0, 'delivered' => 0, 'undelivered' => 0, 'unchanged' => 0, 'unavailable' => 0, 'mismatched' => 0];
        $items = DB::table('event_certificate_deliveries as d')
            ->join('event_certificates as c', 'c.id', '=', 'd.event_certificate_id')
            ->when($eventId !== null, fn ($query) => $query->where('c.event_id', $eventId))
            ->when($certificateId !== null, fn ($query) => $query->where('c.id', $certificateId))
            ->where('d.channel', 'sms')
            ->where('d.status', 'submitted')->whereNotNull('d.submitted_at')
            ->whereNotNull('d.provider_reference')
            ->where('d.submitted_at', '<=', now()->subMinutes(5))
            ->where(fn ($query) => $query->whereNull('d.delivery_report_checked_at')
                ->orWhere('d.delivery_report_checked_at', '<=', now()->subMinutes(5)))
            ->orderByRaw('COALESCE(d.delivery_report_checked_at, d.submitted_at)')->orderBy('d.id')->limit($limit)->select('d.*')->get();

        foreach ($items as $item) {
            // Reserve a polling interval, not a sending attempt. The CAS prevents
            // another sync process from polling this same unchanged record.
            $checkedAt = now();
            $query = DB::table('event_certificate_deliveries')->where('id', $item->id)
                ->where('channel', 'sms')->where('status', 'submitted')
                ->where('provider_reference', $item->provider_reference)
                ->where('recipient_hash', $item->recipient_hash);
            if (! (clone $query)->where('delivery_report_attempts', $item->delivery_report_attempts)
                ->where('delivery_report_checked_at', $item->delivery_report_checked_at)
                ->update(['delivery_report_checked_at' => $checkedAt, 'delivery_report_attempts' => DB::raw('delivery_report_attempts + 1')])) {
                continue;
            }
            $counts['checked']++;
            try {
                $recipient = Crypt::decryptString($item->recipient_encrypted);
                if (! preg_match('/^255[67]\d{8}$/D', $recipient)
                    || ! hash_equals($item->recipient_hash, hash_hmac('sha256', $recipient, (string) config('app.key')))) {
                    $counts['mismatched']++;
                    continue;
                }
                $rows = app(EliveSmsDeliveryReport::class)->fetch($item->provider_reference);
                if ($rows === []) {
                    $counts['unchanged']++;
                    continue;
                }
                // Certificate messages are single-recipient submissions.
                if (count($rows) !== 1 || ! array_key_exists('+'.$recipient, $rows)) {
                    $counts['mismatched']++;
                    continue;
                }
                $status = $rows['+'.$recipient];
                if (! in_array($status, ['delivered', 'undelivered'], true)) {
                    $counts['unchanged']++;
                    continue;
                }
            } catch (Throwable $exception) {
                // Never log credentials, recipient data or raw provider responses.
                $counts['unavailable']++;
                continue;
            }

            $updated = (clone $query)->where('recipient_encrypted', $item->recipient_encrypted)
                ->where('delivery_report_attempts', $item->delivery_report_attempts + 1)->update([
                    'status' => $status,
                    'failure_code' => $status === 'undelivered' ? 'provider_undelivered' : null,
                    $status === 'delivered' ? 'delivered_at' : 'undelivered_at' => now(),
                    'updated_at' => now(),
                ]);
            $counts[$updated ? $status : 'unchanged']++;
        }

        return $counts;
    }
}
