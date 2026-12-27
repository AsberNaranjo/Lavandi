## Context

- Es el primer cambio del hito H7. Lee los pedidos que crean `resumen-y-confirmacion` y `pago` y que mueve
  `estados-del-pedido`, y pasa por el componente de autorización de `autorizacion-por-rol` (`CLAUDE.md` §9.5).
- La calificación vive en el componente `calificaciones` de `vault/arquitectura/c3-api.md`, sobre la tabla
  `calificaciones` del modelo de datos (ADR-0016). El mismo componente alimenta el perfil de la lavandería (F-A05), los
  historiales de los socios (F-B04 y F-C04) y el indicador F-I07.
- No hay decisión técnica nueva: la app es la de ADR-0002, la API la de ADR-0003, la base la de ADR-0004 y la sesión
  la de ADR-0005.

## Goals / Non-Goals

**Goals:**

- Dejar implementables, sin respuestas pendientes, historial-E01 a E04, E06 a E09, E12 y E13.

**Non-Goals:**

- Lo que bloquea BR-25 en E10 (cuándo se califica). E05 se construyó el 2026-12-15 con la lectura provisional de DD-107
  ("Repetir un pedido"). DD-052 (E11 y E14) lo respondió C-200: se construyó el 2026-12-15 ("La calificación del
  repartidor").
- Cómo aparece en la lista un pedido cancelado o rechazado: lo resuelve `estados-del-pedido` (BR-22).
- El promedio y las reseñas del perfil de la lavandería: `perfil-de-lavanderia`.

## Decisions

Tres lecturas del contrato que fijan los escenarios. No son decisiones técnicas nuevas; Arthur las aprueba con la spec.

1. **La fecha del filtro es la del resumen del pedido.** El contrato llama "fecha" a la que muestra el resumen
   (Módulo A #9), que es la de la recolección elegida en el #7. Los días se cuentan en la zona horaria de la plaza
   del pedido, como manda `vault/arquitectura/modelo-multi-plaza.md` (las horas se guardan como instante absoluto y se
   presentan en la zona de la plaza). Alternativa descartada: la fecha en que se creó el pedido, que el contrato no
   nombra.
2. **Mientras DD-052 siga abierta, se construye la lectura literal:** una "calificación del servicio" por pedido
   (Módulo A #14), guardada como calificación de la lavandería del pedido (historial-E12). Si DD-052 suma al
   repartidor, es otra fila de `calificaciones` con `id_repartidores`, sin tocar la tabla (historial-E14); la pantalla
   de una o dos calificaciones entra como un cambio con `MODIFIED` sobre esta spec.
3. **E06 a E09 parten de un pedido Entregado.** Es el caso que vale con cualquier respuesta a BR-25; los demás estados
   quedan en E10.

Dos decisiones de implementación de la lista (tareas 1.1 y 1.2). Las tomó Claude por delegación de Arthur (C-236):

4. **En la lista entran solo los pedidos confirmados, con `confirmado_en` lleno.** Un pedido en `por_pagar` nació al
   aceptar el resumen, pero no entró al flujo hasta que la pasarela acredita su pago (C-188; ADR-0021): no tiene folio y
   su estado no se le nombra al usuario (`visible_usuario` falso). Si saliera en la lista, el usuario vería un pedido
   sin folio y sin estado. Alternativa descartada: mostrarlo con un estado "por pagar", que el contrato no nombra entre
   los del Módulo A #12. Lo que pase con un pedido que nunca se pagó es del cambio `pago`.
   **Revisada el 2026-12-15 (C-296):** en el teléfono de Arthur, el pedido sin pagar desaparecía y no había cómo volver
   a pagarlo. Ahora la lista trae también los que esperan su pago, sin folio, "Por pagar" y con "Pagar" (pago-E31;
   `openspec/changes/pago/design.md`, decisiones 63 a 65). "Por pagar" no es uno de los cinco estados del Módulo A #12:
   se nombra solo para pagarlo, y el seguimiento sigue sin estado actual hasta Confirmado.
5. **La lista no se pagina por ahora.** Entrega todos los pedidos de la cuenta, o todos los del rango. Ni el contrato ni
   la spec piden páginas, y un usuario tiene pocos pedidos al principio de la operación. El riesgo queda en Risks.

## La calificación: lectura provisional (tarea 1.3)

La tomó Claude por delegación de Arthur (C-236), el 2026-11-22, con la tarea 1.3. No resuelve BR-25 ni DD-107:
historial-E10 sigue bloqueado y la tarea 3.2 la reemplaza. Tampoco DD-052: historial-E11 y E14 siguen bloqueados.

6. **Mientras BR-25 no responda, solo se califica un pedido Entregado, una vez y sin plazo.** E06 a E09 parten de un
   pedido Entregado, el caso que vale con cualquier respuesta (decisión 3). Para lo demás se toma lo más estrecho, que
   cualquier respuesta solo puede ampliar sin romper lo ya guardado:
   - un pedido propio que todavía no está Entregado (espera su pago, está en curso o lo rechazó la lavandería) responde
     `409` "Este pedido todavía no se puede calificar." y no guarda nada;
   - un pedido ya calificado responde `409` "Este pedido ya está calificado." y su calificación queda como estaba. Una
     segunda fila tampoco cabe en la base: el único por pedido y lavandería (historial-E13);
   - no hay plazo para calificar: inventarlo sería fijar BR-25.

   Alternativa descartada: no revisar el estado, que dejaría calificar un pedido sin pagar o sin entregar, y que la
   respuesta a BR-25 tendría que deshacer borrando calificaciones. Las dos pruebas que fijan esta lectura llevan
   "lectura provisional" en su nombre (`servidor/tests/Feature/Historial/CalificacionTest.php`).

   **Así lo aplica hoy el código, y quién lo puede cambiar.** `App\Calificaciones\CalificacionDelServicio` solo
   califica un pedido en `entregado` (`servidor/app/Calificaciones/CalificacionDelServicio.php:31`). Se prueba como
   "historial-E06, lectura provisional mientras BR-25 no responda", no como historial-E10: E10 sigue `SIN RESPUESTA`
   y lo puede cambiar **DD-107** (BR-25: desde qué estado, hasta cuándo y si una calificación se cambia). Cuando
   responda, cambia esa línea y las dos pruebas pasan a E10.
7. **El comentario se topa en 1000 caracteres** (`pedidos.comentario_de_calificacion_maximo`). El contrato no le pone
   largo: es un límite técnico, configurable, como el del motivo del rechazo (500) y el del reporte de soporte (5000).
   Se guarda tal como llega, sin los espacios de los extremos; vacío o solo con espacios es "sin comentario" (E06).
8. **Dónde vive:** `App\Calificaciones\CalificacionDelServicio` guarda la fila con el pedido, su plaza, su lavandería y
   la cuenta que lo hizo, sin repartidor (E12), en el componente `calificaciones` de `vault/arquitectura/c3-api.md`. De
   quién es el pedido lo decide `App\Autorizacion\Autorizacion::pedidosVisibles()` antes de llegar ahí (E09). El
   historial la muestra en cada pedido (E06) con la relación `Pedido::calificacionDelServicio()`.

## La calificación en la app (tarea 2.3)

La tomó Claude por delegación de Arthur (C-236), el 2026-11-22, con la tarea 2.3. No resuelve BR-25 ni DD-052: sigue la
lectura provisional de la decisión 6 y la literal de la decisión 2.

9. **Dónde se ofrece: solo donde el contrato de la API la acepta.** En "Mis pedidos", la tarjeta de un pedido en
   `entregado` con `calificacion: null` lleva el enlace "Calificar"; la de uno ya calificado dice "Calificaste 4 de 5",
   como el mock A13, y no ofrece calificar otra vez. Los demás estados no llevan nada. Va abajo de la tarjeta, fuera de
   la parte que abre el seguimiento, para que el lector de pantalla llegue a él por separado ("Calificar el pedido
   3HT8W2QZ"). Si BR-25 amplía los estados, cambia una constante de `movil/src/historial/TarjetaDePedido.tsx`. Un
   servidor que todavía no manda `calificacion` cuenta como sin calificar; una `calificacion` fuera del contrato, como
   una respuesta fuera del contrato.
10. **La pantalla, `/pedido/calificacion/[id]`,** con el folio y el nombre de la lavandería que ya tiene la lista, como
    parámetros, para decir qué pedido se califica sin volver a pedirlo. Una sola calificación, del servicio (decisión 2,
    DD-052): sin la del repartidor del mock A14. Del mock no entra "Ahora no": hace lo mismo que "Regresar".
11. **Las estrellas: un grupo de radio con cinco, de 1 a 5** (`movil/src/historial/SelectorDeEstrellas.tsx`). No es uno
    de los seis componentes del design system: el mock A14 dice "Ninguno de los seis", así que se arma con los tokens
    (ADR-0013), como el mock: cada estrella mide al menos el área táctil mínima (48) y la llena usa `color.estado.atencion`,
    porque la capa semántica no tiene un amarillo de relleno. Las estrellas son caracteres (★ y ☆), como las reseñas del
    perfil de la lavandería, porque la app no tiene librería de íconos; su trazo se revisa en un teléfono. El número
    elegido va también en texto ("4 de 5"): el color nunca solo.
12. **Sin estrellas no se manda** (historial-E08): el botón no se puede tocar y dice "Elige una estrella". La pantalla no
    ofrece 0 ni 6. Si el servidor rechaza un campo (422), el error va junto a él y la calificación no se guarda.
13. **El comentario va tal como se escribió;** vacío o con puros espacios, `null` (decisión 7). La app no le pone tope:
    el de 1000 caracteres es configurable en el servidor, y su 422 va junto al campo.
14. **Con 201, la app vuelve a "Mis pedidos",** que se pide de nuevo al verse y muestra el pedido calificado (E06). El
    409, el 404 y las fallas generales se dicen arriba del botón y la pantalla sigue. Mientras manda, un segundo toque
    no manda otra.

## La calificación del repartidor (C-200, tareas 3.3 y 3.4)

C-200 (Nadir, 2026-11-20) responde DD-052: el usuario califica a la lavandería y al repartidor, "Dos como P1". Falta
asentarlo con EL CLIENTE (la fila de DD-052 sigue con esa nota). Las tomó Claude el 2026-12-15, con el encargo del
paquete P7 de la auditoría de la noche (M12 de la del 2026-12-07, C-263). Son decisiones técnicas, grado D:

15. **Una ruta por calificado:** `POST /api/pedidos/{id_publico}/calificacion-del-repartidor`, con el mismo cuerpo, las
    mismas reglas y las mismas respuestas que la del servicio, y sus 409 propios. La del servicio no cambia: una app que
    no conoce al repartidor sigue funcionando. Alternativa descartada: un solo POST con las dos, que obliga a decidir qué
    pasa si una se acepta y la otra no, y rompe el contrato de la del servicio.
16. **A quién se califica: al repartidor que marcó Entregado.** El repartidor del pedido (`pedidos.id_repartidores`)
    solo se califica si el paso a Entregado lo marcó su cuenta (`Pedido::conLaEntregaDeSuRepartidor()`): es la entrega
    completada de `Autorizacion::entregasDelRepartidor()`, la que cuenta su historial (repartidor-E25), así que toda
    calificación que recibe sale en él. Hoy solo el repartidor marca Entregado; si otra cuenta lo marcara, ese pedido no
    tiene repartidor que calificar (historial-E16) y responde 409.
17. **El usuario no recibe ningún dato del repartidor.** Ninguna respuesta del usuario lo traía, y calificarlo no lo
    pide: el historial dice solo si hay repartidor que calificar y la calificación que le dio
    (`"repartidor": null | { "calificacion": … }`), y la pantalla lo llama "quien recogió y entregó tu ropa". Del mock A14
    no entra el nombre ("Repartidor de ejemplo"). Mostrarlo sería un dato personal nuevo hacia el usuario.
18. **La pantalla pide solo lo que falta.** La tarjeta de "Mis pedidos" lleva "Calificar" si falta el servicio (con o
    sin el repartidor) y "Calificar al repartidor" si solo falta él; la ruta lleva `calificar=servicio,repartidor`, y sin
    ese parámetro la pantalla pide solo el servicio, como antes. Con las dos, "Puedes calificar a uno o a los dos" y el
    botón "Elige al menos una estrella", como la variante "Lavandería y repartidor" del mock A14. Manda primero la del
    servicio y luego la del repartidor; si la primera se guarda y la segunda no, la pantalla sigue solo con la que falta
    y no vuelve a mandar la guardada.
19. **El promedio del repartidor, donde la administración ya lo ve:** en su ficha de la app
    (`GET /api/administracion/repartidores/{id_publico}`, `calificacion_promedio` y `numero_de_calificaciones`, los de
    `EstadisticasDelRepartidor::promedioDe()`, los mismos de sus estadísticas) y en una columna de la lista de
    repartidores del panel. No se rehízo ninguna pantalla. El perfil, las estadísticas, el historial, la búsqueda y el
    ranking de la lavandería cuentan solo las filas con `id_lavanderias`, como ya hacían (historial-E18).

**Sin migración.** `calificaciones` ya admite la fila del repartidor: `id_repartidores` con su llave compuesta
`(id_repartidores, id_plazas)` hacia `repartidores`, el `CHECK` de exactamente un calificado y el único
`(id_pedidos, id_repartidores)` (historial-E15). El modelo `Calificacion` recibe `id_repartidores` como asignable.

### Contrato de la API: la calificación del repartidor

```
POST /api/pedidos/{id_publico}/calificacion-del-repartidor
Authorization: Bearer <token de la sesión>        (auth:sanctum y autorizar:usuario)

{ "estrellas": 5, "comentario": "Puntual." }
```

- **201**, `{ "calificacion": { "estrellas": 5, "comentario": "Puntual." } }`.
- **401**, **403**, **404** y **422**: los de la del servicio, en el mismo orden. La cuenta del repartidor, como la de la
  lavandería, responde 403.
- **409**, en este orden: `"Este pedido todavía no se puede calificar."` (no está Entregado); `"Este pedido no tiene
  repartidor que calificar."` (historial-E16); `"El repartidor de este pedido ya está calificado."` (historial-E15).
- **El historial** (`GET /api/pedidos`) trae en cada pedido, al final, `"repartidor": null` si no hay repartidor que
  calificar, o `"repartidor": { "calificacion": null | { "estrellas", "comentario" } }`. La app que no lo lea sigue
  funcionando, y la app trata como `null` a un servidor que no lo manda.

## Repetir un pedido (tarea 3.1): lectura provisional de DD-107

BR-25 y DD-107 siguen sin respuesta de EL CLIENTE: qué se copia al repetir y desde qué estados. Esta es la
**implementación provisional del 2026-12-15, recomendación de Claude; la DD sigue abierta.** La tomó Claude con el
encargo del paquete P8 a) de la auditoría de la noche. Son decisiones técnicas, grado D; si EL CLIENTE responde otra
cosa, historial-E05 y E19 a E23 entran como `MODIFIED`:

20. **Qué se copia:** la lavandería, el servicio, las prendas de la libreta con sus piezas, los kilos de otras prendas,
    la recogida y la entrega. **No se copia:** la ventana (la persona elige una nueva), los precios (el pedido nuevo los
    toma de hoy, historial-E22), el folio ni el pago. Es lo que la persona eligió en el recorrido del Módulo A, menos lo
    que depende del día. Alternativa descartada: copiar también la hora de la ventana en otro día, que obliga a suponer
    qué día quiere.
21. **Desde qué estados:** los que ya terminaron, Entregado, Cancelado y Rechazado (`config/pedidos.php`,
    `se_repite_en`). Uno que espera su pago se paga desde la lista (pago-E31) y uno en curso se sigue; repetirlos no
    tiene sentido mientras no terminan. Cancelado y Rechazado entran porque son, justamente, los pedidos que la persona
    no recibió y puede querer pedir otra vez. El servidor lo decide y lo dice en el historial (`se_puede_repetir`); la
    app solo lo muestra, como la cancelación.
22. **Una consulta que arma, no un pedido nuevo:** `GET /api/pedidos/{id_publico}/repeticion` devuelve lo que se copia,
    revisado contra hoy, y no crea nada. El pedido nuevo nace en `POST /api/pedidos` como cualquier otro, que vuelve a
    validar el servicio, las prendas, los kilos, la ventana y las direcciones (confirmacion-E08 y E17). Así no hay un
    recorrido paralelo ni un borrador en el servidor (design.md de `perfil-de-lavanderia`, decisión 5). Alternativa
    descartada: que la app lea `GET /api/pedidos/{id_publico}`, que trae la copia del pedido (precios de entonces y la
    dirección copiada, sin su `id_publico`) y no dice qué ya no vale.
23. **Lo que ya no vale se dice, no se rellena:** una prenda inactiva o de otro grupo no se copia y vuelve aparte, con el
    nombre y las piezas del pedido (C-298 y C-299); un servicio que la lavandería ya no ofrece vuelve con
    `se_ofrece: false` y la persona elige otro; una dirección borrada o fuera de la zona de servicio de la plaza de la
    lavandería (la misma regla de `App\Direcciones\ZonaDeServicio`) vuelve vacía con su motivo; una lavandería que el
    usuario ya no ve (suspendida, de baja o de una plaza inactiva) vuelve con `recibe_pedidos: false`.
24. **La app entra por el paso del servicio,** con todo lo copiado ya elegido y los avisos arriba, y no por fecha y hora
    como el botón "Repetir" del mock A13: es el paso donde se ve el precio estimado de hoy y donde se corrige lo que ya no
    se pudo copiar. Cuesta un "Continuar" más. La pantalla `/pedido/repetir/[id]` solo arma el pedido en curso
    (`repetirPedido()` en `movil/src/pedido/pedidoEnCurso.ts`) y se reemplaza por el paso del servicio.
25. **La dirección copiada se vuelve a mandar:** viene elegida en el paso de la dirección y "Continuar" la manda a
    `POST /api/direcciones/recogida-y-entrega`, como cualquier otra. Si se entregó en otra dirección, el interruptor de la
    misma dirección viene apagado (`entrega_en_la_recogida`), también cuando la entrega ya no sirve.
26. **Con otra lavandería el pedido empieza de cero.** "Elegir otra lavandería" (historial-E21) y "Buscar otra
    lavandería" (historial-E20) llevan a la pantalla principal; "Pedir aquí" empieza un pedido nuevo sin lo copiado,
    porque los servicios, los precios y la zona son de la otra lavandería. Si EL CLIENTE quiere llevar las prendas a otra
    lavandería, entra con la respuesta de DD-107.

### Contrato de la API: repetir un pedido

La forma exacta vive en `servidor/app/Http/Controllers/Api/RepeticionesController.php`.

```
GET /api/pedidos/{id_publico}/repeticion
Authorization: Bearer <token de la sesión>        (auth:sanctum y autorizar:usuario)
```

- **200**, `{ "repeticion": { "lavanderia": { "id_publico", "nombre", "recibe_pedidos" }, "servicio": { "codigo",
  "nombre", "se_ofrece" }, "kilos": "2.00" | null, "prendas": [ { "prenda": { …como GET /api/catalogos/prendas… },
  "piezas" } ], "prendas_que_ya_no_estan": [ { "nombre", "variante", "piezas" } ], "recogida": { …como
  GET /api/direcciones/{id_publico}… } | null, "entrega": … | null, "entrega_en_la_recogida": true,
  "direcciones_que_ya_no_sirven": { "recogida": null | "direccion_borrada" | "fuera_de_la_zona_de_servicio" |
  "fuera_de_la_plaza_de_la_lavanderia", "entrega": … } } }`.
- **401** sin sesión; **403** sin el rol de usuario; **404** `{ "message": "No existe el pedido." }` si no existe, es de
  otra cuenta o no es un ULID (historial-E23).
- **409** `{ "message": "Este pedido todavía no termina: se repite cuando se entrega, se cancela o lo rechaza la
  lavandería.", "motivo": "pedido_sin_terminar" }`.
- **El historial** (`GET /api/pedidos`) trae en cada pedido, al final, `"se_puede_repetir": true | false`. La app trata
  como `false` a un servidor que no lo manda.

**Sin migración.** Lee `pedido_servicios.cantidad_otras_prendas`, `pedido_prendas.id_prendas` y
`pedido_direcciones.id_direcciones`, que ya guardan de dónde salió cada copia.

## Contrato de la API: la calificación

Lo implementa la tarea 1.3. La forma exacta vive también en
`servidor/app/Http/Controllers/Api/CalificacionesController.php`. La app (tarea 2.3) se construye contra él.

```
POST /api/pedidos/{id_publico}/calificacion
Authorization: Bearer <token de la sesión>        (auth:sanctum y autorizar:usuario)
Content-Type: application/json

{ "estrellas": 4, "comentario": "La ropa llegó limpia." }
```

- **Ruta:** `{id_publico}` es el ULID del pedido, el de `GET /api/pedidos`, en mayúsculas o en minúsculas.
- **Cuerpo:**
  - `estrellas`, obligatoria: un número entero de 1 a 5;
  - `comentario`, opcional: texto de hasta 1000 caracteres. `null`, vacío o solo con espacios es una calificación sin
    comentario;
  - cualquier otro campo se ignora: ni la lavandería ni el repartidor se eligen desde la app (DD-052).
- **Respuesta**, `201`:

  ```json
  { "calificacion": { "estrellas": 4, "comentario": "La ropa llegó limpia." } }
  ```

  Sin comentario, `"comentario": null`.
- **Errores**, en este orden de revisión. En ninguno se guarda la calificación:
  - `401` sin sesión;
  - `403` `{ "message": "Esta cuenta no tiene acceso." }` si la cuenta no tiene el rol de usuario, como la de una
    lavandería o un repartidor;
  - `404` `{ "message": "No existe el pedido." }` si el pedido es de otra cuenta, no existe o el valor no es un ULID,
    como un folio: los tres responden igual (historial-E09; ADR-0019, decisión 3). Se revisa antes que el cuerpo: un
    pedido ajeno responde 404 aunque el cuerpo venga mal, como en el resto de la API (autorizacion-E07 y E14). Así
    quedó al unirlo con las pruebas de autorización, el 2026-11-22;
  - `422`, solo sobre un pedido propio, con un error por campo y `message` con el primero:
    - `errors.estrellas`: "Elige de 1 a 5 estrellas." (falta o llega `null`), "Las estrellas van como un número entero
      de 1 a 5." (4.5, "cuatro") o "Las estrellas van de 1 a 5." (0, 6, -1);
    - `errors.comentario`: "El comentario va en texto." o "El comentario no puede pasar de 1000 caracteres.";
  - `409` `{ "message": "Este pedido todavía no se puede calificar." }` si el pedido propio no está Entregado, y `409`
    `{ "message": "Este pedido ya está calificado." }` si ya tiene su calificación. Los dos son la lectura provisional
    de la decisión 6: cuando BR-25 responda, pueden cambiar.
- **El historial lo muestra calificado** (historial-E06): cada pedido de `GET /api/pedidos` trae ahora
  `"calificacion": null` mientras no se califique, y `"calificacion": { "estrellas": 4, "comentario": … }` después. Es
  un campo nuevo al final de cada pedido; la app que no lo lea sigue funcionando.

## Tablas y migración

Fuente: `vault/arquitectura/modelo-de-datos.md` ("Nace en") y ADR-0016. Este cambio **no crea tablas: completa
`calificaciones`**, que nace en `perfil-de-lavanderia` para mostrar la calificación y las reseñas de cada lavandería.

**`calificaciones`** (la completa este cambio). Sus columnas, como en el modelo: `id_calificaciones`, `id_pedidos`,
`id_plazas`, `id_usuarios`, `id_lavanderias`, `id_repartidores`, `estrellas`, `comentario`.

- **Lo que agrega esta migración:**
  - la llave compuesta `(id_pedidos, id_plazas)` → `pedidos(id_pedidos, id_plazas)`, con su índice y
    `ON DELETE RESTRICT`: `calificaciones` nació antes que `pedidos`, sin esa llave (diseño de `modelo-de-datos`,
    decisión 6);
  - `id_lavanderias` pasa a opcional si la base la creó obligatoria: desde aquí, lo que obliga es el `CHECK`;
  - `CHECK (num_nonnulls(id_lavanderias, id_repartidores) = 1)`: exactamente uno de los dos (historial-E13);
  - los únicos `(id_pedidos, id_lavanderias)` y `(id_pedidos, id_repartidores)`: una calificación por pedido y
    calificado. En PostgreSQL, las filas con el calificado vacío no chocan entre sí.
- **Lo que ya trae de `perfil-de-lavanderia`:** la llave `id_calificaciones`; `id_pedidos` e `id_repartidores`,
  opcionales y sin llave; la foránea compuesta `(id_lavanderias, id_plazas)` → `lavanderias`; `id_usuarios` →
  `usuarios.id_usuarios` (quien califica); `CHECK (estrellas BETWEEN 1 AND 5)` y `comentario` opcional.
- **Cómo la usa este cambio:** la calificación del servicio se guarda con `id_lavanderias` igual a
  `pedidos.id_lavanderias` y `id_usuarios` igual al dueño del pedido; que sea la lavandería del pedido lo valida el
  código, porque la llave compuesta solo asegura la plaza.
- **Sin trigger:** `impedir_cambio()` es solo para `pedidos`, `pedido_eventos`, `pagos` y `reembolsos`. Si una
  calificación se puede cambiar es BR-25 (historial-E10).
- **Prueba de esquema:** la migración pasa la de `modelo-de-datos` (modelo-E01 a modelo-E17).
- **Cómo quedó (tarea 0.1, 2026-11-22):** `perfil-de-lavanderia` ya había traído `id_lavanderias` opcional, el `CHECK`
  de exactamente uno y los dos únicos, así que no se repiten (Risks). La migración
  `servidor/database/migrations/2026_11_24_100000_completar_calificaciones.php` agrega solo la llave compuesta
  `(id_pedidos, id_plazas)` hacia `pedidos`, con su índice y `ON DELETE RESTRICT`. `id_pedidos` sigue opcional: las
  calificaciones de prueba del perfil de la lavandería (`LavanderiasDePruebaSeeder`) no tienen pedido, y con la columna
  vacía la llave no se revisa. El modelo `Calificacion` llega a su pedido (`pedido()`) y `Pedido` a sus calificaciones
  (`calificaciones()`). La prueba de `perfil-de-lavanderia` que usaba un `id_pedidos` inventado ahora crea el pedido
  (`servidor/tests/Feature/PerfilLavanderia/MigracionTest.php`, modelo-E07).

**Tablas de otros cambios que este usa:**

| Tabla | Qué hace aquí | Nace en |
|---|---|---|
| `pedidos` | La lista del usuario (`id_usuarios`), con `folio`, `ventana_inicio` (la fecha del filtro), `confirmado_en` (solo entran los confirmados, decisión 4), `id_lavanderias` e `id_estados_pedido` | `resumen-y-confirmacion` |
| `estados_pedido` | El `nombre_usuario` del estado de cada pedido | `resumen-y-confirmacion` |
| `lavanderias` | El nombre en la lista y la lavandería calificada | `perfil-de-lavanderia`; `alta-de-lavanderias` |
| `plazas` | La `zona_horaria` con que se cuentan los días del filtro (decisión 1) | `plazas-y-zonas` |
| `pedido_servicios`, `pedido_prendas`, `pedido_direcciones` | Para repetir un pedido (historial-E05): de qué servicio, prendas y direcciones salió cada copia (decisión 22) | `resumen-y-confirmacion` |
| `repartidores` | Ninguna todavía: la llave de `id_repartidores` la agrega `repartidor`, que va después en el plan | `repartidor` |

## Contrato de la API: la lista y el filtro

Lo implementan las tareas 1.1 y 1.2. La forma exacta vive también en
`servidor/app/Http/Controllers/Api/PedidosController.php`. La app (tareas 2.1 y 2.2) se construye contra él.

```
GET /api/pedidos?desde=2026-12-01&hasta=2026-12-31
Authorization: Bearer <token de la sesión>        (auth:sanctum y autorizar:usuario)
```

- **Parámetros** (los dos opcionales):
  - `desde` y `hasta` van en `AAAA-MM-DD`, y los dos días entran en el rango;
  - con uno solo, el rango queda abierto del otro lado;
  - cada uno se compara contra la fecha de la recolección del pedido en la hora de su plaza: la fecha de
    `ventana_inicio` convertida a `plazas.zona_horaria`. Es la fecha que muestra su resumen (decisión 1) y la misma
    que `ventana.fecha` de `GET /api/pedidos/{id_publico}`. Con pedidos de plazas con husos distintos, cada pedido se
    cuenta en la hora de la suya.
- **Respuesta**, `200`:

  ```json
  {
    "pedidos": [
      {
        "id_publico": "01jd8x6m3v2c9q4w5e7r8t0y1z",
        "folio": "X4TCWWR5",
        "fecha": "2026-12-03",
        "lavanderia": { "id_publico": "01jd8x6m3v2c9q4w5e7r8t0y1u", "nombre": "Lavandería de prueba 1" },
        "estado": { "codigo": "entregado", "nombre": "Entregado", "visible_usuario": true },
        "calificacion": null
      }
    ]
  }
  ```

  `calificacion` lo agregó la tarea 1.3: vacía mientras el pedido no se califique, y con sus estrellas y su comentario
  después ("Contrato de la API: la calificación").

- **Qué pedidos entran:**
  - solo los de la cuenta de la sesión (historial-E02), por `App\Autorizacion\Autorizacion::pedidosVisibles()`
    (ADR-0019);
  - los confirmados y, desde el 2026-12-15, los que esperan su pago (decisión 4, revisada): `folio` viene vacío en
    estos, que traen `por_pagar` con su monto y si se pueden pagar;
  - sin paginación (decisión 5).
- **Orden:** del más reciente al más antiguo por `ventana_inicio`; con la misma recolección, del más nuevo al más viejo
  por `id_pedidos`.
- **Sin pedidos,** o sin pedidos en el rango, `pedidos` llega vacía (historial-E04). El mensaje de lista vacía lo pone
  la app (tarea 2.2).
- **Errores:**
  - `401` sin sesión;
  - `403` `{ "message": "Esta cuenta no tiene acceso." }` si la cuenta no tiene el rol de usuario, como la de una
    lavandería;
  - `422` con el error en su campo y `message` con el primero: `errors.desde` "La fecha desde va como AAAA-MM-DD.";
    `errors.hasta` "La fecha hasta va como AAAA-MM-DD." o "La fecha hasta no puede ser anterior a la fecha desde.".
    Con `desde` mal escrita, `hasta` no se compara contra ella: el error es solo de `desde`.

## Risks / Trade-offs

- [La lista no se pagina (decisión 5)] → Con un usuario de muchos pedidos, la respuesta crece sin tope y la app los
  pinta todos. Mitigación: la consulta parte de los pedidos de la cuenta, con su índice en `id_usuarios`. Si hace
  falta paginar, entra como un cambio con `MODIFIED` sobre esta spec, con un parámetro nuevo, sin romper a la app que
  no lo mande.

- [DD-052 cierra con dos calificaciones después de implementar E06 a E09] → la tabla ya lo admite: el repartidor es
  otra fila con `id_repartidores`, y lo ya guardado queda como calificación de la lavandería. Cambia la pantalla, no la
  base.
- [`repartidores` nace en `repartidor`, después de este cambio] → La llave de `id_repartidores` la agrega la migración
  de `repartidor` (decisión 6 de `modelo-de-datos`). historial-E13 prueba "sin ninguno" y "los dos" con la columna
  sin llave; con `repartidor`, la base además exige que el repartidor exista.
- [`perfil-de-lavanderia` crea `calificaciones` por su lado] → Si al implementarse ya trae alguna de las piezas de esta
  migración, esta no la repite; lo que vale es la tabla final de `modelo-de-datos.md`.
- [BR-25 sigue sin respuesta] → "repetir pedido" se construyó con la lectura provisional de DD-107 (decisiones 20 a
  26). Si EL CLIENTE responde otra cosa (por ejemplo, que se copie la hora o que se repita en otra lavandería), cambian
  `config/pedidos.php` y `App\Pedidos\RepeticionDelPedido`, y los escenarios entran como `MODIFIED`; la ruta y la
  pantalla siguen.

## Open Questions

- **Qué se repite y cuándo se califica es DD-107.** Lo que se repite tiene implementación provisional (decisiones 20 a
  26); cuándo se califica sigue en la lectura provisional de la decisión 6.
- **DD-052**, a quién califica el usuario (historial-E11 y E14): respondida por C-200 y construida el 2026-12-15; falta
  asentarla con EL CLIENTE.
- **El orden de `repartidores`** frente a esta migración (ver Risks).
- **Pantallas sin componente.** El historial y la calificación no usan ninguno de los seis componentes de
  `vault/design-system/componentes.md`, salvo la insignia de estado del componente 3. La Definition of Ready pide que
  el componente exista o que la tarea lo cree. **Lista: resuelta en la tarea 2.1; calificación, en la tarea 2.3 (decisión
  11).** La insignia se extrajo del
  seguimiento a `movil/src/piezas/InsigniaDeEstado.tsx`, sin cambiar cómo se ve, y la usan los dos; la tarjeta de cada
  pedido (`movil/src/historial/TarjetaDePedido.tsx`) y el filtro se arman con las piezas y los tokens.
- **Cómo se eligen las fechas del filtro en `movil/`: resuelta.** Dos campos de texto, "Desde" y "Hasta", en
  DD/MM/AAAA, con el teclado de números de las dos plataformas (`number-pad`) y las diagonales que pone la app; antes de
  mandar el rango, cada fecha tiene que existir y "Hasta" no puede ser anterior a "Desde", y un 422 del servidor va
  junto a su campo. Es lo más simple que funciona igual en Android y en iPhone sin dependencia nativa nueva: React
  Native no trae el selector de fechas del sistema, y uno propio de calendario es más código. Los atajos del mock
  ("Últimos 30 días", "Este año") no entran: el rango basta. Vive en `movil/src/historial/FiltroPorFecha.tsx` y
  `movil/src/historial/fechas.ts`. Se decidió por delegación de Arthur (C-236), con la tarea 2.2.
