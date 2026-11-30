<x-filament-panels::page>
    @php
        $config = $template->getDesignConfigWithDefaults();

        $enabledElements = $config['enabled_elements'] ?? [
            'name',
            'category',
            'organization',
            'position',
            'badge_number',
            'qr_code',
        ];

        if (! is_array($enabledElements)) {
            $enabledElements = [];
        }

        $savedElements = $config['elements'] ?? [];

        if (! is_array($savedElements)) {
            $savedElements = [];
        }

        $elementLabels = [
            'name' => 'Attendee Name',
            'category' => 'Category',
            'organization' => 'Organization',
            'position' => 'Position / Title',
            'badge_number' => 'Badge Number',
            'qr_code' => 'QR Code',
            'badge_type' => 'Badge Type',
            'logo' => 'Logo',
        ];

        $visibleElementLabels = collect($enabledElements)
            ->map(fn ($key) => $elementLabels[$key] ?? null)
            ->filter()
            ->values();

        if (data_get($config, 'logo.enabled') && filled($template->logo_path) && ! $visibleElementLabels->contains('Logo')) {
            $visibleElementLabels->push('Logo');
        }

        $backgroundUrl = $template->backgroundImageUrl();

        $templateSize = ((int) data_get($config, 'canvas.width', $template->width ?? 420))
            . 'px × '
            . ((int) data_get($config, 'canvas.height', $template->height ?? 620))
            . 'px';

        $eventName = $template->event?->name
            ?? $template->event?->title
            ?? 'Global Template';

        $categoryName = $template->category?->name ?? 'All Categories';
        $badgeTypeName = $template->badgeType?->name ?? 'All Badge Types';

        $statusLabel = $template->is_active ? 'Active Template' : 'Inactive Template';
        $statusClass = $template->is_active ? 'is-active' : 'is-inactive';
    @endphp

    <style>
        .elive-preview-wrapper { display: grid; gap: 12px; }
        .elive-preview-card { min-width: 0; color: #161943; }
        .elive-preview-header { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
        .elive-kicker { display: none; }
        .elive-title { font-size: 20px; font-weight: 700; margin: 0; }
        .elive-subtitle { color: #64748b; font-size: 13px; }
        .elive-status { font-size: 12px; padding: 4px 9px; border-radius: 6px; }
        .elive-status.is-active { background: #dcfce7; color: #166534; }
        .elive-status.is-inactive { background: #e2e8f0; color: #475569; }
        .elive-preview-grid { display: grid; grid-template-columns: minmax(260px, 34fr) minmax(0, 66fr); gap: 16px; align-items: start; }
        .elive-info-panel, .elive-badge-preview-box { min-width: 0; border: 1px solid #e2e8f0; border-radius: 10px; background: white; padding: 14px; }
        .elive-section-title { font-size: 14px; font-weight: 700; margin: 0 0 8px; }
        .elive-info-grid { display: grid; }
        .elive-info-box { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; padding: 8px 0; border-bottom: 1px solid #e2e8f0; }
        .elive-label { font-size: 12px; color: #64748b; flex-shrink: 0; }
        .elive-value { font-size: 13px; font-weight: 600; text-align: right; overflow-wrap: anywhere; }
        .elive-element-list { margin-top: 14px; }
        .elive-element-chips { display: flex; flex-wrap: wrap; gap: 5px; }
        .elive-chip { border: 1px solid #e2e8f0; padding: 3px 7px; border-radius: 5px; font-size: 11px; }
        .elive-actions, .elive-preview-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 7px; }
        .elive-actions { margin-top: 14px; }
        .elive-badge-preview-box { position: sticky; top: 88px; }
        .elive-badge-preview-title { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; font-size: 14px; margin-bottom: 8px; }
        .elive-size-pill { color: #64748b; font-size: 12px; }
        .elive-preview-tools { margin-bottom: 8px; }
        .elive-badge-preview-frame { box-sizing: border-box; height: clamp(320px, calc(100dvh - 270px), 900px); overflow: auto; padding: 12px; border-radius: 8px; background: #f1f5f9; }
        .elive-badge-preview-frame img { display: block; margin: 0 auto; max-width: none; height: auto; border-radius: 0; }
        .elive-empty { padding: 24px 10px; text-align: center; font-size: 13px; color: #64748b; }
        .elive-badge-preview-box:fullscreen { display: flex; flex-direction: column; width: 100%; height: 100%; border-radius: 0; }
        .elive-badge-preview-box:fullscreen .elive-badge-preview-frame { flex: 1 1 0; min-height: 0; height: auto; }
        .dark .elive-preview-card { color: #f4f4f5; }
        .dark .elive-info-panel, .dark .elive-badge-preview-box { background: #18181b; border-color: #3f3f46; }
        .dark .elive-info-box, .dark .elive-chip { border-color: #3f3f46; }
        .dark .elive-label, .dark .elive-subtitle, .dark .elive-size-pill, .dark .elive-empty { color: #a1a1aa; }
        .dark .elive-badge-preview-frame { background: #27272a; }
        @media (max-width: 1023px) {
            .elive-preview-grid { grid-template-columns: minmax(0, 1fr); }
            .elive-badge-preview-box { position: static; }
            .elive-badge-preview-frame { height: clamp(300px, 65dvh, 620px); }
        }
        @media print {
            .fi-sidebar, .fi-topbar, .elive-info-panel, .elive-preview-header, .elive-preview-tools { display: none !important; }
            .elive-preview-grid { display: block; }
            .elive-badge-preview-box, .elive-badge-preview-frame { position: static; border: none; height: auto; overflow: visible; background: white; }
            .elive-badge-preview-frame img { max-width: 100%; }
        }
    </style>

    <div class="elive-preview-wrapper">
        <div class="elive-preview-card">
            <div class="elive-preview-content">
                <div class="elive-preview-header">
                    <div>
                        <div class="elive-kicker">
                            Badge Template Preview
                        </div>

                        <h2 class="elive-title">
                            {{ $template->name }}
                        </h2>

                        <div class="elive-subtitle">
                            {{ $eventName }}
                        </div>
                    </div>

                    <div class="elive-status {{ $statusClass }}">
                        <span class="elive-status-dot"></span>
                        {{ $statusLabel }}
                    </div>
                </div>

                <div class="elive-preview-grid">
                    <div class="elive-info-panel">
                        <h3 class="elive-section-title">
                            Template Information
                        </h3>

                        <div class="elive-info-grid">
                            <div class="elive-info-box">
                                <div class="elive-label">Template Size</div>
                                <div class="elive-value">
                                    {{ $templateSize }}
                                </div>
                            </div>

                            <div class="elive-info-box">
                                <div class="elive-label">Default Template</div>
                                <div class="elive-value">
                                    {{ $template->is_default ? 'Yes' : 'No' }}
                                </div>
                            </div>

                            <div class="elive-info-box">
                                <div class="elive-label">Category</div>
                                <div class="elive-value">
                                    {{ $categoryName }}
                                </div>
                            </div>

                            <div class="elive-info-box">
                                <div class="elive-label">Badge Type</div>
                                <div class="elive-value">
                                    {{ $badgeTypeName }}
                                </div>
                            </div>

                            <div class="elive-info-box">
                                <div class="elive-label">Sample Attendee</div>
                                <div class="elive-value {{ $sampleAttendee ? '' : 'elive-muted-value' }}">
                                    {{ $sampleAttendee?->full_name ?? 'Sample Attendee (fictional)' }}
                                </div>
                            </div>

                            <div class="elive-info-box">
                                <div class="elive-label">Background</div>
                                <div class="elive-value">
                                    {{ $backgroundUrl ? 'Uploaded Image' : 'System Background' }}
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 space-y-3">
                            <p class="text-sm text-gray-600 dark:text-gray-400">Preview only. No badge is issued, no message is sent, and the sample QR cannot be used for check-in.</p>
                            @if ($template->event_id)
                                <label for="preview-attendee-search" class="text-sm font-medium">Find an attendee</label>
                                <x-filament::input.wrapper>
                                    <x-filament::input id="preview-attendee-search" type="search" wire:model.live.debounce.600ms="attendeeSearch" placeholder="Search attendee name" />
                                </x-filament::input.wrapper>
                                <x-filament::input.wrapper>
                                    <x-filament::input.select wire:model.live="sampleAttendeeId" aria-label="Sample attendee">
                                        <option value="">Fictional sample</option>
                                        @foreach ($options as $option)
                                            <option value="{{ $option->id }}">{{ $option->full_name }}</option>
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                                <p class="text-xs text-gray-500">Up to 100 matching attendees from this template's event, category and badge type.</p>
                            @endif
                            <span wire:loading class="text-sm text-gray-500">Rendering preview...</span>
                        </div>
                        <div class="elive-element-list">
                            <h3 class="elive-section-title">
                                Visible Elements
                            </h3>

                            @if ($visibleElementLabels->isNotEmpty())
                                <div class="elive-element-chips">
                                    @foreach ($visibleElementLabels as $label)
                                        <div class="elive-chip">
                                            <span class="elive-chip-dot"></span>
                                            {{ $label }}
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <div class="elive-empty">
                                    No visible elements selected.
                                </div>
                            @endif
                        </div>

                        <div class="elive-actions">
                            <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="$refresh" wire:loading.attr="disabled">Refresh preview</x-filament::button>

                            <x-filament::button tag="a" :href="\App\Filament\Resources\BadgeTemplates\BadgeTemplateResource::getUrl('design', ['record' => $template])" icon="heroicon-o-pencil-square">Edit Design</x-filament::button>

                            <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\BadgeTemplates\BadgeTemplateResource::getUrl('edit', ['record' => $template])">Edit Template</x-filament::button>
                        </div>
                    </div>

                    <div class="elive-badge-preview-box" x-data="{
                             zoom: 1, fit: true, expanded: false, observer: null,
                             init() {
                                 this.observer = new ResizeObserver(() => { if (this.fit) this.fitImage() });
                                 this.observer.observe(this.$refs.frame);
                                 this.$nextTick(() => this.fitImage());
                             },
                             destroy() { this.observer?.disconnect(); },
                             fitImage() {
                                 this.fit = true;
                                 const image = this.$refs.image;
                                 const frame = this.$refs.frame;
                                 if (!image || !image.naturalWidth || !frame) return;
                                 this.zoom = Math.min(1, Math.max(1, frame.clientWidth - 28) / image.naturalWidth, Math.max(1, frame.clientHeight - 28) / image.naturalHeight);
                                 frame.scrollTop = 0; frame.scrollLeft = 0;
                             },
                             setZoom(value) { this.fit = false; this.zoom = Math.max(.05, Math.min(2, value)); },
                             async expand() {
                                 try {
                                     if (document.fullscreenElement === this.$el) await document.exitFullscreen();
                                     else if (document.fullscreenEnabled && !document.fullscreenElement) await this.$el.requestFullscreen();
                                 } catch (error) { console.warn('Fullscreen unavailable', error); }
                             }
                         }" x-on:fullscreenchange="expanded = document.fullscreenElement === $el; if (fit) $nextTick(() => fitImage())">
                        <div class="elive-badge-preview-title">
                            <strong>Rendered preview (not valid for entry)</strong>
                            <span class="elive-size-pill">{{ $templateSize }}</span>
                        </div>

                        @if ($badgePreviewUrl)
                            <div class="elive-preview-tools">
                                <x-filament::button size="sm" color="gray" type="button" x-on:click="setZoom(zoom - .1)" icon="heroicon-o-minus" aria-label="Zoom out"/>
                                <span class="text-sm tabular-nums" x-text="Math.round(zoom * 100) + '%'"></span>
                                <x-filament::button size="sm" color="gray" type="button" x-on:click="setZoom(zoom + .1)" icon="heroicon-o-plus" aria-label="Zoom in"/>
                                <x-filament::button size="sm" color="gray" type="button" x-on:click="fitImage()">Fit</x-filament::button>
                                <x-filament::button size="sm" color="gray" type="button" x-on:click="setZoom(1)">100%</x-filament::button>
                                <x-filament::button size="sm" color="gray" type="button" x-show="document.fullscreenEnabled" x-on:click="expand()" icon="heroicon-o-arrows-pointing-out"><span x-text="expanded ? 'Exit fullscreen' : 'Expand'"></span></x-filament::button>
                                <x-filament::button size="sm" color="gray" tag="a" :href="$badgePreviewUrl" download="badge-preview-not-valid-for-entry.png" icon="heroicon-o-arrow-down-tray">Download PNG</x-filament::button>
                            </div>
                        @endif
                        <div class="elive-badge-preview-frame" x-ref="frame">
                            @if ($badgePreviewUrl)
                                <img src="{{ $badgePreviewUrl }}" alt="Badge Template Preview" x-ref="image" x-on:load="if (fit) fitImage()" :style="{ width: ($refs.image?.naturalWidth || 1) * zoom + 'px' }">
                            @else
                                <div class="elive-empty">
                                    <p>{{ $previewError ?? 'Preview unavailable.' }}</p>
                                    <x-filament::button size="sm" color="gray" class="mt-3" wire:click="$refresh" wire:loading.attr="disabled" icon="heroicon-o-arrow-path">Retry preview</x-filament::button>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>