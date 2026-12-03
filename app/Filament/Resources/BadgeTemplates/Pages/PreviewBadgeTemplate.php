<?php

namespace App\Filament\Resources\BadgeTemplates\Pages;

use App\Filament\Resources\BadgeTemplates\BadgeTemplateResource;
use App\Models\Attendee;
use App\Models\BadgeTemplate;
use App\Models\User;
use App\Services\BadgeGenerationService;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

class PreviewBadgeTemplate extends Page
{
    use InteractsWithRecord;

    protected static string $resource = BadgeTemplateResource::class;

    protected string $view = 'filament.resources.badge-templates.pages.preview-badge-template';

    #[Locked]
    public int $templateId;

    public string $attendeeSearch = '';
    public ?int $sampleAttendeeId = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->templateId = (int) $this->record->getKey();
        $this->authorizedTemplate();
    }

    private function authorizedTemplate(): BadgeTemplate
    {
        $template = BadgeTemplate::query()->with(['event', 'category', 'badgeType'])->findOrFail($this->templateId);
        $user = auth()->user();

        abort_unless($user instanceof User && ! $user->is_gate_staff
            && ! $user->isTicketOrganizer() && BadgeTemplateResource::canEdit($template)
            && ($template->event_id ? $template->event?->canBeManagedBy($user) : $user->isSuperAdmin()), 403);

        return $template;
    }

    private function attendeeQuery(BadgeTemplate $template): Builder
    {
        return Attendee::query()->where('event_id', $template->event_id)
            ->when(! $template->event_id, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($template->category_id, fn ($query) => $query->where('category_id', $template->category_id))
            ->when($template->badge_type_id, fn ($query) => $query->where('badge_type_id', $template->badge_type_id));
    }

    public function updatedAttendeeSearch(): void
    {
        $this->sampleAttendeeId = null;
    }

    protected function getViewData(): array
    {
        $template = $this->authorizedTemplate();
        $query = $this->attendeeQuery($template);
        $search = mb_substr(trim($this->attendeeSearch), 0, 100);

        $options = (clone $query)
            ->when($search !== '', fn ($q) => $q->whereRaw('LOWER(full_name) LIKE ?', ['%'.mb_strtolower($search).'%']))
            ->orderBy('full_name')->orderBy('id')->limit(100)->get(['id', 'full_name']);

        $sampleAttendee = $this->sampleAttendeeId
            ? (clone $query)->with(['category', 'badgeType'])->findOrFail($this->sampleAttendeeId)
            : null;

        $sample = $sampleAttendee ?? new Attendee([
            'full_name' => 'Sample Attendee',
            'organization_name' => 'Example Organization',
            'position' => 'Delegate',
            'badge_number' => 'PREVIEW-0001',
        ]);
        if (! $sampleAttendee) {
            $sample->setRelation('category', $template->category);
            $sample->setRelation('badgeType', $template->badgeType);
        }

        $badgePreviewUrl = '';
        $previewError = null;
        try {
            $png = app(BadgeGenerationService::class)->previewPng($template, $sample);
            $badgePreviewUrl = 'data:image/png;base64,'.base64_encode($png);
        } catch (\Throwable $exception) {
            report($exception);
            $previewError = 'Unable to render this template. Check the canvas dimensions, background and font settings.';
        }

        return compact('template', 'sampleAttendee', 'options', 'badgePreviewUrl', 'previewError');
    }

    public function getTitle(): string
    {
        return 'Preview Badge Template';
    }
}
