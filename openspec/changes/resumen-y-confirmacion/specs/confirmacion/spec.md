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

- **DADO** una lavandería con su precio por kilo para el servicio elegido, y los kilos que la persona calculó al elegirlo
- **CUANDO** se arma el resumen
- **ENTONCES** el resumen muestra el precio estimado del lavado, dicho como estimado: los kilos por el precio por kilo
- **Y** debajo, que no incluye el envío

Criterio: A43-2

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` (Módulo A #5: "precios por kilo"; #9: "precio estimado") · C →
C-296 (Arthur, después de leer el contrato: la persona elige el servicio y cuántos kilos calcula; el precio estimado es
kilos por precio por kilo de la lavandería; `vault/meta/actas/acta-2026-12-13-cuentas-de-google-y-stripe.md`, rama
`reporte-cliente/lavandi`). C-296 contesta, para el estimado, lo que DD-012 preguntaba: cómo se estima el precio antes de
pesar. Siguen abiertos en DD-012 el ajuste al pesar (DD-125, pago-E15) y la confirmación de EL CLIENTE; en DD-010, la
unidad del lavado en seco, que por eso no se pide (confirmacion-E16).

#### Scenario: confirmacion-E03 — El envío en el resumen

- **DADO** un pedido con recogida y entrega
- **CUANDO** se arma el resumen
- **ENTONCES** el resumen muestra el envío como lo fije EL CLIENTE

SIN RESPUESTA — bloquea: confirmacion-E03 (DD-019: si el envío es por pedido o por trayecto, fijo o por distancia;
DD-025: si va aparte, incluido en un pedido mínimo o gratis desde un umbral).

Mientras tanto, el resumen no lleva renglón de envío. El Módulo A #9 enumera "Servicio, fecha, dirección, precio
estimado y política de cancelación" (`NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3`), y el envío como cargo aparte no
aparece: si lo es, y cómo se muestra, es parte de DD-019 y DD-025. Desde C-296, el precio estimado lleva debajo "No
incluye el envío.", sin cifra: el estimado y su cobro (pago-E14) no lo suman. La prueba que lo fija lleva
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

### Requirement: Los kilos que la persona calcula y su precio estimado

Al elegir el servicio, la app DEBE (MUST) dejar que la persona diga cuántos kilos calcula que lleva, entre un mínimo y
un máximo y en un paso que da el servidor, y mostrarle el precio estimado, kilos por el precio por kilo de ese servicio
en la lavandería, que cambia con el servicio y con los kilos. Al aceptar el resumen, el servidor DEBE (MUST) validar
esos kilos con los mismos límites y guardar en el pedido los kilos, el precio por kilo y el precio estimado, sin el
envío. No hay lista de prendas: el contrato cobra por kilo.

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` (Módulo A #5: "servicios, precios por kilo"; #6: los tres tipos
de servicio; #9: "precio estimado") · C → C-296 (Arthur, acta del 2026-12-13, rama `reporte-cliente/lavandi`) · D →
`design.md`, "Los kilos estimados"

#### Scenario: confirmacion-E16 — La persona elige sus kilos y ve el precio estimado

- **DADO** la selección de servicio de una lavandería que cobra el lavado estándar a $45.00 el kilo, con los límites de
  prueba de 1 a 50 kilos de medio en medio
- **CUANDO** la persona elige lavado estándar y sube los kilos a 2.5
- **ENTONCES** ve el precio estimado de $112.50, dicho como estimado y sin el envío, y una ayuda para calcular los kilos
  que no supone cuánto pesa cada prenda
- **Y** al continuar, el pedido en curso guarda el servicio y los 2.5 kilos, y el resumen los muestra con su precio
  estimado
- **Y** al aceptar el resumen, el servidor guarda en `pedido_servicios` los kilos en `cantidad_estimada`, el precio por
  kilo copiado en `precio_unitario` y el monto que calcula la base en `monto_estimado`, y en `pedidos.monto_estimado`
  el precio estimado del pedido, sin el envío

Criterio: A43-2

Los límites salen de `servidor/config/pedidos.php` (`kilos`), con sus variables de entorno, y llegan a la app en el
perfil de la lavandería. Sus valores de omisión, 1, 50 y 0.5 kilos, son provisionales: límites técnicos, no datos del
negocio. El pedido mínimo, si lo hay, lo fija EL CLIENTE (DD-012, DD-025). Un servicio que no se cobra por kilo, como el
lavado en seco mientras DD-010 no fije su unidad, no se pide por kilos.

#### Scenario: confirmacion-E17 — Los kilos que no sirven se rechazan

- **DADO** un resumen con unos kilos que faltan, no son número, llevan más de dos decimales, quedan fuera del mínimo o
  del máximo, o no caen en el paso
- **CUANDO** el usuario lo acepta
- **ENTONCES** el servidor lo rechaza en el campo `kilos`, con su motivo en palabras llanas, sin crear el pedido
- **Y** si la configuración de los kilos no sirve, responde que todavía no se pueden crear pedidos, sin crear nada

Criterio: A43-2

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
- **Y** con la plaza de su lavandería, la ventana, el servicio con el precio por kilo copiado de la lavandería, los kilos
  que la persona calculó y su precio estimado (confirmacion-E16), y las dos direcciones copiadas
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
