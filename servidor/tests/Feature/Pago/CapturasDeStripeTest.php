<?php

namespace Tests\Feature\Pago;

use App\Cobro\Pasarelas;
use App\Cobro\PasarelaStripe;
use App\Models\EventoPasarela;
use App\Models\Pago;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Los avisos de Stripe tal como llegaron de su sandbox el 2026-12-14, traducidos por App\Cobro\PasarelaStripe. Las cargas
 * de Tests\Feature\Pago\Soporte\CargasDeStripe salen de la documentación (grado E); estas son capturas de la cuenta de
 * prueba (grado B: vault/evidencias/pago/pago-stripe-sandbox-2026-12-14.md), con los correos que no son de prueba y los
 * fragmentos de las URL quitados, y el nombre de la cuenta cambiado por uno neutro (CLAUDE.md §5).
 *
 * Escenarios: pago-E07, pago-E11, pago-E12 y pago-E13 · Spec: openspec/changes/pago/specs/pago/spec.md · Tarea 3.3
 */
class CapturasDeStripeTest extends TestCase
{
    private const CARPETA = __DIR__.'/Soporte/CapturasDeStripe';

    /**
     * @return array<string, array{0: string, 1: string, 2: bool, 3: string, 4: string|null}>
     */
    public static function capturas(): array
    {
        return [
            // archivo => tipo, si trae la sesión, monto en pesos, método
            'tarjeta aprobada' => ['sesion-pagada-con-tarjeta', EventoPasarela::APROBADO, true, '180.00', Pago::TARJETA],
            'vale de OXXO generado, sin pagar' => ['sesion-completa-con-vale-de-oxxo', EventoPasarela::OTRO, true, '90.00', null],
            'vale de OXXO pagado' => ['vale-de-oxxo-pagado', EventoPasarela::APROBADO, true, '250.00', Pago::EFECTIVO],
            'vale de OXXO vencido' => ['vale-de-oxxo-vencido', EventoPasarela::VENCIDO, true, '90.00', null],
            'sesión vencida sin completarse' => ['sesion-vencida', EventoPasarela::VENCIDO, true, '150.00', null],
            'tarjeta rechazada' => ['tarjeta-rechazada', EventoPasarela::RECHAZADO, false, '120.00', null],
            // Cuando el vale de OXXO vence, Stripe manda también este, antes que el de la sesión: hoy deja el cobro
            // fallido. pago-E13 pide vencido y espera DD-056 y DD-012.
            'intento fallido del vale vencido' => ['intento-fallido-del-vale-vencido', EventoPasarela::RECHAZADO, false, '90.00', null],
        ];
    }

    #[TestDox('pago-E07 y pago-E11: cada aviso capturado del sandbox de Stripe se traduce al evento neutral con su sesión, el cobro de su metadata, el monto en pesos y el método')]
    #[DataProvider('capturas')]
    public function test_los_avisos_capturados_se_traducen(string $archivo, string $tipo, bool $traeLaSesion, string $monto, ?string $metodo): void
    {
        $cuerpo = (string) file_get_contents(self::CARPETA.'/'.$archivo.'.json');
        $evento = json_decode($cuerpo, true);
        $objeto = $evento['data']['object'];

        $aviso = app(Pasarelas::class)->porCodigo(PasarelaStripe::CODIGO)->traducir($cuerpo);

        $this->assertSame($evento['id'], $aviso->idEvento);
        $this->assertSame($tipo, $aviso->tipo);
        $this->assertSame($traeLaSesion ? $objeto['id'] : null, $aviso->idOrden);
        $this->assertNotNull($aviso->idPago, 'El aviso trae el cobro en su metadata.');
        $this->assertSame($objeto['metadata']['pago'], $aviso->idPago);
        $this->assertSame($monto, $aviso->monto);
        $this->assertSame($metodo, $aviso->metodo);
    }
}
