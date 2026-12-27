<?php

namespace App\Pedidos;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * El monto mínimo de un pedido (config/pedidos.php, monto_minimo; confirmacion-E20): un pedido cuyo precio estimado
 * queda debajo no se crea, porque la pasarela no daría su checkout. El servidor lo valida al crear el pedido
 * (App\Pedidos\CreacionDePedido) y se lo da a la app en el perfil de la lavandería, para que lo diga antes de llegar al
 * resumen.
 *
 * Por omisión es el cobro mínimo de la pasarela en pesos mexicanos (grado E, SIN VERIFICAR; la cita está en
 * config/pedidos.php). No es un dato del negocio: el pedido mínimo de EL CLIENTE, si lo hay, entra en la misma
 * configuración (DD-012, DD-025). Decisión técnica de Claude, grado D (openspec/changes/resumen-y-confirmacion/design.md,
 * "El monto mínimo del pedido").
 */
final class MontoMinimo
{
    private function __construct(public readonly BigDecimal $monto) {}

    /**
     * El de la configuración, o null si no hay: vacío, no es un número, no es positivo o lleva más de dos decimales.
     * Sin mínimo, ningún pedido se rechaza por su monto.
     */
    public static function configurado(): ?self
    {
        $valor = config('pedidos.monto_minimo');

        if (! is_numeric($valor)) {
            return null;
        }

        try {
            $monto = BigDecimal::of(trim((string) $valor))->strippedOfTrailingZeros();
        } catch (MathException) {
            return null;
        }

        return $monto->isPositive() && $monto->getScale() <= 2 ? new self($monto->toScale(2)) : null;
    }

    /** Si un precio estimado, en texto con dos decimales, queda debajo del mínimo. */
    public function noAlcanza(string $precioEstimado): bool
    {
        return BigDecimal::of($precioEstimado)->isLessThan($this->monto);
    }

    /** "El pedido mínimo es de $10.00; agrega más prendas." */
    public function mensaje(): string
    {
        return "El pedido mínimo es de \${$this->monto}; agrega más prendas.";
    }

    /** Lo que recibe la app en el perfil de la lavandería: texto con dos decimales, como los precios. */
    public function paraLaApp(): string
    {
        return (string) $this->monto;
    }
}
