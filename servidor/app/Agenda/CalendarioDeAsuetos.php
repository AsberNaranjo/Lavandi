<?php

namespace App\Agenda;

use App\Models\ParametroPlaza;
use App\Models\Plaza;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Los días de asueto de una plaza (C-310; agenda-E18 y agenda-E19): los de su país, calculados para cualquier año, más
 * los que la plaza agrega, como la jornada electoral, cuya fecha fijan las leyes electorales y no se puede calcular.
 * Vive en la configuración de la plaza, en una clave de parametros_plaza con su vigencia, así que cambiarlo es cargar
 * una fila, sin código ni migraciones:
 *
 *     agenda_calendario_de_asuetos   {"pais": "MX", "agregados": [{"fecha": "2027-06-06", "nombre": "Jornada electoral"}]}
 *
 * "pais" es MX, el único que hay, o null para no usar el de ningún país. Una plaza sin esta clave vigente no tiene días
 * de asueto, y ese día la agenda ofrece sus ventanas de siempre.
 *
 * Solo entran los días de descanso obligatorio por ley. Los que cada negocio decide dar, como la Semana Santa, no
 * (vault/arquitectura/investigacion-dias-de-asueto.md).
 */
final readonly class CalendarioDeAsuetos
{
    /** Los países con su calendario en el código. */
    public const PAISES = ['MX'];

    /**
     * @param  array<string, string>  $agregados  La fecha AAAA-MM-DD y su nombre.
     */
    public function __construct(
        public ?string $pais,
        public array $agregados,
    ) {}

    public static function ninguno(): self
    {
        return new self(null, []);
    }

    /**
     * El calendario vigente de la plaza en ese instante; ninguno si no tiene uno vigente y válido. Si dos vigencias se
     * encimaran, rige la que empezó después, como en ParametrosDeAgenda.
     */
    public static function deLaPlaza(Plaza $plaza, CarbonImmutable $ahora): self
    {
        $ahora = $ahora->utc();

        $parametro = $plaza->parametros()
            ->where('clave', ParametrosDeAgenda::CALENDARIO_DE_ASUETOS)
            ->where('vigente_desde', '<=', $ahora)
            ->where(fn (Builder $vigencia) => $vigencia
                ->whereNull('vigente_hasta')
                ->orWhere('vigente_hasta', '>', $ahora))
            ->orderByDesc('vigente_desde')
            ->first();

        if (! $parametro instanceof ParametroPlaza || ! ParametrosDeAgenda::valorValido($parametro)) {
            return self::ninguno();
        }

        $agregados = [];

        foreach ($parametro->valor['agregados'] ?? [] as $dia) {
            $agregados[$dia['fecha']] = $dia['nombre'];
        }

        return new self($parametro->valor['pais'], $agregados);
    }

    /**
     * El nombre del asueto de esa fecha, o null si no es día de asueto en la plaza.
     *
     * @param  string  $fecha  AAAA-MM-DD.
     */
    public function nombre(string $fecha): ?string
    {
        return $this->agregados[$fecha] ?? $this->delPais()?->nombre($fecha);
    }

    /**
     * Los días de asueto desde $desde hasta antes de $hasta, en orden.
     *
     * @return array<string, string> La fecha AAAA-MM-DD y su nombre.
     */
    public function entre(string $desde, string $hasta): array
    {
        $dias = $this->delPais()?->entre($desde, $hasta) ?? [];

        foreach ($this->agregados as $fecha => $nombre) {
            if ($fecha >= $desde && $fecha < $hasta) {
                $dias[$fecha] = $nombre;
            }
        }

        ksort($dias);

        return $dias;
    }

    private function delPais(): ?DiasDeAsueto
    {
        return $this->pais === 'MX' ? new DiasDeAsueto : null;
    }
}
