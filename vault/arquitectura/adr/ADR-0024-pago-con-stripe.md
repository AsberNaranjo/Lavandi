---
estado: vigente
grado: D
fuente: C-254 (acta-2026-12-07-stripe-y-papeles.md, en la rama reporte-cliente/lavandi) y C-277 (acta de la sesión del 2026-12-12) (C); NSV-2026-001-v8.pdf:8:Cláusula IV, :16, :19, :20 y :21:ANEXO A (A); restricciones-no-negociables.md RN-10 y RN-28 (A); auditoria-ub-mode-2026-12-09.md, hallazgos I1, I15, L3 y P2, en la rama reporte-cliente/lavandi (B); documentación pública de Stripe consultada el 2026-12-12 (E, SIN VERIFICAR); ADR-0010 (D); C-198 (acta-2026-11-20-decisiones-de-maquetas.md) (C) y documentación pública de Stripe consultada el 2026-12-15 (E, SIN VERIFICAR), para la adenda de los métodos de pago
fecha: 2026-12-12
dueño: Arthur Naranjo
adr: ADR-0024
supersede: ADR-0010
---
# ADR-0024 — Stripe reemplaza a Conekta: Checkout alojado con tarjeta y OXXO, confirmado por aviso firmado

## Contexto

- **Lo que dice el contrato (A):**
  - la pasarela es Conekta, con tarjeta de crédito o débito y OXXO Pay (`NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3`,
    Módulo A #10; RN-28), y su criterio de aceptación es que "Pasarela Conekta procesa transacciones exitosamente en
    modo producción" (`NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.3`);
  - el usuario "pague dentro de la aplicación" y el Módulo D hace la "conciliación con Conekta"
    (`NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3`);
  - los números de tarjeta nunca se guardan en la plataforma (`NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3`; RN-10);
  - lo que el contrato nombra cambia con una Orden de Cambio firmada por las dos partes
    (`NSV-2026-001-v8.pdf:8:Cláusula IV`; `NSV-2026-001-v8.pdf:12:Cláusula XIV`).
- **Lo que declaró Arthur Naranjo (C):**
  - C-254, el 2026-12-07: "Tenemos autorizado el cambio de conekta por spray, autorizado por el cliente en una
    reunion", que se lee como Stripe, como C-243 (`acta-2026-12-07-stripe-y-papeles.md`, en la rama
    `reporte-cliente/lavandi`). No dijo si la hoja de la Orden de Cambio quedó firmada.
  - C-277, el 2026-12-12: "ya implementa el cambio de pago, ya estamos autorizados; si te frena el contrato, fórzalo en
    cambiarlo; ya vamos atrasados y lo que quiero es entregar el proyecto para que nos paguen".
- **Lo que falta (SIN RESPUESTA — bloquea: archivar la Orden de Cambio, DD-079):** el documento firmado de la Orden de
  Cambio no está en el repositorio. Lo archiva Nadir en `vault/cliente/ordenes-de-cambio/`. `legal/` no se toca: el
  contrato sigue diciendo Conekta y la Orden de Cambio es la que lo modifica.
- **Lo que había (D y B):**
  - ADR-0010 eligió el checkout redirigido de Conekta, confirmado por webhook, y sus tres adendas del 2026-11-22 fijaron
    la vista de navegador dentro de la app, de dónde salen los movimientos para conciliar y el cliente HTTP de Laravel.
  - La integración con Conekta quedó a medias: ningún aviso suyo era auténtico, porque la firma no se confirmó (tarea
    3.1 de `openspec/changes/pago/tasks.md`), y sus pruebas usaban cargas de la documentación, no del sandbox
    (auditoría del 2026-12-09, hallazgo P2). Con Conekta en producción, ningún pago habría confirmado un pedido.
  - Conekta ya no generaría fichas de OXXO (grado E, R-028, DD-056).
- **Lo que la auditoría del 2026-12-09 pidió no repetir** (`auditoria-ub-mode-2026-12-09.md`, en la rama
  `reporte-cliente/lavandi`):
  - I1: a un cobro pagado cuyo checkout ya venció se le creaba otra orden (doble cargo), y el aviso de la orden vieja ya
    no encontraba su cobro;
  - I15: la orden se creaba sin llave de idempotencia;
  - L3: el aviso no traía el monto y el cobro se daba por pagado sin compararlo.

### Lo que dice Stripe (grado E, SIN VERIFICAR, consultado el 2026-12-12)

| Qué | Fuente |
|---|---|
| La sesión de Checkout (`POST /v1/checkout/sessions`): `mode=payment`, `line_items` con `price_data` en centavos, `allowed_payment_method_types`, `customer_email`, `locale` (admite `es-419`), `expires_at` de 30 minutos a 24 horas, `success_url`, `cancel_url`, `metadata` y `payment_intent_data`. En la versión `2026-11-18.endive` la referencia ya no lista `payment_method_types`: `allowed_payment_method_types` filtra los métodos que la cuenta tiene activos | docs.stripe.com/api/checkout/sessions/create |
| La sesión: `status` es `open`, `complete` o `expired`; `payment_status` es `paid`, `unpaid` o `no_payment_required`; `url` "solo está presente cuando la sesión está activa"; `payment_intent` es null hasta que se confirma | docs.stripe.com/api/checkout/sessions/object |
| OXXO en Checkout: solo cuentas de México y en `mxn`; se activa en el Dashboard; el vale dura de 1 a 7 días, 5 si no se fija, y vence a las 23:59 de Ciudad de México; al enviar el formulario se genera el vale (`checkout.session.completed`), el pago llega con `checkout.session.async_payment_succeeded` y el vale vencido con `checkout.session.async_payment_failed`; en modo activo el pago se avisa "después de 1 día hábil"; Stripe puede mandar por correo las instrucciones del vale si se activa | docs.stripe.com/payments/oxxo/accept-a-payment?payment-ui=checkout |
| El vale de un pago que espera: `payment_intent.next_action.oxxo_display_details` con `expires_after`, `hosted_voucher_url` y `number` | docs.stripe.com/api/payment_intents/object |
| La firma de los avisos: cabecera `Stripe-Signature` con `t=` y una o más `v1=`; la firma es el HMAC-SHA256 de `"<t>.<cuerpo exacto>"` con la llave del endpoint (`whsec_…`); se compara en tiempo constante; se ignora todo lo que no sea `v1`; las bibliotecas toleran 5 minutos; al cambiar la llave, Stripe firma con las dos hasta 7 días | docs.stripe.com/webhooks, "Haz la verificación manual de las firmas de webhook" |
| Reintentos de los avisos: hasta tres días en modo activo; tres veces en unas horas en el sandbox | docs.stripe.com/webhooks, "Reintentos automáticos" |
| Idempotencia: cabecera `Idempotency-Key` de hasta 255 caracteres en los `POST`; Stripe guarda la respuesta al menos 24 horas, también la de un 500, y rechaza la misma llave con otros parámetros | docs.stripe.com/api/idempotent_requests |
| Listas: de la más nueva a la más vieja, `limit` de 1 a 100, `starting_after`; las sesiones se filtran por `status` y `created`; se expande hasta cuatro niveles, empezando por `data.` en una lista | docs.stripe.com/api/checkout/sessions/list, /api/pagination, /api/expanding_objects |
| El movimiento del saldo: `amount`, `fee` y `net` en centavos, y `created` | docs.stripe.com/api/balance_transactions/object |
| Comisiones en México: 3.6 % + MXN 3.00 por pago con tarjeta nacional; 4 % + MXN 3.00 por OXXO. La página no dice si incluyen IVA | stripe.com/mx/pricing |
| El regreso a una app: la `success_url` es una página web y el esquema de la app va detrás de ella | docs.stripe.com/mobile/digital-goods/checkout (resultado de búsqueda) |
| `stripe/stripe-php`: la versión más nueva listada es la 23.2.0-beta.1, del 2026-11-19 | repo.packagist.org/p2/stripe/stripe-php.json |

## Criterios y pesos

Los de la matriz `vigente` (C-142), los mismos de ADR-0010. RN-10 funciona como puerta: las tres opciones la cumplen,
porque la tarjeta la escribe la persona en un formulario de Stripe.

## Alternativas evaluadas

**Cómo cobra la app:**

| Alternativa | Familiaridad (30) | Velocidad (25) | Proveedor (15) | Tiempo real (10) | Costo (10) | Multi-plaza (10) | **Total** |
|---|---|---|---|---|---|---|---|
| **A. Checkout alojado por Stripe,** abierto en la vista de navegador del sistema dentro de la app y confirmado por aviso firmado | 4 | 5 | 5 | 5 | 5 | 5 | **94** |
| B. Payment Element de Stripe en una página propia del servidor, abierta en la misma vista | 3 | 3 | 5 | 5 | 5 | 5 | **78** |
| C. PaymentSheet de `@stripe/stripe-react-native`, el formulario nativo dentro de la app | 3 | 2 | 4 | 5 | 5 | 5 | **70** |

- **A** cambia solo el servidor y unos textos: la app ya abre una página de pago externa dentro de ella (adenda del
  2026-11-22 de ADR-0010) y la espera "Procesando pago" sirve igual. OXXO viene en la misma página.
- **B** exige una página propia con Stripe.js y su propio endpoint de PaymentIntent; no agrega nada que pida el
  contrato.
- **C** cumple C-198 al pie de la letra (la tarjeta en un formulario nativo), pero es un módulo nativo nuevo, otro
  flujo (PaymentIntent desde la app) y rehacer las pruebas de la app, con el proyecto atrasado (C-277). Queda como
  criterio de reversión.

**Cómo habla el servidor con Stripe:**

| Alternativa | A favor | En contra |
|---|---|---|
| **Cliente HTTP de Laravel** (como la tercera adenda de ADR-0010) | Las pruebas simulan Stripe con `Http::fake` y `Http::preventStrayRequests()`, así que ninguna puede llamarlo por descuido; son cuatro llamadas REST; la firma de los avisos es un HMAC de una línea; ninguna dependencia nueva que ceder (`NSV-2026-001-v8.pdf:10:Cláusula IX`) | Se escriben a mano el formulario anidado y la lectura de la firma |
| `stripe/stripe-php` | Trae `Webhook::constructEvent` y los objetos tipados | Su propio cliente HTTP, que habría que simular aparte; una dependencia más que vigilar; la versión más nueva listada es una beta (grado E) |

**Gana el cliente HTTP de Laravel.** Si el sandbox muestra algo que solo resuelve el SDK, se usa dentro de la misma
clase: la interfaz, la base y la API no cambian.

## Decisión

1. **Stripe reemplaza a Conekta** como la pasarela del cobro, por la Orden de Cambio que Arthur declara autorizada
   (C-254, C-277). La decisión técnica es de este ADR; la autorización contractual, de esa Orden de Cambio, cuyo
   documento firmado falta archivar (DD-079).
2. **El cobro se paga en una sesión de Checkout alojada por Stripe** (`App\Cobro\PasarelaStripe`):
   - en pesos, por el monto del cobro en centavos, sin pasar por un flotante, con un solo concepto sin marca;
   - con tarjeta y OXXO (`allowed_payment_method_types`): la persona elige en la página de Stripe, no en la app. La app
     ya no manda el método: el aviso dice con cuál se pagó, y el cobro lo guarda (pago-E11);
   - con el `id_publico` del cobro en la metadata de la sesión y de su intento de pago;
   - vence entre 60 y 70 minutos después de pedirla, como el checkout de Conekta (decisión 30 de `design.md`);
   - se abre en la vista de navegador del sistema dentro de la app, como fijó la adenda del 2026-11-22 de ADR-0010.
3. **Solo el aviso firmado confirma el pago** (como las decisiones 1 y 2 de ADR-0010). El servidor comprueba la
   cabecera `Stripe-Signature` con la llave del endpoint, con 5 minutos de tolerancia, antes de guardar o procesar
   nada. Los avisos se traducen así:

   | Evento de Stripe | Evento sin proveedor |
   |---|---|
   | `checkout.session.completed` con `payment_status=paid` | aprobado, con tarjeta |
   | `checkout.session.completed` sin pagar (el vale de OXXO se generó) | otro: el cobro sigue pendiente |
   | `checkout.session.async_payment_succeeded` | aprobado, en efectivo |
   | `checkout.session.async_payment_failed` y `checkout.session.expired` | vencido |
   | `payment_intent.payment_failed` | rechazado, encontrado por la metadata |
   | cualquier otro | otro |

   El endpoint de avisos se suscribe a esos cinco eventos, con la misma versión de la API que el servidor.
4. **El regreso a la app pasa por una página del servidor,** `/pasarela/regreso`, que redirige al esquema de la app de
   `PASARELA_REGRESO`. Es pública y no lee ni cambia ningún cobro.
5. **Lo que pidió la auditoría:**
   - I1: antes de ver si la sesión sigue abierta, se pregunta si ya se pagó o el pago va en camino; si es así, no se
     crea otra y el servidor responde 409. Con un vale de OXXO que espera, se devuelve la página del vale. El aviso de
     una orden que ya no es la del cobro lo encuentra por la metadata, y el cobro queda con la orden pagada; un segundo
     pago del mismo cobro queda anotado como posible doble cobro.
   - I15: crear la sesión lleva una llave de idempotencia por cobro, por la orden que tenía y por bloque de 10 minutos.
   - L3: el aviso trae el monto que cobró la pasarela; si no cuadra con el del cobro, queda la nota en
     `eventos_pasarela.error`.
   Estos tres viven en la interfaz neutral del cobro, así que la pasarela simulada los cumple también.
6. **La conciliación lee las sesiones completas** con su intento de pago, su cargo y su movimiento del saldo
   expandidos, de la más nueva hacia atrás, hasta pasar el inicio del periodo menos lo más que puede tardar un pago (la
   sesión y un vale de 7 días, más uno). El monto es el del cargo; la comisión y la fecha, las del movimiento del saldo.
   Siguen las decisiones 6 y 7 de la segunda adenda de ADR-0010.
7. **El servidor habla con la API REST de Stripe por el cliente HTTP de Laravel,** sin `stripe/stripe-php`, con la
   versión `2026-11-18.endive` fijada en la cabecera `Stripe-Version`.
8. **Conekta se retira, no se queda detrás de `PASARELA=conekta`.** Quitarla costó menos que mantenerla: nunca confirmó
   un pago (su firma no se confirmó), y mantenerla exigía llevar los cambios de I1 y L3 a dos implementaciones. Se
   quitaron su clase, su configuración, sus pruebas y sus cargas; la base admite `stripe` y `simulada` en lugar de
   `conekta` y `simulada`, con una migración hacia adelante. Quedan en `herramientas/ci/verificar_secretos.py` los
   patrones de sus llaves, porque hay llaves de su sandbox en la máquina de Arthur (C-170). Su código sigue en la
   historia de git, en el commit `404790f7`.
9. **Lo que no cambia:** el cobro no se crea mientras DD-012 no fije el monto (pago-E14), así que nada de esto cobra
   todavía en el flujo real; el vencimiento del vale de OXXO queda en el de Stripe hasta que lo fijen DD-012 y DD-056
   (pago-E20); qué pasa con el pedido mientras el vale espera o cuando vence sigue en DD-056, DD-012 y DD-123
   (pago-E13). La interfaz no pide reembolsos: pago-E15 y pago-E16 siguen bloqueados por DD-012, DD-016 y DD-103.

La tomó Claude el 2026-12-12, por la instrucción de Arthur Naranjo en C-277, con las opciones que recomendaba la
instrucción de la sesión.

## Consecuencias

- **Positivas:**
  - OXXO, el efectivo que nombra el contrato, vuelve a ser posible con la misma integración.
  - Los avisos se pueden autenticar desde el primer día: el webhook ya no responde 503 a todo.
  - Un pago cobrado no se cobra dos veces, ni se pierde si llega por una orden anterior.
  - La interfaz, la base y la API del cobro no nombran a Stripe: cambiar otra vez sería otra implementación.
- **Negativas:**
  - Hace falta la cuenta de Stripe de EL CLIENTE, en México, con OXXO activado y un endpoint de avisos (ADR-0012;
    `NSV-2026-001-v8.pdf:34:ANEXO B, Sección B.11`).
  - El pago con OXXO se confirma hasta que la persona paga en la tienda; la espera "Procesando pago" lo dice.
  - Las comisiones son las de Stripe (grado E); quién las absorbe sigue en DD-013.
  - Lo de Stripe es grado E hasta probarlo en su sandbox (tarea 3.3).
- **Condiciona:**
  - `openspec/changes/pago/` y las specs que decían Conekta.
  - ADR-0012: las llaves del sandbox y de producción de Stripe, en el `.env`.
  - El criterio A43-4 y el alta del cliente (B.6 y B.10), que ahora son con Stripe por la Orden de Cambio.
  - DD-056: OXXO vuelve a estar disponible; falta lo que es de EL CLIENTE.

## Criterio de reversión

- **Si la Orden de Cambio no se firma,** se vuelve a Conekta: su clase y sus pruebas salen de git (`404790f7`) y la
  base vuelve a admitir `conekta` con otra migración hacia adelante. Su firma de avisos (tarea 3.1) seguiría sin hacer.
- **Si el sandbox muestra que la cuenta no puede ofrecer OXXO,** el checkout queda solo con tarjeta y DD-056 se reabre
  con EL CLIENTE.
- **Si Nadir confirma que C-198 pide los campos de la tarjeta en la app,** se pasa a la opción C.

## Costo estimado de revertir

Medio. A Conekta: una clase, su configuración, sus pruebas y una migración, más la tarea 3.1 que nunca se hizo. A la
opción C: la pantalla de pago y un endpoint de PaymentIntent; los avisos, la conciliación y la base se conservan.

## Trazabilidad

- **Obligaciones:** O-18.
- **Restricciones:** RN-10 y RN-28, esta reemplazada por la Orden de Cambio (C-254, C-277).
- **Pendientes:** DD-079 (archivar la Orden de Cambio firmada), DD-056, DD-055, DD-012, DD-013 y DD-102.
- **Riesgos:** R-028.
- **ADRs relacionados:** ADR-0010 (superseded), ADR-0012, ADR-0016 y ADR-0019.
- **Código:** `servidor/app/Cobro/PasarelaStripe.php`; las pruebas, `servidor/tests/Feature/Pago/PasarelaStripeTest.php`
  y `PagoSinDobleCobroTest.php`.

## Adenda del 2026-12-15: los avisos del reembolso y los reembolsos idempotentes

Asentada el 2026-12-15 por Claude, con el paquete P4 de la auditoría de esa noche (hallazgos A4 e I11), que construyó el
reembolso del pedido que la lavandería rechaza (lectura provisional de DD-103, que sigue abierta). Precisa la decisión 9,
que decía "La interfaz no pide reembolsos": desde el 2026-12-14 la interfaz los pide (`Pasarela::reembolsar()`, por la
cancelación a tiempo, C-259 y C-289), y desde el 2026-12-15 también por el rechazo. Las decisiones técnicas son grado D y
están en `openspec/changes/pago/design.md`, decisiones 57 a 62.

1. **Los avisos de un reembolso.** El endpoint de avisos se suscribe, además de los cinco eventos de la decisión 3, a
   `refund.created`, `refund.updated` y `refund.failed`, cuyo objeto es el reembolso (grado E,
   docs.stripe.com/api/events/types, consultada el 2026-12-15, SIN VERIFICAR):

   | Evento de Stripe | Evento sin proveedor |
   |---|---|
   | `refund.created`, `refund.updated` y `refund.failed` | reembolso, con la referencia, el estado (`succeeded` reembolsado; `pending` y `requires_action` pendiente; `failed` y `canceled` fallido), el monto y el cobro y el reembolso de su `metadata` |

   `charge.refund.updated` no se escucha: solo llega "on selected payment methods", y `refund.updated` los cubre todos.
   El reembolso se pone al día solo hacia adelante, y se encuentra por su referencia o, si la respuesta a la petición se
   perdió, por la llave de su `metadata`. `eventos_pasarela.tipo` admite `reembolso` desde la migración del 2026-12-15.
2. **La lista de los avisos esperados vive en el código,** `PasarelaStripe::AVISOS_ESPERADOS`, con los ocho. El endpoint
   del Dashboard y `stripe listen` en la máquina tienen que pedir los mismos ocho; `stripe listen` con
   `--events checkout.session.completed,checkout.session.async_payment_succeeded,checkout.session.async_payment_failed,checkout.session.expired,payment_intent.payment_failed,refund.created,refund.updated,refund.failed`
   (`openspec/changes/pago/design.md`, "Cómo se prueba en local"). Sin los `refund.*`, un reembolso que Stripe deja
   pendiente se queda así en la base.
3. **Reembolsos idempotentes** (hallazgo I11). La llave de idempotencia del reembolso no cambia
   (`reembolso:<id_publico del cobro>:<id del reembolso>`); la base no admite la misma referencia en dos reembolsos
   (único parcial en `reembolsos.id_pasarela_reembolso`), y la respuesta de Stripe solo se guarda si el reembolso sigue
   pendiente y sin referencia, para no pisar lo que ya puso su aviso.
4. **Lo que Stripe no hace lo atiende la administración:** el efectivo de OXXO, el reembolso que se quedó sin respuesta y
   el que Stripe rechazó, en "Reembolsos por atender" del panel y de la app, donde se resuelve a mano con una nota o se
   reintenta con la misma llave (pago-E27). Cómo se devuelve el efectivo sigue en DD-148.

**Pendiente de comprobar en el sandbox** (como la tarea 3.3): que los tres avisos llegan con la `metadata` del reembolso
y que el estado de `refund.updated` es el del reembolso. Hasta entonces, sus cargas son las de la documentación
(`servidor/tests/Feature/Pago/Soporte/CargasDeStripe.php`).

## Adenda del 2026-12-15: los métodos de pago (tarjetas guardadas)

Asentada el 2026-12-15 por Claude, con el paquete P8 d) de la auditoría de esa noche. El perfil de usuario lleva
"métodos de pago" (`NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3`, Módulo A #15) y los números de tarjeta nunca se guardan
en la plataforma (`NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3`; RN-10). Nadir dijo que sí a guardar solo la referencia
de la pasarela (C-198). **Es una implementación provisional, recomendación de Claude: DD-055 sigue abierta** y no es
decisión de Nadir ni de EL CLIENTE. Lo que sigue es grado D; lo que se sabe de Stripe es grado E, SIN VERIFICAR, salvo lo
que dice "comprobado en el sandbox".

### Lo que dice Stripe (grado E, SIN VERIFICAR, consultado el 2026-12-15)

| Qué | Fuente |
|---|---|
| Con `saved_payment_method_options.payment_method_save=enabled`, Checkout muestra una casilla para guardar el método de pago; el que se guarda queda con `allow_redisplay=always`, y Checkout solo vuelve a mostrar a un cliente los que tienen `always` (`allow_redisplay_filters`). Requiere un objeto cliente (`customer`) | docs.stripe.com/payments/checkout/save-during-payment y /api/checkout/sessions/create |
| Con `customer` y un correo válido en el cliente, Checkout muestra ese correo sin dejar cambiarlo | docs.stripe.com/api/checkout/sessions/create, `customer` |
| Checkout en modo `setup` guarda un método de pago en el cliente sin cobrar; pide `currency` cuando no van `allowed_payment_method_types`; `payment_method_data.allow_redisplay` fija si se vuelve a mostrar | docs.stripe.com/payments/checkout/save-and-reuse y /api/checkout/sessions/create |
| `GET /v1/customers/{id}/payment_methods` con `type=card`: cada uno trae `card.brand`, `card.last4`, `card.exp_month` y `card.exp_year`, nunca el número | docs.stripe.com/api/payment_methods/customer_list |
| `POST /v1/payment_methods/{id}/detach` lo desliga del cliente para siempre: ya no se usa ni se vuelve a ligar | docs.stripe.com/api/payment_methods/detach |
| `POST /v1/customers` admite `email` y `metadata`; con `Idempotency-Key`, repetirla devuelve el mismo | docs.stripe.com/api/customers/create y /api/idempotent_requests |

### Decisión

1. **La plataforma guarda solo el cliente de Stripe de cada cuenta,** en `clientes_pasarela` (`id_usuarios`, `pasarela`,
   `id_pasarela_cliente`), nunca una tarjeta ni su marca. Las tarjetas viven en Stripe y el servidor se las pide cada vez
   que el perfil las muestra. `metodos_pago_guardados`, con una fila por tarjeta, no nace: sería una copia que se
   desfasa en cuanto la persona guarda o quita una en la página de Stripe.
2. **El cliente se crea al primer pago o al agregar la primera tarjeta** (`App\Cobro\ClienteDeLaCuenta`): uno por cuenta
   y pasarela; la fila de la cuenta se bloquea mientras se decide, `POST /v1/customers` lleva la llave de idempotencia
   `cliente:<id_publico de la cuenta>` y la base no admite dos.
3. **La sesión del cobro es del cliente** (`customer`, en lugar de `customer_email`) **y ofrece guardar la tarjeta**
   (`saved_payment_method_options.payment_method_save=enabled`). El siguiente checkout del mismo cliente muestra las que
   guardó. OXXO sigue en la sesión y no se guarda: es efectivo, con su referencia en cada pedido.
4. **"Agregar tarjeta" del perfil abre un Checkout en modo `setup`,** solo con tarjeta, en pesos, con
   `payment_method_data.allow_redisplay=always`, la misma vigencia que la del cobro y el regreso
   `/pasarela/regreso?resultado=…&tarjeta=nueva`. Se eligió frente al Customer Portal de Stripe porque reusa la misma
   vista de navegador, el mismo regreso y la misma API de Checkout; el portal pide configurarlo en el Dashboard de cada
   cuenta y muestra más de lo que el perfil necesita. Es igual de seguro: en los dos, la tarjeta se escribe en una página
   de Stripe. Sin llave de idempotencia: no cobra, y con ella el segundo intento en el mismo bloque recibiría la sesión
   ya completada.
5. **La lista** sale de `GET /v1/customers/{id}/payment_methods?type=card&limit=100`; a la app llegan solo `id`,
   `marca`, `ultimos_4`, `vence_mes` y `vence_anio` (`GET /api/perfil/tarjetas`). Un cliente que Stripe ya no tiene no
   tiene tarjetas.
6. **Quitar** (`DELETE /api/perfil/tarjetas/{id}`) comprueba primero que la tarjeta está en la lista del cliente de la
   cuenta; si no, 404, igual que una que no existe (ADR-0019, decisión 3), y no se le pide nada a Stripe. Si está, `detach`.
7. **La pasarela simulada hace lo mismo** para que las pruebas no dependan de Stripe: un cliente por cuenta, sus tarjetas
   en la caché, una página de desarrollo para guardar una de prueba (`/desarrollo/pasarela/tarjeta/{cliente}`) y la
   casilla de guardar en su checkout de desarrollo.
8. **Lo que no cambia:** la tarjeta se sigue escribiendo en la página de Stripe, no en un formulario de la app. Lo segundo
   de C-198 ("la tarjeta se captura dentro de la app") sigue en el criterio de reversión de este ADR (opción C). Al
   borrar la cuenta, su cliente de Stripe no se borra: es parte de DD-109 (perfil-usuario-E16).

**Comprobado en el sandbox el 2026-12-16** (grado B: `servidor/tests/Integracion/Pago/SandboxPasarelaTest.php`,
`test_tarjetas_guardadas_contra_el_sandbox_de_stripe`, corrida a mano con la llave de prueba del `.env`, 4 pruebas en
verde, sin imprimir la llave): Stripe crea el cliente con el correo y la metadata de la cuenta y, con la misma llave de
idempotencia, devuelve el mismo; acepta la sesión del cobro con `customer`, `payment_method_save=enabled` y tarjeta y
OXXO; acepta la sesión en modo `setup` con `currency=mxn` y `allowed_payment_method_types=card` juntos; lista la tarjeta
de prueba ligada al cliente con `visa`, `4242` y su vencimiento; y el `detach` la quita de la lista. Lo que no se pudo
probar por la API, porque una sesión de Checkout solo se completa en su página: que la casilla guarde la tarjeta y que
el siguiente checkout la muestre. Eso queda para la prueba en el teléfono con el sandbox.

**Código:** `servidor/app/Cobro/ClienteDeLaCuenta.php`, `TarjetasDeLaCuenta.php`, `PasarelaStripe.php` y
`PasarelaSimulada.php`; `servidor/app/Http/Controllers/Api/MetodosDePagoController.php`;
`movil/src/perfil-usuario/MetodosDePago.tsx`. **Pruebas:** `servidor/tests/Feature/PerfilUsuario/TarjetaGuardadaTest.php`,
`servidor/tests/Feature/Pago/TarjetasConStripeTest.php`, `servidor/tests/Feature/Pago/TarjetaGuardadaAlPagarTest.php`,
el barrido contra fugas con `{tarjeta}` y `movil/__tests__/perfil-usuario/metodos-de-pago.test.tsx`.
