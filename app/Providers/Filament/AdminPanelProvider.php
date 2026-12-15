<?php

namespace App\Providers\Filament;

use App\Filament\Pages\PhaseStatus;
use App\Filament\Resources\DepartmentResource;
use App\Filament\Resources\TeamResource;
use App\Filament\Resources\TrainingAuditEntryResource;
use App\Filament\Resources\TrainingBatchResource;
use App\Filament\Resources\TrainingCategoryResource;
use App\Filament\Resources\UserResource;
use App\Filament\Widgets\PhaseOneStatsOverview;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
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
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('Training SME')
            ->favicon(fn (): string => asset('favicon.ico').'?v=otsuka')
            ->brandLogo(fn (): string => asset('images/brand/otsuka.png'))
            ->darkModeBrandLogo(fn (): string => asset('images/brand/otsuka-white.png'))
            ->brandLogoHeight('2.5rem')
            ->font('DM Sans')
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth(Width::SevenExtraLarge)
            ->colors([
                'primary' => Color::hex('#00579B'),
                'gray' => Color::Slate,
                'info' => Color::Sky,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): View => view('filament.theme-polish'),
            )
            ->authGuard('admin')
            ->login()
            ->pages([
                Dashboard::class,
                PhaseStatus::class,
            ])
            ->widgets([
                PhaseOneStatsOverview::class,
            ])
            ->resources([
                TrainingBatchResource::class,
                UserResource::class,
                DepartmentResource::class,
                TeamResource::class,
                TrainingCategoryResource::class,
                TrainingAuditEntryResource::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                AuthenticateSession::class,
            ], isPersistent: true);
    }
}
