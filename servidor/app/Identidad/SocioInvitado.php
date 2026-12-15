<?php

namespace App\Identidad;

use App\Models\Usuario;

/**
 * Lo que deja una invitación del socio lavandería (App\Identidad\InvitacionDeSocioLavanderia): su cuenta y si se creó
 * con esta invitación o ya existía y solo se le volvió a mandar el enlace.
 */
final class SocioInvitado
{
    public function __construct(
        public readonly Usuario $cuenta,
        public readonly bool $cuentaNueva,
    ) {}
}
