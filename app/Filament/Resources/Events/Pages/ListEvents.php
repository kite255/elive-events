<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

class ListEvents extends ListRecords
{
    protected static string $resource = EventResource::class;

    protected Width | string | null $maxContentWidth = Width::Full;

    public function getTableColumnsSessionKey(): string
    {
        // Start with the redesigned defaults once, then retain user selections.
        return parent::getTableColumnsSessionKey() . '.compact-v1';
    }

    public function getSubheading(): ?string
    {
        return 'Manage your events in one place.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Create event')
                ->color('info')
                ->extraAttributes(['class' => 'elive-create-event-button'])
                ->icon('heroicon-o-plus'),
        ];
    }
}