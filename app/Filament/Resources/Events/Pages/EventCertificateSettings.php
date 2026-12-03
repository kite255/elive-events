<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Models\Event;
use App\Models\User;
use App\Services\EventCertificateAccess;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Livewire\Attributes\Locked;

class EventCertificateSettings extends Page
{
    protected static string $resource = EventResource::class;
    protected string $view = 'filament.resources.events.pages.event-certificate-settings';
    protected static ?string $title = 'Certificate settings';

    #[Locked]
    public int $eventId;

    public bool $enabled = false;
    public string $eligibilityRule = 'checked_in';
    public string $distributionMode = 'manual';
    public bool $distributionEmail = false;
    public bool $distributionSms = false;
    public ?string $distributionScheduledAt = null;

    public function mount(int|string $record): void
    {
        abort_unless(ctype_digit((string) $record), 404);
        $this->eventId = (int) $record;
        $settings = $this->event()->certificateSettings()->first();
        $this->enabled = (bool) $settings?->enabled;
        $this->eligibilityRule = $settings?->eligibility_rule ?? 'checked_in';
        $this->loadDistribution($settings);
    }

    private function loadDistribution(?\App\Models\EventCertificateSetting $settings): void
    {
        $this->distributionMode = $settings?->distribution_mode ?? 'manual';
        $this->distributionEmail = (bool) $settings?->distribution_email;
        $this->distributionSms = (bool) $settings?->distribution_sms;
        $this->distributionScheduledAt = $settings?->distribution_scheduled_at?->copy()->setTimezone('Africa/Dar_es_Salaam')->format('Y-m-d\TH:i');
    }

    protected function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function event(): Event
    {
        return app(EventCertificateAccess::class)->authorize($this->user(), $this->eventId);
    }

    public function saveSettings(): void
    {
        $settings = app(\App\Services\EventCertificateDistributionSettings::class)->configure(
            $this->user(), $this->eventId, $this->enabled, $this->eligibilityRule,
            $this->distributionMode, $this->distributionEmail, $this->distributionSms, $this->distributionScheduledAt
        );
        $this->loadDistribution($settings);

        Notification::make()->title('Certificate settings saved')->success()->send();
    }
}
