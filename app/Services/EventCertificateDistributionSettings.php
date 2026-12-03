<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventCertificateSetting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

final class EventCertificateDistributionSettings
{
    public function configure(User $user, int $eventId, bool $enabled, string $rule, string $mode, bool $email, bool $sms, ?string $scheduledAt): EventCertificateSetting
    {
        $access = app(EventCertificateAccess::class);
        $access->authorize($user, $eventId);
        Validator::make(['distributionMode' => $mode], [
            'distributionMode' => ['required', Rule::in(EventCertificateSetting::DISTRIBUTION_MODES)],
        ])->validate();

        if (! $enabled || $mode === 'manual') {
            $mode = 'manual';
            $email = $sms = false;
            $scheduledAt = null;
        } elseif (! $email && ! $sms) {
            throw ValidationException::withMessages(['distributionMode' => 'Select at least one distribution channel.']);
        }

        $scheduled = null;
        if ($mode === 'scheduled') {
            try {
                $scheduled = Carbon::createFromFormat('!Y-m-d\TH:i', (string) $scheduledAt, 'Africa/Dar_es_Salaam');
                if (! $scheduled || $scheduled->format('Y-m-d\TH:i') !== $scheduledAt) {
                    throw new \RuntimeException('Invalid date.');
                }
                $scheduled->setTimezone(config('app.timezone'));
            } catch (Throwable $exception) {
                throw ValidationException::withMessages(['distributionScheduledAt' => 'Enter a valid distribution date and time (EAT).']);
            }
        }

        return DB::transaction(function () use ($access, $user, $eventId, $enabled, $rule, $mode, $email, $sms, $scheduled): EventCertificateSetting {
            Event::query()->whereKey($eventId)->lockForUpdate()->firstOrFail();
            $actor = User::query()->findOrFail($user->id);
            $event = $access->authorize($actor, $eventId);
            if ($mode !== 'manual' && $event->isCancelled()) {
                throw ValidationException::withMessages(['distributionMode' => 'A cancelled event cannot enable automatic distribution.']);
            }

            $settings = $access->configure($actor, $eventId, $enabled, $rule);
            $changed = $settings->distribution_mode !== $mode
                || $settings->distribution_email !== $email
                || $settings->distribution_sms !== $sms
                || $settings->distribution_scheduled_at?->toDateTimeString() !== $scheduled?->toDateTimeString()
                || ($mode !== 'manual' && (! $settings->distribution_enabled_at || ! $settings->distribution_version));
            if ($changed && $scheduled && $scheduled->lte(now())) {
                throw ValidationException::withMessages(['distributionScheduledAt' => 'Choose a future distribution date and time.']);
            }

            $settings->forceFill([
                'distribution_mode' => $mode,
                'distribution_email' => $email,
                'distribution_sms' => $sms,
                'distribution_scheduled_at' => $scheduled,
                'distribution_enabled_at' => $mode === 'manual' ? null : ($changed ? now() : $settings->distribution_enabled_at),
                'distribution_version' => $mode === 'manual' ? null : ($changed ? (string) \Illuminate\Support\Str::uuid() : $settings->distribution_version),
                'distribution_actor_id' => $mode === 'manual' ? null : ($changed ? $actor->id : $settings->distribution_actor_id),
            ])->save();

            return $settings;
        });
    }
}
