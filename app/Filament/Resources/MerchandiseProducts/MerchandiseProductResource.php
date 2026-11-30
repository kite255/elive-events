<?php

namespace App\Filament\Resources\MerchandiseProducts;

use App\Filament\Resources\MerchandiseProducts\Pages\ListMerchandiseProducts;
use App\Filament\Resources\MerchandiseProducts\Pages\CreateMerchandiseProduct;
use App\Filament\Resources\MerchandiseProducts\Pages\EditMerchandiseProduct;
use App\Models\Event;
use App\Models\MerchandiseProduct;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use BackedEnum;
use UnitEnum;

class MerchandiseProductResource extends Resource
{
    protected static ?string $model = MerchandiseProduct::class;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';
    protected static string|UnitEnum|null $navigationGroup = 'Merchandise';
    protected static ?int $navigationSort = 1;
    protected static ?string $navigationLabel = 'Shop Products';

    public static function canManageMerchandiseFor(Event $event): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $event->canBeManagedBy($user)
            && ($user->isSuperAdmin() || ! ($user->isOrganizationOwner($event->organization_id)
                || $user->hasOrganizationRole($event->organization_id, User::ORGANIZATION_ROLE_OWNER)));
    }

    public static function accessibleEvents(): Builder
    {
        return Event::query()->accessibleBy(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Product information')
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    Select::make('event_id')->label('Event')->options(fn ($livewire) => static::accessibleEvents()->when(($livewire->workspaceEventId ?? null) !== null, fn ($query) => $query->whereKey($livewire->workspaceEventId))->get()->filter(fn (Event $event) => static::canManageMerchandiseFor($event))->pluck('name', 'id')->all())->default(fn ($livewire) => $livewire->workspaceEventId ?? null)
                        ->disabled(fn ($livewire, string $operation) => $operation === 'edit' || ($livewire->workspaceEventId ?? null) !== null)
                        ->live()->afterStateUpdated(fn (\Filament\Schemas\Components\Utilities\Set $set) => $set('event_merchandise_id', null))
                        ->searchable()->required(),
                    Select::make('event_merchandise_id')
                        ->label('Existing event merchandise (optional)')
                        ->helperText('Link an existing attendee merchandise item. Linked products cannot accept new public reservations until shared-stock checkout is completed.')
                        ->options(function (\Filament\Schemas\Components\Utilities\Get $get, $livewire): array {
                            $id = ($livewire->workspaceEventId ?? null) ?: $get('event_id');
                            $event = $id ? static::accessibleEvents()->whereKey($id)->first() : null;
        
                            return $event && static::canManageMerchandiseFor($event)
                                ? $event->merchandise()->orderBy('name')->pluck('name', 'id')->all()
                                : [];
                        })
                        ->searchable(),
                    TextInput::make('name')->required()->maxLength(255),
                    TextInput::make('slug')->required()->maxLength(255)->helperText('Unique within this event.'),
                    Select::make('category')->options([
                        'clothing' => 'Clothing', 'accessories' => 'Accessories', 'drinkware' => 'Drinkware',
                        'books' => 'Books', 'music' => 'Music', 'other' => 'Other',
                    ])->default('other')->required(),
                    Textarea::make('description')->columnSpanFull(),
                ]),
            Section::make('Pricing and stock')
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('price_tzs')->label('Price (TZS)')->numeric()->minValue(1)->required(),
                    TextInput::make('stock_quantity')->label('Available stock')->numeric()->minValue(0)->required()->default(0),
                    TagsInput::make('colors')->label('Available colours')->helperText('Optional; leave blank for products without colour options.'),
                    TagsInput::make('sizes')->label('Available sizes / options')->helperText('Optional; leave blank for products without sizes.'),
                ]),
            Section::make('Product image')
                ->schema([
                    FileUpload::make('image_path')->label('Product image')->image()->disk('public')->directory('merchandise/products')->maxSize(5120),
                ]),
            Section::make('Availability')
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('sort_order')->numeric()->default(0)->minValue(0),
                    Toggle::make('is_active')->label('Published for ordering')->onColor('info')->default(false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('event.name')->visible(fn ($livewire): bool => ($livewire->workspaceEventId ?? null) === null)->label('Event')->searchable(),
            TextColumn::make('name')->searchable(),
            TextColumn::make('category')->badge(),
            TextColumn::make('price_tzs')->label('TZS')->numeric(),
            TextColumn::make('stock_quantity')->label('Stock')->numeric(),
            IconColumn::make('is_active')->boolean(),
        ])->recordActions([EditAction::make()->url(fn ($record, $livewire): string => static::getUrl('edit', ['record' => $record] + (($livewire->workspaceEventId ?? null) === null ? [] : ['event_id' => $livewire->workspaceEventId])))])->headerActions([CreateAction::make()
            ->url(fn ($livewire): string => static::getUrl('create', ($livewire->workspaceEventId ?? null) === null ? [] : ['event_id' => $livewire->workspaceEventId]))
            ->visible(fn ($livewire): bool => static::canCreate() && (($livewire->workspaceEventId ?? null) === null
                || (($event = static::accessibleEvents()->whereKey($livewire->workspaceEventId)->first()) && static::canManageMerchandiseFor($event))))]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('event_id', static::accessibleEvents()->get()->filter(fn (Event $event) => static::canManageMerchandiseFor($event))->pluck('id'));
    }

    public static function canViewAny(): bool
    {
        return auth()->user() instanceof User && static::accessibleEvents()->get()->contains(fn (Event $event) => static::canManageMerchandiseFor($event));
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof MerchandiseProduct && ($record->event && static::canManageMerchandiseFor($record->event));
    }

    public static function canEdit(Model $record): bool
    {
        return static::canView($record);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMerchandiseProducts::route('/'),
            'create' => CreateMerchandiseProduct::route('/create'),
            'edit' => EditMerchandiseProduct::route('/{record}/edit'),
        ];
    }
}
