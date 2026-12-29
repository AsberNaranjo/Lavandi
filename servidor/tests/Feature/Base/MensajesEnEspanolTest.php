<?php

namespace Tests\Feature\Base;

use App\Http\Requests\MarcarPedidoDelRepartidorRequest;
use App\Http\Requests\MarcarPedidoRequest;
use App\Http\Requests\RegistroDeRepartidorRequest;
use App\Http\Requests\SesionConGoogleRequest;
use App\Http\Requests\SubirFotoDePerfilRequest;
use App\Lavanderias\ReglasDeLaLavanderia;
use App\Models\EstadoPedido;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Ningún mensaje del servidor sale en inglés ni con jerga (hallazgos B6 y B7 de la auditoría del 2026-12-07; C-263): el
 * idioma y el de respaldo son español, cada mensaje de Laravel tiene el suyo en lang/es, y los mensajes de las fotos
 * (también las de evidencia, al recolectar y al entregar) y de la entrada con Google no dicen "KB" ni "token".
 *
 * Auditoría: vault/evidencias/auditoria/auditoria-de-la-app-2026-12-07.md, B6 y B7
 */
class MensajesEnEspanolTest extends TestCase
{
    /** Los archivos de mensajes de Laravel, cada uno con su versión en lang/es. */
    private const ARCHIVOS = ['auth', 'pagination', 'passwords', 'validation'];

    #[TestDox('B7: el idioma y el de respaldo son español, en la configuración y en el ejemplo del entorno')]
    public function test_b7_el_idioma_y_el_de_respaldo_son_espanol(): void
    {
        $this->assertSame('es', app()->getLocale());
        $this->assertSame('es', app()->getFallbackLocale());

        $ejemplo = (string) file_get_contents(base_path('.env.example'));
        $this->assertMatchesRegularExpression('/^APP_LOCALE=es$/m', $ejemplo);
        $this->assertMatchesRegularExpression('/^APP_FALLBACK_LOCALE=es$/m', $ejemplo);
    }

    #[TestDox('B7: cada mensaje de Laravel tiene el suyo en lang/es')]
    public function test_b7_cada_mensaje_de_laravel_tiene_el_suyo_en_espanol(): void
    {
        $deLaravel = base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en');

        foreach (self::ARCHIVOS as $archivo) {
            $ingles = Arr::dot(Arr::except(require "{$deLaravel}/{$archivo}.php", ['custom', 'attributes']));
            $espanol = Arr::dot(Arr::except(require lang_path("es/{$archivo}.php"), ['custom', 'attributes']));

            $this->assertSame([], array_values(array_diff(array_keys($ingles), array_keys($espanol))), $archivo);
        }
    }

    #[TestDox('B7: una regla sin mensaje propio responde en español')]
    public function test_b7_una_regla_sin_mensaje_propio_responde_en_espanol(): void
    {
        $validador = Validator::make(['nombre' => ''], ['nombre' => 'required']);

        $this->assertSame('Falta nombre.', $validador->errors()->first('nombre'));
        $this->assertSame('Hiciste demasiados intentos. Espera 30 segundos y vuelve a intentarlo.', __('auth.throttle', ['seconds' => 30]));
    }

    #[TestDox('B6: los mensajes de las fotos y de la entrada con Google no dicen "KB" ni "token"')]
    public function test_b6_los_mensajes_no_dicen_kb_ni_token(): void
    {
        $mensajes = [
            ...ReglasDeLaLavanderia::mensajes(),
            ...(new SubirFotoDePerfilRequest)->messages(),
            ...(new RegistroDeRepartidorRequest)->messages(),
            ...(new SesionConGoogleRequest)->messages(),
        ];

        foreach ($mensajes as $regla => $mensaje) {
            $this->assertDoesNotMatchRegularExpression('/\bKB\b|token/i', $mensaje, $regla);
        }
        $this->assertSame('La foto es muy pesada. Toma otra.', ReglasDeLaLavanderia::mensajes()['foto.max']);
        $this->assertSame('La foto es muy pesada. Toma otra.', ReglasDeLaLavanderia::mensajes()['fotos.*.max']);
    }

    #[TestDox('B6: las fotos de evidencia, al recolectar y al entregar, tampoco dicen "KB"')]
    public function test_b6_las_fotos_de_evidencia_no_dicen_kb(): void
    {
        // El repartidor manda sus fotos en el mismo campo al recolectar y al entregar (C-305).
        $mensajesDeCadaPaso = [
            'el repartidor, al recolectar' => (new MarcarPedidoDelRepartidorRequest(['estado' => EstadoPedido::RECOLECTADO]))->messages(),
            'el repartidor, al entregar' => (new MarcarPedidoDelRepartidorRequest(['estado' => EstadoPedido::ENTREGADO]))->messages(),
            'la lavandería, al recolectar' => (new MarcarPedidoRequest)->messages(),
        ];

        foreach ($mensajesDeCadaPaso as $paso => $mensajes) {
            foreach ($mensajes as $mensaje) {
                $this->assertDoesNotMatchRegularExpression('/\bKB\b/i', $mensaje, $paso);
            }
            $this->assertSame('La foto es muy pesada. Toma otra.', $mensajes['fotos.*.max'], $paso);
        }
    }
}
