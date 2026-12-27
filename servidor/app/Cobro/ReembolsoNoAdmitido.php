<?php

namespace App\Cobro;

use RuntimeException;

/**
 * La pasarela no puede reembolsar ese pago por su API: el de efectivo en OXXO, que Stripe no reembolsa ("OXXO payments
 * can't be refunded", docs.stripe.com/payments/oxxo, consultada el 2026-12-14, grado E, SIN VERIFICAR). No es una falla
 * que se arregle reintentando: el reembolso se queda pendiente, para que la administración lo devuelva por otro medio
 * (pago-E24). Cómo y quién lo devuelve espera su DD; la pantalla donde la administración lo ve es la tarea 6.4 de
 * openspec/changes/pago/tasks.md, sin hacer.
 */
final class ReembolsoNoAdmitido extends RuntimeException
{
    public function report(): void
    {
        //
    }
}
