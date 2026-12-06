<x-filament-widgets::widget class="min-w-0 max-w-full">
    @if ($currentEventId !== null)
        <div class="w-full sm:w-64">
            <label for="workspace-event-switcher" class="text-sm font-medium">Switch event</label>
            @include('filament.widgets.partials.event-switcher-input', ['switcherId' => 'workspace-event-switcher'])
        </div>
    @else
        <div class="elive-dashboard-welcome">
            <div class="elive-dashboard-welcome-copy">
                <h2>Manage your events</h2>
                <p>Open an event workspace to manage its registration, ticketing and operations.</p>
            </div>
            <div class="elive-dashboard-toolbar">
                <label for="dashboard-event-switcher" class="text-sm font-medium">Event workspace</label>
                @include('filament.widgets.partials.event-switcher-input', ['switcherId' => 'dashboard-event-switcher'])
                @if (\App\Filament\Resources\Events\EventResource::canCreate())
                    <x-filament::button tag="a" color="primary" icon="heroicon-o-plus" class="elive-dashboard-primary" :href="\App\Filament\Resources\Events\EventResource::getUrl('create')">Create event</x-filament::button>
                @endif
            </div>
        </div>
    @endif
</x-filament-widgets::widget>
