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

Los cuatro avisos llegaron firmados y el servidor respondió 200 a cada uno: la firma se comprobó con la llave de avisos
de la CLI.

## Respuestas a las preguntas de design.md

| # | Pregunta | Respuesta |
|---|---|---|
| 2 | OXXO en la cuenta | Sí, una vez activado: la sesión lo trae y el checkout lo ofrece |
| 3 | Los avisos | Llegaron cuatro de los cinco, con la metadata del cobro. Faltan `checkout.session.expired` y `checkout.session.async_payment_failed` (correo `expire_immediately@…`) |
| 4 | La versión de la API | `2026-11-18.endive` acepta `allowed_payment_method_types`, y la CLI reenvía con esa versión |
| 6 | La idempotencia | Sí: el reintento con la misma llave devuelve la misma sesión |
| 1, 5 y 7 | El regreso a la app, la conciliación y la tarjeta guardada | Sin probar |

## Lo que salió y hay que arreglar

- **`PASARELA_REGRESO` vacío en el `.env` de la rama.** La página `/pasarela/regreso` no redirige a la app: muestra
  "Cierra esta página y vuelve a la app". Para probar con el teléfono hace falta el esquema de la app seguido de
  `://pago` (`servidor/.env.example`, línea 167).
- **El título de esa página dice `{{MARCA}}`.** Sale de `APP_NAME="{{MARCA}}"` de `servidor/.env.example`, línea 6,
  copiado tal cual al `.env`. En cada `.env` real va el nombre del producto (`CLAUDE.md` §5: en variable, no en código).
- **El vale de OXXO muestra el correo de soporte de la cuenta de Stripe.** Hoy es el de quien la abrió; en producción,
  el de EL CLIENTE (DD-017).

## Lo que falta para cerrar la tarea 3.3

- Cambiar las cargas de `servidor/tests/Feature/Pago/Soporte/CargasDeStripe.php` por capturas de esta cuenta.
- Ver `checkout.session.expired` y `checkout.session.async_payment_failed`, la conciliación (pregunta 5) y el regreso a
  la app en el teléfono (pregunta 1).
- No se guardan capturas de pantalla: el vale muestra un correo personal y el repositorio es público.
