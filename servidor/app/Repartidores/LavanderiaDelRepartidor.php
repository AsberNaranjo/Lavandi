<?php

namespace App\Repartidores;

use App\Models\Lavanderia;
use App\Models\Repartidor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * La administración liga a un repartidor con la lavandería con la que trabaja, o lo desliga (C-260: la lavandería asigna
 * sus pedidos a sus repartidores directos; repartidor-E41; NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #2,
 * "edición" de los repartidores). Ligado, esa lavandería le asigna sus pedidos; sin lavandería, solo la administración se
 * los asigna. Lo usa la acción "Lavandería" del panel.
 *
 * Solo una lavandería de su misma plaza, y solo a un repartidor que ya tiene plaza: la base lo exige también, con la
 * llave compuesta y el CHECK de la migración 2026_12_15_100000. Ligarlo o desligarlo no toca sus pedidos en curso: quien
 * asigna los reasigna si hace falta (repartidor-E40).
 */
final class LavanderiaDelRepartidor
{
    public const CAMPO = 'lavanderia';

    public const SIN_PLAZA = 'El repartidor todavía no tiene plaza: dalo de alta primero.';

    public const DE_OTRA_PLAZA = 'Elige una lavandería de la plaza del repartidor.';

    /**
     * Las lavanderías con las que se puede ligar: las de su plaza, sin las borradas. Ninguna si no tiene plaza.
     *
     * @return Builder<Lavanderia>
     */
    public function lavanderiasPara(Repartidor $repartidor): Builder
    {
        $consulta = Lavanderia::query();

        return $repartidor->id_plazas === null
            ? $consulta->whereRaw('false')
            : $consulta->where('lavanderias.id_plazas', $repartidor->id_plazas);
    }

    /**
     * @param  Lavanderia|null  $lavanderia  Con null, el repartidor queda sin lavandería.
     *
     * @throws ValidationException
     */
    public function ligar(Repartidor $repartidor, ?Lavanderia $lavanderia): void
    {
        if ($lavanderia !== null && $repartidor->id_plazas === null) {
            throw ValidationException::withMessages([self::CAMPO => self::SIN_PLAZA]);
        }

        if ($lavanderia !== null && ! $this->lavanderiasPara($repartidor)->whereKey($lavanderia->getKey())->exists()) {
            throw ValidationException::withMessages([self::CAMPO => self::DE_OTRA_PLAZA]);
        }

        $repartidor->forceFill(['id_lavanderias' => $lavanderia?->getKey()])->save();
    }
}
