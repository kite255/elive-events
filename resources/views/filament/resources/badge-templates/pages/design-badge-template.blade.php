<x-filament-panels::page>
    @php
        $preview = $this->previewConfig ?? [];

        $width = (int) ($preview['width'] ?? 420);
        $height = (int) ($preview['height'] ?? 620);

        $enabledElements = $preview['enabled_elements'] ?? [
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

        $showName = in_array('name', $enabledElements, true);
        $showCategory = in_array('category', $enabledElements, true);
        $showOrganization = in_array('organization', $enabledElements, true);
        $showPosition = in_array('position', $enabledElements, true);
        $showBadgeType = in_array('badge_type', $enabledElements, true);
        $badgeType = $preview['badge_type'] ?? [];
        $badgeTypeFontSize = (int) ($badgeType['font_size'] ?? 13);
        $badgeTypeColor = $badgeType['color'] ?? '#FFFFFF';
        $showBadgeNumber = in_array('badge_number', $enabledElements, true);
        $showQrCode = in_array('qr_code', $enabledElements, true);

        $backgroundPath = $preview['background_image_path'] ?? null;

        if (is_array($backgroundPath)) {
            $backgroundPath = collect($backgroundPath)->filter()->first();
        }

        $backgroundUrl = $preview['background_preview_url'] ?? null;

        $name = $preview['name'] ?? [];
        $category = $preview['category'] ?? [];
        $organization = $preview['organization'] ?? [];
        $position = $preview['position'] ?? [];
        $badgeNumber = $preview['badge_number'] ?? [];
        $qrCode = $preview['qr_code'] ?? [];

        $safeTextWidth = max($width - 40, 120);

        $nameX = (int) ($name['x'] ?? 210);
        $nameY = (int) ($name['y'] ?? 250);

        $categoryX = (int) ($category['x'] ?? 210);
        $categoryY = (int) ($category['y'] ?? 315);

        $organizationX = (int) ($organization['x'] ?? 210);
        $organizationY = (int) ($organization['y'] ?? 360);

        $positionX = (int) ($position['x'] ?? 210);
        $positionY = (int) ($position['y'] ?? 385);

        $badgeNumberX = (int) ($badgeNumber['x'] ?? 210);
        $badgeNumberY = (int) ($badgeNumber['y'] ?? 420);

        $qrX = (int) ($qrCode['x'] ?? 150);
        $qrY = (int) ($qrCode['y'] ?? 465);
        $qrSize = (int) ($qrCode['size'] ?? 120);

        $nameFontSize = (int) ($name['font_size'] ?? 30);
        $categoryFontSize = (int) ($category['font_size'] ?? 18);
        $organizationFontSize = (int) ($organization['font_size'] ?? 14);
        $positionFontSize = (int) ($position['font_size'] ?? 13);
        $badgeNumberFontSize = (int) ($badgeNumber['font_size'] ?? 13);

        $nameColor = $name['color'] ?? '#FFFFFF';
        $categoryColor = $category['color'] ?? '#FFFFFF';
        $categoryBackground = $category['background'] ?? '#F99A12';
        $organizationColor = $organization['color'] ?? '#DBEAFE';
        $positionColor = $position['color'] ?? '#E0F2FE';
        $badgeNumberColor = $badgeNumber['color'] ?? '#FFFFFF';
    @endphp

    {{-- Preserve the Alpine controller across Livewire form responses; children
         still morph and reconcileDesignState reads the reactive form state. --}}
    <div
        wire:key="badge-designer-shell-{{ $this->record->getKey() }}"
        wire:ignore.self
        x-data="badgeDesigner({
            width: {{ $width }},
            height: {{ $height }},
            elements: {
                name: { x: {{ $nameX }}, y: {{ $nameY }}, xField: 'name_x', yField: 'name_y', mode: 'center', visible: {{ $showName ? 'true' : 'false' }} },
                category: { x: {{ $categoryX }}, y: {{ $categoryY }}, xField: 'category_x', yField: 'category_y', mode: 'center', visible: {{ $showCategory ? 'true' : 'false' }} },
                organization: { x: {{ $organizationX }}, y: {{ $organizationY }}, xField: 'organization_x', yField: 'organization_y', mode: 'center', visible: {{ $showOrganization ? 'true' : 'false' }} },
                position: { x: {{ $positionX }}, y: {{ $positionY }}, xField: 'position_x', yField: 'position_y', mode: 'center', visible: {{ $showPosition ? 'true' : 'false' }} },
                badge_type: { x: {{ (int) ($badgeType['x'] ?? 210) }}, y: {{ (int) ($badgeType['y'] ?? 210) }}, xField: 'badge_type_x', yField: 'badge_type_y', mode: 'center', visible: {{ $showBadgeType ? 'true' : 'false' }} },
                badge_number: { x: {{ $badgeNumberX }}, y: {{ $badgeNumberY }}, xField: 'badge_number_x', yField: 'badge_number_y', mode: 'center', visible: {{ $showBadgeNumber ? 'true' : 'false' }} },
                logo: { x: {{ (int) data_get($preview, 'logo.x', 20) }}, y: {{ (int) data_get($preview, 'logo.y', 20) }}, width: {{ (int) data_get($preview, 'logo.width', 80) }}, height: {{ (int) data_get($preview, 'logo.height', 80) }}, xField: 'logo_x', yField: 'logo_y', mode: 'top-left', visible: {{ data_get($preview, 'logo.enabled') && filled($preview['logo_path'] ?? null) ? 'true' : 'false' }} },
                photo: { x: {{ (int) data_get($preview, 'participant_photo.x', 20) }}, y: {{ (int) data_get($preview, 'participant_photo.y', 20) }}, width: {{ (int) data_get($preview, 'participant_photo.width', 80) }}, height: {{ (int) data_get($preview, 'participant_photo.height', 80) }}, xField: 'photo_x', yField: 'photo_y', mode: 'top-left', visible: {{ data_get($preview, 'participant_photo.enabled') ? 'true' : 'false' }} },
                qr_code: { x: {{ $qrX }}, y: {{ $qrY }}, width: {{ $qrSize }}, height: {{ $qrSize }}, xField: 'qr_code_x', yField: 'qr_code_y', mode: 'top-left', visible: {{ $showQrCode ? 'true' : 'false' }} },
            }
        })"
        x-init="initCanvas()"
        class="elive-designer-shell"
    >
        <div class="elive-designer-form-panel">
            {{ $this->form }}
            <div
                x-show="selectedKey && elements[selectedKey]?.mode === 'center'"
                x-cloak
                class="elive-text-alignment-tools"
            >
                <div class="flex flex-wrap gap-2">
                    <x-filament::button
                        type="button"
                        size="sm"
                        color="gray"
                        x-on:click="centerSelectedText('horizontal')">
                        Centre horizontally
                    </x-filament::button>

                    <x-filament::button
                        type="button"
                        size="sm"
                        color="gray"
                        x-on:click="centerSelectedText('vertical')">
                        Centre vertically
                    </x-filament::button>
                </div>
            </div>

                <div x-show="selectedKey === 'qr_code'" x-cloak
                     class="elive-qr-tools">

                    <div class="flex items-center justify-between gap-2">
                        <span>QR size</span>
                        <strong x-text="elements.qr_code.width + ' px'"></strong>
                    </div>

                    <input type="range"
                           min="20"
                           :max="Math.min(width, height)"
                           :value="elements.qr_code.width"
                           @input="resizeSelectedQr($event)"
                           aria-label="QR code size"
                           class="w-full">

                    <div class="flex flex-wrap gap-2">
                        <x-filament::button
                            type="button" size="sm" color="gray"
                            x-on:click="centerQr('horizontal')">
                            Centre horizontally
                        </x-filament::button>

                        <x-filament::button
                            type="button" size="sm" color="gray"
                            x-on:click="centerQr('vertical')">
                            Centre vertically
                        </x-filament::button>
                    </div>
                </div>

        </div>

        <div class="elive-preview-column">
            <div class="elive-preview-card" x-ref="previewCard" @fullscreenchange="previewExpanded = Boolean(document.fullscreenElement === $refs.previewCard); if (fitMode) $nextTick(() => fitCanvas())">
                <div class="elive-preview-header">
                    <div>
                        <div class="elive-preview-kicker">
                            Badge Designer
                        </div>

                        <h2 class="elive-preview-title">
                            Live Badge Preview
                        </h2>

                        <p class="elive-preview-description">
                            Select and position elements on the badge. Save your design and open Preview to verify the rendered output.
                        </p>
                    </div>

                    <div class="elive-preview-size">
                        {{ $width }} × {{ $height }} px
                    </div>
                </div>

                <div class="elive-selected-bar">
                    <div class="elive-selected-item" x-show="selectedKey" x-cloak>
                        <span class="elive-selected-dot"></span>
                        Selected:
                        <strong x-text="selectedLabel()"></strong>
                    </div>

                    <div class="elive-selected-item elive-selected-muted" x-show="! selectedKey" x-cloak>
                        <span class="elive-selected-dot-muted"></span>
                        No element selected
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 mb-3 relative z-10">
                    <x-filament::button size="sm" color="gray" type="button" x-on:click="changeZoom(-0.1)" aria-label="Zoom out" icon="heroicon-o-minus"/>
                    <span class="text-sm tabular-nums" x-text="Math.round(scale * 100) + '%'"></span>
                    <x-filament::button size="sm" color="gray" type="button" x-on:click="changeZoom(0.1)" aria-label="Zoom in" icon="heroicon-o-plus"/>
                    <x-filament::button size="sm" color="gray" type="button" x-on:click="fitCanvas()">Fit</x-filament::button>
                    <x-filament::button size="sm" color="gray" type="button" x-on:click="zoomTo(1)">100%</x-filament::button>
                    <x-filament::button size="sm" color="gray" type="button" class="ml-auto" x-on:click="togglePreviewFullscreen()" x-show="fullscreenAvailable" aria-label="Toggle fullscreen preview" icon="heroicon-o-arrows-pointing-out"><span x-text="previewExpanded ? 'Exit fullscreen' : 'Expand'"></span></x-filament::button>
                </div>

                <div class="elive-preview-stage" wire:ignore.self x-ref="stage" :style="{ overflow: fitMode ? 'hidden' : 'auto' }">
                    <div class="elive-scaled-frame" wire:ignore.self :style="{width: width * scale + 'px', height: height * scale + 'px'}">
                    <div
                        wire:ignore.self
                        x-ref="canvas"
                        :style="{width: width + 'px', height: height + 'px', transform: `scale(${scale})`}"
                        @click.self="clearSelection()"
                        @pointermove.window="dragMove($event)"
                        @pointerup.window="dragEnd($event)"
                        @pointercancel.window="cancelDrag($event)"
                        @blur.window="cancelDrag()"
                        class="elive-badge-canvas"
                        style="
                            width: {{ $width }}px;
                            height: {{ $height }}px;
                        "
                    >
                        @if ($backgroundUrl)
                            <img
                                src="{{ $backgroundUrl }}"
                                alt="Badge Background"
                                draggable="false"
                                class="elive-badge-background"
                            >
                        @else
                            <div class="elive-badge-background-fallback" style="background-color: {{ $preview['background_color'] ?? '#FFFFFF' }}"></div>
                        @endif

                        @if (data_get($preview, 'logo.enabled') && filled($preview['logo_path'] ?? null))
                            <div class="elive-draggable-badge-element elive-logo-element"
                                 wire:key="badge-designer-element-logo"
                                 wire:ignore.self
                                 @click.stop="selectElement('logo')"
                                 @pointerdown.prevent="dragStart($event, 'logo')"
                                 :style="elementStyle('logo')"
                                 :class="elementClass('logo')"
                                 data-element-label="Logo"
                                 style="width:{{ (int) $preview['logo']['width'] }}px; height:{{ (int) $preview['logo']['height'] }}px;">
                                <img src="{{ asset('storage/'.$preview['logo_path']) }}"
                                     alt="Badge logo" draggable="false"
                                     style="width:100%; height:100%; object-fit:contain; pointer-events:none;">
                            </div>
                        @endif

                        <div wire:ignore style="display: contents">
                            <div x-show="elements.photo.visible" x-cloak
                                 class="elive-draggable-badge-element"
                                 data-element-label="Participant Photo"
                                 @click.stop="selectElement('photo')"
                                 @pointerdown.prevent="dragStart($event, 'photo')"
                                 :style="elementStyle('photo')"
                                 :class="elementClass('photo')">
                                <div :style="photoInnerStyle()" style="width:100%;height:100%;box-sizing:border-box;overflow:hidden;pointer-events:none;">
                                    <svg viewBox="0 0 100 100" :preserveAspectRatio="readDesignField('photo_fit', 'cover') === 'contain' ? 'xMidYMid meet' : 'xMidYMid slice'" style="display:block;width:100%;height:100%;" role="img" aria-label="Sample participant photograph placeholder">
                                        <rect width="100" height="100" fill="#DCE4EE"/>
                                        <circle cx="50" cy="35" r="18" fill="#8293AA"/>
                                        <ellipse cx="50" cy="91" rx="35" ry="30" fill="#8293AA"/>
                                    </svg>
                                </div>
                                <button type="button" x-show="selectedKey === 'photo'" aria-label="Resize participant photo"
                                        @pointerdown.stop.prevent="startPhotoResize($event)"
                                        @click.stop
                                        style="position:absolute;right:-5px;bottom:-5px;width:12px;height:12px;background:#007AB2;border:2px solid white;border-radius:2px;cursor:nwse-resize;touch-action:none;z-index:2;"></button>
                            </div>
                        </div>

                        @if ($showName)
                            <div
                                wire:key="badge-designer-element-name"
                                wire:ignore.self
                                @click.stop="selectElement('name')"
                                @pointerdown.prevent="dragStart($event, 'name')"
                                :style="elementStyle('name')"
                                :class="elementClass('name')"
                                data-element-label="Attendee Name"
                                x-ref="participantName"
                                x-effect="sampleName; $wire.get('data.name_font_size'); $wire.get('data.name_min_font_size'); $wire.get('data.name_max_width'); $wire.get('data.name_font_family'); $wire.get('data.name_font_weight'); $wire.get('data.name_uppercase'); $nextTick(() => fitParticipantName())"
                                class="elive-draggable-badge-element"
                                style="
                                    width: {{ (int) ($name['width'] ?? $safeTextWidth) }}px;
                                    max-width: {{ (int) ($name['width'] ?? $safeTextWidth) }}px;
                                    overflow: hidden;
                                    white-space: nowrap;
                                    text-overflow: ellipsis;
                                    text-align: {{ $name['align'] ?? 'center' }};
                                    font-size: {{ $nameFontSize }}px;
                                    font-weight: {{ (int) ($name['font_weight'] ?? 700) }};
                                    font-family: {{ $name['font_family'] ?? 'Bebas Neue' }}, sans-serif;
                                    text-transform: {{ ($name['uppercase'] ?? false) ? 'uppercase' : 'none' }};
                                    line-height: 1.1;
                                    color: {{ $nameColor }};
                                    text-shadow: none;
                                "
                            >
                                <span wire:ignore x-text="sampleName">Sample Attendee</span>
                            </div>
                        @endif

                        @if ($showCategory)
                            <div
                                wire:key="badge-designer-element-category"
                                wire:ignore.self
                                @click.stop="selectElement('category')"
                                @pointerdown.prevent="dragStart($event, 'category')"
                                :style="elementStyle('category')"
                                :class="elementClass('category')"
                                data-element-label="Participant Type"
                                class="elive-draggable-badge-element"
                                style="
                                    max-width: {{ (int) ($category['width'] ?? $safeTextWidth) }}px;
                                    overflow: hidden;
                                    white-space: nowrap;
                                    text-overflow: ellipsis;
                                    text-align: {{ $category['align'] ?? 'center' }};
                                    padding: 8px 20px;
                                    border-radius: 999px;
                                    font-size: {{ $categoryFontSize }}px;
                                    font-weight: {{ (int) ($category['font_weight'] ?? 700) }};
                                    font-family: {{ $category['font_family'] ?? 'Bebas Neue' }}, sans-serif;
                                    text-transform: {{ ($category['uppercase'] ?? false) ? 'uppercase' : 'none' }};
                                    line-height: 1;
                                    color: {{ $categoryColor }};
                                    background: {{ $categoryBackground }};
                                    box-shadow: 0 8px 18px rgba(0, 0, 0, 0.22);
                                "
                            >
                                {{ $this->record->category?->name ?? $this->record->badgeType?->name ?? 'Guest' }}
                            </div>
                        @endif

                        @if ($showOrganization)
                            <div
                                wire:key="badge-designer-element-organization"
                                wire:ignore.self
                                @click.stop="selectElement('organization')"
                                @pointerdown.prevent="dragStart($event, 'organization')"
                                :style="elementStyle('organization')"
                                :class="elementClass('organization')"
                                data-element-label="Organization"
                                class="elive-draggable-badge-element"
                                style="
                                    width: {{ (int) ($organization['width'] ?? $safeTextWidth) }}px;
                                    max-width: {{ (int) ($organization['width'] ?? $safeTextWidth) }}px;
                                    overflow: hidden;
                                    white-space: nowrap;
                                    text-overflow: ellipsis;
                                    text-align: {{ $organization['align'] ?? 'center' }};
                                    font-size: {{ $organizationFontSize }}px;
                                    font-weight: {{ (int) ($organization['font_weight'] ?? 700) }};
                                    font-family: {{ $organization['font_family'] ?? 'Bebas Neue' }}, sans-serif;
                                    text-transform: {{ ($organization['uppercase'] ?? false) ? 'uppercase' : 'none' }};
                                    line-height: 1.2;
                                    color: {{ $organizationColor }};
                                    text-shadow: 0 1px 5px rgba(0, 0, 0, 0.4);
                                "
                            >
                                Sample Organization
                            </div>
                        @endif

                        @if ($showPosition)
                            <div
                                wire:key="badge-designer-element-position"
                                wire:ignore.self
                                @click.stop="selectElement('position')"
                                @pointerdown.prevent="dragStart($event, 'position')"
                                :style="elementStyle('position')"
                                :class="elementClass('position')"
                                data-element-label="Position"
                                class="elive-draggable-badge-element"
                                style="
                                    width: {{ (int) ($position['width'] ?? $safeTextWidth) }}px;
                                    max-width: {{ (int) ($position['width'] ?? $safeTextWidth) }}px;
                                    overflow: hidden;
                                    white-space: nowrap;
                                    text-overflow: ellipsis;
                                    text-align: {{ $position['align'] ?? 'center' }};
                                    font-size: {{ $positionFontSize }}px;
                                    font-weight: {{ (int) ($position['font_weight'] ?? 700) }};
                                    font-family: {{ $position['font_family'] ?? 'Bebas Neue' }}, sans-serif;
                                    text-transform: {{ ($position['uppercase'] ?? false) ? 'uppercase' : 'none' }};
                                    line-height: 1.2;
                                    color: {{ $positionColor }};
                                    text-shadow: 0 1px 5px rgba(0, 0, 0, 0.4);
                                "
                            >
                                Event Delegate
                            </div>
                        @endif

                        @if ($showBadgeNumber)
                            <div
                                wire:key="badge-designer-element-badge_number"
                                wire:ignore.self
                                @click.stop="selectElement('badge_number')"
                                @pointerdown.prevent="dragStart($event, 'badge_number')"
                                :style="elementStyle('badge_number')"
                                :class="elementClass('badge_number')"
                                data-element-label="Badge Number"
                                class="elive-draggable-badge-element"
                                style="
                                    width: {{ (int) ($badgeNumber['width'] ?? $safeTextWidth) }}px;
                                    max-width: {{ (int) ($badgeNumber['width'] ?? $safeTextWidth) }}px;
                                    overflow: hidden;
                                    text-align: {{ $badgeNumber['align'] ?? 'center' }};
                                    font-size: {{ $badgeNumberFontSize }}px;
                                    font-weight: {{ (int) ($badgeNumber['font_weight'] ?? 700) }};
                                    font-family: {{ $badgeNumber['font_family'] ?? 'Bebas Neue' }}, sans-serif;
                                    text-transform: {{ ($badgeNumber['uppercase'] ?? false) ? 'uppercase' : 'none' }};
                                    line-height: 1.2;
                                    color: {{ $badgeNumberColor }};
                                    text-shadow: 0 1px 5px rgba(0, 0, 0, 0.45);
                                "
                            >
                                <div style="overflow: hidden; white-space: nowrap; text-overflow: ellipsis;">
                                    ELV-LC26-0001
                                </div>
                            </div>
                        @endif

                        @if ($showBadgeType)
                            <div
                                wire:key="badge-designer-element-badge_type"
                                wire:ignore.self
                                @click.stop="selectElement('badge_type')"
                                @pointerdown.prevent="dragStart($event, 'badge_type')"
                                :style="elementStyle('badge_type')"
                                :class="elementClass('badge_type')"
                                data-element-label="Badge Type"
                                class="elive-draggable-badge-element"
                                style="
                                    width: {{ (int) ($badgeType['width'] ?? $safeTextWidth) }}px;
                                    max-width: {{ (int) ($badgeType['width'] ?? $safeTextWidth) }}px;
                                    overflow: hidden;
                                    text-align: {{ $badgeType['align'] ?? 'center' }};
                                    font-size: {{ $badgeTypeFontSize }}px;
                                    font-weight: {{ (int) ($badgeType['font_weight'] ?? 700) }};
                                    font-family: {{ $badgeType['font_family'] ?? 'Bebas Neue' }}, sans-serif;
                                    text-transform: {{ ($badgeType['uppercase'] ?? false) ? 'uppercase' : 'none' }};
                                    line-height: 1.2;
                                    color: {{ $badgeTypeColor }};
                                    text-shadow: 0 1px 5px rgba(0, 0, 0, 0.45);
                                "
                            >
                                {{ $this->record->badgeType?->name ?? 'Delegate' }}
                            </div>
                        @endif

                        <div wire:ignore style="display: contents">
                            <template x-for="key in customTextKeys()" :key="key">
                                <div class="elive-draggable-badge-element"
                                     data-element-label="Custom Text"
                                     @click.stop="selectElement(key)"
                                     @pointerdown.prevent="dragStart($event, key)"
                                     :class="elementClass(key)"
                                     :style="customTextStyle(key)"
                                     x-text="customTextValue(key)"></div>
                            </template>
                        </div>

                        @if ($showQrCode)
                            <div
                                wire:key="badge-designer-element-qr_code"
                                wire:ignore.self
                                @click.stop="selectElement('qr_code')"
                                @pointerdown.prevent="dragStart($event, 'qr_code')"
                                :style="elementStyle('qr_code')"
                                :class="elementClass('qr_code')"
                                data-element-label="QR Code"
                                class="elive-draggable-badge-element"
                                style="
                                    width: {{ $qrSize }}px;
                                    height: {{ $qrSize }}px;
                                    display: flex;
                                    align-items: center;
                                    justify-content: center;
                                    padding: 0;
                                    background: #ffffff;
                                    border: 1px solid #e5e7eb;
                                    border-radius: 0;
                                    box-shadow: none;
                                "
                            >
                                <img
                                    src="data:image/svg+xml;base64,{{ base64_encode((string) \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(300)->margin(4)->generate('eLive Events - SAMPLE PREVIEW ONLY - NOT VALID FOR CHECK-IN')) }}"
                                    alt="Sample QR Code"
                                    draggable="false"
                                    style="width: 100%; height: 100%; object-fit: contain; pointer-events: none;"
                                >
                            </div>
                        @endif

                        @unless ($showName || $showCategory || $showOrganization || $showPosition || $showBadgeNumber || $showBadgeType || $showQrCode || (data_get($preview, 'logo.enabled') && filled($preview['logo_path'] ?? null)))
                            <div class="elive-empty-canvas-message" x-show="customTextKeys().length === 0 && !elements.photo.visible">
                                <div class="elive-empty-title">No elements added</div>
                                <div class="elive-empty-text">
                                    Use the Element Library on the left or click Add Default Elements.
                                </div>
                            </div>
                        @endunless
                    </div>
                    </div>
                </div>

                @if ($showName)
                    <div class="elive-sample-name">
                        <label for="badge-sample-name">Sample participant name</label>

                        <input id="badge-sample-name"
                               type="text"
                               maxlength="150"
                               x-model="sampleName"
                               class="fi-input"
                               autocomplete="off">

                        <div class="elive-name-fit-status">
                            <span x-show="fittedNameSize !== null"
                                  x-text="'Fitted font size: ' + fittedNameSize + ' px'"></span>

                            <span x-show="nameOverflow"
                                  class="elive-name-overflow">
                                Name exceeds the available text width.
                            </span>
                        </div>
                    </div>
                @endif

                <div class="elive-preview-help">
                    <div class="elive-help-icon">i</div>

                    <div>
                        <strong>How to design:</strong>
                        Enable elements from the Element Library, select an element, drag it into position,
                        adjust style on the left, then click <strong>Save Design</strong>.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
        @font-face {
            font-family: 'Bebas Neue';
            src: url('{{ asset('fonts/bebas-neue/BebasNeue-Regular.ttf') }}') format('truetype');
            font-weight: 400 900;
            font-style: normal;
            font-display: swap;
        }

        /* The global brand stylesheet sets a font directly on spans. */
        .elive-badge-canvas .elive-draggable-badge-element > span {
            font-family: inherit;
            font-weight: inherit;
        }

        [x-cloak] {
            display: none !important;
        }

        .elive-designer-shell {
            display: grid;
            grid-template-columns: minmax(300px, 35fr) minmax(0, 65fr);
            gap: 16px;
            align-items: start;
        }

        .elive-designer-form-panel {
            min-width: 0;
        }

        .elive-preview-column {
            min-width: 0;
            position: sticky;
            top: 88px;
        }

        .elive-preview-card {
            position: relative;
            overflow: hidden;
            border-radius: 12px;
            padding: 14px;
            background: #ffffff;
            border: 1px solid rgba(148, 163, 184, 0.28);
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
        }

        .elive-preview-card::before {
            content: "";
            position: absolute;
            inset: 0;
            background-image:
                linear-gradient(rgba(15, 23, 42, 0.035) 1px, transparent 1px),
                linear-gradient(90deg, rgba(15, 23, 42, 0.035) 1px, transparent 1px);
            background-size: 22px 22px;
            opacity: .35;
            mask-image: linear-gradient(to bottom, black, transparent 70%);
            pointer-events: none;
        }

        .elive-preview-header,
        .elive-selected-bar,
        .elive-preview-stage,
        .elive-preview-help {
            position: relative;
            z-index: 2;
        }

        .elive-preview-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 8px;
        }

        .elive-logo-element { z-index: 2; }
        .elive-preview-kicker {
            display: none !important;
            display: inline-flex;
            align-items: center;
            width: fit-content;
            margin-bottom: 6px;
            padding: 4px 9px;
            border-radius: 999px;
            background: #eff6ff;
            color: #1d4ed8;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .elive-preview-title {
            margin: 0;
            font-size: 20px;
            line-height: 28px;
            font-weight: 800;
            color: #0f172a;
        }

        .elive-preview-description {
            margin: 3px 0 0;
            font-size: 13px;
            color: #64748b;
        }

        .elive-preview-size {
            flex-shrink: 0;
            padding: 7px 10px;
            border-radius: 999px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            color: #475569;
            font-size: 12px;
            font-weight: 700;
        }

        .elive-selected-bar {
            min-height: 34px;
            display: flex;
            align-items: center;
            margin-bottom: 8px;
        }

        .elive-selected-item {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 11px;
            border-radius: 999px;
            background: #fff7ed;
            color: #9a3412;
            font-size: 12px;
            font-weight: 700;
            border: 1px solid #fed7aa;
        }

        .elive-selected-muted {
            background: #f8fafc;
            color: #64748b;
            border-color: #e2e8f0;
        }

        .elive-selected-dot,
        .elive-selected-dot-muted {
            width: 8px;
            height: 8px;
            border-radius: 999px;
            background: #f99a12;
        }

        .elive-selected-dot-muted {
            background: #94a3b8;
        }

        .elive-preview-stage {
            width: 100%;
            overflow: auto;
            border-radius: 10px;
            padding: 16px;
            max-height: clamp(260px, calc(100dvh - 330px), 650px);
            background:
                linear-gradient(135deg, #f8fafc, #eef2ff),
                #f3f4f6;
            border: 1px solid #e2e8f0;
        }

        .elive-scaled-frame { position: relative; margin: 0 auto; overflow: hidden; }

        .elive-badge-canvas {
            transform-origin: top left;
            position: absolute;
            top: 0;
            left: 0;
            margin-left: auto;
            margin-right: auto;
            overflow: hidden;
            background: #f8fafc;
            border-radius: 0;
            box-shadow:
                0 28px 45px rgba(15, 23, 42, 0.20),
                0 0 0 1px rgba(15, 23, 42, 0.08);
            user-select: none;
        }

        .elive-badge-background {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: fill;
            z-index: 1;
            pointer-events: none;
        }

        .elive-badge-background-fallback {
            position: absolute;
            inset: 0;
            overflow: hidden;
            z-index: 1;
            pointer-events: none;
        }

        .elive-fallback-top {
            position: absolute;
            left: 0;
            top: 0;
            width: 100%;
            height: 128px;
            background: #0b1f3a;
        }

        .elive-fallback-side {
            position: absolute;
            right: 0;
            top: 0;
            width: 80px;
            height: 100%;
            background: #161943;
        }

        .elive-fallback-bottom {
            position: absolute;
            left: 0;
            bottom: 0;
            width: 100%;
            height: 64px;
            background: #0b1f3a;
        }

        .elive-fallback-accent {
            position: absolute;
            left: 0;
            top: 128px;
            width: 100%;
            height: 8px;
            background: #f99a12;
        }

        .elive-fallback-logo {
            position: absolute;
            left: 24px;
            top: 32px;
            color: #ffffff;
            font-size: 18px;
            font-weight: 700;
        }

        .elive-draggable-badge-element {
            position: absolute;
            z-index: 20;
            cursor: grab;
            user-select: none;
            touch-action: none;
            outline: 2px dashed transparent;
            outline-offset: 5px;
            transition: outline-color 120ms ease, box-shadow 120ms ease, filter 120ms ease;
        }

        .elive-draggable-badge-element:hover {
            outline-color: rgba(249, 154, 18, 0.75);
            box-shadow: 0 0 0 4px rgba(249, 154, 18, 0.16);
        }

        .elive-draggable-badge-element.is-selected {
            outline-color: #f99a12;
            box-shadow: 0 0 0 5px rgba(249, 154, 18, 0.28);
            filter: brightness(1.08);
        }

        .elive-draggable-badge-element.is-dragging {
            cursor: grabbing;
            outline-color: #2563eb;
            box-shadow: 0 0 0 5px rgba(37, 99, 235, 0.28);
            filter: brightness(1.12);
        }

        .elive-draggable-badge-element.is-selected::before,
        .elive-draggable-badge-element.is-dragging::before {
            content: attr(data-element-label);
            position: absolute;
            left: 50%;
            top: -36px;
            transform: translateX(-50%);
            z-index: 999;
            padding: 6px 10px;
            border-radius: 999px;
            background: #f99a12;
            color: #ffffff;
            font-size: 11px;
            line-height: 1;
            font-weight: 800;
            white-space: nowrap;
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.25);
            pointer-events: none;
        }

        .elive-draggable-badge-element.is-dragging::before {
            background: #2563eb;
        }

        .elive-empty-canvas-message {
            position: absolute;
            left: 50%;
            top: 50%;
            z-index: 30;
            width: calc(100% - 48px);
            max-width: 320px;
            transform: translate(-50%, -50%);
            border-radius: 20px;
            padding: 20px;
            text-align: center;
            background: rgba(255, 255, 255, 0.92);
            border: 1px dashed #cbd5e1;
            box-shadow: 0 18px 35px rgba(15, 23, 42, 0.16);
        }

        .elive-empty-title {
            font-size: 16px;
            font-weight: 800;
            color: #0f172a;
        }

        .elive-empty-text {
            margin-top: 6px;
            font-size: 13px;
            color: #64748b;
            line-height: 1.5;
        }

        .elive-preview-help {
            display: flex;
            gap: 10px;
            margin-top: 14px;
            padding: 12px;
            border-radius: 16px;
            background: #eff6ff;
            color: #1e3a8a;
            font-size: 13px;
            line-height: 1.5;
            border: 1px solid #bfdbfe;
        }

        .elive-help-icon {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            border-radius: 999px;
            background: #2563eb;
            color: white;
            font-size: 12px;
            font-weight: 800;
        }

        @media (max-width: 1023px) {
            .elive-designer-shell {
                grid-template-columns: 1fr !important;
            }

            .elive-preview-column {
                position: static !important;
            }
        }

        /* Compact badge designer workspace */
        .elive-designer-form-panel .fi-section-header {
            padding: 12px 16px;
        }

        .elive-designer-form-panel .fi-section-content {
            padding: 14px 16px;
        }

        .elive-preview-card {
            padding: 12px;
        }

        .elive-preview-card::before {
            display: none;
        }

        .elive-preview-title {
            font-size: 16px;
            line-height: 22px;
        }

        .elive-preview-description {
            font-size: 12px;
        }

        .elive-selected-bar {
            min-height: 24px;
            margin-bottom: 5px;
        }

        .elive-selected-item {
            padding: 4px 8px;
        }

        .elive-preview-stage {
            padding: 12px;
            box-sizing: border-box;
            height: clamp(320px, calc(100dvh - 240px), 900px);
            max-height: none;
            background: #f1f5f9;
        }

        .elive-preview-help {
            padding: 4px 0;
            margin-top: 8px;
            background: transparent;
            border: none;
            font-size: 11px;
            color: #64748b;
        }

        .elive-help-icon {
            display: none;
        }

        .dark .elive-preview-card {
            background: #18181b;
            border-color: #3f3f46;
        }

        .dark .elive-preview-title {
            color: #f4f4f5;
        }

        .dark .elive-preview-description,
        .dark .elive-preview-help {
            color: #a1a1aa;
        }

        .dark .elive-preview-stage {
            background: #27272a;
            border-color: #3f3f46;
        }

        .dark .elive-preview-size,
        .dark .elive-selected-muted {
            background: #27272a;
            color: #d4d4d8;
            border-color: #3f3f46;
        }


        /* Compact Element Library */
        .elive-element-library {
            font-size: 13px;
        }

        .elive-element-library .fi-fo-checkbox-list-options {
            gap: 8px 12px;
        }

        .elive-element-library input[type="checkbox"]:checked {
            background-color: #007AB2;
            border-color: #007AB2;
        }

        .elive-element-library input[type="checkbox"]:focus-visible {
            outline: 2px solid #007AB2;
            outline-offset: 2px;
        }

        .elive-element-library .fi-link {
            color: #007AB2;
        }

        .dark .elive-element-library .fi-link {
            color: #7DD3FC;
        }


        /* Clean designer selection */
        .elive-draggable-badge-element {
            outline-offset: 2px;
            transition: outline-color 120ms ease;
        }

        .elive-draggable-badge-element:hover {
            outline: 1px dashed #007AB2;
            box-shadow: none;
        }

        .elive-draggable-badge-element.is-selected,
        .elive-draggable-badge-element.is-dragging {
            outline: 2px solid #007AB2;
            box-shadow: none;
            filter: none;
        }

        .elive-draggable-badge-element.is-selected::before,
        .elive-draggable-badge-element.is-dragging::before {
            display: none;
        }


        .elive-qr-tools {
            position: relative;
            z-index: 3;
            padding: 10px 12px;
            margin-bottom: 8px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 12px;
        }

        .elive-qr-tools input[type="range"] {
            accent-color: #007AB2;
            margin: 8px 0;
        }

        .dark .elive-qr-tools {
            border-color: #3f3f46;
        }


        /* Live participant name fitting */
        .elive-sample-name {
            position: relative;
            z-index: 3;
            margin-top: 8px;
            display: grid;
            grid-template-columns: auto minmax(0, 1fr);
            align-items: center;
            gap: 4px 10px;
            font-size: 12px;
        }

        .elive-sample-name input {
            display: block;
            width: 100%;
            min-width: 0;
            margin-top: 0;
            padding: 7px 10px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: transparent;
        }

        .elive-name-fit-status {
            grid-column: 1 / -1;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 6px;
            margin-top: 4px;
            color: #64748b;
        }

        .elive-name-overflow {
            color: #b45309;
        }

        .dark .elive-sample-name input {
            border-color: #52525b;
        }

        .dark .elive-name-fit-status {
            color: #a1a1aa;
        }

        .dark .elive-name-overflow {
            color: #fbbf24;
        }


        .elive-text-alignment-tools {
            margin-top: 8px;
            padding: 10px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
        }

        .dark .elive-text-alignment-tools {
            border-color: #3f3f46;
        }
        .elive-preview-card:fullscreen {
            display: flex;
            flex-direction: column;
            width: 100%;
            height: 100%;
            border-radius: 0;
        }

        .elive-preview-card:fullscreen .elive-preview-stage {
            flex: 1 1 0;
            min-height: 0;
            height: auto;
        }

        @media (max-width: 1023px) {
            .elive-preview-stage { height: clamp(300px, 65dvh, 620px); }
        }

        @media (max-width: 480px) {
            .elive-sample-name { grid-template-columns: minmax(0, 1fr); }
        }
    </style>

    <script>
        function badgeDesigner(config) {
            return {
                width: config.width,
                height: config.height,
                elements: config.elements,
                scale: 1,
                fitMode: true,
                previewExpanded: false,
                get fullscreenAvailable() { return Boolean(document.fullscreenEnabled && this.$refs.previewCard?.requestFullscreen); },
                async togglePreviewFullscreen() {
                    try {
                        if (document.fullscreenElement === this.$refs.previewCard) await document.exitFullscreen();
                        else if (this.fullscreenAvailable && !document.fullscreenElement) await this.$refs.previewCard.requestFullscreen();
                    } catch (error) {
                        console.warn('Badge preview fullscreen unavailable', error);
                    }
                },
                observer: null,
                destroyed: false,
                initCanvas() {
                    // Livewire owns design properties. Alpine only keeps temporary
                    // drag state and a synchronized mirror of canvas geometry.
                    this.$watch(
                        () => this.designStateSnapshot(),
                        () => this.reconcileDesignState()
                    );
                    this.reconcileDesignState();

                    if (document.fonts) {
                        document.fonts.ready.then(() => {
                            this.fitParticipantName();
                        });

                        this.fontFitListener = () => this.fitParticipantName();
                        document.fonts.addEventListener(
                            'loadingdone', this.fontFitListener
                        );
                    }

                    this.$nextTick(() => {
                        this.fitCanvas();
                        this.observer = new ResizeObserver(() => {
                            if (this.fitMode && !this.activeKey) this.fitCanvas();
                        });
                        this.observer.observe(this.$refs.stage);
                    });
                },
                destroy() {
                    this.destroyed = true;
                    this.observer?.disconnect();
                    if (this.fontFitListener && document.fonts) {
                        document.fonts.removeEventListener(
                            'loadingdone', this.fontFitListener
                        );
                    }
                },
                readDesignField(field, fallback = null) {
                    const value = this.$wire.get(`data.${field}`);
                    return value === undefined || value === null || value === ''
                        ? fallback : value;
                },

                readDesignNumber(field, fallback, min = 0, max = 5000) {
                    const value = Number(this.readDesignField(field, fallback));
                    return Number.isFinite(value) && value >= min && value <= max
                        ? Math.round(value) : fallback;
                },

                logoPathPresent() {
                    const path = this.readDesignField('logo_path');
                    if (Array.isArray(path)) return path.some(Boolean);
                    if (path && typeof path === 'object') return Object.values(path).some(Boolean);
                    return Boolean(path);
                },

                customTextRows() {
                    const rows = this.readDesignField('custom_texts', []);
                    return this.readDesignField('render_mode', 'legacy') === 'custom_v1'
                        && rows && typeof rows === 'object' ? rows : {};
                },

                customTextKeys() {
                    return Object.keys(this.elements).filter(key => key.startsWith('custom:'));
                },

                reconcileCustomTexts() {
                    const rows = this.customTextRows();
                    const current = new Set();
                    for (const [stateKey, row] of Object.entries(rows).slice(0, 20)) {
                        if (!/^[a-zA-Z0-9_-]+$/.test(stateKey) || !row || typeof row !== 'object') continue;
                        const key = 'custom:' + stateKey;
                        const prefix = 'custom_texts.' + stateKey + '.';
                        current.add(key);
                        const element = this.elements[key] || (this.elements[key] = {
                            x: 50, y: 50, xField: prefix + 'x', yField: prefix + 'y',
                            mode: 'center', visible: true, stateKey,
                        });
                        if (this.activeKey !== key) {
                            const x = Number(row.x), y = Number(row.y);
                            element.x = Number.isFinite(x) ? Math.max(0, Math.min(this.width, Math.round(x))) : 50;
                            element.y = Number.isFinite(y) ? Math.max(0, Math.min(this.height, Math.round(y))) : 50;
                        }
                    }
                    for (const key of this.customTextKeys()) {
                        if (current.has(key)) continue;
                        if (this.selectedKey === key) this.selectedKey = null;
                        if (this.activeKey === key) {
                            this.activeKey = null;
                            this.activePointerId = null;
                        }
                        delete this.elements[key];
                    }
                },

                customTextValue(key) {
                    const row = this.customTextRows()[this.elements[key]?.stateKey];
                    return String(row?.text ?? '').slice(0, 250);
                },

                customTextStyle(key) {
                    const element = this.elements[key];
                    if (!element) return {};
                    const row = this.customTextRows()[element.stateKey] || {};
                    const number = (value, fallback, min, max) => {
                        const n = Number(value ?? fallback);
                        return Number.isFinite(n) ? Math.max(min, Math.min(max, Math.round(n))) : fallback;
                    };
                    const align = ['left', 'center', 'right'].includes(row.align) ? row.align : 'center';
                    const family = ['Bebas Neue', 'Creato Display', 'DejaVu Sans'].includes(row.font_family) ? row.font_family : 'Bebas Neue';
                    const weight = [400, 500, 700, 800, 900].includes(Number(row.font_weight)) ? Number(row.font_weight) : 700;
                    const width = number(row.width, 100, 1, this.width);
                    let size = number(row.font_size, 24, 1, 500);
                    const minimum = number(row.min_font_size, 8, 1, size);
                    const text = row.uppercase ? this.customTextValue(key).toUpperCase() : this.customTextValue(key);
                    const context = document.createElement('canvas').getContext('2d');
                    if (context) {
                        while (size > minimum) {
                            context.font = weight + ' ' + size + 'px "' + family + '", sans-serif';
                            if (context.measureText(text).width <= width) break;
                            size--;
                        }
                    }
                    return {
                        left: element.x + 'px', top: element.y + 'px',
                        transform: {left: 'translate(0, -50%)', center: 'translate(-50%, -50%)', right: 'translate(-100%, -50%)'}[align],
                        textAlign: align, fontFamily: '"' + family + '", sans-serif',
                        fontWeight: String(weight), fontSize: size + 'px',
                        color: /^#[0-9a-f]{6}$/i.test(row.color || '') ? row.color : '#FFFFFF',
                        textTransform: row.uppercase ? 'uppercase' : 'none',
                        width: width + 'px', maxWidth: width + 'px',
                        whiteSpace: 'nowrap', overflow: 'hidden', lineHeight: '1.2',
                    };
                },

                designStateSnapshot() {
                    // Read the current reactive properties rather than relying on
                    // the initial Blade x-data values after a Livewire render.
                    const fields = ['width', 'height', 'enabled_elements',
                        'render_mode', 'logo_enabled', 'logo_width', 'logo_height',
                        'qr_code_size', 'photo_enabled', 'photo_width', 'photo_height'];
                    for (const element of Object.values(this.elements)) {
                        if (!element.stateKey) fields.push(element.xField, element.yField);
                    }
                    return JSON.stringify([
                        ...fields.map(field => this.readDesignField(field)),
                        this.logoPathPresent(),
                        this.customTextRows(),
                    ]);
                },

                reconcileDesignState() {
                    if (this.destroyed) return;
                    const width = this.readDesignNumber('width', this.width, 100);
                    const height = this.readDesignNumber('height', this.height, 100);
                    const dimensionsChanged = width !== this.width || height !== this.height;
                    if (dimensionsChanged) {
                        // A drag started on the old canvas cannot be committed
                        // safely after artwork/canvas dimensions change.
                        this.activeKey = null;
                        this.activePointerId = null;
                        this.width = width;
                        this.height = height;
                    }

                    const enabled = this.readDesignField('enabled_elements');
                    const enabledKeys = Array.isArray(enabled) ? enabled
                        : enabled && typeof enabled === 'object' ? Object.values(enabled) : null;
                    for (const [key, element] of Object.entries(this.elements)) {
                        if (key.startsWith('custom:')) continue;
                        if (key === 'logo') {
                            element.visible = this.readDesignField('render_mode', 'legacy') === 'custom_v1'
                                && Boolean(this.readDesignField('logo_enabled', false))
                                && this.logoPathPresent();
                        } else if (key === 'photo') {
                            element.visible = this.readDesignField('render_mode', 'legacy') === 'custom_v1'
                                && Boolean(this.readDesignField('photo_enabled', false));
                        } else if (enabledKeys !== null) {
                            element.visible = enabledKeys.includes(key);
                        }

                        if (!element.visible) {
                            if (this.selectedKey === key) this.selectedKey = null;
                            if (this.activeKey === key) {
                                this.activeKey = null;
                                this.activePointerId = null;
                            }
                        }
                        if (this.activeKey === key) continue;

                        // Do not write back or silently change saved positions
                        // when reconciling a form edit or a server response.
                        element.x = this.readDesignNumber(element.xField, element.x);
                        element.y = this.readDesignNumber(element.yField, element.y);
                        if (key === 'qr_code') {
                            const size = this.readDesignNumber('qr_code_size', element.width, 1);
                            element.width = size;
                            element.height = size;
                        } else if (key === 'logo') {
                            element.width = this.readDesignNumber('logo_width', element.width, 1);
                            element.height = this.readDesignNumber('logo_height', element.height, 1);
                        } else if (key === 'photo') {
                            element.width = this.readDesignNumber('photo_width', element.width, 1);
                            element.height = this.readDesignNumber('photo_height', element.height, 1);
                        }
                    }
                    this.reconcileCustomTexts();
                    if (dimensionsChanged) this.$nextTick(() => this.fitCanvas());
                },

                textFontFamily(key) {
                    const family = this.readDesignField(`${key}_font_family`, 'Bebas Neue');
                    const allowed = ['Bebas Neue', 'Creato Display', 'DejaVu Sans'];
                    return `"${allowed.includes(family) ? family : 'Bebas Neue'}", sans-serif`;
                },

                textFontWeight(key) {
                    const weight = Number(this.readDesignField(`${key}_font_weight`, 700));
                    return [400, 500, 700, 800, 900].includes(weight) ? weight : 700;
                },

                textFontSize(key) {
                    const defaults = {name: 30, category: 18, organization: 14,
                        position: 13, badge_number: 13, badge_type: 13};
                    return this.readDesignNumber(`${key}_font_size`, defaults[key] || 14, 1, 500);
                },

                textWidth(key) {
                    return this.readDesignNumber(`${key}_max_width`, Math.max(100, this.width - 40), 100);
                },

                textUppercase(key) {
                    return Boolean(this.readDesignField(`${key}_uppercase`, ['name', 'category'].includes(key)));
                },

                fitCanvas() {
                    this.fitMode = true;

                    const stage = this.$refs.stage;
                    if (!stage) return;

                    const style = window.getComputedStyle(stage);
                    const paddingX = parseFloat(style.paddingLeft)
                        + parseFloat(style.paddingRight);
                    const paddingY = parseFloat(style.paddingTop)
                        + parseFloat(style.paddingBottom);

                    const availableWidth = Math.max(
                        1, stage.clientWidth - paddingX - 4
                    );

                    const availableHeight = Math.max(1, stage.clientHeight - paddingY - 4);

                    this.scale = Math.min(
                        1,
                        availableWidth / Math.max(1, this.width),
                        availableHeight / Math.max(1, this.height)
                    );

                    stage.scrollTop = 0;
                    stage.scrollLeft = 0;
                },
                zoomTo(value) { this.fitMode = false; this.scale = Math.max(0.05, Math.min(2, value)); },
                changeZoom(delta) { this.zoomTo(this.scale + delta); },
                sampleName: 'Sample Attendee',
                fittedNameSize: null,
                nameOverflow: false,

                fitParticipantName() {
                    if (this.destroyed || !this.$refs.participantName) return;

                    // Read the selected font directly from the same state used
                    // by elementStyle(), not possibly stale computed DOM styles.
                    const desired = this.textFontSize('name');
                    const minimum = Math.min(desired,
                        this.readDesignNumber('name_min_font_size', 8, 1, 500));
                    const width = this.textWidth('name');
                    const family = this.textFontFamily('name');
                    const weight = this.textFontWeight('name');
                    const text = this.textUppercase('name')
                        ? this.sampleName.toUpperCase() : this.sampleName;
                    const context = document.createElement('canvas').getContext('2d');
                    if (!context) return;

                    let size = desired;
                    const measure = () => {
                        context.font = `${weight} ${size}px ${family}`;
                        return context.measureText(text).width;
                    };
                    while (size > minimum && measure() > width) size--;

                    // The style binding owns font size; do not mutate the DOM
                    // independently of Alpine or the next Livewire morph.
                    this.fittedNameSize = size;
                    this.nameOverflow = measure() > width;
                },

                activeKey: null,
                activePointerId: null,
                photoResize: null,
                selectedKey: null,
                offsetX: 0,
                offsetY: 0,

                resizeSelectedQr(event) {
                    const element = this.elements.qr_code;
                    const limit = Math.min(this.width, this.height);
                    const size = Math.max(20, Math.min(limit, Math.round(Number(event.target.value) || 20)));

                    element.width = size;
                    element.height = size;
                    element.x = Math.max(0, Math.min(this.width - size, element.x));
                    element.y = Math.max(0, Math.min(this.height - size, element.y));

                    this.syncField('qr_code_size', size);
                    this.syncField(element.xField, element.x);
                    this.syncField(element.yField, element.y);
                },

                centerQr(axis) {
                    const element = this.elements.qr_code;

                    if (axis === 'horizontal') {
                        element.x = Math.max(0, Math.round((this.width - element.width) / 2));
                        this.syncField(element.xField, element.x);
                    } else {
                        element.y = Math.max(0, Math.round((this.height - element.height) / 2));
                        this.syncField(element.yField, element.y);
                    }
                },


                centerSelectedText(axis) {
                    const key = this.selectedKey;
                    const element = this.elements[key];

                    if (!element || element.mode !== 'center') return;

                    if (axis === 'horizontal') {
                        this.syncField(element.stateKey ? `custom_texts.${element.stateKey}.align` : `${key}_align`, 'center');

                        element.x = Math.round(this.width / 2);
                        this.syncField(element.xField, element.x);
                    }

                    if (axis === 'vertical') {
                        element.y = Math.round(this.height / 2);
                        this.syncField(element.yField, element.y);
                    }
                },

                selectElement(key) {
                    if (! this.elements[key] || this.elements[key].visible === false) {
                        return;
                    }

                    this.selectedKey = key;
                },

                clearSelection() {
                    if (this.activeKey) {
                        return;
                    }

                    this.selectedKey = null;
                },

                selectedLabel() {
                    const labels = {
                        name: 'Attendee Name',
                        category: 'Participant Type',
                        organization: 'Organization',
                        position: 'Position',
                        badge_number: 'Badge Number',
                        badge_type: 'Badge Type',
                        logo: 'Logo',
                        photo: 'Participant Photo',
                        qr_code: 'QR Code',
                    };

                    return this.selectedKey?.startsWith('custom:') ? 'Custom Text' : labels[this.selectedKey] || '';
                },

                elementClass(key) {
                    return {
                        'is-selected': this.selectedKey === key,
                        'is-dragging': this.activeKey === key,
                    };
                },

                photoInnerStyle() {
                    const element = this.elements.photo;
                    const shape = this.readDesignField('photo_shape', 'rectangle');
                    const color = this.readDesignField('photo_border_color', '#FFFFFF');
                    const thickness = Math.min(this.readDesignNumber('photo_border_width', 0, 0, 50),
                        Math.max(0, Math.floor((Math.min(element.width, element.height) - 1) / 2)));
                    return {
                        borderRadius: shape === 'circle' ? '50%' : shape === 'rounded' ? Math.round(Math.min(element.width, element.height) * 0.12) + 'px' : '0',
                        border: thickness + 'px solid ' + (/^#[0-9a-f]{6}$/i.test(color) ? color : '#FFFFFF'),
                        backgroundColor: '#DCE4EE',
                    };
                },

                elementStyle(key) {
                    const element = this.elements[key];
                    const style = {
                        left: `${element.x}px`,
                        top: `${element.y}px`,
                        transform: 'none',
                    };
                    if (element.mode !== 'center') {
                        style.width = `${element.width}px`;
                        style.height = `${element.height}px`;
                        return style;
                    }

                    const align = this.readDesignField(`${key}_align`, 'center');
                    style.transform = {
                        left: 'translate(0, -50%)',
                        center: 'translate(-50%, -50%)',
                        right: 'translate(-100%, -50%)',
                    }[align] || 'translate(-50%, -50%)';
                    style.textAlign = ['left', 'center', 'right'].includes(align) ? align : 'center';
                    style.fontFamily = this.textFontFamily(key);
                    style.fontWeight = String(this.textFontWeight(key));
                    const desired = this.textFontSize(key);
                    const minimum = Math.min(desired,
                        this.readDesignNumber(`${key}_min_font_size`, 8, 1, 500));
                    const fontSize = key === 'name'
                        ? Math.max(minimum, Math.min(desired, this.fittedNameSize ?? desired))
                        : desired;
                    style.fontSize = `${fontSize}px`;
                    style.textTransform = this.textUppercase(key) ? 'uppercase' : 'none';
                    const colors = {organization: '#DBEAFE', position: '#E0F2FE'};
                    style.color = this.readDesignField(`${key}_color`, colors[key] || '#FFFFFF');
                    style.maxWidth = `${this.textWidth(key)}px`;
                    if (key === 'category') {
                        style.backgroundColor = this.readDesignField('category_background', '#F99A12');
                    } else {
                        style.width = style.maxWidth;
                    }
                    return style;
                },

                startPhotoResize(event) {
                    if (this.activeKey || event.isPrimary === false || (event.button !== undefined && event.button !== 0)) return;
                    const element = this.elements.photo;
                    if (!element?.visible) return;
                    this.activeKey = 'photo';
                    this.activePointerId = event.pointerId ?? null;
                    this.selectedKey = 'photo';
                    this.photoResize = {x: event.clientX, y: event.clientY, width: element.width, height: element.height};
                },

                dragStart(event, key) {
                    if (!this.activeKey) this.photoResize = null;
                    if (this.activeKey || event.isPrimary === false || (event.button !== undefined && event.button !== 0)) return;
                    if (! this.elements[key] || this.elements[key].visible === false) {
                        return;
                    }

                    this.activeKey = key;
                    this.activePointerId = event.pointerId ?? null;
                    this.selectedKey = key;

                    const element = this.elements[key];
                    const rect = this.$refs.canvas.getBoundingClientRect();

                    const mouseX = (event.clientX - rect.left) / this.scale;
                    const mouseY = (event.clientY - rect.top) / this.scale;

                    this.offsetX = mouseX - element.x;
                    this.offsetY = mouseY - element.y;
                },

                dragMove(event) {
                    if (this.activePointerId !== null && event.pointerId !== this.activePointerId) return;
                    if (! this.activeKey) {
                        return;
                    }

                    const rect = this.$refs.canvas.getBoundingClientRect();
                    const element = this.elements[this.activeKey];

                    if (this.activeKey === 'photo' && this.photoResize) {
                        const start = this.photoResize;
                        const maxWidth = Math.max(1, this.width - element.x);
                        const maxHeight = Math.max(1, this.height - element.y);
                        const minimum = Math.min(maxWidth, maxHeight, Math.max(1, 2 * this.readDesignNumber('photo_border_width', 0, 0, 50) + 1));
                        const w = Math.round(start.width + (event.clientX - start.x) / this.scale);
                        const h = Math.round(start.height + (event.clientY - start.y) / this.scale);
                        if (this.readDesignField('photo_shape', 'rectangle') === 'circle') {
                            element.width = element.height = Math.max(minimum, Math.min(maxWidth, maxHeight, Math.max(w, h)));
                        } else {
                            element.width = Math.max(minimum, Math.min(maxWidth, w));
                            element.height = Math.max(minimum, Math.min(maxHeight, h));
                        }
                        return;
                    }

                    let newX = (event.clientX - rect.left) / this.scale - this.offsetX;
                    let newY = (event.clientY - rect.top) / this.scale - this.offsetY;

                    const maxX = Math.max(0, this.width - (element.mode === 'top-left' ? (element.width || 0) : 0));
                    const maxY = Math.max(0, this.height - (element.mode === 'top-left' ? (element.height || 0) : 0));
                    newX = Math.round(Math.max(0, Math.min(maxX, newX)));
                    newY = Math.round(Math.max(0, Math.min(maxY, newY)));

                    element.x = newX;
                    element.y = newY;

                    // Persist the final position on pointer release, not every movement.
                },

                dragEnd(event) {
                    if (!this.activeKey) return;
                    if (event && this.activePointerId !== null && event.pointerId !== this.activePointerId) return;

                    const element = this.elements[this.activeKey];
                    if (this.activeKey === 'photo' && this.photoResize) {
                        this.syncField('photo_width', element.width);
                        this.syncField('photo_height', element.height);
                    }
                    this.photoResize = null;
                    this.syncField(element.xField, element.x);
                    this.syncField(element.yField, element.y);
                    this.activeKey = null;
                    this.activePointerId = null;
                    this.reconcileDesignState();
                },

                cancelDrag(event) {
                    if (!this.activeKey) return;
                    if (event && this.activePointerId !== null && event.pointerId !== this.activePointerId) return;
                    this.photoResize = null;
                    this.activeKey = null;
                    this.activePointerId = null;
                    this.reconcileDesignState();
                },

                syncField(field, value) {
                    // The reactive Livewire state updates the Filament fields.
                    // Do not also dispatch native input/change events.
                    const path = `data.${field}`;
                    if (String(this.$wire.get(path)) !== String(value)) {
                        this.$wire.set(path, value, false);
                    }
                },
            }
        }
    </script>
</x-filament-panels::page>