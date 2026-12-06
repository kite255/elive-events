<div class="elive-dashboard-select">
    <x-filament::input.wrapper>
        <x-filament::input.select id="{{ $switcherId }}" wire:change="openEvent($event.target.value)">
            <option value="" @selected($currentEventId === null) disabled>Select an event</option>
            @foreach ($this->eventOptions() as $event)
                <option value="{{ $event->id }}" @selected($currentEventId === $event->id)>{{ $event->name }}</option>
            @endforeach
        </x-filament::input.select>
    </x-filament::input.wrapper>
</div>
