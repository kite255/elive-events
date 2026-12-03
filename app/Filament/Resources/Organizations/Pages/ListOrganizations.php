<?php

namespace App\Filament\Resources\Organizations\Pages;

use App\Filament\Resources\Organizations\OrganizationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

class ListOrganizations extends ListRecords
{
    protected static string $resource = OrganizationResource::class;

    protected Width | string | null $maxContentWidth = Width::Full;

    public function getTableColumnsSessionKey(): string
    {
        return parent::getTableColumnsSessionKey() . '.compact-v1';
    }

    public function getSubheading(): ?string
    {
        return 'Manage organizations and their associated events.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Create organization')
                ->color('info')
                ->icon('heroicon-o-plus')
                ->extraAttributes(['class' => 'elive-create-organization-button']),
        ];
    }
}
