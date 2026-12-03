<?php

namespace App\Filament\Resources\Attendees\Pages;

use App\Filament\Resources\Attendees\AttendeeResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAttendee extends ViewRecord
{
    protected static string $resource = AttendeeResource::class;

    #[\Livewire\Attributes\Locked]
    public ?int $workspaceEventId = null;

    protected string $view =
        'filament.resources.attendees.pages.view-attendee';

    public function mount(int|string $record): void
    {
        if (request()->has('event_id')) {
            $id = request()->query('event_id');
            abort_unless(is_scalar($id) && ctype_digit((string) $id), 404);
            $this->workspaceEventId = (int) $id;
            abort_unless(AttendeeResource::getEloquentQuery()->whereKey($record)->where('event_id', $this->workspaceEventId)->exists(), 404);
        }

        parent::mount($record);

        $this->getRecord()->loadMissing([
            'event',
            'category',
            'badgeType',
            'eventDays',
            'registrationAnswers.registrationField',
            'merchandiseSelections.merchandise',
            'merchandiseSelections.variant',
            'checkIns.checkInPoint',
        ]);
    }

    public function getBreadcrumbs(): array
    {
        return $this->workspaceEventId === null
            ? parent::getBreadcrumbs()
            : [AttendeeResource::getUrl('index', ['event_id' => $this->workspaceEventId]) => 'Attendees', 'View'];
    }

    public function getTitle(): string
    {
        return $this->getRecord()->full_name ?: 'Attendee Profile';
    }

    public function getSubheading(): ?string
    {
        $record = $this->getRecord();

        return collect([
            $record->event?->name,
            $record->badge_number,
        ])->filter()->implode(' • ') ?: null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open_public_page')
                ->label('Open Public Page')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('success')
                ->visible(
                    fn (): bool => filled(
                        $this->getRecord()->public_token
                    )
                )
                ->url(
                    fn (): string =>
                        $this->getRecord()->publicUrl()
                )
                ->openUrlInNewTab(),

            EditAction::make()
                ->url(fn (): string => AttendeeResource::getUrl('edit', ['record' => $this->getRecord()] + ($this->workspaceEventId === null ? [] : ['event_id' => $this->workspaceEventId])))
                ->label('Edit Attendee'),
        ];
    }
}
