<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Event badges</x-slot>
        <x-slot name="description">Monitor recorded badge status and open the print station for the selected event.</x-slot>
        <label for="badge-event" class="block text-sm font-medium mb-2">Event</label>
        <x-filament::input.wrapper>
            <x-filament::input.select id="badge-event" wire:model.live="eventId">
                @if ($events->isEmpty())
                    <option value="">No accessible events</option>
                @endif
                @foreach ($events as $event)
                    <option value="{{ $event->id }}">{{ $event->name }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </x-filament::section>

    @if ($selectedEvent)
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
            @foreach ($stats as $label => $value)
                <x-filament::section>
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                    <p class="mt-2 text-3xl font-semibold tabular-nums">{{ number_format($value) }}</p>
                </x-filament::section>
            @endforeach
        </div>
        <p class="text-sm text-gray-500 dark:text-gray-400">Counts reflect database records, not verified files or payment eligibility. No badge record does not necessarily mean a badge is due.</p>
        <x-filament::section>
            <x-slot name="heading">Badge operations</x-slot>
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">Generate, inspect and print badges using the existing event-scoped print station.</p>
            <x-filament::button tag="a" :href="$printUrl" icon="heroicon-o-printer">Open Print Station</x-filament::button>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">Badge records</x-slot>
            <div class="grid gap-3 sm:grid-cols-2 mb-4">
                <x-filament::input.wrapper>
                    <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Search name or badge number" aria-label="Search badges" />
                </x-filament::input.wrapper>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="badgeFilter" aria-label="Badge status">
                        <option value="generated">With badge record</option>
                        <option value="all">All attendees</option>
                        <option value="printed">Printed status</option>
                        <option value="failed">Failed status</option>
                        <option value="missing">No badge record</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-start">
                    <thead><tr class="border-b border-gray-200 dark:border-gray-700">
                        <th class="p-3 text-start">Attendee</th>
                        <th class="p-3 text-start">Badge number</th>
                        <th class="p-3 text-start">Status</th>
                        <th class="p-3 text-start">File</th>
                        <th class="p-3 text-start">Actions</th>
                    </tr></thead>
                    <tbody>
                        @forelse ($badges as $attendee)
                            @php
                                $eligible = app(\App\Services\RegistrationCommunicationEligibility::class)->allows($attendee);
                                $exists = $attendee->badgeSvgExists();
                                $url = $eligible && $exists ? $attendee->badgeUrl() : null;
                                $channels = $eligible && \App\Filament\Resources\Attendees\AttendeeResource::canManageBadge($attendee)
                                    ? app(\App\Services\BadgeDeliveryService::class)->availableChannels($attendee) : [];
                            @endphp
                            <tr wire:key="badge-{{ $attendee->id }}" class="border-b border-gray-200 dark:border-gray-700">
                                <td class="p-3"><div class="font-medium">{{ $attendee->full_name }}</div><div class="text-xs text-gray-500">{{ $attendee->category?->name ?? 'Uncategorized' }}</div></td>
                                <td class="p-3">{{ $attendee->badge_number ?: '—' }}</td>
                                <td class="p-3">{{ \Illuminate\Support\Str::headline($attendee->badge_status ?: 'Not generated') }}</td>
                                <td class="p-3">{{ $exists ? 'Available' : 'Missing' }}</td>
                                <td class="p-3"><div class="flex flex-wrap gap-2">
                                    @if ($url)
                                        <x-filament::button size="xs" color="gray" tag="a" :href="$url" target="_blank" rel="noopener noreferrer" icon="heroicon-o-eye">View</x-filament::button>
                                    @endif
                                    @if ($eligible && $attendee->badgePngExists())
                                        <x-filament::button size="xs" color="gray" wire:click="downloadBadge({{ $attendee->id }}, 'png')" wire:loading.attr="disabled" icon="heroicon-o-arrow-down-tray">PNG</x-filament::button>
                                    @endif
                                    @if ($eligible && $attendee->badgePdfExists())
                                        <x-filament::button size="xs" color="gray" wire:click="downloadBadge({{ $attendee->id }}, 'pdf')" wire:loading.attr="disabled" icon="heroicon-o-arrow-down-tray">PDF</x-filament::button>
                                    @endif
                                    <x-filament::button size="xs" tag="a" :href="\App\Filament\Pages\BadgePrintStation::getUrl(['event_id' => $selectedEvent->id, 'attendee' => $attendee->id])" icon="heroicon-o-printer">Manage</x-filament::button>
                                    @if ($eligible)
                                        <x-filament::dropdown placement="bottom-end">
                                            <x-slot name="trigger">
                                                <x-filament::button size="xs" color="gray" icon="heroicon-o-ellipsis-horizontal">More</x-filament::button>
                                            </x-slot>
                                            <x-filament::dropdown.list>
                                                <x-filament::dropdown.list.item icon="heroicon-o-arrow-path" wire:click="generateBadge({{ $attendee->id }})" wire:confirm="Generate or replace this attendee's badge?" wire:loading.attr="disabled">
                                                    {{ $exists ? 'Regenerate badge' : 'Generate badge' }}
                                                </x-filament::dropdown.list.item>
                                                @foreach ($channels as $channel => $label)
                                                    <x-filament::dropdown.list.item icon="heroicon-o-paper-airplane" wire:click="resendBadge({{ $attendee->id }}, '{{ $channel }}')" wire:confirm="Queue badge delivery via {{ $label }} to this attendee?" wire:loading.attr="disabled">
                                                        Resend via {{ $label }}
                                                    </x-filament::dropdown.list.item>
                                                @endforeach
                                            </x-filament::dropdown.list>
                                        </x-filament::dropdown>
                                    @endif
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-gray-500">No matching badge records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $badges->links() }}</div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
