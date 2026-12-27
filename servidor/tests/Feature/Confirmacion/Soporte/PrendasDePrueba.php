<?php

namespace Tests\Feature\Confirmacion\Soporte;

use App\Models\Prenda;
use Illuminate\Support\Facades\Artisan;

/**
 * El catálogo de prendas de prueba, cargado por el camino real (pedidos:cargar-prendas) desde
 * tests/Fixtures/prendas/libreta-de-prueba.csv. Sus prendas, pesos y precios son inventados: la libreta de EL CLIENTE
 * no se versiona (C-298 y C-299).
 *
 *     lavandería  Prenda de prueba A · Normal   por kilo, 0.325 kg
 *     lavandería  Prenda de prueba A · Gruesa   por kilo, 0.600 kg
 *     lavandería  Prenda de prueba B            por kilo, 1.000 kg
 *     lavandería  Pieza de prueba C · Grande    por pieza, $95.00 (el precio final, sobre los $80.00 de la libreta)
 *     tintorería  Prenda de tintorería D        por pieza, $117.00
 *
 * Y tres renglones que no se cargan: dos sin precio (DD-147) y uno sin nombre.
 */
trait PrendasDePrueba
{
    protected static function libretaDePrueba(): string
    {
        return base_path('tests/Fixtures/prendas/libreta-de-prueba.csv');
    }

    protected function cargarPrendasDePrueba(): void
    {
        $this->assertSame(0, Artisan::call('pedidos:cargar-prendas', ['archivo' => self::libretaDePrueba()]));
    }

    protected function prenda(string $nombre, string $variante = ''): Prenda
    {
        return Prenda::query()->where('nombre', $nombre)->where('variante', $variante)->sole();
    }
}
