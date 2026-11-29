<?php

namespace App\Filament\Resources\Events\Pages;

use App\Exports\EventFinanceStatement;
use App\Filament\Resources\Events\EventResource;
use App\Models\Event;
use App\Models\User;
use App\Services\EventCertificateAccess;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class EventCertificateReport extends Page
{
    use WithPagination;

    protected static string $resource = EventResource::class;
    protected string $view = 'filament.resources.events.pages.event-certificate-report';
    protected static ?string $title = 'Certificate reports';

    #[Locked]
    public int $eventId;
    public string $status = '';
    public string $search = '';
    public string $templateFilter = '';
    public string $issuedFrom = '';
    public string $issuedTo = '';
    public string $deliveryFilter = '';
    public string $deliveryStatusFilter = '';

    public function mount(int|string $record): void
    {
        abort_unless(ctype_digit((string) $record), 404);
        $this->eventId = (int) $record;
        $this->event();
    }

    public function event(): Event
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        return app(EventCertificateAccess::class)->authorize($user, $this->eventId);
    }

    public function updatedStatus(): void { $this->resetPage(); }
    public function updatedSearch(): void { $this->resetPage(); }
    public function updatedTemplateFilter(): void { $this->resetPage(); }
    public function updatedIssuedFrom(): void { $this->resetPage(); }
    public function updatedIssuedTo(): void { $this->resetPage(); }
    public function updatedDeliveryFilter(): void { $this->resetPage(); }

    public function updatedDeliveryStatusFilter(): void { $this->resetPage(); }

    public function summary(): array
    {
        $event = $this->event();
        $settings = $event->certificateSettings()->first();
        $outstanding = null;
        if ($settings?->enabled && ! $event->isCancelled() && $settings->eligibility_rule !== 'manual') {
            $outstanding = app(EventCertificateAccess::class)->eligibleAttendees(auth()->user(), $event->id)
                ->whereDoesntHave('certificates')->count();
        }

        return [
            'certificates' => $event->certificates()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all(),
            'outstanding' => $outstanding,
            'delivery' => DB::table('event_certificate_deliveries as delivery')
                ->join('event_certificates as certificate', 'certificate.id', '=', 'delivery.event_certificate_id')
                ->where('certificate.event_id', $event->id)
                ->selectRaw('delivery.channel, delivery.status, count(*) as total')
                ->groupBy('delivery.channel', 'delivery.status')->get()
                ->groupBy('channel')->map(fn ($rows) => $rows->pluck('total', 'status')->all())->all(),
        ];
    }

    private function query()
    {
        $query = $this->event()->certificates()->with('template');
        if (in_array($this->status, ['issued', 'pending', 'revoked'], true)) {
            $query->where('status', $this->status);
        }
        $search = mb_substr(trim($this->search), 0, 100);
        if ($search !== '') {
            $query->where('certificate_number', 'like', '%'.$search.'%');
        }
        if ($this->templateFilter !== '') {
            $query->whereIn('event_certificate_template_id', $this->event()->certificateTemplates()
                ->whereKey(ctype_digit($this->templateFilter) ? (int) $this->templateFilter : 0)->select('id'));
        }
        foreach (['issuedFrom' => '>=', 'issuedTo' => '<='] as $field => $operator) {
            $value = $this->{$field};
            if ($value !== '') {
                $valid = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
                    && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
                if (! $valid) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereDate('issued_at', $operator, $value);
                }
            }
        }
        if ($this->deliveryFilter !== '' || $this->deliveryStatusFilter !== '') {
            $channels = ['email', 'sms'];
            $statuses = ['queued', 'processing', 'submitted', 'delivered', 'undelivered', 'failed', 'uncertain'];
            if (($this->deliveryFilter !== '' && ! in_array($this->deliveryFilter, $channels, true))
                || ($this->deliveryStatusFilter !== '' && ! in_array($this->deliveryStatusFilter, $statuses, true))) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('id', DB::table('event_certificate_deliveries')
                    ->when($this->deliveryFilter !== '', fn ($q) => $q->where('channel', $this->deliveryFilter))
                    ->when($this->deliveryStatusFilter !== '', fn ($q) => $q->where('status', $this->deliveryStatusFilter))
                    ->select('event_certificate_id'));
            }
        }
        return $query->orderByDesc('id');
    }

    public function records()
    {
        return $this->query()->paginate(20);
    }

    public function deliveryDetails(array $ids): array
    {
        return $this->deliveryDetailsForIds(array_slice($ids, 0, 20));
    }

    private function deliveryDetailsForIds(array $ids): array
    {
        $event = $this->event();
        $details = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = DB::table('event_certificate_deliveries as d')
                ->join('event_certificates as c', 'c.id', '=', 'd.event_certificate_id')
                ->where('c.event_id', $event->id)->whereIn('c.id', $chunk)
                ->select('d.event_certificate_id', 'd.channel', 'd.status', 'd.delivery_report_checked_at', 'd.delivered_at', 'd.undelivered_at', 'd.delivery_report_attempts')->get();
            foreach ($rows as $row) {
                $details[$row->event_certificate_id][$row->channel] = [
                    'status' => $row->status,
                    'confirmed_at' => $row->delivered_at ?? $row->undelivered_at,
                    'checked_at' => $row->delivery_report_checked_at,
                    'attempts' => (int) $row->delivery_report_attempts,
                ];
            }
        }
        return $details;
    }

    private function exportRows(int $limit): array
    {
        $event = $this->event();
        $summary = $this->summary();
        $rows = [['eLive Events - Certificate report'], ['Event', $event->name],
            ['Generated', now()->toDateTimeString()], ['Event-wide totals'],
            ['Issued', $summary['certificates']['issued'] ?? 0], ['Pending', $summary['certificates']['pending'] ?? 0],
            ['Revoked', $summary['certificates']['revoked'] ?? 0], ['Outstanding', $summary['outstanding'] ?? 'Not applicable'],
            [], ['Channel', 'Status', 'Total']];
        foreach ($summary['delivery'] as $channel => $statuses) {
            foreach ($statuses as $status => $total) {
                $rows[] = [$channel, $status, $total];
            }
        }
        $rows[] = ['Submitted means provider acceptance, not confirmed delivery.'];
        $rows[] = ['Filtered records (maximum '.$limit.')', 'Matching records', $this->query()->count()];
        $rows[] = ['Attendee', 'Certificate number', 'Template', 'Status', 'Issued on', 'Revoked on', 'Email status', 'SMS status', 'SMS confirmed', 'SMS last check', 'SMS checks'];
        $certificates = $this->query()->limit($limit)->get();
        $details = $this->deliveryDetailsForIds($certificates->pluck('id')->all());
        foreach ($certificates as $certificate) {
            $delivery = $details[$certificate->id] ?? [];
            $sms = $delivery['sms'] ?? [];
            $rows[] = [$certificate->issuance_snapshot['attendee_name'] ?? '', $certificate->certificate_number,
                $certificate->issuance_snapshot['template_name'] ?? $certificate->template?->name ?? '',
                $certificate->status, $certificate->issued_at?->toDateTimeString() ?? '', $certificate->revoked_at?->toDateTimeString() ?? '',
                $delivery['email']['status'] ?? 'Not sent', $sms['status'] ?? 'Not sent',
                $sms['confirmed_at'] ?? '', $sms['checked_at'] ?? '', $sms['attempts'] ?? ''];
        }
        return $rows;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('excel')->label('Export Excel')->action(fn () => Excel::download(new EventFinanceStatement($this->exportRows(5000)), 'event-'.$this->eventId.'-certificates.xlsx')),
            Action::make('pdf')->label('Export PDF')->action(fn () => app(\App\Services\OperationalReportPdf::class)->download($this->exportRows(500), 'event-'.$this->eventId.'-certificates.pdf')),
        ];
    }
}
