<?php

namespace App\Direcciones;

use App\Autorizacion\Autorizacion;
use App\Models\Direccion;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Las direcciones "Usadas antes" de una cuenta: las que guardó o usó en un pedido y no son favoritas (C-297;
 * openspec/changes/direcciones/design.md, decisión 15; direcciones-E30).
 *
 * - Solo de la cuenta y sin las borradas: parte del componente de autorización, como toda lista de direcciones
 *   (direcciones-E14).
 * - Las favoritas no entran: tienen su lista (direcciones-E06 y E08).
 * - Las más recientes primero: por el último pedido que la usó o, si ninguno, por cuándo se guardó. Se lee de
 *   pedido_direcciones, sin columna nueva.
 * - La misma dirección guardada varias veces sale una vez, la más reciente: mismas señas y el punto a menos de unos
 *   11 m (cuatro decimales). Dos pines distintos en la misma colonia, sin calle, siguen siendo dos.
 * - Hasta el límite de config/direcciones.php.
 */
final class UsadasAntes
{
    /** El límite si config/direcciones.php no trae uno que sirva. */
    public const LIMITE_DE_OMISION = 10;

    /** El último momento en que la cuenta la usó: su último pedido o, si ninguno, cuando la guardó. */
    private const USADA_EN = 'greatest(direcciones.created_at, (
        select max(pedido_direcciones.created_at)
          from pedido_direcciones
         where pedido_direcciones.id_direcciones = direcciones.id_direcciones
    ))';

    /** Lo que hace que dos filas sean la misma dirección para la persona: lo que ve y el punto, a unos 11 m. */
    private const MISMA_DIRECCION = [
        'direcciones.calle',
        'direcciones.numero_exterior',
        'direcciones.numero_interior',
        'direcciones.colonia',
        'direcciones.codigo_postal',
        'direcciones.id_municipios',
        'direcciones.referencias',
        'round(ST_Y(direcciones.ubicacion::geometry)::numeric, 4)',
        'round(ST_X(direcciones.ubicacion::geometry)::numeric, 4)',
    ];

    public function __construct(private readonly Autorizacion $autorizacion) {}

    /**
     * Las "Usadas antes" de la cuenta, con su punto y su municipio, de la más reciente a la más vieja.
     *
     * @return Collection<int, Direccion>
     */
    public function de(Usuario $usuario): Collection
    {
        $misma = implode(', ', self::MISMA_DIRECCION);

        // DISTINCT ON se queda con la primera fila de cada dirección en el orden de la consulta: la más reciente.
        $unaPorDireccion = $this->autorizacion->direccionesVisibles($usuario)
            ->where('es_favorita', false)
            ->select('direcciones.*')
            ->selectRaw(self::USADA_EN.' as usada_en')
            ->distinct(array_map(fn (string $expresion) => DB::raw($expresion), self::MISMA_DIRECCION))
            ->orderByRaw("{$misma}, usada_en desc, direcciones.id_direcciones desc");

        return Direccion::query()
            ->fromSub($unaPorDireccion, 'direcciones')
            ->conCoordenadas()
            ->with('municipio.entidadFederativa')
            ->orderByDesc('usada_en')
            ->orderByDesc('id_direcciones')
            ->limit($this->limite())
            ->get();
    }

    private function limite(): int
    {
        $configurado = config('direcciones.usadas_antes.limite');
        $limite = filter_var($configurado, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($limite === false) {
            Log::warning('El límite de las direcciones usadas antes no es un entero de 1 en adelante; se usa el de omisión.', [
                'configurado' => $configurado,
                'de_omision' => self::LIMITE_DE_OMISION,
            ]);

            return self::LIMITE_DE_OMISION;
        }

        return $limite;
    }
}
