<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

final class EventCertificateSmsDeliverySync
{
    public function sync(?int $eventId = null, int $limit = 20): array
    {
        if ($eventId !== null) {
            Event::query()->whereKey($eventId)->firstOrFail();
        }
        $limit = max(1, min(20, $limit));
        $counts = ['checked' => 0, 'delivered' => 0, 'undelivered' => 0, 'unchanged' => 0, 'unavailable' => 0, 'mismatched' => 0];
        $items = DB::table('event_certificate_deliveries as d')
            ->join('event_certificates as c', 'c.id', '=', 'd.event_certificate_id')
            ->when($eventId !== null, fn ($query) => $query->where('c.event_id', $eventId))
            ->where('d.channel', 'sms')
            ->where('d.status', 'submitted')->whereNotNull('d.submitted_at')
            ->whereNotNull('d.provider_reference')
            ->where('d.updated_at', '<=', now()->subMinutes(5))
            ->orderBy('d.updated_at')->orderBy('d.id')->limit($limit)->select('d.*')->get();

        foreach ($items as $item) {
            // Reserve a polling interval, not a sending attempt. The CAS prevents
            // another sync process from polling this same unchanged record.
            $checkedAt = now();
            $query = DB::table('event_certificate_deliveries')->where('id', $item->id)
                ->where('channel', 'sms')->where('status', 'submitted')
                ->where('provider_reference', $item->provider_reference)
                ->where('recipient_hash', $item->recipient_hash);
            if (! (clone $query)->where('updated_at', $item->updated_at)->update(['updated_at' => $checkedAt])) {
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
                ->where('updated_at', $checkedAt)->update([
                    'status' => $status,
                    'failure_code' => $status === 'undelivered' ? 'provider_undelivered' : null,
                    'updated_at' => now(),
                ]);
            $counts[$updated ? $status : 'unchanged']++;
        }

        return $counts;
    }
}
