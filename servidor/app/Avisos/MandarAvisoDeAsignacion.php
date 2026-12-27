<?php

namespace App\Avisos;

use App\Autorizacion\Autorizacion;
use App\Avisos\Fcm\CanalDeFcm;
use App\Avisos\Fcm\FcmNoDisponible;
use App\Avisos\Fcm\TokenRechazado;
use App\Models\PedidoAsignacion;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * El envío del aviso de un pedido asignado a un teléfono del repartidor, en cola, como el aviso del pedido al usuario
 * (MandarAvisoAlTelefono; repartidor-E14; avisos-E20):
 *
 * - Al correr, vuelve a preguntar a App\Autorizacion\Autorizacion si el teléfono todavía lo recibe: si la oferta ya se
 *   respondió o se retiró, si suspendieron al repartidor o si se cerró la sesión mientras el envío esperaba en la cola,
 *   no se manda nada.
 * - Si FCM dice que el token ya no sirve, el teléfono se borra y no se reintenta (avisos-E06).
 * - Un fallo de FCM, como la falta de credenciales, queda como advertencia en la bitácora, con el pedido y el teléfono
 *   por su llave, sin el token (avisos-E02). Si puede pasar solo, el envío vuelve a la cola con las esperas de
 *   avisos.esperas.
 */
final class MandarAvisoDeAsignacion implements ShouldQueue
{
    use Dispatchable;
    use EsperasDeReintento;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * @param  int  $telefono  La llave del teléfono en dispositivos.
     */
    public function __construct(
        public readonly PedidoAsignacion $asignacion,
        public readonly int $telefono,
    ) {}

    public function handle(Autorizacion $autorizacion, CanalDeFcm $canal): void
    {
        $telefono = $autorizacion->telefonosQueRecibenElAvisoDeAsignacion($this->asignacion)->find($this->telefono);

        if ($telefono === null) {
            return;
        }

        $pedido = $this->asignacion->pedido;

        try {
            $canal->mandar($telefono->token_fcm, MensajeDeAsignacion::armar($pedido));
        } catch (TokenRechazado $rechazo) {
            $telefono->delete();

            Log::info('Se borró un teléfono porque FCM rechazó su token.', [
                'pedido' => $pedido->id_publico,
                'asignacion' => $this->asignacion->getKey(),
                'telefono' => $telefono->getKey(),
                'codigo' => $rechazo->codigo,
            ]);
        } catch (FcmNoDisponible $falla) {
            Log::warning('El aviso del pedido asignado no salió por Firebase Cloud Messaging.', [
                'pedido' => $pedido->id_publico,
                'asignacion' => $this->asignacion->getKey(),
                'telefono' => $telefono->getKey(),
                'intento' => $this->attempts(),
                'reintentable' => $falla->reintentable,
                'motivo' => $falla->getMessage(),
            ]);

            if ($falla->reintentable) {
                $this->release($this->espera());
            }
        }
    }
}
