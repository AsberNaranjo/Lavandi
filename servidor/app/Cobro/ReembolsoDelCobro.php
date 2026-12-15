<?php

namespace App\Cobro;

use App\Models\Pago;
use App\Models\Reembolso;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * El reembolso de un cobro pagado, por la pasarela de ese cobro (pago-E16; C-259 y C-289): la única operación que
 * escribe en reembolsos. No sabe por qué se reembolsa: hoy la llama la cancelación del pedido a tiempo
 * (App\Pedidos\CancelacionDelPedido); el rechazo de la lavandería la llamará cuando DD-103 diga qué pasa con el pago
 * (pago-E25).
 *
 * Va en dos pasos, para que el reembolso nunca se pierda y nunca pase de lo pagado:
 *
 * 1. registrarTodoLoPagado(), dentro de la transacción de quien lo pide: con el cobro bloqueado, guarda un reembolso
 *    pendiente por lo pagado que todavía no se reembolsó. Los reembolsos fallidos no cuentan; los pendientes y los
 *    reembolsados sí, así que la suma nunca pasa del monto del cobro (design.md de pago, "reembolsos": la regla mira
 *    otras filas y no cabe en un CHECK).
 * 2. enviar(), ya confirmada esa transacción: se lo pide a la pasarela y guarda lo que respondió. Si la pasarela no
 *    responde, o no reembolsa ese medio de pago, como el efectivo en OXXO (pago-E24), el reembolso se queda pendiente,
 *    sin referencia, para la administración (pago-E24). Volver a enviarlo usa la misma llave de idempotencia: la pasarela
 *    no reembolsa dos veces.
 *
 * El cobro sigue pagado: se pagó, y lo que se devolvió está en reembolsos.
 */
final class ReembolsoDelCobro
{
    public function __construct(private readonly Pasarelas $pasarelas) {}

    /**
     * Registra, pendiente, el reembolso de todo lo pagado del cobro que todavía no se reembolsó, con su motivo. Va dentro
     * de la transacción de quien lo pide. Un cobro que no está pagado, o que ya se reembolsó entero, no lleva reembolso.
     */
    public function registrarTodoLoPagado(Pago $cobro, string $motivo): ?Reembolso
    {
        // Bloquea el cobro: dos reembolsos a la vez no pasan de lo pagado.
        $bloqueado = Pago::query()->whereKey($cobro->getKey())->lockForUpdate()->sole();

        if ($bloqueado->estado !== Pago::PAGADO) {
            return null;
        }

        $restante = $this->loQueFaltaDeReembolsar($bloqueado);

        if ($restante === null) {
            return null;
        }

        return $bloqueado->reembolsos()->create([
            'monto' => $restante,
            'motivo' => $motivo,
            'estado' => Reembolso::PENDIENTE,
        ]);
    }

    /**
     * Le pide a la pasarela del cobro el reembolso pendiente que todavía no tiene referencia, y guarda lo que respondió:
     * reembolsado, con reembolsado_en; pendiente, con su referencia, si la pasarela lo sigue procesando; o fallido. Si la
     * pasarela no responde o no reembolsa ese medio de pago, no cambia nada y lo deja en el registro. Uno que ya tiene
     * referencia, o que ya no está pendiente, no se vuelve a pedir.
     */
    public function enviar(Reembolso $reembolso): Reembolso
    {
        $reembolso->loadMissing('pago');

        if ($reembolso->estado !== Reembolso::PENDIENTE || $reembolso->id_pasarela_reembolso !== null) {
            return $reembolso;
        }

        try {
            $respuesta = $this->pasarelas->porCodigo($reembolso->pago->pasarela)->reembolsar($reembolso);
        } catch (ReembolsoNoAdmitido $razon) {
            Log::info('El reembolso se queda pendiente: la pasarela no reembolsa ese medio de pago.', [
                'reembolso' => $reembolso->getKey(),
                'razon' => $razon->getMessage(),
            ]);

            return $reembolso;
        } catch (PasarelaNoDisponible $razon) {
            Log::warning('El reembolso se queda pendiente: la pasarela no lo hizo.', [
                'reembolso' => $reembolso->getKey(),
                'razon' => $razon->getMessage(),
            ]);

            return $reembolso;
        }

        $reembolso->forceFill([
            'id_pasarela_reembolso' => $respuesta->id,
            'estado' => $respuesta->estado,
            // En UTC, como toda fecha que se guarda.
            'reembolsado_en' => $respuesta->yaSeHizo() ? CarbonImmutable::now()->utc() : null,
        ])->save();

        return $reembolso;
    }

    /**
     * Lo pagado del cobro menos lo ya reembolsado o pendiente de reembolsar, en pesos con dos decimales, o null si no
     * falta nada. La resta la hace la base, con decimales: el dinero nunca pasa por un flotante.
     */
    private function loQueFaltaDeReembolsar(Pago $cobro): ?string
    {
        $cuenta = DB::selectOne(
            'select restante::text as restante, restante > 0 as falta
               from (select (pagos.monto - coalesce((select sum(reembolsos.monto) from reembolsos
                                                      where reembolsos.id_pagos = pagos.id_pagos
                                                        and reembolsos.estado <> ?), 0))::numeric(12, 2) as restante
                       from pagos where pagos.id_pagos = ?) as cuenta',
            [Reembolso::FALLIDO, $cobro->getKey()],
        );

        return $cuenta !== null && $cuenta->falta ? $cuenta->restante : null;
    }
}
