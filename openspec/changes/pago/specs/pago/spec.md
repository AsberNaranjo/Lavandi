## ADDED Requirements

### Requirement: Pago con tarjeta de crédito o débito por la pasarela

El sistema DEBE (MUST) permitir que el usuario pague su pedido dentro de la app con tarjeta de crédito o débito a
través de la pasarela, con su checkout alojado. `servidor/` crea la orden en la pasarela con el monto que él mismo
calcula, nunca con un monto que mande la app, y la app abre el checkout que esa orden devuelve. La persona elige en el
checkout si paga con tarjeta o en efectivo en OXXO.

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` (Módulo A #10: "Conekta: tarjeta de crédito o débito y OXXO
Pay") y `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` ("Permite que el usuario pague dentro de la aplicación") · C →
C-254 y C-277 (Arthur: EL CLIENTE autorizó cambiar Conekta por Stripe; se construye por esa Orden de Cambio,
`NSV-2026-001-v8.pdf:8:Cláusula IV`, cuyo documento firmado falta archivar, DD-079) · D → ADR-0024 (Stripe, su Checkout
alojado y el aviso firmado; reemplaza a ADR-0010)

#### Scenario: pago-E01 — Crear el checkout de un cobro pendiente

- **DADO** un pedido del usuario en el estado previo al pago, con un cobro pendiente de monto M preparado en la prueba
- **CUANDO** el usuario pide pagarlo, aunque su petición traiga otro monto
- **ENTONCES** `servidor/` crea en la pasarela simulada una orden por M, ligada a ese cobro por su `id_pasarela_orden`
- **Y** devuelve la URL del checkout
- **Y** si el cobro ya tenía un checkout vigente, devuelve ese mismo en lugar de crear otro

Con la pasarela simulada, este escenario no depende del proveedor. Con Stripe, la orden es una sesión de Checkout por M
en pesos, con tarjeta y OXXO, creada con su llave de idempotencia (ADR-0024); contra su sandbox es la tarea 3.3.

#### Scenario: pago-E02 — La app abre el checkout sin pedir la tarjeta

- **DADO** la pantalla de pago de un pedido con un cobro pendiente
- **CUANDO** el usuario toca pagar
- **ENTONCES** la app pide el checkout a `servidor/` mandando solo el pedido
- **Y** abre la URL que recibe en el navegador del sistema, sin que el usuario salga de la app
- **Y** ahí elige tarjeta u OXXO, y al terminar regresa a la app por la página de regreso del servidor
- **Y** ninguna pantalla de la app tiene campos de número de tarjeta, vencimiento o código de seguridad

Criterio: SEG-4

Cita: D → adenda del 2026-11-22 de ADR-0010, asentada en la decisión 32 de `acta-2026-11-20-modelo-y-pasarela.md`
(Claude, por delegación de Arthur, C-236): la tarjeta se escribe en el checkout de la pasarela, en la vista de navegador
del sistema presentada dentro de la app con `expo-web-browser` (`openAuthSessionAsync` con la dirección de regreso; en
iPhone, con `preferEphemeralSession`). Así el usuario paga dentro de la aplicación (`NSV-2026-001-v8.pdf:19:ANEXO A,
Sección A.3`) y ninguna pantalla de la app tiene campos de tarjeta. Cierra la segunda parte de DD-055 y el punto 1 de
DD-102. Si Nadir confirma que C-198 pide los campos de la tarjeta en la app, se pasa al formulario nativo de la pasarela,
como dice el criterio de reversión de la adenda. D → ADR-0024, decisiones 2 y 4: la app ya no manda el método, porque la
persona lo elige en el checkout; Stripe regresa a `/pasarela/regreso`, una página del servidor que lleva al esquema de
la app.

#### Scenario: pago-E30 — Tocar "Pagar" siempre tiene una respuesta a la vista

- **DADO** la pantalla de pago de un pedido
- **CUANDO** el usuario toca pagar y `servidor/` no da el checkout (404, 409, 422, 429, un error del servidor o sin
  respuesta), o algo falla sin esperarse en la app
- **ENTONCES** la pantalla dice por qué, con el mensaje del servidor si lo da para la persona, o con el mensaje general
  de la app
- **Y** no abre ningún checkout, y el botón deja intentar otra vez

Criterio: A43-2

Cita: C → C-296 (Arthur, 2026-12-15: al tocar "Pagar" en su teléfono, el servidor respondió 409 y la app no mostró
nada). Ninguna respuesta deja el botón ocupado ni la pantalla callada.

#### Scenario: pago-E31 — Un pedido por pagar se paga después, desde "Mis pedidos" o su detalle

- **DADO** un pedido que espera su pago, porque la persona cerró el checkout o la app sin pagar
- **CUANDO** abre "Mis pedidos" o el detalle de ese pedido
- **ENTONCES** lo ve sin folio, "Por pagar", con su precio estimado y "Pagar", que abre la misma pantalla de pago
- **Y** si su ventana de recolección ya empezó, ya no se paga: la lista y el detalle lo dicen sin ofrecer "Pagar", y
  `servidor/` no abre su checkout (409)
- **Y** el pedido por pagar no se cancela, como ya lo dice estados-E30

Criterio: A43-2

Cita: C → C-296 (Arthur, 2026-12-15: en su teléfono, al cerrar el checkout, el pedido sin pagar desaparecía y no había
cómo volver a pagar) · A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3` (Módulo A #13, el historial de pedidos) ·
D → `design.md`, "Volver a pagar, el monto a la vista y la espera al volver". Que la ventana empezada ya no se pague es
una decisión técnica, no del contrato ni de EL CLIENTE: qué más le pasa a un pedido que no se paga lo fijan DD-012 y
DD-123.

#### Scenario: pago-E32 — La pantalla de pago y la confirmación dicen cuánto se paga

- **DADO** un pedido con su precio estimado, el monto de su cobro (pago-E14)
- **CUANDO** la persona abre "Paga tu pedido", o la confirmación después de pagar
- **ENTONCES** ve el monto, de dónde sale (los kilos y el servicio, o lo que lleva si agregó prendas), y que no
  incluye el envío
- **Y** en "Paga tu pedido", cuándo se paga: ahora, el precio estimado; después la lavandería acepta el pedido y pasan
  por la ropa en el horario elegido (C-299)
- **Y** si el pedido no llega, la pantalla de pago se puede usar igual: el monto lo pone `servidor/`, nunca la app

Criterio: A43-2

Cita: C → C-296 y C-299 · A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` (Módulo A #9, "precio estimado"; #10)

#### Scenario: pago-E33 — Volver del checkout sin pagar no se confunde con una ficha de OXXO

- **DADO** un cobro pendiente con su checkout creado
- **CUANDO** la persona vuelve del checkout y la app consulta el cobro
- **ENTONCES** `servidor/` dice, con lo que la pasarela sabe de esa orden, si el pago va en camino, si la persona eligió
  efectivo y su ficha espera el pago en la tienda, o si no completó el pago
- **Y** la app sigue esperando en el primer caso, dice que la ficha de OXXO está lista y la deja volver a ver en el
  segundo, y dice que no se completó el pago, con "Intentar de nuevo", en el tercero
- **Y** la consulta solo lee: no da nada por pagado (pago-E07)

Criterio: A43-2

Cita: C → C-296 (Arthur, 2026-12-15: al cerrar el checkout sin pagar, la app decía que el pago seguía en revisión y
hablaba de OXXO) · D → ADR-0024 (el Checkout de Stripe y su vale de OXXO) · E → la sesión de Checkout y el intento de
pago de Stripe, con `next_action.oxxo_display_details` (docs.stripe.com/api/checkout/sessions/object y
/api/payment_intents/object, consultadas el 2026-12-12, SIN VERIFICAR hasta su sandbox)

#### Scenario: pago-E03 — Pago con tarjeta aprobado

- **DADO** un cobro pendiente con su checkout creado
- **CUANDO** llega a `servidor/` el aviso auténtico de la pasarela (webhook) que confirma el pago de esa orden
- **ENTONCES** el cobro queda `pagado`, con su `pagado_en`
- **Y** `servidor/` responde 200 al aviso

Criterio: A43-2. A43-4 avanza a `implementado` solo con la tarea 3.3, contra el sandbox de Stripe (ADR-0024); en
producción se acredita en `publicacion`.

#### Scenario: pago-E04 — Pago con tarjeta rechazado

- **DADO** un cobro pendiente con su checkout creado
- **CUANDO** llega el aviso auténtico de la pasarela que dice que el pago se rechazó
- **ENTONCES** el cobro sigue sin pagar y el pedido sigue en el estado previo al pago, sin folio
- **Y** el usuario puede volver a intentar el pago del mismo cobro

Criterio: A43-2

### Requirement: Ningún número de tarjeta en la plataforma

La plataforma NO DEBE (MUST NOT) guardar nunca números de tarjeta, fechas de vencimiento ni códigos de seguridad. La
tarjeta la captura y la resguarda la pasarela; de cada pago, la base de datos solo guarda la referencia que devuelve la
pasarela (`id_pasarela_orden`) y cuál fue (`pasarela`).

Cita: A → `NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3` (Datos de tarjeta) · D → ADR-0016

#### Scenario: pago-E05 — El esquema no tiene dónde guardar una tarjeta

- **DADO** la base de datos con todas las migraciones aplicadas
- **CUANDO** la prueba recorre todas sus tablas y columnas
- **ENTONCES** ninguna columna está hecha para un número de tarjeta, una fecha de vencimiento o un código de seguridad
- **Y** lo único que liga un pago con la pasarela es su `id_pasarela_orden`, junto con la columna `pasarela`

Criterio: SEG-4

#### Scenario: pago-E06 — Pagar con una tarjeta guardada

- **DADO** un usuario que, al pagar un pedido con tarjeta, eligió guardarla en la pasarela
- **CUANDO** paga un pedido nuevo
- **ENTONCES** el checkout de la pasarela, que es del cliente de la pasarela de su cuenta, le muestra esa tarjeta para usarla
- **Y** la plataforma sigue sin conocer su número: solo guarda la referencia del cliente de la pasarela

Implementación provisional, recomendación de Claude; DD-055 sigue abierta. Nadir dijo que sí a guardar solo la
referencia (C-198). Cómo es grado D: la adenda del 2026-12-15 de ADR-0024, la de los métodos de pago, y
`openspec/changes/perfil-y-soporte/design.md`, decisión 6. El efectivo en OXXO no se guarda.

### Requirement: El pago se confirma solo en el servidor

`servidor/` DEBE (MUST) dar un cobro por pagado únicamente cuando recibe la confirmación de la pasarela por webhook.
Ninguna petición de la app, ni su regreso desde el checkout, marca un cobro como pagado. Mientras la confirmación no
llega, la app muestra que el pago se está procesando.

Cita: A → `NSV-2026-001-v8.pdf:29:ANEXO B, Sección B.4` ("verifica los pagos") · D → ADR-0010 (punto 1)

#### Scenario: pago-E07 — Volver del checkout no confirma el pago

- **DADO** un cobro pendiente con su checkout creado
- **CUANDO** la app avisa a `servidor/` que volvió del checkout por la dirección de éxito, o manda cualquier petición
  que diga que ya pagó
- **ENTONCES** el cobro sigue pendiente
- **Y** solo un aviso auténtico de la pasarela lo puede marcar como pagado

#### Scenario: pago-E08 — La app espera la confirmación del servidor

- **DADO** que el usuario volvió a la app desde el checkout de la pasarela
- **CUANDO** la app consulta el cobro en `servidor/` y sigue pendiente
- **ENTONCES** muestra "Procesando pago" y sigue consultando
- **Y** cuando `servidor/` lo da por pagado, o informa que el intento se rechazó, la app muestra ese resultado

### Requirement: El pago acreditado confirma el pedido; sin pago no hay recolección

Cuando un cobro queda `pagado`, `servidor/` DEBE (MUST) pasar su pedido a Confirmado en la misma transacción, con la
operación de confirmar de `resumen-y-confirmacion`. Un pedido sin un cobro `pagado` NO DEBE (MUST NOT) confirmarse, y
por eso no llega a la lavandería ni al repartidor y no se recolecta.

Cita: C → C-188 (Arthur: "no se va a recolectar si no ha sido pagado") y C-197 (Nadir: "se cobra al estimar"), que
son la regla · A, como apoyo y sin que digan la regla → `NSV-2026-001-v8.pdf:16-17:ANEXO A, Sección A.3` (Módulo A
#9 a #11: resumen, pago y confirmación con folio, en ese orden) y `NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.3`
("elegir lavandería, agendar recolección, pagar y dar seguimiento") · D → ADR-0010 (punto 1)

#### Scenario: pago-E18 — El pago acreditado confirma el pedido

- **DADO** un pedido en el estado previo al pago, con su cobro pendiente
- **CUANDO** se procesa el aviso auténtico de la pasarela que confirma ese cobro
- **ENTONCES** el cobro queda `pagado` y el pedido pasa a Confirmado, con folio y `confirmado_en`, en la misma
  transacción
- **Y** el aviso queda en `eventos_pasarela` como procesado

Criterio: A43-2

#### Scenario: pago-E19 — Sin pago acreditado el pedido no se confirma

- **DADO** un pedido en el estado previo al pago cuyo cobro está `pendiente`, `fallido` o `vencido`
- **CUANDO** cualquier petición o componente intenta pasarlo a Confirmado
- **ENTONCES** `servidor/` lo rechaza
- **Y** el pedido sigue sin folio y sin `confirmado_en`

Que un pedido sin confirmar no llega a la lavandería ni al repartidor lo prueban `pedidos-de-la-lavanderia` y
`repartidor`.

### Requirement: Avisos de la pasarela auténticos y procesados una sola vez

`servidor/` DEBE (MUST) comprobar que cada aviso (webhook) viene de la pasarela antes de usarlo, y procesar cada evento
una sola vez: lo guarda en `eventos_pasarela` y, si el mismo evento llega dos veces, la segunda no cambia nada. A cada
evento auténtico responde 200.

Cita: D → ADR-0010 (punto 2) y ADR-0016 (regla 10: `eventos_pasarela`) · A → `NSV-2026-001-v8.pdf:29:ANEXO B, Sección
B.4` ("verifica los pagos")

#### Scenario: pago-E09 — Un aviso que no viene de la pasarela se rechaza

- **DADO** un cobro pendiente
- **CUANDO** llega al webhook una petición que dice que ese cobro se pagó, sin la prueba de autenticidad de la pasarela
- **ENTONCES** `servidor/` la rechaza sin responder 200
- **Y** el cobro sigue pendiente

Con Stripe, la prueba de autenticidad es la cabecera `Stripe-Signature`: el HMAC-SHA256 de `"<t>.<cuerpo>"` con la
llave del endpoint de avisos, comparado en tiempo constante, con su `t` a no más de 5 minutos (ADR-0024, decisión 3;
grado E, docs.stripe.com/webhooks, consultada el 2026-12-12). Sin esa llave en el entorno, ningún aviso es auténtico y
el webhook responde 503.

#### Scenario: pago-E10 — El mismo evento llega dos veces

- **DADO** un aviso auténtico de pago ya procesado y guardado en `eventos_pasarela`
- **CUANDO** la pasarela lo vuelve a mandar con el mismo `id_pasarela_evento`
- **ENTONCES** `servidor/` responde 200
- **Y** no duplica el pago ni cambia nada, porque el único `(pasarela, id_pasarela_evento)` lo impide también en la base

### Requirement: Cada pago queda registrado para la conciliación

`servidor/` DEBE (MUST) guardar de cada pago confirmado la pasarela que cobró, la referencia de su orden, el monto, el
método (tarjeta o efectivo), la fecha de confirmación, el pedido y su plaza, para que el Módulo D lo concilie con la
pasarela.

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #6: "conciliación con Conekta"),
`NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3` (la base de datos guarda "pagos") y `NSV-2026-001-v8.pdf:4:Cláusula I`
(la plaza, por el modelo multi-plaza) · D → ADR-0016

#### Scenario: pago-E11 — Pago confirmado con su referencia de la pasarela

- **DADO** un cobro de un pedido de la plaza P
- **CUANDO** se procesa el aviso auténtico que confirma su pago
- **ENTONCES** el pago queda guardado con su `pasarela`, su `id_pasarela_orden`, su `monto`, su `metodo`, su
  `pagado_en`, su `id_pedidos` y la plaza P en `id_plazas`
- **Y** su `metodo` es el que dice el aviso, tarjeta o efectivo, porque la persona lo elige en el checkout (ADR-0024)

### Requirement: Pago en efectivo

El sistema DEBE (MUST) permitir que el usuario pague su pedido en efectivo a través de la pasarela: recibe una ficha o
referencia para pagar en tienda, y el cobro queda pendiente hasta que la pasarela confirme el pago al servidor.

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` (Módulo A #10), `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3`
("generar fichas de pago en tiendas OXXO") y `NSV-2026-001-v8.pdf:45:ANEXO D, Sección D.3` (OXXO Pay)

#### Scenario: pago-E12 — Ficha para pagar en efectivo

- **DADO** un pedido con un cobro pendiente
- **CUANDO** el usuario elige pagar en efectivo en OXXO en el checkout de la pasarela
- **ENTONCES** recibe ahí, dentro de la app, la ficha para pagar en tienda
- **Y** si vuelve a pedir el checkout mientras la ficha espera el pago, recibe la misma ficha y no otra orden
- **Y** el cobro queda pendiente hasta que llegue el aviso auténtico de la pasarela que confirma el pago, y entonces
  queda pagado en efectivo

Cita: C → C-243 (Arthur prefiere para el efectivo el OXXO de Stripe), C-254 y C-277 · D → ADR-0024. La ficha la
guarda la pasarela: `referencia_efectivo` queda vacía mientras DD-056 no pida mostrarla en otra pantalla de la app.
Cuándo vence la ficha y qué pasa con el pedido mientras espera siguen en pago-E20 y pago-E13.

#### Scenario: pago-E13 — Ficha vencida sin pagar

- **DADO** una ficha de efectivo que el usuario no pagó
- **CUANDO** llega su `vence_en`, o la pasarela avisa que venció
- **ENTONCES** el cobro queda `vencido`, sin pagar
- **Y** el pedido no se confirma ni se recolecta; lo demás que le pase lo fija el modelo de cobro

SIN RESPUESTA — bloquea: pago-E13 (DD-056, DD-012). Qué pasa con el pedido mientras la ficha espera el pago y cuando
vence (BR-20, DD-123).

#### Scenario: pago-E20 — Cuándo vence la referencia de efectivo

- **DADO** un pedido con su ventana de recolección y un cobro en efectivo pendiente
- **CUANDO** se genera su ficha o referencia
- **ENTONCES** su `vence_en` queda como lo fijen DD-012 y DD-056
- **Y** si llega `vence_en` sin pago, el cobro queda `vencido` y el pedido no se recolecta

SIN RESPUESTA — bloquea: pago-E20 (DD-012, DD-056). Que el efectivo venza antes de la ventana de recolección es una
pregunta abierta (DD-012, DD-056), no una regla: no sale del contrato, de un acta ni de un ADR. Cuándo vence la
referencia lo fijan DD-012 y DD-056; si la pasarela deja fijar ese vencimiento se verifica con el efectivo que elija
DD-056.

### Requirement: Cuándo se cobra, por cuánto y cómo se ajusta

El sistema DEBE (MUST) cobrar cada pedido antes de recolectarlo, después de que el usuario acepta el resumen, por su
precio estimado (C-296, C-298 y C-299: los kilos por el precio por kilo más las prendas por pieza, sin el envío), y
aplicar por la pasarela los ajustes y reembolsos que
el modelo de cobro de EL CLIENTE indique.

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` (Módulo A #9: "precio estimado"; #10) y
`NSV-2026-001-v8.pdf:16-17:ANEXO A, Sección A.3` (#9 a #11, en ese orden; el orden apoya la regla, no la dice) · C → C-188 (Arthur) y C-197 (Nadir), que son la
regla, y C-296, C-298 y C-299 (Arthur), que fijan el monto: el precio estimado por kilos y por pieza · D → ADR-0010
(punto 3)

#### Scenario: pago-E14 — Momento y monto del cobro

- **DADO** un pedido recién creado al aceptar el resumen, en el estado previo al pago, con su precio estimado: los kilos
  de sus prendas por kilo y de otras prendas por el precio por kilo del servicio en la lavandería, más sus prendas por
  pieza por su precio (confirmacion-E19)
- **CUANDO** el usuario pide pagar
- **ENTONCES** `servidor/` crea su cobro pendiente, de `tipo` `cobro`, por ese precio estimado, sin el envío, en la
  pasarela que cobra en el entorno, y abre su checkout por ese monto
- **Y** pedirlo otra vez no crea otro cobro
- **Y** un pedido sin precio estimado, como uno creado antes de pedir los kilos, responde 409 y no crea cobro
- **Y** el pedido no se recolecta mientras ese cobro no quede `pagado`

Criterio: A43-2

Cita: C → C-296 (Arthur, 2026-12-15, acta del 2026-12-13 en la rama `reporte-cliente/lavandi`: "se cobra ese monto antes
de recolectar"), sobre C-188 y C-197, que ya fijaban el momento · A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3`
(Módulo A #5, "precios por kilo"; #9, "precio estimado"). C-296 deja de bloquear el monto: el precio estimado es kilos
por precio por kilo (confirmacion-E16); C-298 y C-299 sacan los kilos de las prendas de la libreta y suman lo que va por
pieza (confirmacion-E19), un hueco del contrato que resolvió Arthur y que la pregunta 6 al cliente confirma. Siguen
abiertos, sin bloquear este escenario: si el envío entra en el mismo
cobro cuando tenga precio (DD-019, DD-025); quién absorbe la comisión de la pasarela, que no se suma al cobro (DD-013); el
ajuste al pesar (pago-E15, DD-012, DD-125) y que EL CLIENTE confirme por escrito cobrar antes de recolectar (DD-012).
Si alguno cambia el monto, cambia este escenario. El método del cobro nace como tarjeta y lo corrige el aviso
(pago-E11).

#### Scenario: pago-E15 — Ajuste cuando el monto final es distinto del estimado

- **DADO** un pedido pagado con el monto estimado
- **CUANDO** se conoce su monto final y es distinto del estimado
- **ENTONCES** `servidor/` cobra la diferencia, con otra fila de `pagos` de `tipo` `ajuste`, o reembolsa el excedente,
  con una fila de `reembolsos`, por la pasarela y según el modelo de cobro

SIN RESPUESTA — bloquea: pago-E15 (DD-012). El cargo adicional o el reembolso parcial irían por las operaciones de
Stripe (ADR-0024), solo si DD-012 lo confirma.

El reembolso al cancelar a tiempo es su propio requisito, abajo ("El reembolso de un pedido cancelado a tiempo"), y el
reembolso al rechazar, pago-E25, también ("El reembolso de un pedido que la lavandería rechaza"), en la lectura
provisional de DD-103.

### Requirement: El reembolso de un pedido cancelado a tiempo

Cuando su dueño cancela un pedido pagado antes del límite (estados-E28), `servidor/` DEBE (MUST) reembolsarle todo lo
que pagó por la pasarela de su cobro, al mismo medio de pago, y registrarlo en `reembolsos` en la misma transacción que
la cancelación, sin pasar nunca de lo pagado. Un pago que la pasarela no puede reembolsar NO DEBE (MUST NOT) darse por
reembolsado: queda pendiente, y la administración lo ve para devolverlo por otro medio.

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` (Módulo A #9, la "política de cancelación" del resumen) · C →
C-259 (se puede cancelar hasta 30 minutos antes de la recolección y "se reembolsa el dinero") y C-289 (el reembolso va
"por la misma plataforma, Stripe", al mismo medio de pago; revoca la transferencia SPEI de C-259), las dos en
`vault/meta/actas/acta-2026-12-07-stripe-y-papeles.md` y `vault/meta/actas/acta-2026-12-13-cuentas-de-google-y-stripe.md`
(rama `reporte-cliente/lavandi`) · D → ADR-0024 · E → `POST /v1/refunds` con el `payment_intent` y su llave de
idempotencia, y los estados del reembolso de Stripe (docs.stripe.com/api/refunds/create y /api/refunds/object,
consultadas el 2026-12-14, SIN VERIFICAR hasta la prueba contra su sandbox)

#### Scenario: pago-E16 — Reembolso al cancelar el pedido a tiempo

- **DADO** un pedido pagado con tarjeta que su dueño cancela antes del límite (estados-E28)
- **CUANDO** el servidor registra la cancelación
- **ENTONCES** `servidor/` registra en `reembolsos`, en la misma transacción que la cancelación, un reembolso
  `pendiente` por todo lo pagado que todavía no se reembolsó, con su motivo, y nunca por más de lo pagado
- **Y** se lo pide a la pasarela del cobro, al mismo medio de pago, con una llave de idempotencia del reembolso
- **Y** el reembolso queda `reembolsado`, con `reembolsado_en` y la referencia de la pasarela; `pendiente`, si la
  pasarela todavía lo procesa o no respondió; o `fallido`, si la pasarela lo rechazó
- **Y** el cobro sigue `pagado`: se pagó, y lo que se devolvió está en `reembolsos`

#### Scenario: pago-E24 — Un pago en efectivo no se reembolsa solo

- **DADO** un pedido pagado en efectivo, con su vale de OXXO, que su dueño cancela antes del límite o que la lavandería
  rechaza
- **CUANDO** el servidor registra la cancelación o el rechazo
- **ENTONCES** el reembolso queda en `reembolsos` como `pendiente`, sin referencia de la pasarela, y `servidor/` no se lo
  pide a la pasarela
- **Y** la administración lo ve entre lo que tiene que atender, para devolverlo por otro medio (pago-E27)

Cita: C → C-259 · E → "OXXO payments can't be refunded. If you want to allow refunds of OXXO payments, create a separate
process to credit your customers." (docs.stripe.com/payments/oxxo, "Reembolsos", consultada el 2026-12-14, SIN
VERIFICAR)

SIN RESPUESTA — bloquea: la devolución del efectivo (pago-E24; DD-148). C-289 pide el reembolso por Stripe al mismo
medio, y Stripe no reembolsa un pago de OXXO: falta decidir por qué medio se devuelve y quién lo hace. Mientras tanto,
el reembolso queda pendiente, el servidor no lo da por hecho, y la administración lo ve y lo resuelve a mano con una
nota cuando lo devuelve (pago-E27; tarea 6.4).

### Requirement: El reembolso de un pedido que la lavandería rechaza

Cuando la lavandería rechaza con su motivo un pedido pagado, `servidor/` DEBE (MUST) reembolsarle a su dueño todo lo
que pagó, por la misma operación y con las mismas reglas que la cancelación a tiempo: la fila de `reembolsos` en la
misma transacción que el rechazo, nunca por más de lo pagado, y la petición a la pasarela ya guardado el rechazo. Si la
pasarela falla, el pedido NO DEBE (MUST NOT) dejar de quedar rechazado.

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3` (Módulo B #2: "Aceptar o rechazar con motivo") · C → C-259 y
C-289 (el reembolso de la cancelación, por Stripe al mismo medio de pago) · D → la lectura provisional de DD-103,
recomendación de Claude del 2026-12-15 (`design.md`, "El rechazo de un pedido pagado"): rechazar devuelve todo lo
pagado. **DD-103 sigue abierta**: si EL CLIENTE decide que el pedido pasa a otra lavandería, o que se devuelve otra
cosa, este requisito cambia.

#### Scenario: pago-E25 — Reembolso cuando la lavandería rechaza el pedido

- **DADO** un pedido pagado con tarjeta, en Confirmado, que espera la respuesta de la lavandería
- **CUANDO** la lavandería lo rechaza con su motivo
- **ENTONCES** el pedido queda `rechazado`, con su motivo en el evento, y `servidor/` registra en `reembolsos`, en la
  misma transacción, un reembolso `pendiente` por todo lo pagado, con el motivo "La lavandería rechazó el pedido."
- **Y** se lo pide a la pasarela del cobro, al mismo medio de pago, con la llave de idempotencia del reembolso, como en
  pago-E16
- **Y** su dueño ve en `GET /api/pedidos/{id_publico}` el rechazo, con el motivo y la hora, y la devolución
  (`reembolso`), y recibe un aviso en el teléfono y un correo (avisos-E22 y avisos-E23)
- **Y** si se pagó en efectivo, el reembolso queda pendiente para la administración (pago-E24)

### Requirement: Reembolsos idempotentes

Un reembolso NO DEBE (MUST NOT) hacerse dos veces: ni al repetir la operación que lo pide, ni al reintentarlo después
de una falla a medias, ni cuando el aviso de la pasarela llega antes que su respuesta. La pasarela recibe siempre la
misma llave de idempotencia del reembolso, y la base guarda lo que respondió solo si el reembolso sigue pendiente y sin
referencia.

Cita: B → `vault/evidencias/auditoria/auditoria-ub-mode-2026-12-09.md`, hallazgo I11 (rama `reporte-cliente/lavandi`) ·
D → ADR-0024 y su adenda del 2026-12-15 · E → la llave de idempotencia de Stripe, guardada al menos 24 horas
(docs.stripe.com/api/idempotent_requests, consultada el 2026-12-12, SIN VERIFICAR)

#### Scenario: pago-E26 — Repetir o reintentar no reembolsa dos veces

- **DADO** un pedido pagado con tarjeta
- **CUANDO** la lavandería lo rechaza dos veces, o el reembolso se vuelve a enviar, o la pasarela hizo el reembolso y su
  respuesta se perdió y la administración lo reintenta
- **ENTONCES** hay un solo reembolso en `reembolsos` y la pasarela hizo uno solo: el reintento lleva la misma llave y el
  mismo cuerpo, y la pasarela devuelve el que ya hizo
- **Y** si el aviso del reembolso llegó antes que la respuesta y ya lo dejó `reembolsado`, la respuesta no lo regresa a
  `pendiente`
- **Y** la base no admite la misma referencia de la pasarela en dos reembolsos (único parcial en
  `id_pasarela_reembolso`)

### Requirement: La administración atiende los reembolsos que la pasarela no hizo

La administración DEBE (MUST) ver, en el panel y en la app, los reembolsos que la pasarela no hizo ni está haciendo, y
DEBE (MUST) poder resolverlos a mano con una nota o reintentar en la pasarela los que se quedaron sin respuesta. Solo la
administración los ve y los atiende.

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #6, reportes financieros) · C → C-289 · D →
`design.md`, "Los reembolsos por atender" (tarea 6.4)

#### Scenario: pago-E27 — Los reembolsos por atender

- **DADO** un reembolso del efectivo de OXXO, uno que se quedó sin respuesta de la pasarela y uno que la pasarela
  rechazó
- **CUANDO** la administración abre "Reembolsos por atender" en el panel, o `GET /api/administracion/reembolsos` en la
  app, con su renglón en "Para atender" del tablero
- **ENTONCES** los ve del más antiguo al más nuevo, con qué falta (efectivo, sin respuesta o fallido), el monto, con qué
  se pagó, por qué se devuelve, el folio y la plaza; no ve los que la pasarela hizo o está haciendo, ni los ya resueltos
- **Y** al marcar uno como resuelto, con una nota obligatoria de cómo se devolvió, queda `reembolsado`, con la hora, la
  cuenta y la nota, sale de la lista y su dueño ve su devolución hecha; uno que ya no espera responde 409 y no cambia
- **Y** "Reintentar en la pasarela" solo existe en el que se quedó sin respuesta (pago-E26)
- **Y** ningún otro rol los ve ni los atiende: 403 en la API y en el panel

### Requirement: El aviso de un reembolso de la pasarela

`servidor/` DEBE (MUST) procesar el aviso firmado de la pasarela de que un reembolso cambió (en Stripe, `refund.created`,
`refund.updated` y `refund.failed`) y poner al día el reembolso de la plataforma, solo hacia adelante. El endpoint de
avisos se suscribe a esos tres eventos, además de los cinco del cobro.

Cita: D → adenda del 2026-12-15 de ADR-0024 · E → los eventos `refund.created`, `refund.updated` ("Occurs whenever a
refund is updated") y `refund.failed`, con el reembolso como objeto (docs.stripe.com/api/events/types, consultada el
2026-12-15, SIN VERIFICAR)

#### Scenario: pago-E28 — El aviso pone al día el reembolso

- **DADO** un reembolso que la pasarela procesa, o cuya respuesta se perdió
- **CUANDO** llega el aviso firmado de que el reembolso se hizo, sigue en proceso o falló
- **ENTONCES** se guarda en `eventos_pasarela` como `reembolso`, una sola vez (pago-E10), y el reembolso se encuentra por
  su referencia o, si no la tiene, por la llave que guardó en la metadata, con su cobro
- **Y** un pendiente pasa a lo que diga el aviso; uno `reembolsado` solo pasa a `fallido`; uno `fallido` no cambia; un
  aviso viejo no lo regresa
- **Y** un aviso de un reembolso que la plataforma no tiene, o de uno resuelto a mano que la pasarela también hizo, deja
  su nota en `eventos_pasarela.error`

### Requirement: Llaves de la pasarela por entorno

`servidor/` DEBE (MUST) tomar las llaves de la pasarela de la configuración de cada entorno, nunca del código: en local
y en prueba, las de su sandbox; en producción, las de la cuenta de EL CLIENTE.

Cita: D → ADR-0012 · A → `NSV-2026-001-v8.pdf:34:ANEXO B, Sección B.11` (cuentas a nombre de EL CLIENTE) y
`NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.3` ("en modo producción")

#### Scenario: pago-E17 — La llave sale de la configuración del entorno

- **DADO** el entorno de pruebas automáticas, con una llave de prueba en su configuración
- **CUANDO** `servidor/` crea una orden en la pasarela simulada
- **ENTONCES** la petición va autenticada con la llave de esa configuración
- **Y** el código de `servidor/` no contiene ninguna llave de la pasarela escrita a mano

### Requirement: Un cobro no se paga dos veces ni pierde su pago

`servidor/` NO DEBE (MUST NOT) crear otra orden para un cobro cuya orden la pasarela ya cobró, aunque su aviso no haya
llegado y su checkout haya vencido. DEBE (MUST) encontrar el cobro de un aviso de aprobado aunque la orden del aviso ya no
sea la del cobro, por el cobro que la pasarela guarda en su metadata, y anotar en el aviso lo que no cuadra.

Cita: B → `vault/evidencias/auditoria/auditoria-ub-mode-2026-12-09.md` (rama `reporte-cliente/lavandi`), hallazgos I1,
I15 y L3 · D → ADR-0024, decisión 5 · A → `NSV-2026-001-v8.pdf:29:ANEXO B, Sección B.4` ("verifica los pagos")

#### Scenario: pago-E21 — Una orden ya cobrada no abre otra

- **DADO** un cobro pendiente cuya orden la pasarela ya cobró, sin que su aviso haya llegado, aunque su checkout ya
  venció
- **CUANDO** el usuario pide el checkout otra vez
- **ENTONCES** `servidor/` responde 409, "Ya recibimos tu pago; en un momento se confirma tu pedido."
- **Y** no crea otra orden en la pasarela, y el cobro sigue con la suya

#### Scenario: pago-E22 — El aviso de otra orden del mismo cobro lo encuentra

- **DADO** un cobro que cambió de orden porque la primera venció
- **CUANDO** llega el aviso auténtico de aprobado de la primera orden, con el cobro en su metadata
- **ENTONCES** el cobro queda pagado y con la orden que se pagó, la que la conciliación va a encontrar
- **Y** el aviso queda con la nota del cambio de orden
- **Y** si el cobro ya estaba pagado con otra orden, no cambia y el aviso queda con la nota del posible doble cobro

#### Scenario: pago-E23 — El monto del aviso se compara con el del cobro

- **DADO** un cobro pendiente de monto M
- **CUANDO** llega el aviso auténtico de aprobado con un monto distinto de M
- **ENTONCES** el cobro queda pagado
- **Y** el aviso queda con la nota de los dos montos, para conciliarlo
