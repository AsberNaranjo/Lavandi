<?php

namespace App\Cobro;

use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * El reembolso de un cobro pagado, por la pasarela de ese cobro (pago-E16; C-259 y C-289): la única operación que
 * escribe en reembolsos. No sabe por qué se reembolsa: la llaman la cancelación del pedido a tiempo
 * (App\Pedidos\CancelacionDelPedido) y el rechazo de la lavandería (App\Pedidos\CambioDeEstado::rechazar(), pago-E25,
 * lectura provisional de DD-103).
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
 * Es idempotente de punta a punta (auditoria-ub-mode-2026-12-09.md, hallazgo I11; pago-E26):
 * - un reembolso que ya tiene referencia, o que ya no está pendiente, no se vuelve a pedir;
 * - lo que respondió la pasarela se guarda solo si el reembolso sigue pendiente y sin referencia: si el aviso del
 *   reembolso llegó antes y ya lo puso al día, la respuesta no lo pisa;
 * - el aviso de la pasarela (aplicarAviso(); refund.updated en Stripe) encuentra el reembolso por su referencia o, si la
 *   respuesta se perdió, por la llave que la plataforma guardó en su metadata, y lo pone al día sin regresarlo;
 * - la base no deja la misma referencia en dos reembolsos (único parcial en id_pasarela_reembolso).
 *
 * Lo que la pasarela no hace lo atiende la administración (Reembolso::porAtender(); tarea 6.4): reintentar uno que se
 * quedó sin respuesta, o resolverlo a mano con una nota cuando el dinero se devolvió por otro medio (pago-E27; DD-148).
 *
 * El cobro sigue pagado: se pagó, y lo que se devolvió está en reembolsos.
 */
final class ReembolsoDelCobro
{
    public function __construct(private readonly Pasarelas $pasarelas) {}

    /**
     * Registra, pendiente, el reembolso de todo lo pagado del cobro del pedido que todavía no se reembolsó, con su motivo.
     * Va dentro de la transacción de quien lo pide. Un pedido sin cobro, o con el cobro sin pagar o ya reembolsado
     * entero, no lleva reembolso. Un pedido confirmado siempre tiene su cobro pagado (pago-E19).
     */
    public function registrarTodoLoPagadoDelPedido(Pedido $pedido, string $motivo): ?Reembolso
    {
        $cobro = $pedido->cobro()->first();

        return $cobro instanceof Pago ? $this->registrarTodoLoPagado($cobro, $motivo) : null;
    }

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
     * referencia, o que ya no está pendiente, no se vuelve a pedir. Devuelve el reembolso como quedó.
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

        // Solo si sigue pendiente y sin referencia: si el aviso de la pasarela llegó antes, lo suyo se queda.
        Reembolso::query()
            ->whereKey($reembolso->getKey())
            ->where('estado', Reembolso::PENDIENTE)
            ->whereNull('id_pasarela_reembolso')
            ->update([
                'id_pasarela_reembolso' => $respuesta->id,
                'estado' => $respuesta->estado,
                // En UTC, como toda fecha que se guarda.
                'reembolsado_en' => $respuesta->yaSeHizo() ? CarbonImmutable::now()->utc() : null,
            ]);

        return $reembolso->refresh();
    }

    /**
     * La administración vuelve a pedirle a la pasarela un reembolso que se quedó sin respuesta (razón sin_respuesta), con
     * la misma llave de idempotencia: si la pasarela ya lo había hecho, devuelve el mismo (pago-E26).
     *
     * @throws ReembolsoYaAtendido si el reembolso no se quedó sin respuesta: ya se hizo, falló, es efectivo o ya se
     *                             resolvió
     */
    public function reintentar(Reembolso $reembolso): Reembolso
    {
        $reembolso->loadMissing('pago');

        if ($reembolso->razonPorAtender() !== Reembolso::POR_SIN_RESPUESTA) {
            throw new ReembolsoYaAtendido('Este reembolso no se puede reintentar en la pasarela.');
        }

        return $this->enviar($reembolso);
    }

    /**
     * La administración da por resuelto un reembolso que tenía que atender: devolvió el dinero por otro medio, como la
     * transferencia del efectivo de OXXO (DD-148), y dice cómo en la nota. Queda reembolsado, con su hora, la cuenta y la
     * nota (pago-E27). Con el reembolso bloqueado: dos resoluciones a la vez no se pisan.
     *
     * @throws ReembolsoYaAtendido si ya no está por atender: la pasarela lo hizo o lo está haciendo, o ya se resolvió
     */
    public function resolver(Reembolso $reembolso, Usuario $cuenta, string $nota): Reembolso
    {
        return DB::transaction(function () use ($reembolso, $cuenta, $nota): Reembolso {
            $bloqueado = Reembolso::query()->whereKey($reembolso->getKey())->lockForUpdate()->with('pago')->sole();

            if ($bloqueado->razonPorAtender() === null) {
                throw new ReembolsoYaAtendido('Este reembolso ya no está por atender.');
            }

            // En UTC, como toda fecha que se guarda; la misma para la resolución y el reembolso.
            $ahora = CarbonImmutable::now()->utc();

            $bloqueado->forceFill([
                'estado' => Reembolso::REEMBOLSADO,
                'reembolsado_en' => $ahora,
                'resuelto_en' => $ahora,
                'id_usuarios' => $cuenta->getKey(),
                'nota' => $nota,
            ])->save();

            return $bloqueado;
        });
    }

    /**
     * Lo que el aviso de un reembolso de la pasarela (EventoPasarela::REEMBOLSO) le hace al reembolso de la plataforma.
     * Corre dentro de la transacción en que App\Cobro\RecepcionDeAvisos procesa el aviso, una sola vez por aviso.
     *
     * El reembolso se busca, bloqueado, por su referencia en esa pasarela o, si la respuesta a la petición se perdió y
     * todavía no la tiene, por la llave que guardó en la metadata, con su cobro. Se pone al día solo hacia adelante: un
     * pendiente pasa a lo que diga el aviso; uno reembolsado solo pasa a fallido, porque la pasarela puede fallar un
     * reembolso que ya dio por hecho; uno fallido no cambia. Un aviso viejo, que llega después de otro más nuevo, no lo
     * regresa.
     *
     * @return string|null la nota del aviso, o null si no hay nada que anotar
     */
    public function aplicarAviso(Pasarela $pasarela, AvisoDePasarela $aviso): ?string
    {
        $respuesta = $aviso->reembolso;

        if ($respuesta === null) {
            return null;
        }

        $reembolso = $this->reembolsoDelAviso($pasarela, $aviso, $respuesta);

        if ($reembolso === null) {
            return 'No hay un reembolso con esa referencia.';
        }

        if ($reembolso->id_pasarela_reembolso !== null && $reembolso->id_pasarela_reembolso !== $respuesta->id) {
            return "El reembolso ya tiene la referencia {$reembolso->id_pasarela_reembolso}: el de {$respuesta->id} es otro de la pasarela; revisar una posible devolución doble.";
        }

        $notas = [
            $aviso->monto === null || $aviso->monto === (string) $reembolso->monto ? null : "El monto del aviso ({$aviso->monto}) no cuadra con el del reembolso ({$reembolso->monto}).",
            $reembolso->resuelto_en !== null && $respuesta->yaSeHizo() ? 'El reembolso ya estaba resuelto a mano: la pasarela también lo hizo; revisar una posible devolución doble.' : null,
        ];

        $estado = $reembolso->resuelto_en === null ? self::estadoSiguiente($reembolso->estado, $respuesta->estado) : $reembolso->estado;

        $reembolso->forceFill([
            'id_pasarela_reembolso' => $respuesta->id,
            'estado' => $estado,
            'reembolsado_en' => $estado === Reembolso::REEMBOLSADO ? ($reembolso->reembolsado_en ?? CarbonImmutable::now()->utc()) : null,
        ])->save();

        $nota = implode(' ', array_filter($notas));

        return $nota === '' ? null : $nota;
    }

    /**
     * El reembolso del aviso, bloqueado: el de esa referencia en esa pasarela o, si ninguno la tiene, el de la llave de su
     * metadata, si es de un cobro de esa pasarela con el id_publico que trae el aviso y todavía no tiene referencia.
     */
    private function reembolsoDelAviso(Pasarela $pasarela, AvisoDePasarela $aviso, ReembolsoDePasarela $respuesta): ?Reembolso
    {
        $deLaPasarela = fn () => Reembolso::query()
            ->whereHas('pago', fn ($pago) => $pago->where('pasarela', $pasarela->codigo()))
            ->lockForUpdate();

        $porReferencia = $deLaPasarela()->where('id_pasarela_reembolso', $respuesta->id)->first();

        if ($porReferencia !== null || $aviso->idReembolso === null || $aviso->idPago === null || ! ctype_digit($aviso->idReembolso)) {
            return $porReferencia;
        }

        return $deLaPasarela()
            ->whereKey((int) $aviso->idReembolso)
            ->whereHas('pago', fn ($pago) => $pago->where('id_publico', strtolower($aviso->idPago)))
            ->first();
    }

    /**
     * El estado al que pasa un reembolso con lo que dice el aviso: solo hacia adelante.
     */
    private static function estadoSiguiente(string $actual, string $delAviso): string
    {
        return match ($actual) {
            Reembolso::PENDIENTE => $delAviso,
            Reembolso::REEMBOLSADO => $delAviso === Reembolso::FALLIDO ? Reembolso::FALLIDO : Reembolso::REEMBOLSADO,
            default => $actual,
        };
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
