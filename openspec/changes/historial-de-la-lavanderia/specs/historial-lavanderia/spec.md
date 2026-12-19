## ADDED Requirements

### Requirement: Historial de pedidos completados de la lavandería
La app DEBE (MUST) mostrar a la lavandería sus pedidos completados, con fecha, monto y calificación recibida. La API DEBE (MUST) entregarle solo sus propios pedidos, de su plaza.

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3` (Módulo B #4) y `NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3` (Separación por tipo de usuario)

#### Scenario: historial-lavanderia-E01 — La lavandería ve sus pedidos completados
- **DADO** una lavandería con dos pedidos Entregados y uno en proceso
- **CUANDO** abre su historial de pedidos
- **ENTONCES** ve los dos pedidos Entregados, cada uno con su folio y la fecha en que se entregó
- **Y** no ve el que sigue en proceso

Criterio: A43-6

#### Scenario: historial-lavanderia-E02 — No ve pedidos de otra lavandería ni de otra plaza
- **DADO** un pedido Entregado de otra lavandería de la misma plaza y uno de una lavandería de otra plaza
- **CUANDO** la lavandería pide su historial, o pide cualquiera de esos pedidos por su identificador
- **ENTONCES** ninguno aparece en su historial
- **Y** la API rechaza entregarle cualquiera de ellos

Criterio: SEG-3

#### Scenario: historial-lavanderia-E03 — El monto de cada pedido
- **DADO** un pedido Entregado de la lavandería
- **CUANDO** abre su historial
- **ENTONCES** ve el monto que fije la respuesta pendiente, bruto o neto de comisión, sobre el precio estimado o el final

Implementación provisional del 2026-12-16, recomendación de Claude; DD-020 y DD-013 siguen abiertas (`design.md`, "El
monto y el ingreso"): cada pedido trae lo cobrado del lavado sin el envío, el porcentaje congelado al pagarse, la
comisión y lo que le queda a la lavandería; la app muestra lo cobrado y, debajo, la comisión y lo que le queda. Tests:
`servidor/tests/Feature/HistorialLavanderia/HistorialTest.php` y `movil/__tests__/historial-lavanderia/historial.test.tsx`.

#### Scenario: historial-lavanderia-E04 — La calificación que recibió
- **DADO** un pedido Entregado y calificado por el usuario
- **CUANDO** la lavandería abre su historial
- **ENTONCES** ve la calificación que le dio el usuario a ella por ese pedido, con sus estrellas y el comentario si lo
  dejó, sin quién la dio; la del repartidor del mismo pedido no es suya
- **Y** el pedido sin calificar dice "Sin calificar"

Desbloqueado el 2026-12-07: DD-052 se respondió con C-200 (el usuario califica a la lavandería y al repartidor), y se
construye con el hallazgo M12 de la auditoría (C-263).

### Requirement: Estadísticas básicas de la lavandería
La app DEBE (MUST) mostrar a la lavandería sus pedidos del día y de la semana, su ingreso total y su calificación promedio, contando solo sus propios pedidos.

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3` (Módulo B #5) y `NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3` (Separación por tipo de usuario)

#### Scenario: historial-lavanderia-E05 — Pedidos del día y de la semana
- **DADO** una lavandería con 2 pedidos entregados hoy, 3 en días anteriores de la semana en curso y 1 de la semana pasada
- **CUANDO** abre sus estadísticas
- **ENTONCES** ve 2 pedidos del día y 5 de la semana

Criterio: A43-6

#### Scenario: historial-lavanderia-E06 — Solo cuenta sus propios pedidos
- **DADO** otra lavandería con pedidos entregados hoy
- **CUANDO** la primera abre sus estadísticas
- **ENTONCES** sus conteos no incluyen ningún pedido de la otra lavandería

Criterio: SEG-3

#### Scenario: historial-lavanderia-E07 — El ingreso total
- **DADO** una lavandería con pedidos entregados
- **CUANDO** abre sus estadísticas
- **ENTONCES** ve el ingreso total que fije la respuesta pendiente, bruto o neto de comisión, y del periodo que fije esa misma respuesta

Implementación provisional del 2026-12-16, recomendación de Claude; DD-020 y DD-013 siguen abiertas (`design.md`, "El
monto y el ingreso"): el ingreso total es el de todos sus pedidos entregados, sin periodo, en tres cifras: lo cobrado
(bruto), la comisión de la plataforma y lo que le queda (neto). Tests:
`servidor/tests/Feature/HistorialLavanderia/EstadisticasTest.php` y `movil/__tests__/historial-lavanderia/estadisticas.test.tsx`.

#### Scenario: historial-lavanderia-E08 — La calificación promedio
- **DADO** una lavandería con pedidos calificados
- **CUANDO** abre sus estadísticas
- **ENTONCES** ve el promedio de sus calificaciones, de 1 a 5 con dos decimales, como el de su perfil; sin ninguna, "Sin
  calificaciones"

Desbloqueado el 2026-12-07 con C-200 y el hallazgo M12 de la auditoría (C-263).

### Requirement: El historial y las estadísticas se leen bien en tableta y en celular

En una pantalla de 600 dp de ancho o más, la de una tableta, la app DEBE (MUST) poner los pedidos del historial en dos
columnas y las estadísticas en una columna centrada de 640 dp como máximo. En una pantalla más angosta, la de un
celular, DEBEN (MUST) ir en una columna, como antes. Solo cambia la presentación.

Cita: A → `NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3` (Módulo B #4 y #5) · C → C-314 y C-318 (decisiones 3 y 6 del acta del 2026-12-19): legible en tableta Android y adaptado al celular, sin declarar iPad mientras DD-157 siga abierta

#### Scenario: historial-lavanderia-E09 — El historial y las estadísticas en tableta y en celular

- **DADO** una lavandería con dos pedidos entregados, en una pantalla de 800 dp de ancho
- **CUANDO** abre su historial y sus estadísticas
- **ENTONCES** los pedidos van en dos columnas y las estadísticas en una columna centrada de 640 dp como máximo
- **Y** en una pantalla de 390 dp van en una columna, como antes

Criterio: A43-6
