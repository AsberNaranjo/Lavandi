<?php

namespace App\Http\Resources;

use App\Comisiones\ComisionesDeLosPedidos;
use App\Finanzas\Pesos;
use App\Indicadores\Rango;

/**
 * Las comisiones del periodo como las da la API de la administración: en los ingresos (GET /api/administracion/ingresos;
 * administracion-app-E40) y en la pestaña Financiero de los indicadores (F-I10; administracion-app-E54). Las dos rutas
 * dan la misma forma y las mismas cifras, las de App\Comisiones\ComisionesDeLosPedidos, con cada monto además como lo
 * lee el panel (App\Finanzas\Pesos):
 *
 *     {
 *       "total": {                                    todo el rango
 *         "pedidos": 3,                               los pedidos pagados que causan comisión
 *         "lavado": "297.00", "lavado_texto": "$297.00",             lo cobrado del lavado, sin el envío
 *         "comisiones": "49.50", "comisiones_texto": "$49.50",       la comisión de la plataforma
 *         "neto": "247.50", "neto_texto": "$247.50"                  lo que les queda a las lavanderías
 *       },
 *       "lavanderias": [                              una por lavandería con pedidos, de la que más comisión dejó a la
 *         {                                           que menos; vacía sin pedidos
 *           "id_publico": "01jd8x6m3v2c9q4w5e7r8t0y1z",
 *           "lavanderia": "Lavandería de prueba", "plaza": "Plaza de prueba",
 *           "pedidos": 2, "lavado": "198.00", "lavado_texto": "$198.00", "comisiones": "39.60",
 *           "comisiones_texto": "$39.60", "neto": "158.40", "neto_texto": "$158.40"
 *         }
 *       ]
 *     }
 */
final class ComisionesDelPeriodo
{
    /** Los montos de cada fila, que llevan además su "_texto". */
    private const MONTOS = ['lavado', 'comisiones', 'neto'];

    /**
     * @return array{total: array<string, mixed>, lavanderias: list<array<string, mixed>>}
     */
    public static function delRango(Rango $rango): array
    {
        $comisiones = app(ComisionesDeLosPedidos::class);
        $lavanderias = [];

        foreach ($comisiones->porLavanderia($rango) as $idPublico => $fila) {
            $lavanderias[] = ['id_publico' => (string) $idPublico, ...self::conTextos($fila)];
        }

        return ['total' => self::conTextos($comisiones->delRango($rango)), 'lavanderias' => $lavanderias];
    }

    /**
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     */
    private static function conTextos(array $fila): array
    {
        $conTextos = [];

        foreach ($fila as $campo => $valor) {
            $conTextos[$campo] = $valor;

            if (in_array($campo, self::MONTOS, true)) {
                $conTextos["{$campo}_texto"] = Pesos::texto((string) $valor);
            }
        }

        return $conTextos;
    }
}
