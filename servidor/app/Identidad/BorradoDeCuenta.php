<?php

namespace App\Identidad;

use App\Autorizacion\Autorizacion;
use App\Avisos\TelefonosRegistrados;
use App\Cobro\PasarelaNoDisponible;
use App\Cobro\Pasarelas;
use App\Fotos\AlmacenDeFotos;
use App\Models\Calificacion;
use App\Models\ClientePasarela;
use App\Models\Direccion;
use App\Models\EstadoPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PedidoDireccion;
use App\Models\ReporteSoporte;
use App\Models\Usuario;
use App\Pedidos\PagoPendiente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * La baja que la persona pide desde la app: elimina por completo sus datos, no solo la marca borrada (ADR-0005;
 * perfil-usuario-E15 y E16; C-313, decisión de Arthur del 2026-12-19). Qué pasa con sus pedidos, y que un pedido en curso
 * la detenga, es la lectura provisional de DD-156, recomendación de Claude, que sigue abierta (E21).
 *
 * Antes de borrar nada comprueba que se pueda (BajaNoPermitida, 409):
 *
 * - la cuenta solo tiene el rol de usuario: la de un socio o de la administración la da de baja la administración (E23);
 * - no tiene un pedido pagado que no se haya entregado, cancelado ni rechazado (E21);
 * - no tiene un pago en proceso de un pedido que todavía se puede pagar (E21; App\Pedidos\PagoPendiente). Un pedido por
 *   pagar sin pago en proceso, o cuya hora de recolección ya pasó, no la detiene: ya no se puede pagar.
 *
 * Después, en una sola transacción, con la fila de la cuenta bloqueada y las reglas comprobadas otra vez:
 *
 * 1. borra su cliente en cada pasarela, con sus tarjetas. Va primero y dentro de la transacción: si la pasarela no
 *    responde, se lanza PasarelaNoDisponible y no se borra nada (503); si la pasarela lo borra y algo falla después, la
 *    base regresa todo y reintentar la baja funciona, porque un cliente que la pasarela ya no tiene cuenta como borrado;
 * 2. cierra sus sesiones (tokens de Sanctum y sesiones web), olvida sus teléfonos, sus cuentas de Google o Apple, sus
 *    enlaces de recuperación de contraseña y sus avisos del panel;
 * 3. de sus direcciones guardadas y de las copias en sus pedidos deja la colonia, el código postal, el municipio, la plaza
 *    y el punto redondeado a tres decimales (unos 100 metros), suficiente para el mapa de calor por colonia y por zona de
 *    los indicadores, y nada que señale la casa. Las guardadas quedan además borradas en suave;
 * 4. borra el comentario de sus calificaciones (las estrellas se quedan, para el promedio de la lavandería) y lo que
 *    escribió en sus reportes de soporte (el reporte se queda, para el seguimiento del panel);
 * 5. deja la fila de la cuenta sin nombre, contraseña, teléfono ni foto, con un correo que no es de nadie y la marca
 *    borrada. La fila se queda: los pedidos, los pagos y su bitácora la necesitan (ON DELETE RESTRICT), y sus roles y su
 *    actividad diaria se quedan para que los indicadores no cambien. Su correo queda libre (E22).
 *
 * Los pedidos y los pagos no se tocan: su folio, sus montos, sus fechas, su estado y su lavandería siguen iguales para el
 * historial de la lavandería, los reportes, los indicadores y la conciliación. Las fotos de evidencia del repartidor
 * tampoco: son de la entrega, no de la cuenta. El archivo de su foto de perfil se borra al confirmarse la transacción.
 *
 * Una cuenta borrada ya no entra: no tiene contraseña ni Google ligado, y su correo no existe. Quien entra después con el
 * mismo correo, con contraseña o con Google, abre una cuenta nueva sin nada de la anterior (E22). La entrada con Apple
 * todavía no existe (DD-069).
 */
final class BorradoDeCuenta
{
    /** Lo que queda en el reporte de soporte en lugar de lo que escribió la persona. */
    public const MENSAJE_ELIMINADO = 'Se eliminó a petición de la persona, al borrar su cuenta.';

    /** Los decimales que se conservan de la latitud y la longitud de sus direcciones: unos 100 metros. */
    private const DECIMALES_DEL_PUNTO = 3;

    /** Los estados en que un pedido ya terminó y no detiene la baja. */
    private const ESTADOS_TERMINADOS = [EstadoPedido::ENTREGADO, EstadoPedido::RECHAZADO, EstadoPedido::CANCELADO];

    /** Los campos de una dirección que señalan la casa. */
    private const CAMPOS_DE_LA_CASA = ['alias', 'calle', 'numero_exterior', 'numero_interior', 'referencias'];

    public function __construct(
        private readonly TelefonosRegistrados $telefonos,
        private readonly SesionesDeLaCuenta $sesiones,
        private readonly Autorizacion $autorizacion,
        private readonly Pasarelas $pasarelas,
        private readonly AlmacenDeFotos $almacen,
    ) {}

    /**
     * @throws BajaNoPermitida si la cuenta no se puede dar de baja ahora
     * @throws PasarelaNoDisponible si la pasarela no responde; no se borró nada
     */
    public function borrar(Usuario $usuario): void
    {
        $this->comprobarQueSePuede($usuario);

        $foto = DB::transaction(function () use ($usuario): ?string {
            Usuario::query()->whereKey($usuario->getKey())->lockForUpdate()->first();
            $this->comprobarQueSePuede($usuario);

            $this->borrarClientesDeLaPasarela($usuario);
            $this->cerrarTodo($usuario);
            $this->quitarLaCasa($usuario);
            $this->quitarLoQueEscribio($usuario);

            return $this->vaciarLaCuenta($usuario);
        });

        if ($foto !== null) {
            $this->almacen->borrar([$foto]);
        }
    }

    /**
     * @throws BajaNoPermitida
     */
    private function comprobarQueSePuede(Usuario $usuario): void
    {
        if (! $this->autorizacion->puedeDarseDeBajaDesdeLaApp($usuario->loadMissing('roles'))) {
            throw BajaNoPermitida::cuentaDeSocio();
        }

        $previo = (string) config('pedidos.estado_previo_al_pago');

        $enCurso = $this->pedidosDe($usuario)
            ->whereHas('estado', fn (Builder $estado) => $estado->whereNotIn('codigo', [$previo, ...self::ESTADOS_TERMINADOS]))
            ->exists();

        if ($enCurso) {
            throw BajaNoPermitida::pedidoEnCurso();
        }

        $porPagarConPagoEnProceso = $this->pedidosDe($usuario)
            ->with('estado')
            ->whereHas('estado', fn (Builder $estado) => $estado->where('codigo', $previo))
            ->whereHas('pagos', fn (Builder $pago) => $pago->where('estado', Pago::PENDIENTE))
            ->get();

        foreach ($porPagarConPagoEnProceso as $pedido) {
            if (PagoPendiente::de($pedido)?->sePuede() === true) {
                throw BajaNoPermitida::pagoPorAcreditar();
            }
        }
    }

    private function borrarClientesDeLaPasarela(Usuario $usuario): void
    {
        $clientes = ClientePasarela::query()->where('id_usuarios', $usuario->getKey())->get();

        foreach ($clientes as $cliente) {
            $this->pasarelas->porCodigo($cliente->pasarela)->borrarCliente($cliente->id_pasarela_cliente);
            $cliente->delete();
        }
    }

    private function cerrarTodo(Usuario $usuario): void
    {
        $this->sesiones->cerrarTodas($usuario);
        $this->telefonos->olvidarTodos($usuario);
        $usuario->cuentasExternas()->delete();

        DB::table('sessions')->where('user_id', $usuario->getKey())->delete();
        DB::table((string) config('auth.passwords.'.config('auth.defaults.passwords').'.table'))
            ->where('email', $usuario->getEmailForPasswordReset())
            ->delete();
        DB::table('notifications')
            ->where('notifiable_type', $usuario->getMorphClass())
            ->where('notifiable_id', $usuario->getKey())
            ->delete();
    }

    private function quitarLaCasa(Usuario $usuario): void
    {
        $sinCasa = array_fill_keys(self::CAMPOS_DE_LA_CASA, null);
        $punto = DB::raw(sprintf(
            'ST_SetSRID(ST_MakePoint(round(ST_X(ubicacion::geometry)::numeric, %1$d), round(ST_Y(ubicacion::geometry)::numeric, %1$d)), 4326)::geography',
            self::DECIMALES_DEL_PUNTO,
        ));

        Direccion::withTrashed()
            ->where('id_usuarios', $usuario->getKey())
            ->toBase()
            ->update([...$sinCasa, 'ubicacion' => $punto, 'es_favorita' => false, 'updated_at' => now()]);
        Direccion::query()->where('id_usuarios', $usuario->getKey())->delete();

        PedidoDireccion::query()
            ->whereIn('id_pedidos', $this->pedidosDe($usuario)->select('id_pedidos'))
            ->toBase()
            ->update([...$sinCasa, 'ubicacion' => $punto, 'updated_at' => now()]);
    }

    private function quitarLoQueEscribio(Usuario $usuario): void
    {
        Calificacion::query()
            ->where('id_usuarios', $usuario->getKey())
            ->whereNotNull('comentario')
            ->update(['comentario' => null]);

        ReporteSoporte::query()
            ->where('id_usuarios', $usuario->getKey())
            ->update(['mensaje' => self::MENSAJE_ELIMINADO]);
    }

    /**
     * Deja la fila sin nada de la persona y borrada en suave. Devuelve la ruta de su foto, para borrar el archivo después.
     */
    private function vaciarLaCuenta(Usuario $usuario): ?string
    {
        $foto = $usuario->foto_ruta;

        $usuario->forceFill([
            'nombre' => null,
            // Un dominio reservado que nunca recibe correo (RFC 2606), único por la cuenta: el suyo queda libre.
            'correo' => 'borrada-'.Str::lower($usuario->id_publico).'@cuenta.invalid',
            'password' => null,
            'telefono' => null,
            'foto_ruta' => null,
        ])->save();
        $usuario->delete();

        return $foto;
    }

    /**
     * @return Builder<Pedido>
     */
    private function pedidosDe(Usuario $usuario): Builder
    {
        return Pedido::query()->where('id_usuarios', $usuario->getKey());
    }
}
