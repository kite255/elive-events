<x-filament-panels::page>
    @if ($workspaceEventId === null)
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-0">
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
            </div>
        </div>
    @endif

    @if ($selectedEvent)
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <p class="font-medium">{{ $selectedEvent->name }}</p>
                <p class="text-sm text-gray-500 dark:text-gray-400">Generate, distribute and print participant badges.</p>
            </div>
            <x-filament::button tag="a" :href="$printUrl" color="gray" outlined icon="heroicon-o-printer">Print Station</x-filament::button>
        </div>
        <div class="elive-overview-grid">
            @foreach ($stats as $label => $value)
                <div class="elive-overview-stat">
                    <span class="elive-overview-label">{{ $label }}</span>
                    <strong class="elive-overview-value tabular-nums">{{ number_format($value) }}</strong>
                </div>
            @endforeach
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400">Recorded status counts. File availability and eligibility are checked individually below.</p>
        <x-filament::section>
            <x-slot name="heading">Participant badges</x-slot>
            <x-slot name="description">Delivery shows the latest recorded badge resend per channel, not initial registration messages. Sent does not mean delivered.</x-slot>
            <x-slot name="headerEnd">
                <div class="flex flex-wrap items-center gap-2">
                <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-path" wire:click="$refresh" wire:loading.attr="disabled">Refresh</x-filament::button>
                <x-filament::button size="sm" color="info" icon="heroicon-o-plus" wire:click="generateMissingBadges({{ $selectedEvent->id }})" wire:confirm="Generate missing badges for all eligible attendees in this event? Existing available badges will be retained." wire:loading.attr="disabled">
                    Generate Missing Badges
                </x-filament::button>
                </div>
            </x-slot>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4 mb-4">
                <x-filament::input.wrapper>
                    <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Search name or badge number" aria-label="Search badges" />
                </x-filament::input.wrapper>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="badgeFilter" aria-label="Badge status">
                        <option value="all">All attendees</option>
                        <option value="generated">With badge record</option>
                        <option value="printed">Printed</option>
                        <option value="failed">Failed</option>
                        <option value="missing">No badge record</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="categoryFilter" aria-label="Attendee category">
                        <option value="all">All categories</option>
                        <option value="none">Uncategorized</option>
                        @foreach ($categories as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="badgeTypeFilter" aria-label="Assigned badge type">
                        <option value="all">All badge types</option>
                        <option value="none">No assigned type</option>
                        @foreach ($badgeTypes as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            @if ($search !== '' || $badgeFilter !== 'all' || $categoryFilter !== 'all' || $badgeTypeFilter !== 'all')
                <div class="mb-3">
                    <x-filament::button size="xs" color="gray" icon="heroicon-o-x-mark" wire:click="resetFilters">Clear filters</x-filament::button>
                </div>
            @endif
            @if (count($selectedAttendees))
                <div class="flex flex-wrap items-center gap-3 mb-4">
                    <span class="text-sm font-medium">{{ count($selectedAttendees) }} selected (maximum 100)</span>
                    <x-filament::button size="sm" color="info" icon="heroicon-o-plus" wire:click="generateSelectedBadges({{ $selectedEvent->id }})" wire:confirm="Generate missing badges for the selected attendees only? Existing badges will be retained." wire:loading.attr="disabled">Generate Selected</x-filament::button>
                    <x-filament::dropdown placement="bottom-end">
                        <x-slot name="trigger">
                            <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-down-tray">Download Selected</x-filament::button>
                        </x-slot>
                        <x-filament::dropdown.list>
                            <x-filament::dropdown.list.item wire:click="downloadSelected({{ $selectedEvent->id }}, 'png')" wire:loading.attr="disabled">PNG ZIP</x-filament::dropdown.list.item>
                            <x-filament::dropdown.list.item wire:click="downloadSelected({{ $selectedEvent->id }}, 'pdf')" wire:loading.attr="disabled">PDF ZIP</x-filament::dropdown.list.item>
                        </x-filament::dropdown.list>
                    </x-filament::dropdown>
                    <x-filament::button size="sm" color="info" icon="heroicon-o-printer" wire:click="printSelected({{ $selectedEvent->id }})" wire:loading.attr="disabled">Print Selected</x-filament::button>
                    <x-filament::dropdown placement="bottom-end">
                        <x-slot name="trigger">
                            <x-filament::button size="sm" color="gray" icon="heroicon-o-paper-airplane">Resend Selected</x-filament::button>
                        </x-slot>
                        <x-filament::dropdown.list>
                            @foreach (['email' => 'Email', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'] as $channel => $label)
                                <x-filament::dropdown.list.item wire:click="resendSelected({{ $selectedEvent->id }}, '{{ $channel }}')" wire:confirm="Request badge resend via {{ $label }} for {{ count($selectedAttendees) }} selected attendees? Missing badges, unavailable channels and recent requests will be skipped." wire:loading.attr="disabled">
                                    {{ $label }}
                                </x-filament::dropdown.list.item>
                            @endforeach
                        </x-filament::dropdown.list>
                    </x-filament::dropdown>
                    <x-filament::button size="sm" color="gray" wire:click="clearSelection">Clear selection</x-filament::button>
                </div>
            @endif
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-start">
                    <thead><tr class="border-b border-gray-200 dark:border-gray-700">
                        <th class="p-3 text-left"><span class="sr-only">Select attendee</span></th>
                        <th class="p-3 text-left">Attendee</th>
                        <th class="p-3 text-left">Badge number</th>
                        <th class="p-3 text-left">Status</th>
                        <th class="p-3 text-left">File</th>
                        <th class="p-3 text-left">Latest resend status</th>
                        <th class="p-3 text-left">Actions</th>
                    </tr></thead>
                    <tbody>
                        @forelse ($badges as $attendee)
                            @php
                                $eligible = app(\App\Services\RegistrationCommunicationEligibility::class)->allows($attendee);
                                $exists = $attendee->badgeSvgExists();
                                $url = $eligible && $exists ? $attendee->badgeUrl() : null;
                                $hasPng = $eligible && $attendee->badgePngExists();
                                $hasPdf = $eligible && $attendee->badgePdfExists();
                                $statusColor = match ($attendee->badge_status) { 'generated', 'printed' => 'success', 'failed' => 'danger', 'generating' => 'warning', default => 'gray' };
                                $channels = $eligible && \App\Filament\Resources\Attendees\AttendeeResource::canManageBadge($attendee)
                                    ? app(\App\Services\BadgeDeliveryService::class)->availableChannels($attendee) : [];
                            @endphp
                            <tr wire:key="badge-{{ $attendee->id }}" class="border-b border-gray-200 dark:border-gray-700">
                                <td class="p-3">
                                    <x-filament::input.checkbox wire:model.live="selectedAttendees" value="{{ $attendee->id }}" :disabled="! $eligible" aria-label="Select {{ $attendee->full_name }}" />
                                </td>
                                <td class="p-3"><div class="font-medium">{{ $attendee->full_name }}</div><div class="text-xs text-gray-500">{{ $attendee->category?->name ?? 'Uncategorized' }}</div><div class="text-xs text-gray-500">{{ $attendee->badgeType?->name ?? 'No assigned badge type' }}</div></td>
                                <td class="p-3">{{ $attendee->badge_number ?: '—' }}</td>
                                <td class="p-3"><x-filament::badge :color="$statusColor">{{ \Illuminate\Support\Str::headline($attendee->badge_status ?: 'Not generated') }}</x-filament::badge></td>
                                <td class="p-3"><span class="inline-flex items-center gap-1">
                                    <x-filament::icon :icon="$exists ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-circle'" @class(['h-4 w-4', 'text-success-600' => $exists, 'text-gray-400' => ! $exists]) />
                                    {{ $exists ? 'Available' : 'Missing' }}
                                </span></td>
                                <td class="p-3">
                                    <div class="flex flex-col items-start gap-1">
                                        @forelse ($latestResends->get($attendee->id, collect())->sortBy('channel') as $log)
                                            @php
                                                $deliveryColor = match ($log->status) {
                                                    'delivered' => 'success',
                                                    'sent' => 'info',
                                                    'pending', 'queued', 'sending' => 'warning',
                                                    'failed' => 'danger',
                                                    default => 'gray',
                                                };
                                                $deliveryLabel = $log->status === 'sending' && filled($log->error) ? 'Needs review' : $log->statusLabel();
                                                $deliveryTime = match ($log->status) {
                                                    'delivered' => $log->delivered_at,
                                                    'sent' => $log->sent_at,
                                                    'failed' => $log->failed_at,
                                                    default => $log->updated_at,
                                                };
                                            @endphp
                                            <x-filament::badge :color="$deliveryColor">{{ $log->channelLabel() }}: {{ $deliveryLabel }}</x-filament::badge>
                                            <span class="text-xs text-gray-500">{{ ($deliveryTime ?? $log->created_at)?->format('d M Y, H:i') }}</span>
                                        @empty
                                            <span class="text-xs text-gray-500">No resend recorded</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="p-3"><div class="flex flex-wrap gap-2">
                                    @if ($url)
                                        <x-filament::button size="xs" color="gray" tag="a" :href="$url" target="_blank" rel="noopener noreferrer" icon="heroicon-o-eye">View</x-filament::button>
                                    @endif
                                    @if ($hasPng || $hasPdf)
                                        <x-filament::dropdown placement="bottom-end">
                                            <x-slot name="trigger">
                                                <x-filament::button size="xs" color="gray" icon="heroicon-o-arrow-down-tray">Download</x-filament::button>
                                            </x-slot>
                                            <x-filament::dropdown.list>
                                                @if ($hasPng)
                                                    <x-filament::dropdown.list.item icon="heroicon-o-photo" wire:click="downloadBadge({{ $attendee->id }}, 'png')" wire:loading.attr="disabled">PNG</x-filament::dropdown.list.item>
                                                @endif
                                                @if ($hasPdf)
                                                    <x-filament::dropdown.list.item icon="heroicon-o-document" wire:click="downloadBadge({{ $attendee->id }}, 'pdf')" wire:loading.attr="disabled">PDF</x-filament::dropdown.list.item>
                                                @endif
                                            </x-filament::dropdown.list>
                                        </x-filament::dropdown>
                                    @endif
                                    @if ($eligible)
                                        <x-filament::button size="xs" color="info" tag="a" :href="\App\Filament\Pages\BadgePrintStation::getUrl(['event_id' => $selectedEvent->id, 'attendee' => $attendee->id])" icon="heroicon-o-printer">Print</x-filament::button>
                                    @endif
                                    @if ($eligible)
                                        <x-filament::dropdown placement="bottom-end">
                                            <x-slot name="trigger">
                                                <x-filament::button size="xs" color="gray" icon="heroicon-o-ellipsis-horizontal">More</x-filament::button>
                                            </x-slot>
                                            <x-filament::dropdown.list>
                                                <x-filament::dropdown.list.item icon="heroicon-o-arrow-path" wire:click="generateBadge({{ $attendee->id }})" wire:confirm="Generate or replace this attendee's badge?" wire:loading.attr="disabled">
                                                    {{ $exists ? 'Regenerate badge' : 'Generate badge' }}
                                                </x-filament::dropdown.list.item>
                                                @if ($url)
                                                    <x-filament::dropdown.list.item icon="heroicon-o-link" x-on:click="navigator.clipboard.writeText(@js($url))">Copy badge link</x-filament::dropdown.list.item>
                                                @endif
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
                            <tr><td colspan="7" class="p-6 text-center text-gray-500">No matching badge records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $badges->links() }}</div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
