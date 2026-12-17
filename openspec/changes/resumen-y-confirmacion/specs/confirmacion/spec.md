## ADDED Requirements

### Requirement: Resumen del pedido antes de confirmar

Antes de pagar y de confirmar, la app DEBE (MUST) mostrar el resumen del pedido con el servicio, la fecha y la ventana
de recolección, la dirección de recogida y la de entrega, el precio estimado y la política de cancelación. El precio DEBE
(MUST) presentarse como estimado.

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #9`

#### Scenario: confirmacion-E01 — El resumen muestra servicio, fecha y direcciones

- **DADO** un usuario que eligió lavandería, servicio, ventana de recolección y direcciones
- **CUANDO** llega al resumen del pedido
- **ENTONCES** ve la lavandería, el servicio, la fecha con su ventana, la dirección de recogida y la de entrega
- **Y** el botón para aceptar el resumen y seguir al pago

Criterio: A43-2

#### Scenario: confirmacion-E02 — Precio estimado del lavado

- **DADO** una lavandería con su precio por kilo para el servicio elegido, y lo que la persona dijo que lleva al elegirlo
- **CUANDO** se arma el resumen
- **ENTONCES** el resumen muestra lo que lleva y el precio estimado, dicho como estimado, con su desglose: los kilos por
  el precio por kilo y las prendas por pieza (confirmacion-E19)
- **Y** debajo, cuándo se paga y que no incluye el envío

Criterio: A43-2

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` (Módulo A #5: "precios por kilo"; #9: "precio estimado") · C →
C-296, C-298 y C-299 (Arthur; `vault/meta/actas/acta-2026-12-13-cuentas-de-google-y-stripe.md`, rama
`reporte-cliente/lavandi`). C-296 contestó, para el estimado, lo que DD-012 preguntaba: cómo se estima el precio antes
de pesar, con los kilos que calculaba la persona. C-298 lo revisó: la persona agrega sus prendas y los kilos salen de
sus pesos teóricos; C-299 cobra por pieza lo que la libreta no da por kilo y pide decir cuándo se paga. Siguen abiertos
en DD-012 el peso real y el ajuste al pesar (DD-125, pago-E15) y la confirmación de EL CLIENTE; en DD-010, la unidad
del lavado en seco, que hoy se registra por kilo (P8 c, lectura provisional).

#### Scenario: confirmacion-E03 — El envío en el resumen

- **DADO** un pedido con recogida y entrega
- **CUANDO** se arma el resumen
- **ENTONCES** el resumen muestra el envío como lo fije EL CLIENTE

SIN RESPUESTA — bloquea: confirmacion-E03 (DD-019: si el envío es por pedido o por trayecto, fijo o por distancia;
DD-025: si va aparte, incluido en un pedido mínimo o gratis desde un umbral).

Mientras tanto, el resumen no lleva renglón de envío. El Módulo A #9 enumera "Servicio, fecha, dirección, precio
estimado y política de cancelación" (`NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3`), y el envío como cargo aparte no
aparece: si lo es, y cómo se muestra, es parte de DD-019 y DD-025. Desde C-296, el precio estimado lleva debajo "No
incluye el envío.", sin cifra, y desde C-299 lo repite la línea de cuándo se paga: el estimado y su cobro (pago-E14)
no lo suman. La prueba que lo fija lleva
confirmacion-E03 en su nombre (`movil/__tests__/confirmacion/resumen.test.tsx`).

#### Scenario: confirmacion-E04 — La política de cancelación

- **DADO** un resumen con su ventana de recolección
- **CUANDO** se arma el resumen
- **ENTONCES** el resumen muestra la política de cancelación antes del botón para aceptarlo, en palabras llanas: se puede
  cancelar con devolución del pago, al mismo medio, hasta 30 minutos antes de que empiece esa ventana, con la hora
  límite en la hora de la plaza; después ya no se puede cancelar

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` (Módulo A #9) · C → C-259 y C-289 (DD-016 cerrada; actas del
2026-12-07 y del 2026-12-13, rama `reporte-cliente/lavandi`)

La regla es una sola, no una por plaza: C-259 no la distingue. El servidor la revisa con
`servidor/config/pedidos.php` (`minutos_para_cancelar`) y la app la muestra con el mismo número
(`movil/src/pedido/cancelacion.ts`); si EL CLIENTE la quiere por plaza, pasa a `parametros_plaza`.

### Requirement: Lo que la persona lleva y su precio estimado

Al elegir el servicio, la app DEBE (MUST) dejar que la persona agregue sus prendas del catálogo del grupo de ese
servicio, con cuántas piezas de cada una, y los kilos aproximados de otras prendas que no están en él, entre un mínimo
y un máximo y en un paso que da el servidor. DEBE (MUST) pedir al menos una de las dos cosas y mostrarle el precio
estimado con su desglose, que cambia con el servicio y con lo que agrega. Las prendas que traen peso teórico se cobran
por kilo: sus kilos, más los de otras prendas, por el precio por kilo de ese servicio en la lavandería. Las que no lo
traen se cobran por pieza, con su precio de la libreta. Al aceptar el resumen, el servidor DEBE (MUST) validar las
prendas y los kilos con las mismas reglas y guardar en el pedido cada prenda con sus piezas y la copia de su nombre, su
peso o su precio; los kilos del servicio, el precio por kilo y el precio estimado, sin el envío.

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` (Módulo A #5: "servicios, precios por kilo"; #6: los tres tipos
de servicio; #9: "precio estimado") · C → C-296, C-298 y C-299 (Arthur, acta del 2026-12-13, rama
`reporte-cliente/lavandi`); C-287, la libreta con sus pesos y sus precios · D → `design.md`, "Las prendas del pedido"

El contrato cobra por kilo y no dice cómo se calculan los kilos antes de pesar, ni cómo se cobra lo que la libreta de
EL CLIENTE da por pieza: toda la tintorería y lo de lavandería que no trae peso, como cobertores, chamarras y tenis. Es
un hueco del contrato que resolvió Arthur (C-299): lo que trae peso se cobra por kilo y lo demás, por pieza. La pregunta
6 para el cliente lo confirma (`vault/cliente/comunicaciones/2026-12-14-preguntas-pendientes-para-el-cliente.md`, rama
`reporte-cliente/lavandi`). El peso real no se construye: sigue en DD-012.

#### Scenario: confirmacion-E16 — La persona dice qué lleva y ve el precio estimado

- **DADO** la selección de servicio de una lavandería que cobra el lavado estándar a $45.00 el kilo, con un catálogo de
  prueba y los límites de prueba de 1 a 50 kilos de otras prendas, de medio en medio
- **CUANDO** la persona elige lavado estándar
- **ENTONCES** ve las prendas de lavandería y planchaduría, cada una con su peso por kilo o su precio por pieza y con
  "−" y "+" para sus piezas, y los kilos aproximados de otras prendas, que empiezan en ninguno
- **Y** las prendas van por su categoría de la libreta, en secciones que se abren y se cierran, abiertas al llegar solo
  las que ya llevan piezas, con un buscador por nombre o variante que no distingue mayúsculas ni acentos
- **Y** junto a "Continuar", siempre a la vista, una línea dice lo que lleva, sus kilos y su precio estimado ("3 prendas
  · 0.98 kg · $44.10"); sin prendas ni kilos dice "Agrega lo que llevas" y "Continuar" no se activa
- **Y** con ellas, el pedido en curso guarda el servicio, sus prendas con sus piezas y los kilos de otras prendas, y el
  resumen los muestra con su precio estimado
- **Y** al aceptar el resumen, el servidor guarda en `pedido_servicios` los kilos del servicio en `cantidad_estimada`
  (los teóricos de las prendas por kilo más los de otras prendas) y los de otras prendas en `cantidad_otras_prendas`, el
  precio por kilo copiado en `precio_unitario` y el monto que calcula la base en `monto_estimado`; en
  `pedido_prendas`, cada prenda con sus piezas y su copia; y en `pedidos.monto_estimado`, el precio estimado del pedido,
  sin el envío

Criterio: A43-2

Los límites de los kilos de otras prendas salen de `servidor/config/pedidos.php` (`kilos`), con sus variables de
entorno, y llegan a la app en el perfil de la lavandería. Sus valores de omisión, 1, 50 y 0.5 kilos, son provisionales:
límites técnicos, no datos del negocio. También lo son las piezas de una prenda, de 1 a 99, y las prendas distintas de un
pedido, hasta 100 (`prendas`, con `PEDIDOS_PIEZAS_MAXIMAS` y `PEDIDOS_PRENDAS_DISTINTAS_MAXIMAS`). El pedido mínimo, si
lo hay, lo fija EL CLIENTE (DD-012, DD-025). Si la lista de prendas no llega, la app lo dice y deja seguir con los kilos
de otras prendas.

#### Scenario: confirmacion-E17 — Las prendas y los kilos que no sirven se rechazan

- **DADO** un resumen sin prendas ni kilos; con una prenda que no existe, está inactiva, es de otro grupo que su
  servicio o se repite; con unas piezas que no van de 1 al máximo; o con unos kilos que no son número, llevan más de
  dos decimales, quedan fuera del mínimo o del máximo, o no caen en el paso
- **CUANDO** el usuario lo acepta
- **ENTONCES** el servidor lo rechaza en su campo (`prendas.<n>.prenda`, `prendas.<n>.piezas` o `kilos`), con su
  motivo en palabras llanas, sin crear el pedido
- **Y** si la configuración de los kilos no sirve, responde que todavía no se pueden crear pedidos, sin crear nada

Criterio: A43-2

#### Scenario: confirmacion-E19 — El precio estimado suma lo que va por kilo y lo que va por pieza

- **DADO** una lavandería que cobra el lavado estándar a $18.00 el kilo, y un catálogo de prueba con dos prendas por
  kilo, de 0.6 y de 1 kilo, y una por pieza, de $95.00
- **CUANDO** la persona agrega 2 de la de 0.6 kilos, 1 de la de 1 kilo y 2 de la de $95.00, sin otras prendas
- **ENTONCES** el desglose dice "2.2 kg × $18.00 el kilo", $39.60; "Prendas por pieza", $190.00; y el precio estimado,
  $229.60
- **Y** debajo, cuándo se paga: ahora, el precio estimado; después la lavandería acepta el pedido y pasan por la ropa en
  el horario elegido; no incluye el envío
- **Y** el servidor guarda el mismo precio: los kilos al centésimo por el precio por kilo, al centavo, más el monto de
  cada prenda por pieza, que calcula la base
- **Y** el cobro del pedido es ese precio estimado (pago-E14), y la lavandería ve qué prendas y cuántas piezas lleva, y
  los kilos que se esperan
- **Y** si después cambian el catálogo o sus precios, el pedido conserva la copia de sus prendas

Criterio: A43-2

Con el lavado en seco se ofrecen las prendas de tintorería, que van por pieza con su precio de la libreta (C-299). Desde
P8 c la lavandería lo registra por kilo (lectura provisional; la pregunta 6 a EL CLIENTE, DD-010, puede cambiar la
unidad), así que también lleva los kilos aproximados de otras prendas, por el precio por kilo del seco de la
lavandería. Un servicio que no se cobra por kilo y llega con kilos se rechaza en `servicio`.

#### Scenario: confirmacion-E20 — El pedido mínimo

- **DADO** un monto mínimo del pedido en la configuración, por omisión $10.00
- **CUANDO** la persona lleva prendas o kilos cuyo precio estimado queda debajo, en el paso del servicio
- **ENTONCES** junto a "Continuar" la app dice "El pedido mínimo es de $10.00; agrega más prendas." y el botón no se
  activa; con más prendas, sí
- **Y** si el resumen llega al servidor con un precio estimado debajo, responde 422 en `monto` con el mismo mensaje y no
  crea nada; la app lo dice en el resumen
- **Y** el perfil de la lavandería da el mínimo, en texto con dos decimales; sin mínimo configurado, `null`

Debajo del cobro mínimo de la pasarela, el checkout no se da (pago-E30). El mínimo por omisión es el de Stripe en pesos
mexicanos: "MXN 10" (docs.stripe.com/currencies, "Importe mínimo del cargo por moneda", consultada el 2026-12-15,
grado E, SIN VERIFICAR). Es un límite técnico, provisional: el pedido mínimo del negocio, si lo hay, lo fija EL
CLIENTE (DD-012, DD-025) y entra en la misma configuración. Decisión técnica de Claude, grado D (`design.md`, "El monto
mínimo del pedido").

#### Scenario: confirmacion-E21 — El pedido se crea una sola vez por envío del resumen

- **DADO** un resumen que la app manda con su clave de envío, la misma mientras el resumen no cambie
- **CUANDO** la respuesta se pierde y la persona vuelve a tocar "Confirmar y pagar"
- **ENTONCES** el servidor no crea otro pedido: responde 200 con el que creó con esa clave, aunque su ventana ya haya
  empezado
- **Y** la misma clave con otro resumen se rechaza en `clave_de_envio`, sin crear nada; sin clave, cada envío crea su
  pedido, como antes
- **Y** si mientras el servidor contesta la persona cambia el resumen o vacía el pedido, la respuesta no se guarda en el
  resumen nuevo ni abre el pago; y si la pantalla ya no está a la vista, no navega

Cita: D → hallazgos I2 e I4 de `vault/evidencias/auditoria/auditoria-ub-mode-2026-12-09.md` (en la rama
`reporte-cliente/lavandi`); decisión técnica de Claude, grado D (`design.md`, "El envío del resumen una sola vez").
Tests: `servidor/tests/Feature/Confirmacion/CrearPedidoUnaVezTest.php` y `movil/__tests__/confirmacion/resumen.test.tsx`.

### Requirement: El catálogo de prendas sale de la libreta de EL CLIENTE

El servidor DEBE (MUST) tener un catálogo de prendas, el mismo para todas las plazas, que se carga de la libreta de
precios de EL CLIENTE con un comando que se puede correr las veces que haga falta sin duplicar nada, y DEBE (MUST)
darlo a la app con la sesión del usuario. La libreta y sus precios NO DEBEN (MUST NOT) versionarse: cada entorno la
carga desde su archivo.

Cita: C → C-298 y C-299 (Arthur); C-287, la libreta (`notas-locales/PRECIOS/precios-lavandi.csv`, fuera del repositorio)
y C-288, sus renglones sin precio (DD-147) · D → `design.md`, "Las prendas del pedido"

#### Scenario: confirmacion-E18 — La libreta se carga por hoja, y otra vez no duplica

- **DADO** un archivo CSV con las columnas de la libreta y renglones de sus dos hojas
- **CUANDO** se corre `php artisan pedidos:cargar-prendas <archivo>`
- **ENTONCES** cada renglón es una prenda del grupo de su hoja: "Lavandería y planchaduría", para el lavado estándar y
  el lavado con planchado; "Tintorería", para el lavado en seco
- **Y** con peso se cobra por kilo, con ese peso; sin peso, por pieza, con el precio final si trae uno, y si no, el de la
  libreta
- **Y** un renglón sin ningún precio no se carga, y el comando lo nombra (DD-147); tampoco uno sin nombre
- **Y** cargarla otra vez no duplica: actualiza lo que cambió y deja inactivas las prendas de esos grupos que ya no
  vienen, sin borrar las que usó un pedido
- **Y** un archivo que no se lee, sin las columnas, con una hoja que no es de la libreta o con un número que no sirve no
  cambia nada
- **Y** `GET /api/catalogos/prendas` da las activas, en el orden de la libreta

Las pruebas usan una libreta inventada, con prendas y precios de prueba
(`servidor/tests/Fixtures/prendas/libreta-de-prueba.csv`).

### Requirement: El pedido nace al aceptar el resumen, antes del pago

Al aceptar el usuario el resumen, el servidor DEBE (MUST) crear el pedido en un estado interno previo al pago, sin folio
y sin `confirmado_en`, con la plaza de su lavandería, la ventana de recolección, el servicio con el precio de la
lavandería en ese momento y la copia de las direcciones de recogida y de entrega. Esa copia NO DEBE (MUST NOT) cambiar
si después cambian el precio de la lavandería o la dirección guardada. Cada cambio de estado del pedido DEBE (MUST)
quedar también en su historial, en la misma transacción.

Cita: A → `NSV-2026-001-v8.pdf:16-17:ANEXO A, Sección A.3, Módulo A #9, #10 y #11` (resumen, pago y confirmación, en
ese orden; el orden apoya la regla, no la dice) · C → C-188 (Arthur) y C-197 (Nadir), que son la regla; A → `NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3` ("historial completo"); A →
`NSV-2026-001-v8.pdf:4:Cláusula I`; D → ADR-0016

#### Scenario: confirmacion-E05 — El pedido nace antes del pago, con su plaza y su copia

- **DADO** un resumen con ventana y direcciones válidas
- **CUANDO** el usuario lo acepta
- **ENTONCES** el servidor crea el pedido en el estado previo al pago, sin folio y sin `confirmado_en`
- **Y** con la plaza de su lavandería, la ventana, el servicio con el precio por kilo copiado de la lavandería, lo que
  la persona dijo que lleva y su precio estimado (confirmacion-E16), y las dos direcciones copiadas
- **Y** guarda ese primer estado en `pedido_eventos`

Criterio: A43-2

SIN RESPUESTA — bloquea: solo el código y el nombre del estado previo al pago (DD-123). El escenario se prueba con un
estado de prueba del catálogo `estados_pedido`, que no es ninguno de los cinco del usuario.

#### Scenario: confirmacion-E14 — La copia no cambia con el precio ni con la dirección guardada

- **DADO** un pedido creado con el precio por kilo de su lavandería y con la dirección favorita "Casa"
- **CUANDO** la lavandería cambia su precio y la dirección "Casa" se edita o se borra
- **ENTONCES** el pedido conserva el precio y la dirección que copió al crearse

### Requirement: El pedido se confirma solo con el pago acreditado

El servidor DEBE (MUST) pasar el pedido a Confirmado, con un folio que no se repite en su plaza y con `confirmado_en`,
solo cuando el componente de cobro le avisa que la pasarela confirmó su pago. El botón del resumen y las peticiones de
la app NO DEBEN (MUST NOT) confirmar un pedido.

Cita: A → `NSV-2026-001-v8.pdf:16-17:ANEXO A, Sección A.3, Módulo A #10, #11 y #12` (el pago y después la confirmación
con folio; el orden apoya la regla, no la dice) · C → C-188 (Arthur) y C-197 (Nadir), que son la regla; A → `NSV-2026-001-v8.pdf:4:Cláusula I`; D → ADR-0010 (punto 1: el pago se da por bueno solo con el
webhook) y ADR-0016

#### Scenario: confirmacion-E06 — Dos pedidos de la misma plaza nunca comparten folio

- **DADO** varios pedidos de la misma plaza que se confirman, algunos al mismo tiempo
- **CUANDO** el servidor les asigna folio
- **ENTONCES** cada pedido tiene un folio distinto
- **Y** la base de datos rechaza un folio repetido en la misma plaza, con el único `(id_plazas, folio)`

#### Scenario: confirmacion-E07 — El botón del resumen no confirma el pedido

- **DADO** un pedido en el estado previo al pago
- **CUANDO** el usuario toca el botón del resumen, o la app manda cualquier petición que diga que ya pagó
- **ENTONCES** el pedido no pasa a Confirmado ni recibe folio
- **Y** el texto del botón dice que lleva al pago

#### Scenario: confirmacion-E13 — El pago acreditado confirma el pedido

- **DADO** un pedido en el estado previo al pago
- **CUANDO** el componente de cobro avisa que la pasarela confirmó su pago (en la prueba, la llamada directa a la
  operación de confirmar)
- **ENTONCES** el pedido pasa a Confirmado, con su folio y con `confirmado_en`
- **Y** el cambio queda en `pedido_eventos`, en la misma transacción
- **Y** se publica el evento de pedido confirmado, del que cuelga el correo

Criterio: A43-2

### Requirement: Revalidación al aceptar el resumen

Al aceptar el usuario el resumen, el servidor DEBE (MUST) volver a validar la ventana de recolección y las direcciones
con las mismas reglas con que se ofrecieron, y DEBE (MUST) rechazarlo, sin crear el pedido, si alguna dejó de valer.

Cita: A → `NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.3`; D → ADR-0003

#### Scenario: confirmacion-E08 — La ventana dejó de estar disponible

- **DADO** un resumen abierto con la ventana 10:00–11:00
- **CUANDO** el usuario lo acepta cuando esa ventana ya empezó
- **ENTONCES** el servidor lo rechaza con su motivo, sin crear el pedido
- **Y** la app lleva al usuario a elegir otra ventana, con los demás datos del pedido intactos

Criterio: A43-2

#### Scenario: confirmacion-E15 — La dirección ya se usó con su plaza anterior

- **DADO** una dirección guardada que ya se copió en un pedido de su plaza
- **Y** las zonas cambiaron y su punto cae hoy en una zona de otra plaza
- **CUANDO** el usuario acepta un resumen con esa dirección y una lavandería de la plaza de hoy
- **ENTONCES** el servidor lo rechaza con el motivo `plaza_de_la_direccion_desactualizada`, sin crear el pedido
- **Y** el pedido anterior y su copia de la dirección no cambian
- **Y** la app ofrece guardar la dirección de nuevo

Criterio: A43-2

### Requirement: Pantalla de confirmación

Cuando el pedido queda Confirmado, la app DEBE (MUST) mostrar su número de folio y su resumen.

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #11`

#### Scenario: confirmacion-E09 — La pantalla muestra el folio y el resumen

- **DADO** un pedido que el servidor ya pasó a Confirmado después de su pago
- **CUANDO** la app lo consulta
- **ENTONCES** muestra el folio del pedido
- **Y** el resumen con la lavandería, el servicio, la fecha con su ventana y la dirección de recogida

Criterio: A43-6

### Requirement: Correo de confirmación

Al confirmarse el pedido, el servidor DEBE (MUST) enviar un correo a la dirección de la cuenta con el folio y el
resumen del pedido. Si el envío falla, el pedido DEBE (MUST) seguir confirmado y el correo DEBE (MUST) reintentarse.

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #11`; A → `NSV-2026-001-v8.pdf:30:ANEXO B, Sección B.5`

#### Scenario: confirmacion-E10 — El correo lleva el folio y el resumen

- **DADO** un pedido recién confirmado
- **CUANDO** el servidor procesa la confirmación
- **ENTONCES** pone en cola un correo a la dirección de la cuenta con el folio, el servicio, la fecha con su ventana y
  las direcciones
- **Y** el nombre del producto sale de la configuración, nunca escrito en la plantilla

Criterio: A43-6

SIN RESPUESTA — bloquea: solo el envío fuera de local (DD-071: el proveedor de correo; DD-023: el dominio del
remitente). En local el correo se captura sin enviarse (ADR-0014) y el escenario se prueba completo.

#### Scenario: confirmacion-E11 — Si el correo falla, el pedido sigue confirmado

- **DADO** un servicio de correo que falla al enviar
- **CUANDO** se confirma un pedido
- **ENTONCES** el pedido queda Confirmado y el usuario ve su folio
- **Y** el correo queda para reintentarse

Criterio: A43-2

### Requirement: Cada usuario ve solo sus pedidos

El servidor DEBE (MUST) mostrar el folio, el resumen y la confirmación de un pedido solo a la cuenta que lo hizo.

Cita: A → `NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3`

#### Scenario: confirmacion-E12 — Otro usuario no ve un pedido ajeno

- **DADO** dos usuarios, cada uno con un pedido confirmado
- **CUANDO** uno pide el pedido del otro, por su `id_publico` o por su folio
- **ENTONCES** el servidor responde como si ese pedido no existiera
- **Y** no devuelve ningún dato de él

Criterio: SEG-3
