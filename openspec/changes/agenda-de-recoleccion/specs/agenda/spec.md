## ADDED Requirements

### Requirement: Ventanas de una hora en la hora de la plaza

El servidor DEBE (MUST) ofrecer la recolección en ventanas de exactamente una hora, cada una con su fecha, su hora de
inicio y su hora de fin, guardadas como instante absoluto y presentadas en la zona horaria de la plaza de la
lavandería. La app DEBE (MUST) mostrarlas en un selector de fecha y hora.

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #7`; A → `NSV-2026-001-v8.pdf:4:Cláusula I`

#### Scenario: agenda-E01 — Cada ventana dura una hora

- **DADO** una lavandería de prueba con horario de 9:00 a 13:00 el jueves
- **CUANDO** la app pide las ventanas de ese jueves
- **ENTONCES** el servidor responde 9:00–10:00, 10:00–11:00, 11:00–12:00 y 12:00–13:00
- **Y** ninguna ventana dura más ni menos de una hora

Criterio: A43-6

#### Scenario: agenda-E02 — La hora es la local de la plaza

- **DADO** una plaza de prueba configurada con una zona horaria distinta de UTC
- **Y** una lavandería de esa plaza con horario de 9:00 a 10:00
- **CUANDO** la app pide las ventanas de ese día
- **ENTONCES** el servidor devuelve la ventana 9:00–10:00 en la hora de la plaza, con su desfase
- **Y** la guarda como el instante absoluto que corresponde a esa hora local

### Requirement: Ventanas dentro de la disponibilidad de la lavandería

El servidor DEBE (MUST) ofrecer solo ventanas completas que caben dentro del horario y de las ventanas de
disponibilidad de la lavandería elegida, partidas en tramos de una hora desde el inicio de cada periodo. Si ese día la
lavandería no tiene horario, la app DEBE (MUST) decirlo con un mensaje en lugar de una rejilla vacía.

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo B #1 y #6`

#### Scenario: agenda-E03 — Solo ventanas completas dentro del horario

- **DADO** una lavandería de prueba con horario de 9:00 a 13:30
- **CUANDO** la app pide las ventanas de ese día
- **ENTONCES** la última ventana que se ofrece es 12:00–13:00
- **Y** ninguna empieza antes de las 9:00 ni termina después de las 13:30

Criterio: A43-6

#### Scenario: agenda-E04 — Día sin servicio

- **DADO** una lavandería de prueba sin horario los domingos
- **CUANDO** el usuario elige un domingo en el selector
- **ENTONCES** el servidor no devuelve ninguna ventana
- **Y** la app muestra que ese día la lavandería no da servicio y deja pasar al día siguiente

Criterio: A43-6

#### Scenario: agenda-E05 — Ventana sin cupo

- **DADO** una ventana que ya tiene el número máximo de pedidos que admite la lavandería
- **CUANDO** la app muestra las ventanas de ese día
- **ENTONCES** esa ventana aparece tachada, visible y sin poder elegirse
- **Y** el servidor la rechaza si alguien la manda

SIN RESPUESTA — bloquea: agenda-E05 (DD-099, el resto de BR-17: si hay cupo por ventana, cuánto es y quién lo
fija). El contrato habla de "ventanas de disponibilidad" (`:17:A.3`, Módulo B #6), no de cupo.

#### Scenario: agenda-E06 — Pedido con la lavandería cerrada en ese momento

- **DADO** una lavandería de prueba que cierra de 20:00 a 8:00
- **Y** la 1:00 de la madrugada en la hora de la plaza
- **CUANDO** el usuario abre la agenda de esa lavandería
- **ENTONCES** puede elegir una ventana desde la siguiente apertura y seguir con su pedido

SIN RESPUESTA — bloquea: agenda-E06 (DD-078: la regla de los pedidos de noche viene de dos notas de voz y EL CLIENTE
no la ha confirmado por escrito). Se puede construir como dato de configuración de la plaza, sin elegir su valor.

#### Scenario: agenda-E07 — Día de asueto en que la lavandería no abre

- **DADO** un día de asueto en el que la lavandería tiene su horario de siempre y no decidió abrir
- **CUANDO** el usuario elige ese día en el selector
- **ENTONCES** la agenda no ofrece ninguna ventana ese día y dice que es día de asueto, con su nombre
- **Y** el servidor rechaza una ventana de ese día al crear el pedido

Regla del requisito "Días de asueto de cada lavandería" (C-310).

### Requirement: El usuario elige la ventana y el servidor la valida

La app DEBE (MUST) dejar que el usuario elija la fecha y una de las ventanas ofrecidas, y llevar esa elección hasta el
resumen del pedido. El servidor DEBE (MUST) rechazar cualquier ventana que no esté entre las que ofrece para esa
lavandería en ese momento.

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #7`; A → `NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.3`

#### Scenario: agenda-E08 — El usuario elige una ventana

- **DADO** el selector con ventanas disponibles para el jueves
- **CUANDO** el usuario toca la de 10:00–11:00 y continúa
- **ENTONCES** la ventana queda marcada como elegida, con una señal además del color
- **Y** la fecha y la ventana llegan al resumen del pedido

Criterio: A43-2

#### Scenario: agenda-E09 — El servidor rechaza una ventana que no ofreció

- **DADO** una lavandería de prueba con horario de 9:00 a 13:00
- **CUANDO** se valida una ventana de 14:00–15:00, una de media hora o una que ya terminó
- **ENTONCES** el servidor la rechaza con un error de validación que nombra el motivo
- **Y** esa ventana no se acepta para ningún pedido

Criterio: A43-2

#### Scenario: agenda-E10 — La app propone la primera ventana

- **DADO** el usuario que abre el selector
- **CUANDO** la app carga las ventanas
- **ENTONCES** la app deja propuesta la primera ventana disponible, que el usuario puede cambiar

SIN RESPUESTA — bloquea: agenda-E10 (DD-078, pregunta 3: si el usuario elige la ventana o la app le propone la
primera). Que el usuario no pueda elegir contradiría el "selector" del contrato (`:16:A.3 #7`).

### Requirement: Solo ventanas futuras, con anticipación y horizonte de configuración

El servidor DEBE (MUST) ofrecer solo ventanas que empiezan después del momento de la consulta más la anticipación
mínima, y hasta el número de días hacia adelante. Los dos valores DEBEN (MUST) leerse de la configuración de la plaza;
ninguno se escribe en el código.

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #7`; A → `NSV-2026-001-v8.pdf:4:Cláusula I`

#### Scenario: agenda-E11 — Una ventana que ya empezó no se ofrece

- **DADO** las 10:20 del jueves en la hora de la plaza y una anticipación de prueba de cero
- **CUANDO** la app pide las ventanas del jueves
- **ENTONCES** la primera que se ofrece es 11:00–12:00

Criterio: A43-2

#### Scenario: agenda-E12 — Anticipación y horizonte salen de la configuración

- **DADO** una plaza configurada, para la prueba, con anticipación de 2 horas y 3 días hacia adelante
- **CUANDO** la app pide las ventanas
- **ENTONCES** no se ofrece ninguna ventana que empiece antes de 2 horas desde ahora ni después del tercer día
- **Y** al cambiar la configuración cambia la respuesta, sin desplegar código ni correr migraciones

SIN RESPUESTA — bloquea: solo el valor de producción de la anticipación y del horizonte (DD-099, el resto de
BR-17). El mecanismo se construye y se prueba con valores de prueba.

### Requirement: Días de asueto de cada lavandería

Un día de asueto, cada lavandería DEBE (MUST) aparecer cerrada por omisión, y la agenda DEBE (MUST) decir que es día de
asueto. Cada lavandería DEBE (MUST) poder decidir con anticipación abrir un día de asueto, y ese día la agenda DEBE
(MUST) ofrecer sus ventanas de siempre. Cada plaza DEBE (MUST) decir en su configuración qué calendario de asuetos usa:
el de un país, que se calcula para cualquier año sin capturarlo a mano, y los días que la plaza agregue, como la jornada
electoral. Solo entran los días de descanso obligatorio por ley.

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #7` ("Selector de fecha y hora, con ventanas de 1
hora"); A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo B #6` ("Edición de información de la lavandería y
ventanas de disponibilidad"); C → C-310; E → Ley Federal del Trabajo, artículo 74 (DD-155)

#### Scenario: agenda-E13 — Los días de asueto de México

- **DADO** cualquier año y una plaza con el calendario de México
- **CUANDO** el servidor calcula sus días de asueto
- **ENTONCES** son los días de descanso obligatorio de las fracciones I a VIII del artículo 74 de la Ley Federal del
  Trabajo: 1 de enero, primer lunes de febrero, tercer lunes de marzo, 1 de mayo, 16 de septiembre, tercer lunes de
  noviembre, 1 de octubre de cada seis años desde 2024 y 25 de diciembre, cada uno con su nombre
- **Y** en 2027 son el 1 de enero, el 1 de febrero, el 15 de marzo, el 1 de mayo, el 16 de septiembre, el 15 de
  noviembre y el 25 de diciembre; en 2030 se agrega el 1 de octubre

Lectura provisional de DD-155, recomendación de Claude: la fracción IX, la jornada electoral, no entra porque cambia con
cada elección. La DD sigue abierta.

#### Scenario: agenda-E14 — La lavandería ve sus próximos días de asueto

- **DADO** una lavandería de la cuenta, sin ningún día de asueto abierto
- **CUANDO** pide sus días de asueto
- **ENTONCES** recibe los de hoy en adelante, por un año, cada uno con su fecha, su nombre y que no abre

#### Scenario: agenda-E15 — La lavandería decide abrir un día de asueto

- **DADO** un día de asueto futuro y una lavandería con horario ese día de la semana
- **CUANDO** la lavandería decide abrir ese día
- **ENTONCES** la agenda de ese día ofrece sus ventanas de siempre, y su lista de asuetos dice que abre
- **Y** las demás lavanderías siguen cerradas ese día

#### Scenario: agenda-E16 — La lavandería vuelve a cerrar un día de asueto

- **DADO** una lavandería que había decidido abrir un día de asueto
- **CUANDO** decide no abrir y no tiene pedidos activos con su recolección ese día
- **ENTONCES** la agenda de ese día vuelve a decir que es día de asueto
- **Y** si tiene pedidos activos con su recolección ese día, el servidor no la cierra y dice cuántos son

#### Scenario: agenda-E21 — Los días de asueto en tableta y en celular

- **DADO** una lavandería en una pantalla de 800 dp de ancho
- **CUANDO** abre sus días de asueto
- **ENTONCES** la lista va en una columna centrada de 640 dp como máximo
- **Y** en una pantalla de 390 dp ocupa todo el ancho

Cita: C → C-314 y C-318 (decisiones 3 y 6 del acta del 2026-12-19): legible en tableta Android y adaptado al celular, sin declarar iPad mientras DD-157 siga abierta

#### Scenario: agenda-E17 — Solo sus lavanderías, solo días de asueto y no pasados

- **DADO** una cuenta de socio lavandería
- **CUANDO** intenta abrir un día que no es de asueto, un día de asueto que ya pasó o un día de una lavandería que no es
  suya
- **ENTONCES** el servidor lo rechaza: los dos primeros con su mensaje y el tercero como si la lavandería no existiera

#### Scenario: agenda-E18 — La plaza agrega un día, como la jornada electoral

- **DADO** una plaza con el calendario de México que agrega el 6 de junio de 2027 como "Jornada electoral"
- **CUANDO** el usuario pide las ventanas de ese día, o la lavandería sus días de asueto
- **ENTONCES** ese día es de asueto con ese nombre, como los de la ley, y la lavandería puede decidir abrirlo
- **Y** en otra plaza que no lo agrega, ese día es normal

La jornada electoral es día de descanso obligatorio (fracción IX del artículo 74 de la Ley Federal del Trabajo), pero
su fecha la fijan las leyes electorales, federal y de cada estado, así que no se calcula: la agrega cada plaza.

#### Scenario: agenda-E19 — Una plaza sin calendario no tiene asuetos

- **DADO** una plaza sin calendario de asuetos en su configuración
- **CUANDO** el usuario pide las ventanas del 25 de diciembre
- **ENTONCES** la agenda ofrece las ventanas de siempre y no dice que sea asueto

#### Scenario: agenda-E20 — El calendario de la plaza se valida al guardarlo

- **DADO** la configuración de una plaza
- **CUANDO** se guarda un calendario con un país que no existe, o un día agregado sin fecha válida o sin nombre
- **ENTONCES** no se guarda y dice qué está mal
