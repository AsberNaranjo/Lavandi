<?php

namespace App\Pedidos;

use Carbon\CarbonImmutable;

/**
 * Si su dueño puede cancelar el pedido ahora y hasta cuándo (estados-E28 y E29; C-259 y C-289): el límite es el inicio
 * de su ventana de recolección menos los minutos de config/pedidos.php, y si no se puede, por qué:
 *
 * - fuera_de_plazo: el pedido está en un estado que se cancela, pero ya pasó el límite. La app no ofrece cancelar y dice
 *   por qué, con el camino a soporte (estados-E32);
 * - estado: el pedido no está en un estado que se cancele: espera su pago, ya se recolectó o va más adelante, la
 *   lavandería lo rechazó o ya está cancelado (estados-E30).
 *
 * Lo calcula App\Pedidos\CancelacionDelPedido::plazo(). Es un instante: la hora de la plaza solo sirve para mostrarlo.
 */
final readonly class PlazoDeCancelacion
{
    public const FUERA_DE_PLAZO = 'fuera_de_plazo';

    public const ESTADO = 'estado';

    /**
     * @param  string|null  $motivo  null si se puede; FUERA_DE_PLAZO o ESTADO si no
     */
    public function __construct(
        public CarbonImmutable $limite,
        public ?string $motivo,
    ) {}

    public function sePuede(): bool
    {
        return $this->motivo === null;
    }
}
