<?php

namespace App\Providers\Filament;

use App\Enums\TrainingRole;
use App\Http\Middleware\EnsureActiveTrainingAccount;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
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

abstract class TrainingPanelProvider extends PanelProvider
{
    protected function trainingPanel(Panel $panel): Panel
    {
        return $panel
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
            ->navigationItems([
                NavigationItem::make('Kepatuhan & evaluasi')->url(fn (): string => route('member.compliance'))->icon('heroicon-o-chart-bar')->sort(20),
                NavigationItem::make('Keamanan akun')->url(fn (): string => route('member.two-factor'))->icon('heroicon-o-lock-closed')->sort(21)
                    ->visible(fn (): bool => in_array(auth()->user()?->role, [TrainingRole::SuperAdmin, TrainingRole::HrAdmin], true)),
            ])
            ->authGuard('web')
            ->login(fn () => redirect()->route('login'))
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
                EnsureActiveTrainingAccount::class,
            ], isPersistent: true);
    }
}
