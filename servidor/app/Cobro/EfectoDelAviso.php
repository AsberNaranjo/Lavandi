<?php

namespace App\Cobro;

use App\Models\EventoPasarela;
use App\Models\Pago;
use App\Pedidos\ConfirmacionDePedido;
use Carbon\CarbonImmutable;

/**
 * Lo que un aviso de la pasarela le hace al cobro de su orden (openspec/changes/pago/design.md, decisiones 3 y 4). Corre
 * dentro de la transacción en que App\Cobro\RecepcionDeAvisos procesa el aviso, una sola vez por aviso.
 *
 * - Aprobado: el cobro pendiente queda pagado, con su pagado_en (pago-E03) y el método con que se pagó si el aviso lo
 *   dice (pago-E11), y su pedido pasa a Confirmado con la operación de resumen-y-confirmacion, en la misma transacción
 *   (pago-E18). Un cobro fallido también se paga: la pasarela cobró de verdad, en un intento posterior del mismo
 *   checkout.
 * - Rechazado: el cobro pendiente queda fallido, sin pagar, y se puede volver a intentar (pago-E04). Un rechazo que llega
 *   después del pago no lo deshace.
 * - Reembolso: un reembolso cambió en la pasarela; lo pone al día App\Cobro\ReembolsoDelCobro, la única operación que
 *   escribe en reembolsos (pago-E26; ADR-0024, adenda del 2026-12-15).
 *
 * El cobro se busca por su orden en la pasarela que mandó el aviso, y se bloquea: dos avisos a la vez del mismo cobro no
 * lo pagan dos veces. Si ninguno tiene esa orden, o el aviso no trae orden, se busca por el cobro que la pasarela guarda
 * en su metadata (auditoria-ub-mode-2026-12-09.md, hallazgo I1; ADR-0024): así el pago de una orden anterior del mismo
 * cobro no se pierde, y el cobro queda con la orden que se pagó, la que la conciliación va a encontrar.
 *
 * Lo que no cambia nada, y lo que cambia pero hay que revisar (un monto que no cuadra, hallazgo L3; otra orden; un
 * segundo pago), se devuelve como nota, que se guarda en eventos_pasarela.error.
 */
final class EfectoDelAviso
{
    public function __construct(
        private readonly ConfirmacionDePedido $confirmacion,
        private readonly ReembolsoDelCobro $reembolsos,
    ) {}

    /**
     * @return string|null la nota del aviso, o null si no hay nada que anotar
     */
    public function aplicar(Pasarela $pasarela, AvisoDePasarela $aviso): ?string
    {
        if ($aviso->esDe(EventoPasarela::REEMBOLSO)) {
            return $this->reembolsos->aplicarAviso($pasarela, $aviso);
        }

        if (! $aviso->esDe(EventoPasarela::APROBADO) && ! $aviso->esDe(EventoPasarela::RECHAZADO)) {
            return null;
        }

        $cobro = $this->cobroDelAviso($pasarela, $aviso);

        if ($cobro === null) {
            return 'No hay un cobro con esa orden.';
        }

        return $aviso->esDe(EventoPasarela::APROBADO) ? $this->aprobar($cobro, $aviso) : $this->rechazar($cobro);
    }

    /**
     * El cobro de la orden del aviso en esa pasarela o, si no hay, el que la pasarela guarda en su metadata, bloqueado.
     */
    private function cobroDelAviso(Pasarela $pasarela, AvisoDePasarela $aviso): ?Pago
    {
        $deLaPasarela = fn () => Pago::query()->where('pasarela', $pasarela->codigo())->lockForUpdate();

        $porOrden = $aviso->idOrden === null ? null : $deLaPasarela()->where('id_pasarela_orden', $aviso->idOrden)->first();

        if ($porOrden !== null || $aviso->idPago === null) {
            return $porOrden;
        }

        return $deLaPasarela()->where('id_publico', strtolower($aviso->idPago))->first();
    }

    private function aprobar(Pago $cobro, AvisoDePasarela $aviso): ?string
    {
        $otraOrden = $aviso->idOrden !== null && $aviso->idOrden !== $cobro->id_pasarela_orden ? $aviso->idOrden : null;

        if ($cobro->estado === Pago::PAGADO) {
            return $otraOrden === null ? null
                : "El cobro ya estaba pagado con la orden {$cobro->id_pasarela_orden}: este pago de la orden {$otraOrden} es otro por el mismo cobro; revisar un posible doble cobro.";
        }

        if (! in_array($cobro->estado, [Pago::PENDIENTE, Pago::FALLIDO], true)) {
            return "El cobro está {$cobro->estado}: el pago no se aplicó.";
        }

        $notas = [
            $otraOrden === null ? null : "El pago llegó por la orden {$otraOrden}, que ya no era la del cobro ({$cobro->id_pasarela_orden}): el cobro queda con la orden pagada.",
            $aviso->monto === null || $aviso->monto === (string) $cobro->monto ? null : "El monto del aviso ({$aviso->monto}) no cuadra con el del cobro ({$cobro->monto}).",
        ];

        $cobro->forceFill(array_filter([
            'estado' => Pago::PAGADO,
            'pagado_en' => CarbonImmutable::now()->utc(),
            'metodo' => $aviso->metodo,
            'id_pasarela_orden' => $otraOrden,
        ], fn (mixed $valor): bool => $valor !== null))->save();

        // El cobro pagado confirma su pedido; un ajuste (DD-012) no.
        if ($cobro->tipo === Pago::COBRO) {
            $this->confirmacion->confirmar($cobro->pedido);
        }

        $nota = implode(' ', array_filter($notas));

        return $nota === '' ? null : $nota;
    }

    private function rechazar(Pago $cobro): ?string
    {
        if ($cobro->estado === Pago::PENDIENTE) {
            $cobro->forceFill(['estado' => Pago::FALLIDO])->save();
        }

        return null;
    }
}
