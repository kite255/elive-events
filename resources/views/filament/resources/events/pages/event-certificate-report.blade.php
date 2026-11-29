<x-filament-panels::page>
    @php($event = $this->event())
    @php($summary = $this->summary())
    @php($rows = $this->records())
    @php($deliveryDetails = $this->deliveryDetails($rows->pluck('id')->all()))
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold">{{ $event->name }}</h2>
        <x-filament::button color="gray" tag="a" :href="\App\Filament\Resources\Events\EventResource::getUrl('certificates', ['record' => $event])">Certificate management</x-filament::button>
    </div>
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach (['issued' => 'Issued', 'pending' => 'Pending', 'revoked' => 'Revoked', 'outstanding' => 'Outstanding'] as $key => $label)
            <x-filament::section>
                <div class="text-sm text-gray-500">{{ $label }}</div>
                <div class="text-xl font-semibold">{{ $key === 'outstanding' ? ($summary['outstanding'] === null ? 'N/A' : number_format($summary['outstanding'])) : number_format($summary['certificates'][$key] ?? 0) }}</div>
            </x-filament::section>
        @endforeach
    </div>
    <x-filament::section>
        <x-slot name="heading">Delivery summary</x-slot>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr><th class="p-2">Channel</th>@foreach (['queued','processing','submitted','delivered','undelivered','failed','uncertain'] as $statusKey)<th class="p-2">{{ ucfirst($statusKey) }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach (['email' => 'Email', 'sms' => 'SMS'] as $channel => $label)
                    <tr class="border-t border-gray-200 dark:border-gray-700"><td class="p-2 font-medium">{{ $label }}</td>@foreach (['queued','processing','submitted','delivered','undelivered','failed','uncertain'] as $statusKey)<td class="p-2">{{ number_format($summary['delivery'][$channel][$statusKey] ?? 0) }}</td>@endforeach</tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-2 text-xs text-gray-500">Submitted means provider acceptance, not confirmed delivery. SMS confirmation is based on provider reports. Automatic polling: {{ config('services.elive_sms.certificate_sync_enabled') ? 'Enabled' : 'Disabled' }}. Email submission does not confirm inbox delivery.</p>
    </x-filament::section>
    <x-filament::section>
        <x-slot name="heading">Certificate records</x-slot>
        <div class="flex flex-wrap items-end gap-3">
            <label class="flex-1 text-sm">Certificate number<input type="search" wire:model.live.debounce.400ms="search" maxlength="100" class="mt-1 block w-full rounded-lg border-gray-300 dark:bg-gray-900"></label>
            <label class="text-sm">Status<select wire:model.live="status" class="mt-1 block rounded-lg border-gray-300 dark:bg-gray-900"><option value="">All statuses</option><option value="issued">Issued</option><option value="pending">Pending</option><option value="revoked">Revoked</option></select></label>
            <label class="text-sm">Template<select wire:model.live="templateFilter" class="mt-1 block rounded-lg border-gray-300 dark:bg-gray-900"><option value="">All templates</option>@foreach ($event->certificateTemplates()->orderBy('name')->get(['id','name']) as $template)<option value="{{ $template->id }}">{{ $template->name }}</option>@endforeach</select></label>
            <label class="text-sm">Issued from<input type="date" wire:model.live="issuedFrom" class="mt-1 block rounded-lg border-gray-300 dark:bg-gray-900"></label>
            <label class="text-sm">Issued to<input type="date" wire:model.live="issuedTo" class="mt-1 block rounded-lg border-gray-300 dark:bg-gray-900"></label>
            <label class="text-sm">Delivery channel<select wire:model.live="deliveryFilter" class="mt-1 block rounded-lg border-gray-300 dark:bg-gray-900"><option value="">All channels</option><option value="email">Email</option><option value="sms">SMS</option></select></label>
            <label class="text-sm">Delivery status<select wire:model.live="deliveryStatusFilter" class="mt-1 block rounded-lg border-gray-300 dark:bg-gray-900"><option value="">All delivery statuses</option>@foreach (['queued','processing','submitted','delivered','undelivered','failed','uncertain'] as $state)<option value="{{ $state }}">{{ ucfirst($state) }}</option>@endforeach</select></label>
            <x-filament::button color="gray" wire:click="$refresh">Refresh</x-filament::button>
        </div>
        <p class="mt-2 text-xs text-gray-500">Event-wide summary above; filters apply to records and exported detail. Excel exports up to 5,000 records, PDF up to 500.</p>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr><th class="p-2">Attendee</th><th class="p-2">Number</th><th class="p-2">Template</th><th class="p-2">Status</th><th class="p-2">Issued</th><th class="p-2">Revoked</th><th class="p-2">Email</th><th class="p-2">SMS delivery</th></tr></thead>
                <tbody>
                @forelse ($rows as $certificate)
                    <tr wire:key="report-{{ $certificate->id }}" class="border-t border-gray-200 dark:border-gray-700">
                        <td class="p-2">{{ $certificate->issuance_snapshot['attendee_name'] ?? '' }}</td><td class="p-2">{{ $certificate->certificate_number }}</td><td class="p-2">{{ $certificate->issuance_snapshot['template_name'] ?? $certificate->template?->name ?? '' }}</td><td class="p-2">{{ ucfirst($certificate->status) }}</td><td class="p-2">{{ $certificate->issued_at?->format('d M Y') ?? '—' }}</td><td class="p-2">{{ $certificate->revoked_at?->format('d M Y') ?? '—' }}</td>
                        @php($delivery = $deliveryDetails[$certificate->id] ?? [])
                        @php($sms = $delivery['sms'] ?? [])
                        <td class="p-2">{{ ucfirst($delivery['email']['status'] ?? 'Not sent') }}</td>
                        <td class="p-2">
                            <x-filament::badge :color="match ($sms['status'] ?? '') { 'delivered' => 'success', 'undelivered', 'failed' => 'danger', 'submitted', 'uncertain', 'processing' => 'warning', default => 'gray' }">{{ ucfirst($sms['status'] ?? 'Not sent') }}</x-filament::badge>
                            @if ($sms['confirmed_at'] ?? null)<div class="text-xs text-gray-500">Confirmed: {{ $sms['confirmed_at'] }}</div>@endif
                            @if ($sms['checked_at'] ?? null)<div class="text-xs text-gray-500">Last check: {{ $sms['checked_at'] }} · {{ $sms['attempts'] }} attempts</div>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="p-6 text-center text-gray-500">No matching certificate records.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $rows->links() }}
    </x-filament::section>
</x-filament-panels::page>
