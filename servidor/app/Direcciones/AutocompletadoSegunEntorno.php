<?php

namespace App\Direcciones;

/**
 * Elige el servicio de las sugerencias mientras se escribe (C-292; ADR-0009, adenda del 2026-12-14 sobre las sugerencias
 * al escribir):
 * - con GOOGLE_PLACES_ACTIVO y GOOGLE_PLACES_LLAVE, Google Places, en cualquier entorno;
 * - si no, Photon, con los datos de OpenStreetMap, mientras OPENSTREETMAP_ACTIVO no lo apague;
 * - sin ninguno, no hay servicio: la fuente es null y la app deja de pedir (direcciones-E23).
 */
final class AutocompletadoSegunEntorno implements Autocompletado
{
    public function __construct(
        private readonly AutocompletadoDeGoogle $google,
        private readonly AutocompletadoDePhoton $photon,
    ) {}

    public function fuente(): ?string
    {
        return $this->elegido()->fuente();
    }

    public function sugerencias(string $texto, string $sesion, ?Punto $cerca): array
    {
        return $this->elegido()->sugerencias($texto, $sesion, $cerca);
    }

    public function lugar(string $idLugar, string $sesion): ?DireccionDelServicio
    {
        return $this->elegido()->lugar($idLugar, $sesion);
    }

    private function elegido(): Autocompletado
    {
        $conGoogle = (bool) config('services.google_places.activo') && (string) config('services.google_places.llave') !== '';

        return $conGoogle ? $this->google : $this->photon;
    }
}
