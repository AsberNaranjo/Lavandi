<?php

namespace App\Cobro;

/**
 * Una tarjeta que la persona guardó en la pasarela, como la da su API, para mostrarla en "Métodos de pago" del perfil
 * (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #15; adenda del 2026-12-15 de ADR-0024, la de los métodos de
 * pago): su referencia en la pasarela, su marca, sus últimos cuatro dígitos y su vencimiento.
 *
 * Nunca el número completo ni el código de seguridad: la pasarela no los da, y la plataforma no guarda ni esto, porque
 * se lo pide a la pasarela cada vez (NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3).
 */
final readonly class TarjetaGuardada
{
    /**
     * @param  string  $id  la referencia de la tarjeta en la pasarela, con la que se quita
     * @param  string  $marca  como la nombra la pasarela, en minúsculas: visa, mastercard, amex…
     * @param  string  $ultimos4  los últimos cuatro dígitos
     * @param  int  $mesDeVencimiento  de 1 a 12
     * @param  int  $anioDeVencimiento  con sus cuatro cifras
     */
    public function __construct(
        public string $id,
        public string $marca,
        public string $ultimos4,
        public int $mesDeVencimiento,
        public int $anioDeVencimiento,
    ) {}
}
