<div class="space-y-2">
    <div class="flex flex-wrap gap-2">
        @forelse ($features as $feature)
            <x-filament::badge color="gray">{{ $feature }}</x-filament::badge>
        @empty
            <span class="text-sm text-gray-500 dark:text-gray-400">Basic event setup</span>
        @endforelse
    </div>
    <p class="text-xs text-gray-500 dark:text-gray-400">These are recommendations. Choose admission and configure available features separately.</p>
</div>
