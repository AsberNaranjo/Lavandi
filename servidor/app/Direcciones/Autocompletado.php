<?php

namespace App\Direcciones;

use Illuminate\Container\Attributes\Bind;

/**
 * Las sugerencias de dirección mientras la persona escribe la calle, como en las apps de viajes y de mapas (C-292;
 * ADR-0009, adenda del 2026-12-14 sobre las sugerencias al escribir; openspec/changes/direcciones/specs/direcciones/
 * spec.md, direcciones-E21 a E23).
 *
 * Con Google Places encendido y su llave, Places Autocomplete (New) con su token de sesión
 * (App\Direcciones\AutocompletadoDeGoogle); si no, Photon, con los datos de OpenStreetMap
 * (App\Direcciones\AutocompletadoDePhoton). Nominatim no: su política prohíbe el autocompletado. Quién decide es
 * App\Direcciones\AutocompletadoSegunEntorno. Las pruebas lo sustituyen por uno simulado.
 */
#[Bind(AutocompletadoSegunEntorno::class)]
interface Autocompletado
{
    /**
     * De dónde salen las sugerencias en este entorno, para la atribución; null si no hay servicio: la app deja de pedir
     * (direcciones-E23).
     */
    public function fuente(): ?string;

    /**
     * Las sugerencias para lo que lleva escrito, solo en el territorio del contrato.
     *
     * @param  string  $sesion  El token de la sesión de esa dirección, un UUID v4 de la app.
     * @param  Punto|null  $cerca  Un punto para ordenar primero lo cercano, como la lavandería del pedido.
     * @return list<LugarSugerido>
     *
     * @throws GeocodificacionNoDisponible
     */
    public function sugerencias(string $texto, string $sesion, ?Punto $cerca): array;

    /**
     * El lugar elegido, con su punto, cuando la lista no lo trajo completo; null si el servicio ya no lo conoce.
     *
     * @throws GeocodificacionNoDisponible
     */
    public function lugar(string $idLugar, string $sesion): ?DireccionDelServicio;
}
