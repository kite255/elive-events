<x-filament-widgets::widget>
    <div class="elive-operations-overview">
        <h2 class="elive-dashboard-section-title">Operations overview</h2>
        <div class="elive-overview-grid">
            @foreach ($this->getCachedStats() as $stat)
                <div class="elive-overview-stat">
                    @if ($stat->getIcon())
                        <span class="elive-dashboard-stat-icon"><x-filament::icon :icon="$stat->getIcon()" class="elive-overview-icon" /></span>
                    @endif
                    <span class="elive-overview-label">{{ $stat->getLabel() }}</span>
                    <span class="elive-overview-value">{{ $stat->getValue() }}</span>
                </div>
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
