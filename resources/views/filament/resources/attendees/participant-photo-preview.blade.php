<div class="flex justify-center">
    @if ($photo !== null)
        <img src="{{ $photo }}" alt="Participant photograph"
             class="max-h-96 max-w-full rounded-lg object-contain">
    @else
        <p class="text-sm text-gray-600 dark:text-gray-400">No photograph is available.</p>
    @endif
</div>
