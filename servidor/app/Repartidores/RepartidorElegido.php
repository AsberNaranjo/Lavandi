<?php

namespace App\Repartidores;

use App\Models\Repartidor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * El repartidor que eligió quien asigna, en el cuerpo de la petición: { "repartidor": "<id_publico>" }
 * (repartidor-E38 y E41). Se busca solo entre los que esa cuenta puede asignar a ese pedido
 * (App\Autorizacion\Autorizacion::repartidoresQueAsigna()): uno ajeno, de otra lavandería o de otra plaza, uno suspendido
 * o de baja, uno que no existe y un valor que no es ULID responden igual, 422 en "repartidor", sin decir cuál es el caso
 * y sin cambiar nada.
 *
 * La API y el panel lo usan después de encontrar el pedido, para que un pedido ajeno responda 404 antes que cualquier
 * error del cuerpo (ADR-0019, decisión 3).
 */
final class RepartidorElegido
{
    public const CAMPO = 'repartidor';

    public const SIN_REPARTIDOR = 'Elige un repartidor.';

    public const NO_SE_PUEDE = 'Ese repartidor no se puede asignar a este pedido. Elige otro de la lista.';

    /**
     * @param  Builder<Repartidor>  $candidatos  Los que la cuenta puede asignar al pedido.
     *
     * @throws ValidationException
     */
    public static function de(Request $peticion, Builder $candidatos): Repartidor
    {
        $valor = $peticion->input(self::CAMPO);

        if (! is_string($valor) || trim($valor) === '') {
            throw ValidationException::withMessages([self::CAMPO => self::SIN_REPARTIDOR]);
        }

        $repartidor = Str::isUlid(trim($valor))
            // HasUlids guarda el ULID en minúsculas.
            ? $candidatos->where('repartidores.id_publico', Str::lower(trim($valor)))->first()
            : null;

        return $repartidor ?? throw ValidationException::withMessages([self::CAMPO => self::NO_SE_PUEDE]);
    }
}
