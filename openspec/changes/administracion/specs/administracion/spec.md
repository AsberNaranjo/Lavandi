## ADDED Requirements

### Requirement: Consulta de usuarios y de su historial

El panel de administración DEBE (MUST) permitir a la administración consultar a los usuarios registrados, filtrar los usuarios activos de un periodo y abrir el historial de pedidos de cada uno. Usuarios activos son las personas distintas que usaron la aplicación en el periodo, como los define el glosario del contrato.

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #3); A → `NSV-2026-001-v8.pdf:46:ANEXO D, Sección D.5`

#### Scenario: administracion-E01 — Ver el historial de un usuario

- **DADO** un usuario con tres pedidos de fechas distintas y otro usuario con un pedido
- **CUANDO** la administración abre la ficha del primero en la gestión de usuarios
- **ENTONCES** ve sus tres pedidos, cada uno con su folio, fecha, lavandería, estado y monto
- **Y** no ve el pedido del otro usuario

Criterio: A43-6

#### Scenario: administracion-E02 — Filtrar los usuarios activos de un periodo

- **DADO** un usuario que usó la aplicación ayer y otro que no la usa desde hace dos meses
- **CUANDO** la administración filtra los usuarios activos del último mes
- **ENTONCES** la lista trae al primero y no al segundo
- **Y** la actividad de otro papel no hace activa a una cuenta de usuario

Criterio: A43-7

Implementación provisional, recomendación de Claude: la regla es la de indicadores-E07 (una petición con la sesión de
usuario; `App\Indicadores\UsuariosActivos`). DD-111 sigue abierta.

### Requirement: Bloqueo de usuarios

El panel DEBE (MUST) permitir a la administración bloquear a un usuario y levantar el bloqueo. Un usuario bloqueado no puede iniciar sesión por ninguna vía ni seguir usando la sesión que tenía abierta.

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #3)

#### Scenario: administracion-E03 — Bloquear a un usuario

- **DADO** un usuario con la sesión abierta en la app
- **CUANDO** la administración lo bloquea
- **ENTONCES** la siguiente petición de la app con esa sesión se rechaza
- **Y** el usuario no puede iniciar sesión con correo y contraseña, con Google ni con Apple

Criterio: A43-6

#### Scenario: administracion-E04 — Levantar el bloqueo

- **DADO** un usuario bloqueado
- **CUANDO** la administración levanta el bloqueo
- **ENTONCES** el usuario puede iniciar sesión otra vez

#### Scenario: administracion-E05 — Bloquear a un usuario con un pedido activo

- **DADO** un usuario con un pedido en estado Recolectado
- **CUANDO** la administración lo bloquea
- **ENTONCES** el pedido y su cobro siguen la regla que fije EL CLIENTE para ese caso

SIN RESPUESTA — bloquea: administracion-E05 (DD-158). Se anotó bajo DD-016, que se cerró (C-259 y C-289) solo
para la cancelación que pide el usuario.

### Requirement: Monitoreo de los pedidos activos

El panel DEBE (MUST) mostrar en una sola vista todos los pedidos activos de todas las plazas, con su folio, su estado y su plaza, y refrescarla sola cada 30 segundos mientras está abierta. Un pedido activo es el que ya se confirmó y todavía no se entrega ni se cancela.

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #4); D → ADR-0007

#### Scenario: administracion-E06 — Ver todos los pedidos activos

- **DADO** un pedido Confirmado en una plaza, uno En proceso en otra plaza y uno Entregado
- **CUANDO** la administración abre el monitoreo de pedidos
- **ENTONCES** ve los dos primeros con su folio, su estado y su plaza
- **Y** no ve el entregado

Criterio: A43-6, A43-7

#### Scenario: administracion-E07 — El monitoreo se refresca solo

- **DADO** el monitoreo abierto con un pedido Recolectado
- **CUANDO** la lavandería lo pasa a En proceso
- **ENTONCES** el monitoreo muestra En proceso en 30 segundos o menos, sin recargar la página

Criterio: A43-6

#### Scenario: administracion-E08 — Un pedido cancelado sale del monitoreo

- **DADO** un pedido activo en el monitoreo
- **CUANDO** el pedido se cancela
- **ENTONCES** deja de aparecer entre los activos

DD-016 está cerrada (C-259 y C-289) y el pedido cancelado existe desde estados-E28: el monitoreo no lo cuenta entre los
activos.

#### Scenario: administracion-E27 — El monitoreo marca los pedidos para reasignar

- **DADO** un pedido activo de una lavandería que la administración suspendió y otro de una lavandería activa
- **CUANDO** la administración abre el monitoreo de pedidos
- **ENTONCES** ve los dos, y el primero con la marca "Para reasignar"
- **Y** el filtro "Solo los que están para reasignar" deja solo el primero

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #1, #2 y #4). Implementación provisional,
recomendación de Claude; DD-104 sigue abierta. La regla es la de alta-lavanderias-E16 y repartidor-E44
(`Pedido::paraReasignar()`).

### Requirement: Mapa de los pedidos activos

El monitoreo DEBE (MUST) mostrar los pedidos activos en un mapa web, con un marcador en la dirección de recolección de cada pedido y otro en la de entrega cuando es distinta. El mapa no muestra la posición del repartidor.

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #4); D → ADR-0009

#### Scenario: administracion-E09 — Cada pedido activo en el mapa

- **DADO** dos pedidos activos con su dirección de recolección guardada con coordenadas
- **CUANDO** la administración abre el mapa del monitoreo
- **ENTONCES** el mapa trae un marcador por pedido en su dirección de recolección
- **Y** al elegir un marcador se ven el folio y el estado del pedido

Criterio: A43-6

#### Scenario: administracion-E10 — Entrega en otra dirección

- **DADO** un pedido activo cuya dirección de entrega es distinta de la de recolección
- **CUANDO** la administración abre el mapa del monitoreo
- **ENTONCES** el pedido tiene dos marcadores, uno marcado como recolección y otro como entrega

### Requirement: Porcentaje de comisión global y por socio

El panel DEBE (MUST) permitir a la administración fijar un porcentaje de comisión global, uno solo para todas las plazas, y un porcentaje propio para cada socio. Al socio con porcentaje propio le aplica el suyo; a los demás, de cualquier plaza, el global. El global de fábrica es 20 % y la administración lo cambia como cualquier otro (C-258; hallazgo M10 de la auditoría del 2026-12-07, C-263); los propios los captura EL CLIENTE. Sobre qué base se calcula la comisión de un pedido sigue en DD-020.

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #5)

#### Scenario: administracion-E11 — Fijar el porcentaje global

- **DADO** que no hay porcentaje global guardado
- **CUANDO** la administración guarda un porcentaje global
- **ENTONCES** ese porcentaje aplica a toda lavandería sin porcentaje propio, de cualquier plaza
- **Y** recién instalado el sistema, el global ya es 20 %, el de fábrica, que se cambia como cualquier otro (C-258;
  hallazgo M10 de la auditoría del 2026-12-07, C-263)
- **Y** antes de guardar un global nuevo, el panel y la app piden confirmación con el anterior y el nuevo ("De 20.00 % a
  15 %."); con "Cancelar" no cambia nada (C-263; hallazgo M4)

Criterio: A43-6

#### Scenario: administracion-E12 — El porcentaje propio prevalece

- **DADO** un porcentaje global guardado
- **CUANDO** la administración guarda un porcentaje propio para una lavandería
- **ENTONCES** a esa lavandería le aplica el suyo y a las demás el global
- **Y** si la administración quita el porcentaje propio, a esa lavandería le vuelve a aplicar el global

#### Scenario: administracion-E13 — Porcentaje fuera de rango

- **DADO** un porcentaje vigente
- **CUANDO** la administración intenta guardar uno menor que 0 o mayor que 100
- **ENTONCES** el panel lo rechaza con un mensaje y el porcentaje vigente no cambia

#### Scenario: administracion-E14 — Comisión de un socio repartidor

- **DADO** un socio repartidor
- **CUANDO** la administración quiere fijarle un porcentaje de comisión
- **ENTONCES** aplica lo que decida EL CLIENTE sobre lo que la plataforma retiene al repartidor

SIN RESPUESTA — bloquea: administracion-E14 (DD-019)

### Requirement: Comisión de cada pedido

El servidor DEBE (MUST) calcular la comisión de cada pedido aplicando el porcentaje que le corresponde a su socio sobre la base que fije EL CLIENTE. Los reportes financieros y los indicadores usan esa misma comisión.

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #5 y #6); A → `NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5`

#### Scenario: administracion-E15 — Calcular la comisión de un pedido

- **DADO** una lavandería con porcentaje vigente y un pedido suyo con pago confirmado
- **CUANDO** se calcula la comisión del pedido
- **ENTONCES** la comisión es ese porcentaje aplicado a la base del pedido

Implementación provisional del 2026-12-16, recomendación de Claude; DD-020 sigue abierta (`design.md`, "La comisión de cada pedido"): la base es el lavado, lo que se cobró sin el envío
(`pedidos.monto_final` si un ajuste al pesar lo fija, si no `pedidos.monto_estimado`; C-296); el porcentaje es el que le
aplicaba a la lavandería cuando la pasarela confirmó el pago, el propio o el global de 20 % (C-258), congelado en
`pedidos.comision_porcentaje`; la comisión se redondea a centavos; un pedido cancelado o rechazado, que se reembolsa, no
causa comisión. Quién absorbe la comisión de la pasarela sigue en DD-013 (administracion-E22). Test:
`servidor/tests/Feature/Administracion/ComisionDeCadaPedidoTest.php`.

#### Scenario: administracion-E16 — Un cambio de porcentaje y los pedidos anteriores

- **DADO** pedidos con pago confirmado bajo un porcentaje
- **CUANDO** la administración cambia ese porcentaje
- **ENTONCES** la comisión de los pedidos anteriores se conserva o se recalcula según decida EL CLIENTE

Implementación provisional del 2026-12-16, recomendación de Claude; DD-020 sigue abierta (`design.md`, "La comisión de cada pedido"): se conserva. El cambio rige para los pedidos que se
confirman después; los anteriores llevan el porcentaje congelado al confirmarse. Los pedidos confirmados antes de
congelarlo lo reciben del historial de `comisiones` en su `confirmado_en` (migración
`2026_12_16_100000_congelar_la_comision_de_los_pedidos`). Test: `ComisionDeCadaPedidoTest.php`.

### Requirement: Ingresos y comisiones por periodo

El panel DEBE (MUST) mostrar, para el periodo que elija la administración, los ingresos, que son lo cobrado a los usuarios con pago confirmado por la pasarela, y las comisiones, por socio y en total. La fecha de un ingreso es la de la confirmación del pago, en la hora de su plaza.

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #6); D → ADR-0010

#### Scenario: administracion-E17 — Ingresos de un periodo

- **DADO** pagos confirmados por la pasarela en marzo y en abril, y una orden de marzo sin confirmar
- **CUANDO** la administración pide los ingresos de marzo
- **ENTONCES** ve la suma de los pagos confirmados en marzo
- **Y** no cuenta los de abril ni la orden sin confirmar

Criterio: A43-6

#### Scenario: administracion-E18 — Reembolsos y ajustes en los ingresos

- **DADO** un pago confirmado que después tuvo un reembolso o un ajuste al pesar
- **CUANDO** la administración pide los ingresos del periodo
- **ENTONCES** el reembolso o el ajuste se refleja según el modelo de cobro y la política de cancelación

SIN RESPUESTA — bloquea: administracion-E18 (DD-012). DD-016 está cerrada (C-259 y C-289): la devolución de una
cancelación va por Stripe, al mismo medio de pago. Falta cómo se reflejan los reembolsos y los ajustes en los
ingresos, que depende del modelo de cobro.

#### Scenario: administracion-E19 — Comisiones del periodo, por socio y en total

- **DADO** pedidos con pago confirmado de dos lavanderías en el periodo
- **CUANDO** la administración pide las comisiones del periodo
- **ENTONCES** ve la comisión de cada lavandería y la suma de las dos

Implementación provisional del 2026-12-16, recomendación de Claude; DD-020 sigue abierta (`design.md`, "La comisión de cada pedido"): las comisiones del periodo son las de los cobros que la
pasarela confirmó en él, por el día de la confirmación en la hora de la plaza, como los ingresos
(`App\Comisiones\ComisionesDeLosPedidos`). La página de ingresos del panel las muestra por lavandería con el lavado,
la comisión y lo que le queda a cada una, con el total al final, y se descargan en CSV y XLSX (`comisiones-por-socio`).
Tests: `ComisionDeCadaPedidoTest.php`, `servidor/tests/Feature/Exportacion/TodosLosReportesTest.php`.

### Requirement: Conciliación con la pasarela

El panel DEBE (MUST) conciliar, para el periodo que elija la administración, los pagos que registró la plataforma contra los movimientos de la pasarela, y señalar cada diferencia: un movimiento de la pasarela sin pedido, un pedido pagado sin movimiento en la pasarela o un monto que no coincide.

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #6: "Ingresos por periodo, comisiones y conciliación con Conekta"); D → ADR-0010

La pasarela es Stripe, por la Orden de Cambio que Arthur declara autorizada (C-254, C-277; ADR-0024): se concilia con ella. Falta
archivar la Orden de Cambio firmada (DD-079).

#### Scenario: administracion-E20 — Periodo sin diferencias

- **DADO** tres pedidos con pago confirmado en el periodo y los mismos tres movimientos en la pasarela (simulada)
- **CUANDO** la administración concilia el periodo
- **ENTONCES** el reporte marca los tres como conciliados

Cita: D → `ADR-0010`, segunda adenda del 2026-11-22: los movimientos salen de la API de la pasarela, por la misma interfaz neutral del cobro, cuando la administración concilia un periodo, y se guardan en `movimientos_pasarela`, una fila por orden, sin plaza propia (decisión 34 de `acta-2026-11-20-modelo-y-pasarela.md`; cierra DD-112)

Criterio: A43-6

#### Scenario: administracion-E21 — Periodo con diferencias

- **DADO** un movimiento de la pasarela sin pedido, un pedido pagado sin movimiento y un pedido cuyo monto no coincide con su movimiento (simulado)
- **CUANDO** la administración concilia el periodo
- **ENTONCES** el reporte señala cada uno con su tipo de diferencia

Cita: D → `ADR-0010`, segunda adenda del 2026-11-22: un movimiento sin pedido es justo una diferencia, y la plaza de un movimiento es la del pedido con el que cuadra (decisión 34 de `acta-2026-11-20-modelo-y-pasarela.md`; cierra DD-112)

#### Scenario: administracion-E22 — La comisión que retiene la pasarela

- **DADO** movimientos de la pasarela con su comisión por transacción
- **CUANDO** la administración concilia el periodo
- **ENTONCES** la comisión de la pasarela se muestra y se descuenta según quién la absorba

SIN RESPUESTA — bloquea: administracion-E22 (DD-013: quién absorbe la comisión de la pasarela)

### Requirement: Avisos masivos

El panel DEBE (MUST) permitir a la administración escribir un aviso con título y texto y mandarlo al celular de todas las cuentas de la app o de un segmento, para promociones o para avisar de un mantenimiento. Los avisos salen por el servicio gratuito de Google (FCM).

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #7 y "Avisos al celular"); D → ADR-0008

#### Scenario: administracion-E23 — Aviso global

- **DADO** tres cuentas con un dispositivo registrado para avisos y una cuenta sin dispositivo
- **CUANDO** la administración manda un aviso global con título y texto
- **ENTONCES** el servidor manda el aviso por FCM a los tres dispositivos (FCM simulado)
- **Y** la cuenta sin dispositivo no genera ningún envío
- **Y** antes de mandarlo, "Mandar aviso" del panel pide confirmación con a cuántos teléfonos sale ("Sale a 3 teléfonos
  registrados."), y sin confirmar no sale nada (C-263; hallazgo M3 de la auditoría del 2026-12-07)
- **Y** no sale a una cuenta que no puede entrar: bloqueada, ni de un socio suspendido o dado de baja (DD-104, lectura
  provisional)

Criterio: A43-6

#### Scenario: administracion-E24 — Aviso a un segmento

- **DADO** cuentas de distintos segmentos con dispositivo registrado
- **CUANDO** la administración manda un aviso a un segmento
- **ENTONCES** solo lo reciben las cuentas de ese segmento
- **Y** el segmento es un papel (usuarios, socios lavandería o socios repartidores), una plaza activa, o los dos; sin
  ninguno, el aviso es global, como administracion-E23
- **Y** la plaza del usuario es la de alguna de sus direcciones guardadas; la del socio lavandería, la de su
  lavandería; la del repartidor, la de su alta; una dirección borrada no cuenta, y la administración no es de ninguna
  plaza
- **Y** un papel que no es de los tres o una plaza que no está activa se rechazan bajo su campo, y no sale nada
- **Y** la lista de avisos dice a quién iba cada uno y a cuántas cuentas y teléfonos salió

Lectura provisional de DD-113, recomendación de Claude; la DD sigue abierta: el segmento es papel × plaza
(`App\Avisos\SegmentoDelAviso`). Por actividad reciente, la tercera recomendación de BR-32, no entra. Si EL CLIENTE
define otros segmentos, cambia esa clase y este escenario.

#### Scenario: administracion-E50 — Antes de mandarlo, a cuántos le llega

- **DADO** cuentas de distintos segmentos con teléfono registrado, una de ellas con dos teléfonos
- **CUANDO** la administración elige el papel y la plaza del aviso
- **ENTONCES** "A quién le llega" dice a cuántas cuentas y a cuántos teléfonos saldría ahora ("Le llega a 1 cuenta.
  Sale a 2 teléfonos registrados."), contados con la misma regla que el envío
- **Y** la confirmación de "Mandar aviso" dice lo mismo

#### Scenario: administracion-E51 — El mismo aviso no sale dos veces

- **DADO** un aviso que la administración ya mandó con una clave de envío
- **CUANDO** el mismo aviso llega otra vez con la misma clave (un doble toque, un reintento tras un corte), o el trabajo
  de la cola que lo reparte corre dos veces
- **ENTONCES** no se guarda otro aviso ni se pone en cola otro envío: se devuelve el que ya salió
- **Y** la misma clave con otro título, texto o segmento se rechaza
- **Y** los envíos salen en tandas por minuto (`avisos.masivo_por_minuto`), no todos de golpe

### Requirement: La administración en la app

Una cuenta de administración que entra a la app DEBE (MUST) poder abrir desde ella el panel web, sin recibir token en el teléfono.

Cita: A → `NSV-2026-001-v8.pdf:3:Cláusula I` ("Aplicación única para iPhone y Android, con módulo de usuario, módulo de socio lavandería, módulo de socio repartidor y panel de administración"); A → `NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.3` (los cuatro módulos accesibles); A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D); C → C-140 y decisión 56 de `acta-2026-11-20-modelo-y-pasarela.md` (C-245); D → adenda del 2026-11-22 de ADR-0010 (`expo-web-browser`, decisión 32)

#### Scenario: administracion-E25 — Una cuenta de administración en la app abre el panel

- **DADO** una cuenta de administración y la dirección del panel en la configuración de la app
- **CUANDO** inicia sesión en la app
- **ENTONCES** el servidor no le da token (registro-E33) y la app no guarda ninguna sesión
- **Y** la app muestra el aviso de que la administración entra por el panel, con un botón que abre el panel en el navegador del sistema dentro de la app
- **Y** sin la dirección del panel en la configuración, muestra el aviso sin el botón

Criterio: A43-6

### Requirement: Cuenta de administración

El servidor DEBE (MUST) crear la cuenta de administración del dueño del negocio con un comando, en cualquier entorno,
también en producción. No lleva pantalla, porque el Módulo D #3 da consulta de usuarios, historial y bloqueo, no alta.
El comando pide la contraseña dos veces, con la entrada oculta; nunca la recibe como argumento ni la escribe en la
salida. Aplica la regla de la contraseña de ADR-0018 (8 caracteres como mínimo) y la guarda con hash. Crea una cuenta
nueva con el rol de administración y ninguno más. Rechaza, sin cambiar nada, un correo no válido, dos contraseñas que no
coinciden o una corta, y un correo que ya tiene cuenta, de cualquier rol, aunque esté borrada: no le agrega el rol a una
cuenta que ya existe, para no decidir "una cuenta, dos roles" (DD-053).

Cita: A → `NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.3` ("Los cuatro módulos (usuario, socio lavandería, socio repartidor y administración) accesibles y funcionales" y "Panel de administración muestra datos reales de pedidos y usuarios activos"); A → `NSV-2026-001-v8.pdf:44:ANEXO D, Sección D.1` ("Pantalla de control reservada al dueño del negocio"); A → `NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3` (protección de contraseñas); A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D #3); D → ADR-0005 y ADR-0018; C → decisión 68 de `acta-2026-11-20-modelo-y-pasarela.md` (C-245)

No se corre en el entorno de prueba ni en producción mientras no estén el alojamiento (DD-070) y el correo que dé EL
CLIENTE. No manda correo, invitación ni enlace.

#### Scenario: administracion-E26 — La cuenta de administración se crea con un comando

- **DADO** un entorno de producción sin cuentas de administración
- **CUANDO** se corre `php artisan administracion:crear-cuenta {correo}` con un correo y una contraseña válida, escrita dos veces
- **ENTONCES** existe la cuenta con ese correo, con solo el rol de administración y la contraseña guardada con hash, que no aparece en la salida
- **Y** esa cuenta entra al panel `/admin` (autorizacion-E03)
- **Y** si inicia sesión en la app con su correo y su contraseña, recibe 403 sin token (registro-E33)
- **Y** con un correo que ya tiene cuenta, de cualquier rol o borrada, el comando falla sin tocar esa cuenta
- **Y** con un correo no válido, o una contraseña corta o que no coincide al repetirla, el comando falla sin crear ninguna cuenta

### Requirement: El aspecto y la hora del panel

El panel DEBE (MUST) llevar el nombre del producto de la configuración (APP_NAME), el logotipo, el ícono de la pestaña y
el color principal de la marca, todos de la configuración, sin escribir la marca en el código. Las horas que muestra
DEBEN (MUST) ir en la zona de lo que no tiene plaza, la de México por omisión, y no en UTC; los instantes se siguen
guardando en UTC.

Cita: A → `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3` (Módulo D, el panel) · D → `design.md`, decisión del
2026-12-15 (UX-05 y UX-25 de la reauditoría del 2026-12-08) · `CLAUDE.md` §5 (marca fuera del código)

#### Scenario: administracion-E42 — El panel con la marca de la configuración

- **DADO** el panel de administración
- **CUANDO** se abre su inicio de sesión
- **ENTONCES** lleva el nombre de APP_NAME, el logotipo de `config/panel.php` (`PANEL_LOGO`) y su ícono de la pestaña
  (`PANEL_FAVICON`)
- **Y** su color principal es el de acción del design system (`PANEL_COLOR_PRIMARIO`, que coincide con
  `color.semantico.claro.accion` de `tokens.json`), no el ámbar de la plantilla

#### Scenario: administracion-E43 — Las horas del panel en la hora de México

- **DADO** un registro guardado a las 18:00 del 3 de diciembre en UTC
- **CUANDO** la administración lo ve en una tabla del panel
- **ENTONCES** dice 03/12/2026 12:00, la hora en la zona de `app.zona_horaria_sin_plaza` (UTC-6)
- **Y** si la configuración pone otra zona, el panel la sigue, y el instante guardado no cambia

Criterio: A43-6, A43-7

### Requirement: Reportes de soporte en el panel

El panel DEBE (MUST) mostrar a la administración los reportes del formulario de Soporte de la app, en una lista del más
reciente al más antiguo que se filtra por estado, con la ficha de cada uno, y DEBE (MUST) dejarla marcarlos atendidos.
No DEBE (MUST NOT) dar de alta, editar ni borrar reportes, ni mostrarlos a otra cuenta.

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3` (Módulo A #16, "formulario de reporte"); A →
`NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3` (Separación por tipo de usuario); B → hallazgo M13 de la auditoría del
2026-12-07 (nadie veía los reportes guardados)

Implementación provisional, recomendación de Claude: el reporte le llega a la administración (perfil-usuario-E14). Cómo
se le responde a la persona y si además llega a un correo de EL CLIENTE sigue en DD-108, que sigue abierta.

#### Scenario: administracion-E40 — La lista de reportes y su filtro por estado

- **DADO** dos reportes sin atender, uno con pedido y otro de una cuenta sin plaza, y uno atendido
- **CUANDO** la administración abre "Reportes de soporte" en el panel
- **ENTONCES** ve los tres del más reciente al más antiguo, cada uno con cuándo llegó, la cuenta, el pedido, la plaza
  ("Sin plaza" si no tiene) y su estado
- **Y** el filtro "Sin atender" deja los dos primeros y "Atendido", el tercero
- **Y** el panel no ofrece dar de alta, editar ni borrar reportes, y ninguna cuenta que no es de administración los ve

Criterio: A43-6

#### Scenario: administracion-E41 — La ficha y "Marcar como atendido"

- **DADO** un reporte sin atender
- **CUANDO** la administración abre su ficha y lo marca como atendido, con su confirmación
- **ENTONCES** la ficha trae lo que escribió la persona completo, escapado, con sus renglones, y su correo y su teléfono
- **Y** el reporte queda atendido con la hora de ese momento, sin cambiar lo que escribió la persona
- **Y** "Marcar como atendido" ya no se ofrece en él, ni en la ficha ni en la lista
- **Y** a la persona no le llega ningún aviso

Criterio: A43-6
