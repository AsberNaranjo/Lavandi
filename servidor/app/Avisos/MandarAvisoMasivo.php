<?php

namespace App\Avisos;

use App\Autorizacion\Autorizacion;
use App\Models\AvisoMasivo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * La salida de un aviso masivo, en cola: el panel guarda el aviso y no espera a Google (administracion-E23;
 * openspec/changes/administracion/design.md, "Risks / Trade-offs").
 *
 * Al correr, pregunta a App\Autorizacion\Autorizacion qué teléfonos reciben el aviso, con su segmento, guarda en
 * destinatarios y en cuentas a cuántos teléfonos y cuentas se manda, y pone en cola un envío por cada teléfono
 * (MandarAvisoMasivoAlTelefono), con sus propios reintentos. FCM HTTP v1 manda a un token por petición (adenda de
 * ADR-0008), así que un teléfono que falla no detiene a los demás.
 *
 * - Sale una sola vez (administracion-E27): guardar a cuántos sale es también apartar el aviso, en un solo update que
 *   solo toma un aviso que sigue en cola. Si el trabajo corre dos veces, por ejemplo porque la cola lo entregó otra vez,
 *   la segunda no encuentra el aviso en cola y no pone nada.
 * - Con límite: los envíos salen en tandas de avisos.masivo_por_minuto, cada tanda un minuto después de la anterior,
 *   para no mandar de golpe a todos los teléfonos.
 */
final class MandarAvisoMasivo implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly AvisoMasivo $aviso) {}

    public function handle(Autorizacion $autorizacion): void
    {
        $consulta = $autorizacion->telefonosQueRecibenElAvisoMasivo($this->aviso);
        $telefonos = (clone $consulta)->orderBy('id_dispositivos')->pluck('id_dispositivos');
        $cuentas = (clone $consulta)->distinct()->count('dispositivos.id_usuarios');

        $apartado = AvisoMasivo::query()
            ->whereKey($this->aviso->getKey())
            ->whereNull('destinatarios')
            ->update(['destinatarios' => $telefonos->count(), 'cuentas' => $cuentas, 'updated_at' => now()]);

        if ($apartado === 0) {
            Log::info('El aviso masivo ya había salido; no se manda otra vez.', ['aviso_masivo' => $this->aviso->getKey()]);

            return;
        }

        $this->aviso->forceFill(['destinatarios' => $telefonos->count(), 'cuentas' => $cuentas])->syncOriginal();
        $porMinuto = max(1, (int) config('avisos.masivo_por_minuto'));

        $telefonos->values()->each(fn (int $telefono, int $orden) => MandarAvisoMasivoAlTelefono::dispatch($this->aviso, $telefono)
            ->delay(intdiv($orden, $porMinuto) * 60));
    }
}
