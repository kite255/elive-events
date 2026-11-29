<?php

namespace App\Console\Commands;

use App\Models\Attendee;
use App\Services\BadgeStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Throwable;

class RecoverBadgePrintDimensions extends Command
{
    protected $signature = 'badges:recover-print-dimensions {--event= : Limit to an event ID} {--apply : Persist verified PDF page dimensions}';

    protected $description = 'Recover missing physical badge dimensions from existing single-page PDFs without regenerating badges';

    public function handle(): int
    {
        $event = $this->option('event');
        if ($event !== null && ! preg_match('/\A[1-9][0-9]*\z/', (string) $event)) {
            $this->error('Invalid event ID.');
            return self::FAILURE;
        }

        $check = new Process(['pdfinfo', '-v']);
        $check->setTimeout(10);
        try {
            $check->mustRun();
        } catch (Throwable) {
            $this->error('pdfinfo is required. Rebuild the application image with poppler-utils installed.');
            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $counts = ['examined' => 0, 'recoverable' => 0, 'updated' => 0, 'missing_pdf' => 0, 'invalid_or_unsupported' => 0, 'changed_or_busy' => 0];

        Attendee::query()->whereNotNull('badge_path')
            ->where(function ($query) {
                $query->whereNull('badge_print_width_mm')->orWhereNull('badge_print_height_mm');
            })
            ->when($event !== null, fn ($query) => $query->where('event_id', (int) $event))
            ->chunkById(100, function ($attendees) use (&$counts, $apply) {
                foreach ($attendees as $attendee) {
                    $counts['examined']++;
                    try {
                        if ($attendee->badge_status === 'generating') {
                            $counts['changed_or_busy']++;
                            continue;
                        }
                        $path = $attendee->badgePdfPath();
                        if (! BadgeStorage::belongsToAttendee($path, (int) $attendee->event_id, (int) $attendee->id)
                            || ! BadgeStorage::exists($path)) {
                            $counts['missing_pdf']++;
                            continue;
                        }
                        $disk = BadgeStorage::diskFor($path);
                        if ($disk->size($path) > 20 * 1024 * 1024) {
                            $counts['invalid_or_unsupported']++;
                            continue;
                        }
                        $file = $disk->path($path);
                        $hash = hash_file('sha256', $file);
                        if ($hash === false) {
                            $counts['invalid_or_unsupported']++;
                            continue;
                        }

                        $process = new Process(['pdfinfo', '-f', '1', '-l', '1', '-box', $file], null, ['LC_ALL' => 'C']);
                        $process->setTimeout(10);
                        $process->mustRun();
                        $output = $process->getOutput();

                        if (! preg_match('/^Pages:\s+1\s*$/m', $output)
                            || ! preg_match('/^Page(?:\s+1)?\s+size:\s+([0-9.]+)\s+x\s+([0-9.]+)\s+pts\b/m', $output, $size)
                            || ! preg_match('/^Page(?:\s+1)?\s+rot:\s+0\s*$/m', $output)) {
                            $counts['invalid_or_unsupported']++;
                            continue;
                        }

                        $width = round((float) $size[1] * 25.4 / 72, 3);
                        $height = round((float) $size[2] * 25.4 / 72, 3);
                        if ($width < 20 || $height < 20 || $width > 200.01 || $height > 200.01
                            || ($attendee->badge_print_width_mm !== null && abs((float) $attendee->badge_print_width_mm - $width) > .05)
                            || ($attendee->badge_print_height_mm !== null && abs((float) $attendee->badge_print_height_mm - $height) > .05)) {
                            $counts['invalid_or_unsupported']++;
                            continue;
                        }

                        $counts['recoverable']++;
                        if (! $apply) {
                            continue;
                        }

                        $updated = DB::transaction(function () use ($attendee, $path, $file, $hash, $width, $height) {
                            $current = Attendee::query()->lockForUpdate()->find($attendee->id);
                            if (! $current || $current->badge_status === 'generating'
                                || $current->badge_path !== $attendee->badge_path
                                || $current->getRawOriginal('updated_at') !== $attendee->getRawOriginal('updated_at')
                                || ($current->badge_print_width_mm !== null && $current->badge_print_height_mm !== null)
                                || BadgeStorage::diskFor($path)->path($path) !== $file
                                || hash_file('sha256', $file) !== $hash) {
                                return false;
                            }
                            DB::table('attendees')->where('id', $current->id)->update([
                                'badge_print_width_mm' => $current->badge_print_width_mm ?? $width,
                                'badge_print_height_mm' => $current->badge_print_height_mm ?? $height,
                            ]);
                            return true;
                        });
                        $counts[$updated ? 'updated' : 'changed_or_busy']++;
                    } catch (Throwable) {
                        $counts['invalid_or_unsupported']++;
                        $this->warn('Could not verify PDF for attendee ID '.$attendee->id);
                    }
                }
            });

        $this->table(['Check', 'Count'], collect($counts)->map(fn ($count, $key) => [$key, $count])->values()->all());
        $this->info($apply ? 'Recovery finished. Badge files and communications unchanged.' : 'Dry run only. No database records or files changed.');
        return $counts['invalid_or_unsupported'] || $counts['missing_pdf'] || $counts['changed_or_busy'] ? self::FAILURE : self::SUCCESS;
    }
}
