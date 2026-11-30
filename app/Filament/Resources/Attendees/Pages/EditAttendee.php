<?php

namespace App\Filament\Resources\Attendees\Pages;

use App\Filament\Resources\Attendees\AttendeeResource;
use Filament\Actions\DeleteAction;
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

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->successRedirectUrl(fn (): string => AttendeeResource::getUrl('index', $this->workspaceEventId === null ? [] : ['event_id' => $this->workspaceEventId])),
        ];
    }
}
