<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <title>Print Badges — eLive Events</title>
    <style>
        @page { size: A4 {{ $orientation }}; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, sans-serif; background: #f1f5f9; color: #161943; }
        .toolbar { background: #161943; color: white; padding: 16px 24px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
        h1 { margin: 0; font-size: 18px; }
        .controls { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
        button, select, .controls a { font: inherit; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 6px; text-decoration: none; background: white; color: #161943; }
        button { cursor: pointer; }
        button.primary { background: #007AB2; color: white; border-color: #007AB2; }
        button:disabled { opacity: .5; cursor: not-allowed; }
        .notice { max-width: 960px; margin: 16px auto; padding: 16px; background: white; border: 1px solid #cbd5e1; border-radius: 8px; }
        .warning { border-left: 4px solid #FF9800; }
        .page-list { padding: 24px; overflow-x: auto; }
        .sheet { position: relative; width: {{ $landscape ? 277 : 190 }}mm; height: {{ $landscape ? 189 : 276 }}mm; background: white; margin: 0 auto 24px; box-shadow: 0 0 0 10mm white, 0 4px 24px 10mm #cbd5e1; }
        .badge-item { position: absolute; overflow: hidden; background: white; }
        .badge-item img { width: 100%; height: 100%; object-fit: contain; display: block; }
        .cut-guide { position: absolute; inset: 0; border: .15mm dashed #64748b; pointer-events: none; }
        .sheet-label { margin: 0 auto 14mm; text-align: center; font-size: 13px; }
        @media print {
            body { background: white; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .toolbar, .notice, .sheet-label { display: none !important; }
            .page-list { padding: 0; overflow: visible; }
            .sheet { margin: 0; box-shadow: none; break-inside: avoid; page-break-inside: avoid; }
            .sheet:not(:last-of-type) { break-after: page; page-break-after: always; }
            body.blocked .page-list { display: none; }
        }
    </style>
</head>
<body class="{{ count($unknown) || $layoutError ? 'blocked' : '' }}">
    <header class="toolbar">
        <h1>eLive Events · Print Badges</h1>
        <form method="GET" class="controls">
            <input type="hidden" name="ids" value="{{ request('ids') }}">
            <input type="hidden" name="event_id" value="{{ $attendees->pluck('event_id')->unique()->count() === 1 ? $attendees->first()->event_id : request('event_id') }}">
            <input type="hidden" name="ready_only" value="{{ request()->boolean('ready_only') ? 1 : 0 }}">
            <label for="orientation">A4 orientation</label>
            <select name="orientation" id="orientation">
                <option value="portrait" @selected(!$landscape)>Portrait</option>
                <option value="landscape" @selected($landscape)>Landscape</option>
            </select>
            <input type="hidden" name="guides" value="0">
            <label><input type="checkbox" name="guides" value="1" @checked($guides)> Cutting guides</label>
            <button type="submit">Apply</button>
            <button id="print-button" type="button" disabled>Print / Save PDF</button>
            <button class="primary" type="submit" name="format" value="pdf" @disabled(count($unknown) || $layoutError || !$sheets || $attendees->pluck('event_id')->unique()->count() !== 1)>Download A4 PDF</button>
        </form>
    </header>
    <div class="notice">
        <strong>{{ $attendees->count() }} selected · {{ count($sheets) }} A4 sheets</strong>
        <p>Print using A4, the selected orientation, actual size (100%), and no browser headers or footers. Confirm dimensions on a test sheet before bulk printing.</p>
        <p id="image-status" role="status">Checking badge images…</p>
    </div>
    @if ($unknown)
        <div class="notice warning">
            <strong>{{ count($unknown) }} badge(s) have unverified physical dimensions.</strong>
            <p>Printing this batch is blocked until the original dimensions are recovered or the affected badges are explicitly regenerated. No badge has been resized automatically.</p>
            <ul>
                @foreach ($unknown as $attendee)
                    <li>{{ $attendee->full_name }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($layoutError)
        <div class="notice warning">{{ $layoutError }} Try the other paper orientation or review the badge dimensions.</div>
    @endif
    <main class="page-list">
        @foreach ($sheets as $sheet)
            <p class="sheet-label">Sheet {{ $loop->iteration }} of {{ count($sheets) }}</p>
            <section class="sheet">
                @foreach ($sheet as $badge)
                    <div class="badge-item" style="left: {{ $badge['x'] }}mm; top: {{ $badge['y'] }}mm; width: {{ $badge['width'] }}mm; height: {{ $badge['height'] }}mm;">
                        <img src="{{ $badge['url'] }}" alt="Badge for {{ $badge['name'] }}" loading="eager">
                        @if ($guides)<span class="cut-guide" aria-hidden="true"></span>@endif
                    </div>
                @endforeach
            </section>
        @endforeach
    </main>
    <script>
        (() => {
            const button = document.getElementById('print-button');
            const status = document.getElementById('image-status');
            const images = [...document.querySelectorAll('.badge-item img')];
            const blocked = document.body.classList.contains('blocked');
            const update = () => {
                const failed = images.some(image => image.complete && !image.naturalWidth);
                const ready = images.length > 0 && images.every(image => image.complete && image.naturalWidth > 0);
                button.disabled = blocked || !ready;
                status.textContent = blocked ? 'Resolve the warnings before printing.' : failed ? 'One or more badge images could not load. Refresh before printing.' : ready ? 'All badge images are ready.' : 'Checking badge images…';
                document.body.classList.toggle('images-not-ready', !ready);
            };
            images.forEach(image => { image.addEventListener('load', update); image.addEventListener('error', update); });
            button.addEventListener('click', () => { update(); if (!button.disabled) window.print(); });
            update();
        })();
    </script>
    <style>@media print { body.images-not-ready .page-list { display: none; } }</style>
</body>
</html>
