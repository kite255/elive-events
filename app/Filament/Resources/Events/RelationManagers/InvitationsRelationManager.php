<?php

namespace App\Filament\Resources\Events\RelationManagers;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Services\EventInvitationService;
use App\Services\RegistrationPricingService;
use Filament\Forms\Components\Placeholder;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class InvitationsRelationManager extends RelationManager
{
    protected static string $relationship = 'invitations';

    protected static ?string $title = 'Invitees';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Event
            && $ownerRecord->canBeManagedBy(auth()->user());
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('full_name')
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('full_name')->label('Invitee')->searchable()->weight('medium'),
                TextColumn::make('category.name')->label('Participant type')->searchable(),
                TextColumn::make('registration_fee_snapshot')
                    ->label('Registration fee')
                    ->formatStateUsing(fn ($state, EventInvitation $record): string =>
                        (float) $state === 0.0 ? 'Complimentary'
                            : $record->registration_currency_snapshot.' '.number_format((float) $state, 2))
                    ->placeholder('Not recorded'),
                TextColumn::make('email')->searchable()->placeholder('—'),
                TextColumn::make('phone')->searchable()->placeholder('—'),
                TextColumn::make('invitation_status')
                    ->label('Status')
                    ->state(fn (EventInvitation $record): string => match (true) {
                        $record->revoked_at !== null => 'Revoked',
                        $record->accepted_at !== null => 'Accepted',
                        $record->declined_at !== null => 'Declined',
                        ! $record->isPending() => 'Expired',
                        default => 'Pending',
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Accepted' => 'success',
                        'Pending' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('expires_at')->label('Expires')->dateTime()->sortable(),
            ])
            ->headerActions([
                Action::make('add_invitee')
                    ->label('Add invitee')
                    ->icon('heroicon-o-user-plus')
                    ->authorize(fn (): bool => $this->getOwnerRecord()->canBeManagedBy(auth()->user()))
                    ->modalDescription('Prepare an invitation record. Public acceptance and delivery are not yet enabled.')
                    ->schema([
                        TextInput::make('full_name')->label('Full name')->required()->maxLength(255),
                        Select::make('category_id')
                            ->label('Participant type')
                            ->options(fn (): array => $this->getOwnerRecord()->attendeeCategories()
                                ->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                            ->required()->searchable()->live(),
                        Placeholder::make('registration_fee_preview')
                            ->label('Registration fee')
                            ->content(function (Get $get): string {
                                $category = $this->getOwnerRecord()->attendeeCategories()
                                    ->where('is_active', true)->find($get('category_id'));
                                if (! $category) {
                                    return 'Select a participant type.';
                                }
                                try {
                                    $quote = app(RegistrationPricingService::class)->quote(
                                        $this->getOwnerRecord()->fresh(), $category
                                    );
                                    return $quote['amount'] === '0.00'
                                        ? 'Complimentary — no payment required'
                                        : $quote['currency'].' '.number_format((float) $quote['amount'], 2);
                                } catch (\DomainException $exception) {
                                    return 'Registration pricing is not configured correctly.';
                                }
                            })
                            ->helperText('The server calculates and locks the applicable fee when the invitation is created.')
                            ->dehydrated(false),
                        TextInput::make('email')->email()->maxLength(255)->requiredWithout('phone'),
                        TextInput::make('phone')->tel()->maxLength(40)->requiredWithout('email'),
                        DateTimePicker::make('expires_at')->label('Expires at')->seconds(false)
                            ->default(fn () => now()->addDays(7))->required(),
                    ])
                    ->action(function (array $data): void {
                        app(EventInvitationService::class)->issue($this->getOwnerRecord(), auth()->user(), $data);
                        Notification::make()->title('Invitation record created')
                            ->body('Delivery and public acceptance are not yet enabled.')
                            ->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label('Revoke')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->authorize(fn (): bool => $this->getOwnerRecord()->canBeManagedBy(auth()->user()))
                    ->visible(fn (EventInvitation $record): bool => $record->isPending())
                    ->action(function (EventInvitation $record): void {
                        app(EventInvitationService::class)->revoke(
                            $this->getOwnerRecord(), auth()->user(), $record->getKey()
                        );
                        Notification::make()->title('Invitation revoked')->success()->send();
                    }),
            ]);
    }
}
