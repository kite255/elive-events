<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventCertificate;
use Illuminate\Support\Facades\Storage;

final class EventCertificateOrphanInspection
{
    public function inspect(int $eventId): array
    {
        Event::query()->whereKey($eventId)->firstOrFail();
        $disk = Storage::disk('local');
        $prefix = 'certificates/event-'.$eventId.'/';
        $cutoff = now()->subDay()->timestamp;
        $result = ['examined' => 0, 'referenced' => 0, 'recent' => 0, 'orphan_candidates' => 0, 'unrecognized' => 0];
        // Read only: even an old file could belong to an interrupted transaction.
        // Never delete files or disclose filesystem paths from this inspection.
        foreach ($disk->getDriver()->listContents(rtrim($prefix, '/'), true) as $entry) {
            if (! $entry->isFile()) {
                continue;
            }
            $result['examined']++;
            $path = $entry->path();
            if (! preg_match('~^'.preg_quote($prefix, '~').'certificate-[1-9][0-9]*/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.pdf$~D', $path)) {
                $result['unrecognized']++;
                continue;
            }
            if (EventCertificate::query()->where('pdf_path', $path)->exists()) {
                $result['referenced']++;
                continue;
            }
            if ($entry->lastModified() === null || $entry->lastModified() > $cutoff) {
                $result['recent']++;
                continue;
            }
            $result['orphan_candidates']++;
        }

        return $result;
    }
}
