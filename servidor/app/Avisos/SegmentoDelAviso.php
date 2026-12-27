<?php

namespace App\Avisos;

use App\Models\AvisoMasivo;
use App\Models\Dispositivo;
use App\Models\Plaza;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Consulta;

/**
 * A quién le llega un aviso masivo: un papel, una plaza, las dos cosas o ninguna (NSV-2026-001-v8.pdf:19:ANEXO A,
 * Sección A.3, Módulo D #7, "Envío segmentado o global para promociones o mantenimiento"; administracion-E24).
 *
 * Lectura provisional de DD-113, recomendación de Claude; la DD sigue abierta: el segmento es papel × plaza.
 *
 * - El papel es el rol de la cuenta: usuario, socio lavandería o socio repartidor. Sin papel, los tres; y sin papel ni
 *   plaza, el aviso es global, como antes: todas las cuentas de la app, también la administración.
 * - La plaza de cada papel: la del usuario, la de alguna de sus direcciones guardadas, porque la persona no pertenece a
 *   una plaza y su domicilio sí (App\Models\Usuario); la del socio lavandería, la de su lavandería; la del repartidor,
 *   la de su alta. Las filas borradas no cuentan. La administración no es de ninguna plaza: un aviso con plaza no le
 *   llega.
 * - Se guarda en avisos_masivos: el papel en segmento, como {"papel": "usuario"}, y la plaza en id_plazas. Un segmento
 *   guardado que no tenga esa forma no se reconoce, y el aviso no sale a ningún teléfono.
 *
 * Quién puede recibir un aviso (una cuenta no bloqueada, un repartidor que no está suspendido ni de baja, un socio
 * lavandería con alguna lavandería que no lo está) lo decide App\Autorizacion\Autorizacion; aquí solo se acota a
 * quién va dirigido. Por actividad reciente, la tercera
 * recomendación de la brecha (BR-32), no entra: espera DD-113.
 */
final readonly class SegmentoDelAviso
{
    /** Los papeles a los que se dirige un aviso, por el código de su rol. */
    public const PAPELES = [Rol::USUARIO, Rol::LAVANDERIA, Rol::REPARTIDOR];

    /** Cómo se nombra cada papel en el panel, en la app y en la lista de avisos. */
    public const NOMBRES = [
        Rol::USUARIO => 'Usuarios',
        Rol::LAVANDERIA => 'Socios lavandería',
        Rol::REPARTIDOR => 'Socios repartidores',
    ];

    public const TODOS_LOS_PAPELES = 'Todas las cuentas';

    public const TODAS_LAS_PLAZAS = 'Todas las plazas';

    /**
     * @param  string|null  $papel  Uno de PAPELES; null, los tres.
     * @param  Plaza|null  $plaza  null, todas.
     */
    public function __construct(public ?string $papel = null, public ?Plaza $plaza = null) {}

    /**
     * El segmento guardado en el aviso; null si no se reconoce, y entonces el aviso no sale a ningún teléfono.
     */
    public static function delAviso(AvisoMasivo $aviso): ?self
    {
        $segmento = $aviso->segmento;

        if ($segmento === null) {
            return new self(null, $aviso->id_plazas === null ? null : $aviso->plaza);
        }

        if (! is_array($segmento) || array_keys($segmento) !== ['papel'] || ! in_array($segmento['papel'], self::PAPELES, true)) {
            return null;
        }

        return new self($segmento['papel'], $aviso->id_plazas === null ? null : $aviso->plaza);
    }

    /**
     * Las columnas del aviso que guardan el segmento.
     *
     * @return array{id_plazas: int|null, segmento: array{papel: string}|null}
     */
    public function columnas(): array
    {
        return [
            'id_plazas' => $this->plaza?->getKey(),
            'segmento' => $this->papel === null ? null : ['papel' => $this->papel],
        ];
    }

    public function esGlobal(): bool
    {
        return $this->papel === null && $this->plaza === null;
    }

    /**
     * "Usuarios · Durango", "Todas las cuentas · Todas las plazas".
     */
    public function descripcion(): string
    {
        $papel = $this->papel === null ? self::TODOS_LOS_PAPELES : self::NOMBRES[$this->papel];

        return $papel.' · '.($this->plaza?->nombre ?? self::TODAS_LAS_PLAZAS);
    }

    /**
     * Los teléfonos de la consulta que son de una cuenta del segmento. Un aviso global no acota nada.
     *
     * @param  Builder<Dispositivo>  $telefonos
     * @return Builder<Dispositivo>
     */
    public function acotar(Builder $telefonos): Builder
    {
        if ($this->esGlobal()) {
            return $telefonos;
        }

        $papeles = $this->papel === null ? self::PAPELES : [$this->papel];

        return $telefonos->whereHas('usuario', fn (Builder $cuenta) => $cuenta->where(function (Builder $deAlguno) use ($papeles): void {
            foreach ($papeles as $papel) {
                $deAlguno->orWhere(fn (Builder $deEste) => $this->delPapel($deEste, $papel));
            }
        }));
    }

    /**
     * Las cuentas del papel y, con plaza, de esa plaza.
     *
     * @param  Builder<Usuario>  $cuenta
     */
    private function delPapel(Builder $cuenta, string $papel): void
    {
        $cuenta->whereHas('roles', fn (Builder $rol) => $rol->where('codigo', $papel));

        if ($this->plaza === null) {
            return;
        }

        [$tabla, $sinBorrar] = match ($papel) {
            Rol::USUARIO => ['direcciones', 'direcciones.deleted_at'],
            Rol::LAVANDERIA => ['lavanderias', 'lavanderias.deleted_at'],
            Rol::REPARTIDOR => ['repartidores', 'repartidores.deleted_at'],
        };

        $cuenta->whereExists(fn (Consulta $deLaPlaza) => $deLaPlaza->selectRaw('1')
            ->from($tabla)
            ->whereColumn("{$tabla}.id_usuarios", 'usuarios.id_usuarios')
            ->where("{$tabla}.id_plazas", $this->plaza->getKey())
            ->whereNull($sinBorrar));
    }
}
