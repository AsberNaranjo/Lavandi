<?php

namespace Tests\Feature\Confirmacion;

use App\Models\Prenda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Confirmacion\Soporte\PrendasDePrueba;
use Tests\TestCase;

/**
 * La carga del catálogo de prendas desde la libreta de EL CLIENTE, en CSV (C-298 y C-299; pedidos:cargar-prendas;
 * App\Pedidos\CargaDeLasPrendas). La libreta real no se versiona: estas pruebas usan una inventada,
 * tests/Fixtures/prendas/libreta-de-prueba.csv.
 *
 * Escenario: confirmacion-E18 · Spec: openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md · Tarea 3.5
 */
class CargaDeLasPrendasTest extends TestCase
{
    use PrendasDePrueba;
    use RefreshDatabase;

    #[TestDox('confirmacion-E18: la libreta se carga por hoja: con peso, por kilo; sin peso, por pieza con el precio final o, si no tiene, el de la libreta; sin ningún precio o sin nombre, no se carga')]
    public function test_confirmacion_e18_la_libreta_se_carga_con_su_forma_de_cobro(): void
    {
        $this->assertSame(0, Artisan::call('pedidos:cargar-prendas', ['archivo' => self::libretaDePrueba()]));
        $salida = Artisan::output();

        $this->assertSame(5, Prenda::count());
        $this->assertSame(
            [
                ['lavanderia', 'Prenda de prueba A', 'Normal', 'kilo', '0.325', null],
                ['lavanderia', 'Prenda de prueba A', 'Gruesa', 'kilo', '0.600', null],
                ['lavanderia', 'Prenda de prueba B', '', 'kilo', '1.000', null],
                ['lavanderia', 'Pieza de prueba C', 'Grande', 'pieza', null, '95.00'],
                ['tintoreria', 'Prenda de tintorería D', 'Normal', 'pieza', null, '117.00'],
            ],
            Prenda::query()->delCatalogo()->get()
                ->map(fn (Prenda $prenda): array => [
                    $prenda->grupo, $prenda->nombre, $prenda->variante, $prenda->forma_cobro, $prenda->peso_kg, $prenda->precio_pieza,
                ])->all(),
        );
        $this->assertStringContainsString('lavanderia: 3 por kilo y 1 por pieza.', $salida);
        $this->assertStringContainsString('tintoreria: 0 por kilo y 1 por pieza.', $salida);
        $this->assertStringContainsString('Sin precio, no se cargaron (DD-147): Prenda de prueba sin precio, Prenda de tintorería sin precio.', $salida);
        $this->assertStringContainsString('Sin nombre, no se cargaron: 1.', $salida);
    }

    #[TestDox('confirmacion-E18: cargar la libreta otra vez no duplica nada: actualiza el peso o el precio que cambió y deja inactivas las prendas que ya no vienen')]
    public function test_confirmacion_e18_la_carga_es_idempotente(): void
    {
        $this->cargarPrendasDePrueba();
        $antes = $this->prenda('Prenda de prueba B')->id_publico;

        $this->cargarPrendasDePrueba();
        $this->assertSame(5, Prenda::count());

        $cambiada = $this->libretaCon(fn (string $csv): string => str_replace(
            ["Prenda de prueba B,,1,15,,,\n", "Tintorería,precio por prenda,Prenda de tintorería D,Normal,,117,,,\n"],
            ["Prenda de prueba B,,1.2,15,,,\n", ''],
            $csv,
        ));
        $this->assertSame(0, Artisan::call('pedidos:cargar-prendas', ['archivo' => $cambiada]));

        $this->assertSame(5, Prenda::count());
        $b = $this->prenda('Prenda de prueba B');
        $this->assertSame($antes, $b->id_publico);
        $this->assertSame('1.200', $b->peso_kg);
        $this->assertFalse($this->prenda('Prenda de tintorería D', 'Normal')->activo);
        $this->assertStringContainsString('quedaron inactivas: 1.', Artisan::output());
    }

    #[TestDox('confirmacion-E18: la libreta con la marca de Excel al principio se lee igual')]
    public function test_confirmacion_e18_la_marca_de_excel_no_estorba(): void
    {
        $conMarca = $this->libretaCon(fn (string $csv): string => "\u{FEFF}".$csv);

        $this->assertSame(0, Artisan::call('pedidos:cargar-prendas', ['archivo' => $conMarca]));
        $this->assertSame(5, Prenda::count());
    }

    #[TestDox('confirmacion-E18: un archivo que no se lee, sin las columnas, con una hoja que no es de la libreta o con un número que no es número no carga nada y dice por qué')]
    public function test_confirmacion_e18_un_archivo_que_no_sirve_no_carga_nada(): void
    {
        $casos = [
            [base_path('tests/Fixtures/prendas/no-existe.csv'), 'No se puede leer el archivo'],
            [$this->libretaCon(fn (string $csv): string => str_replace('peso_kg,', 'peso,', $csv)), 'le faltan las columnas peso_kg'],
            [$this->libretaCon(fn (string $csv): string => $csv."Zapatería,por par,Botas,,,90,,,\n"), 'es de la hoja «Zapatería»'],
            [$this->libretaCon(fn (string $csv): string => str_replace('0.325', 'medio', $csv)), 'no es un número: «medio»'],
            [$this->libretaCon(fn (string $csv): string => str_replace('0.325', '0.3255', $csv)), 'más de tres decimales'],
        ];

        foreach ($casos as [$archivo, $motivo]) {
            $this->assertSame(1, Artisan::call('pedidos:cargar-prendas', ['archivo' => $archivo]), $motivo);
            $this->assertStringContainsString($motivo, Artisan::output());
        }

        $this->assertSame(0, Prenda::count());
    }

    /**
     * Una copia de la libreta de prueba con un cambio, en un archivo temporal.
     */
    private function libretaCon(callable $cambio): string
    {
        $archivo = tempnam(sys_get_temp_dir(), 'libreta').'.csv';
        file_put_contents($archivo, $cambio(str_replace("\r\n", "\n", (string) file_get_contents(self::libretaDePrueba()))));

        return $archivo;
    }
}
