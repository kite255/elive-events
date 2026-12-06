<x-filament-panels::page>
    @php
        $event = $this->event();
        $stats = $this->metrics();
        $registration = $this->registrationMetrics();
        $blockers = $this->publicationBlockers();
        $admissionLinks = $this->publicAdmissionLinks();
        $links = collect($this->moduleLinks())->keyBy('label');
        $shortcuts = [
            'Participant Types' => 'Configure participant categories and registration fees.',
            'Registration' => 'Configure event registration fields.',
            'Attendees' => 'Manage registered attendees.',
            'Ticket orders' => 'Review ticket purchases.',
            'Ticket types' => 'Manage ticket categories.',
            'Check-in station' => 'Manage event check-in.',
            'Communications' => 'Communicate with attendees.',
            'Certificates' => 'Manage event certificates.',
            'Finance overview' => 'Review event finances.',
            'Event performance' => 'Review event performance.',
        ];
        $statusColor = match ($event->status) {
            'active' => 'success',
            'completed' => 'info',
            'cancelled' => 'danger',
            default => 'gray',
        };
    @endphp

    <div class="elive-workspace-content elive-workspace-overview">
        <section class="elive-workspace-summary">
            <div class="elive-workspace-summary-copy">
                <div class="elive-workspace-status">
                    <span>{{ $event->eventTypeLabel() }}</span>
                    <x-filament::badge :color="$statusColor">{{ ucfirst($event->status) }}</x-filament::badge>
                </div>
                <div class="elive-workspace-meta">
                    @if ($event->starts_at)
                        <span><x-filament::icon icon="heroicon-o-calendar-days" />{{ $event->starts_at->format('d M Y, H:i') }}</span>
                    @endif
                    @if ($event->venue)
                        <span><x-filament::icon icon="heroicon-o-map-pin" />{{ $event->venue }}</span>
                    @endif
                </div>
            </div>
            <div class="flex w-full flex-wrap items-end gap-3 sm:w-auto">
                @livewire(\App\Filament\Widgets\DashboardEventSwitcher::class, ['currentEventId' => $event->id], key('workspace-switcher-'.$event->id))
                @if ($settings = $links->get('Event settings'))
                    <x-filament::button tag="a" color="info" icon="heroicon-o-cog-6-tooth" :href="$settings['url']" class="elive-workspace-settings-button">Event settings</x-filament::button>
                @endif
            </div>
        </section>

        @if ($blockers !== null)
            <x-filament::section heading="Publication readiness">
                @if ($blockers === [])
                    <x-filament::badge color="success">Configuration checks passed</x-filament::badge>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Review checkout and message delivery separately before publishing.</p>
                @else
                    <x-filament::badge color="warning">Setup required</x-filament::badge>
                    <ul class="mt-3 list-disc space-y-1 ps-5 text-sm">
                        @foreach ($blockers as $blocker)
                            <li>{{ $blocker }}</li>
                        @endforeach
                    </ul>
                @endif
                @if ($settings = $links->get('Event settings'))
                    <div class="mt-3">
                        <x-filament::button tag="a" color="info" :href="$settings['url']">Review settings and publish</x-filament::button>
                    </div>
                @endif
            </x-filament::section>
        @endif

        @if ($admissionLinks !== [])
            <x-filament::section heading="Public admission links">
                <div class="space-y-4">
                    @foreach ($admissionLinks as $link)
                        <div class="space-y-2" x-data="{ copied: false, failed: false }">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-medium">{{ $link['label'] }}</span>
                                <x-filament::badge :color="$link['available'] ? 'success' : 'gray'">
                                    {{ $link['available'] ? 'Enabled' : 'Not available for sharing' }}
                                </x-filament::badge>
                            </div>
                            @if ($link['available'])
                                <div class="flex flex-wrap items-center gap-2">
                                    <input type="url" readonly aria-label="{{ $link['label'] }} URL" value="{{ $link['url'] }}" class="min-w-0 flex-1 rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900" />
                                    <x-filament::button color="gray" icon="heroicon-o-clipboard-document" x-on:click="copied = false; failed = false; try { await navigator.clipboard.writeText(@js($link['url'])); copied = true } catch (error) { failed = true }">Copy link</x-filament::button>
                                    <x-filament::button tag="a" :href="$link['url']" target="_blank" rel="noopener noreferrer" color="info" icon="heroicon-o-arrow-top-right-on-square">Open</x-filament::button>
                                </div>
                                <p x-show="copied" x-cloak role="status" class="text-sm">Link copied.</p>
                                <p x-show="failed" x-cloak role="status" class="text-sm">Copy failed. Select and copy the URL manually.</p>
                            @else
                                <p class="text-sm text-gray-500 dark:text-gray-400">Publish the event and ensure admission is open before sharing.</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif

        @if ($stats !== [])
            <section aria-labelledby="elive-workspace-stats-heading">
                <h2 id="elive-workspace-stats-heading" class="elive-dashboard-section-title">Event overview</h2>
                <div class="elive-overview-grid">
                    @foreach ($stats as $stat)
                        <div class="elive-overview-stat">
                            <span class="elive-dashboard-stat-icon"><x-filament::icon :icon="$stat['icon']" class="elive-overview-icon" /></span>
                            <span class="elive-overview-label">{{ $stat['label'] }}</span>
                            <span class="elive-overview-value">{{ number_format($stat['value']) }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($registration !== null)
            <x-filament::section heading="Registration payments">
                <div class="elive-overview-grid">
                    @foreach (['registered' => 'Attendee records', 'paid' => 'Fully paid', 'unpaid' => 'Outstanding payment', 'complimentary' => 'Complimentary'] as $key => $label)
                        <div class="elive-overview-stat">
                            <span class="elive-overview-label">{{ $label }}</span>
                            <span class="elive-overview-value">{{ number_format($registration[$key]) }}</span>
                        </div>
                    @endforeach
                </div>
                @if ($registration['unknown_price'] > 0)
                    <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">{{ number_format($registration['unknown_price']) }} attendee records have no locked registration price.</p>
                @endif
                <div class="mt-4">
                    <h3 class="text-sm font-medium">Completed registration payments</h3>
                    @forelse ($registration['revenue'] as $currency => $minor)
                        <p class="mt-1 text-xl font-semibold">{{ $currency }} {{ number_format($minor / 100, 2) }}</p>
                    @empty
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">No completed registration payments.</p>
                    @endforelse
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Gross completed payments, not net settlement. Payment totals are separated by currency. Paid, outstanding and complimentary counts exclude ineligible registrations and records without a locked price.</p>
                </div>
            </x-filament::section>
        @endif

        @if ($links->only(array_keys($shortcuts))->isNotEmpty())
            <section aria-labelledby="elive-workspace-actions-heading">
                <h2 id="elive-workspace-actions-heading" class="elive-dashboard-section-title">Quick actions</h2>
                <div class="elive-workspace-shortcuts">
                    @foreach ($shortcuts as $label => $description)
                        @if ($link = $links->get($label))
                            <a href="{{ $link['url'] }}" class="elive-workspace-shortcut">
                                <span class="elive-dashboard-stat-icon"><x-filament::icon :icon="$link['icon']" class="elive-overview-icon" /></span>
                                <span class="elive-workspace-shortcut-copy">
                                    <strong>{{ $label }}</strong>
                                    <span>{{ $description }}</span>
                                </span>
                                <x-filament::icon icon="heroicon-o-arrow-right" class="elive-workspace-shortcut-arrow" />
                            </a>
                        @endif
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
