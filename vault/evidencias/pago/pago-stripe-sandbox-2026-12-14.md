---
estado: vigente
grado: B
fuente: corrida del 2026-12-14 contra el sandbox de Stripe de la cuenta que abrió Arthur (C-281), desde la rama feat/pago-stripe; prueba servidor/tests/Integracion/Pago/SandboxPasarelaTest.php y pedidos de prueba por la API local, con los avisos reenviados por la Stripe CLI
fecha: 2026-12-14
dueño: Arthur Naranjo
---
# El pago con Stripe en su sandbox, de principio a fin (2026-12-14)

Primera vez que el servidor habla con Stripe de verdad. Hasta aquí todo lo de Stripe era grado E, de su documentación
(ADR-0024; `openspec/changes/pago/design.md`, "Lo que la tarea 3.3 tiene que confirmar en el sandbox de Stripe").
Avanza la tarea 3.3 de `openspec/changes/pago/tasks.md`; no la cierra (ver "Lo que falta").

## Cómo se corrió

- **Cuenta:** el sandbox de la cuenta de Stripe que abrió Arthur (C-281), con OXXO activado por él en el Dashboard el
  mismo día. Antes de activarlo, la configuración "Default" lo tenía no disponible.
- **Llaves:** la secreta de prueba y la de avisos, solo en `servidor/.env` de la rama, que no se versiona.
- **Servidor:** `php artisan serve` en el puerto 8000 contra una base local aparte, `lavandi_stripe`, migrada y sembrada.
- **Avisos:** `stripe listen --forward-to http://127.0.0.1:8000/api/pasarela/avisos` con los cinco eventos de ADR-0024,
  decisión 3. La CLI reportó la versión de la API `2026-11-18.endive`, la misma que pide `PasarelaStripe`.
- **Pedidos:** se crearon por la API (`POST /api/pedidos`), con su cobro de `pago:cobro-de-prueba`, y se pidió el checkout
  con `POST /api/pagos/checkout`. La página de Stripe se llenó en un navegador con las tarjetas de prueba de Stripe.

## Lo que se comprobó

| Caso | Qué pasó | Resultado en el servidor |
|---|---|---|
| Prueba automática (pago-E01) | `SandboxPasarelaTest`: sesión por 18000 centavos en `mxn`, `payment_method_types` = `card` y `oxxo`, el cobro en `metadata.pago`, el correo de la cuenta; el reintento en el mismo bloque devuelve la misma sesión; abierta se vuelve a abrir, vencida o inexistente no | Pasa: 1 prueba, 17 comprobaciones |
| Tarjeta aprobada (4242…) | El checkout ofrece Tarjeta y OXXO por MXN 180.00. Llega `checkout.session.completed` pagada (evt_1UmTwbPdOjLo8WgdWLVWHetO) | Cobro `pagado` con tarjeta; pedido `confirmado` con folio |
| OXXO (correo `succeed_immediately@…`) | Stripe muestra el vale por 250 MXN, que vence a los 5 días a las 23:59. Llegan `checkout.session.completed` sin pagar (evt_1UmTxnPdOjLo8Wgd0NORnrfK) y, segundos después, `checkout.session.async_payment_succeeded` (evt_1UmTxpPdOjLo8WgdyuerW3U2) | Primero `otro`, sin cambiar el cobro; después cobro `pagado` en `efectivo`; pedido `confirmado` con folio |
| Tarjeta rechazada (4000…0002) | Stripe muestra "Tu tarjeta fue rechazada" y deja la sesión abierta. Llega `payment_intent.payment_failed` (evt_3UmTydPdOjLo8Wgd2lFijnls) | Cobro `fallido`, que se reintenta con el mismo cobro |
| Sesión vencida (`POST /v1/checkout/sessions/{id}/expire`) | Llega `checkout.session.expired` (evt_1UmUDoPdOjLo8Wgd6xUGRD2q) | Evento `vencido`; el cobro sigue `pendiente` y pedir el checkout otra vez abre otra sesión |
| Vale de OXXO vencido (correo `expire_immediately@…`) | Llegan `checkout.session.completed` sin pagar, `payment_intent.payment_failed` (evt_3UmUEOPdOjLo8Wgd1lJ6iAzb) y `checkout.session.async_payment_failed` (evt_1UmUETPdOjLo8WgdZyVoVJ66), en ese orden y en el mismo segundo | Cobro `fallido`, no `vencido`: ver "Lo que salió" |
| Conciliación (`pagosDelPeriodo`, también en `SandboxPasarelaTest`) | Devuelve los dos pagos: 180.00 con tarjeta, comisión 12.04; 250.00 con OXXO, comisión 15.08 | Cada uno con su sesión y la fecha de su movimiento del saldo |

Los ocho avisos llegaron firmados y el servidor respondió 200 a cada uno: la firma se comprobó con la llave de avisos de
la CLI. Siete de ellos quedaron como capturas de prueba, limpias de correos que no son de prueba, de fragmentos de URL y del nombre de la cuenta (`CLAUDE.md` §5),
en `servidor/tests/Feature/Pago/Soporte/CapturasDeStripe/`, y `CapturasDeStripeTest` comprueba cómo los traduce
`PasarelaStripe` (7 casos, 49 comprobaciones).

## Respuestas a las preguntas de design.md

| # | Pregunta | Respuesta |
|---|---|---|
| 2 | OXXO en la cuenta | Sí, una vez activado: la sesión lo trae y el checkout lo ofrece |
| 3 | Los avisos | Llegaron los cinco, con la metadata del cobro. Con el vale de OXXO vencido llega además `payment_intent.payment_failed` |
| 4 | La versión de la API | `2026-11-18.endive` acepta `allowed_payment_method_types`, y la CLI reenvía con esa versión |
| 6 | La idempotencia | Sí: el reintento con la misma llave devuelve la misma sesión |
| 5 | La conciliación | La lista expande hasta el movimiento del saldo y su `created` sirve de fecha del pago, también con OXXO (la de cuando se pagó el vale). `fee` **incluye el IVA**: de 12.04, `fee_details` da 10.38 de comisión (`stripe_fee`) y 1.66 de impuesto (`tax`). Son tarifas del sandbox |
| 1 y 7 | El regreso a la app y la tarjeta guardada | Sin probar: el regreso necesita el teléfono; la tarjeta guardada, DD-055 |

## Lo que salió y hay que arreglar

- **El vale de OXXO vencido deja el cobro `fallido`, no `vencido`.** Stripe manda `payment_intent.payment_failed` antes
  que `checkout.session.async_payment_failed`, y el primero se traduce como rechazado. pago-E13 pide `vencido`, pero está
  bloqueado por DD-056 y DD-012. Cuando se desbloquee, el `payment_failed` de un intento de OXXO
  (`last_payment_error.payment_method.type` = `oxxo`) tiene que contar como vencido. Mientras tanto, un cobro `fallido` se
  puede volver a intentar.
- **`PASARELA_REGRESO` estaba vacío en el `.env` de la rama.** La página `/pasarela/regreso` no redirigía a la app. Se
  llenó el mismo día con el identificador de la app seguido de `://pago` (`servidor/.env.example`, línea 167).
- **El título de esa página decía `{{MARCA}}`.** Sale de `APP_NAME="{{MARCA}}"` de `servidor/.env.example`, línea 6,
  copiado tal cual al `.env`. Se cambió a `Lavandi` en el `.env` local, como pidió Arthur. En cada `.env` real va el
  nombre del producto (`CLAUDE.md` §5: en variable, no en código).
- **El vale de OXXO muestra el correo de soporte de la cuenta de Stripe.** Hoy es el de quien la abrió; en producción,
  el de EL CLIENTE (DD-017).

## Lo que falta para cerrar la tarea 3.3

- El regreso a la app en el teléfono (pregunta 1) y la tarjeta guardada (pregunta 7, DD-055).
- Las cargas de `CargasDeStripe` se quedan para los casos que el sandbox no da a voluntad (errores de la API, firmas
  falsas, páginas de 100 sesiones); los avisos reales ya se prueban con las capturas.
- No se guardan capturas de pantalla: el vale muestra un correo personal y el repositorio es público.
