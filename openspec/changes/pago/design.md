## Context

- **Lo que pide el contrato (A):** pagar dentro de la app, con tarjeta y en efectivo; el contrato nombra a Conekta y a
  OXXO Pay (`NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` y `:19`); el servidor "verifica los pagos" (`:29:ANEXO B,
  Sección B.4`); los números de tarjeta nunca se guardan (`:20:ANEXO A, Sección A.3`); la pasarela procesa
  transacciones en producción (`:21:ANEXO A, Sección A.4.3`).
- **Lo que fijó Arthur (C):**
  - C-188: "no se va a recolectar si no ha sido pagado". El pedido nace antes del pago (`resumen-y-confirmacion`) y se
    confirma con él. El orden del contrato, resumen (#9), pago (#10) y confirmación con folio (#11), es coherente con
    la regla, pero no la dice.
  - C-192: el texto normativo, las tablas y las columnas no nombran proveedor (`eventos_pasarela`, `id_pasarela_orden`,
    columna `pasarela`), para que cambiar de pasarela no toque la base ni la API.
  - C-254 (2026-12-07): EL CLIENTE autorizó en una reunión cambiar Conekta por Stripe. C-277 (2026-12-12): "ya
    implementa el cambio de pago, ya estamos autorizados". El documento firmado de la Orden de Cambio falta archivarlo
    en `vault/cliente/ordenes-de-cambio/` (DD-079).
- **Lo que fijó Nadir (C):** C-197, "se cobra al estimar"; C-198, la tarjeta se captura dentro de la app y se guarda solo
  la referencia de la pasarela (DD-055); C-216, EL CLIENTE dio un OK expreso al cambio de pasarela, pero la firma sigue
  pendiente. Por las Cláusulas IV y XIV (`NSV-2026-001-v8.pdf:8:Cláusula IV`; `NSV-2026-001-v8.pdf:12:Cláusula XIV`), el
  OK no sustituye la firma.
- **La pasarela es Stripe** (ADR-0024, que reemplaza a ADR-0010), por la Orden de Cambio de C-254 y C-277. Conekta se
  retiró del código el 2026-12-12 (ver "La pasarela de Conekta (retirada)").
- **Lo que decidió ADR-0024 (D):** el Checkout alojado de Stripe con tarjeta y OXXO; el cobro se da por bueno solo con
  el aviso firmado (`Stripe-Signature`); avisos con respuesta 200 e idempotentes; la página de regreso del servidor; lo
  que la auditoría del 2026-12-09 pidió (I1, I15 y L3). Conserva de ADR-0010 sus decisiones 1 y 2 y sus tres adendas.
- **Lo que fijan ADR-0012 y ADR-0016 (D):** sandbox en local y en prueba, producción con la cuenta de EL CLIENTE; las
  tablas del dinero y la regla de que ningún nombre de tabla o columna nombra a un proveedor (regla 10).
- **Lo que fijó Arthur el 2026-12-15 (C):** C-296, el monto del cobro es el precio estimado, kilos que calcula la
  persona por precio por kilo, sin el envío (pago-E14). C-298 y C-299 lo revisaron: los kilos salen de las prendas de la
  libreta, y lo que no trae peso se cobra por pieza (confirmacion-E19); el cobro sigue siendo `pedidos.monto_estimado`.
- **Lo abierto:** DD-079 (archivar la Orden de Cambio firmada), DD-012 (el ajuste al pesar y si EL CLIENTE acepta
  C-188; el monto estimado lo contestó C-296), DD-013 (liquidación y comisión), DD-016 (cancelación), DD-055 (respondida por C-198;
  falta decidir la captura dentro de la app con el ADR de la pasarela), DD-056 (efectivo), DD-102 (precisiones de
  ADR-0010) y DD-123 (el estado previo al pago).

## Goals / Non-Goals

**Goals:**

- Construir lo que no depende del proveedor ni de DD-012: las tablas, el checkout de un cobro dado contra la pasarela
  simulada, los avisos procesados una sola vez, la confirmación solo en el servidor, el pedido confirmado por su pago,
  el registro para la conciliación, la ausencia de datos de tarjeta y las llaves por entorno.
- Integrar Stripe detrás de la interfaz neutral: la firma de sus avisos, su sesión de Checkout con tarjeta y OXXO, la
  traducción de sus avisos, la lectura de sus pagos para conciliar y la prueba contra su sandbox (sección 3 de
  `tasks.md`; ADR-0024).
- Que la app espere la confirmación sin dar el pago por bueno. Cómo abre el pago la app lo fija pago-E02, con la
  decisión 32 (adenda del 2026-11-22 de ADR-0010).

**Non-Goals:**

- Integrar otra pasarela además de Stripe. Si cambiara otra vez, la elegida entra con su ADR detrás de la misma
  interfaz.
- Los ajustes al pesar (DD-012, DD-125) y la comisión (DD-013). Cuánto se cobra ya no es un non-goal desde el
  2026-12-15: el precio estimado (C-296, pago-E14). El reembolso al cancelar a tiempo ya no es un non-goal desde el
  2026-12-14 (C-259 y C-289; "El reembolso al cancelar", abajo); el del rechazo espera DD-103 (pago-E25).
- Cuándo vence la ficha de OXXO y qué pasa con el pedido mientras espera (DD-056, DD-012) y la tarjeta guardada
  (DD-055).
- La conciliación y los reportes financieros (`administracion`), la liquidación a socios (DD-013) y la factura (BR-31).

## Decisions

No hay decisión técnica nueva: lo sostienen ADR-0010 (el mecanismo), ADR-0012 (las llaves), ADR-0007 (la consulta
periódica) y ADR-0016 (las tablas). Consecuencias para escribir los tests:

1. **El cobro es una fila de `pagos`,** ligada al pedido y con su plaza (`CLAUDE.md` §9.5). En las pruebas se siembra;
   en el flujo real lo crea el primer checkout por el precio estimado del pedido (pago-E14, desde C-296).
2. **La pasarela vive detrás de una interfaz del componente `cobro`** (`c3-api.md`: "Habla con la pasarela"): crear la
   orden y su checkout, y traducir un aviso a un evento sin proveedor (aprobado, rechazado o vencido). Las pruebas usan
   una pasarela simulada. Ya lo pedía este diseño, que la llamada a la pasarela viviera en un solo lugar de `servidor/`,
   y lo piden C-192 y ADR-0016, regla 10. La implementación real de la interfaz es la de Stripe, según ADR-0024
   (tareas 3.1 y 3.2), que reemplazó a la de Conekta sin tocar la base ni la API más que el valor de `pasarela`.
3. **Un aviso se guarda primero en `eventos_pasarela`** y se procesa una vez. El único `(pasarela,
   id_pasarela_evento)` hace que un aviso repetido choque en la base, y `servidor/` responde 200 sin procesarlo otra vez
   (pago-E10).
4. **Pago y pedido en la misma transacción.** Al procesar un aviso de aprobado, `servidor/` marca el cobro `pagado`, con
   `pagado_en`, y llama a la operación de confirmar de `resumen-y-confirmacion`. Esa operación comprueba que el pedido
   tenga un cobro `pagado` (pago-E19); la regla nace aquí porque `pagos` nace aquí.
5. **La ruta del webhook no lleva sesión de usuario.** Declara en el componente de autorización que es pública con
   verificación de la pasarela (autorizacion-E01).
6. **Las pruebas automáticas simulan la pasarela,** como manda `vault/formas-de-trabajo/ciclo-openspec-tdd.md`. La
   prueba contra el sandbox de Stripe es la tarea 3.3; es la que lleva A43-4 a `implementado`.

## Tablas y migración

**Crea** tres tablas, en una migración que pasa la prueba de esquema de `modelo-de-datos` (modelo-E01 a modelo-E17).
Las columnas son las de `vault/arquitectura/modelo-de-datos.md`. Toda foránea lleva su índice y `ON DELETE RESTRICT`.
Las tres llevan `created_at` y `updated_at` en `timestamptz` (modelo-E17; ADR-0016, regla 7).

**`pagos`:**

- `id_pagos`, `id_publico`, `id_pedidos`, `id_plazas`, `tipo`, `metodo`, `pasarela`, `monto`, `estado`,
  `id_pasarela_orden`, `referencia_efectivo`, `vence_en`, `pagado_en`.
- Foránea: `(id_pedidos, id_plazas)` a `pedidos(id_pedidos, id_plazas)`, el único que deja `resumen-y-confirmacion`.
- Únicos: `id_publico`; `(pasarela, id_pasarela_orden)`; y `(id_pagos, id_plazas)`, para la foránea compuesta de
  `reembolsos`.
- `CHECK`: `tipo` en `cobro` o `ajuste`; `metodo` en `tarjeta` o `efectivo`; `estado` en `pendiente`, `pagado`,
  `vencido`, `fallido` o `cancelado`; `monto` mayor que cero.
- `pasarela` dice cuál cobró. Su valor es `stripe` (ADR-0024); antes era `conekta`, y la migración hacia adelante
  `2026_12_12_100000_cambiar_la_pasarela_a_stripe` cambió el `CHECK` de `pagos`, `eventos_pasarela` y
  `movimientos_pasarela`. En las pruebas, la pasarela simulada usa un valor de prueba (ver Open Questions).
- Opcionales: `id_pasarela_orden` (hasta que se crea la orden), `referencia_efectivo` y `vence_en` (solo efectivo,
  DD-056) y `pagado_en` (hasta el aviso de aprobado).
- Ningún dato de tarjeta (pago-E05, modelo-E13).
- Trigger: `impedir_cambio()` en `BEFORE DELETE`.

**`reembolsos`:**

- `id_reembolsos`, `id_pagos`, `id_plazas`, `monto`, `motivo`, `id_pasarela_reembolso`, `estado`, `reembolsado_en`.
- Foránea: `(id_pagos, id_plazas)` a `pagos(id_pagos, id_plazas)`. La pasarela es la de su pago.
- `CHECK`: `monto` mayor que cero. Que no pase de lo pagado mira otra fila, así que no cabe en un `CHECK`: lo valida la
  transacción que registra el reembolso (pago-E16).
- `estado`: el modelo no fija sus valores (ver Open Questions).
- Trigger: `impedir_cambio()` en `BEFORE DELETE`.
- Nace vacía: la usan pago-E15 y pago-E16, los dos bloqueados.

**`eventos_pasarela`** (sin plaza, en la lista de excepciones de `servidor/config/modelo.php`):

- `id_eventos_pasarela`, `pasarela`, `id_pasarela_evento`, `tipo`, `contenido` (`jsonb`), `recibido_en`,
  `procesado_en`, `error`.
- Único: `(pasarela, id_pasarela_evento)`.
- Opcionales: `procesado_en` (hasta procesarlo) y `error` (si falló).
- Sin trigger: no está entre las cuatro tablas del historial.

**Modelos de Eloquent,** sobre la clase base `App\Models\Modelo`, cada uno con su `$table` y su `$primaryKey`: `Pago`
(con `HasUlids` para `id_publico`), `Reembolso` y `EventoPasarela`.

**Usa, sin crearlas:**

| Tabla | Para qué | La crea |
|---|---|---|
| `pedidos`, `pedido_eventos` | El pedido que se cobra, su `ventana_inicio` y su paso a Confirmado, por la operación de confirmar | `resumen-y-confirmacion` |
| `plazas` | La plaza del cobro | `plazas-y-zonas` |
| `usuarios` | Quién paga, por su pedido | `registro-e-inicio-de-sesion` |

**Lo que no crea:** `metodos_pago_guardados` (⛔, `perfil-y-soporte`: C-198 dijo que sí; espera lo mismo que pago-E06, DD-055 y
DD-079) y `movimientos_pasarela`
(`administracion`, tarea 0.2, con la segunda adenda del 2026-11-22 de ADR-0010, que cerró DD-112).

## Risks / Trade-offs

- [La Orden de Cambio no se firma (DD-079)] → Stripe se construyó por C-277, con el documento firmado pendiente. Si no se
  firma, ADR-0024 dice cómo volver a Conekta: su código sale de git y la base vuelve a admitirla con otra migración.
- [El efectivo depende de lo que decida EL CLIENTE (DD-056)] → con Stripe, el checkout ya ofrece OXXO (pago-E12). Siguen
  bloqueados cuándo vence la ficha (pago-E20) y qué pasa con el pedido mientras espera (pago-E13). **El resultado de H4
  que promete el plan, "pago con tarjeta y en efectivo en el sandbox", no está listo** hasta la tarea 3.3 en el sandbox
  de Stripe. El cobro ya se crea por el precio estimado (pago-E14, C-296, 2026-12-15).
- [El monto mínimo por cargo de la pasarela] → Si el precio estimado más bajo que permiten los kilos o las prendas
  (desde C-298, una sola prenda ligera) queda debajo del mínimo que cobra Stripe en pesos, la sesión no se crea y el
  pago responde 503. Ese mínimo no se ha verificado en el sandbox; se revisa con los límites de
  los kilos que fije EL CLIENTE (DD-012).
- [Stripe no permite apartar el monto, ni ajustes, ni fijar el vencimiento del efectivo como lo pida EL CLIENTE] → Se
  ve en su sandbox (tarea 3.3). Si cambia el mecanismo, cambian pago-E01, pago-E15 y pago-E20.
- [El aviso de la pasarela trae datos de la tarjeta en su `contenido`] → La prueba de esquema mira columnas, no el
  `jsonb`. Antes de guardar `contenido` se quita cualquier dato de tarjeta que no sea la marca y los últimos cuatro
  dígitos (`:20:A.3`; modelo-E13); qué trae cada aviso de Stripe se confirma con las capturas de su sandbox (tarea 3.3).
  El de un intento fallido trae la tarjeta con su vencimiento, y se quita (prueba de pago-E05 en
  `PasarelaStripeTest`).
- [Nadir confirma que C-198 pide los campos de la tarjeta en la app, o el formulario nativo de la pasarela llega a 1.0
  (criterio de reversión de la adenda de ADR-0010)] → Cambian pago-E02, pago-E01, pago-E08 y la tarea 3.2, es decir, la pantalla de pago y el arranque del cobro; la orden,
  los avisos y la conciliación se conservan (ADR-0010, costo estimado de revertir).
- [El usuario vuelve a la app antes que el webhook] → pago-E07 y pago-E08: la app espera; el servidor no se fía de la
  app.
- [A43-4 necesita la cuenta de EL CLIENTE en la pasarela, que exige cuenta bancaria empresarial y no se ha tramitado
  (`:31:ANEXO B, Sección B.6`; `:34:ANEXO B, Sección B.10`)] → Se acredita en `publicacion`. Los trámites son DD-084.
- [Las comisiones de la pasarela (`:30:ANEXO B, Sección B.6`)] → Quién las absorbe es DD-013; el monto del cobro no se
  toca en este cambio.

## Open Questions

- **Lo que la tarea 3.3 tiene que confirmar en el sandbox de Stripe** (todo lo de Stripe es grado E, `SIN VERIFICAR`,
  de su documentación consultada el 2026-12-12; fuentes en ADR-0024):
  1. **El regreso.** Que la página `/pasarela/regreso` del servidor, a la que regresa el checkout, lleva a la app en
     iPhone (`ASWebAuthenticationSession`) y en Android (pestaña de Chrome) con su redirección al esquema de la app.
  2. **OXXO en la cuenta.** Que la cuenta de prueba tiene OXXO activado y que `allowed_payment_method_types` con `card` y
     `oxxo` lo muestra. Con los correos de prueba de Stripe (`succeed_immediately@…`, `expire_immediately@…`) se ve el
     pago diferido y el vale vencido.
  3. **Los avisos.** Que llegan `checkout.session.completed` (pagada con tarjeta; sin pagar con OXXO),
     `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `checkout.session.expired` y
     `payment_intent.payment_failed`, con la metadata del cobro, y que la firma se comprueba con la llave del endpoint.
  4. **La versión de la API.** Que `2026-11-18.endive` acepta `allowed_payment_method_types` y que el endpoint de avisos
     se crea con la misma versión.
  5. **La conciliación.** Que la lista de sesiones completas expande hasta el movimiento del saldo, y que su `created` es
     la fecha del pago, también con OXXO. Si `fee` incluye el IVA de la comisión.
  6. **La idempotencia.** Que el reintento con la misma llave devuelve la misma sesión.
  7. **La tarjeta guardada (pago-E06; DD-055).** Cómo la reutiliza el Checkout.
- **DD-079: el cambio de pasarela.** Arthur declara la autorización de EL CLIENTE (C-254, C-277) y se construyó Stripe
  (ADR-0024). Falta archivar la Orden de Cambio firmada.
- **El `CHECK` de `pasarela` y la pasarela simulada.** Resuelta en la tarea 1.1 (ver "Decisiones de la
  implementación", punto 1): el `CHECK` admite `stripe` y `simulada` desde el 2026-12-12.
- **Contrato contra ADR-0010: ¿se paga dentro de la app?** El contrato dice "Permite que el usuario pague dentro de la
  aplicación" (`NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3`); ADR-0010 dice que "el usuario sale un momento de la app
  para pagar". Manda el contrato, y pago-E02 lo escribe así: el checkout se abre en la vista de navegador del sistema
  presentada dentro de la app, no cambiando a Safari o a Chrome. **Resuelta por la decisión 32** de
  `acta-2026-11-20-modelo-y-pasarela.md`, con la adenda del 2026-11-22 de ADR-0010 (Claude, por delegación de Arthur,
  C-236): la tarjeta se escribe en el checkout de la pasarela, en la vista de navegador del sistema presentada dentro de
  la app con `expo-web-browser` (`openAuthSessionAsync` con la dirección de regreso; en iPhone, con
  `preferEphemeralSession`), y ninguna pantalla de la app tiene campos de tarjeta. Cierra la segunda parte de DD-055 y
  el punto 1 de DD-102, y desbloquea pago-E02. Si Nadir confirma que C-198 pide los campos de la tarjeta en la app, se
  pasa al formulario nativo de la pasarela, como dice el criterio de reversión de la adenda.
- **Las llaves de la pasarela en `verificar_secretos.py`** (DD-102, punto 3). Detecta las de Stripe (la secreta, la
  restringida y la de avisos) desde el 2026-12-12, y sigue detectando las de Conekta, con sus pruebas en la integración
  continua.
- **Cada cuánto consulta la app en "Procesando pago".** Resuelta por la decisión 32: cada 5 s, hasta 3 minutos. A los 3
  minutos sin respuesta deja de esperar, muestra que el pago sigue en revisión y ofrece volver a consultar (adenda del
  2026-11-22 de ADR-0010). ADR-0007 sigue fijando 30 s para la pantalla del pedido.
- **El regreso a la app.** Las direcciones de éxito y de error del checkout usan el esquema de la app, que sale de la
  configuración; nunca la marca escrita a mano (`CLAUDE.md` §5).
- **El estado de un intento rechazado.** Resuelta en la tarea 2.5 (ver "Decisiones de la implementación", punto 11): el
  cobro pasa a `fallido` y se reintenta con el mismo cobro, que vuelve a `pendiente`; no se abre otro.
- **Los valores de `reembolsos.estado`.** Resuelta en la tarea 1.1: `vault/arquitectura/modelo-de-datos.md` sí los da
  (`pendiente`, `reembolsado`, `fallido`) y van en un `CHECK`. Si pago-E16 o el ADR de la pasarela piden otro, entra con
  una migración hacia adelante.
- **`created_at` y `updated_at`.** Resuelta: van en las tres tablas, en `timestamptz` (modelo-E17; ADR-0016, regla 7).

## Decisiones de la implementación

Las tomó Claude por delegación de Arthur (C-236), dentro de lo que dicen la spec y los ADRs. Ninguna cambia lo que dice
la spec ni un ADR. La 9 ajusta pruebas de otros cambios para que paguen por el cobro, sin comprobar menos.

1. **`pasarela` admite `stripe` y `simulada`** (tarea 1.1), con el mismo `CHECK` en `pagos`, `eventos_pasarela` y
   `movimientos_pasarela`. `stripe` es la que cobra (ADR-0024); `simulada` es la de local y las pruebas, y el código no
   la usa en ningún otro entorno (punto 3), así que en producción ninguna fila puede llevarla aunque el `CHECK` la
   admita. Por qué no solo `stripe`: la pasarela simulada no podría guardar su orden, y las pruebas fingirían ser Stripe.
   Hasta el 2026-12-12 admitía `conekta`; la migración hacia adelante que la cambió se detiene si encuentra filas de
   `conekta`, en lugar de borrarlas.
2. **Integridad del cobro en la base** (tarea 1.1), además de lo que pide el diseño:
   - un solo cobro por pedido, con el índice único parcial `pagos_un_cobro_por_pedido` (`tipo = 'cobro'`); el ajuste de
     DD-012 va aparte. Un intento rechazado se reintenta con el mismo cobro (pago-E04, tarea 2.5);
   - un pago `pagado` lleva su `pagado_en` (`pagos_pagado_en_check`);
   - `eventos_pasarela.tipo` es el evento ya traducido, sin proveedor: `aprobado`, `rechazado`, `vencido` u `otro`;
   - `reembolsos.estado`, con los tres valores del modelo de datos; `reembolsos.motivo` es opcional hasta que DD-016 y
     DD-103 digan si siempre hay uno.
3. **La pasarela sale de la configuración** (tarea 1.2): `config/pasarela.php` lee `PASARELA`, el código de la que
   cobra, y la llave de cada una del `.env` de su entorno (ADR-0012). `App\Cobro\Pasarelas` la elige. **La simulada solo
   existe en local y en las pruebas:** en el entorno de prueba en internet y en producción no se usa aunque esté
   configurada y tenga llave, y el pago responde 503. Así un aviso simulado nunca vale como pago fuera de la máquina de
   desarrollo. La simulada autentica cada petición con su llave, `PASARELA_SIMULADA_LLAVE`, y sin ella no crea órdenes,
   como una pasarela real. En las pruebas, la llave es la de prueba de `phpunit.xml`.
4. **El checkout se pide en `POST /api/pagos/checkout`** (tarea 1.3), con el pedido y el método en el cuerpo, como dice
   pago-E02. Va bajo `/api/pagos` y no bajo `/api/pedidos/{pedido}` para no abrir otra ruta de pedidos: confirmacion-E07
   prueba que bajo `/api/pedidos` solo hay crear y consultar. La tenencia la decide `Autorizacion::pedidosVisibles()`: un
   pedido de otra cuenta responde el mismo 404 que uno que no existe, también si el método viene mal: lo propio se busca
   antes de revisar el resto del cuerpo, como pide el barrido contra fugas (autorizacion-E14).
5. **Un solo checkout vigente por cobro** (tarea 1.3). `App\Cobro\CheckoutDelCobro` bloquea el cobro, pregunta a la
   pasarela configurada si la orden que ya tiene sigue vigente (`Pasarela::checkoutVigente()`) y solo si no, crea otra
   para el mismo cobro y reemplaza su `id_pasarela_orden`. No se guarda la URL del checkout: el modelo de datos no la
   tiene y la pasarela la da. La app recibe además `checkout.regreso`, la dirección de regreso de
   `PASARELA_REGRESO`, para abrir el checkout con ella (adenda de ADR-0010). Un pedido sin cobro lo recibe en su primer
   checkout, por su precio estimado (pago-E14, C-296); sin precio estimado responde 409. Desde el 2026-12-12 la app no
   manda el método: la persona elige tarjeta u OXXO
   en el checkout, y el aviso dice con cuál pagó (ADR-0024). Antes de abrir otro checkout, la pasarela dice si la orden
   ya se cobró (pago-E21) o si una ficha de OXXO espera el pago (pago-E12).
6. **El webhook es `POST /api/pasarela/avisos`** (tarea 2.1), sin sesión, declarado con su razón en
   `App\Autorizacion\Autorizacion::rutasSinSesion()` (autorizacion-E01). Lo atiende `App\Cobro\RecepcionDeAvisos`, el
   único camino por el que un aviso cambia algo: la pasarela configurada lo autentica (punto 13) y lo traduce
   (`Pasarela::traducir()`), se guarda con `createOrFirst` sobre el único `(pasarela, id_pasarela_evento)`, y se procesa
   una vez, con el aviso bloqueado. Si el procesamiento falla, la
   transacción se deshace, el aviso queda con su `error` y sin `procesado_en`, y la respuesta es 500: la pasarela lo
   reintenta y el reintento sí lo procesa. Un aviso que la pasarela no reconoce responde 400 y no se guarda. Antes de
   guardar el contenido, `App\Cobro\SinDatosDeTarjeta` quita a cualquier profundidad las llaves del número, el
   vencimiento y el código de seguridad, y deja la marca y los últimos cuatro dígitos (pago-E05).
7. **El aviso de aprobado paga el cobro de su orden** (tarea 2.2). `App\Cobro\EfectoDelAviso` busca el cobro por
   `(pasarela, id_pasarela_orden)` y lo bloquea. Si está pendiente, queda `pagado` con `pagado_en`; si ya estaba pagado,
   no cambia. Un aviso de una orden que no es de ningún cobro (por ejemplo, de otro entorno que comparte el sandbox) o
   de un cobro vencido o cancelado responde 200, queda procesado y no cambia nada; la razón queda como nota en
   `eventos_pasarela.error`, para conciliarlo (DD-016). `pagado_en` es la hora en que servidor/ recibe la confirmación.
8. **El cobro pagado confirma su pedido en la misma transacción** (tarea 2.3). `EfectoDelAviso` marca el cobro `pagado`
   y llama a `App\Pedidos\ConfirmacionDePedido::confirmar()`, dentro de la transacción del aviso: si la confirmación
   falla, el cobro tampoco queda pagado y el aviso queda sin procesar para el reintento. Un ajuste pagado (DD-012) no
   confirma nada. `confirmar()`, por su parte, rechaza con `App\Pedidos\PedidoSinPagoAcreditado` un pedido que no tiene
   su cobro `pagado` (pago-E19), la llame quien la llame; un pedido ya confirmado lo sigue devolviendo como está.
9. **Las pruebas y el sembrado de otros cambios pagan por el cobro simulado** (tarea 2.3). Desde la regla de pago-E19,
   ya nada confirma un pedido llamando directo a `confirmar()`: `App\Cobro\Desarrollo\CobroSimulado::pagar()` abre el
   checkout del pedido por `CheckoutDelCobro`, que le crea su cobro por el precio estimado (pago-E14), y manda el aviso
   de aprobado de la pasarela simulada a `RecepcionDeAvisos`, el mismo camino del webhook. Lo usan las ayudas de prueba
   de `resumen-y-confirmacion`, `estados-del-pedido`, `historial-y-calificacion`, `indicadores`,
   `pedidos-de-la-lavanderia`, `avisos`, `repartidor` y `autorizacion-por-rol`, y `RepartidorDeDesarrolloSeeder`. Con un
   monto dado por la prueba, o para un pedido sin precio estimado, prepara el cobro directo; su monto de omisión,
   `CobroSimulado::MONTO_DE_PRUEBA`, es ficticio. Solo sirve con la pasarela simulada, así que fuera de local y de las
   pruebas no hace nada.
10. **El registro para la conciliación es la fila del cobro** (tarea 2.4): `pasarela`, `id_pasarela_orden`, `monto`,
    `metodo`, `pagado_en`, `id_pedidos` e `id_plazas`, que toma la de su pedido. No hay otra tabla ni otra copia: la
    conciliación y sus reportes viven en `administracion` (DD-112, cerrada por la segunda adenda del 2026-11-22 de
    ADR-0010). Para conciliar, la interfaz de la pasarela suma una operación (decisión 6 de esa adenda; `administracion`,
    tarea 4.4): `Pasarela::pagosDelPeriodo()`, los pagos que acreditó entre dos instantes, cada uno con el id de su
    orden, el monto, la comisión si la trae y la fecha del pago (`App\Cobro\MovimientoDePasarela`), autenticada con la
    llave del entorno. Solo lee: no cambia ningún cobro. La simulada lleva sus libros en la caché de la aplicación: cada
    aviso de aprobado que manda es un pago que acreditó, con el monto de su orden. La de Stripe la implementa la tarea
    3.2 (decisión 48) y la comprueba la 3.3, en su sandbox.
11. **Un intento rechazado deja el cobro `fallido` y se reintenta con el mismo cobro** (tarea 2.5). `fallido` dice que
    el último intento se rechazó, y así lo ve la app al consultar el cobro. Pedir el checkout otra vez lo reabre: vuelve
    a `pendiente`, con el mismo checkout si sigue vigente o con otra orden si no; nunca se abre otro cobro, por el único
    `pagos_un_cobro_por_pedido`. Un aviso de aprobado de un cobro `fallido` lo paga, porque la pasarela cobró de verdad
    en un intento posterior del mismo checkout; un rechazo que llega después del pago no lo deshace. Por qué no un cobro
    nuevo por intento: el pedido tendría varios cobros y la conciliación tendría que saber cuál cuenta.
12. **"Procesando pago" consulta `GET /api/pagos/{pago}`** (tarea 2.5), con el `id_publico` del cobro que devuelve el
    checkout. Va bajo `/api/pagos` por la misma razón que el checkout (punto 4), y solo lee. La tenencia la decide
    `Autorizacion::pagosVisibles()`, que parte de `pedidosVisibles()`: el cobro de un pedido de otra cuenta responde el
    mismo 404 que uno que no existe.
13. **Solo un aviso auténtico cambia algo** (tarea 2.6). `RecepcionDeAvisos` le pregunta a la pasarela configurada si el
    aviso es suyo (`Pasarela::esAutentico()`) antes de traducirlo o guardarlo; si no, responde 401 y no guarda nada. La
    simulada firma cada aviso con HMAC-SHA256 del cuerpo exacto y su llave, en la cabecera `X-Firma-Simulada`, y lo
    compara con `hash_equals`. Un token de sesión no sirve en el webhook. La de Stripe es su cabecera
    `Stripe-Signature` (tarea 3.1; ADR-0024, decisión 3). Las rutas del cobro para la app son solo pedir el checkout y
    consultar el cobro: ninguna lo da por pagado.
14. **Herramientas de desarrollo, solo en local y en las pruebas.** No son rutas ni pantallas del producto ni cumplen un
    escenario propio: sirven para probar a mano pago-E01, E03, E04 y E18, desde el teléfono o sin él.
    - **La página de checkout de desarrollo**, `GET` y `POST /desarrollo/pasarela/checkout/{orden}`
      (`App\Http\Controllers\Desarrollo\CheckoutDeDesarrolloController`): la URL del checkout de la pasarela simulada
      lleva ahí. Muestra el cobro y dos botones, Aprobar y Rechazar. Cada uno manda el aviso simulado por el mismo camino
      del webhook (`CobroSimulado::avisar()`, que lo entrega firmado a `RecepcionDeAvisos`) y regresa a la app por la
      dirección de regreso (`App\Cobro\DireccionDeRegreso`, con `PASARELA_REGRESO`). Sus rutas se registran en
      `routes/web.php` solo en `local` y `testing`, y solo ahí las declara `Autorizacion::rutasSinSesion()`; en cualquier
      otro entorno no existen (404). La llave de la página es la orden simulada, que el servidor solo le da al dueño del
      pedido en su checkout.
    - **`php artisan pago:cobro-de-prueba {pedido} {monto}`**: le crea al pedido un cobro pendiente por un monto
      ficticio. Desde C-296 el checkout crea el cobro por el precio estimado (pago-E14); el comando queda para un pedido
      sin precio estimado, creado antes de pedir los kilos, o para probar otro monto.
    - **`php artisan pago:simular-aviso {pedido} {aprobado|rechazado}`**: manda el aviso simulado del cobro del pedido
      por el mismo camino del webhook, para probar sin el teléfono; si el cobro no tiene checkout, lo abre antes.
    - Los dos comandos se niegan a correr fuera de `local` y `testing`, y todo esto necesita la pasarela simulada, que
      tampoco existe en otro entorno (punto 3).

### La app (tareas 4.1 y 4.2)

Las tomó Claude por delegación de Arthur (C-236), el 2026-11-22, dentro de la decisión 32 y la adenda del 2026-11-22 de
ADR-0010. Ninguna cambia la spec ni un ADR.

15. **`expo-web-browser` entra a `movil/`** (tarea 4.1), en la versión del SDK (`npx expo install expo-web-browser`,
    `~58.1.0`). Es un módulo nativo: **el development build de las dos plataformas se tiene que compilar de nuevo**
    antes de probar el pago en un teléfono. Expo Go ya lo trae (C-240). Su complemento de configuración solo hace algo
    con la opción `experimentalLauncherActivity` de Android, que la app no usa, así que `app.config.ts` no cambia.
16. **Cómo se abre el checkout** (tarea 4.1, `movil/src/pago/checkout.ts`): con la dirección de regreso,
    `openAuthSessionAsync(checkout.url, checkout.regreso)`; en iPhone, con `{ preferEphemeralSession: true }`, y en
    Android, desde el 2026-12-17, con `{ createTask: false }`, como explica el final de este punto. Si el servidor no tiene `PASARELA_REGRESO`
    (`checkout.regreso` en `null`), `openBrowserAsync(checkout.url)`, la alternativa de la adenda: la persona cierra la
    vista al terminar. La app nunca usa `Linking.openURL` para el checkout: saldría a Safari o a Chrome.
    **Por qué `createTask: false` en Android.** La librería no puede cerrar la pestaña de Chrome. Por omisión la abre en
    una ventana aparte, y después de pagar quedaba abierta por detrás de la app, con el número, el vencimiento y el
    código de la tarjeta escritos (grado B, en el emulador:
    `vault/evidencias/estados/recorrido-completo-en-emulador-2026-12-17.md`). En la misma ventana de la app, Android la
    cierra al volver. Si la persona sale a media compra y regresa por Recientes, la página sigue ahí con las dos formas;
    si regresa por el ícono, las dos dicen "No se completó el pago" y ofrecen intentar de nuevo. Lo que se pierde: con
    la ventana aparte, la página vieja todavía se podía buscar en Recientes. Se revierte quitando la opción en
    `movil/src/pago/checkout.ts`.
17. **Cualquier regreso lleva a la espera del cobro** (tarea 4.1). Según el código de `expo-web-browser` 58.1.0 (grado
    B, `movil/node_modules/expo-web-browser/src/WebBrowser.ts`), en iPhone la sesión termina con `success` y la URL de
    regreso, o con `cancel` si la persona cierra la vista; en Android, con `success` y la URL si llega el enlace, o con
    `dismiss` cuando la app vuelve al frente. En el emulador de Android, el regreso lleva a la espera y de ahí a "¡Pedido
    confirmado!" (grado B, 2026-12-17, la misma evidencia); en un teléfono real y en iPhone sigue en grado E, `SIN
    VERIFICAR`. La app no lee el resultado ni la URL: con los cuatro pasa a "Procesando pago", que pregunta al servidor
    (pago-E07). Por qué también al cerrar la vista: la persona pudo pagar y cerrarla antes del regreso, y el servidor es
    el que sabe.
18. **La espera tiene su propia ruta, por el cobro: `/pedido/pago/procesando/[cobro]`** (tarea 4.1). La pantalla de pago
    la abre con `replace` al volver la persona del checkout. Va por el `id_publico` del cobro, que es lo único que trae el
    enlace de regreso, para que ese enlace pueda abrirla.
19. **El enlace de regreso, en `movil/app/+native-intent.tsx`** (tarea 4.1). En Android, al terminar el checkout el
    sistema abre la app con `<esquema>://pago?…` y lo reciben `expo-web-browser`, que cierra la sesión, y `expo-router`,
    que abriría la ruta `/pago`: no existe, así que caería en `+not-found` y de ahí al arranque, y la persona perdería la
    espera. Con la app abierta, el regreso no navega (`redirectSystemPath` devuelve `null`). Si el enlace abre la app,
    porque el sistema la cerró mientras se veía el checkout, lleva a la espera de su cobro; sin cobro, al arranque. Los
    demás enlaces siguen igual. En iPhone el regreso no llega ahí: lo recibe `ASWebAuthenticationSession`.
20. **Los textos no nombran a la pasarela** (tarea 4.1, `movil/src/pago/textos.ts`): "la página segura de pago", no
    el nombre del proveedor. Así, el cambio a Stripe (ADR-0024) solo cambió en la app el botón, que dice "Pagar", y los
    textos que suman OXXO: dónde se paga, y en la espera, que con OXXO el pedido se confirma al pagar la ficha en la
    tienda. El encabezado "Pago" es el del mock A10; del mock no entran el total (DD-012) ni la tarjeta guardada
    (DD-055).
21. **Cuando el checkout no se da** (tarea 4.1; pago-E30, tarea 7.2): el 404 dice "No encontramos este pedido."; los
    409 y el 503, el mensaje del servidor; el 422, el del campo que rechazó; el 401, que la sesión terminó; el 429, el
    de demasiados intentos; sin conexión, una falla del servidor, una respuesta fuera del contrato o una falla sin
    esperarse en la app, los mensajes generales de la app, como el resumen. Ninguno queda vacío ni deja el botón
    ocupado (C-296: en el teléfono de Arthur un 409 no se vio). Si la vista del sistema no se puede abrir, sin escenario propio, el mensaje general; el cobro
    sigue pendiente y el botón lo vuelve a intentar. Mientras pide y mientras el checkout está abierto, un segundo
    toque no pide otro.
22. **Ninguna pantalla tiene campos de tarjeta, con prueba** (pago-E02, SEG-4): la pantalla de pago y la espera no
    tienen ningún campo de texto, y una prueba recorre `movil/app/` y `movil/src/` y falla si algún archivo declara el
    autocompletado de tarjeta del sistema (`cc-…`) o su tipo de contenido (`creditCard…`)
    (`movil/__tests__/pago/abrir-checkout.test.tsx`).
23. **La espera consulta con `useConsultaPeriodica`, cada 5 s** (tarea 4.2, `movil/src/pago/useEsperaDelCobro.ts`). La
    pieza de ADR-0007 recibe ahora cada cuánto consulta, con 30 s por omisión: el seguimiento y la lista de la
    lavandería no cambian. Como ahí, consulta solo con la pantalla visible y la app al frente, y al volver al frente
    consulta de inmediato. Los 3 minutos cuentan desde que la espera empieza, y otra vez desde cada "Volver a
    consultar". A los 3 minutos deja de consultar y dice "Tu pago sigue en revisión".
24. **El resultado lo muestra la pantalla que sigue** (tarea 4.2). Con `pagado`, la espera abre en su lugar la
    confirmación del pedido del cobro (`/pedido/confirmacion/[id]`, confirmacion-E09), que lo pide al servidor y
    muestra su folio. Con `fallido`, vuelve a la pantalla de pago del pedido con `intento=rechazado`: la pantalla dice
    "El pago no se completó. Intenta de nuevo." y su botón pide otra vez el checkout, que reabre el mismo cobro
    (punto 11). Así el mensaje queda donde está el botón, como en el mock A10.
25. **`vencido`, `cancelado` y el 404** (tarea 4.2): la espera lo dice ("Este cobro ya no se puede pagar.", "No
    encontramos este pago.") y deja de consultar. Hoy nada pone los dos primeros (DD-056, DD-012 y DD-016).
26. **Sin conexión o con el servidor caído en la espera** (tarea 4.2), sin escenario propio: como el seguimiento del
    pedido, la falla se dice con los mensajes generales de la app y la consulta sigue cada 5 s; la siguiente respuesta
    la quita. No es un estado nuevo del pago: es la misma lectura que ya hacen las demás consultas periódicas.

### La pasarela de Stripe (tareas 3.1, 3.2, 3.4 y 3.5)

Las tomó Claude el 2026-12-12, por la instrucción de Arthur en C-277, dentro de ADR-0024. La implementación es
`App\Cobro\PasarelaStripe`; la prueba, `servidor/tests/Feature/Pago/PasarelaStripeTest.php`, con las cargas de
`servidor/tests/Feature/Pago/Soporte/CargasDeStripe.php` (grado E, `SIN VERIFICAR`; la tarea 3.3 las cambia por
capturas). Lo que dice la documentación de Stripe, con sus fuentes, está en ADR-0024.

39. **La petición** (`PasarelaStripe::api()`): `https://api.stripe.com`, la misma para el sandbox y para producción;
    `Bearer` con `PASARELA_STRIPE_LLAVE`; `Stripe-Version: 2026-11-18.endive`; el cuerpo de los `POST` como formulario;
    5 s para conectar y 20 s para la respuesta; sin reintentos. Cualquier respuesta fuera de 2xx o sin respuesta es
    `PasarelaNoDisponible` (503), con el código, el tipo y el código del error de Stripe y su `Request-Id`, nunca la
    llave.
40. **La sesión** (pago-E01): `mode=payment`; un solo concepto, "Pedido de lavandería", sin marca, en `mxn`, por el monto
    del cobro en centavos sin pasar por un flotante; `allowed_payment_method_types` con `card` y `oxxo`; el correo de la
    cuenta en `customer_email`, para el checkout y el correo del vale; `locale=es-419`; el `id_publico` del cobro en la
    `metadata` de la sesión y de su intento de pago; `success_url` y `cancel_url` a la página de regreso del servidor
    (decisión 46). Sin meses sin intereses ni tarjeta guardada.
41. **Vence entre 60 y 70 minutos después de pedirla:** al final del bloque de 10 minutos en que se pidió, más una hora.
    Así el cuerpo es el mismo dentro del bloque, y la llave de idempotencia funciona (decisión 42).
42. **La llave de idempotencia** (I15): `checkout:<id_publico del cobro>:<orden que tenía o sin-orden>:<inicio del
    bloque>`. Si la sesión se creó pero la respuesta se perdió, el reintento del mismo bloque devuelve la misma sesión.
43. **Cuándo se reabre la sesión** (`checkoutVigente()`, `GET /v1/checkout/sessions/{id}?expand[]=payment_intent`):
    primero, si `payment_status` es `paid` o `no_payment_required`, o su intento de pago está `succeeded` o
    `processing`, no se reabre ni se crea otra: 409 (pago-E21). Después, la URL de la sesión mientras esté `open` y no
    haya pasado su `expires_at`; o, si está completa con su intento en `requires_action` y un vale de OXXO que no ha
    vencido, la página del vale (pago-E12). Si no, se crea otra. Una sesión que Stripe no tiene (404) no se reabre.
44. **La firma de los avisos** (pago-E09): ver ADR-0024, decisión 3. Se compara con `hash_equals` contra cada `v1`, y el
    `t` dista de la hora del servidor a lo más 300 s, en los dos sentidos. Sin `PASARELA_STRIPE_LLAVE_AVISOS` es
    `PasarelaNoDisponible`: el webhook responde 503 y Stripe reintenta.
45. **Cómo se traducen sus avisos:** la tabla de ADR-0024, decisión 3. La orden es el `id` de la sesión; un
    `payment_intent.payment_failed` no trae sesión y su cobro se encuentra por la metadata (decisión 47). El monto es el
    `amount_total` de la sesión o el `amount` del intento, en pesos. Con tarjeta y OXXO, el único método diferido es OXXO:
    el aprobado de una sesión completada es con tarjeta y el del pago diferido es en efectivo.
46. **El regreso** (`/pasarela/regreso`, `App\Http\Controllers\RegresoDelCheckoutController`): Stripe recomienda
    una página web como `success_url` y el esquema de la app detrás de ella. La página valida que `resultado` sea `exito`
    o `error` y que `pago` sea un ULID (si no, 404) y redirige a `PASARELA_REGRESO` con los dos; sin `PASARELA_REGRESO`,
    pide volver a la app. No lee ni cambia ningún cobro. Es pública, declarada en `Autorizacion::rutasSinSesion()`.
47. **Lo que el aviso le hace al cobro, para toda pasarela** (`EfectoDelAviso`; pago-E21 a pago-E23): se busca el cobro
    por su orden y, si no hay, por el `id_publico` de la metadata, en la misma pasarela. Un aprobado de otra orden paga el
    cobro y lo deja con la orden pagada, con su nota; si el cobro ya estaba pagado con otra orden, no cambia y queda la
    nota del posible doble cobro. Si el monto del aviso no cuadra con el del cobro, el cobro se paga y queda la nota. El
    método del aviso, si lo trae, se guarda en el cobro. La pasarela simulada manda el monto y el cobro de su orden, y no
    reabre una orden que ya cobró.
48. **Los pagos del periodo** (`pagosDelPeriodo()`; administracion-E20): `GET /v1/checkout/sessions?status=complete`,
    de 100 en 100, con `expand[]=data.payment_intent.latest_charge.balance_transaction` y `starting_after`. Se para
    cuando `has_more` es falso o cuando la última sesión de la página se creó antes del inicio del periodo menos 8 días
    y 70 minutos (un vale de OXXO de hasta 7 días que vence a las 23:59, más la sesión). El movimiento de cada sesión
    pagada es el monto de su cargo, con la comisión y la fecha de su movimiento del saldo, o la fecha del cargo si no
    trae movimiento. Una sesión sin cargo no da movimiento. Un cursor repetido es `PasarelaNoDisponible`.
49. **Las variables del entorno:** `PASARELA=stripe`, `PASARELA_STRIPE_LLAVE` (la secreta o una restringida) y
    `PASARELA_STRIPE_LLAVE_AVISOS` (la del endpoint de avisos), en `config/pasarela.php`. La publicable no se usa.
50. **Conekta se retiró** (ADR-0024, decisión 8): su clase, su configuración, sus pruebas y sus cargas. Lo de abajo queda
    como registro.

### El reembolso al cancelar (tareas 6.1 a 6.3)

Las tomó Claude el 2026-12-14, con la regla de C-259 y C-289 que cierra DD-016, dentro de ADR-0024 y del modelo de datos
(`reembolsos`). Ninguna cambia un ADR.

51. **Una sola operación escribe en `reembolsos`:** `App\Cobro\ReembolsoDelCobro`. No sabe por qué se reembolsa: la
    llaman la cancelación (`App\Pedidos\CancelacionDelPedido`) y, desde el 2026-12-15, el rechazo (decisión 57).
52. **Dos pasos.** `registrarTodoLoPagado()` va dentro de la transacción de quien lo pide: con el cobro bloqueado, guarda
    un reembolso `pendiente` por el monto del cobro menos lo pendiente y lo reembolsado (lo fallido no cuenta); la resta
    la hace la base, con decimales. Así la suma nunca pasa de lo pagado, la regla que no cabía en un `CHECK`. `enviar()`
    va ya confirmada la transacción: se lo pide a la pasarela del cobro (`Pasarelas::porCodigo($cobro->pasarela)`) y
    guarda lo que respondió. La cancelación nunca depende de la pasarela.
53. **`Pasarela::reembolsar(Reembolso): ReembolsoDePasarela`,** sin proveedor: la referencia del reembolso y su estado con
    los valores de `reembolsos.estado`. `ReembolsoNoAdmitido` si la pasarela no reembolsa ese medio;
    `PasarelaNoDisponible` si no responde o lo rechaza. En los dos casos el reembolso se queda `pendiente`, sin
    referencia, y el motivo va al registro. Volver a enviarlo usa la misma llave de idempotencia.
54. **Con Stripe:** `GET /v1/checkout/sessions/{id}` para el `payment_intent` de la sesión del cobro (la sesión completa
    lo trae como su id: captura `tests/Feature/Pago/Soporte/CapturasDeStripe/sesion-pagada-con-tarjeta.json`), y
    `POST /v1/refunds` con ese `payment_intent`, `amount` en centavos, `reason=requested_by_customer`, el cobro y el
    reembolso en su `metadata` y la llave `reembolso:<id_publico del cobro>:<id del reembolso>`. `succeeded` es
    reembolsado; `pending` y `requires_action`, pendiente con su referencia; `failed` y `canceled`, fallido (grado E,
    docs.stripe.com/api/refunds/create y /object, consultadas el 2026-12-14; la tarea 6.3 lo vio en el sandbox).
55. **OXXO no se reembolsa por la API:** "OXXO payments can't be refunded. If you want to allow refunds of OXXO payments,
    create a separate process to credit your customers." (grado E, docs.stripe.com/payments/oxxo, "Reembolsos",
    consultada el 2026-12-14, SIN VERIFICAR). Un cobro con `metodo = efectivo` no se le pide a Stripe: su reembolso queda
    pendiente, la app le dice a la persona que lo hace soporte (estados-E20) y la administración lo tiene que ver
    (pago-E24). Por qué medio se devuelve y quién lo hace espera su DD.
56. **Lo que faltaba el 2026-12-14** (el aviso `refund.updated`, y quién vuelve a enviar un pendiente sin referencia)
    lo resuelven las decisiones 59 y 60.

### El rechazo de un pedido pagado y los reembolsos por atender (tareas 6.4 a 6.7)

Las tomó Claude el 2026-12-15, por el paquete P4 de la auditoría de esa noche (hallazgos A4 e I11), dentro de ADR-0024 y
su adenda del mismo día. Son grado D; la regla del rechazo es la lectura provisional de una DD abierta.

57. **El rechazo devuelve todo lo pagado** (pago-E25). DD-103 pregunta qué pasa con el pedido y el pago tras el rechazo
    y sigue abierta; la lectura provisional, recomendación de Claude, es la misma de la cancelación a tiempo (C-259 y
    C-289): el pedido termina `rechazado` y se le devuelve a su dueño todo lo que pagó, por la pasarela, al mismo medio.
    `CambioDeEstado::rechazar()` registra el reembolso (`registrarTodoLoPagadoDelPedido()`, el mismo de la cancelación)
    en la transacción del rechazo y lo envía al confirmarse. El motivo del reembolso es "La lavandería rechazó el
    pedido."; el de la lavandería queda en el evento. No es configuración: la otra respuesta posible de DD-103 (que pase
    a otra lavandería) no es un valor, es otra operación.
58. **Idempotencia de punta a punta** (pago-E26; I11). La llave de Stripe ya era la del reembolso
    (`reembolso:<cobro>:<id>`); la simulada hace lo mismo con sus libros en la caché, así que el reintento devuelve el
    mismo reembolso. `enviar()` guarda la respuesta solo si el reembolso sigue `pendiente` y sin referencia (un `UPDATE`
    condicionado, sin bloquear la fila mientras se espera a la pasarela): si el aviso llegó antes, lo suyo se queda. La
    base no admite la misma referencia en dos reembolsos (único parcial en `id_pasarela_reembolso`). Stripe guarda la
    llave al menos 24 horas (grado E); un reintento más tarde de un reembolso que sí se hizo lo rechaza Stripe por el
    monto, y el aviso de la decisión 59 lo pone al día.
59. **Los avisos de reembolso** (pago-E28; adenda del 2026-12-15 de ADR-0024). `refund.created`, `refund.updated` y
    `refund.failed` se traducen a un evento sin proveedor nuevo, `reembolso` (el `CHECK` de `eventos_pasarela.tipo` lo
    admite desde la migración del 2026-12-15), con la referencia, el estado traducido como en la respuesta, el monto y el
    cobro y el reembolso de su `metadata`. `ReembolsoDelCobro::aplicarAviso()` encuentra el reembolso por su referencia
    o, si la respuesta se perdió, por la llave de la metadata con su cobro, y lo pone al día solo hacia adelante:
    pendiente a lo que diga; reembolsado solo a fallido (Stripe puede fallar uno que dio por hecho); fallido no cambia.
    `charge.refund.updated` no se escucha: solo llega con algunos métodos, y `refund.updated` los cubre todos (grado E,
    docs.stripe.com/api/events/types, consultada el 2026-12-15). La lista de avisos que espera el endpoint vive en
    `PasarelaStripe::AVISOS_ESPERADOS`.
60. **Los reembolsos por atender** (pago-E27; tarea 6.4). Son los `pendiente` sin referencia (el efectivo de OXXO, o la
    pasarela que no respondió) y los `fallido`, sin resolver (`Reembolso::porAtender()`), con su razón: `efectivo`,
    `sin_respuesta` o `fallido`. La administración los ve en la página "Reembolsos por atender" del panel y en
    `GET /api/administracion/reembolsos`, con su renglón en "Para atender" del tablero de la app. Puede:
    - **resolverlo a mano** con una nota obligatoria de cómo se devolvió el dinero: queda `reembolsado`, con
      `resuelto_en`, `id_usuarios` (su cuenta) y `nota`, que van juntas y solo en uno reembolsado (`CHECK`). Resolver es
      decir que el dinero ya se devolvió por otro medio, como la transferencia que DD-148 recomienda para OXXO; si la
      pasarela también lo hace después, el aviso lo anota como posible devolución doble;
    - **reintentarlo en la pasarela**, solo el que se quedó sin respuesta, con la misma llave (decisión 58).
    Un reembolso que ya no espera responde 409 (`ReembolsoYaAtendido`). El reembolso lleva `id_publico` para la API.
61. **Lo que ve el usuario** (estados-E19). `GET /api/pedidos/{id_publico}` trae `rechazo` (el motivo y la hora) además
    de `reembolso`; la app lo dice en el detalle y "Mis pedidos" nombra el rechazado, como el cancelado. El aviso al
    teléfono va en la lista de excepciones de `config/avisos.php`, aparte de los momentos del contrato, y el correo es
    `CorreoDeRechazo` (avisos-E22 y avisos-E23).
62. **Lo que no cambia:** el monitoreo sigue contando el rechazado como activo, y el tablero lo marca "Por confirmar ·
    DD-103, DD-016": si un rechazado cuenta como cancelado en los indicadores es parte de DD-103 y no se toca aquí.

### Volver a pagar, el monto a la vista y la espera al volver (tareas 7.3 y 7.4; C-296, 2026-12-15)

En el teléfono de Arthur, un pedido sin pagar desaparecía: "Mis pedidos" solo traía confirmados y la pantalla de pago
solo se alcanzaba desde el resumen recién hecho; la pantalla de pago no decía cuánto; y al cerrar el checkout de Stripe
sin pagar, la espera decía "Tu pago sigue en revisión… si elegiste OXXO". Lo que se decidió aquí (grado D; ninguna
sale del contrato):

63. **"Mis pedidos" trae también los que esperan su pago** (`Pedido::scopeConfirmadosOPorPagar()`), sin folio y con
    `por_pagar`: su monto, si se puede pagar y, si no, por qué. El detalle (`GET /api/pedidos/{id}`) lleva lo mismo. La
    regla es una sola, `App\Pedidos\PagoPendiente`, y la usa también el checkout. El historial de la administración no
    cambia: sigue con los confirmados.
64. **Una ventana de recolección que ya empezó no se paga** (pago-E31): la agenda no la ofrece al crear el pedido
    (agenda-E09), y tampoco se cobra después; el checkout responde 409, "La hora de recolección de este pedido ya pasó.
    Haz un pedido nuevo.", con el cobro nuevo o el que ya existía. No cancela ni cambia el pedido: qué le pasa a uno que
    no se paga lo fijan DD-012 y DD-123.
65. **Un pedido por pagar no se cancela:** ya lo decía estados-E30, y se respeta. No hay pago que reembolsar; si se
    quisiera quitar de la lista, es una regla nueva para DD-012.
66. **La pantalla de pago y la confirmación dicen el monto** con `GET /api/pedidos/{id}` (`monto_estimado`, los kilos de
    su servicio): "Total a pagar" y "Pagaste", con "Precio estimado por 5.5 kg de Lavado estándar. No incluye el
    envío." Si el pedido no llega, la pantalla de pago se usa igual.
67. **La espera pregunta a la pasarela en qué va la orden** (pago-E33): `Pasarela::estadoDeLaOrden()` da
    `pago_en_camino`, `pago_en_tienda` o `sin_completar` (`App\Cobro\EstadoDeLaOrden`), y `GET /api/pagos/{id}` lo
    devuelve en `espera` mientras el cobro está pendiente (`App\Cobro\EsperaDelCobro`). Con Stripe es la misma lectura
    de la sesión que `checkoutVigente()`: pagada o con su pago en proceso, en camino; completa con su vale de OXXO
    vigente, en la tienda; abierta, vencida o que no existe, sin completar. Si la pasarela no responde, `espera` va
    vacía y la app sigue esperando como antes. La app deja de consultar en cuanto sabe que no se completó o que la ficha
    espera, así que a Stripe se le pregunta pocas veces por regreso. La simulada lleva sus fichas en la caché
    (`generarFicha()`, para las pruebas).

### La pasarela de Conekta (retirada el 2026-12-12)

Las tomó Claude por delegación de Arthur (C-236), el 2026-11-22, dentro de ADR-0010 y su segunda adenda. Ninguna
cambia la spec. **Desde el 2026-12-12 no rigen:** Stripe reemplazó a Conekta (ADR-0024) y su código se retiró; quedan en
la historia de git (`404790f7`). La 27 se aparta del texto de ADR-0010, decisión 1, y por eso va con su propuesta de adenda al final de
esta sección. La implementación es `App\Cobro\PasarelaConekta`; la prueba, `servidor/tests/Feature/Pago/PasarelaConektaTest.php`,
con las cargas de `servidor/tests/Feature/Pago/Soporte/CargasDeConekta.php`.

**Lo que salió de la documentación de Conekta.** Todo es grado E, `SIN VERIFICAR`, consultado el 2026-11-22 en
`developers.conekta.com`, en las páginas en Markdown que lista su índice `llms.txt`. Lo comprueba la tarea 3.3 en el
sandbox; cada carga de prueba lo dice en su comentario.

| Qué | Página |
|---|---|
| Autenticación: `Authorization: Bearer <llave privada>`; una llave pública y una privada por modo, sandbox o producción | `/reference/autenticación` |
| Versión: `Accept: application/vnd.conekta-v2.3.0+json`; la vigente es la 2.3.0, y hay 2.1.0 y 2.2.0 | `/reference/autenticación`, `/reference` |
| Forma de las llaves: empiezan con `key_`, con `prefix`, `role` (`private` o `public`) y `livemode` aparte | `/reference/createapikey`, `/reference/getapikeys` |
| Crear la orden: `POST /orders`, con `currency`, `customer_info` (`name`, `email` y `phone`, obligatorios), `line_items` (`unit_price` en centavos) y `checkout` (`type: HostedPayment`, `allowed_payment_methods`, `expires_at` de 5 minutos a 365 días, `success_url`, `failure_url`, `monthly_installments_enabled`, `force_save_card`, `max_failed_retries`); responde `id` y `checkout.url` | `/reference/createorder`, `/docs/componente-de-pago` |
| Consultar la orden: `GET /orders/{id}`, con `payment_status` y `checkout.expires_at` | `/reference/getorderbyid` |
| Listar órdenes: `GET /orders`, `limit` de 1 a 250, `payment_status`, `next` y `previous`; responde `data`, `has_more`, `next_page_url` y `previous_page_url`; cada cargo trae `status`, `amount`, `fee` y `paid_at` | `/reference/getorders`, `/reference/next` |
| Errores: `type`, `log_id` y `details[]` con `code` y `message` | `/reference/createorder` (esquema `error`) |
| Los avisos: un evento con `id`, `type` y `data.object`; los de la orden (`order.paid`, `order.declined`, `order.expired`, `order.pending_payment`…) y los del cargo (`charge.paid`, `charge.declined`…); la guía del checkout pide escuchar `order.paid`, `order.pending_payment` y `order.declined` | `/docs/order`, `/docs/charge`, `/docs/componente-de-pago` |
| Reintentos: cualquier respuesta fuera de 2xx se reintenta, 13 veces en 24 horas | `/docs/reintentos-de-notificación`, `/docs/códigos-de-error-http` |
| La firma de los avisos | `/docs/autenticación-webhooks` (ver "Open Questions") |
| `conekta/conekta-php`: la 9.0.0, del 2026-07-10, y la 7.2.0, del 2026-07-14; las dos piden `guzzlehttp/guzzle` ^7.3 | Packagist, `repo.packagist.org/p2/conekta/conekta-php.json` |

27. **La API se llama con el cliente HTTP de Laravel, no con `conekta-php`.** ADR-0010, decisión 1, dice que `api` crea
    la orden "con `conekta-php`". Por qué no:
    - las pruebas simulan el cliente con `Http::fake` y `Http::preventStrayRequests()`, así que ninguna puede llamar a
      Conekta por descuido; el SDK trae su propio Guzzle y habría que inyectarle un manejador falso;
    - el SDK solo envuelve las mismas llamadas REST: los avisos y la lista por cursor se leen del JSON de todos modos;
    - es una dependencia menos que ceder al cliente (`NSV-2026-001-v8.pdf:10:Cláusula IX`).

    Lo que no cambia: la orden, el checkout redirigido y el webhook de ADR-0010. Si Arthur prefiere el SDK, se cambia
    solo el interior de `PasarelaConekta`; la interfaz y las pruebas siguen. Va con su propuesta de adenda (abajo).
28. **La petición** (`PasarelaConekta::api()`): `https://api.conekta.io`, la misma para el sandbox y para producción;
    `Bearer` con `PASARELA_CONEKTA_LLAVE`; `Accept` de la versión 2.3.0; `Accept-Language: es`; 5 s para conectar y 20 s
    para la respuesta; sin reintentos: quien pide el checkout lo vuelve a pedir.
29. **La orden** (pago-E01): el monto del cobro en centavos, sacados del texto `"180.00"` sin pasar por un flotante; un
    solo concepto, "Pedido de lavandería", sin marca (`CLAUDE.md` §5); `metadata.pago` con el `id_publico` del cobro,
    para encontrarla en el panel de Conekta; `customer_info` con el nombre de la cuenta o, sin nombre, su correo (como lo
    muestra el panel), su correo y su teléfono si lo tiene; y el checkout `HostedPayment` solo con `card` (el efectivo
    espera DD-056), sin meses sin intereses (el contrato pide tarjeta de crédito o débito, `NSV-2026-001-v8.pdf:16:ANEXO
    A, Sección A.3`), con las direcciones de regreso de `DireccionDeRegreso`. Sin `PASARELA_REGRESO`, la orden va sin
    ellas.
30. **El checkout dura una hora** (`VIGENCIA_DEL_CHECKOUT_EN_MINUTOS`). La persona lo abre al pagar; si vence, pedirlo
    otra vez crea otra orden para el mismo cobro (pago-E01). Corto, porque un checkout que sigue abierto se puede pagar
    aunque el cobro ya no lo espere (DD-016). La misma hora acota cuánto lee la conciliación (decisión 35).
31. **Cuándo sigue vigente el checkout** (`checkoutVigente()`, `GET /orders/{id}`): mientras trae su URL, no venció su
    `expires_at` y la orden no está `expired`, `canceled` ni `voided`. Una orden pagada, o con un intento declinado,
    conserva su checkout: crear otra dejaría dos órdenes pagables del mismo cobro, y el pago de la vieja ya no encontraría
    su cobro. Una orden que Conekta no tiene (404), por ejemplo de otra cuenta, no está vigente.
32. **Cuando Conekta falla:** cualquier respuesta fuera de 2xx, una conexión que no responde o una respuesta sin `id` o
    sin `checkout.url` es `PasarelaNoDisponible`: el pago responde 503 y el cobro no cambia. El motivo va al registro
    con el código, el `type` y el `log_id` de Conekta, nunca con la llave.
33. **Cómo se traducen sus avisos** (`traducir()`; pago-E03 y E04): `order.paid` es aprobado, `order.declined` es
    rechazado y `order.expired` es vencido, los de la orden que pide escuchar su guía del checkout. Cualquier otro,
    también `charge.paid` y `charge.declined`, es `otro`: se guarda y no cambia el cobro. Por qué no los del cargo: el
    checkout deja reintentar, así que un cargo declinado es un intento y no el pago; y con los dos, cada pago llegaría dos
    veces. El id del evento es el `id` de arriba; la orden, el `id` del objeto si es una orden o su `order_id` si es un
    cargo. Un cuerpo sin JSON, sin `id` o sin `type` no se reconoce (400).
34. **Ningún aviso de Conekta es auténtico hasta la tarea 3.1** (`esAutentico()`; pago-E09). Lanza
    `PasarelaNoDisponible`: el webhook responde 503, no guarda el aviso y el cobro no cambia. 503 y no 401 porque no es
    que el aviso sea falso: falta con qué comprobarlo. Conekta lo reintenta durante 24 horas, así que los avisos de un
    sandbox recién conectado no se pierden si la 3.1 llega a tiempo.
35. **Los pagos del periodo** (`pagosDelPeriodo()`; administracion-E20): `GET /orders?payment_status=paid&limit=250`,
    con `next` igual al id de la última orden de la página anterior. Se para cuando `has_more` es falso o cuando la
    última orden de la página se creó antes del inicio del periodo menos la vigencia del checkout (decisión 30): una
    orden con tarjeta se paga en su checkout, así que una creada antes ya no tiene su pago en el periodo. El movimiento de
    cada orden suma sus cargos `paid`, con su `fee` si lo traen, y lleva el `paid_at` del último; una orden sin cargo
    pagado con fecha no da movimiento, y la conciliación lo muestra como pago sin movimiento (administracion-E21). Un
    cursor repetido es `PasarelaNoDisponible`, para no pedir la misma página para siempre. Una orden creada a mano en el
    panel de Conekta mucho antes del periodo y pagada en él no se leería: no es un pago de la plataforma.
36. **Conekta existe en todos los entornos** (`App\Cobro\Pasarelas`): si cobra en su sandbox o en producción lo dice su
    llave, no el código. La simulada sigue solo en local y en las pruebas.
37. **Las variables del entorno:** `PASARELA=conekta` la elige y `PASARELA_CONEKTA_LLAVE` es su llave privada (en
    `config/pasarela.php`, `pasarela.conekta.llave`, con el mismo patrón que `PASARELA_SIMULADA_LLAVE`). La llave pública
    no se usa: la tarjeta se escribe en el checkout de Conekta. La de los avisos llega con la tarea 3.1. En las pruebas,
    `PASARELA` sigue en `simulada` (`phpunit.xml`); las de Conekta ponen su configuración.
38. **`verificar_secretos.py` detecta las llaves de Conekta** (DD-102, punto 3), las cuatro con un solo patrón, porque
    comparten la forma (`key_` y 16 o más letras y números), salvo un marcador de la documentación hecho de una sola
    letra. Su prueba, `herramientas/ci/test_verificar_secretos.py`, arma las llaves al correr y la corre la integración
    continua.

**Propuesta de adenda a ADR-0010** (para que Arthur la acepte o la rechace; no se editó el ADR):

> **Adenda: el cliente de la API de Conekta.** La decisión 1 dice "`api` crea la orden con `conekta-php`". Se precisa:
> `api` crea la orden y lee las de la conciliación con la API REST v2 de Conekta por el cliente HTTP de Laravel, detrás
> de la interfaz neutral del cobro (`App\Cobro\PasarelaConekta`). El mecanismo no cambia: checkout redirigido y pago
> confirmado por webhook. Por qué: las pruebas simulan el cliente y no pueden llamar a Conekta por descuido, el SDK solo
> envuelve las mismas llamadas, y es una dependencia menos que ceder. Criterio de reversión: si la tarea 3.3 encuentra en
> el sandbox algo que solo resuelve el SDK, se usa el SDK dentro de la misma clase. Costo de revertir: bajo, una clase.

## Contrato de la API

El contrato con que se harán las tareas 4.1 (pago-E02) y 4.2 (pago-E08) de la app. Todo va bajo `/api`, en JSON. Los
instantes van en UTC (`…Z`) y los montos en pesos, como texto con dos decimales (`"180.00"`).

**Sesión y acceso.** Las dos rutas de la app llevan `Authorization: Bearer <token>` y pasan por el componente de
autorización con el rol de usuario (`auth:sanctum` y `autorizar:usuario`). Las respuestas de error comunes:

| Código | Cuerpo | Cuándo |
|---|---|---|
| 401 | `{ "message": "Unauthenticated." }` | Sin sesión, o con un token revocado |
| 403 | `{ "message": "Esta cuenta no tiene acceso." }` | La cuenta no tiene el rol de usuario: lavandería, repartidor o administración |

### El pago

Como sale en las dos rutas:

```json
{
  "id_publico": "01jd8x6m3v2c9q4w5e7r8t0y1z",
  "pedido": "01jd8x6m3v2c9q4w5e7r8t0y1a",
  "tipo": "cobro",
  "metodo": "tarjeta",
  "estado": "pendiente",
  "monto": "180.00",
  "pagado_en": null
}
```

- `id_publico`: el del cobro, el que consulta "Procesando pago".
- `pedido`: el `id_publico` del pedido que cobra.
- `estado`, lo que la app hace con cada uno:
  - `pendiente`: el pago no se ha confirmado; "Procesando pago" sigue consultando.
  - `pagado`: la pasarela confirmó el pago con su aviso; el pedido ya está Confirmado, con su folio. La app muestra la
    confirmación con `GET /api/pedidos/{pedido}` (Módulo A #11, `resumen-y-confirmacion`).
  - `fallido`: el último intento se rechazó (pago-E04). La app lo dice y ofrece volver a intentar con el mismo cobro:
    otra vez `POST /api/pagos/checkout`.
  - `vencido` y `cancelado`: ya no se paga. Hoy no los pone nada: esperan DD-056 y DD-012. Cancelar un pedido pagado
    (C-259 y C-289) no cambia su cobro: sigue `pagado`, y lo que se devuelve va en `reembolsos` (pago-E16).
- `pagado_en`: la hora en que servidor/ recibió la confirmación; `null` mientras no está pagado.
- No lleva la llave interna, la plaza, la pasarela, la referencia de la orden ni ningún dato de tarjeta.

### `POST /api/pagos/checkout` (pago-E01 y pago-E02)

```json
{ "pedido": "01jd8x6m3v2c9q4w5e7r8t0y1a" }
```

Solo el pedido. Cualquier otro campo, como un monto, un estado, un método o que ya pagó, se ignora: el monto es el del
cobro que guarda servidor/, y la persona elige tarjeta u OXXO en el checkout (ADR-0024).

- **200** `{ "checkout": { "url": "https://…", "regreso": "<esquema de la app>://pago" }, "pago": { …el pago… } }`.
  - La app abre `checkout.url` con `openAuthSessionAsync(checkout.url, checkout.regreso)` de `expo-web-browser`; en
    iPhone, con `preferEphemeralSession` (adenda del 2026-11-22 de ADR-0010). Ninguna pantalla de la app pide la tarjeta.
  - `checkout.regreso` sale de `PASARELA_REGRESO` en el `.env` del servidor y debe ser el esquema de la app
    (`APP_IDENTIFIER` de `movil/`) seguido de `://pago`. `null` si el servidor no lo tiene configurado.
  - Pedirlo otra vez devuelve el mismo checkout mientras siga vigente, o la ficha de OXXO si espera el pago (pago-E12);
    si ya no lo está, uno nuevo para el mismo cobro.
  - Con el cobro `fallido`, lo reabre: `pago.estado` vuelve a `pendiente`.
- **404** `{ "message": "No existe el pedido." }`: el pedido no existe, no es un ULID o es de otra cuenta; los tres
  igual y sin datos (ADR-0019, decisión 3). Se busca antes de revisar el método: el pedido ajeno responde 404 aunque el
  método venga mal.
- **La primera vez crea el cobro** (pago-E14, desde el 2026-12-15 con C-296): si el pedido no tiene cobro, sigue en el
  estado previo al pago y tiene su precio estimado (`pedidos.monto_estimado`, kilos por precio por kilo, sin el envío),
  `servidor/` le crea su cobro pendiente por ese monto, en la pasarela configurada, con el pedido bloqueado, y abre su
  checkout. Si la pasarela no puede crear la orden, responde 503 y no queda ningún cobro.
- **409** `{ "message": "…" }`, sin tocar el cobro, con uno de:
  - "Este pedido no tiene precio estimado. Hazlo de nuevo para pagarlo.": el pedido no tiene cobro y no se le puede
    crear, como uno creado antes de pedir los kilos. En local, `pago:cobro-de-prueba` le crea uno por un monto ficticio
    (ver "Cómo se prueba en local").
  - "La hora de recolección de este pedido ya pasó. Haz un pedido nuevo.": el pedido sigue por pagar y su ventana de
    recolección ya empezó (pago-E31, decisión 64);
  - "Este pedido ya está pagado.";
  - "Ya recibimos tu pago; en un momento se confirma tu pedido.": la pasarela ya cobró la orden y su aviso no ha llegado
    (pago-E21);
  - "Este cobro ya no se puede pagar.": vencido o cancelado.
- **422** `{ "message": "…", "errors": { "pedido": ["…"] } }`: "Falta el pedido.", antes de buscarlo.
- **503** `{ "message": "El pago no está disponible por ahora." }`: el servidor no tiene pasarela en su entorno.

### El regreso desde el checkout

Al terminar, el checkout regresa a la página del servidor `/pasarela/regreso?resultado=…&pago=…` (ADR-0024, decisión
4), que lleva a la app por su dirección de regreso, con el resultado y el cobro:

    <regreso>?resultado=exito&pago=<id_publico del cobro>
    <regreso>?resultado=error&pago=<id_publico del cobro>

`openAuthSessionAsync` lo entrega a la app con la URL de regreso; si la persona cierra la vista, sin ella (cómo lo nombra
`expo-web-browser` en cada sistema es grado E, `SIN VERIFICAR`, y lo ve la tarea 4.1). **Ningún regreso confirma el
pago** (pago-E07): con cualquiera de ellos, la app pasa a "Procesando pago" y consulta el cobro. `resultado` solo sirve
para el texto mientras llega la confirmación.

### `GET /api/pagos/{id_publico}` (pago-E04 y pago-E08)

Lo que consulta "Procesando pago": cada 5 s, hasta 3 minutos (decisión 32; adenda del 2026-11-22 de ADR-0010).

- **200** `{ "pago": { …el pago… }, "espera": null | "pago_en_camino" | "pago_en_tienda" | "sin_completar" }`. Con
  `pagado`, `fallido`, `vencido` o `cancelado`, la app deja de consultar y muestra el resultado. Con `pendiente`,
  `espera` es lo que dice la pasarela de su orden (pago-E33, decisión 67): con `sin_completar`, la app dice que no se
  completó el pago y ofrece intentar de nuevo; con `pago_en_tienda`, que la ficha de OXXO está lista; con
  `pago_en_camino` o vacía, sigue esperando. A los 3 minutos en `pendiente`, deja de esperar, dice que el pago sigue en
  revisión y ofrece volver a consultar.
- **404** `{ "message": "No existe el pago." }`: no existe, no es un ULID o es de un pedido de otra cuenta.
- La consulta solo lee: aunque lleve que ya pagó en sus parámetros, no cambia nada (pago-E07).

### El webhook, que no es de la app

`POST /api/pasarela/avisos` lo manda la pasarela, sin sesión. Es el único camino por el que un cobro queda pagado o
fallido. La app no lo llama.

### Cómo se prueba en local

Con `PASARELA=simulada`, `PASARELA_SIMULADA_LLAVE` (cualquier texto) y `PASARELA_REGRESO` (el esquema de la app seguido
de `://pago`) en `servidor/.env`:

1. La app crea el pedido al aceptar el resumen (`POST /api/pedidos`), con las prendas y los kilos de otras prendas que
   eligió la persona. El catálogo de prendas se carga antes, una vez, con `php artisan pedidos:cargar-prendas <archivo>`.
2. El cobro lo crea el checkout por el precio estimado (pago-E14). Solo un pedido sin precio estimado, creado antes de
   pedir los kilos, necesita `php artisan pago:cobro-de-prueba <id_publico del pedido> <monto>`.
3. La app pide el checkout. Su URL abre la página de checkout de desarrollo del propio servidor,
   `/desarrollo/pasarela/checkout/{orden}`, con dos botones:
   - **Aprobar**: manda el aviso simulado de aprobado por el camino del webhook; el cobro queda pagado y el pedido
     Confirmado, con su folio. Regresa a la app con `resultado=exito`.
   - **Rechazar**: manda el aviso simulado de rechazo; el cobro queda `fallido`. Regresa con `resultado=error`.
4. Sin el teléfono, el aviso se manda con `php artisan pago:simular-aviso <id_publico del pedido> aprobado|rechazado`.

La página y los dos comandos solo existen en local y en las pruebas; en el entorno de prueba en internet y en
producción, la página no está registrada y los comandos se niegan a correr. La URL del checkout usa `APP_URL`, que debe
ser una dirección a la que llegue el teléfono, como la del túnel de ADR-0012.

**Con Stripe (tarea 3.3).** Con `PASARELA=stripe`, `PASARELA_STRIPE_LLAVE` (la secreta del sandbox) y
`PASARELA_STRIPE_LLAVE_AVISOS` (la del endpoint de avisos), solo en `servidor/.env`, y `APP_URL` en la dirección del
túnel de ADR-0012:

1. En el Dashboard del sandbox se activa OXXO (Settings, Payment methods) y se crea el endpoint de avisos a
   `<APP_URL>/api/pasarela/avisos` con los ocho eventos de `PasarelaStripe::AVISOS_ESPERADOS` (los cinco del cobro de
   ADR-0024, decisión 3, y los tres del reembolso de su adenda del 2026-12-15) y la versión `2026-11-18.endive`. Su
   llave de firma va en `PASARELA_STRIPE_LLAVE_AVISOS`. En la máquina, `stripe listen` hace lo mismo, con su propia
   llave de firma, y tiene que pedir los mismos ocho; sin `refund.*`, un reembolso que Stripe deja pendiente no se pone
   al día:

   ```
   stripe listen --forward-to <APP_URL>/api/pasarela/avisos --events checkout.session.completed,checkout.session.async_payment_succeeded,checkout.session.async_payment_failed,checkout.session.expired,payment_intent.payment_failed,refund.created,refund.updated,refund.failed
   ```
2. Los pasos 1 a 3 de arriba son los mismos, y la URL del checkout es la de Stripe. Con tarjeta, la de prueba de Stripe;
   con OXXO, una cuenta cuyo correo lleve `succeed_immediately@` o `expire_immediately@` antes del dominio.
3. El aviso llega por el túnel y deja el cobro pagado, fallido o igual; la app lo ve en "Procesando pago".

La página de desarrollo y los dos comandos no sirven con Stripe.
