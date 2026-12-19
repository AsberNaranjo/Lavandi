<?php

namespace App\Cobro;

use App\Models\EventoPasarela;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * La pasarela simulada de local y de las pruebas: implementa la interfaz sin llamar a ningún proveedor
 * (openspec/changes/pago/design.md, decisiones 2 y 6; vault/formas-de-trabajo/ciclo-openspec-tdd.md). Solo existe en
 * local y en las pruebas (App\Cobro\Pasarelas).
 *
 * Se comporta como una pasarela de verdad en lo que el servidor necesita:
 * - cada petición va autenticada con la llave de la configuración, y sin llave no hay petición (pago-E17);
 * - cada aviso va firmado con esa llave, HMAC-SHA256 de su cuerpo en la cabecera X-Firma-Simulada, y uno sin esa firma
 *   no es auténtico (pago-E07);
 * - la orden lleva el monto del cobro y una referencia nueva, guarda el cobro en su metadata, y su checkout es la página
 *   de checkout de desarrollo del propio servidor, /desarrollo/pasarela/checkout/{orden}, con los botones de aprobar y
 *   rechazar;
 * - sus avisos traen, como los de Stripe (ADR-0024), el monto y el cobro de su orden, y pueden traer el método;
 * - una orden que ya cobró no se vuelve a abrir aunque su checkout haya vencido: otra orden cobraría dos veces
 *   (auditoria-ub-mode-2026-12-09.md, hallazgo I1);
 * - lleva sus propios libros: cada aviso de aprobado que manda es un pago que acreditó, con el monto de su orden, y la
 *   conciliación los lee con pagosDelPeriodo(), como leería los de la API de una pasarela real (segunda adenda del
 *   2026-11-22 de ADR-0010, decisión 6). Las pruebas pueden acreditar un pago distinto o quitar uno, para simular una
 *   diferencia (administracion-E21);
 * - reembolsa un cobro pagado con tarjeta, y como Stripe no reembolsa el efectivo de OXXO (pago-E24), tampoco el que se
 *   pagó en efectivo (pago-E16). Como Stripe con su llave de idempotencia, el mismo reembolso pedido dos veces devuelve
 *   el que ya hizo, y no hace otro (pago-E26). Las pruebas pueden dejarla sin responder a los reembolsos, como una
 *   pasarela caída; hacer el reembolso y perder la respuesta, como una falla a medias; o mandar el aviso del reembolso
 *   antes de responder, como puede pasar con Stripe;
 * - avisa de un reembolso que cambió, como refund.updated de Stripe (ADR-0024, adenda del 2026-12-15);
 * - tiene un cliente por cuenta, el mismo aunque se le pida dos veces, como Stripe con su llave de idempotencia, y sus
 *   tarjetas guardadas: las lista, las quita y, como la casilla de su checkout o su modo setup, guarda una de prueba
 *   (perfil-usuario-E07, E18 y E19; adenda del 2026-12-15 de ADR-0024, la de los métodos de pago). Su página para
 *   guardar una tarjeta es la de desarrollo del propio servidor, /desarrollo/pasarela/tarjeta/{cliente}.
 *
 * Las órdenes y los pagos de sus libros viven en la caché de la aplicación, no en la base: no son de la plataforma, sino
 * de la pasarela, y así duran entre una petición y otra en local, como los de una pasarela real. En las pruebas, la
 * caché es de memoria y nace vacía en cada una. Guarda en memoria las peticiones que recibe, para que las pruebas vean
 * qué le pidió el servidor y con qué llave. Es una sola instancia por aplicación: la misma que usa el servidor en una
 * prueba.
 */
#[Singleton]
final class PasarelaSimulada implements Pasarela
{
    /** El valor de pagos.pasarela y de eventos_pasarela.pasarela. */
    public const CODIGO = Pago::PASARELA_SIMULADA;

    /** La cabecera con la firma de cada aviso simulado. */
    public const CABECERA_DE_FIRMA = 'X-Firma-Simulada';

    /** Las órdenes que creó, con su monto y su cobro, en la caché. */
    private const ORDENES = 'pasarela-simulada:ordenes';

    /** Los pagos que acreditó, por orden, en la caché. */
    private const PAGOS = 'pasarela-simulada:pagos';

    /** Los reembolsos que hizo, por su llave de idempotencia, en la caché. */
    private const REEMBOLSOS = 'pasarela-simulada:reembolsos';

    /** Las órdenes cuya persona eligió pagar en efectivo y cuya ficha espera el pago, en la caché. */
    private const FICHAS = 'pasarela-simulada:fichas';

    /** Sus clientes, por el id_publico de la cuenta, en la caché. */
    private const CLIENTES = 'pasarela-simulada:clientes';

    /** El cliente de cada orden, en la caché. */
    private const CLIENTES_DE_LAS_ORDENES = 'pasarela-simulada:clientes-de-las-ordenes';

    /** Las tarjetas guardadas, por su referencia, con su cliente, en la caché. */
    private const TARJETAS = 'pasarela-simulada:tarjetas';

    /**
     * Las peticiones que recibió, en orden.
     *
     * @var list<array{operacion: string, autorizacion: string, orden?: string, monto?: string, pago?: string, desde?: string, hasta?: string, reembolso?: string, cliente?: string, cuenta?: string, tarjeta?: string}>
     */
    private array $peticiones = [];

    /** Si no responde a los reembolsos, como una pasarela caída. Solo para las pruebas. */
    private bool $sinReembolsos = false;

    /** Si hace el reembolso y su respuesta se pierde, como una falla a medias. Solo para las pruebas. */
    private bool $pierdeLaRespuesta = false;

    /** El estado con que responde a un reembolso: reembolsado, o pendiente si una prueba lo pide. */
    private string $estadoDeLaRespuesta = Reembolso::REEMBOLSADO;

    /**
     * Lo que pasa después de hacer el reembolso y antes de responder, como el aviso que llega primero. Solo para las
     * pruebas.
     *
     * @var (callable(Reembolso, string): void)|null
     */
    private $antesDeResponder = null;

    /**
     * Las órdenes cuyo checkout ya venció.
     *
     * @var array<string, true>
     */
    private array $vencidas = [];

    public function codigo(): string
    {
        return self::CODIGO;
    }

    public function crearOrden(Pago $cobro, string $idCliente): OrdenDePasarela
    {
        $autorizacion = $this->autorizacion();
        $orden = 'orden-simulada-'.Str::lower((string) Str::ulid());

        $this->peticiones[] = [
            'operacion' => 'crear_orden',
            'autorizacion' => $autorizacion,
            'orden' => $orden,
            'monto' => (string) $cobro->monto,
            'pago' => $cobro->id_publico,
            'cliente' => $idCliente,
        ];

        Cache::forever(self::ORDENES, [...$this->ordenes(), $orden => ['monto' => (string) $cobro->monto, 'pago' => $cobro->id_publico]]);
        Cache::forever(self::CLIENTES_DE_LAS_ORDENES, [...Cache::get(self::CLIENTES_DE_LAS_ORDENES, []), $orden => $idCliente]);

        return new OrdenDePasarela($orden, $this->urlDelCheckout($orden));
    }

    /**
     * El cliente de la cuenta: uno nuevo la primera vez y, después, el mismo, como Stripe con la llave de idempotencia de
     * la cuenta.
     */
    public function crearCliente(Usuario $cuenta): string
    {
        $this->peticiones[] = [
            'operacion' => 'crear_cliente',
            'autorizacion' => $this->autorizacion(),
            'cuenta' => $cuenta->id_publico,
        ];

        $clientes = Cache::get(self::CLIENTES, []);
        $cliente = $clientes[$cuenta->id_publico] ?? 'cliente-simulado-'.Str::lower((string) Str::ulid());
        Cache::forever(self::CLIENTES, [...$clientes, $cuenta->id_publico => $cliente]);

        return $cliente;
    }

    /**
     * La página de desarrollo del propio servidor donde se guarda una tarjeta de prueba en el cliente, como el modo setup
     * del checkout de Stripe.
     */
    public function checkoutParaGuardarTarjeta(string $idCliente): string
    {
        $this->peticiones[] = [
            'operacion' => 'checkout_para_guardar_tarjeta',
            'autorizacion' => $this->autorizacion(),
            'cliente' => $idCliente,
        ];

        return route('desarrollo.pasarela.tarjeta', $idCliente);
    }

    /**
     * Las tarjetas del cliente en sus libros, en el orden en que se guardaron.
     */
    public function tarjetasGuardadas(string $idCliente): array
    {
        $this->peticiones[] = [
            'operacion' => 'tarjetas_guardadas',
            'autorizacion' => $this->autorizacion(),
            'cliente' => $idCliente,
        ];

        $tarjetas = [];

        foreach (Cache::get(self::TARJETAS, []) as $id => $tarjeta) {
            if ($tarjeta['cliente'] === $idCliente) {
                $tarjetas[] = new TarjetaGuardada((string) $id, $tarjeta['marca'], $tarjeta['ultimos4'], $tarjeta['mes'], $tarjeta['anio']);
            }
        }

        return $tarjetas;
    }

    /**
     * La tarjeta deja sus libros, como el detach de Stripe.
     */
    public function quitarTarjeta(string $idTarjeta): void
    {
        $this->peticiones[] = [
            'operacion' => 'quitar_tarjeta',
            'autorizacion' => $this->autorizacion(),
            'tarjeta' => $idTarjeta,
        ];

        $tarjetas = Cache::get(self::TARJETAS, []);
        unset($tarjetas[$idTarjeta]);

        Cache::forever(self::TARJETAS, $tarjetas);
    }

    /**
     * El cliente y sus tarjetas dejan sus libros, como el DELETE de Stripe. Uno que no tiene no falla.
     */
    public function borrarCliente(string $idCliente): void
    {
        $this->peticiones[] = [
            'operacion' => 'borrar_cliente',
            'autorizacion' => $this->autorizacion(),
            'cliente' => $idCliente,
        ];

        Cache::forever(self::CLIENTES, array_filter(Cache::get(self::CLIENTES, []), fn (string $cliente): bool => $cliente !== $idCliente));
        Cache::forever(self::TARJETAS, array_filter(Cache::get(self::TARJETAS, []), fn (array $tarjeta): bool => $tarjeta['cliente'] !== $idCliente));
    }

    /**
     * Guarda en el cliente una tarjeta de prueba, con una referencia nueva, como la casilla del checkout de Stripe o su
     * modo setup. Para las pruebas y las páginas de desarrollo. No es una petición del servidor: es lo que hace la
     * persona en la página de la pasarela.
     */
    public function guardarTarjeta(
        string $idCliente,
        string $marca = 'visa',
        string $ultimos4 = '4242',
        int $mes = 12,
        int $anio = 2034,
    ): TarjetaGuardada {
        $id = 'tarjeta-simulada-'.Str::lower((string) Str::ulid());

        Cache::forever(self::TARJETAS, [...Cache::get(self::TARJETAS, []), $id => [
            'cliente' => $idCliente,
            'marca' => $marca,
            'ultimos4' => $ultimos4,
            'mes' => $mes,
            'anio' => $anio,
        ]]);

        return new TarjetaGuardada($id, $marca, $ultimos4, $mes, $anio);
    }

    /**
     * El cliente de una orden suya, o null si no es suya. Para la página de checkout de desarrollo.
     */
    public function clienteDeLaOrden(string $idOrden): ?string
    {
        return Cache::get(self::CLIENTES_DE_LAS_ORDENES, [])[$idOrden] ?? null;
    }

    /**
     * Si el cliente es suyo. Para la página de desarrollo que guarda una tarjeta.
     */
    public function esSuCliente(string $idCliente): bool
    {
        return in_array($idCliente, Cache::get(self::CLIENTES, []), true);
    }

    /**
     * El checkout de la orden sigue vigente mientras una prueba no lo venza con vencer(). Una orden que ya cobró, con su
     * pago en los libros, no abre otra aunque haya vencido (hallazgo I1).
     *
     * @throws CobroQueNoSePaga si la orden ya cobró
     */
    public function checkoutVigente(string $idOrden): ?string
    {
        $this->peticiones[] = [
            'operacion' => 'consultar_orden',
            'autorizacion' => $this->autorizacion(),
            'orden' => $idOrden,
        ];

        if (array_key_exists($idOrden, $this->pagos())) {
            throw CobroQueNoSePaga::pagoPorConfirmar();
        }

        return isset($this->vencidas[$idOrden]) ? null : $this->urlDelCheckout($idOrden);
    }

    /**
     * Una orden con su pago en los libros va en camino; una con su ficha de efectivo, espera el pago en la tienda; las
     * demás, sin completar (pago-E33).
     */
    public function estadoDeLaOrden(string $idOrden): string
    {
        $this->peticiones[] = [
            'operacion' => 'consultar_estado',
            'autorizacion' => $this->autorizacion(),
            'orden' => $idOrden,
        ];

        return match (true) {
            array_key_exists($idOrden, $this->pagos()) => EstadoDeLaOrden::PAGO_EN_CAMINO,
            array_key_exists($idOrden, Cache::get(self::FICHAS, [])) => EstadoDeLaOrden::PAGO_EN_TIENDA,
            default => EstadoDeLaOrden::SIN_COMPLETAR,
        };
    }

    /**
     * La persona eligió pagar en efectivo en el checkout de la orden y su ficha espera el pago en la tienda, como el vale
     * de OXXO de Stripe (pago-E12 y pago-E33). Para las pruebas y la página de checkout de desarrollo.
     */
    public function generarFicha(string $idOrden): void
    {
        Cache::forever(self::FICHAS, [...Cache::get(self::FICHAS, []), $idOrden => true]);
    }

    /**
     * Un aviso simulado es auténtico si trae en su cabecera la firma de su cuerpo exacto con la llave de la
     * configuración. Se compara en tiempo constante.
     */
    public function esAutentico(string $cuerpo, array $cabeceras): bool
    {
        $firma = $cabeceras[strtolower(self::CABECERA_DE_FIRMA)] ?? '';

        return $firma !== '' && hash_equals($this->firma($cuerpo), $firma);
    }

    /**
     * El aviso simulado es JSON, { "id": …, "tipo": "pago.aprobado", "orden": …, "pago": …, "monto": …, "metodo": …,
     * "creado_en": … }: pago.aprobado, pago.rechazado y pago.vencido se traducen a su evento; cualquier otro tipo es otro.
     * pago, monto y metodo van si el aviso los trae.
     *
     * El de un reembolso, { "id": …, "tipo": "reembolso.actualizado", "id_reembolso": …, "estado": …, "pago": …,
     * "reembolso": …, "monto": … }, se traduce a reembolso si trae su referencia y un estado de reembolsos.estado; si no,
     * es otro.
     */
    public function traducir(string $cuerpo): AvisoDePasarela
    {
        $contenido = json_decode($cuerpo, true);

        if (! is_array($contenido) || ! is_string($contenido['id'] ?? null) || $contenido['id'] === '') {
            throw new AvisoNoReconocido('El aviso simulado no es JSON o no trae su identificador.');
        }

        $tipo = match ($contenido['tipo'] ?? null) {
            'pago.aprobado' => EventoPasarela::APROBADO,
            'pago.rechazado' => EventoPasarela::RECHAZADO,
            'pago.vencido' => EventoPasarela::VENCIDO,
            default => EventoPasarela::OTRO,
        };

        $texto = fn (string $llave): ?string => is_string($contenido[$llave] ?? null) ? $contenido[$llave] : null;
        $metodo = $texto('metodo');
        $reembolso = ($contenido['tipo'] ?? null) === 'reembolso.actualizado'
            ? self::reembolsoDelAviso($texto('id_reembolso'), $texto('estado'))
            : null;

        return new AvisoDePasarela(
            $contenido['id'],
            $reembolso === null ? $tipo : EventoPasarela::REEMBOLSO,
            $texto('orden'),
            $contenido,
            idPago: $texto('pago'),
            monto: $texto('monto'),
            metodo: in_array($metodo, [Pago::TARJETA, Pago::EFECTIVO], true) ? $metodo : null,
            reembolso: $reembolso,
            idReembolso: $reembolso === null ? null : $texto('reembolso'),
        );
    }

    /**
     * El reembolso de un aviso simulado, si trae su referencia y uno de los estados de reembolsos.estado.
     */
    private static function reembolsoDelAviso(?string $referencia, ?string $estado): ?ReembolsoDePasarela
    {
        $estados = [Reembolso::PENDIENTE, Reembolso::REEMBOLSADO, Reembolso::FALLIDO];

        return $referencia !== null && $referencia !== '' && in_array($estado, $estados, true)
            ? new ReembolsoDePasarela($referencia, $estado)
            : null;
    }

    /**
     * Los pagos de sus libros acreditados entre esos dos instantes, los dos incluidos, del más nuevo al más antiguo.
     */
    public function pagosDelPeriodo(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $this->peticiones[] = [
            'operacion' => 'pagos_del_periodo',
            'autorizacion' => $this->autorizacion(),
            'desde' => $desde->utc()->toIso8601ZuluString(),
            'hasta' => $hasta->utc()->toIso8601ZuluString(),
        ];

        $movimientos = [];

        foreach ($this->pagos() as $orden => $pago) {
            $pagadoEn = CarbonImmutable::parse($pago['pagado_en']);

            if ($pagadoEn->betweenIncluded($desde, $hasta)) {
                $movimientos[] = new MovimientoDePasarela((string) $orden, $pago['monto'], $pago['comision'], $pagadoEn);
            }
        }

        usort($movimientos, fn (MovimientoDePasarela $uno, MovimientoDePasarela $otro): int => $otro->pagadoEn <=> $uno->pagadoEn);

        return $movimientos;
    }

    /**
     * Reembolsa el reembolso de un cobro pagado con tarjeta: queda reembolsado. Como Stripe, no reembolsa el efectivo
     * (pago-E24). Sin llave no hay petición (pago-E17). Lleva la misma llave de idempotencia que Stripe: si ya hizo ese
     * reembolso, devuelve el mismo y no hace otro (pago-E26).
     *
     * @throws ReembolsoNoAdmitido si el cobro se pagó en efectivo
     * @throws PasarelaNoDisponible sin llave, o si una prueba la dejó sin responder a los reembolsos o perdiendo la
     *                              respuesta
     */
    public function reembolsar(Reembolso $reembolso): ReembolsoDePasarela
    {
        $cobro = $reembolso->pago;

        // Como Stripe, lo rechaza antes de pedir nada: no llega ninguna petición.
        if ($cobro->metodo === Pago::EFECTIVO) {
            throw new ReembolsoNoAdmitido('La pasarela simulada, como Stripe, no reembolsa los pagos en efectivo.');
        }

        $this->peticiones[] = [
            'operacion' => 'reembolsar',
            'autorizacion' => $this->autorizacion(),
            'orden' => (string) $cobro->id_pasarela_orden,
            'monto' => (string) $reembolso->monto,
            'pago' => $cobro->id_publico,
            'reembolso' => (string) $reembolso->getKey(),
        ];

        if ($this->sinReembolsos) {
            throw new PasarelaNoDisponible('La pasarela simulada no respondió al reembolso.');
        }

        $llave = implode(':', ['reembolso', $cobro->id_publico, (string) $reembolso->getKey()]);
        $referencia = $this->reembolsosHechos()[$llave] ?? $this->hacerReembolso($llave);

        if ($this->pierdeLaRespuesta) {
            throw new PasarelaNoDisponible('La pasarela simulada hizo el reembolso, pero su respuesta se perdió.');
        }

        if ($this->antesDeResponder !== null) {
            ($this->antesDeResponder)($reembolso, $referencia);
        }

        return new ReembolsoDePasarela($referencia, $this->estadoDeLaRespuesta);
    }

    /**
     * Responde a los reembolsos que los recibió y todavía los procesa, como el pending de Stripe. Solo para las pruebas.
     */
    public function responderReembolsosPendientes(): void
    {
        $this->estadoDeLaRespuesta = Reembolso::PENDIENTE;
    }

    /**
     * Deja de responder a los reembolsos, como una pasarela caída. Solo para las pruebas.
     */
    public function sinResponderReembolsos(): void
    {
        $this->sinReembolsos = true;
    }

    /**
     * Hace los reembolsos, pero su respuesta se pierde, como una falla a medias. Solo para las pruebas.
     */
    public function perderLaRespuestaDeReembolsos(): void
    {
        $this->pierdeLaRespuesta = true;
    }

    /**
     * Lo que pasa después de hacer cada reembolso y antes de responder, con el reembolso y su referencia: el aviso que
     * llega antes que la respuesta. Solo para las pruebas.
     *
     * @param  callable(Reembolso, string): void  $antes
     */
    public function antesDeResponderElReembolso(callable $antes): void
    {
        $this->antesDeResponder = $antes;
    }

    /**
     * Los reembolsos que hizo, la referencia de cada uno por su llave de idempotencia.
     *
     * @return array<string, string>
     */
    public function reembolsosHechos(): array
    {
        return Cache::get(self::REEMBOLSOS, []);
    }

    /**
     * El aviso que mandaría la pasarela simulada de que ese reembolso quedó en ese estado, con su referencia, como
     * refund.updated de Stripe, con su cuerpo y su cabecera de firma (ADR-0024, adenda del 2026-12-15).
     *
     * @param  string  $estado  Reembolso::PENDIENTE, Reembolso::REEMBOLSADO o Reembolso::FALLIDO
     * @return array{cuerpo: string, cabeceras: array<string, string>}
     *
     * @throws PasarelaNoDisponible sin llave para firmarlo
     */
    public function avisoDeReembolso(Reembolso $reembolso, string $referencia, string $estado, ?string $idEvento = null): array
    {
        $cuerpo = (string) json_encode([
            'id' => $idEvento ?? 'evento-simulado-'.Str::lower((string) Str::ulid()),
            'tipo' => 'reembolso.actualizado',
            'id_reembolso' => $referencia,
            'estado' => $estado,
            'monto' => (string) $reembolso->monto,
            'pago' => $reembolso->pago->id_publico,
            'reembolso' => (string) $reembolso->getKey(),
            'creado_en' => now()->utc()->toIso8601ZuluString(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return ['cuerpo' => $cuerpo, 'cabeceras' => [self::CABECERA_DE_FIRMA => $this->firma($cuerpo)]];
    }

    /**
     * Hace un reembolso nuevo, con una referencia nueva, y lo anota en sus libros con su llave.
     */
    private function hacerReembolso(string $llave): string
    {
        $referencia = 'reembolso-simulado-'.Str::lower((string) Str::ulid());
        Cache::forever(self::REEMBOLSOS, [...$this->reembolsosHechos(), $llave => $referencia]);

        return $referencia;
    }

    /**
     * El aviso que mandaría la pasarela simulada para la orden, con su cuerpo y su cabecera de firma, para las pruebas y
     * las herramientas de desarrollo. Sin identificador, el aviso es nuevo. Si la orden es suya, el aviso trae su monto y
     * su cobro, como los de una pasarela real; lo que se pase en $datos los reemplaza. Un aviso de aprobado de una orden
     * suya es un pago que acreditó: si sus libros todavía no lo tienen, queda en ellos con el monto de la orden, a la hora
     * de ahora.
     *
     * @param  string  $tipo  aprobado, rechazado, vencido o cualquier otro, que se traduce a otro
     * @param  array<string, mixed>  $datos  lo que se agrega al cuerpo, como lo que mandaría una pasarela real
     * @return array{cuerpo: string, cabeceras: array<string, string>}
     *
     * @throws PasarelaNoDisponible sin llave para firmarlo
     */
    public function avisoSimulado(string $idOrden, string $tipo, ?string $idEvento = null, array $datos = []): array
    {
        $suya = $this->ordenes()[$idOrden] ?? null;

        $cuerpo = (string) json_encode([
            'id' => $idEvento ?? 'evento-simulado-'.Str::lower((string) Str::ulid()),
            'tipo' => 'pago.'.$tipo,
            'orden' => $idOrden,
            ...($suya ?? []),
            'creado_en' => now()->utc()->toIso8601ZuluString(),
            ...$datos,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $aviso = ['cuerpo' => $cuerpo, 'cabeceras' => [self::CABECERA_DE_FIRMA => $this->firma($cuerpo)]];

        if ($tipo === EventoPasarela::APROBADO && $suya !== null && ! array_key_exists($idOrden, $this->pagos())) {
            $this->acreditar($idOrden, $suya['monto']);
        }

        return $aviso;
    }

    /**
     * La pasarela acredita en sus libros el pago de la orden, por ese monto, a esa hora o a la de ahora, con su comisión
     * si la trae. Si la orden ya tenía un pago, lo reemplaza: uno por orden. Lo usan los avisos de aprobado y las pruebas
     * que simulan un pago que la plataforma no tiene o un monto distinto (administracion-E21).
     */
    public function acreditar(string $idOrden, string $monto, ?CarbonImmutable $pagadoEn = null, ?string $comision = null): void
    {
        Cache::forever(self::PAGOS, [...$this->pagos(), $idOrden => [
            'monto' => $monto,
            'comision' => $comision,
            'pagado_en' => ($pagadoEn ?? CarbonImmutable::now())->utc()->toIso8601ZuluString(),
        ]]);
    }

    /**
     * La pasarela ya no tiene el pago de la orden en sus libros, como un pago que nunca le llegó. Solo para las pruebas
     * (administracion-E21).
     */
    public function quitarPago(string $idOrden): void
    {
        $pagos = $this->pagos();
        unset($pagos[$idOrden]);

        Cache::forever(self::PAGOS, $pagos);
    }

    /**
     * Vence el checkout de la orden, como cuando una pasarela real lo da por caducado. Solo para las pruebas.
     */
    public function vencer(string $idOrden): void
    {
        $this->vencidas[$idOrden] = true;
    }

    /**
     * Las peticiones que recibió, para las pruebas.
     *
     * @return list<array{operacion: string, autorizacion: string, orden?: string, monto?: string, pago?: string, desde?: string, hasta?: string, reembolso?: string, cliente?: string, cuenta?: string, tarjeta?: string}>
     */
    public function peticiones(): array
    {
        return $this->peticiones;
    }

    /**
     * Las órdenes que creó, con su monto y el id_publico de su cobro.
     *
     * @return array<string, array{monto: string, pago: string}>
     */
    private function ordenes(): array
    {
        return Cache::get(self::ORDENES, []);
    }

    /**
     * Los pagos de sus libros, por orden.
     *
     * @return array<string, array{monto: string, comision: string|null, pagado_en: string}>
     */
    private function pagos(): array
    {
        return Cache::get(self::PAGOS, []);
    }

    /**
     * La cabecera con que se autentica cada petición: la llave de la configuración del entorno, como la privada de una
     * pasarela real.
     *
     * @throws PasarelaNoDisponible sin llave
     */
    private function autorizacion(): string
    {
        return 'Bearer '.$this->llave();
    }

    /**
     * @throws PasarelaNoDisponible sin llave
     */
    private function llave(): string
    {
        $llave = (string) config('pasarela.simulada.llave');

        if ($llave === '') {
            throw new PasarelaNoDisponible('Falta la llave de la pasarela simulada (PASARELA_SIMULADA_LLAVE).');
        }

        return $llave;
    }

    /**
     * La firma del aviso: HMAC-SHA256 del cuerpo con la llave de la configuración, como firman sus avisos las pasarelas
     * reales.
     *
     * @throws PasarelaNoDisponible sin llave
     */
    private function firma(string $cuerpo): string
    {
        return hash_hmac('sha256', $cuerpo, $this->llave());
    }

    private function urlDelCheckout(string $orden): string
    {
        return route('desarrollo.pasarela.checkout', $orden);
    }
}
