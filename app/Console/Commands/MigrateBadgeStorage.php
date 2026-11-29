<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class MigrateBadgeStorage extends Command
{
    protected $signature = 'badges:migrate-storage {--copy : Copy and verify files without deleting public originals}';

    protected $description = 'Inventory or copy existing attendee badge and QR files into private storage';

    public function handle(): int
    {
        $source = Storage::disk('public');
        $target = Storage::disk('badges');
        $copy = (bool) $this->option('copy');
        $counts = ['found' => 0, 'verified' => 0, 'pending' => 0, 'conflicts' => 0, 'failed' => 0];

        foreach ($source->directories('events') as $directory) {
            if (! preg_match('~^events/[0-9]+$~D', $directory)) {
                continue;
            }

            foreach (['badges', 'qr-codes'] as $folder) {
                foreach ($source->allFiles($directory.'/'.$folder) as $path) {
                    if (! preg_match('~^events/[0-9]+/(?:badges/(?:svg|png|pdf)/[^/]+\.(?:svg|png|pdf)|qr-codes/attendee-[0-9]+\.svg)$~iD', $path)) {
                        continue;
                    }

                    $counts['found']++;

                    try {
                        $hash = hash_file('sha256', $source->path($path));
                        if ($hash === false) {
                            throw new RuntimeException('Unable to checksum source.');
                        }

                        if ($target->exists($path)) {
                            if (hash_file('sha256', $target->path($path)) !== $hash) {
                                $counts['conflicts']++;
                                $this->warn('Conflicting private file: '.$path);
                                continue;
                            }

                            $counts['verified']++;
                            continue;
                        }

                        if (! $copy) {
                            $counts['pending']++;
                            continue;
                        }

                        $stream = $source->readStream($path);
                        if (! is_resource($stream)) {
                            throw new RuntimeException('Unable to open source file.');
                        }

                        try {
                            if (! $target->put($path, $stream)) {
                                throw new RuntimeException('Copy failed.');
                            }
                        } finally {
                            fclose($stream);
                        }

                        if (hash_file('sha256', $target->path($path)) !== $hash
                            || hash_file('sha256', $source->path($path)) !== $hash) {
                            throw new RuntimeException('Checksum mismatch; inspect private copy before continuing.');
                        }

                        $counts['verified']++;
                    } catch (Throwable $exception) {
                        $counts['failed']++;
                        $this->error($path.': '.$exception->getMessage());
                    }
                }
            }
        }

        $this->table(['Check', 'Count'], collect($counts)->map(fn ($count, $key) => [$key, $count])->values()->all());
        $this->info($copy ? 'Copy mode completed. Public originals retained.' : 'Dry run only. No files changed.');

        return $counts['conflicts'] || $counts['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
