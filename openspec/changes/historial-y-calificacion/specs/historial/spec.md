## ADDED Requirements

### Requirement: Lista de pedidos del usuario
La app DEBE (MUST) mostrar al usuario la lista de sus pedidos, cada uno con su folio, su fecha, su lavandería y su estado, y la API DEBE (MUST) entregarle solo los pedidos que él hizo. Un pedido que espera su pago aparece sin folio, "Por pagar", para pagarlo desde la lista (pago-E31, C-296).

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3` (Módulo A #11, #12 y #13) y `NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3` (Separación por tipo de usuario)

#### Scenario: historial-E01 — El usuario ve la lista de sus pedidos
- **DADO** un usuario con tres pedidos: uno en proceso y dos entregados
- **CUANDO** abre su historial de pedidos
- **ENTONCES** ve los tres pedidos
- **Y** cada uno muestra su folio, su fecha, su lavandería y su estado

Criterio: A43-6

#### Scenario: historial-E02 — No aparecen pedidos de otro usuario
- **DADO** dos usuarios, cada uno con sus propios pedidos
- **CUANDO** el primero pide su historial a la API
- **ENTONCES** la respuesta solo trae los pedidos del primero
- **Y** ningún pedido del segundo usuario aparece en ella

Criterio: SEG-3

### Requirement: Filtro por fecha del historial
La app DEBE (MUST) dejar al usuario filtrar su historial por un rango de fechas. La fecha que se filtra DEBE (MUST) ser la fecha del pedido que muestra su resumen.

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3` (Módulo A #13, "filtro por fecha") y `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` (Módulo A #9, "fecha")

#### Scenario: historial-E03 — El filtro deja solo los pedidos del rango
- **DADO** un usuario con pedidos del 3, del 10 y del 20 de marzo
- **CUANDO** filtra su historial del 10 al 20 de marzo
- **ENTONCES** ve los pedidos del 10 y del 20 de marzo
- **Y** no ve el del 3 de marzo

#### Scenario: historial-E04 — Un rango sin pedidos
- **DADO** un usuario sin pedidos en abril
- **CUANDO** filtra su historial del 1 al 30 de abril
- **ENTONCES** la lista queda vacía
- **Y** la app le dice que no hay pedidos en esas fechas

### Requirement: Repetir un pedido desde el historial
La app DEBE (MUST) ofrecer en el historial la opción de repetir un pedido.

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3` (Módulo A #13, "opción de repetir pedido")

#### Scenario: historial-E05 — El usuario repite un pedido entregado
- **DADO** un pedido del usuario en estado Entregado
- **CUANDO** el usuario elige repetirlo
- **ENTONCES** la app abre un pedido nuevo con los datos del pedido original que fije la respuesta pendiente
- **Y** el pedido nuevo sigue el recorrido del Módulo A hasta el pago

SIN RESPUESTA — bloquea: historial-E05 (BR-25: qué se repite exactamente —lavandería, servicios, dirección— y desde qué estados; DD-107)

### Requirement: Calificación del servicio de 1 a 5 estrellas
La app DEBE (MUST) dejar al usuario calificar el servicio de su pedido con 1 a 5 estrellas y un comentario opcional. La API DEBE (MUST) rechazar cualquier otro valor y cualquier pedido que no sea del usuario.

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3` (Módulo A #14) y `NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3` (Separación por tipo de usuario)

#### Scenario: historial-E06 — Califica sin comentario
- **DADO** un pedido del usuario en estado Entregado y sin calificar
- **CUANDO** lo califica con 4 estrellas y sin comentario
- **ENTONCES** la calificación queda guardada con 4 estrellas y sin comentario
- **Y** el historial muestra que ese pedido ya está calificado

Criterio: A43-6

#### Scenario: historial-E07 — Califica con comentario
- **DADO** un pedido del usuario en estado Entregado y sin calificar
- **CUANDO** lo califica con 5 estrellas y escribe un comentario
- **ENTONCES** la calificación queda guardada con 5 estrellas y con el comentario tal como lo escribió

#### Scenario: historial-E08 — Una calificación fuera de la escala se rechaza
- **DADO** un pedido del usuario en estado Entregado y sin calificar
- **CUANDO** se envía una calificación con 0 estrellas, con 6 o sin estrellas
- **ENTONCES** la API la rechaza
- **Y** no se guarda ninguna calificación para ese pedido

#### Scenario: historial-E09 — No se califica el pedido de otro usuario
- **DADO** un pedido Entregado que pertenece a otro usuario
- **CUANDO** el usuario intenta calificarlo
- **ENTONCES** la API lo rechaza
- **Y** no se guarda ninguna calificación

Criterio: SEG-3

#### Scenario: historial-E10 — Cuándo y hasta cuándo se califica
- **DADO** un pedido del usuario que todavía no está Entregado, o uno que ya calificó
- **CUANDO** intenta calificarlo
- **ENTONCES** se aplica la regla que fije la respuesta pendiente

SIN RESPUESTA — bloquea: historial-E10 (BR-25: desde qué estado y hasta cuándo se puede calificar, y si una calificación enviada se puede cambiar; DD-107)

### Requirement: La calificación llega a quien la recibe
La calificación DEBE (MUST) quedar ligada al pedido de modo que la lavandería y el repartidor de ese pedido puedan mostrarla como "calificación recibida". El usuario DEBE (MUST) poder calificar a los dos, cada uno aparte: el servicio, que es la calificación de la lavandería, y el repartidor que le entregó el pedido.

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3` (Módulo A #14 y Módulo B #4) y `NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3` (Módulo C #4); C → C-200 (`vault/meta/actas/acta-2026-11-20-decisiones-de-maquetas.md`), que responde DD-052: "Dos como P1", la lavandería y el repartidor

#### Scenario: historial-E11 — A quién califica el usuario
- **DADO** un pedido Entregado que atendieron una lavandería y un repartidor, y que entregó ese repartidor
- **CUANDO** el usuario abre su calificación
- **ENTONCES** la pantalla pide dos calificaciones, la del servicio y la de quien recogió y entregó su ropa, cada una opcional y con al menos una
- **Y** cada una llega a quien la recibe: la del servicio a la lavandería y la otra al repartidor; calificar una no califica la otra

Desbloqueado el 2026-12-15 con C-200. Falta asentar DD-052 con EL CLIENTE (`vault/meta/deuda-de-decision.md`).

### Requirement: Cada calificación es de la lavandería o del repartidor del pedido
Cada calificación DEBE (MUST) quedar ligada a su pedido y a exactamente uno de los dos que lo atendieron: la lavandería o el repartidor de ese pedido. La base DEBE (MUST) rechazar una calificación con los dos o con ninguno, y un pedido DEBE (MUST) tener a lo más una calificación por cada calificado. La calificación del servicio del Módulo A #14 se guarda como calificación de la lavandería del pedido; la del repartidor, como calificación del repartidor que lo entregó (C-200).

Cita: A → `NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3` (Módulo A #5, calificación y reseñas de la lavandería), `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3` (Módulo A #14 y Módulo B #4) y `NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3` (Módulo C #4); D → ADR-0016 (tabla `calificaciones`)

#### Scenario: historial-E12 — La calificación del servicio queda con la lavandería del pedido
- **DADO** un pedido Entregado del usuario, atendido por la lavandería L
- **CUANDO** el usuario lo califica con 4 estrellas
- **ENTONCES** la calificación queda guardada con el pedido y con la lavandería L
- **Y** no queda ligada a ningún repartidor

Criterio: A43-6

#### Scenario: historial-E13 — La base rechaza una calificación con los dos calificados o con ninguno
- **DADO** un pedido Entregado con su lavandería y su repartidor
- **CUANDO** se intenta guardar una calificación ligada a los dos a la vez, una sin ninguno, o una segunda calificación de la misma lavandería para el mismo pedido
- **ENTONCES** la base de datos rechaza la fila, aunque el código no lo haya validado

#### Scenario: historial-E14 — El usuario califica también al repartidor
- **DADO** un pedido Entregado que entregó su repartidor
- **CUANDO** el usuario califica al repartidor con 1 a 5 estrellas y un comentario opcional
- **ENTONCES** la calificación queda como otra fila, con el pedido, su plaza, la cuenta del usuario y el repartidor, sin lavandería
- **Y** el repartidor la ve en su historial como calificación recibida (Módulo C #4), sin quién la dio

Criterio: A43-6

Desbloqueado el 2026-12-15 con C-200.

#### Scenario: historial-E15 — Al repartidor se le califica una sola vez por pedido
- **DADO** un pedido cuyo repartidor ya calificó el usuario
- **CUANDO** intenta calificarlo otra vez, con las mismas estrellas o con otras
- **ENTONCES** la API lo rechaza y no se guarda nada
- **Y** la primera calificación queda como estaba, y la base rechaza una segunda fila del mismo repartidor para el mismo pedido

Es la lectura provisional de BR-25 de la del servicio (design.md, decisión 6): si una calificación se cambia lo fija DD-107.

#### Scenario: historial-E16 — Sin repartidor que lo entregara, no se ofrece
- **DADO** un pedido que todavía no está Entregado, o uno Entregado sin repartidor, o cuyo paso a Entregado no marcó su repartidor
- **CUANDO** el usuario ve su historial o intenta calificar al repartidor
- **ENTONCES** la app no le ofrece calificar al repartidor de ese pedido
- **Y** la API lo rechaza sin guardar nada; la calificación del servicio sigue igual

#### Scenario: historial-E17 — Solo el dueño del pedido califica a su repartidor
- **DADO** un pedido Entregado de otro usuario, o una cuenta que no es de usuario, como la de la lavandería del pedido o la del propio repartidor
- **CUANDO** intenta calificar al repartidor de ese pedido
- **ENTONCES** la API lo rechaza: el pedido ajeno responde igual que uno que no existe, y la otra cuenta no tiene acceso
- **Y** no se guarda ninguna calificación

Criterio: SEG-3

#### Scenario: historial-E18 — La calificación del repartidor no cuenta para la lavandería
- **DADO** un pedido en que el usuario calificó el servicio con 5 estrellas y al repartidor con 1
- **CUANDO** la lavandería ve su perfil, sus estadísticas y su historial
- **ENTONCES** su promedio, su número de calificaciones, sus reseñas y la calificación del pedido cuentan solo la del servicio
- **Y** el promedio del repartidor cuenta solo las suyas: lo ve él en sus estadísticas y la administración en su ficha y en el panel
