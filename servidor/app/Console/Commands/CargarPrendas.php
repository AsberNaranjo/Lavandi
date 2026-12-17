<?php

namespace App\Console\Commands;

use App\Pedidos\CargaDeLasPrendas;
use App\Pedidos\PrendasNoValidas;
use Illuminate\Console\Command;

/**
 * Carga el catálogo de prendas desde la libreta de EL CLIENTE, en CSV (C-298 y C-299; App\Pedidos\CargaDeLasPrendas).
 *
 *     php artisan pedidos:cargar-prendas <la libreta en CSV, en notas-locales/PRECIOS/>
 *
 * Cargar la libreta es cargar datos, no migrar, como direcciones:cargar-catalogo. El archivo no se versiona: vive en
 * notas-locales/, y se vuelve a cargar cuando EL CLIENTE cambia un peso o un precio. Cargarlo otra vez no duplica nada.
 */
class CargarPrendas extends Command
{
    protected $signature = 'pedidos:cargar-prendas
        {archivo : La libreta de precios de EL CLIENTE, en CSV}';

    protected $description = 'Carga el catálogo de prendas, con su peso o su precio por pieza, desde la libreta de precios';

    public function handle(CargaDeLasPrendas $carga): int
    {
        try {
            $resumen = $carga->cargar((string) $this->argument('archivo'));
        } catch (PrendasNoValidas $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        foreach ($resumen['por_grupo'] as $grupo => $cuantas) {
            $this->info(sprintf('%s: %d por kilo y %d por pieza.', $grupo, $cuantas['kilo'], $cuantas['pieza']));
        }

        if ($resumen['sin_precio'] !== []) {
            $this->warn('Sin precio, no se cargaron (DD-147): '.implode(', ', $resumen['sin_precio']).'.');
        }

        if ($resumen['sin_nombre'] > 0) {
            $this->warn("Sin nombre, no se cargaron: {$resumen['sin_nombre']}.");
        }

        if ($resumen['desactivadas'] > 0) {
            $this->line("Ya no vienen en la libreta y quedaron inactivas: {$resumen['desactivadas']}.");
        }

        return self::SUCCESS;
    }
}
