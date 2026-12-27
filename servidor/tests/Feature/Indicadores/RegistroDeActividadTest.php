<?php

namespace Tests\Feature\Indicadores;

use App\Models\Rol;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AdministracionEnLaApp\Soporte\SesionesDeLaApp;
use Tests\TestCase;

/**
 * Qué escribe actividad_usuarios, y por eso quién cuenta como usuario activo (NSV-2026-001-v8.pdf:46:ANEXO D, Sección
 * D.5, "Cuántas personas distintas usaron la aplicación en un periodo"; NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.3,
 * "Panel de administración muestra datos reales de pedidos y usuarios activos").
 *
 * Es la lectura provisional de DD-111, que sigue abierta: usar la aplicación es una petición a la API con la sesión de
 * la cuenta que el componente de autorización deja pasar. La escribe la puerta de las rutas con sesión, una vez por
 * cuenta, papel y día, sin tocar la tabla en las peticiones que siguen; y el indicador cuenta solo el papel de usuario.
 *
 * Todo es ficticio y el reloj está fijo: ninguna prueba depende de la hora a la que corre.
 *
 * Escenarios: indicadores-E07 · Spec: openspec/changes/indicadores/specs/indicadores/spec.md · Tarea 2.2
 */
class RegistroDeActividadTest extends TestCase
{
    use RefreshDatabase;
    use SesionesDeLaApp;

    /** La zona horaria de referencia de lo que no tiene plaza, fija en la prueba (indicadores-E24). */
    private const ZONA = 'America/Mexico_City';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.zona_horaria_sin_plaza' => self::ZONA]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00', self::ZONA));
    }

    #[TestDox('indicadores-E07: la primera petición con sesión del día escribe una fila con la cuenta, su papel y el día')]
    public function test_indicadores_e07_la_primera_peticion_del_dia_escribe_su_fila(): void
    {
        $cuenta = Usuario::factory()->conRol(Rol::USUARIO)->create();

        $this->llamarConToken($this->tokenDeLaApp($cuenta), 'GET', '/api/perfil')->assertOk();

        $this->assertSame([[$cuenta->getKey(), Rol::USUARIO, '2026-12-03']], $this->filas());
    }

    #[TestDox('indicadores-E07: las peticiones que siguen el mismo día no tocan la tabla; al día siguiente hay otra fila')]
    public function test_indicadores_e07_una_vez_por_dia_sin_escribir_en_cada_peticion(): void
    {
        $cuenta = Usuario::factory()->conRol(Rol::USUARIO)->create();
        $token = $this->tokenDeLaApp($cuenta);
        $this->llamarConToken($token, 'GET', '/api/perfil')->assertOk();

        $this->travelTo(CarbonImmutable::parse('2026-12-03 18:00:00', self::ZONA));
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->llamarConToken($token, 'GET', '/api/perfil')->assertOk();
        $this->llamarConToken($token, 'GET', '/api/soporte')->assertOk();
        DB::disableQueryLog();

        $tocanLaTabla = array_filter(DB::getQueryLog(), fn (array $consulta): bool => str_contains($consulta['query'], 'actividad_usuarios'));
        $this->assertSame([], array_values($tocanLaTabla));
        $this->assertCount(1, $this->filas());

        $this->travelTo(CarbonImmutable::parse('2026-12-04 09:00:00', self::ZONA));
        $this->llamarConToken($token, 'GET', '/api/perfil')->assertOk();

        $this->assertSame([
            [$cuenta->getKey(), Rol::USUARIO, '2026-12-03'],
            [$cuenta->getKey(), Rol::USUARIO, '2026-12-04'],
        ], $this->filas());
    }

    #[TestDox('indicadores-E07: si la marca del día se perdió, la petición vuelve a escribir y la fila no se repite')]
    public function test_indicadores_e07_es_idempotente_si_se_pierde_la_marca(): void
    {
        $cuenta = Usuario::factory()->conRol(Rol::USUARIO)->create();
        $token = $this->tokenDeLaApp($cuenta);
        $this->llamarConToken($token, 'GET', '/api/perfil')->assertOk();

        cache()->flush();
        $this->llamarConToken($token, 'GET', '/api/perfil')->assertOk();

        $this->assertCount(1, $this->filas());
    }

    #[TestDox('indicadores-E07: el día es el de la zona horaria de referencia, no el de UTC')]
    public function test_indicadores_e07_el_dia_es_el_de_la_zona_de_referencia(): void
    {
        $cuenta = Usuario::factory()->conRol(Rol::USUARIO)->create();
        // Las 23:30 del 3 de diciembre en la zona de referencia son ya las 05:30 del 4 en UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-03 23:30:00', self::ZONA));

        $this->llamarConToken($this->tokenDeLaApp($cuenta), 'GET', '/api/perfil')->assertOk();

        $this->assertSame([[$cuenta->getKey(), Rol::USUARIO, '2026-12-03']], $this->filas());
    }

    #[TestDox('indicadores-E07: cada papel deja su fila, y los usuarios activos cuentan solo el de usuario')]
    public function test_indicadores_e07_cada_papel_su_fila_y_solo_cuenta_el_de_usuario(): void
    {
        $usuario = Usuario::factory()->conRol(Rol::USUARIO)->create();
        $lavanderia = $this->cuentaQueOperaComo(Rol::LAVANDERIA);
        $repartidor = $this->cuentaQueOperaComo(Rol::REPARTIDOR);
        $administracion = $this->cuentaDeAdministracion();
        $tokenDeLaAdministracion = $this->tokenDeLaApp($administracion);

        $this->llamarConToken($this->tokenDeLaApp($usuario), 'GET', '/api/perfil')->assertOk();
        $this->llamarConToken($this->tokenDeLaApp($lavanderia), 'GET', '/api/lavanderia/pedidos')->assertOk();
        $this->llamarConToken($this->tokenDeLaApp($repartidor), 'GET', '/api/repartidor/perfil')->assertOk();

        $respuesta = $this->llamarConToken($tokenDeLaAdministracion, 'GET', '/api/administracion/indicadores/usuarios', [
            'desde' => '2026-12-03',
            'hasta' => '2026-12-03',
        ])->assertOk();

        $this->assertEqualsCanonicalizing([
            [$usuario->getKey(), Rol::USUARIO, '2026-12-03'],
            [$lavanderia->getKey(), Rol::LAVANDERIA, '2026-12-03'],
            [$repartidor->getKey(), Rol::REPARTIDOR, '2026-12-03'],
            [$administracion->getKey(), Rol::ADMINISTRACION, '2026-12-03'],
        ], $this->filas());
        $this->assertSame(1, $respuesta->json('indicadores.usuarios_activos.periodos.0.personas'));
    }

    #[TestDox('indicadores-E07: una petición que la puerta rechaza no cuenta, ni sin sesión ni con una cuenta sin el papel')]
    public function test_indicadores_e07_una_peticion_rechazada_no_cuenta(): void
    {
        $usuario = Usuario::factory()->conRol(Rol::USUARIO)->create();

        $this->llamarConToken($this->tokenDeLaApp($usuario), 'GET', '/api/administracion/usuarios')->assertForbidden();
        $this->llamarConToken(null, 'GET', '/api/perfil')->assertUnauthorized();

        $this->assertSame([], $this->filas());
    }

    /**
     * Las filas de actividad_usuarios: la cuenta, el código de su papel y el día, en orden.
     *
     * @return list<array{0: int, 1: string, 2: string}>
     */
    private function filas(): array
    {
        return DB::table('actividad_usuarios')
            ->join('roles', 'roles.id_roles', '=', 'actividad_usuarios.id_roles')
            ->orderBy('actividad_usuarios.fecha')
            ->orderBy('actividad_usuarios.id_usuarios')
            ->get(['actividad_usuarios.id_usuarios', 'roles.codigo', 'actividad_usuarios.fecha'])
            ->map(fn (object $fila): array => [(int) $fila->id_usuarios, $fila->codigo, (string) $fila->fecha])
            ->all();
    }
}
