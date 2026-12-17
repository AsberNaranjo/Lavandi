<?php

namespace Tests\Feature\Administracion;

use App\Filament\Resources\EnviosFormulario\Pages\ListEnviosFormulario;
use App\Models\EnvioFormulario;
use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AltaLavanderias\Soporte\PanelDePrueba;
use Tests\TestCase;

/**
 * El aspecto y la hora del panel de administración (config/panel.php): el nombre del producto de APP_NAME, el logotipo,
 * el ícono de la pestaña y el color principal de la marca, en lugar del ámbar de la plantilla (UX-25), y las horas en la
 * zona de lo que no tiene plaza, la de México por omisión, en lugar de UTC (UX-05). La marca nunca va escrita en el
 * código (CLAUDE.md §5): las pruebas usan un nombre y unos archivos de prueba.
 *
 * Escenarios: administracion-E42 y administracion-E43 · Spec: openspec/changes/administracion/specs/administracion/spec.md
 */
class AspectoDelPanelTest extends TestCase
{
    use PanelDePrueba;
    use RefreshDatabase;

    private const NOMBRE_DE_PRUEBA = 'Nombre de prueba del panel';

    #[TestDox('administracion-E42: el inicio de sesión del panel lleva el nombre de APP_NAME, el logotipo y el ícono de la configuración')]
    public function test_administracion_e42_el_inicio_de_sesion_lleva_el_nombre_el_logotipo_y_el_icono(): void
    {
        config([
            'app.name' => self::NOMBRE_DE_PRUEBA,
            'panel.logo' => 'marca/logotipo-de-prueba.png',
            'panel.favicon' => 'marca/icono-de-prueba.png',
        ]);

        $html = (string) $this->get('/admin/login')->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '~<img[^>]+src="'.preg_quote(asset('marca/logotipo-de-prueba.png'), '~').'"~',
            $html,
            'El logotipo de la configuración va en el panel.',
        );
        $this->assertMatchesRegularExpression(
            '~<link[^>]+rel="icon"[^>]+href="'.preg_quote(asset('marca/icono-de-prueba.png'), '~').'"~',
            $html,
            'El ícono de la pestaña es el de la configuración.',
        );
        $this->assertStringContainsString(self::NOMBRE_DE_PRUEBA, $html);
    }

    #[TestDox('administracion-E42: el color principal del panel es el de acción del design system, no el ámbar de la plantilla')]
    public function test_administracion_e42_el_color_principal_es_el_de_la_marca(): void
    {
        $html = (string) $this->get('/admin/login')->assertOk()->getContent();

        $marca = Color::hex(config('panel.color_primario'));
        $this->assertSame($marca, Filament::getPanel('admin')->getColors()['primary']);
        $this->assertStringContainsString('--primary-500:'.$marca[500], $html);
        // El ámbar sigue siendo el color de las advertencias de Filament; el principal ya no.
        $this->assertStringNotContainsString('--primary-500:'.Color::Amber[500], $html);
    }

    #[TestDox('administracion-E42: el color principal de la configuración es el de acción de tokens.json')]
    public function test_administracion_e42_el_color_principal_coincide_con_los_tokens(): void
    {
        $tokens = json_decode((string) file_get_contents(base_path('../vault/design-system/tokens.json')), true);

        $this->assertSame(
            strtoupper($tokens['color']['semantico']['claro']['accion']),
            strtoupper(config('panel.color_primario')),
        );
    }

    #[TestDox('administracion-E43: las horas del panel van en la zona de lo que no tiene plaza, no en UTC')]
    public function test_administracion_e43_las_horas_del_panel_van_en_la_zona_de_referencia(): void
    {
        $this->assertSame(config('app.zona_horaria_sin_plaza'), FilamentTimezone::get());
        config(['app.zona_horaria_sin_plaza' => 'America/Monterrey']);
        $this->assertSame('America/Monterrey', FilamentTimezone::get());
        config(['app.zona_horaria_sin_plaza' => 'America/Mexico_City']);

        // Las 18:00 del 3 de diciembre en UTC son las 12:00 en la Ciudad de México (UTC-6).
        $envio = EnvioFormulario::factory()->create(['created_at' => '2026-12-03 18:00:00']);
        $this->comoAdministracion();

        Livewire::test(ListEnviosFormulario::class)
            ->assertTableColumnFormattedStateSet('created_at', '03/12/2026 12:00', $envio);
        // Se sigue guardando el instante absoluto.
        $this->assertSame('2026-12-03 18:00:00', $envio->refresh()->created_at->utc()->toDateTimeString());
    }
}
