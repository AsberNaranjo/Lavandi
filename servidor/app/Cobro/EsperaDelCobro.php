<?php

namespace App\Cobro;

use App\Models\Pago;

/**
 * Qué decir mientras la app espera un cobro pendiente, cuando la persona vuelve del checkout (pago-E33): su pago va en
 * camino, su ficha de efectivo espera el pago en la tienda, o no completó el pago. Lo pregunta a la pasarela que cobra
 * en el entorno, la misma de la orden del cobro (Pasarela::estadoDeLaOrden()).
 *
 * Solo lee: no cambia el cobro, y solo el aviso auténtico de la pasarela lo da por pagado (pago-E07). Si el cobro no
 * está pendiente, no tiene orden o es de otra pasarela, o si la pasarela no responde, no hay nada que decir y responde
 * null: la app sigue esperando como antes.
 */
final class EsperaDelCobro
{
    public function __construct(private readonly Pasarelas $pasarelas) {}

    /**
     * Uno de los valores de App\Cobro\EstadoDeLaOrden, o null.
     */
    public function de(Pago $cobro): ?string
    {
        if ($cobro->estado !== Pago::PENDIENTE || $cobro->id_pasarela_orden === null) {
            return null;
        }

        try {
            $pasarela = $this->pasarelas->configurada();

            return $pasarela->codigo() === $cobro->pasarela ? $pasarela->estadoDeLaOrden($cobro->id_pasarela_orden) : null;
        } catch (PasarelaNoDisponible $falla) {
            report($falla);

            return null;
        }
    }
}
