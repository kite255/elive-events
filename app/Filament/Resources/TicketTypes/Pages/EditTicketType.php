<?php

namespace App\Filament\Resources\TicketTypes\Pages;

use App\Filament\Resources\TicketTypes\TicketTypeResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTicketType extends EditRecord
{
    protected static string $resource = TicketTypeResource::class;

    #[\Livewire\Attributes\Locked]
    public ?int $workspaceEventId = null;

    public function mount(int|string $record): void
    {
        if (request()->has('event_id')) {
            $id = request()->query('event_id');
            abort_unless(is_scalar($id) && ctype_digit((string) $id), 404);
            $this->workspaceEventId = (int) $id;
            abort_unless(TicketTypeResource::getEloquentQuery()->whereKey($record)->where('event_id', $this->workspaceEventId)->exists(), 404);
        }

        parent::mount($record);
    }

    protected function getRedirectUrl(): string
    {
        return $this->workspaceEventId === null
            ? parent::getRedirectUrl()
            : TicketTypeResource::getUrl('index', ['event_id' => $this->workspaceEventId]);
    }

    public function getBreadcrumbs(): array
    {
        return $this->workspaceEventId === null
            ? parent::getBreadcrumbs()
            : [TicketTypeResource::getUrl('index', ['event_id' => $this->workspaceEventId]) => 'Ticket types', 'Edit'];
    }


    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->successRedirectUrl(fn (): string => TicketTypeResource::getUrl('index', $this->workspaceEventId === null ? [] : ['event_id' => $this->workspaceEventId])),
        ];
    }
    protected function mutateFormDataBeforeSave(array $data): array
    {
        abort_unless(TicketTypeResource::canEdit($this->getRecord()) && ($this->workspaceEventId === null || (int) $this->getRecord()->event_id === $this->workspaceEventId), 403);
        unset($data['event_id']);

        return $data;
    }
}
