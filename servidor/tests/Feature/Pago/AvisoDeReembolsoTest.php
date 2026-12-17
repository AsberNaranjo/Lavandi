<?php

namespace Tests\Feature\Pago;

use App\Cobro\PasarelaSimulada;
use App\Cobro\ReembolsoDelCobro;
use App\Models\EventoPasarela;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * El aviso de la pasarela de que un reembolso cambió (refund.updated en Stripe; ADR-0024, adenda del 2026-12-15): llega
 * por el webhook, firmado, se guarda como reembolso y pone al día el reembolso de la plataforma, solo hacia adelante
 * (App\Cobro\ReembolsoDelCobro::aplicarAviso()). Con la pasarela simulada; la traducción de los avisos de Stripe está en
 * ReembolsoConStripeTest.
 *
 * Escenarios: pago-E26 y pago-E28 · Spec: openspec/changes/pago/specs/pago/spec.md · Tarea 6.6
 */
class AvisoDeReembolsoTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const REFERENCIA = 'reembolso-simulado-de-la-prueba';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
    }

    #[TestDox('pago-E28: el aviso de que un reembolso que la pasarela procesaba ya se hizo lo deja reembolsado, con su hora; el aviso se guarda como reembolso y procesado')]
    public function test_pago_e28_el_aviso_de_reembolso_hecho_lo_deja_reembolsado(): void
    {
        $reembolso = $this->reembolso(['estado' => Reembolso::PENDIENTE, 'id_pasarela_reembolso' => self::REFERENCIA]);

        $this->avisar($reembolso, Reembolso::REEMBOLSADO, 'evento-de-reembolso-1')->assertOk();

        $hecho = $reembolso->fresh();
        $this->assertSame(Reembolso::REEMBOLSADO, $hecho->estado);
        $this->assertSame('2026-12-03T15:30:00Z', $hecho->reembolsado_en->toIso8601ZuluString());

        $evento = EventoPasarela::query()->where('tipo', EventoPasarela::REEMBOLSO)->sole();
        $this->assertSame(EventoPasarela::REEMBOLSO, $evento->tipo);
        $this->assertNotNull($evento->procesado_en);
        $this->assertNull($evento->error);

        // El mismo aviso otra vez no cambia nada (pago-E10).
        $this->avisar($reembolso, Reembolso::FALLIDO, 'evento-de-reembolso-1')->assertOk();
        $this->assertSame(Reembolso::REEMBOLSADO, $reembolso->fresh()->estado);
    }

    #[TestDox('pago-E26: si la respuesta de la pasarela se perdió, el aviso encuentra el reembolso por la llave de su metadata y le pone su referencia y su estado; ya no está por atender')]
    public function test_pago_e26_el_aviso_pone_la_referencia_que_se_perdio(): void
    {
        $reembolso = $this->reembolso(['estado' => Reembolso::PENDIENTE]);
        $this->assertSame(Reembolso::POR_SIN_RESPUESTA, $reembolso->razonPorAtender());

        $this->avisar($reembolso, Reembolso::REEMBOLSADO)->assertOk();

        $hecho = $reembolso->fresh();
        $this->assertSame(self::REFERENCIA, $hecho->id_pasarela_reembolso);
        $this->assertSame(Reembolso::REEMBOLSADO, $hecho->estado);
        $this->assertNull($hecho->razonPorAtender());
    }

    #[TestDox('pago-E28: la pasarela puede fallar un reembolso que dio por hecho: queda fallido, sin reembolsado_en, y la administración lo atiende')]
    public function test_pago_e28_un_reembolso_hecho_que_falla_queda_fallido(): void
    {
        $reembolso = $this->reembolso(['estado' => Reembolso::REEMBOLSADO, 'id_pasarela_reembolso' => self::REFERENCIA, 'reembolsado_en' => now()]);

        $this->avisar($reembolso, Reembolso::FALLIDO)->assertOk();

        $this->assertSame(Reembolso::FALLIDO, $reembolso->fresh()->estado);
        $this->assertNull($reembolso->fresh()->reembolsado_en);
        $this->assertSame(Reembolso::POR_FALLIDO, $reembolso->fresh()->razonPorAtender());
    }

    #[TestDox('pago-E28: el reembolso solo va hacia adelante: un aviso viejo de pendiente no regresa uno reembolsado, y uno fallido no cambia')]
    public function test_pago_e28_el_aviso_viejo_no_regresa_el_reembolso(): void
    {
        $hecho = $this->reembolso(['estado' => Reembolso::REEMBOLSADO, 'id_pasarela_reembolso' => self::REFERENCIA, 'reembolsado_en' => now()]);
        $this->avisar($hecho, Reembolso::PENDIENTE)->assertOk();
        $this->assertSame(Reembolso::REEMBOLSADO, $hecho->fresh()->estado);
        $this->assertNotNull($hecho->fresh()->reembolsado_en);

        $fallido = $this->reembolso(['estado' => Reembolso::FALLIDO, 'id_pasarela_reembolso' => 'otra-referencia-fallida'], $this->cobroPagadoCon(Pago::TARJETA));
        $this->avisar($fallido, Reembolso::REEMBOLSADO, referencia: 'otra-referencia-fallida')->assertOk();
        $this->assertSame(Reembolso::FALLIDO, $fallido->fresh()->estado);
    }

    #[TestDox('pago-E28: un aviso de un reembolso que la plataforma no tiene, o cuya metadata es de otro cobro, se guarda con su nota y no cambia nada')]
    public function test_pago_e28_un_aviso_de_un_reembolso_ajeno_no_cambia_nada(): void
    {
        $reembolso = $this->reembolso(['estado' => Reembolso::PENDIENTE]);
        $otro = $this->cobroPagadoCon(Pago::TARJETA);

        $aviso = $this->pasarelaSimulada()->avisoDeReembolso($reembolso, self::REFERENCIA, Reembolso::REEMBOLSADO);
        // La metadata dice otro cobro: la llave del reembolso no es de ese cobro. Se firma otra vez, como la firmaría la
        // pasarela.
        $ajeno = str_replace($reembolso->pago->id_publico, $otro->id_publico, $aviso['cuerpo']);
        $this->avisoCrudo($ajeno, [PasarelaSimulada::CABECERA_DE_FIRMA => hash_hmac('sha256', $ajeno, (string) config('pasarela.simulada.llave'))])
            ->assertOk();

        $this->assertSame(Reembolso::PENDIENTE, $reembolso->fresh()->estado);
        $this->assertNull($reembolso->fresh()->id_pasarela_reembolso);
        $this->assertSame('No hay un reembolso con esa referencia.', EventoPasarela::query()->where('tipo', EventoPasarela::REEMBOLSO)->sole()->error);
    }

    #[TestDox('pago-E28: si un reembolso ya resuelto a mano también lo hace la pasarela, toma su referencia, sigue resuelto y el aviso deja la nota de una posible devolución doble')]
    public function test_pago_e28_el_reembolso_resuelto_que_tambien_hace_la_pasarela_se_anota(): void
    {
        $reembolso = $this->reembolso(['estado' => Reembolso::PENDIENTE]);
        $cuenta = Usuario::factory()->conRol(Rol::ADMINISTRACION)->create();
        app(ReembolsoDelCobro::class)->resolver($reembolso, $cuenta, 'Transferencia de prueba.');

        $this->avisar($reembolso, Reembolso::REEMBOLSADO)->assertOk();

        $this->assertSame(Reembolso::REEMBOLSADO, $reembolso->fresh()->estado);
        $this->assertSame(self::REFERENCIA, $reembolso->fresh()->id_pasarela_reembolso);
        $this->assertNotNull($reembolso->fresh()->resuelto_en);
        $this->assertStringContainsString('posible devolución doble', (string) EventoPasarela::query()->where('tipo', EventoPasarela::REEMBOLSO)->sole()->error);
    }

    /**
     * Un reembolso de todo lo pagado de un cobro pagado con tarjeta, con las columnas que se pasan.
     *
     * @param  array<string, mixed>  $datos
     */
    private function reembolso(array $datos, ?Pago $cobro = null): Reembolso
    {
        $cobro ??= $this->cobroPagadoCon(Pago::TARJETA);
        $reembolso = DB::transaction(fn (): ?Reembolso => app(ReembolsoDelCobro::class)->registrarTodoLoPagado($cobro, 'Prueba.'));
        $reembolso->forceFill($datos)->save();

        return $reembolso->fresh();
    }

    /**
     * La pasarela simulada avisa por el webhook que el reembolso quedó en ese estado, con su referencia.
     */
    private function avisar(Reembolso $reembolso, string $estado, ?string $idEvento = null, string $referencia = self::REFERENCIA): TestResponse
    {
        $aviso = $this->pasarelaSimulada()->avisoDeReembolso($reembolso, $referencia, $estado, $idEvento);

        return $this->avisoCrudo($aviso['cuerpo'], $aviso['cabeceras']);
    }
}
