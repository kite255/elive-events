<?php

namespace App\Services;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\EventWorkspace;
use App\Models\Event;
use App\Models\User;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;

class EventWorkspaceNavigation
{
    public static function build(): NavigationBuilder|bool
    {
        $user = auth()->user();
        if (! $user instanceof User || $user->is_gate_staff) {
            return true;
        }

        $route = request()->route();
        $name = $route?->getName();

        if (in_array($name, ['filament.admin.resources.events.workspace', 'filament.admin.resources.events.ticket-template-designer', 'filament.admin.resources.events.edit', 'filament.admin.resources.events.finance', 'filament.admin.resources.events.financial-audit', 'filament.admin.resources.events.ticket-sales-report', 'filament.admin.resources.events.merchandise-sales-report', 'filament.admin.resources.events.performance-report', 'filament.admin.resources.events.certificates', 'filament.admin.resources.events.certificate-settings', 'filament.admin.resources.events.certificate-templates', 'filament.admin.resources.events.certificate-designer', 'filament.admin.resources.events.certificate-report', 'filament.admin.resources.events.certificate-audit'], true)) {
            $record = $route->parameter('record');
            $id = $record instanceof Event ? $record->getKey() : $record;
        } elseif (in_array($name, ['filament.admin.pages.attendee-report', 'filament.admin.pages.attendance-report', 'filament.admin.pages.attendance-dashboard', 'filament.admin.pages.check-in-station', 'filament.admin.pages.communication-center', 'filament.admin.pages.badge-print-station', 'filament.admin.pages.badge-overview', 'filament.admin.resources.attendees.index', 'filament.admin.resources.attendees.create', 'filament.admin.resources.attendees.import', 'filament.admin.resources.ticket-orders.index', 'filament.admin.resources.ticket-types.index', 'filament.admin.resources.ticket-types.create', 'filament.admin.resources.merchandise-products.index', 'filament.admin.resources.merchandise-products.create', 'filament.admin.resources.merchandise-orders.index'], true)) {
            $id = request()->query('event_id');
        } else {
            return true;
        }

        if (! is_scalar($id) || ! ctype_digit((string) $id)) {
            return true;
        }

        $event = EventWorkspace::authorizedEvents($user)->whereKey((int) $id)->first();
        if (! $event) {
            return true;
        }

        $builder = new NavigationBuilder();
        $builder->group(NavigationGroup::make('Event workspace')->collapsible(false)->items([
            NavigationItem::make('All events')->icon('heroicon-o-arrow-left')->url(EventResource::getUrl('index')),
            NavigationItem::make('Overview')->icon('heroicon-o-squares-2x2')
                ->url(EventResource::getUrl('workspace', ['record' => $event->id]))
                ->isActiveWhen(fn (): bool => $name === 'filament.admin.resources.events.workspace'),
        ]));

        $otherEvents = EventWorkspace::authorizedEvents($user)
            ->where('events.id', '!=', $event->id)
            ->orderByDesc('starts_at')->orderByDesc('events.id')
            ->limit(8)->get(['events.id', 'events.name']);

        if ($otherEvents->isNotEmpty()) {
            $builder->group(NavigationGroup::make('Switch event')->icon('heroicon-o-arrows-right-left')
                ->items($otherEvents->map(
                    fn (Event $other): NavigationItem => NavigationItem::make($other->name)
                        ->icon('heroicon-o-calendar')
                        ->url(EventResource::getUrl('workspace', ['record' => $other->id]))
                        ->isActiveWhen(fn (): bool => false)
                )->all())->collapsed());
        }

        $links = collect(EventWorkspace::linksFor($event))->keyBy('label');
        $groupIcons = [
            'Participants' => 'heroicon-o-users',
            'Programme' => 'heroicon-o-calendar-days',
            'Badges' => 'heroicon-o-identification',
            'Ticketing' => 'heroicon-o-ticket',
            'Operations' => 'heroicon-o-qr-code',
            'Merchandise' => 'heroicon-o-shopping-bag',
            'Finance' => 'heroicon-o-banknotes',
            'Reports' => 'heroicon-o-chart-bar',
            'Configuration' => 'heroicon-o-cog-6-tooth',
        ];

        foreach ([
            'Participants' => ['Attendees', 'Participant Types', 'Registration', 'Event attendee records'],
            'Programme' => ['Event days', 'Programme'],
            'Ticketing' => ['Ticket types', 'Ticket templates', 'Ticket orders'],
            'Operations' => ['Check-in station', 'Check-in points', 'Check-in records', 'Communications', 'Event communication records', 'Certificates'],
            'Badges' => ['Badge Management', 'Badge types', 'Badge templates', 'Badge printing'],
            'Merchandise' => ['Merchandise products', 'Attendee merchandise', 'Shop products', 'Shop orders'],
            'Finance' => ['Finance overview', 'Financial audit'],
            'Reports' => ['Event performance', 'Attendee report', 'Attendance dashboard', 'Attendance report', 'Ticket sales report', 'Merchandise sales report'],
            'Configuration' => ['Event settings', 'Event team'],
        ] as $heading => $labels) {
            $items = [];
            foreach ($labels as $label) {
                if ($link = $links->get($label)) {
                    $items[] = NavigationItem::make(match ($label) {
                        'Programme' => 'Sessions / activities',
                        'Registration' => 'Registration fields',
                        'Event attendee records' => 'Attendee administration',
                        'Event communication records' => 'Event announcements',
                        'Badge Management' => 'Badge Management',
                        'Badge printing' => 'Print Station',
                        default => $label,
                    })->icon($link['icon'])->url($link['url'])
                        ->isActiveWhen(fn (): bool => ($name === 'filament.admin.resources.events.ticket-template-designer' && $label === 'Ticket templates') || ($label === 'Certificates' && in_array($name, ['filament.admin.resources.events.certificates', 'filament.admin.resources.events.certificate-settings', 'filament.admin.resources.events.certificate-templates', 'filament.admin.resources.events.certificate-designer', 'filament.admin.resources.events.certificate-report', 'filament.admin.resources.events.certificate-audit'], true)) || (request()->url() === strtok($link['url'], '?')
                            && ($name !== 'filament.admin.resources.events.edit'
                                || (string) request()->query('relation', '') === ($link['relation'] ?? ''))));
                }
            }
            if ($items !== []) {
                $active = collect($items)->contains(fn (NavigationItem $item): bool => $item->isActive());

                $builder->group(NavigationGroup::make($heading)
                    ->icon($groupIcons[$heading])
                    ->items($items)
                    ->collapsed(! $active)
                    ->collapsible());
            }
        }

        return $builder;
    }
}
