<?php

namespace Tests\Feature\Pago;

use App\Autorizacion\Autorizacion;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * La página del servidor a la que regresa el checkout de la pasarela, que lleva a la persona de vuelta a la app
 * (ADR-0024; openspec/changes/pago/design.md, "El regreso desde el checkout"). Stripe pide que sus direcciones de éxito
 * y de cancelación sean páginas web, con el esquema de la app solo detrás de una página (grado E, SIN VERIFICAR:
 * docs.stripe.com/mobile/digital-goods/checkout, consultada el 2026-12-12).
 *
 *     GET /pasarela/regreso?resultado=exito|error&pago=<id_publico del cobro>
 *
 * No lee ni cambia ningún cobro: solo redirige al esquema de la app de PASARELA_REGRESO con el mismo resultado y el
 * mismo cobro. Regresar no confirma ningún pago (pago-E07): la app consulta el cobro (pago-E08).
 *
 * Escenarios: pago-E02 y pago-E07 · Spec: openspec/changes/pago/specs/pago/spec.md · Tarea 3.5
 */
class RegresoDelCheckoutTest extends TestCase
{
    #[TestDox('pago-E02: la página de regreso lleva a la app con el resultado y el cobro, por la dirección de regreso de la configuración')]
    public function test_pago_e02_la_pagina_de_regreso_lleva_a_la_app(): void
    {
        $cobro = Str::lower((string) Str::ulid());

        foreach (['exito', 'error'] as $resultado) {
            $this->get("/pasarela/regreso?resultado={$resultado}&pago={$cobro}")
                ->assertRedirect("app.de.prueba://pago?resultado={$resultado}&pago={$cobro}");
        }
    }

    #[TestDox('pago-E02: sin dirección de regreso en la configuración, la página le pide a la persona volver a la app')]
    public function test_pago_e02_sin_direccion_de_regreso_pide_volver_a_la_app(): void
    {
        config(['pasarela.regreso' => null]);

        $this->get('/pasarela/regreso?resultado=exito&pago='.Str::lower((string) Str::ulid()))
            ->assertOk()
            ->assertSee('Regresa a la app');
    }

    #[TestDox('pago-E07: la página de regreso no lleva a ningún otro lado: un resultado o un cobro que no son de la forma esperada responden 404')]
    public function test_pago_e07_la_pagina_de_regreso_no_redirige_a_otro_lado(): void
    {
        $cobro = Str::lower((string) Str::ulid());

        foreach ([
            "/pasarela/regreso?resultado=pagado&pago={$cobro}",
            "/pasarela/regreso?pago={$cobro}",
            '/pasarela/regreso?resultado=exito&pago=https://otro.ejemplo',
            '/pasarela/regreso?resultado=exito',
            "/pasarela/regreso?resultado[]=exito&pago={$cobro}",
        ] as $direccion) {
            $this->get($direccion)->assertNotFound();
        }
    }

    #[TestDox('autorizacion-E01: la página de regreso es pública, con su razón: no hay sesión en el navegador del checkout')]
    public function test_autorizacion_e01_la_pagina_de_regreso_es_publica(): void
    {
        $this->assertArrayHasKey('GET pasarela/regreso', app(Autorizacion::class)->rutasSinSesion());
    }
}
