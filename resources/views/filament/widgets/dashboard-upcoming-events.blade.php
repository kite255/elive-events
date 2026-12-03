<x-filament-widgets::widget>
    <div class="elive-dashboard-compact-panel elive-dashboard-upcoming-panel">
    <x-filament::section heading="Upcoming events">
        <x-slot name="headerEnd">
            @if (\App\Filament\Resources\Events\EventResource::canViewAny())
                <x-filament::link :href="\App\Filament\Resources\Events\EventResource::getUrl('index')">View all</x-filament::link>
            @endif
        </x-slot>
        <div class="elive-upcoming-events">
            @forelse ($this->upcomingEvents() as $event)
                <div class="elive-upcoming-row">
                    <span class="elive-dashboard-event-icon"><x-filament::icon icon="heroicon-o-calendar-days" class="h-5 w-5" /></span>
                    <div class="elive-dashboard-event-details">
                    <a class="elive-upcoming-name" href="{{ \App\Filament\Resources\Events\EventResource::getUrl('workspace', ['record' => $event->id]) }}">
                        {{ $event->name }}
                    </a>
                    <time class="elive-upcoming-date" datetime="{{ $event->starts_at?->toIso8601String() }}">{{ $event->starts_at?->format('d M Y, H:i') }}</time>
                    </div>
                    <span class="elive-upcoming-status">{{ ucfirst($event->status) }}</span>
                </div>
            @empty
                <div class="elive-dashboard-empty">
                    <span class="elive-dashboard-event-icon"><x-filament::icon icon="heroicon-o-calendar-days" class="h-5 w-5" /></span>
                    <strong>No upcoming events</strong>
                    <p>Your upcoming scheduled events will appear here.</p>
                </div>
            @endforelse
        </div>
    </x-filament::section>
    </div>
</x-filament-widgets::widget>
