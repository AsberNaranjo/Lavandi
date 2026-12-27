<?php

namespace App\Pedidos;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * Los kilos que la persona calcula que lleva al pedir: el mínimo, el máximo y el paso con que los elige
 * (config/pedidos.php, kilos; C-296). Con ellos el servidor valida los kilos del resumen al crear el pedido, y se los da
 * a la app en el perfil de la lavandería para que su selector use los mismos (confirmacion-E16 y E17).
 *
 * Los tres salen del entorno. Sus valores por omisión son provisionales, límites técnicos, no datos del negocio: el
 * pedido mínimo, si lo hay, lo fija EL CLIENTE (DD-012, DD-025).
 */
final class KilosEstimados
{
    private function __construct(
        public readonly BigDecimal $minimo,
        public readonly BigDecimal $maximo,
        public readonly BigDecimal $paso,
    ) {}

    /**
     * Los de la configuración, o null si no sirven: alguno no es un número positivo con hasta dos decimales, el mínimo
     * pasa del máximo, o el mínimo o el máximo no caen en el paso (con ellos, el selector no llegaría a sus extremos).
     */
    public static function configurados(): ?self
    {
        $minimo = self::leer('minimo');
        $maximo = self::leer('maximo');
        $paso = self::leer('paso');

        if ($minimo === null || $maximo === null || $paso === null || $minimo->isGreaterThan($maximo)) {
            return null;
        }

        if (! $minimo->remainder($paso)->isZero() || ! $maximo->remainder($paso)->isZero()) {
            return null;
        }

        return new self($minimo, $maximo, $paso);
    }

    /**
     * Las reglas de los kilos del resumen: un número positivo, con hasta dos decimales, entre el mínimo y el máximo, y
     * en el paso.
     *
     * @return list<string>
     */
    public function reglas(): array
    {
        return [
            // Solo el primer error: un texto que no es número no lleva además el del rango.
            'bail',
            // Los de otras prendas (C-298): sin prendas del catálogo, son obligatorios.
            'nullable',
            'required_without:prendas',
            'numeric',
            'decimal:0,2',
            'min:'.$this->minimo,
            'max:'.$this->maximo,
            'multiple_of:'.$this->paso,
        ];
    }

    /**
     * Los mensajes de cada regla, en palabras llanas y con los límites de la configuración.
     *
     * @return array<string, string>
     */
    public function mensajes(): array
    {
        $rango = sprintf('Los kilos van de %s a %s.', self::enTexto($this->minimo), self::enTexto($this->maximo));

        return [
            'kilos.required_without' => 'Agrega tus prendas o los kilos aproximados de otras prendas.',
            'kilos.numeric' => 'Los kilos van en número.',
            'kilos.decimal' => 'Los kilos van con hasta dos decimales.',
            'kilos.min' => $rango,
            'kilos.max' => $rango,
            'kilos.multiple_of' => sprintf('Los kilos van de %s en %s.', self::enTexto($this->paso), self::enTexto($this->paso)),
        ];
    }

    /**
     * Lo que recibe la app en el perfil de la lavandería: texto con dos decimales, como las cantidades del pedido.
     *
     * @return array{minimo: string, maximo: string, paso: string}
     */
    public function paraLaApp(): array
    {
        return [
            'minimo' => (string) $this->minimo->toScale(2),
            'maximo' => (string) $this->maximo->toScale(2),
            'paso' => (string) $this->paso->toScale(2),
        ];
    }

    /**
     * Los kilos validados como texto, para guardarlos en pedido_servicios.cantidad_estimada sin pasar por un flotante.
     */
    public static function normalizar(mixed $kilos): string
    {
        return (string) BigDecimal::of(is_string($kilos) ? trim($kilos) : (string) $kilos)->toScale(2);
    }

    private static function leer(string $clave): ?BigDecimal
    {
        $valor = config("pedidos.kilos.{$clave}");

        if (! is_numeric($valor)) {
            return null;
        }

        try {
            $numero = BigDecimal::of(trim((string) $valor))->strippedOfTrailingZeros();
        } catch (MathException) {
            return null;
        }

        return $numero->isPositive() && $numero->getScale() <= 2 ? $numero : null;
    }

    /** "1", "0.5", "2.25": sin ceros de más. */
    private static function enTexto(BigDecimal $numero): string
    {
        return (string) $numero->strippedOfTrailingZeros();
    }
}
