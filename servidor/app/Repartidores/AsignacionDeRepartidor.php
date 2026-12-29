<?php

namespace App\Repartidores;

use App\Autorizacion\Autorizacion;
use App\Models\Pedido;
use App\Models\PedidoAsignacion;
use App\Models\Repartidor;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Asigna a mano un pedido a un repartidor (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #2, "Pedidos
 * asignados"; el mismo numeral excluye la asignación automática; C-260; openspec/changes/repartidor/design.md, "La
 * asignación"). Es la única operación que crea una oferta: la llaman la administración, desde el monitoreo del panel y
 * de la app, y la lavandería, desde sus pedidos. A qué repartidores puede asignar cada cuenta lo decide antes
 * App\Autorizacion\Autorizacion::repartidoresQueAsigna(); aquí se vuelve a revisar, con el pedido y el repartidor
 * bloqueados, lo que pudo cambiar entre que la persona eligió y que llegó su petición.
 *
 * - Asignar (repartidor-E38): crea la oferta "ofrecido" para el repartidor, con la cuenta que asignó en id_usuarios. El
 *   repartidor la ve en su lista y la acepta o la rechaza con su motivo (App\Repartidores\RespuestaDelRepartidor).
 * - Es idempotente (repartidor-E39): si ese repartidor ya tiene la oferta abierta, ofrecida o aceptada, no se crea otra
 *   ni se vuelve a avisar; se devuelve la que tiene.
 * - Reasignar (repartidor-E40): si otro repartidor tiene la oferta abierta, aunque ya la haya aceptado, esa oferta queda
 *   "retirado", con la hora del retiro, y el pedido deja de ser suyo (pedidos.id_repartidores vacío) hasta que el nuevo
 *   lo acepte. También deja de tener monto de la entrega: se fija otra vez cuando el nuevo lo acepta (repartidor-E47).
 *   Así se le pasa el pedido a otro cuando el primero no responde, lo suspenden o ya no puede (hallazgo M8 de
 *   la auditoría del 2026-12-07). Tras un rechazo, el pedido no tiene oferta abierta y se asigna como la primera vez
 *   (repartidor-E18).
 *
 * Solo se asigna un pedido pagado que el repartidor todavía puede llevar: de Confirmado a En proceso de entrega
 * (Pedido::seAsigna()). Uno entregado, rechazado por la lavandería o cancelado, no: AsignacionNoPermitida, y nada
 * cambia. Ninguna asignación cambia el estado del pedido ni agrega un evento a su historial: la oferta no es un estado
 * del pedido (ADR-0021).
 *
 * Con la oferta nueva, ya guardada la transacción, se publica PedidoAsignado: de él cuelga el aviso al teléfono del
 * repartidor (App\Avisos\AvisarAlRepartidor).
 */
final class AsignacionDeRepartidor
{
    public const NO_SE_ASIGNA = 'El pedido ya no se puede asignar.';

    public const REPARTIDOR_QUE_NO_OPERA = 'Ese repartidor ya no puede recibir pedidos en esta plaza. Elige otro.';

    public function __construct(private readonly Autorizacion $autorizacion) {}

    /**
     * La oferta abierta del repartidor para el pedido: la nueva, o la que ya tenía.
     *
     * @param  Usuario  $quien  La cuenta que asigna: la de la administración o la del socio lavandería.
     *
     * @throws AsignacionNoPermitida
     */
    public function asignar(Pedido $pedido, Repartidor $repartidor, Usuario $quien): PedidoAsignacion
    {
        return DB::transaction(function () use ($pedido, $repartidor, $quien): PedidoAsignacion {
            // Bloquea el pedido: dos asignaciones a la vez no dejan dos ofertas abiertas, y una aceptación del repartidor
            // espera a que la asignación termine (RespuestaDelRepartidor bloquea el mismo pedido).
            $bloqueado = Pedido::query()->whereKey($pedido->getKey())->lockForUpdate()->with('estado')->sole();

            if (! $bloqueado->seAsigna()) {
                throw new AsignacionNoPermitida(self::NO_SE_ASIGNA);
            }

            /** @var Repartidor $actual */
            $actual = Repartidor::withTrashed()->whereKey($repartidor->getKey())->lockForUpdate()->sole();

            if (! $this->autorizacion->repartidorOpera($actual) || $actual->id_plazas !== $bloqueado->id_plazas) {
                throw new AsignacionNoPermitida(self::REPARTIDOR_QUE_NO_OPERA);
            }

            $abiertas = $bloqueado->asignaciones()
                ->whereIn('estado', [PedidoAsignacion::OFRECIDO, PedidoAsignacion::ACEPTADO])
                ->lockForUpdate()
                ->get();

            $suya = $abiertas->firstWhere('id_repartidores', $actual->getKey());

            if ($suya !== null) {
                return $suya;
            }

            $this->retirar($bloqueado, $abiertas);

            /** @var PedidoAsignacion $nueva */
            $nueva = $bloqueado->asignaciones()->create([
                'id_plazas' => $bloqueado->id_plazas,
                'id_repartidores' => $actual->getKey(),
                'id_usuarios' => $quien->getKey(),
                'estado' => PedidoAsignacion::OFRECIDO,
            ]);

            // Se entrega al confirmarse la transacción: el aviso nunca sale de una asignación que se deshizo.
            PedidoAsignado::dispatch($nueva->setRelation('pedido', $bloqueado)->setRelation('repartidor', $actual));

            return $nueva;
        });
    }

    /**
     * Las ofertas abiertas de otros repartidores quedan retiradas, y el pedido deja de ser de quien lo había aceptado.
     *
     * @param  iterable<PedidoAsignacion>  $abiertas
     */
    private function retirar(Pedido $pedido, iterable $abiertas): void
    {
        // En UTC, como toda fecha que se guarda.
        $ahora = CarbonImmutable::now()->utc();

        foreach ($abiertas as $abierta) {
            $abierta->forceFill(['estado' => PedidoAsignacion::RETIRADO, 'retirado_en' => $ahora])->save();
        }

        if ($pedido->id_repartidores !== null || $pedido->monto_repartidor !== null) {
            $pedido->forceFill(['id_repartidores' => null, 'monto_repartidor' => null])->save();
        }
    }
}
