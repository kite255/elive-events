<?php

namespace App\Filament\Resources\TicketOrders\Tables;

use App\Models\Event;
use App\Models\TicketOrder;
use App\Services\Tickets\ManualTicketResendService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use RuntimeException;

class TicketOrdersTable
{
    public static function configure(
        Table $table
    ): Table {
        return $table
            ->columns([
                TextColumn::make('order_number')
                    ->label('Order')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable(),

                TextColumn::make('event.name')
                    ->visible(fn ($livewire): bool => ($livewire->workspaceEventId ?? null) === null)
                    ->label('Event')
                    ->searchable()
                    ->sortable()
                    ->limit(35),

                TextColumn::make('buyer_name')
                    ->label('Buyer')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('buyer_phone')
                    ->label('Phone')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('buyer_email')
                    ->label('Email')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('quantity')
                    ->label('Tickets')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('items_count')
                    ->label('Items')
                    ->counts('items')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('tickets_count')
                    ->label('Issued')
                    ->counts('tickets')
                    ->sortable(),

                TextColumn::make('total')
                    ->label('Total')
                    ->formatStateUsing(
                        fn ($state, TicketOrder $record): string =>
                            strtoupper($record->currency)
                            . ' '
                            . number_format((float) $state, 2)
                    )
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(
                        fn (string $state): string => ucwords(str_replace('_', ' ', $state))
                    )
                    ->color(fn (string $state): string => match ($state) {
                        TicketOrder::STATUS_PAID => 'success',
                        TicketOrder::STATUS_PENDING => 'warning',
                        TicketOrder::STATUS_PROCESSING => 'info',
                        TicketOrder::STATUS_CANCELLED,
                        TicketOrder::STATUS_EXPIRED => 'danger',
                        TicketOrder::STATUS_REFUNDED,
                        TicketOrder::STATUS_PARTIALLY_REFUNDED => 'gray',
                        default => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('paid_at')
                    ->label('Paid At')
                    ->dateTime('d M Y, H:i')
                    ->placeholder('Not paid')
                    ->sortable(),

                TextColumn::make('expires_at')
                    ->label('Expires At')
                    ->dateTime('d M Y, H:i')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('event_id')
                    ->visible(fn ($livewire): bool => ($livewire->workspaceEventId ?? null) === null)
                    ->label('Event')
                    ->options(fn ($livewire) =>
                        Event::query()
                            ->when(($livewire->workspaceEventId ?? null) !== null, fn ($query) => $query->whereKey($livewire->workspaceEventId))
                            ->accessibleBy(auth()->user())
                            ->orderBy('name')
                            ->pluck('name', 'id')
                    )
                    ->searchable()
                    ->preload(),

                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        TicketOrder::STATUS_PENDING => 'Pending',
                        TicketOrder::STATUS_PROCESSING => 'Processing',
                        TicketOrder::STATUS_PAID => 'Paid',
                        TicketOrder::STATUS_CANCELLED => 'Cancelled',
                        TicketOrder::STATUS_EXPIRED => 'Expired',
                        TicketOrder::STATUS_REFUNDED => 'Refunded',
                        TicketOrder::STATUS_PARTIALLY_REFUNDED => 'Partially Refunded',
                    ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('resend_ticket')
                    ->label('Resend Ticket')
                    ->icon('heroicon-o-paper-airplane')
                    ->visible(fn (TicketOrder $record): bool => $record->isPaid())
                    ->modalHeading('Resend ticket access')
                    ->modalDescription(function (TicketOrder $record): string {
                        $contact = app(ManualTicketResendService::class)->maskedContact($record);

                        return 'Recipient: ' . ($record->buyer_name ?: 'Customer')
                            . ' · ' . $contact['phone']
                            . ' · ' . $contact['email'];
                    })
                    ->schema([
                        Select::make('channels')
                            ->label('Delivery channels')
                            ->multiple()
                            ->options(fn (TicketOrder $record): array => app(ManualTicketResendService::class)->availableChannels($record))
                            ->required(),
                    ])
                    ->action(function (TicketOrder $record, array $data, $livewire): void {
                        abort_unless(($livewire->workspaceEventId ?? null) === null || (int) $record->event_id === $livewire->workspaceEventId, 403);
                        $user = auth()->user();

                        if (! $user) {
                            throw new RuntimeException('Authentication is required.');
                        }

                        try {
                            $result = app(ManualTicketResendService::class)->queue(
                                $record,
                                $data['channels'] ?? [],
                                $user
                            );

                            Notification::make()
                                ->title('Ticket access queued')
                                ->body('Queued via: ' . implode(', ', $result['queued']))
                                ->success()
                                ->send();
                        } catch (RuntimeException $exception) {
                            Notification::make()
                                ->title('Ticket could not be resent')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                EditAction::make()
                    ->visible(fn (TicketOrder $record): bool => \App\Filament\Resources\TicketOrders\TicketOrderResource::canEdit($record)),
            ]);
    }
}
