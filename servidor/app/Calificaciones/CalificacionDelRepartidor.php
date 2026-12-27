<?php

namespace App\Calificaciones;

use App\Models\Calificacion;
use App\Models\EstadoPedido;
use App\Models\Pedido;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * La calificación que el usuario le da al repartidor que le entregó su pedido: de 1 a 5 estrellas con un comentario
 * opcional, como la del servicio (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #14; :18:Módulo C #4). El usuario
 * califica a la lavandería y al repartidor, cada uno en su fila (C-200, que responde DD-052; historial-E14). Se guarda con
 * el pedido, su plaza, la cuenta que lo hizo y el repartidor, sin lavandería: así no cuenta para la lavandería
 * (historial-E18) y sí para el historial y el promedio del repartidor (repartidor-E27).
 *
 * Recibe el pedido que ya dio el componente de autorización (Autorizacion::pedidosVisibles()): de quién es no se decide
 * aquí (historial-E17).
 *
 * - Solo un pedido Entregado, con la lectura provisional de BR-25 de la del servicio (design.md, decisión 6; DD-107).
 * - Solo si lo entregó su repartidor: el paso a Entregado lo marcó él (Pedido::conLaEntregaDeSuRepartidor()). Sin
 *   repartidor que lo entregara, no hay a quién calificar (historial-E16).
 * - Una vez por pedido (historial-E15): la segunda no cambia la primera. Lo asegura el único (id_pedidos, id_repartidores)
 *   de la base, también con dos peticiones a la vez.
 */
final class CalificacionDelRepartidor
{
    /**
     * @throws CalificacionNoPermitida si el pedido todavía no está Entregado, no lo entregó su repartidor o ya lo calificó
     */
    public function calificar(Pedido $pedido, int $estrellas, ?string $comentario): Calificacion
    {
        if ($pedido->estado->codigo !== EstadoPedido::ENTREGADO) {
            throw CalificacionNoPermitida::todaviaNo();
        }

        $conLaEntrega = Pedido::query()->whereKey($pedido->getKey())->conLaEntregaDeSuRepartidor()->sole();

        if (! $conLaEntrega->entregado_por_su_repartidor) {
            throw CalificacionNoPermitida::sinRepartidor();
        }

        try {
            // En su propia transacción: si el único por pedido y repartidor la rechaza, la conexión sigue sana.
            return DB::transaction(fn (): Calificacion => Calificacion::create([
                'id_pedidos' => $pedido->getKey(),
                'id_plazas' => $pedido->id_plazas,
                'id_usuarios' => $pedido->id_usuarios,
                'id_repartidores' => $pedido->id_repartidores,
                'estrellas' => $estrellas,
                'comentario' => $comentario,
            ]));
        } catch (UniqueConstraintViolationException) {
            throw CalificacionNoPermitida::repartidorYaCalificado();
        }
    }
}
