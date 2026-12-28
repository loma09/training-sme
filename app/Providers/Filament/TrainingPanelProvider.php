<?php

namespace App\Providers\Filament;

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ComplianceController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Middleware\EnsureActiveTrainingAccount;
use App\Http\Middleware\MemberInertia;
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
use Illuminate\Support\Facades\Route;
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
            ->authenticatedRoutes(function (): void {
                Route::middleware(MemberInertia::class)->name('portal.')->group(function (): void {
                    Route::get('kepatuhan', [ComplianceController::class, 'index'])->name('compliance');
                    Route::get('notifikasi', [PushController::class, 'show'])->name('push');
                    Route::get('akun', [AccountController::class, 'show'])->name('account');
                    Route::get('keamanan', [TwoFactorController::class, 'show'])->name('two-factor');
                });
            })
            ->navigationItems([
                NavigationItem::make('Kepatuhan & evaluasi')->icon('heroicon-o-chart-bar')->sort(20)
                    ->url(fn () => $panel->route('portal.compliance'))
                    ->isActiveWhen(fn () => request()->routeIs('filament.*.portal.compliance')),
                NavigationItem::make('Notifikasi')->icon('heroicon-o-bell')->sort(21)
                    ->url(fn () => $panel->route('portal.push'))
                    ->isActiveWhen(fn () => request()->routeIs('filament.*.portal.push')),
                NavigationItem::make('Akun Saya')->icon('heroicon-o-user-circle')->sort(22)
                    ->url(fn () => $panel->route('portal.account'))
                    ->isActiveWhen(fn () => request()->routeIs('filament.*.portal.account', 'filament.*.portal.two-factor')),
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
