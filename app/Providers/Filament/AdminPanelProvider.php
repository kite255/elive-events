<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use App\Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\Navigation\NavigationGroup;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->sidebarWidth('15rem')
            ->collapsedSidebarWidth('4.5rem')
            ->sidebarCollapsibleOnDesktop()

            /*
            |--------------------------------------------------------------------------
            | Authentication
            |--------------------------------------------------------------------------
            */

            ->login(Login::class)

            /*
            |--------------------------------------------------------------------------
            | eLive Branding
            |--------------------------------------------------------------------------
            */

            ->brandName(config('brand.product'))
            ->brandLogo(asset(config('brand.logo')))
            ->brandLogoHeight(config('brand.logo_height'))
            ->favicon(asset(config('brand.favicon')))

            /*
            |--------------------------------------------------------------------------
            | Font
            |--------------------------------------------------------------------------
            |
            | Official eLive typography:
            | Creato Display
            |
            */

            ->font(
                config('brand.font'),
                url: asset(config('brand.font_stylesheet')),
                provider: LocalFontProvider::class,
            )

            /*
            |--------------------------------------------------------------------------
            | Filament Admin Theme
            |--------------------------------------------------------------------------
            |
            | IMPORTANT:
            | Do not load resources/css/app.css directly as the Filament theme.
            |
            | This dedicated stylesheet imports Filament's own base theme first,
            | then applies eLive-specific customizations.
            |
            */

            ->viteTheme(
                'resources/css/filament/admin/theme.css'
            )

            /*
            |--------------------------------------------------------------------------
            | Official eLive Brand Colors
            |--------------------------------------------------------------------------
            |
            | Deep Navy Blue : #161943
            | Light Blue     : #007AB2
            | Orange Peel    : #FF9800
            |
            */

            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->colors([
                'primary' => Color::hex(config('brand.colors.primary')),
                'info' => Color::hex(config('brand.colors.secondary')),
                'warning' => Color::hex(config('brand.colors.accent')),

                'gray' => Color::Slate,
                'success' => Color::Green,
                'danger' => Color::Red,
            ])

            /*
            |--------------------------------------------------------------------------
            | Resources
            |--------------------------------------------------------------------------
            */

            ->discoverResources(
                in: app_path('Filament/Resources'),
                for: 'App\\Filament\\Resources'
            )

            /*
            |--------------------------------------------------------------------------
            | Pages
            |--------------------------------------------------------------------------
            */

            ->discoverPages(
                in: app_path('Filament/Pages'),
                for: 'App\\Filament\\Pages'
            )

            ->navigation(function (): \Filament\Navigation\NavigationBuilder|bool {
                return \App\Services\EventWorkspaceNavigation::build();
            })

            ->renderHook(
                \Filament\View\PanelsRenderHook::HEAD_END,
                fn () => view('partials.platform-brand-palette'),
            )

            ->renderHook(
                \Filament\Tables\View\TablesRenderHook::TOOLBAR_START,
                fn () => new \Illuminate\Support\HtmlString('<span class="elive-events-toolbar-count">All events (' . \App\Filament\Resources\Events\EventResource::getEloquentQuery()->count() . ')</span>'),
                scopes: \App\Filament\Resources\Events\Pages\ListEvents::class,
            )

            ->renderHook(
                \Filament\Tables\View\TablesRenderHook::TOOLBAR_START,
                fn () => new \Illuminate\Support\HtmlString('<span class="elive-organizations-toolbar-count">All organizations (' . \App\Filament\Resources\Organizations\OrganizationResource::getEloquentQuery()->count() . ')</span>'),
                scopes: \App\Filament\Resources\Organizations\Pages\ListOrganizations::class,
            )

            ->navigationGroups([
                NavigationGroup::make('General')->collapsible(false),
                NavigationGroup::make('Events & Registration')->collapsed()->icon('heroicon-o-users')
                    ->extraSidebarAttributes(['data-elive-section' => 'Event Operations']),
                NavigationGroup::make('Ticketing')->collapsed()->icon('heroicon-o-ticket')
                    ->extraSidebarAttributes(['data-elive-section' => 'Event Operations']),
                NavigationGroup::make('Check-in & Attendance')->collapsed()->icon('heroicon-o-qr-code')
                    ->extraSidebarAttributes(['data-elive-section' => 'Event Operations']),
                NavigationGroup::make('Badges')->collapsed()->icon('heroicon-o-identification')
                    ->extraSidebarAttributes(['data-elive-section' => 'Event Operations']),
                NavigationGroup::make('Communications')->collapsed()->icon('heroicon-o-envelope')
                    ->extraSidebarAttributes(['data-elive-section' => 'Event Operations']),
                NavigationGroup::make('Merchandise')->collapsed()->icon('heroicon-o-shopping-bag')
                    ->extraSidebarAttributes(['data-elive-section' => 'Business']),
                NavigationGroup::make('Finance')->collapsed()->icon('heroicon-o-banknotes')
                    ->extraSidebarAttributes(['data-elive-section' => 'Business']),
                NavigationGroup::make('Donations')->collapsed()->icon('heroicon-o-heart')
                    ->extraSidebarAttributes(['data-elive-section' => 'Business']),
                NavigationGroup::make('Reports')->collapsed()->icon('heroicon-o-chart-bar')
                    ->extraSidebarAttributes(['data-elive-section' => 'Business']),
                NavigationGroup::make('Administration')->collapsed()->icon('heroicon-o-cog-6-tooth')
                    ->extraSidebarAttributes(['data-elive-section' => 'System']),
            ])

            ->pages([
                Dashboard::class,
            ])

            /*
            |--------------------------------------------------------------------------
            | Widgets
            |--------------------------------------------------------------------------
            */

            ->discoverWidgets(
                in: app_path('Filament/Widgets'),
                for: 'App\\Filament\\Widgets'
            )

            /*
            |--------------------------------------------------------------------------
            | Middleware
            |--------------------------------------------------------------------------
            */

            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])

            /*
            |--------------------------------------------------------------------------
            | Authentication Middleware
            |--------------------------------------------------------------------------
            */

            ->authMiddleware([
                Authenticate::class,
            ]);

        // Check-in pages use SPA navigation in staging so that operators can
        // test whether full-page reloads cause the visible sidebar flash.
        // Production retains the existing scanner exclusions until camera
        // lifecycle and check-in behavior have been verified.
        if (app()->environment(['staging', 'production'])) {
            $exceptions = [
                '*/admin/badge-print-station*',
                '*/admin/*/design*',
                '*/admin/*/designer*',
            ];

            if (app()->environment('production')) {
                $exceptions = array_merge($exceptions, [
                    '*/admin/check-in-station*',
                    '*/admin/gate-check-in*',
                    '*/admin/manual-check-in*',
                    '*/admin/ticket-scanner*',
                ]);
            }

            $panel->spa()->spaUrlExceptions($exceptions);
        }

        return $panel;
    }
}
