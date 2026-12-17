<?php

namespace App\Pedidos;

use App\Models\LavanderiaServicio;
use App\Models\Prenda;
use App\Models\TipoServicio;
use App\Models\UnidadMedida;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lo que la persona dice que lleva en su pedido y cuántos kilos suma (C-298 y C-299, que revisan C-296): sus prendas
 * del catálogo, cuántas piezas de cada una, y los kilos aproximados de otras prendas que no están en él.
 *
 * - Las prendas son las del grupo del servicio: lavandería y planchaduría para el lavado estándar y el lavado con
 *   planchado, tintorería para el lavado en seco (C-299), activas en el catálogo.
 * - Las que se cobran por kilo suman su peso teórico por sus piezas; con los kilos de otras prendas dan los kilos del
 *   servicio, redondeados al centésimo, que se cobran con el precio por kilo de la lavandería. Las que se cobran por
 *   pieza llevan su precio de la libreta. El contrato cobra por kilo ("precios por kilo", NSV-2026-001-v8.pdf:16:ANEXO
 *   A, Sección A.3, Módulo A #5); cobrar por pieza lo que no tiene peso es el hueco que resolvió Arthur (C-299).
 * - Un servicio que no se cobra por kilo solo admite prendas por pieza.
 *
 * Solo valida y suma: no guarda nada. Lo guarda App\Pedidos\CreacionDePedido.
 */
final class PrendasDelPedido
{
    /** El grupo de prendas de cada tipo de servicio (C-299). */
    public const GRUPO_POR_SERVICIO = [
        TipoServicio::ESTANDAR => Prenda::LAVANDERIA,
        TipoServicio::PLANCHADO => Prenda::LAVANDERIA,
        TipoServicio::SECO => Prenda::TINTORERIA,
    ];

    /**
     * @param  list<array{prenda: Prenda, piezas: int}>  $lineas
     */
    private function __construct(
        public readonly array $lineas,
        public readonly ?string $kilos,
        public readonly ?string $kilosDeOtrasPrendas,
    ) {}

    /**
     * Las prendas y los kilos del resumen, ya validados en su forma (CrearPedidoRequest), contra el servicio que se
     * pidió.
     *
     * @param  list<array{prenda: string, piezas: int|string}>  $prendas  por el id_publico de cada prenda
     * @param  string|null  $kilosDeOtrasPrendas  en texto con dos decimales (KilosEstimados::normalizar())
     *
     * @throws ValidationException
     */
    public static function de(LavanderiaServicio $servicio, array $prendas, ?string $kilosDeOtrasPrendas): self
    {
        $grupo = self::GRUPO_POR_SERVICIO[$servicio->tipo->codigo] ?? null;
        $catalogo = Prenda::query()
            ->where('activo', true)
            ->whereIn('id_publico', array_map(fn (array $linea): string => Str::lower($linea['prenda']), $prendas))
            ->get()
            ->keyBy('id_publico');

        $lineas = [];
        $teoricos = BigDecimal::zero();

        foreach (array_values($prendas) as $indice => $linea) {
            $prenda = $catalogo->get(Str::lower($linea['prenda']));

            if ($prenda === null || $prenda->grupo !== $grupo) {
                throw ValidationException::withMessages([
                    "prendas.{$indice}.prenda" => 'Esa prenda no es de este servicio.',
                ]);
            }

            $piezas = (int) $linea['piezas'];
            $lineas[] = ['prenda' => $prenda, 'piezas' => $piezas];

            if ($prenda->forma_cobro === Prenda::POR_KILO) {
                $teoricos = $teoricos->plus(BigDecimal::of((string) $prenda->peso_kg)->multipliedBy($piezas));
            }
        }

        $total = $teoricos->plus($kilosDeOtrasPrendas ?? '0')->toScale(2, RoundingMode::HalfUp);
        $kilos = $total->isPositive() ? (string) $total : null;

        if ($kilos !== null && $servicio->unidad?->codigo !== UnidadMedida::KILO) {
            throw ValidationException::withMessages([
                'servicio' => 'Ese servicio no se cobra por kilo: agrega tus prendas por pieza.',
            ]);
        }

        return new self($lineas, $kilos, $kilosDeOtrasPrendas);
    }
}
