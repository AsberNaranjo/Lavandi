## 1. Servidor: tablas, crear, confirmar, revalidar, correo y aislamiento

Cada tarea va en rojo, verde y refactor: primero el test que falla, con el identificador del escenario en su nombre;
luego el código mínimo; luego la limpieza.

- [x] 1.1 Migración de `estados_pedido`, `pedidos`, `pedido_servicios`, `pedido_direcciones` y `pedido_eventos`, con sus llaves compuestas de plaza, sus únicos, sus `CHECK`, la semilla de los cinco estados del usuario y el trigger `impedir_cambio()` en `pedidos` (`BEFORE DELETE`) y en `pedido_eventos` (`BEFORE DELETE` y `BEFORE UPDATE`); modelos `EstadoPedido`, `Pedido`, `PedidoServicio`, `PedidoDireccion` y `PedidoEvento`; pasa la prueba de esquema de `modelo-de-datos` (modelo-E01 a modelo-E17). La columna `id_repartidores` sigue lo que Arthur decida en las Open Questions de `design.md` — test: `servidor/tests/Feature/Confirmacion/MigracionTest.php` — tamaño M
- [x] 1.2 confirmacion-E05, confirmacion-E14: al aceptar el resumen, la operación de crear registra el pedido en el estado previo al pago (`por_pagar`, ADR-0021), sin folio, con la plaza de su lavandería, la ventana, el precio copiado en `pedido_servicios`, las dos direcciones copiadas en `pedido_direcciones` y su primer evento; la copia no cambia con el origen — test: `servidor/tests/Feature/Confirmacion/CrearPedidoTest.php` — tamaño M
- [x] 1.3 confirmacion-E06, confirmacion-E07, confirmacion-E13: la operación de confirmar pasa el pedido a Confirmado con folio único por plaza garantizado por la base, `confirmado_en` y su evento, llamada directo desde el test; el botón del resumen y las peticiones de la app no confirman — test: `servidor/tests/Feature/Confirmacion/ConfirmarPedidoTest.php` — tamaño S
- [x] 1.4 confirmacion-E08, confirmacion-E15: al aceptar el resumen se revalidan la ventana y las direcciones con las reglas de `agenda` y `direcciones`, sin crear el pedido si falla — test: `servidor/tests/Feature/Confirmacion/RevalidarAlConfirmarTest.php` — tamaño S
- [x] 1.5 confirmacion-E10, confirmacion-E11: correo de confirmación en cola, colgado del evento de pedido confirmado, con folio y resumen, capturado en local; su falla no deshace el pedido — test: `servidor/tests/Feature/Confirmacion/CorreoDeConfirmacionTest.php` — tamaño S
- [x] 1.6 confirmacion-E12: un usuario no ve el pedido de otro, ni por `id_publico` ni por folio — test: `servidor/tests/Feature/Confirmacion/AislamientoTest.php` — tamaño S
- [x] 1.7 Migración que siembra `por_pagar`, que el usuario no ve, y `config/pedidos.php` con su código: `POST /api/pedidos` ya crea pedidos fuera de las pruebas (ADR-0021, que cierra DD-123; el folio, ADR-0020, cierra DD-101) — test: `servidor/tests/Feature/Confirmacion/MigracionTest.php` (modelo-E07) y `CrearPedidoTest.php` — tamaño S

## 2. App: resumen y confirmación

- [x] 2.1 confirmacion-E01, confirmacion-E07: pantalla de resumen con el componente 6 (servicio, fecha con ventana, recogida y entrega; renglones de precio y política reservados sin cifra; el envío, sin renglón: confirmacion-E03) y el botón que lleva al pago — test: `movil/__tests__/confirmacion/resumen.test.tsx` — tamaño M
- [x] 2.2 confirmacion-E09: pantalla de confirmación con el folio y el resumen, cuando la API dice que el pedido ya está Confirmado (API simulada) — test: `movil/__tests__/confirmacion/confirmacion.test.tsx` — tamaño S

## 3. Bloqueadas: no entran al sprint mientras su fila siga abierta

- [x] 3.1 confirmacion-E02, E16 y E17: precio estimado del lavado en el servidor, kilos por precio por kilo (C-296, que contesta para el estimado lo que esperaba DD-012), en `pedidos.monto_estimado` y `pedido_servicios.cantidad_estimada`; los kilos se validan con el mínimo, el máximo y el paso de `servidor/config/pedidos.php`, provisionales, y el perfil de la lavandería se los da a la app — test: `servidor/tests/Feature/Confirmacion/KilosEstimadosTest.php` y `CrearPedidoTest.php` — tamaño M
- [ ] 3.2 confirmacion-E03: envío en el resumen, en `pedidos.envio` (DD-019, DD-025) — test: `servidor/tests/Feature/Confirmacion/EnvioTest.php` — tamaño S
- [x] 3.3 confirmacion-E04: la política de cancelación de C-259 y C-289 (DD-016 cerrada) en el resumen, con la hora límite de la ventana elegida, 30 minutos antes de que empiece, en palabras llanas (`movil/src/pedido/cancelacion.ts`). Una sola regla, no una por plaza: la revisa el servidor con `servidor/config/pedidos.php` (`minutos_para_cancelar`), no con `parametros_plaza` — test: `movil/__tests__/confirmacion/resumen.test.tsx` y `movil/__tests__/confirmacion/politica-de-cancelacion.test.ts` — tamaño S
- [x] 3.4 confirmacion-E02 y E16: en el paso del servicio, el selector de kilos con el precio estimado que cambia con el servicio y con los kilos; el resumen muestra los kilos, el precio estimado con su cifra y "No incluye el envío." (C-296). El renglón de envío de confirmacion-E03 sigue en la 3.2. Desde C-298 el selector de kilos queda para otras prendas (3.6), y sus pruebas pasaron a `prendas-del-pedido.test.tsx` — test: `movil/__tests__/confirmacion/kilos.test.ts` y `resumen.test.tsx` — tamaño S
- [x] 3.5 confirmacion-E16 a E19 en el servidor (C-298 y C-299, que revisan C-296): el catálogo `prendas`, sin plaza, que carga `pedidos:cargar-prendas` desde la libreta, sin versionarla (por kilo con su peso, por pieza con su precio; sin los renglones sin precio, DD-147); `GET /api/catalogos/prendas`; `POST /api/pedidos` con `prendas` y los kilos de otras prendas; `pedido_prendas` con su copia, los kilos del servicio y el precio estimado por kilo más por pieza; la lavandería ve las prendas — test: `servidor/tests/Feature/Confirmacion/CargaDeLasPrendasTest.php`, `PrendasDelPedidoTest.php`, `KilosEstimadosTest.php`, `CrearPedidoTest.php` y `MigracionTest.php` — tamaño M
- [x] 3.6 confirmacion-E02, E16 y E19 en la app: en el paso del servicio, las prendas del grupo del servicio con sus piezas y los kilos de otras prendas, al menos uno; el desglose del precio estimado y cuándo se paga, en ese paso, en el resumen y en la pantalla de pago; la tarjeta de la lavandería dice lo que lleva — test: `movil/__tests__/confirmacion/prendas.test.ts`, `prendas-del-pedido.test.tsx`, `resumen.test.tsx`, `movil/__tests__/perfil-lavanderia/seleccion-de-servicio.test.tsx`, `movil/__tests__/pedidos-lavanderia/lista.test.tsx` y `movil/__tests__/pago/volver-del-checkout.test.tsx` — tamaño M
- [x] 3.7 confirmacion-E16, lo que se vio en el teléfono de Arthur: la línea fija junto a "Continuar" con lo que lleva, sus kilos y su precio, o lo que falta, y "Continuar" sin activarse mientras falta (también perfil-lavanderia-E13); las prendas por categoría, en secciones que se abren y se cierran, con un buscador sin mayúsculas ni acentos — test: `movil/__tests__/confirmacion/prendas-del-pedido.test.tsx`, `prendas.test.ts` y `movil/__tests__/perfil-lavanderia/seleccion-de-servicio.test.tsx` — tamaño S
- [x] 3.9 confirmacion-E21: la clave de envío del resumen, en el servidor (`pedidos.clave_de_envio` y `huella_de_envio`, migración `2026_12_16_200000_agregar_la_clave_de_envio_a_pedidos`) y en la app, y la respuesta tardía que no se escribe sobre otro resumen (hallazgos I2 e I4) — tests: `servidor/tests/Feature/Confirmacion/CrearPedidoUnaVezTest.php` y `movil/__tests__/confirmacion/resumen.test.tsx` — tamaño S
- [x] 3.8 confirmacion-E20: el monto mínimo del pedido, en la configuración (por omisión el cobro mínimo de la pasarela en pesos, grado E), validado al crear el pedido y dicho en el paso del servicio y en el resumen (`design.md`, "El monto mínimo del pedido") — tests: `servidor/tests/Feature/Confirmacion/MontoMinimoTest.php`, `movil/__tests__/confirmacion/prendas-del-pedido.test.tsx` y `movil/__tests__/confirmacion/resumen.test.tsx` — tamaño S

## Horas

- **Banda media de S-006:** S = 2 h, M = 5 h.
- **Listas:** 25 h (3 M y 5 S). Antes eran 18 h. Suman 5 h la migración (tarea 1.1, M) y 2 h la operación de confirmar
  (tarea 1.3, S), que se separa de la de crear y absorbe la antigua tarea bloqueada de confirmacion-E07, resuelta por
  C-188.
- **Bloqueadas:** 9 h (1 M y 2 S). Antes eran 11 h: la 3.3 pasó a lista el 2026-12-14 con C-259 y C-289. Antes de eso
  eran 13 h; salieron las 2 h de confirmacion-E07.
- **Listas desde el 2026-12-14:** 27 h (3 M y 6 S), con la 3.3.
- **Listas desde el 2026-12-15:** 34 h (4 M y 7 S), con la 3.1 y la 3.4 (C-296). Bloqueada solo la 3.2, 2 h (DD-019,
  DD-025).
- **Listas desde el 2026-12-15, con C-298 y C-299:** 44 h (6 M y 7 S), con la 3.5 y la 3.6; 46 h (6 M y 8 S) con la
  3.7.
- **Total:** 48 h: 36 h antes de las prendas, 5 h más que antes por la migración, y 12 h por las prendas.
- **El plan:** le da 10 h a F-A09 y F-A11 juntas. Las listas quedan 15 h por encima (antes, 8).
