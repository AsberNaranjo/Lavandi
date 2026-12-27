<?php

namespace App\Cobro;

/**
 * En qué va la orden de un cobro pendiente en la pasarela, sin nombrar al proveedor (C-192), para que la espera del pago
 * de la app diga lo que pasó cuando la persona vuelve del checkout (pago-E33; Pasarela::estadoDeLaOrden()).
 */
final class EstadoDeLaOrden
{
    /** La pasarela ya cobró la orden o la está cobrando, y su aviso todavía no llega: se sigue esperando. */
    public const PAGO_EN_CAMINO = 'pago_en_camino';

    /** La persona eligió pagar en efectivo y su ficha espera el pago en la tienda (pago-E12). */
    public const PAGO_EN_TIENDA = 'pago_en_tienda';

    /** La persona no completó el pago: el checkout sigue abierto, se cerró sin pagar o venció. */
    public const SIN_COMPLETAR = 'sin_completar';

    private function __construct() {}
}
