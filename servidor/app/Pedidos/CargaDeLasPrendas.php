<?php

namespace App\Pedidos;

use App\Models\Prenda;
use Illuminate\Support\Facades\DB;

/**
 * Carga el catálogo de prendas desde la libreta de EL CLIENTE, en CSV (C-298 y C-299; pedidos:cargar-prendas). La
 * libreta no se versiona: vive en notas-locales/ y cada entorno la carga, como el catálogo del territorio
 * (App\Direcciones\CargaDelCatalogo). Sus pesos y sus precios son grado C (C-287).
 *
 * El archivo trae, con su encabezado, las columnas hoja, categoria, variante, peso_kg, precio_libreta y precio_final;
 * las demás (tipo, revisar, nota) no se leen. Cada renglón es una prenda:
 *
 * - su grupo sale de la hoja: "Lavandería y planchaduría" o "Tintorería"; otra hoja detiene la carga;
 * - su nombre es la categoría y su variante, la variante, que puede ir vacía;
 * - con peso_kg, se cobra por kilo (C-298); sin él, por pieza, con precio_final si trae uno, y si no, precio_libreta
 *   (C-299);
 * - un renglón sin ningún precio no se carga hasta que EL CLIENTE lo responda (DD-147), aunque traiga peso; tampoco uno
 *   sin nombre.
 *
 * Es idempotente: cada prenda se busca por su grupo, su nombre y su variante, y se actualiza; las de los grupos de la
 * libreta que ya no vienen en ella quedan inactivas, para que ningún pedido nuevo las use, sin borrar las que ya usó un
 * pedido. Todo va en una transacción: un archivo que no sirve no cambia nada.
 */
final class CargaDeLasPrendas
{
    /** La hoja de la libreta y su grupo. */
    public const HOJAS = [
        'Lavandería y planchaduría' => Prenda::LAVANDERIA,
        'Tintorería' => Prenda::TINTORERIA,
    ];

    private const COLUMNAS = ['hoja', 'categoria', 'variante', 'peso_kg', 'precio_libreta', 'precio_final'];

    private const NUMERO = '/^\d+(\.\d+)?$/';

    /**
     * @return array{
     *     por_grupo: array<string, array{kilo: int, pieza: int}>,
     *     sin_precio: list<string>,
     *     sin_nombre: int,
     *     desactivadas: int
     * }
     *
     * @throws PrendasNoValidas
     */
    public function cargar(string $archivo): array
    {
        $renglones = $this->leer($archivo);
        $resumen = ['por_grupo' => [], 'sin_precio' => [], 'sin_nombre' => 0, 'desactivadas' => 0];
        $prendas = [];
        $grupos = [];

        foreach ($renglones as $linea => $renglon) {
            $grupo = self::HOJAS[$renglon['hoja']] ?? throw new PrendasNoValidas(
                "La línea {$linea} es de la hoja «{$renglon['hoja']}», que no es de la libreta: ".implode(' o ', array_keys(self::HOJAS)).'.',
            );
            $grupos[$grupo] = true;
            $nombre = $renglon['categoria'];
            $variante = $renglon['variante'];

            $peso = $this->numero($renglon['peso_kg'], 'peso_kg', $linea);
            $precio = $this->numero($renglon['precio_final'], 'precio_final', $linea)
                ?? $this->numero($renglon['precio_libreta'], 'precio_libreta', $linea);

            if ($precio === null) {
                $resumen['sin_precio'][] = trim("{$nombre} {$variante}");

                continue;
            }

            if ($nombre === '') {
                $resumen['sin_nombre']++;

                continue;
            }

            if ($peso !== null && preg_match('/\.\d{4,}$/', $peso) === 1) {
                throw new PrendasNoValidas("El peso de la línea {$linea} lleva más de tres decimales: {$peso}.");
            }

            $porKilo = $peso !== null;
            $prendas[] = [
                'grupo' => $grupo,
                'nombre' => $nombre,
                'variante' => $variante,
                'forma_cobro' => $porKilo ? Prenda::POR_KILO : Prenda::POR_PIEZA,
                'peso_kg' => $porKilo ? $peso : null,
                'precio_pieza' => $porKilo ? null : $precio,
                'orden' => $linea,
            ];
            $resumen['por_grupo'][$grupo] ??= [Prenda::POR_KILO => 0, Prenda::POR_PIEZA => 0];
            $resumen['por_grupo'][$grupo][$porKilo ? Prenda::POR_KILO : Prenda::POR_PIEZA]++;
        }

        $resumen['desactivadas'] = DB::transaction(function () use ($prendas, $grupos): int {
            $vigentes = [];

            foreach ($prendas as $datos) {
                $prenda = Prenda::query()->firstOrNew([
                    'grupo' => $datos['grupo'],
                    'nombre' => $datos['nombre'],
                    'variante' => $datos['variante'],
                ]);
                $prenda->fill([...$datos, 'activo' => true])->save();
                $vigentes[] = $prenda->getKey();
            }

            // Las de las hojas que trae el archivo y que ya no vienen en él.
            return Prenda::query()
                ->whereIn('grupo', array_keys($grupos))
                ->whereNotIn('id_prendas', $vigentes)
                ->where('activo', true)
                ->update(['activo' => false]);
        });

        return $resumen;
    }

    /**
     * Los renglones del archivo, por su número de línea, con las columnas que se leen, sin espacios de más.
     *
     * @return array<int, array<string, string>>
     *
     * @throws PrendasNoValidas
     */
    private function leer(string $archivo): array
    {
        $manejador = is_readable($archivo) ? fopen($archivo, 'r') : false;

        if ($manejador === false) {
            throw new PrendasNoValidas("No se puede leer el archivo {$archivo}.");
        }

        try {
            $encabezado = fgetcsv($manejador, escape: '');

            if (! is_array($encabezado)) {
                throw new PrendasNoValidas("El archivo {$archivo} está vacío.");
            }

            // Sin la marca de orden de bytes de UTF-8 que deja Excel.
            $encabezado = array_map(fn (?string $columna): string => trim(str_replace("\u{FEFF}", '', (string) $columna)), $encabezado);
            $faltan = array_diff(self::COLUMNAS, $encabezado);

            if ($faltan !== []) {
                throw new PrendasNoValidas('Al archivo le faltan las columnas '.implode(', ', $faltan).'.');
            }

            $renglones = [];
            $linea = 1;

            while (($valores = fgetcsv($manejador, escape: '')) !== false) {
                $linea++;

                if ($valores === [null]) {
                    continue;
                }

                $fila = array_combine($encabezado, array_pad(array_slice($valores, 0, count($encabezado)), count($encabezado), ''));
                $renglones[$linea] = array_map(fn (string $columna): string => trim((string) $fila[$columna]), array_combine(self::COLUMNAS, self::COLUMNAS));
            }

            return $renglones;
        } finally {
            fclose($manejador);
        }
    }

    /**
     * Un número positivo del archivo, como texto; null si la celda va vacía o en cero.
     *
     * @throws PrendasNoValidas
     */
    private function numero(string $valor, string $columna, int $linea): ?string
    {
        if ($valor === '') {
            return null;
        }

        if (preg_match(self::NUMERO, $valor) !== 1) {
            throw new PrendasNoValidas("La columna {$columna} de la línea {$linea} no es un número: «{$valor}».");
        }

        return (float) $valor > 0 ? $valor : null;
    }
}
