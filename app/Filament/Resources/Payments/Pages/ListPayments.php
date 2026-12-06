<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Filament\Resources\Payments\PaymentResource;
use App\Models\Payment;
use App\Filament\Resources\Payments\Pages\Concerns\HasPaymentWorkspace;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Filament\Resources\Pages\ListRecords;

class ListPayments extends ListRecords
{
    use HasPaymentWorkspace;

    protected static string $resource =
        PaymentResource::class;

    public function mount(): void
    {
        parent::mount();
        abort_unless(PaymentResource::canViewAny(), 403);
        $this->loadPaymentWorkspace();
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->modifyQueryUsing(fn (Builder $query): Builder => $this->scopePayments($query));
    }

    protected function scopePayments(Builder $query): Builder
    {
        $event = $this->paymentWorkspace();

        return $event === null
            ? $query
            : $query->where('payments.event_id', $event->id)
                ->where('payments.organization_id', $event->organization_id);
    }

    public function getTitle(): string
    {
        return 'Payment Transactions';
    }

    public function getSubheading(): ?string
    {
        $query =
            $this->scopePayments(PaymentResource::getEloquentQuery());

        $total =
            (clone $query)->count();

        $completed =
            (clone $query)
                ->where(
                    'status',
                    Payment::STATUS_COMPLETED
                )
                ->count();

        $pending = (clone $query)->whereIn('status', [Payment::STATUS_PENDING, Payment::STATUS_PROCESSING])->count();

        $revenue =
            (clone $query)
                ->where(
                    'status',
                    Payment::STATUS_COMPLETED
                )
                ->sum('amount');

        return
            number_format($total)
            . ' transaction(s) · '
            . number_format($completed)
            . ' completed · '
            . number_format($pending)
            . ' pending/processing · Completed payment volume: '
            . number_format((float) $revenue, 2);
    }
}
