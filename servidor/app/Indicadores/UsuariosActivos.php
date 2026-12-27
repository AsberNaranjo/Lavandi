<?php

namespace App\Indicadores;

use App\Models\Rol;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as Consulta;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * El indicador de usuarios activos por día, semana y mes (NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5, categoría
 * Usuarios; indicadores-E06): cuántas personas distintas usaron la aplicación en cada periodo, como lo define el
 * glosario del contrato (NSV-2026-001-v8.pdf:46:ANEXO D, Sección D.5). Una persona que la usó varios días cuenta una
 * sola vez en su semana y en su mes.
 *
 * Lee actividad_usuarios, una fila por cuenta, papel y día, que escribe App\Indicadores\RegistroDeActividad
 * (indicadores-E07). Cuenta solo el papel de usuario: los socios se miden aparte, en la categoría Socios (design.md,
 * lectura 2). Las dos cosas, qué es usar la aplicación y quién cuenta, son la lectura provisional de DD-111, que sigue
 * abierta: si EL CLIENTE dice otra cosa, cambia actividadQueCuenta(). La fecha de la fila ya es un día, sin zona horaria
 * (design.md, pregunta 8).
 *
 * La misma regla filtra los usuarios activos de un periodo en la gestión de usuarios (administracion-E02), con
 * filtrarLosActivos().
 */
final class UsuariosActivos
{
    /**
     * Una fila por periodo del rango, con la clave de su primer día (Y-m-d), en orden: el periodo y sus personas.
     *
     * @return array<string, array{periodo: string, personas: int}>
     */
    public function porPeriodo(Rango $rango): array
    {
        $conteo = ConteoPorPeriodo::contar(
            self::actividadQueCuenta(),
            'actividad_usuarios.fecha',
            'count(distinct actividad_usuarios.id_usuarios)',
            $rango->granularidad,
            $rango->desde,
            $rango->hasta,
        );

        $filas = [];

        foreach ($rango->periodos() as $inicio) {
            $filas[$inicio->toDateString()] = [
                'periodo' => $rango->granularidad->etiqueta($inicio),
                'personas' => $conteo[$inicio->toDateString()] ?? 0,
            ];
        }

        return $filas;
    }

    /**
     * Las filas de actividad que cuentan para los usuarios activos: las del papel de usuario.
     */
    public static function actividadQueCuenta(): Builder
    {
        return self::delPapelDeUsuario(DB::table('actividad_usuarios'));
    }

    /**
     * El periodo del filtro de usuarios activos de la gestión de usuarios, por día, con la regla del rango de los
     * indicadores: un día que no se entiende se toma como no dado (sin desde, el día 1 del mes de hoy; sin hasta, hoy) y
     * un periodo al revés se voltea. Ninguno si no llegó ningún día: la lista no se filtra.
     */
    public static function periodoDelFiltro(mixed $desde, mixed $hasta): ?Rango
    {
        $dado = fn (mixed $dia): bool => is_string($dia) && trim($dia) !== '';

        if (! $dado($desde) && ! $dado($hasta)) {
            return null;
        }

        return Rango::deLosFiltros(['desde' => $desde, 'hasta' => $hasta, 'granularidad' => Granularidad::Dia->value]);
    }

    /**
     * Deja en la consulta de cuentas solo las que usaron la aplicación entre esos dos días, incluidos, con la regla del
     * indicador (administracion-E02).
     *
     * @param  Consulta<Usuario>  $cuentas
     * @return Consulta<Usuario>
     */
    public static function filtrarLosActivos(Consulta $cuentas, CarbonImmutable $desde, CarbonImmutable $hasta): Consulta
    {
        return $cuentas->whereExists(fn (Builder $actividad): Builder => self::delPapelDeUsuario($actividad->from('actividad_usuarios'))
            ->whereColumn('actividad_usuarios.id_usuarios', 'usuarios.id_usuarios')
            ->whereBetween('actividad_usuarios.fecha', [$desde->toDateString(), $hasta->toDateString()]));
    }

    private static function delPapelDeUsuario(Builder $actividad): Builder
    {
        return $actividad
            ->join('roles', 'roles.id_roles', '=', 'actividad_usuarios.id_roles')
            ->where('roles.codigo', Rol::USUARIO);
    }
}
