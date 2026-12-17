<?php

namespace App\Models;

use App\Models\Concerns\TieneIdPublico;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un reembolso de un pago, por la pasarela de ese pago (openspec/changes/pago/design.md, "Tablas y migración";
 * vault/arquitectura/modelo-de-datos.md, "Dinero").
 *
 * Solo la escribe App\Cobro\ReembolsoDelCobro, por todo lo pagado: al cancelar su dueño el pedido a tiempo (C-259 y
 * C-289; pago-E16) y al rechazarlo la lavandería (pago-E25, lectura provisional de DD-103). El ajuste espera DD-012
 * (pago-E15). Toma la plaza de su pago, y la base rechaza otra con la llave compuesta (id_pagos, id_plazas) (modelo-E06).
 * No se borra nunca: el trigger impedir_cambio() lo impide.
 *
 * La API de la administración lo nombra por su id_publico. Si la pasarela no lo hace, la administración lo atiende
 * (porAtender()) y lo resuelve a mano con una nota: resuelto_en, id_usuarios y nota van juntas (pago-E27).
 */
class Reembolso extends Modelo
{
    use TieneIdPublico;

    public const PENDIENTE = 'pendiente';

    public const REEMBOLSADO = 'reembolsado';

    public const FALLIDO = 'fallido';

    /** Por qué la administración lo atiende: el pago fue en efectivo, que la pasarela no reembolsa (pago-E24). */
    public const POR_EFECTIVO = 'efectivo';

    /** Por qué la administración lo atiende: la pasarela no respondió, y sigue sin su referencia. */
    public const POR_SIN_RESPUESTA = 'sin_respuesta';

    /** Por qué la administración lo atiende: la pasarela lo rechazó. */
    public const POR_FALLIDO = 'fallido';

    protected $table = 'reembolsos';

    protected $primaryKey = 'id_reembolsos';

    protected $fillable = [
        'id_pagos',
        'id_plazas',
        'monto',
        'motivo',
        'id_pasarela_reembolso',
        'estado',
        'reembolsado_en',
    ];

    protected static function booted(): void
    {
        // Sin plaza, toma la de su pago.
        static::creating(function (Reembolso $reembolso): void {
            if ($reembolso->id_plazas === null && $reembolso->id_pagos !== null) {
                $reembolso->id_plazas = Pago::query()->whereKey($reembolso->id_pagos)->value('id_plazas');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'reembolsado_en' => 'immutable_datetime',
            'resuelto_en' => 'immutable_datetime',
        ];
    }

    /**
     * Los reembolsos que la administración tiene que atender, porque la pasarela no los hizo ni los está haciendo: los
     * pendientes sin referencia de la pasarela (el efectivo de OXXO, o la pasarela que no respondió) y los fallidos, sin
     * resolver todavía (pago-E24 y pago-E27; tarea 6.4).
     *
     * @param  Builder<Reembolso>  $consulta
     */
    public function scopePorAtender(Builder $consulta): void
    {
        $consulta->whereNull($consulta->qualifyColumn('resuelto_en'))
            ->where(fn (Builder $donde): Builder => $donde
                ->where($consulta->qualifyColumn('estado'), self::FALLIDO)
                ->orWhere(fn (Builder $pendiente): Builder => $pendiente
                    ->where($consulta->qualifyColumn('estado'), self::PENDIENTE)
                    ->whereNull($consulta->qualifyColumn('id_pasarela_reembolso'))));
    }

    /**
     * Si la administración lo tiene que atender (scopePorAtender()), por qué: efectivo, sin_respuesta o fallido; null si
     * no. Espera cargado su pago.
     */
    public function razonPorAtender(): ?string
    {
        return match (true) {
            $this->resuelto_en !== null => null,
            $this->estado === self::FALLIDO => self::POR_FALLIDO,
            $this->estado !== self::PENDIENTE || $this->id_pasarela_reembolso !== null => null,
            $this->pago->metodo === Pago::EFECTIVO => self::POR_EFECTIVO,
            default => self::POR_SIN_RESPUESTA,
        };
    }

    /**
     * @return BelongsTo<Pago, $this>
     */
    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'id_pagos');
    }

    /**
     * @return BelongsTo<Plaza, $this>
     */
    public function plaza(): BelongsTo
    {
        return $this->belongsTo(Plaza::class, 'id_plazas');
    }

    /**
     * La cuenta de la administración que lo resolvió a mano, si lo resolvió.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function resueltoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuarios');
    }
}
