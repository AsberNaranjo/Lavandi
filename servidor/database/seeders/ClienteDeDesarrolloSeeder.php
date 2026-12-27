<?php

namespace Database\Seeders;

use App\Direcciones\AltaDeDireccion;
use App\Direcciones\Punto;
use App\Models\Direccion;
use App\Models\Municipio;
use App\Models\Rol;
use App\Models\Usuario;
use App\Plazas\ResolucionDePunto;
use Database\Factories\UsuarioFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * La cuenta de cliente de desarrollo, para probar a mano la app del usuario en un teléfono sin volver a capturar la cuenta
 * ni sus direcciones (lo pidió Arthur el 2026-12-15):
 *
 * - persona.tarjeta@ejemplo.com, con el rol de usuario y la contraseña de las cuentas de prueba
 *   (UsuarioFactory::CONTRASENA), guardada con hash. Es la cuenta con la que se probó el pago con Stripe
 *   (vault/evidencias/pago/pago-stripe-sandbox-2026-12-14.md);
 * - dos direcciones favoritas, una en Torreón y otra en Durango (DIRECCIONES), guardadas con App\Direcciones\AltaDeDireccion
 *   como las marca la persona en el mapa: con su punto, su municipio del catálogo si está cargado y la plaza de la zona
 *   que contiene el punto. Caen en las zonas de las plazas de prueba La Laguna y Durango (PlazasDePruebaSeeder); si
 *   esas plazas no están sembradas, las direcciones no se crean, para no dejarlas sin plaza, y se crean al sembrar otra
 *   vez con las plazas.
 *
 * Sembrar otra vez no duplica ni borra nada: la cuenta se reconoce por su correo y cada favorita por su nombre en esa
 * cuenta. Lo que la cuenta ya tenía se queda como está: sus otras direcciones, sus pedidos, su nombre y su teléfono, que
 * solo se llenan si están vacíos. La contraseña vuelve a ser la de prueba solo si alguien la cambió, para que la que se
 * documenta siempre sirva. Una cuenta o una favorita borradas en suave se restauran.
 *
 * Solo en local: nunca en el entorno de prueba, que está en internet, ni en producción (ADR-0012), aunque alguien fuerce
 * el sembrado. Son datos ficticios, no secretos.
 */
class ClienteDeDesarrolloSeeder extends Seeder
{
    public const CORREO = 'persona.tarjeta@ejemplo.com';

    /** El nombre y el teléfono de prueba, si la cuenta no tiene los suyos. */
    private const NOMBRE = 'Persona de prueba';

    private const TELEFONO = '8710000000';

    /**
     * Las favoritas, por su nombre. Cada una está sobre una calle real, en la vía pública y sin número, para no señalar la
     * casa ni el negocio de nadie: el punto es el de la calle en OpenStreetMap (Photon, consultado el 2026-12-14, en
     * tests/Fixtures/openstreetmap/), con su código postal. La colonia de la de Torreón es la del catálogo de Correos de
     * México para ese código postal (vault/evidencias/direcciones/consultas-a-nominatim-y-photon.md); la de Durango, la
     * que da OpenStreetMap. El municipio es su código del catálogo.
     */
    public const DIRECCIONES = [
        'Casa de prueba Torreón' => [
            'calle' => 'Avenida Allende',
            'numero_exterior' => 'S/N',
            'colonia' => 'Hogares Ferrocarrileros',
            'codigo_postal' => '27289',
            'municipio' => '05035',
            'latitud' => 25.5409487,
            'longitud' => -103.4053929,
        ],
        'Casa de prueba Durango' => [
            'calle' => 'Avenida 20 de Noviembre',
            'numero_exterior' => 'S/N',
            'colonia' => 'Zona Centro',
            'codigo_postal' => '34000',
            'municipio' => '10005',
            'latitud' => 24.0254002,
            'longitud' => -104.6658017,
        ],
    ];

    private const REFERENCIAS = 'Dirección de prueba sobre la vía pública; no es el domicilio de nadie.';

    public function run(AltaDeDireccion $alta, ResolucionDePunto $resolucion): void
    {
        if (! app()->isLocal()) {
            $this->command?->warn('La cuenta de cliente de desarrollo solo se siembra en local.');

            return;
        }

        DB::transaction(function () use ($alta, $resolucion): void {
            $cuenta = $this->cuenta();

            foreach (self::DIRECCIONES as $alias => $datos) {
                if ($resolucion->resolver($datos['latitud'], $datos['longitud']) === null) {
                    $this->command?->warn("{$alias}: su punto no cae en ninguna plaza activa; siembra antes las plazas de prueba.");

                    continue;
                }

                $this->favorita($alta, $cuenta, $alias, $datos);
            }
        });
    }

    private function cuenta(): Usuario
    {
        $cuenta = Usuario::withTrashed()->firstOrCreate(['correo' => self::CORREO], ['password' => UsuarioFactory::CONTRASENA]);

        if ($cuenta->trashed()) {
            $cuenta->restore();
        }

        if (! Hash::check(UsuarioFactory::CONTRASENA, (string) $cuenta->password)) {
            $cuenta->forceFill(['password' => UsuarioFactory::CONTRASENA]);
        }

        $cuenta->forceFill(['nombre' => $cuenta->nombre ?? self::NOMBRE, 'telefono' => $cuenta->telefono ?? self::TELEFONO])->save();
        $cuenta->roles()->syncWithoutDetaching([Rol::query()->where('codigo', Rol::USUARIO)->sole()->getKey()]);

        return $cuenta;
    }

    /**
     * @param  array{calle: string, numero_exterior: string, colonia: string, codigo_postal: string, municipio: string, latitud: float, longitud: float}  $datos
     */
    private function favorita(AltaDeDireccion $alta, Usuario $cuenta, string $alias, array $datos): void
    {
        $existente = Direccion::withTrashed()->where('id_usuarios', $cuenta->getKey())->where('alias', $alias)->first();

        if ($existente !== null) {
            if ($existente->trashed()) {
                $existente->restore();
            }

            return;
        }

        $alta->guardarDelMapa(
            $cuenta,
            [
                'alias' => $alias,
                'es_favorita' => true,
                'calle' => $datos['calle'],
                'numero_exterior' => $datos['numero_exterior'],
                'colonia' => $datos['colonia'],
                'codigo_postal' => $datos['codigo_postal'],
                'referencias' => self::REFERENCIAS,
            ],
            new Punto($datos['latitud'], $datos['longitud']),
            Municipio::query()->where('codigo', $datos['municipio'])->first(),
        );
    }
}
