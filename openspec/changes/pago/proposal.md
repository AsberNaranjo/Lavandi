## Why

El contrato pide que el usuario pague su pedido dentro de la app: "Conekta: tarjeta de crédito o débito y OXXO Pay"
(`NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3`, Módulo A #10; `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3`). Pide
también que el servidor "verifica los pagos" (`NSV-2026-001-v8.pdf:29:ANEXO B, Sección B.4`), que "Los números de
tarjeta nunca se guardan en la plataforma" (`NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3`) y que la "Pasarela Conekta
procesa transacciones exitosamente en modo producción" (`NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.3`). Por C-188 y
C-197, el pago va antes de la recolección: el pedido se confirma solo cuando la pasarela confirma su pago. **La pasarela
es Stripe:** Arthur declaró que EL CLIENTE autorizó cambiar Conekta por Stripe (C-254, 2026-12-07) y pidió construirlo
(C-277, 2026-12-12). Entra por la Orden de Cambio (`NSV-2026-001-v8.pdf:8:Cláusula IV`), cuyo documento firmado falta
archivar en `vault/cliente/ordenes-de-cambio/` (DD-079); `legal/` no cambia. La decisión técnica es ADR-0024, que
reemplaza a ADR-0010. El texto normativo, las tablas y las columnas no nombran proveedor (C-192): el cambio tocó la
implementación de la pasarela y el valor que admite la columna `pasarela`, no la base ni la API. Es el hito H4 del plan
de sprints.

## What Changes

- En `servidor/`, la base del cobro, sin nombre de proveedor: las tablas `pagos`, `reembolsos` y `eventos_pasarela`; el checkout
  redirigido de un cobro pendiente por el monto que calcula el propio servidor; y los avisos de la pasarela (webhooks),
  procesados una sola vez y como única forma de dar un cobro por pagado. La pasarela vive detrás de una interfaz que las
  pruebas simulan.
- Un cobro pagado confirma su pedido, con la operación de `resumen-y-confirmacion`; sin pago acreditado no hay
  confirmación ni recolección (C-188, C-197).
- Guardar de cada pago la pasarela, la referencia de su orden, el monto, el método, la fecha, el pedido y su plaza, para
  la conciliación del Módulo D. Nunca un dato de tarjeta.
- Tomar las llaves de la pasarela de la configuración de cada entorno (ADR-0012).
- En `movil/`, la pantalla de pago abre el checkout y muestra "Procesando pago" hasta que el servidor confirma. La
  persona elige tarjeta u OXXO y escribe su tarjeta en el checkout de la pasarela, en la vista de navegador del sistema
  dentro de la app (decisión 32 y adenda del 2026-11-22 de ADR-0010, que sigue en ADR-0024).
- La integración con Stripe detrás de la interfaz neutral (ADR-0024): su sesión de Checkout con tarjeta y OXXO, la firma
  y la traducción de sus avisos, la página de regreso a la app, la lectura de sus pagos para la conciliación y la prueba
  contra su sandbox. Conekta se retira del código.
- Lo que la auditoría del 2026-12-09 encontró en el cobro (I1, I15 y L3): una orden ya cobrada no abre otra, el aviso de
  otra orden del mismo cobro lo encuentra, la orden se crea con llave de idempotencia y el monto del aviso se compara
  con el del cobro (pago-E21 a pago-E23).
- Quedan escritos, con `SIN RESPUESTA`, cuándo vence la ficha de OXXO y qué pasa con el pedido mientras espera
  (DD-056, DD-012), la tarjeta guardada (DD-055), el monto del cobro (DD-012, DD-013), el ajuste y el reembolso
  (DD-012, DD-016).

**Qué NO cambia**

- El contrato en `legal/`: sigue diciendo Conekta. Lo modifica la Orden de Cambio que Arthur declara autorizada (C-254,
  C-277), y su documento firmado falta archivarlo (DD-079). La base y la API quedan sin nombre de proveedor (C-192).
- El resumen con el precio estimado, la creación del pedido y su confirmación con folio, aviso y correo viven en
  `resumen-y-confirmacion`. Este cambio solo llama a la confirmación cuando el cobro queda pagado.
- Los "métodos de pago" del perfil de usuario (F-A15) viven en `perfil-y-soporte`; `metodos_pago_guardados` nace ahí
  cuando se sepa si el checkout permite reutilizar la tarjeta: C-198 ya dijo que se guarda (DD-055, DD-079).
- La conciliación con la pasarela y los reportes financieros (F-D06) viven en `administracion` (`movimientos_pasarela`,
  DD-112). Este cambio no reparte dinero: la dispersión de pagos a repartidores está excluida
  (`NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3`, Módulo C) y la liquidación a lavanderías es DD-013.
- No se emite factura: la facturación electrónica es un servicio de terceros a cargo de EL CLIENTE
  (`NSV-2026-001-v8.pdf:31:ANEXO B, Sección B.7`; BR-31).
- La transacción en producción (A43-4) se acredita en `publicacion`, con la cuenta de EL CLIENTE en la pasarela, que
  exige cuenta bancaria empresarial (`NSV-2026-001-v8.pdf:31:ANEXO B, Sección B.6`;
  `NSV-2026-001-v8.pdf:34:ANEXO B, Sección B.10`).

**Fuera del contrato** (posibles Órdenes de Cambio, `NSV-2026-001-v8.pdf:8:Cláusula IV`)

- Stripe en lugar de Conekta: entra por la Orden de Cambio que Arthur declara autorizada (C-254, C-277; ADR-0024).
  Falta archivar el documento firmado (DD-079).
- Efectivo en tiendas que no son OXXO (7-Eleven, Circle K, Soriana, farmacias): cambia lo que dice el contrato. El mock
  `mocks/usuario/a10-pago.html` la muestra como variante. DD-056.
- Efectivo contra entrega (guía de la reunión; tabla "Fuera del contrato" del plan de sprints). DD-056.
- Apple Pay, Google Pay y SPEI: aparecen en la investigación de alternativas; el contrato no los nombra. Sin fila.

## Capabilities

### New Capabilities

- `pago`: el cobro del pedido por la pasarela dentro de la app (tarjeta y efectivo en OXXO), su confirmación por aviso
  firmado en el servidor, la confirmación del pedido con el pago acreditado, que un cobro no se pague dos veces y la
  regla de que ningún número de tarjeta se guarda en la plataforma.

### Modified Capabilities

Ninguna.

## Impact

- `servidor/`: una ruta para pedir el checkout, otra para recibir los avisos y la página de regreso del checkout; las
  tablas `pagos`, `reembolsos` y `eventos_pasarela` (columnas en `design.md`, tomadas de
  `vault/arquitectura/modelo-de-datos.md`); la interfaz de la pasarela en el componente `cobro` (`c3-api.md`), con su
  versión simulada para las pruebas y su implementación para Stripe, sin SDK; la configuración por entorno.
- `movil/`: la pantalla de pago (F-A10) y la espera "Procesando pago"; el checkout se abre con `expo-web-browser`
  (decisión 32; ver `design.md`).
- Base de datos: `pagos`, `reembolsos` y `eventos_pasarela`, con el trigger `impedir_cambio()` en `pagos` y
  `reembolsos` (ADR-0016).
- Servicios externos: el sandbox de Stripe, con OXXO activado, y el túnel para recibir sus avisos en la máquina local
  (ADR-0012).
- ADRs: ADR-0024 (vigente: Stripe; reemplaza a ADR-0010), ADR-0012, ADR-0003, ADR-0007 y ADR-0016.
- Trazabilidad: A43-2 y SEG-4; A43-4 (en sandbox) con la tarea 3.3, contra Stripe.
