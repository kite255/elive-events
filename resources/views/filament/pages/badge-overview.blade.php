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
    @endif
</x-filament-panels::page>
