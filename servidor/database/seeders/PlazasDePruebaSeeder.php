<?php

namespace Database\Seeders;

use App\Agenda\ParametrosDeAgenda;
use App\Models\Plaza;
use App\Plazas\AperturaDePlaza;
use App\Repartidores\TarifaPorEntrega;
use Illuminate\Database\Seeder;

/**
 * Las plazas de prueba: ficticias, con nombres que lo dicen, y cargadas igual que una plaza real, con
 * App\Plazas\AperturaDePlaza, la carga del comando plazas:cargar (openspec/changes/plazas-y-zonas/design.md,
 * decisión 6). Sus archivos están en database/datos/plazas-de-prueba/.
 *
 * Las de número tienen sus zonas en cuadrados del océano Pacífico, lejos de cualquier domicilio. La Plaza de prueba
 * Durango está en tierra, para probar la app desde un teléfono (plazas-E16; DD-134, punto 7). Su zona era un cuadro de
 * unos 6 por 6 km sobre el centro y dejaba fuera colonias de la ciudad, como San José; desde C-293 es un rectángulo de
 * unos 23 por 18 km que envuelve la ciudad de Durango, de la caja del límite de la localidad en OpenStreetMap
 * (consultado el 2026-12-14). Conserva su nombre, "Zona de prueba Durango Centro", para que volver a sembrar actualice
 * la misma zona: con otro nombre, la carga la compararía con la anterior, ya guardada, y la rechazaría por encimada
 * (plazas-E12). La Plaza de prueba La Laguna también está en tierra, con una zona rectangular de unos 43 por 23 km que
 * envuelve las manchas urbanas de Torreón y Matamoros, en Coahuila, y de Gómez Palacio y Lerdo, en Durango, para probar
 * desde ahí (C-293); su zona horaria es America/Monterrey, la de la base IANA para Durango y Coahuila (grado E,
 * zone1970.tab de github.com/eggert/tz, consultado el 2026-12-14, SIN VERIFICAR). Ninguna es el territorio inicial, que
 * espera DD-093 y DD-094, ni cuenta para plazas-E10.
 *
 * Cada una lleva la agenda de prueba (AGENDA), para que la app pida ventanas (agenda-de-recoleccion, tarea 1.2), y la
 * tarifa por entrega de prueba del repartidor (TARIFA_POR_ENTREGA; repartidor-E26).
 *
 * Solo se siembran en local y en prueba, nunca en producción (ADR-0012), aunque alguien fuerce el sembrado. Sembrar
 * dos veces no las duplica.
 */
class PlazasDePruebaSeeder extends Seeder
{
    /**
     * La agenda de prueba: 2 horas de anticipación y 3 días hacia adelante, los valores de prueba de agenda-E12. No son
     * los de producción, que fija EL CLIENTE (DD-099).
     */
    private const AGENDA = [
        ParametrosDeAgenda::ANTICIPACION_MINIMA => ['minutos' => 120],
        ParametrosDeAgenda::DIAS_HACIA_ADELANTE => ['dias' => 3],
        // El calendario de asuetos de México, sin días agregados (agenda-E18).
        ParametrosDeAgenda::CALENDARIO_DE_ASUETOS => ['pais' => 'MX', 'agregados' => []],
    ];

    /**
     * La tarifa por entrega de prueba del repartidor (repartidor-E26; App\Repartidores\TarifaPorEntrega), para ver el
     * monto en su historial y el ingreso en sus estadísticas. Es de prueba: la de producción la fija EL CLIENTE
     * (DD-019, abierta; C-318).
     */
    private const TARIFA_POR_ENTREGA = ['pesos' => '35.00'];

    /** Desde cuándo rige la agenda de prueba; fijo, para que sembrar dos veces no la duplique. */
    private const VIGENTE_DESDE = '2026-01-01 00:00:00+00';

    public function run(AperturaDePlaza $apertura): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Las plazas de prueba no se siembran en producción (ADR-0012).');

            return;
        }

        foreach (glob(database_path('datos/plazas-de-prueba/*.geojson')) ?: [] as $archivo) {
            $this->sembrarAgenda($apertura->cargarArchivo($archivo));
        }
    }

    private function sembrarAgenda(Plaza $plaza): void
    {
        foreach ([...self::AGENDA, TarifaPorEntrega::CLAVE => self::TARIFA_POR_ENTREGA] as $clave => $valor) {
            $plaza->parametros()->firstOrCreate(
                ['clave' => $clave, 'vigente_desde' => self::VIGENTE_DESDE],
                ['valor' => $valor],
            );
        }
    }
}
