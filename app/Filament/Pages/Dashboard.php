<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\DashboardEventSwitcher;
use App\Filament\Widgets\DashboardQuickActions;
use App\Filament\Widgets\DashboardRevenueSummary;
use App\Filament\Widgets\DashboardUpcomingEvents;
use App\Filament\Widgets\EventOperationsOverview;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Enums\Width;

class Dashboard extends BaseDashboard
{
    protected static string|\UnitEnum|null $navigationGroup = 'General';

    protected static ?int $navigationSort = 0;

    protected Width | string | null $maxContentWidth = Width::Full;

    public function getSubheading(): ?string
    {
        return 'Manage your events and monitor platform performance.';
    }

    public function getColumns(): int | array
    {
        return ['default' => 1, 'xl' => 5];
    }

    public function getWidgets(): array
    {
        return [
            DashboardEventSwitcher::class,
            EventOperationsOverview::class,
            DashboardQuickActions::class,
            DashboardRevenueSummary::class,
            DashboardUpcomingEvents::class,
        ];
    }
}
