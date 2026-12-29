Cada tarea va en rojo, verde y limpieza: primero el test con el identificador del escenario en su nombre, que falla;
luego el código mínimo que lo pone en verde; luego la limpieza con el test en verde. pago-E02 ya no está bloqueado: la
decisión 32 de `acta-2026-11-20-modelo-y-pasarela.md`, con la adenda del 2026-11-22 de ADR-0010, fija que la tarjeta se
escribe en el checkout de la pasarela, en la vista de navegador del sistema dentro de la app con `expo-web-browser`, y
cierra la precisión que pedía DD-102, punto 1 (ver `design.md`). Ninguna tarea de las secciones 1, 2 y 4 llama a un
proveedor real: todas usan la pasarela simulada. La sección 3 es la de Stripe (ADR-0024); solo su tarea 3.3 llama a su
sandbox.

## 1. Servidor: tablas y base del cobro

- [x] 1.1 Migración de `pagos`, `reembolsos` y `eventos_pasarela`, con sus llaves compuestas de plaza, sus únicos, sus `CHECK` y el trigger `impedir_cambio()` en `pagos` y `reembolsos`; modelos `Pago`, `Reembolso` y `EventoPasarela`; cierra pago-E05 junto con la prueba de esquema de `modelo-de-datos` (modelo-E01 a modelo-E17, sobre todo modelo-E13 y modelo-E14) — test: `servidor/tests/Feature/Pago/MigracionTest.php` — tamaño M
- [x] 1.2 pago-E17: configuración de la pasarela tomada del entorno, con una llave de prueba y la pasarela simulada — test: `servidor/tests/Feature/Pago/LlavesPorEntornoTest.php` — tamaño S
- [x] 1.3 pago-E01: la interfaz de la pasarela en el componente `cobro` y su versión simulada; crear la orden y el checkout por el monto del servidor, con un solo checkout vigente por cobro — test: `servidor/tests/Feature/Pago/CrearCheckoutTest.php` — tamaño M

## 2. Servidor: los avisos de la pasarela, sin proveedor

- [x] 2.1 pago-E10: cada aviso se guarda en `eventos_pasarela` y se procesa una sola vez; el repetido recibe 200 y no cambia nada — test: `servidor/tests/Feature/Pago/WebhookUnaSolaVezTest.php` — tamaño S
- [x] 2.2 pago-E03: el aviso de pago aprobado, ya traducido por la pasarela simulada, marca el cobro `pagado` con `pagado_en` — test: `servidor/tests/Feature/Pago/PagoAprobadoTest.php` — tamaño S
- [x] 2.3 pago-E18, pago-E19: el cobro pagado confirma su pedido en la misma transacción, con la operación de `resumen-y-confirmacion`, y esa operación rechaza un pedido sin cobro pagado — test: `servidor/tests/Feature/Pago/PagoConfirmaElPedidoTest.php` — tamaño S
- [x] 2.4 pago-E11: guardar `pasarela`, `id_pasarela_orden`, monto, método, `pagado_en`, pedido y plaza del pago — test: `servidor/tests/Feature/Pago/RegistroParaConciliacionTest.php` — tamaño S
- [x] 2.5 pago-E04: el rechazo deja el cobro sin pagar, el pedido sin folio, y permite volver a intentar — test: `servidor/tests/Feature/Pago/PagoRechazadoTest.php` — tamaño S
- [x] 2.6 pago-E07: ninguna petición de la app marca un cobro como pagado — test: `servidor/tests/Feature/Pago/SoloElWebhookConfirmaTest.php` — tamaño S

Herramientas de desarrollo (no son tareas del contrato ni pantallas del producto; solo en local y en las pruebas): la
página de checkout de la pasarela simulada, con Aprobar y Rechazar, y los comandos `pago:cobro-de-prueba` y
`pago:simular-aviso` (`design.md`, "Decisiones de la implementación", punto 14) — tests:
`servidor/tests/Feature/Pago/CheckoutDeDesarrolloTest.php` y `servidor/tests/Feature/Pago/ComandosDeDesarrolloTest.php`.

## 3. Servidor: integración con Stripe (ADR-0024)

Stripe reemplaza a Conekta por la Orden de Cambio que Arthur declara autorizada (C-254, C-277; su documento firmado falta
archivarlo, DD-079). Entra detrás de la interfaz neutral de la tarea 1.3, sin tocar la base ni la API más que el valor
que admite la columna `pasarela`. Las tareas de Conekta (la 3.1, su firma, nunca se terminó; la 3.2, a medias) se
retiraron con su código el 2026-12-12; quedan en la historia de git (`404790f7`) y en `design.md`, "La pasarela de
Conekta (retirada)".

- [x] 3.1 pago-E09: comprobar la firma `Stripe-Signature` de cada aviso con la llave del endpoint, en tiempo constante y con 5 minutos de tolerancia; sin la llave, ningún aviso es auténtico (ADR-0024, decisión 3) — test: `servidor/tests/Feature/Pago/PasarelaStripeTest.php` — tamaño S
- [x] 3.2 pago-E01, pago-E03, pago-E04, pago-E12: la implementación de la interfaz para Stripe (`App\Cobro\PasarelaStripe`), que crea la sesión de Checkout con tarjeta y OXXO y su llave de idempotencia, sabe si sigue abierta o si su ficha de OXXO espera el pago, traduce sus avisos (también el pago diferido de OXXO) y lee sus pagos del periodo para la conciliación (administracion-E20) — test: `servidor/tests/Feature/Pago/PasarelaStripeTest.php` — tamaño M
  - **Hecho con cargas de la documentación** (grado E, `SIN VERIFICAR`, 2026-12-12), como dice `servidor/tests/Feature/Pago/Soporte/CargasDeStripe.php`. La 3.3 las cambia por capturas.
- [ ] 3.3 pago-E01: la misma sesión contra el sandbox de Stripe, con OXXO activado; se salta sin llaves y no corre en la integración continua — test: `servidor/tests/Integracion/Pago/SandboxPasarelaTest.php` — tamaño S
  - Captura la respuesta de `POST /v1/checkout/sessions` y de `GET /v1/checkout/sessions/{id}`, una página de sesiones completas y los avisos de la tabla de ADR-0024, decisión 3, con su cabecera, y los pone en lugar de las cargas de `CargasDeStripe`. Responde las preguntas de `design.md`, "Lo que la tarea 3.3 tiene que confirmar en el sandbox de Stripe". `verificar_secretos.py` ya detecta las llaves de Stripe.
  - **Avance del 2026-12-14:** la prueba existe y pasa contra el sandbox (17 comprobaciones). A mano, de principio a fin, se pagaron con tarjeta y con OXXO y se rechazó una tarjeta, con sus avisos por la Stripe CLI: ver `vault/evidencias/pago/pago-stripe-sandbox-2026-12-14.md`. Después se vieron los cinco avisos y la conciliación (también en la prueba), y siete avisos reales quedaron como capturas con su prueba, `servidor/tests/Feature/Pago/CapturasDeStripeTest.php`. **Avance del 2026-12-18:** las 4 pruebas contra el sandbox pasan (99 comprobaciones), con la tarjeta guardada y el reembolso; el regreso a la app se vio en el emulador de Android. Falta solo el regreso en un iPhone (DD-069). Hallazgo para pago-E13: el vale de OXXO vencido deja el cobro `fallido` porque llega antes `payment_intent.payment_failed`.
- [x] 3.4 pago-E21, pago-E22, pago-E23: una orden ya cobrada no abre otra, el aviso de otra orden del mismo cobro lo encuentra por la metadata y el monto del aviso se compara con el del cobro, en la interfaz neutral, con la pasarela simulada (auditoría del 2026-12-09, I1 y L3; ADR-0024, decisión 5) — test: `servidor/tests/Feature/Pago/PagoSinDobleCobroTest.php` — tamaño S
- [x] 3.5 pago-E02: la página de regreso del servidor, `/pasarela/regreso`, que lleva al esquema de la app; pública y sin leer ningún cobro (ADR-0024, decisión 4) — test: `servidor/tests/Feature/Pago/RegresoDelCheckoutTest.php` — tamaño S

## 4. App

- [x] 4.1 pago-E02: la pantalla de pago pide el checkout con el pedido y el método, y lo abre en el navegador del sistema dentro de la app, con `openAuthSessionAsync` de `expo-web-browser` y la dirección de regreso (en iPhone, con `preferEphemeralSession`), sin campos de tarjeta en ninguna pantalla (decisión 32; adenda del 2026-11-22 de ADR-0010) — test: `movil/__tests__/pago/abrir-checkout.test.tsx` — tamaño M
- [x] 4.2 pago-E08: la espera "Procesando pago" consulta el cobro cada 5 s hasta que queda pagado o rechazado, y a los 3 minutos deja de esperar y ofrece volver a consultar (decisión 32) — test: `movil/__tests__/pago/procesando-pago.test.tsx` — tamaño M

## 5. Bloqueados: no tienen tarea hasta que cierre su fila

- pago-E06, tarjeta guardada: DD-055. C-198 ya dijo que se guarda solo la referencia; falta cómo la reutiliza el
  Checkout de Stripe, en su sandbox.
- pago-E13, ficha vencida: DD-056 y DD-012.
- pago-E15, ajuste al conocer el monto final: DD-012. pago-E14, el monto del cobro, salió de esta lista el 2026-12-15
  con C-296 (sección 7).
- pago-E24, la devolución del efectivo de OXXO, que Stripe no reembolsa: el servidor ya lo deja pendiente, la app lo
  dice y la administración lo resuelve a mano con una nota (sección 6); falta decidir por qué medio se devuelve y quién
  lo hace (DD-148).

pago-E25, el reembolso al rechazar, salió de esta lista el 2026-12-15 con la lectura provisional de DD-103, que sigue
abierta (sección 6, tarea 6.5). El reembolso al cancelar, pago-E16, salió el 2026-12-14 con C-259 y C-289.
- pago-E20, cuándo vence la referencia de efectivo: DD-012 y DD-056. Que venza antes de la ventana es pregunta, no
  regla.

pago-E12 salió de esta lista el 2026-12-12: con Stripe, la ficha de OXXO se recibe en su checkout (tarea 3.2). En E13,
E15, E16 y E20 la pasarela es Stripe (ADR-0024).

La evidencia de A43-4 en sandbox (un pago de prueba en el checkout real, con su aviso por el túnel) se guarda en
`vault/evidencias/pago/` al cerrar la tarea 3.3; no es una tarea de `servidor/` ni de `movil/`.

## 6. Servidor: el reembolso al cancelar a tiempo (C-259 y C-289, que cierran DD-016)

- [x] 6.1 pago-E16 y pago-E24: `App\Cobro\ReembolsoDelCobro`, la única operación que escribe en `reembolsos`: registra, en la transacción de la cancelación y con el cobro bloqueado, un reembolso pendiente por lo pagado que falta reembolsar, sin pasar nunca de lo pagado, y después se lo pide a la pasarela del cobro; si la pasarela no responde o no reembolsa ese medio, como el efectivo, se queda pendiente. `Pasarela::reembolsar()`, con su versión simulada — test: `servidor/tests/Feature/Pago/ReembolsoAlCancelarTest.php` — tamaño M
- [x] 6.2 pago-E16, pago-E17 y pago-E24: `PasarelaStripe::reembolsar()`, el intento de pago de la sesión del cobro y `POST /v1/refunds` con su llave de idempotencia; succeeded es reembolsado, pending y requires_action pendiente, failed y canceled fallido; a un cobro en efectivo no se le pide nada (Stripe no reembolsa OXXO; grado E) — test: `servidor/tests/Feature/Pago/ReembolsoConStripeTest.php` — tamaño S
- [x] 6.3 pago-E16: el reembolso contra el sandbox de Stripe, de un pago de prueba confirmado por la API con `pm_card_visa`; se salta sin llave de prueba y no corre en la integración continua — test: `servidor/tests/Integracion/Pago/SandboxPasarelaTest.php` — tamaño S
- [x] 6.4 pago-E24 y pago-E27: la administración ve, entre lo que tiene que atender, los reembolsos que la pasarela no hizo (el efectivo de OXXO, los que se quedaron sin respuesta y los que la pasarela rechazó), con su folio, su plaza y su monto, y los resuelve a mano con una nota o reintenta los que se quedaron sin respuesta: `GET /api/administracion/reembolsos`, `POST …/{id}/resolucion` y `POST …/{id}/reintento`, la página "Reembolsos por atender" del panel, la pantalla de la app y su renglón en "Para atender" del tablero (design.md, decisión 60) — test: `servidor/tests/Feature/AdministracionEnLaApp/ReembolsosPendientesTest.php`, `servidor/tests/Feature/Administracion/ReembolsosPorAtenderTest.php`, `movil/__tests__/administracion/reembolsos.test.tsx` y `movil/__tests__/administracion/tablero.test.tsx` — tamaño M
- [x] 6.5 pago-E25: rechazar la lavandería un pedido pagado le devuelve todo lo pagado, por `ReembolsoDelCobro`, en la transacción del rechazo; el usuario ve el rechazo con su motivo y la devolución, en la API y en la app (lectura provisional de DD-103; design.md, decisiones 57 y 61) — test: `servidor/tests/Feature/Pago/ReembolsoAlRechazarTest.php` y `movil/__tests__/estados/rechazo.test.tsx` — tamaño M
- [x] 6.6 pago-E28: los avisos `refund.created`, `refund.updated` y `refund.failed` de Stripe se traducen a `reembolso` y ponen al día el reembolso, solo hacia adelante; `PasarelaStripe::AVISOS_ESPERADOS` y `stripe listen --events` con los ocho (adenda del 2026-12-15 de ADR-0024; design.md, decisión 59) — test: `servidor/tests/Feature/Pago/AvisoDeReembolsoTest.php` y `servidor/tests/Feature/Pago/ReembolsoConStripeTest.php` — tamaño S
- [x] 6.7 pago-E26: los reembolsos idempotentes (hallazgo I11): el único parcial en `id_pasarela_reembolso`, la respuesta que no pisa al aviso y el reintento con la misma llave, también en la pasarela simulada (design.md, decisión 58) — test: `servidor/tests/Feature/Pago/ReembolsoAlRechazarTest.php`, `servidor/tests/Feature/Pago/ReembolsoConStripeTest.php` y `servidor/tests/Feature/Pago/MigracionTest.php` — tamaño S

## 7. El cobro por el precio estimado (C-296) y el error visible del pago

- [x] 7.1 pago-E14: el primer checkout del pedido le crea su cobro pendiente por `pedidos.monto_estimado`, kilos por precio por kilo y sin el envío, en la pasarela que cobra en el entorno y con el pedido bloqueado; un pedido sin precio estimado responde 409 sin crear nada; `CobroSimulado` paga por el mismo camino — test: `servidor/tests/Feature/Pago/CobroDelPrecioEstimadoTest.php` y `CrearCheckoutTest.php` — tamaño S
- [x] 7.2 pago-E30: tocar "Pagar" siempre deja una respuesta a la vista: cualquier error del checkout (404, 409, 422, 429, 5xx, sin conexión o una falla sin esperarse) muestra su mensaje y el botón vuelve a servir — test: `movil/__tests__/pago/abrir-checkout.test.tsx` — tamaño S
- [x] 7.3 pago-E31 y pago-E33, en el servidor: "Mis pedidos" y el detalle traen el pago que espera un pedido por pagar (`App\Pedidos\PagoPendiente`); el checkout no cobra un pedido cuya ventana ya empezó; `GET /api/pagos/{id}` dice en `espera` lo que la pasarela sabe de la orden (`Pasarela::estadoDeLaOrden()`, con Stripe y con la simulada) — test: `servidor/tests/Feature/Pago/VolverAPagarTest.php` y `servidor/tests/Feature/Historial/ListaDePedidosTest.php` — tamaño M
- [x] 7.4 pago-E31, pago-E32 y pago-E33, en la app: "Por pagar" con "Pagar" en "Mis pedidos" y en el detalle; el total en "Paga tu pedido" y lo pagado en la confirmación, sin el envío; la espera dice "No se completó el pago" con "Intentar de nuevo", o "Tu ficha de OXXO está lista" con "Ver mi ficha" — test: `movil/__tests__/historial/por-pagar.test.tsx` y `movil/__tests__/pago/volver-del-checkout.test.tsx` — tamaño M

## Horas

- **Banda media de S-006:** S = 2 h, M = 5 h.
- **El cobro por el precio estimado (sección 7, 2026-12-15):** 14 h listas (2 M y 2 S), fuera de las 47 h de las
  secciones 1 a 4.
- **Listas (las secciones 1 a 4):** 47 h (5 M y 11 S). Antes eran 46 h (6 M y 8 S): con Stripe, la 3.1 (la firma)
  pasa de M a S (−3 h) y entran la 3.4 y la 3.5 (2 S, +4 h). Diferencia: +1 h.
- **Bloqueadas:** ninguna tarea.
- **El reembolso al cancelar (sección 6, 2026-12-14):** 9 h listas (1 M y 2 S) y 5 h sin hacer (la 6.4, M), fuera de
  las 47 h de arriba. Con ellas, 61 h.
- **El rechazo y los reembolsos por atender (sección 6, 2026-12-15):** la 6.4 (M) quedó hecha y entraron la 6.5 (M), la
  6.6 (S) y la 6.7 (S): 9 h más, todas listas. Con ellas, 70 h.
- **Total con tarea:** 47 h. Los escenarios de la sección 5 no tienen tarea ni horas.
- **El plan:** le da a `pago` 12 h (F-A10, tamaño L, hito H4). Las listas y el total quedan 35 h por encima (antes,
  34 h).
