<?php

namespace App\Filament\Resources\BadgeTypes\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BadgeTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Badge Type Details')
                    ->description('Classify participants. Configure badge artwork and dimensions in Badge Templates.')
                    ->schema([
                        Select::make('event_id')
                            ->label('Event')
                            ->relationship('event', 'name')
                            ->searchable()
                            ->required(),

                        TextInput::make('name')
                            ->label('Badge Type Name')
                            ->placeholder('VIP Badge, Delegate Badge, Staff Badge')
                            ->required()
                            ->maxLength(255)
                            ->rule(fn (\Filament\Schemas\Components\Utilities\Get $get, ?\App\Models\BadgeType $record) => \Illuminate\Validation\Rule::unique('badge_types', 'name')->where('event_id', $get('event_id'))->ignore($record?->getKey())),
                    ])
                    ->columns(2),

                Section::make('Status')
                    ->schema([
                        Toggle::make('is_default')
                            ->label('Default Badge Type')
                            ->default(false),

                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true),
                    ])
                    ->columns(2),
            ]);
    }
}