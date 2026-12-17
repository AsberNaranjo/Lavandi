<?php

namespace App\Pedidos;

use App\Agenda\Agenda;
use App\Agenda\AgendaSinConfigurar;
use App\Direcciones\DireccionesDelPedido;
use App\Direcciones\DireccionesFueraDeServicio;
use App\Direcciones\RecogidaYEntrega;
use App\Models\Direccion;
use App\Models\EstadoPedido;
use App\Models\Lavanderia;
use App\Models\LavanderiaServicio;
use App\Models\Pedido;
use App\Models\PedidoDireccion;
use App\Models\PedidoServicio;
use App\Models\Usuario;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crear el pedido al aceptar el resumen, la primera de las dos operaciones del pedido en la API
 * (openspec/changes/resumen-y-confirmacion/design.md, decisiones 1, 3, 4 y 5; C-188).
 *
 * El pedido nace en el estado previo al pago, sin folio y sin confirmado_en, con la plaza de su lavandería, la ventana,
 * el servicio con el precio de la lavandería en este momento, las prendas que la persona dice que lleva y cuántas, los
 * kilos que suman, su precio estimado y la copia de las dos direcciones, y con su primer evento, todo en una
 * transacción (confirmacion-E05). La copia es historial: no cambia si después cambian el precio, el catálogo de prendas
 * o la dirección guardada (confirmacion-E14).
 *
 * El precio estimado (C-296, C-298 y C-299; NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #5 y #9) es la suma de
 * dos partes que calcula la base: los kilos del servicio, los teóricos de las prendas por kilo más los de otras prendas,
 * por su precio por kilo (pedido_servicios.monto_estimado), y las prendas por pieza por su precio de la libreta
 * (pedido_prendas.monto). Se guarda en pedidos.monto_estimado, que es el monto del cobro (pago-E14,
 * App\Cobro\CheckoutDelCobro). No incluye el envío, que sigue sin precio (DD-019, DD-025), ni un ajuste al pesar
 * (pago-E15, DD-012).
 *
 * No sabe quién la llama: recibe la lavandería y las direcciones ya leídas como las ve la cuenta, y las prendas y los
 * kilos ya validados en su forma (CrearPedidoRequest); los valida contra el servicio App\Pedidos\PrendasDelPedido. El
 * cupo por ventana no entra: espera DD-099 (agenda-E05).
 *
 * Con la clave de envío de la app, el pedido se crea una sola vez por envío (auditoria-ub-mode-2026-12-09.md, hallazgo
 * I4; confirmacion-E21): se guarda con su clave y la huella del resumen, y yaCreado() encuentra el de un reintento. El
 * único (id_usuarios, clave_de_envio) de la base decide entre dos envíos a la vez.
 */
final class CreacionDePedido
{
    /**
     * Las señas de la dirección guardada que se copian al pedido tal como están, además de su punto y del nombre de su
     * municipio.
     */
    private const SENAS = [
        'alias',
        'calle',
        'numero_exterior',
        'numero_interior',
        'colonia',
        'codigo_postal',
        'referencias',
    ];

    public function __construct(
        private readonly Agenda $agenda,
        private readonly RecogidaYEntrega $recogidaYEntrega,
    ) {}

    /**
     * Antes de crear nada revalida, con las mismas reglas con que se ofrecieron, la ventana (App\Agenda\Agenda) y las
     * direcciones (App\Direcciones\RecogidaYEntrega). Si alguna dejó de valer, lo rechaza con su motivo y no crea el
     * pedido (confirmacion-E08).
     *
     * @param  string  $servicio  El código del tipo de servicio, como lo da el perfil de la lavandería.
     * @param  list<array{prenda: string, piezas: int|string}>  $prendas  Sus prendas del catálogo, por id_publico, y cuántas.
     * @param  string|null  $kilosDeOtrasPrendas  Los kilos aproximados de otras prendas, en texto (KilosEstimados::normalizar()).
     * @param  array{inicio: mixed, fin: mixed}  $ventana  La ventana como la dio la agenda.
     *
     * @throws ValidationException
     * @throws AgendaSinConfigurar
     * @throws DireccionesFueraDeServicio
     * @throws EstadoPrevioAlPagoSinDefinir
     */
    public function crear(
        Usuario $usuario,
        Lavanderia $lavanderia,
        string $servicio,
        array $prendas,
        ?string $kilosDeOtrasPrendas,
        array $ventana,
        DireccionesDelPedido $direcciones,
        ?string $claveDeEnvio = null,
        ?string $huellaDeEnvio = null,
    ): Pedido {
        $ofrecido = $this->servicioOfrecido($lavanderia, $servicio);
        $loQueLleva = PrendasDelPedido::de($ofrecido, $prendas, $kilosDeOtrasPrendas);
        // En UTC: es lo que se guarda en ventana_inicio y ventana_fin.
        $ventanaValida = $this->agenda->validar($lavanderia, $ventana['inicio'] ?? null, $ventana['fin'] ?? null);
        $this->recogidaYEntrega->validar($direcciones, $lavanderia);
        $previo = $this->estadoPrevioAlPago();

        return DB::transaction(function () use ($usuario, $lavanderia, $ofrecido, $loQueLleva, $ventanaValida, $direcciones, $previo, $claveDeEnvio, $huellaDeEnvio): Pedido {
            // La plaza guardada de la dirección puede ser vieja: se vuelve a resolver antes de copiarla.
            $this->recogidaYEntrega->alinearPlaza($direcciones, $lavanderia);

            $pedido = Pedido::create([
                'id_plazas' => $lavanderia->id_plazas,
                'id_usuarios' => $usuario->getKey(),
                'id_lavanderias' => $lavanderia->getKey(),
                'id_estados_pedido' => $previo->getKey(),
                'ventana_inicio' => $ventanaValida->inicio,
                'ventana_fin' => $ventanaValida->fin,
                'clave_de_envio' => $claveDeEnvio,
                'huella_de_envio' => $claveDeEnvio === null ? null : $huellaDeEnvio,
            ]);

            /** @var PedidoServicio $copia */
            $copia = $pedido->servicios()->create([
                'id_tipos_servicio' => $ofrecido->id_tipos_servicio,
                'id_unidades_medida' => $ofrecido->id_unidades_medida,
                'cantidad_estimada' => $loQueLleva->kilos,
                'cantidad_otras_prendas' => $loQueLleva->kilosDeOtrasPrendas,
                'precio_unitario' => $ofrecido->precio,
            ]);

            foreach ($loQueLleva->lineas as ['prenda' => $prenda, 'piezas' => $piezas]) {
                $pedido->prendas()->create([
                    'id_prendas' => $prenda->getKey(),
                    'nombre' => $prenda->nombre,
                    'variante' => $prenda->variante,
                    'forma_cobro' => $prenda->forma_cobro,
                    'peso_kg' => $prenda->peso_kg,
                    'precio_pieza' => $prenda->precio_pieza,
                    'piezas' => $piezas,
                ]);
            }

            // El precio estimado del pedido: las dos partes que calculó la base, sin el envío (C-296, C-298 y C-299).
            $porKilo = BigDecimal::of((string) ($copia->refresh()->monto_estimado ?? '0'));
            $porPieza = BigDecimal::of((string) ($pedido->prendas()->sum('monto') ?: '0'));
            $pedido->forceFill(['monto_estimado' => (string) $porKilo->plus($porPieza)->toScale(2)])->save();

            // Debajo del monto mínimo la pasarela no daría el checkout: no se crea nada (confirmacion-E20). La excepción
            // deshace la transacción.
            $minimo = MontoMinimo::configurado();

            if ($minimo?->noAlcanza($pedido->monto_estimado) === true) {
                throw ValidationException::withMessages(['monto' => $minimo->mensaje()]);
            }

            $this->copiar($pedido, $direcciones->recogida, PedidoDireccion::RECOLECCION);
            $this->copiar($pedido, $direcciones->entrega, PedidoDireccion::ENTREGA);

            $pedido->eventos()->create([
                'id_estados_pedido' => $previo->getKey(),
                'id_usuarios' => $usuario->getKey(),
                // En UTC, como toda fecha que se guarda (App\Agenda\Ventana).
                'ocurrido_en' => CarbonImmutable::now()->utc(),
            ]);

            return $pedido;
        });
    }

    /**
     * El pedido que la cuenta ya creó con esa clave de envío, o null si no hay (confirmacion-E21). Con otra huella, la
     * clave llegó con otro resumen y se rechaza: no se devuelve un pedido que no es el que se mandó.
     *
     * @throws ValidationException en clave_de_envio
     */
    public function yaCreado(Usuario $usuario, string $claveDeEnvio, string $huellaDeEnvio): ?Pedido
    {
        $previo = Pedido::query()
            ->where('id_usuarios', $usuario->getKey())
            ->where('clave_de_envio', $claveDeEnvio)
            ->first();

        if ($previo !== null && ! hash_equals((string) $previo->huella_de_envio, $huellaDeEnvio)) {
            throw ValidationException::withMessages(['clave_de_envio' => 'Esta clave de envío ya se usó con otro pedido.']);
        }

        return $previo;
    }

    /**
     * El servicio activo de la lavandería con ese tipo, si el tipo también está activo, como lo muestra su perfil, con
     * su tipo y su unidad, que deciden sus prendas y si se cobra por kilo (App\Pedidos\PrendasDelPedido).
     *
     * @throws ValidationException
     */
    private function servicioOfrecido(Lavanderia $lavanderia, string $servicio): LavanderiaServicio
    {
        return $lavanderia->servicios()
            ->where('activo', true)
            ->whereHas('tipo', fn (Builder $tipo) => $tipo->where('codigo', $servicio)->where('activo', true))
            ->with(['tipo', 'unidad'])
            ->first()
            ?? throw ValidationException::withMessages(['servicio' => 'La lavandería no ofrece ese servicio.']);
    }

    /**
     * El estado en que nace el pedido. Tiene que ser uno que el usuario no ve: el primero que ve es Confirmado, y solo
     * llega con el pago (C-188).
     *
     * @throws EstadoPrevioAlPagoSinDefinir
     */
    private function estadoPrevioAlPago(): EstadoPedido
    {
        $codigo = config('pedidos.estado_previo_al_pago');

        $estado = is_string($codigo) && $codigo !== ''
            ? EstadoPedido::query()->where('codigo', $codigo)->where('visible_usuario', false)->first()
            : null;

        return $estado ?? throw new EstadoPrevioAlPagoSinDefinir;
    }

    /**
     * La copia de la dirección guardada en el pedido, con su punto copiado en la base, sin pasar por PHP.
     *
     * El municipio se copia como texto, con el nombre que tiene hoy en el catálogo: la copia es la foto del momento y no
     * cambia si el catálogo cambia después (ADR-0016; openspec/changes/direcciones/design.md, "pedido_direcciones no
     * cambia"). El estado no se copia.
     */
    private function copiar(Pedido $pedido, Direccion $direccion, string $tipo): void
    {
        $pedido->direcciones()->create([
            ...$direccion->only(self::SENAS),
            'municipio' => $direccion->municipio?->nombre,
            'tipo' => $tipo,
            'id_direcciones' => $direccion->getKey(),
            'ubicacion' => DB::raw(sprintf(
                '(select ubicacion from direcciones where id_direcciones = %d)',
                $direccion->getKey(),
            )),
        ]);
    }
}
