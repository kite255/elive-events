<?php

namespace App\Filament\Resources\Attendees\Pages;

use App\Filament\Resources\Attendees\AttendeeResource;
use App\Services\AttendeePhotoStorage;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Filament\Resources\Pages\EditRecord;

class EditAttendee extends EditRecord
{
    protected static string $resource = AttendeeResource::class;

    #[\Livewire\Attributes\Locked]
    public ?int $workspaceEventId = null;

    public function mount(int|string $record): void
    {
        if (request()->has('event_id')) {
            $id = request()->query('event_id');
            abort_unless(is_scalar($id) && ctype_digit((string) $id), 404);
            $this->workspaceEventId = (int) $id;
            abort_unless(AttendeeResource::getEloquentQuery()->whereKey($record)->where('event_id', $this->workspaceEventId)->exists(), 404);
        }

        parent::mount($record);
    }

    protected function getRedirectUrl(): string
    {
        return $this->workspaceEventId === null
            ? parent::getRedirectUrl()
            : AttendeeResource::getUrl('index', ['event_id' => $this->workspaceEventId]);
    }

    public function getBreadcrumbs(): array
    {
        return $this->workspaceEventId === null
            ? parent::getBreadcrumbs()
            : [AttendeeResource::getUrl('index', ['event_id' => $this->workspaceEventId]) => 'Attendees', 'Edit'];
    }


    protected function mutateFormDataBeforeSave(array $data): array
    {
        $event = $this->getRecord()->event;
        abort_unless(AttendeeResource::canEdit($this->getRecord()) && ($this->workspaceEventId === null || (int) $event->id === $this->workspaceEventId), 403);
        unset($data['event_id']);

        foreach (['category_id' => $event->attendeeCategories(), 'badge_type_id' => $event->badgeTypes()] as $field => $query) {
            if (filled($data[$field] ?? null) && ! $query->whereKey($data[$field])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['data.'.$field => 'Select a valid option for this event.']);
            }
        }

        $days = $this->data['eventDays'] ?? [];
        if (! is_array($days) || collect($days)->contains(fn ($id) => ! is_scalar($id) || ! ctype_digit((string) $id))
            || $event->days()->whereIn('id', $days)->count() !== count(array_unique($days))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['data.eventDays' => 'Select valid attendance days for this event.']);
        }

        return $data;
    }

    protected function authorizeParticipantPhoto(): void
    {
        $record = $this->getRecord();
        abort_unless(AttendeeResource::canEdit($record) && ($this->workspaceEventId === null || (int) $record->event_id === $this->workspaceEventId), 403);
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('viewParticipantPhoto')
                    ->label('View photo')
                    ->icon('heroicon-o-eye')
                    ->visible(fn (): bool => AttendeeResource::canEdit($this->getRecord()) && filled($this->getRecord()->photo_path))
                    ->modalHeading('Participant photo')
                    ->modalContent(function () {
                        $this->authorizeParticipantPhoto();
                        $bytes = AttendeePhotoStorage::read($this->getRecord()->refresh());

                        return view('filament.resources.attendees.participant-photo-preview', [
                            'photo' => $bytes === null ? null : 'data:image/jpeg;base64,'.base64_encode($bytes),
                        ]);
                    })
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
                Action::make('uploadParticipantPhoto')
                    ->label('Upload / replace photo')
                    ->icon('heroicon-o-photo')
                    ->visible(fn (): bool => AttendeeResource::canEdit($this->getRecord()))
                    ->modalHeading('Participant photo')
                    ->schema([
                        FileUpload::make('photo')
                            ->label('Photograph')
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(5120)
                            ->storeFiles(false)
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $this->authorizeParticipantPhoto();
                        $upload = $data['photo'] ?? null;
                        if (! $upload instanceof TemporaryUploadedFile) {
                            throw ValidationException::withMessages(['mountedActions.0.data.photo' => 'Select a valid photograph.']);
                        }
                        AttendeePhotoStorage::replace($this->getRecord(), $upload);
                        Notification::make()->title('Participant photo saved')->success()->send();
                    }),
                Action::make('removeParticipantPhoto')
                    ->label('Remove photo')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (): bool => AttendeeResource::canEdit($this->getRecord()) && filled($this->getRecord()->photo_path))
                    ->requiresConfirmation()
                    ->modalDescription('Remove the current photograph? Previously generated badges will not be changed.')
                    ->action(function (): void {
                        $this->authorizeParticipantPhoto();
                        AttendeePhotoStorage::remove($this->getRecord());
                        Notification::make()->title('Participant photo removed')->success()->send();
                    }),
            ])->label('Participant photo')->icon('heroicon-o-photo')->button(),
            DeleteAction::make()->successRedirectUrl(fn (): string => AttendeeResource::getUrl('index', $this->workspaceEventId === null ? [] : ['event_id' => $this->workspaceEventId])),
        ];
    }
}
