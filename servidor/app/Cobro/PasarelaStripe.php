<?php

namespace App\Cobro;

use App\Models\EventoPasarela;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * La pasarela de Stripe (ADR-0024), la que reemplaza a Conekta por la Orden de Cambio que Arthur declara autorizada
 * (C-254, C-277), detrás de la interfaz neutral del componente cobro (openspec/changes/pago/design.md, decisión 2). Habla
 * con su API REST por el cliente HTTP de Laravel, sin su SDK, autenticada con la llave secreta del entorno (pago-E17;
 * ADR-0012).
 *
 * - El cobro se paga en una sesión de Checkout alojada por Stripe, en pesos, por el monto del cobro en centavos, con
 *   tarjeta y OXXO: la persona elige en la página de Stripe. La tarjeta se escribe ahí, nunca en la plataforma (pago-E02;
 *   NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3).
 * - El pago se da por bueno solo con su aviso firmado (pago-E07 y pago-E09). El de OXXO es diferido: la sesión se
 *   completa al generar el vale y el pago llega después, con su propio aviso.
 * - Lo que se sabe de su API es grado E, SIN VERIFICAR: sale de su documentación pública, consultada el 2026-12-12 (las
 *   páginas van en cada método). La tarea 3.3 de openspec/changes/pago/tasks.md lo comprueba en su sandbox.
 *
 * Existe en todos los entornos: si cobra en el sandbox o en producción lo dice la llave, no el código. En producción, una
 * llave de prueba no cobra, para que una tarjeta de prueba nunca confirme un pedido (publicacion-E14), como la simulada.
 */
final class PasarelaStripe implements Pasarela
{
    /** El valor de pagos.pasarela y de eventos_pasarela.pasarela. */
    public const CODIGO = Pago::PASARELA_STRIPE;

    /** La API de Stripe, la misma para el sandbox y para producción. */
    public const URL_DE_LA_API = 'https://api.stripe.com';

    /**
     * La versión de la API que se pide en la cabecera Stripe-Version: la de los ejemplos de su referencia el 2026-12-12
     * (docs.stripe.com/api/checkout/sessions/create). Los avisos llegan con la versión del endpoint de avisos, que se
     * crea con esta misma (docs.stripe.com/webhooks, "Control de versiones de la API").
     */
    public const VERSION_DE_LA_API = '2026-11-18.endive';

    /**
     * Cuánto dura la sesión después del bloque de 10 minutos en que se pide: entre 60 y 70 minutos. Stripe acepta de 30
     * minutos a 24 horas (grado E, /api/checkout/sessions/create, expires_at). Corta, como la de Conekta (decisión 30 de
     * design.md), porque una sesión abierta se puede pagar aunque el cobro ya no la espere.
     */
    public const VIGENCIA_DEL_CHECKOUT_EN_MINUTOS = 60;

    /**
     * El bloque de tiempo de la llave de idempotencia: el mismo cobro con la misma orden anterior, pedido dos veces en el
     * mismo bloque, manda la misma llave y el mismo cuerpo, y Stripe devuelve la misma sesión en lugar de crear otra
     * (auditoria-ub-mode-2026-12-09.md, hallazgo I15). Stripe guarda la llave al menos 24 horas y exige el mismo cuerpo
     * (grado E, /api/idempotent_requests).
     */
    public const BLOQUE_DE_LA_LLAVE_EN_MINUTOS = 10;

    /**
     * Cuánto puede distar la firma de un aviso de la hora del servidor: 5 minutos, la tolerancia de las bibliotecas de
     * Stripe (grado E, /webhooks, "Cómo prevenir ataques de reproducción").
     */
    public const TOLERANCIA_DE_LA_FIRMA_EN_SEGUNDOS = 300;

    /**
     * Los métodos que se ofrecen en la sesión: tarjeta y OXXO (NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A
     * #10). allowed_payment_method_types filtra los que la cuenta tiene activos en su Dashboard (grado E,
     * /api/checkout/sessions/create): OXXO se activa ahí, y solo en cuentas de México y en pesos
     * (/payments/oxxo/accept-a-payment?payment-ui=checkout).
     */
    private const METODOS = ['card', 'oxxo'];

    /**
     * Los días que puede durar un vale de OXXO: de 1 a 7; sin expires_after_days, 5 (grado E,
     * /payments/oxxo/accept-a-payment?payment-ui=checkout). No se fija: cuándo vence la referencia lo deciden DD-012 y
     * DD-056 (pago-E20). Aquí solo acota cuánto lee hacia atrás la conciliación.
     */
    private const DIAS_MAXIMOS_DEL_VALE = 7;

    /** El concepto de la sesión que muestra el checkout. No lleva la marca (CLAUDE.md §5). */
    private const CONCEPTO = 'Pedido de lavandería';

    /** El idioma del checkout: español de Latinoamérica (grado E, /api/checkout/sessions/create, locale). */
    private const IDIOMA = 'es-419';

    /** Cuántas sesiones se piden por página para conciliar: el máximo que acepta Stripe (grado E, /api/pagination). */
    private const SESIONES_POR_PAGINA = 100;

    /** Lo que se expande de cada sesión para conciliar: hasta el movimiento del saldo de su cargo, cuatro niveles. */
    private const EXPANDIR_PARA_CONCILIAR = 'data.payment_intent.latest_charge.balance_transaction';

    /** Los estados del intento de pago en que el pago ya está hecho o en camino: no se abre otra sesión (I1). */
    private const PAGO_EN_CAMINO = ['succeeded', 'processing'];

    /**
     * Los avisos de un reembolso que se traducen: el que se creó, el que cambió y el que falló. Su objeto es el reembolso
     * (grado E, docs.stripe.com/api/events/types, consultada el 2026-12-15: refund.created, "Occurs whenever a refund is
     * created"; refund.updated, "Occurs whenever a refund is updated"; refund.failed, "Occurs whenever a refund has
     * failed"). charge.refund.updated no: solo llega "on selected payment methods", y refund.updated los cubre todos.
     */
    private const AVISOS_DE_REEMBOLSO = ['refund.created', 'refund.updated', 'refund.failed'];

    /**
     * Los avisos a los que se suscribe el endpoint de avisos de Stripe, en su Dashboard, y los que se piden a
     * `stripe listen --events` en la máquina: los cinco del cobro (ADR-0024, decisión 3) y los tres del reembolso (adenda
     * del 2026-12-15). Uno que no está aquí se guarda como otro y no cambia nada.
     */
    public const AVISOS_ESPERADOS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'checkout.session.async_payment_failed',
        'checkout.session.expired',
        'payment_intent.payment_failed',
        ...self::AVISOS_DE_REEMBOLSO,
    ];

    /** Cuánto se espera a Stripe, en segundos. */
    private const ESPERA_PARA_CONECTAR = 5;

    private const ESPERA_DE_LA_RESPUESTA = 20;

    public function __construct(private readonly DireccionDeRegreso $regreso) {}

    public function codigo(): string
    {
        return self::CODIGO;
    }

    /**
     * POST /v1/checkout/sessions, con su llave de idempotencia: la sesión por el monto del cobro. Devuelve su id, que se
     * guarda como la orden del cobro, y su URL (grado E, /api/checkout/sessions/create).
     */
    public function crearOrden(Pago $cobro, string $idCliente): OrdenDePasarela
    {
        $bloque = $this->bloqueDeAhora();

        $respuesta = $this->enviar('crear la sesión', fn (PendingRequest $api): Response => $api
            ->asForm()
            ->withHeaders(['Idempotency-Key' => $this->llaveDeIdempotencia($cobro, $bloque)])
            ->post('/v1/checkout/sessions', $this->sesion($cobro, $idCliente, $bloque)));

        $id = $respuesta->json('id');
        $url = $respuesta->json('url');

        if (! is_string($id) || $id === '' || ! is_string($url) || $url === '') {
            throw new PasarelaNoDisponible('Stripe no devolvió la sesión con su URL.');
        }

        return new OrdenDePasarela($id, $url);
    }

    /**
     * POST /v1/customers con el correo de la cuenta y su id_publico en la metadata, y una llave de idempotencia de la
     * cuenta: pedirlo otra vez dentro de las 24 horas en que Stripe guarda la llave devuelve el mismo cliente (grado E,
     * /api/customers/create y /api/idempotent_requests, consultadas el 2026-12-15, SIN VERIFICAR). Después de eso, lo
     * que evita un segundo cliente es la fila de clientes_pasarela (App\Cobro\ClienteDeLaCuenta).
     */
    public function crearCliente(Usuario $cuenta): string
    {
        $respuesta = $this->enviar('crear el cliente', fn (PendingRequest $api): Response => $api
            ->asForm()
            ->withHeaders(['Idempotency-Key' => 'cliente:'.$cuenta->id_publico])
            ->post('/v1/customers', [
                'email' => $cuenta->correo,
                'metadata' => ['cuenta' => $cuenta->id_publico],
            ]));

        return self::textoNoVacio($respuesta->json('id'))
            ?? throw new PasarelaNoDisponible('Stripe no devolvió el cliente.');
    }

    /**
     * POST /v1/checkout/sessions en modo setup: una página de Stripe donde la persona escribe una tarjeta para guardarla en
     * su cliente, sin cobrarle (grado E, /payments/checkout/save-and-reuse y /api/checkout/sessions/create, consultadas
     * el 2026-12-15, SIN VERIFICAR):
     *
     * - solo tarjeta (allowed_payment_method_types), en pesos: currency la pide el modo setup cuando no van los métodos, y
     *   va igual por si acaso;
     * - payment_method_data.allow_redisplay=always, para que el checkout del siguiente cobro la muestre: sin él, Checkout
     *   decide el valor, y solo muestra las que tienen always;
     * - cuándo vence, como la del cobro, y las páginas de regreso del servidor con tarjeta=nueva.
     *
     * Sin llave de idempotencia: no cobra nada, y con ella un segundo intento en el mismo bloque recibiría la sesión ya
     * completada.
     */
    public function checkoutParaGuardarTarjeta(string $idCliente): string
    {
        $respuesta = $this->enviar('crear la sesión para guardar la tarjeta', fn (PendingRequest $api): Response => $api
            ->asForm()
            ->post('/v1/checkout/sessions', [
                'mode' => 'setup',
                'currency' => 'mxn',
                'customer' => $idCliente,
                'allowed_payment_method_types' => ['card'],
                'payment_method_data' => ['allow_redisplay' => 'always'],
                'locale' => self::IDIOMA,
                'expires_at' => CarbonImmutable::now()->addMinutes(self::VIGENCIA_DEL_CHECKOUT_EN_MINUTOS)->getTimestamp(),
                'success_url' => $this->regreso->paginaDeLaTarjeta('exito'),
                'cancel_url' => $this->regreso->paginaDeLaTarjeta('error'),
            ]));

        return self::textoNoVacio($respuesta->json('url'))
            ?? throw new PasarelaNoDisponible('Stripe no devolvió la sesión para guardar la tarjeta.');
    }

    /**
     * GET /v1/customers/{id}/payment_methods?type=card, hasta 100: las tarjetas del cliente, con su marca, sus últimos
     * cuatro y su vencimiento (grado E, /api/payment_methods/customer_list, consultada el 2026-12-15, SIN VERIFICAR). Un
     * cliente que Stripe no tiene responde 404: ninguna. Una que no trae esos datos completos no se muestra.
     */
    public function tarjetasGuardadas(string $idCliente): array
    {
        $respuesta = $this->enviar(
            'leer las tarjetas guardadas',
            fn (PendingRequest $api): Response => $api->get('/v1/customers/'.rawurlencode($idCliente).'/payment_methods', [
                'type' => 'card',
                'limit' => self::SESIONES_POR_PAGINA,
            ]),
            seAceptaQueNoExista: true,
        );

        if ($respuesta->notFound()) {
            return [];
        }

        $metodos = array_filter((array) $respuesta->json('data'), is_array(...));

        return array_values(array_filter(array_map(self::tarjetaDe(...), $metodos)));
    }

    /**
     * POST /v1/payment_methods/{id}/detach: la tarjeta deja su cliente, para siempre; ya no se puede usar ni volver a
     * ligar (grado E, /api/payment_methods/detach, consultada el 2026-12-15, SIN VERIFICAR).
     */
    public function quitarTarjeta(string $idTarjeta): void
    {
        $this->enviar('quitar la tarjeta', fn (PendingRequest $api): Response => $api
            ->asForm()
            ->post('/v1/payment_methods/'.rawurlencode($idTarjeta).'/detach'));
    }

    /**
     * DELETE /v1/customers/{id}: Stripe borra el cliente y deja de poder cobrarle con sus tarjetas guardadas (grado E,
     * docs.stripe.com/api/customers/delete, conocimiento de Claude sin consulta de hoy, SIN VERIFICAR). Si Stripe ya no lo
     * tiene responde 404, y cuenta como borrado: así, reintentar una baja que no terminó no se queda atorada.
     */
    public function borrarCliente(string $idCliente): void
    {
        $this->enviar(
            'borrar el cliente',
            fn (PendingRequest $api): Response => $api->delete('/v1/customers/'.rawurlencode($idCliente)),
            seAceptaQueNoExista: true,
        );
    }

    /**
     * La tarjeta de un método de pago de la lista: su id, y de su card, brand, last4, exp_month y exp_year. Uno al que le
     * falte alguno, ninguna.
     *
     * @param  array<array-key, mixed>  $metodo
     */
    private static function tarjetaDe(array $metodo): ?TarjetaGuardada
    {
        $id = self::textoNoVacio($metodo['id'] ?? null);
        $tarjeta = is_array($metodo['card'] ?? null) ? $metodo['card'] : [];
        $marca = self::textoNoVacio($tarjeta['brand'] ?? null);
        $ultimos4 = self::textoNoVacio($tarjeta['last4'] ?? null);
        $mes = $tarjeta['exp_month'] ?? null;
        $anio = $tarjeta['exp_year'] ?? null;

        return $id !== null && $marca !== null && $ultimos4 !== null && is_int($mes) && is_int($anio)
            ? new TarjetaGuardada($id, $marca, $ultimos4, $mes, $anio)
            : null;
    }

    /**
     * GET /v1/checkout/sessions/{id} con su intento de pago: primero, si ya se pagó o el pago va en camino, no se abre
     * otra (hallazgo I1); después, la URL de la sesión mientras siga abierta y sin vencer, o la del vale de OXXO que espera
     * el pago. Una sesión vencida, completa sin pago que espere, o que Stripe no tiene, no se vuelve a abrir (grado E,
     * /api/checkout/sessions/object: url "solo está presente cuando la sesión está activa"; /api/payment_intents/object,
     * next_action.oxxo_display_details).
     */
    public function checkoutVigente(string $idOrden): ?string
    {
        $respuesta = $this->sesionConSuIntento($idOrden);

        if ($respuesta->notFound()) {
            return null;
        }

        if (self::pagoEnCamino($respuesta)) {
            throw CobroQueNoSePaga::pagoPorConfirmar();
        }

        return $respuesta->json('status') === 'open'
            ? $this->siSigueVigente($respuesta->json('url'), $respuesta->json('expires_at'))
            : $this->valeQueEspera($respuesta->json('payment_intent'));
    }

    /**
     * La misma sesión que checkoutVigente(), leída para la espera del pago (pago-E33): pagada o con su pago en camino; un
     * vale de OXXO que espera el pago en una sesión completa; o, si no, sin completar: la sesión sigue abierta, venció o
     * Stripe no la tiene (grado E, /api/checkout/sessions/object y /api/payment_intents/object).
     */
    public function estadoDeLaOrden(string $idOrden): string
    {
        $respuesta = $this->sesionConSuIntento($idOrden);

        if ($respuesta->notFound()) {
            return EstadoDeLaOrden::SIN_COMPLETAR;
        }

        if (self::pagoEnCamino($respuesta)) {
            return EstadoDeLaOrden::PAGO_EN_CAMINO;
        }

        return $respuesta->json('status') === 'complete' && $this->valeQueEspera($respuesta->json('payment_intent')) !== null
            ? EstadoDeLaOrden::PAGO_EN_TIENDA
            : EstadoDeLaOrden::SIN_COMPLETAR;
    }

    /**
     * GET /v1/checkout/sessions/{id} con su intento de pago expandido. Una sesión que Stripe no tiene responde 404.
     */
    private function sesionConSuIntento(string $idOrden): Response
    {
        return $this->enviar(
            'consultar la sesión',
            fn (PendingRequest $api): Response => $api->get('/v1/checkout/sessions/'.rawurlencode($idOrden), ['expand' => ['payment_intent']]),
            seAceptaQueNoExista: true,
        );
    }

    /**
     * Si la sesión ya se pagó o su pago va en camino, aunque su aviso no haya llegado (hallazgo I1).
     */
    private static function pagoEnCamino(Response $sesion): bool
    {
        return in_array($sesion->json('payment_status'), ['paid', 'no_payment_required'], true)
            || in_array($sesion->json('payment_intent.status'), self::PAGO_EN_CAMINO, true);
    }

    /**
     * Stripe firma cada aviso en la cabecera Stripe-Signature: "t=<segundos>,v1=<firma>[,v1=…][,…]". La firma es el
     * HMAC-SHA256 de "<t>.<cuerpo exacto>" con la llave de avisos del endpoint, en hexadecimal. Es auténtico si alguna v1
     * coincide, comparada en tiempo constante, y su t dista de la hora del servidor a lo más la tolerancia. Las demás
     * entradas (v0, de prueba; secret, destination y payload, de depuración) no cuentan (grado E, /webhooks, "Haz la
     * verificación manual de las firmas de webhook", consultada el 2026-12-12).
     *
     * @throws PasarelaNoDisponible sin la llave de avisos
     */
    public function esAutentico(string $cuerpo, array $cabeceras): bool
    {
        $llave = $this->llave('llave_avisos', 'PASARELA_STRIPE_LLAVE_AVISOS');
        [$instante, $firmas] = self::entradasDeLaFirma($cabeceras['stripe-signature'] ?? '');

        if ($instante === null || $firmas === []) {
            return false;
        }

        $esperada = hash_hmac('sha256', $instante.'.'.$cuerpo, $llave);
        $coincide = array_filter($firmas, fn (string $firma): bool => hash_equals($esperada, $firma)) !== [];

        return $coincide && abs(CarbonImmutable::now()->getTimestamp() - $instante) <= self::TOLERANCIA_DE_LA_FIRMA_EN_SEGUNDOS;
    }

    /**
     * El aviso de Stripe es un evento, { "id": "evt_…", "type": …, "data": { "object": … } } (grado E,
     * /api/events/object). Se traducen los del Checkout que pide escuchar su guía de OXXO
     * (/payments/oxxo/accept-a-payment?payment-ui=checkout) y el del intento de pago que falla:
     *
     * - checkout.session.completed: aprobado, con tarjeta, si la sesión ya está pagada; si no, es un vale de OXXO que
     *   espera el pago, y es otro;
     * - checkout.session.async_payment_succeeded: aprobado, en efectivo: la persona pagó su vale;
     * - checkout.session.async_payment_failed: vencido: el vale de OXXO venció sin pagarse;
     * - checkout.session.expired: vencido: la sesión venció sin completarse;
     * - payment_intent.payment_failed: rechazado: un intento de pago falló. No trae la sesión; trae el cobro en su
     *   metadata;
     * - refund.created, refund.updated y refund.failed: reembolso, con su referencia, su estado traducido como en
     *   reembolsar(), su monto, y el cobro y el reembolso de su metadata (adenda del 2026-12-15 de ADR-0024; pago-E26);
     * - cualquier otro: otro, se guarda y no cambia el cobro.
     *
     * Con los métodos que se ofrecen, tarjeta y OXXO, el único diferido es OXXO: por eso el aprobado de la sesión
     * completada es con tarjeta y el del pago diferido es en efectivo. El monto es el amount_total de la sesión, o el
     * amount del intento de pago, en pesos.
     */
    public function traducir(string $cuerpo): AvisoDePasarela
    {
        $contenido = json_decode($cuerpo, true);

        if (! is_array($contenido) || ! is_string($contenido['id'] ?? null) || $contenido['id'] === '' || ! is_string($contenido['type'] ?? null)) {
            throw new AvisoNoReconocido('El aviso de Stripe no es JSON o no trae su id y su type.');
        }

        $objeto = is_array($contenido['data']['object'] ?? null) ? $contenido['data']['object'] : [];

        if (in_array($contenido['type'], self::AVISOS_DE_REEMBOLSO, true) && ($objeto['object'] ?? null) === 'refund') {
            return self::avisoDeReembolso($contenido, $objeto);
        }

        $pagada = ($objeto['payment_status'] ?? null) === 'paid';

        [$tipo, $metodo] = match ($contenido['type']) {
            'checkout.session.completed' => $pagada ? [EventoPasarela::APROBADO, Pago::TARJETA] : [EventoPasarela::OTRO, null],
            'checkout.session.async_payment_succeeded' => [EventoPasarela::APROBADO, Pago::EFECTIVO],
            'checkout.session.async_payment_failed', 'checkout.session.expired' => [EventoPasarela::VENCIDO, null],
            'payment_intent.payment_failed' => [EventoPasarela::RECHAZADO, null],
            default => [EventoPasarela::OTRO, null],
        };

        $esSesion = ($objeto['object'] ?? null) === 'checkout.session';
        $centavos = $esSesion ? ($objeto['amount_total'] ?? null) : ($objeto['amount'] ?? null);

        return new AvisoDePasarela(
            $contenido['id'],
            $tipo,
            $esSesion ? self::textoNoVacio($objeto['id'] ?? null) : null,
            $contenido,
            idPago: self::textoNoVacio($objeto['metadata']['pago'] ?? null),
            monto: is_int($centavos) ? self::pesos($centavos) : null,
            metodo: $metodo,
        );
    }

    /**
     * GET /v1/checkout/sessions?status=complete, por cursor, con su intento de pago, su cargo y su movimiento del saldo
     * expandidos: Stripe no filtra por la fecha del pago, así que se piden de la más nueva hacia atrás, de 100 en 100, y
     * el corte por fecha lo hace el servidor (segunda adenda del 2026-11-22 de ADR-0010, decisión 6, que sigue en
     * ADR-0024). Las listas van en orden cronológico inverso y la página siguiente se pide con starting_after igual al id
     * de la última (grado E, /api/checkout/sessions/list y /api/pagination).
     *
     * Se para cuando Stripe no tiene más, o cuando la última sesión de la página se creó antes del inicio del periodo
     * menos lo más que puede tardar en pagarse: la vigencia de la sesión, su bloque y la de un vale de OXXO, un día más
     * porque el vale vence a las 23:59 de su último día.
     *
     * @throws PasarelaNoDisponible si falta la llave, Stripe no responde o repite el cursor
     */
    public function pagosDelPeriodo(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $limite = $desde
            ->subDays(self::DIAS_MAXIMOS_DEL_VALE + 1)
            ->subMinutes(self::VIGENCIA_DEL_CHECKOUT_EN_MINUTOS + self::BLOQUE_DE_LA_LLAVE_EN_MINUTOS)
            ->getTimestamp();
        $movimientos = [];
        $cursor = null;

        do {
            $pagina = $this->paginaDeSesiones($cursor);
            $sesiones = array_values(array_filter((array) $pagina->json('data'), is_array(...)));

            foreach ($sesiones as $sesion) {
                $movimiento = self::movimientoDe($sesion);

                if ($movimiento !== null && $movimiento->pagadoEn->betweenIncluded($desde, $hasta)) {
                    $movimientos[] = $movimiento;
                }
            }

            $ultima = $sesiones === [] ? [] : $sesiones[array_key_last($sesiones)];
            $siguiente = self::textoNoVacio($ultima['id'] ?? null);
            $hayMas = $pagina->json('has_more') === true;

            if ($hayMas && $siguiente !== null && $siguiente === $cursor) {
                throw new PasarelaNoDisponible('Stripe devolvió dos veces la misma página de sesiones.');
            }

            $cursor = $siguiente;
            $creadaEn = $ultima['created'] ?? null;
        } while ($hayMas && $cursor !== null && ! (is_int($creadaEn) && $creadaEn < $limite));

        usort($movimientos, fn (MovimientoDePasarela $uno, MovimientoDePasarela $otro): int => $otro->pagadoEn <=> $uno->pagadoEn);

        return $movimientos;
    }

    /**
     * El reembolso del cobro, al mismo medio con que se pagó (C-289; pago-E16): GET /v1/checkout/sessions/{id} para el
     * intento de pago de la sesión del cobro, y POST /v1/refunds con ese payment_intent, el monto del reembolso en
     * centavos, el motivo requested_by_customer, el cobro y el reembolso en su metadata, y una llave de idempotencia del
     * reembolso: pedirlo otra vez devuelve el mismo reembolso en lugar de crear otro (grado E, /api/refunds/create y
     * /api/idempotent_requests, consultadas el 2026-12-14). El estado de Stripe se traduce así (/api/refunds/object):
     *
     * - succeeded: reembolsado;
     * - pending y requires_action: pendiente, con su referencia;
     * - failed y canceled: fallido.
     *
     * Un cobro en efectivo no se le pide: Stripe no reembolsa los pagos de OXXO ("OXXO payments can't be refunded",
     * /payments/oxxo, "Reembolsos", consultada el 2026-12-14; pago-E24).
     *
     * @throws ReembolsoNoAdmitido si el cobro se pagó en efectivo
     * @throws PasarelaNoDisponible sin llave, sin sesión con su intento de pago, o si Stripe no responde o lo rechaza
     */
    public function reembolsar(Reembolso $reembolso): ReembolsoDePasarela
    {
        $cobro = $reembolso->pago;

        if ($cobro->metodo === Pago::EFECTIVO) {
            throw new ReembolsoNoAdmitido('Stripe no reembolsa los pagos de OXXO: se devuelve por otro medio (pago-E24).');
        }

        $intento = $this->intentoDePagoDeLaSesion($cobro);

        $respuesta = $this->enviar('crear el reembolso', fn (PendingRequest $api): Response => $api
            ->asForm()
            ->withHeaders(['Idempotency-Key' => implode(':', ['reembolso', $cobro->id_publico, (string) $reembolso->getKey()])])
            ->post('/v1/refunds', [
                'payment_intent' => $intento,
                'amount' => self::centavos((string) $reembolso->monto),
                'reason' => 'requested_by_customer',
                'metadata' => ['pago' => $cobro->id_publico, 'reembolso' => (string) $reembolso->getKey()],
            ]));

        $id = self::textoNoVacio($respuesta->json('id'));

        if ($id === null) {
            throw new PasarelaNoDisponible('Stripe no devolvió el reembolso.');
        }

        return new ReembolsoDePasarela($id, self::estadoDelReembolso($respuesta->json('status')));
    }

    /**
     * El estado de un reembolso de Stripe en reembolsos.estado (grado E, /api/refunds/object): succeeded es reembolsado;
     * failed y canceled, fallido; pending, requires_action y cualquier otro, pendiente.
     */
    private static function estadoDelReembolso(mixed $estado): string
    {
        return match ($estado) {
            'succeeded' => Reembolso::REEMBOLSADO,
            'failed', 'canceled' => Reembolso::FALLIDO,
            default => Reembolso::PENDIENTE,
        };
    }

    /**
     * El aviso de un reembolso: su referencia y su estado, el monto en pesos, y el cobro y el reembolso que la plataforma
     * guardó en su metadata al pedirlo. Uno sin referencia no se reconoce.
     *
     * @param  array<array-key, mixed>  $contenido
     * @param  array<array-key, mixed>  $reembolso
     *
     * @throws AvisoNoReconocido si el reembolso no trae su id
     */
    private static function avisoDeReembolso(array $contenido, array $reembolso): AvisoDePasarela
    {
        $id = self::textoNoVacio($reembolso['id'] ?? null)
            ?? throw new AvisoNoReconocido('El aviso del reembolso de Stripe no trae su id.');
        $metadata = is_array($reembolso['metadata'] ?? null) ? $reembolso['metadata'] : [];

        return new AvisoDePasarela(
            $contenido['id'],
            EventoPasarela::REEMBOLSO,
            null,
            $contenido,
            idPago: self::textoNoVacio($metadata['pago'] ?? null),
            monto: is_int($reembolso['amount'] ?? null) ? self::pesos($reembolso['amount']) : null,
            reembolso: new ReembolsoDePasarela($id, self::estadoDelReembolso($reembolso['status'] ?? null)),
            idReembolso: self::textoNoVacio($metadata['reembolso'] ?? null),
        );
    }

    /**
     * El intento de pago de la sesión del cobro: lo que reembolsa Stripe. La sesión completa lo trae como su id.
     *
     * @throws PasarelaNoDisponible si el cobro no tiene sesión, o la sesión no tiene intento de pago
     */
    private function intentoDePagoDeLaSesion(Pago $cobro): string
    {
        if ($cobro->id_pasarela_orden === null) {
            throw new PasarelaNoDisponible('El cobro no tiene una sesión de Stripe que reembolsar.');
        }

        $sesion = $this->enviar(
            'consultar la sesión que se reembolsa',
            fn (PendingRequest $api): Response => $api->get('/v1/checkout/sessions/'.rawurlencode($cobro->id_pasarela_orden)),
        );

        $intento = $sesion->json('payment_intent');
        // Si viniera expandido, su id.
        $intento = is_array($intento) ? ($intento['id'] ?? null) : $intento;

        return self::textoNoVacio($intento)
            ?? throw new PasarelaNoDisponible('La sesión de Stripe del cobro no tiene un intento de pago que reembolsar.');
    }

    /**
     * Una página de sesiones completas, desde el cursor.
     */
    private function paginaDeSesiones(?string $cursor): Response
    {
        $consulta = [
            'status' => 'complete',
            'limit' => self::SESIONES_POR_PAGINA,
            'expand' => [self::EXPANDIR_PARA_CONCILIAR],
            ...($cursor === null ? [] : ['starting_after' => $cursor]),
        ];

        return $this->enviar('leer las sesiones completas', fn (PendingRequest $api): Response => $api->get('/v1/checkout/sessions', $consulta));
    }

    /**
     * El pago de una sesión de la lista: la sesión pagada, con el cargo de su intento de pago. El monto es el del cargo;
     * la comisión y la fecha, las de su movimiento del saldo si viene, o la fecha del cargo si no. Una sesión sin pagar,
     * como un vale de OXXO que espera, no tiene movimiento; tampoco una pagada sin su cargo: si la plataforma la tiene
     * pagada, la conciliación lo muestra como un pago sin movimiento (administracion-E21).
     *
     * @param  array<array-key, mixed>  $sesion
     */
    private static function movimientoDe(array $sesion): ?MovimientoDePasarela
    {
        $id = self::textoNoVacio($sesion['id'] ?? null);
        $cargo = $sesion['payment_intent']['latest_charge'] ?? null;

        if ($id === null || ($sesion['payment_status'] ?? null) !== 'paid' || ! is_array($cargo) || ! is_int($cargo['amount'] ?? null)) {
            return null;
        }

        $saldo = is_array($cargo['balance_transaction'] ?? null) ? $cargo['balance_transaction'] : [];
        $comision = $saldo['fee'] ?? null;
        $pagadoEn = $saldo['created'] ?? $cargo['created'] ?? null;

        return is_int($pagadoEn) ? new MovimientoDePasarela(
            $id,
            self::pesos($cargo['amount']),
            is_int($comision) ? self::pesos($comision) : null,
            CarbonImmutable::createFromTimestamp($pagadoEn, 'UTC'),
        ) : null;
    }

    /**
     * La URL de la sesión abierta, si la trae y no ha pasado su expires_at.
     */
    private function siSigueVigente(mixed $url, mixed $venceEn): ?string
    {
        if (! is_string($url) || $url === '' || (is_int($venceEn) && $venceEn <= CarbonImmutable::now()->getTimestamp())) {
            return null;
        }

        return $url;
    }

    /**
     * La página del vale de OXXO de una sesión completa cuyo pago espera a la persona (requires_action), si no ha vencido.
     */
    private function valeQueEspera(mixed $intento): ?string
    {
        if (! is_array($intento) || ($intento['status'] ?? null) !== 'requires_action') {
            return null;
        }

        $vale = $intento['next_action']['oxxo_display_details'] ?? null;
        $venceEn = is_array($vale) ? ($vale['expires_after'] ?? null) : null;

        return is_array($vale) && ! (is_int($venceEn) && $venceEn <= CarbonImmutable::now()->getTimestamp())
            ? self::textoNoVacio($vale['hosted_voucher_url'] ?? null)
            : null;
    }

    /**
     * El cuerpo de la sesión, como formulario: modo de pago, un solo concepto por el monto del cobro en centavos y en
     * pesos, tarjeta y OXXO, el cliente de Stripe de la cuenta, la casilla para guardar la tarjeta, el idioma, cuándo
     * vence, las páginas de regreso del servidor y el cobro en la metadata de la sesión y de su intento de pago (grado E,
     * /api/checkout/sessions/create). Ningún dato de tarjeta.
     *
     * Con customer, Checkout toma el correo del cliente, que se creó con el de la cuenta, y lo muestra sin dejar cambiarlo;
     * customer_email ya no va (grado E, /api/checkout/sessions/create, customer). Con
     * saved_payment_method_options.payment_method_save=enabled, Checkout muestra la casilla para guardar la tarjeta; la
     * que se guarda queda con allow_redisplay=always y, por omisión, el siguiente checkout del mismo cliente muestra
     * solo esas (allow_redisplay_filters). El vale de OXXO no se guarda: es un pago en efectivo, cada uno con su
     * referencia (grado E, /payments/checkout/save-during-payment, consultada el 2026-12-15, SIN VERIFICAR).
     *
     * @return array<string, mixed>
     */
    private function sesion(Pago $cobro, string $idCliente, int $bloque): array
    {
        $metadata = ['pago' => $cobro->id_publico];

        return [
            'mode' => 'payment',
            'line_items' => [[
                'price_data' => ['currency' => 'mxn', 'unit_amount' => self::centavos((string) $cobro->monto), 'product_data' => ['name' => self::CONCEPTO]],
                'quantity' => 1,
            ]],
            'allowed_payment_method_types' => self::METODOS,
            'customer' => $idCliente,
            'saved_payment_method_options' => ['payment_method_save' => 'enabled'],
            'locale' => self::IDIOMA,
            'expires_at' => $bloque + (self::BLOQUE_DE_LA_LLAVE_EN_MINUTOS + self::VIGENCIA_DEL_CHECKOUT_EN_MINUTOS) * 60,
            'success_url' => $this->regreso->paginaDelServidor('exito', $cobro),
            'cancel_url' => $this->regreso->paginaDelServidor('error', $cobro),
            'metadata' => $metadata,
            'payment_intent_data' => ['metadata' => $metadata],
        ];
    }

    /**
     * La llave de idempotencia del cobro: su id_publico, la orden que tenía (otro intento es otra llave) y el bloque.
     */
    private function llaveDeIdempotencia(Pago $cobro, int $bloque): string
    {
        return implode(':', ['checkout', $cobro->id_publico, $cobro->id_pasarela_orden ?? 'sin-orden', (string) $bloque]);
    }

    /**
     * El inicio del bloque de tiempo en que se está, en segundos desde 1970.
     */
    private function bloqueDeAhora(): int
    {
        $segundos = self::BLOQUE_DE_LA_LLAVE_EN_MINUTOS * 60;

        return intdiv(CarbonImmutable::now()->getTimestamp(), $segundos) * $segundos;
    }

    /**
     * Le manda la petición a Stripe y devuelve su respuesta si salió bien. Cualquier otra cosa es que la pasarela no está
     * disponible, con su motivo para el registro: el código, el tipo y el código del error de Stripe y su Request-Id,
     * nunca la llave (grado E, /api/errors).
     *
     * @param  callable(PendingRequest): Response  $peticion
     *
     * @throws PasarelaNoDisponible
     */
    private function enviar(string $que, callable $peticion, bool $seAceptaQueNoExista = false): Response
    {
        try {
            $respuesta = $peticion($this->api());
        } catch (ConnectionException) {
            throw new PasarelaNoDisponible("Stripe no respondió al {$que}.");
        }

        if ($respuesta->successful() || ($seAceptaQueNoExista && $respuesta->notFound())) {
            return $respuesta;
        }

        $tipo = $respuesta->json('error.type');
        $codigo = $respuesta->json('error.code');
        $solicitud = $respuesta->header('Request-Id');

        throw new PasarelaNoDisponible(sprintf(
            'Stripe respondió %d al %s (%s, %s, solicitud %s).',
            $respuesta->status(),
            $que,
            is_string($tipo) ? $tipo : 'sin tipo',
            is_string($codigo) ? $codigo : 'sin código',
            $solicitud !== '' ? $solicitud : 'sin Request-Id',
        ));
    }

    /**
     * El cliente de su API, con la llave secreta del entorno y la versión de la API.
     *
     * @throws PasarelaNoDisponible sin llave, o con una de prueba en producción
     */
    private function api(): PendingRequest
    {
        $llave = $this->llave('llave', 'PASARELA_STRIPE_LLAVE');

        // Las de prueba empiezan con sk_test_ o rk_test_ (grado E, docs.stripe.com/keys).
        if (app()->isProduction() && preg_match('/^[sr]k_test_/', $llave) === 1) {
            throw new PasarelaNoDisponible('La llave de Stripe de este entorno es de prueba y en producción no cobra (PASARELA_STRIPE_LLAVE).');
        }

        return Http::baseUrl(self::URL_DE_LA_API)
            ->withToken($llave)
            ->withHeaders(['Stripe-Version' => self::VERSION_DE_LA_API])
            ->acceptJson()
            ->connectTimeout(self::ESPERA_PARA_CONECTAR)
            ->timeout(self::ESPERA_DE_LA_RESPUESTA);
    }

    /**
     * @throws PasarelaNoDisponible sin esa llave
     */
    private function llave(string $cual, string $variable): string
    {
        $llave = (string) config("pasarela.stripe.{$cual}");

        if ($llave === '') {
            throw new PasarelaNoDisponible("Falta la llave de Stripe ({$variable}).");
        }

        return $llave;
    }

    /**
     * El instante y las firmas v1 de la cabecera Stripe-Signature; lo demás no cuenta.
     *
     * @return array{0: int|null, 1: list<string>}
     */
    private static function entradasDeLaFirma(string $cabecera): array
    {
        $instante = null;
        $firmas = [];

        foreach (explode(',', $cabecera) as $entrada) {
            [$prefijo, $valor] = array_pad(explode('=', trim($entrada), 2), 2, '');

            if ($prefijo === 't' && ctype_digit($valor)) {
                $instante = (int) $valor;
            } elseif ($prefijo === 'v1' && $valor !== '') {
                $firmas[] = $valor;
            }
        }

        return [$instante, $firmas];
    }

    private static function textoNoVacio(mixed $valor): ?string
    {
        return is_string($valor) && $valor !== '' ? $valor : null;
    }

    /**
     * Los centavos de un monto en pesos con dos decimales, "180.00", sin pasar por un flotante.
     *
     * @throws PasarelaNoDisponible si el monto no tiene esa forma
     */
    private static function centavos(string $monto): int
    {
        if (preg_match('/^(\d+)\.(\d{2})$/', $monto, $partes) !== 1) {
            throw new PasarelaNoDisponible("El monto del cobro no tiene la forma de pesos con dos decimales: «{$monto}».");
        }

        return (int) $partes[1] * 100 + (int) $partes[2];
    }

    /**
     * Los pesos con dos decimales de un monto en centavos, "180.00", sin pasar por un flotante.
     */
    private static function pesos(int $centavos): string
    {
        return sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100);
    }
}
