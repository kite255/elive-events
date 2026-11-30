<?php

namespace App\Filament\Resources\MerchandiseProducts\Pages;

use App\Filament\Resources\MerchandiseProducts\MerchandiseProductResource;
use Filament\Resources\Pages\EditRecord;

class EditMerchandiseProduct extends EditRecord
{
    protected static string $resource = MerchandiseProductResource::class;

    #[\Livewire\Attributes\Locked]
    public ?int $workspaceEventId = null;

    public function mount(int|string $record): void
    {
        if (request()->has('event_id')) {
            $id = request()->query('event_id');
            abort_unless(is_scalar($id) && ctype_digit((string) $id), 404);
            $this->workspaceEventId = (int) $id;
            abort_unless(MerchandiseProductResource::getEloquentQuery()->whereKey($record)->where('event_id', $this->workspaceEventId)->exists(), 404);
        }

        parent::mount($record);
    }

    public function getBreadcrumbs(): array
    {
        return $this->workspaceEventId === null
            ? parent::getBreadcrumbs()
            : [MerchandiseProductResource::getUrl('index', ['event_id' => $this->workspaceEventId]) => 'Shop products', 'Edit'];
    }

    protected function getRedirectUrl(): string
    {
        return $this->workspaceEventId === null
            ? parent::getRedirectUrl()
            : MerchandiseProductResource::getUrl('index', ['event_id' => $this->workspaceEventId]);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $event = MerchandiseProductResource::accessibleEvents()->whereKey($this->record->event_id)->firstOrFail();
        abort_unless(MerchandiseProductResource::canManageMerchandiseFor($event) && ($this->workspaceEventId === null || (int) $event->id === $this->workspaceEventId), 403);
        $data['event_id'] = $event->id;

        if (filled($data['event_merchandise_id'] ?? null)) {
            abort_unless(
                \App\Models\EventMerchandise::query()
                    ->whereKey($data['event_merchandise_id'])
                    ->where('event_id', $data['event_id'])
                    ->exists(),
                422,
                'The linked merchandise item must belong to the selected event.'
            );
        }

        return $data;
    }
}
