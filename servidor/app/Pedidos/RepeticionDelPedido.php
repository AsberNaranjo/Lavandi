<?php

namespace App\Pedidos;

use App\Autorizacion\Autorizacion;
use App\Direcciones\ZonaDeServicio;
use App\Http\Resources\DireccionResource;
use App\Http\Resources\PrendaDelCatalogoResource;
use App\Models\Lavanderia;
use App\Models\Pedido;
use App\Models\PedidoDireccion;
use App\Models\PedidoPrenda;
use App\Models\PedidoServicio;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Lo que se copia de un pedido para repetirlo (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #13, "opción de
 * repetir pedido"; historial-E05 e historial-E19 a E23): la misma lavandería, el mismo servicio, las mismas prendas y
 * piezas, los kilos de otras prendas y las mismas direcciones, solo lo que sigue valiendo hoy. Qué se copia es la
 * lectura provisional de DD-107 (BR-25), recomendación de Claude; la DD sigue abierta
 * (openspec/changes/historial-y-calificacion/design.md, "Repetir un pedido").
 *
 * No crea ni cobra nada, ni copia precios, ventana o folio: la app arma con esto el pedido en curso y la persona sigue el
 * recorrido normal, con una ventana nueva, el resumen con los precios de hoy y su pago (POST /api/pedidos, que vuelve a
 * validar todo). Lo que ya no vale se dice para que la app lo avise:
 *
 * - la lavandería ya no recibe pedidos si el usuario ya no la ve (suspendida, de baja o de una plaza que no opera;
 *   Lavanderia::visiblesParaElUsuario());
 * - el servicio ya no se ofrece si la lavandería ya no lo tiene activo, como en su perfil;
 * - una prenda ya no está si salió del catálogo o cambió de grupo (C-298 y C-299): vuelve aparte, con el nombre y las
 *   piezas que copió el pedido;
 * - una dirección ya no sirve si se borró o si ya no cae en la zona de servicio de la plaza de la lavandería
 *   (App\Direcciones\ZonaDeServicio): vuelve vacía, con su motivo.
 */
final class RepeticionDelPedido
{
    /** El pedido todavía no termina: no está en uno de los estados de config/pedidos.php, se_repite_en. */
    public const SIN_TERMINAR = 'pedido_sin_terminar';

    /** La dirección guardada de la que salió la copia ya se borró. */
    public const DIRECCION_BORRADA = 'direccion_borrada';

    public function __construct(
        private readonly Autorizacion $autorizacion,
        private readonly ZonaDeServicio $zona,
    ) {}

    /**
     * Si su dueño puede repetir el pedido: ya terminó (config/pedidos.php, se_repite_en). Espera cargado su estado.
     */
    public static function sePuede(Pedido $pedido): bool
    {
        return in_array($pedido->estado?->codigo, (array) config('pedidos.se_repite_en', []), true);
    }

    /**
     * Lo que se copia del pedido de la cuenta, con la forma de la API (App\Http\Controllers\Api\RepeticionesController).
     * Se llama con un pedido que se puede repetir (sePuede()).
     *
     * @return array<string, mixed>
     */
    public function paraLaApp(Usuario $usuario, Pedido $pedido, Request $peticion): array
    {
        $pedido->load([
            'lavanderia',
            'servicios' => fn ($servicios) => $servicios->with('tipo')->orderBy('id_pedido_servicios'),
            'prendas' => fn ($prendas) => $prendas->with('prenda')->orderBy('id_pedido_prendas'),
            'direcciones',
        ]);
        $lavanderia = $pedido->lavanderia;
        /** @var PedidoServicio $servicio */
        $servicio = $pedido->servicios->first();
        $codigo = $servicio->tipo->codigo;
        [$prendas, $yaNoEstan] = $pedido->prendas->partition(
            fn (PedidoPrenda $copia): bool => $copia->prenda?->activo === true
                && $copia->prenda->grupo === (PrendasDelPedido::GRUPO_POR_SERVICIO[$codigo] ?? null),
        );
        $direcciones = $this->direcciones($usuario, $pedido, $lavanderia, $peticion);

        return [
            'lavanderia' => [
                'id_publico' => $lavanderia->id_publico,
                'nombre' => $lavanderia->nombre,
                'recibe_pedidos' => Lavanderia::query()->visiblesParaElUsuario()->whereKey($lavanderia->getKey())->exists(),
            ],
            'servicio' => [
                'codigo' => $codigo,
                'nombre' => $servicio->tipo->nombre,
                'se_ofrece' => $lavanderia->servicios()
                    ->where('activo', true)
                    ->whereHas('tipo', fn (Builder $tipo) => $tipo->where('codigo', $codigo)->where('activo', true))
                    ->exists(),
            ],
            'kilos' => $servicio->cantidad_otras_prendas,
            'prendas' => $prendas->map(fn (PedidoPrenda $copia): array => [
                'prenda' => (new PrendaDelCatalogoResource($copia->prenda))->toArray($peticion),
                'piezas' => $copia->piezas,
            ])->values()->all(),
            'prendas_que_ya_no_estan' => $yaNoEstan->map(fn (PedidoPrenda $copia): array => [
                'nombre' => $copia->nombre,
                'variante' => $copia->variante,
                'piezas' => $copia->piezas,
            ])->values()->all(),
            ...$direcciones,
        ];
    }

    /**
     * La recogida y la entrega guardadas de las que salieron las copias del pedido, si siguen sirviendo para la
     * lavandería, y el motivo de cada una que ya no sirve.
     *
     * @return array{recogida: array<string, mixed>|null, entrega: array<string, mixed>|null, entrega_en_la_recogida: bool, direcciones_que_ya_no_sirven: array{recogida: string|null, entrega: string|null}}
     */
    private function direcciones(Usuario $usuario, Pedido $pedido, Lavanderia $lavanderia, Request $peticion): array
    {
        $copias = $pedido->direcciones->keyBy('tipo');
        $resultado = ['recogida' => null, 'entrega' => null];
        $motivos = ['recogida' => null, 'entrega' => null];
        $revisadas = [];

        foreach (['recogida' => PedidoDireccion::RECOLECCION, 'entrega' => PedidoDireccion::ENTREGA] as $campo => $tipo) {
            $id = $copias[$tipo]->id_direcciones;
            // Con la entrega en la misma dirección de la recogida, se revisa una vez.
            $revisadas[$id] ??= $this->revisar($usuario, $id, $lavanderia, $peticion);
            [$resultado[$campo], $motivos[$campo]] = $revisadas[$id];
        }

        return [
            ...$resultado,
            // Se entregó en la misma dirección de la recogida: la app no pide la entrega aparte.
            'entrega_en_la_recogida' => count($revisadas) === 1,
            'direcciones_que_ya_no_sirven' => $motivos,
        ];
    }

    /**
     * La dirección de la cuenta con la forma de la API, o su motivo si ya no sirve para la lavandería.
     *
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function revisar(Usuario $usuario, int $id, Lavanderia $lavanderia, Request $peticion): array
    {
        $direccion = $this->autorizacion->direccionesVisibles($usuario)
            ->conCoordenadas()
            ->with('municipio.entidadFederativa')
            ->whereKey($id)
            ->first();

        if ($direccion === null) {
            return [null, self::DIRECCION_BORRADA];
        }

        $motivo = $this->zona->motivoDeRechazo($direccion, $lavanderia);

        return $motivo === null ? [(new DireccionResource($direccion))->toArray($peticion), null] : [null, $motivo];
    }
}
