<?php

namespace App\Avisos;

use App\Autorizacion\Autorizacion;
use App\Repartidores\PedidoAsignado;

/**
 * Cuelga de PedidoAsignado y pone en cola un envío por cada teléfono del repartidor al que se le asignó el pedido
 * (repartidor-E14; avisos-E20; ADR-0008). Es el mismo servicio de avisos del usuario: Firebase Cloud Messaging directo.
 *
 * Que el repartidor reciba aviso de un pedido asignado es la lectura provisional de DD-054, la recomendación de Claude:
 * sin aviso, con la app cerrada, el pedido se queda esperando y el recorrido completo del A.4.3 se atora. La DD sigue
 * abierta. Sin credenciales de FCM, el envío queda en la bitácora, como los demás avisos (avisos-E02).
 *
 * Qué teléfonos lo reciben lo decide App\Autorizacion\Autorizacion::telefonosQueRecibenElAvisoDeAsignacion().
 */
final class AvisarAlRepartidor
{
    public function __construct(private readonly Autorizacion $autorizacion) {}

    public function handle(PedidoAsignado $evento): void
    {
        $asignacion = $evento->asignacion;

        $this->autorizacion->telefonosQueRecibenElAvisoDeAsignacion($asignacion)
            ->pluck('id_dispositivos')
            ->each(fn (int $telefono) => MandarAvisoDeAsignacion::dispatch($asignacion, $telefono));
    }
}
