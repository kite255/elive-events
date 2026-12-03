<x-filament-panels::page>
    @php($event = $this->event())
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold">{{ $event->name }}</h2>
            <p class="text-sm text-gray-500">Manage certificate availability and eligibility for this event.</p>
        </div>
        <x-filament::button color="gray" tag="a" :href="\App\Filament\Resources\Events\EventResource::getUrl('certificates', ['record' => $event])">Certificates</x-filament::button>
        <x-filament::button tag="a" :href="\App\Filament\Resources\Events\EventResource::getUrl('certificate-templates', ['record' => $event])">Certificate templates</x-filament::button>
    </div>

    <form wire:submit="saveSettings" class="space-y-4">
        <x-filament::section>
            <x-slot name="heading">Certificate availability</x-slot>
            <label class="flex items-center gap-3 text-sm font-medium">
                <input type="checkbox" wire:model.live="enabled" class="rounded border-gray-300">
                Enable certificates for this event
            </label>
            <p class="mt-2 text-sm text-gray-500">Enabling certificates does not generate or issue them automatically. Distribution is configured separately below.</p>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Eligibility</x-slot>
            <fieldset @disabled(! $enabled) class="space-y-3">
                @foreach ([
                    'registered' => ['Registered attendees', 'Accepted registrations, including approved and checked-in attendees.'],
                    'confirmed' => ['Confirmed attendees', 'Approved, confirmed or checked-in attendees.'],
                    'checked_in' => ['Checked-in attendees', 'Attendees with recorded event attendance.'],
                    'manual' => ['Manual selection', 'Select eligible attendees individually when issuing certificates.'],
                ] as $value => [$label, $description])
                    <label class="flex items-start gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                        <input type="radio" wire:model="eligibilityRule" value="{{ $value }}" class="mt-1 border-gray-300">
                        <span><span class="block text-sm font-medium">{{ $label }}</span><span class="block text-sm text-gray-500">{{ $description }}</span></span>
                    </label>
                @endforeach
            </fieldset>
            @error('eligibility_rule') <p class="mt-2 text-sm text-danger-600">{{ $message }}</p> @enderror
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Certificate distribution</x-slot>
            <x-slot name="description">Choose when and how successfully issued certificates are distributed.</x-slot>
            @if (! config('queue.certificate_distribution_enabled', false))
                <p class="mb-4 text-sm text-gray-500">Automatic distribution is paused by the system administrator. You can save settings, but automatic jobs will not be queued until the system-wide control is enabled.</p>
            @endif
            <fieldset @disabled(! $enabled) class="space-y-4">
                <div class="grid gap-3 lg:grid-cols-3">
                    @foreach ([
                        'manual' => ['Manual', 'Review issued certificates and send them yourself.'],
                        'automatic' => ['Automatic', 'Queue delivery after successful issuance.'],
                        'scheduled' => ['Scheduled', 'Queue delivery from the selected date and time.'],
                    ] as $value => [$label, $description])
                        <label class="flex items-start gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                            <input type="radio" wire:model.live="distributionMode" value="{{ $value }}" class="mt-1 border-gray-300">
                            <span><span class="block text-sm font-medium">{{ $label }}</span><span class="block text-sm text-gray-500">{{ $description }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('distributionMode') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                @if ($distributionMode !== 'manual')
                    <div class="space-y-2">
                        <p class="text-sm font-medium">Delivery channels</p>
                        <div class="flex flex-wrap gap-6">
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="distributionEmail" class="rounded border-gray-300"> Email</label>
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="distributionSms" class="rounded border-gray-300"> SMS</label>
                        </div>
                        @if ($distributionSms)
                            <p class="text-xs text-gray-500">SMS messages may incur charges.</p>
                        @endif
                    </div>
                    @if ($distributionMode === 'scheduled')
                        <label class="block text-sm font-medium">Distribution date and time (EAT)
                            <input type="datetime-local" wire:model="distributionScheduledAt" class="mt-1 block w-full max-w-sm rounded-lg border-gray-300 dark:bg-gray-900">
                        </label>
                        @error('distributionScheduledAt') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                        <p class="text-xs text-gray-500">Certificates issued after activation are eligible from this time, including certificates issued later.</p>
                    @endif
                    <p class="text-sm text-gray-500">Automation applies only to certificates issued from the activation time. Existing delivery records are not resent. Changing the distribution mode, channels or schedule starts a new activation period. Switching to Manual stops future automated submissions but cannot recall messages already submitted.</p>
                @endif
            </fieldset>
        </x-filament::section>

        <div class="flex justify-end">
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveSettings">Save settings</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
