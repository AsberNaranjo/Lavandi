<?php

namespace App\Providers\Filament;

use App\Filament\Auth\IniciarSesion;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * El panel de administración. Su aspecto sale de la configuración (config/panel.php): el nombre del producto es
 * APP_NAME, y el logotipo, el ícono de la pestaña y el color principal son los de la marca, sin escribirla en el código
 * (UX-25). Sus horas se muestran en la zona de lo que no tiene plaza, la de México por omisión, y no en UTC (UX-05):
 * las tablas, las fichas y los selectores de fecha y hora de Filament usan FilamentTimezone, y los instantes se siguen
 * guardando en UTC (config/app.php, timezone).
 */
class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        FilamentTimezone::set(fn (): string => config('app.zona_horaria_sin_plaza'));
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(IniciarSesion::class)
            // Los avisos del panel de cada cuenta, como el de archivo listo de una descarga (exportacion-E10).
            ->databaseNotifications()
            ->brandName(fn (): string => config('app.name'))
            ->brandLogo(fn (): string => asset(config('panel.logo')))
            ->brandLogoHeight(fn (): string => config('panel.alto_del_logo'))
            ->favicon(fn (): string => asset(config('panel.favicon')))
            ->colors(fn (): array => [
                'primary' => Color::hex(config('panel.color_primario')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
