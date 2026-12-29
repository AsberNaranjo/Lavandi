---
estado: borrador
grado: mixto
fuente: NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #4 y #5 y sus exclusiones (A); NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #5 (A); C-31, C-260, C-261, C-306 a C-309 y C-315 (C); el código (B); las opciones y la recomendación son de Claude
fecha: 2026-12-19
dueño: Arthur Naranjo
---
# Cuánto ve el repartidor: el monto de cada entrega y su ingreso acumulado

Arthur pidió, el 2026-12-19, definir bien los puntos 4 y 5 del Módulo C (C-315). Esta nota junta lo que dice el
contrato, lo que ya está hecho y lo que falta, y propone cómo cerrarlo. **No decide nada:** el mecanismo lo aprueba
Arthur (C-143) y las cifras las fija EL CLIENTE (DD-019, vía Nadir).

## 1. Lo que dice el contrato (A)

| Punto | Texto | Cita |
|---|---|---|
| C04, historial de entregas | "Entregas completadas con fecha, monto y calificación recibida." | `NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #4` |
| C05, estadísticas básicas | "Entregas del día y de la semana, e ingreso total acumulado." | `NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #5` |
| Exclusión del Módulo C | "Cálculo automático de liquidaciones, propinas o dispersión de pagos a repartidores." | `NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, exclusiones del Módulo C` |
| D05, comisiones | "Porcentaje de comisión por socio o global." | `NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #5` |

Lectura de Claude: la app **muestra** una cifra por entrega y su suma. **No liquida:** no calcula cuánto se le debe pagar
en un periodo, no descuenta, no programa pagos ni los dispersa. El pago al repartidor ocurre fuera de la app.

## 2. Lo que ya está hecho (B)

- C04: el historial con fecha y calificación recibida (repartidor-E25 y E27; `openspec/changes/repartidor/tasks.md`,
  tareas 1.7, 2.6, 3.11 y 3.12). **Falta el monto** (repartidor-E26, tareas 3.9 y 3.10).
- C05: las entregas del día y de la semana (repartidor-E28; tareas 1.8 y 2.7). **Falta el ingreso total acumulado**
  (repartidor-E29).
- Un pedido tiene un solo repartidor para la recolección y la entrega (`pedidos.id_repartidores`). Así que "una
  entrega" es un pedido entregado.
- **Hallazgo:** el pedido tiene la columna `envio` (`servidor/database/migrations/2026_11_21_400000_crear_estados_y_pedidos.php:101`),
  pero ningún código la llena: hoy el usuario no paga envío. Está bloqueado por DD-019 (cuánto) y DD-025 (si es
  explícito, incluido o gratis desde cierto monto). No es parte de C04 ni de C05, pero afecta la opción A de abajo.

## 3. Lo que falta decidir

1. Qué cifra es "el monto" de una entrega.
2. Desde cuándo se suma el ingreso acumulado.
3. Qué ve el repartidor propio de una lavandería (C-306 a C-309), que cobra con su lavandería y no con la plataforma.

## 4. Opciones para el monto de cada entrega

| | Cómo se calcula | A favor | En contra |
|---|---|---|---|
| **A** | Lo que el usuario pagó de envío en ese pedido | Se entiende solo: "lo que pagó el cliente por traer y llevar" | Si el envío es gratis desde cierto monto (DD-025, C-261), el repartidor vería $0 en esa entrega. Depende de que DD-019 y DD-025 respondan |
| **B (recomendada)** | Una tarifa por entrega de la plaza, que fija la administración en la configuración, y que se guarda en el pedido al aceptarlo el repartidor | Es la mínima que cumple C04 y C05. No depende del precio al usuario. Cambiarla no toca el código ni los pedidos ya hechos. Está lejos de "calcular liquidaciones" | Si la plataforma retiene un porcentaje al repartidor, hace falta la opción C |
| **C** | La tarifa de B menos el porcentaje de comisión del repartidor, el suyo o el global (D05) | Usa la comisión "por socio" que el contrato ya pide. Sigue siendo una cifra por entrega | Solo si EL CLIENTE dice que la plataforma retiene algo al repartidor (DD-019). Sin esa respuesta, agrega una regla que nadie pidió |
| **D** | Por zona, distancia u hora pico (la idea de Arthur para el precio al usuario, C-261) | Más justa con la distancia | Es más que lo mínimo que pide el contrato (`CLAUDE.md` §2-bis, punto 4). Si se quiere, se agrega después sobre B, porque la cifra ya se guarda por pedido |

**Recomendación de Claude: B ahora, y C cuando DD-019 responda que hay retención.** B desbloquea repartidor-E26 y E29
con valores de prueba, como se hizo con la anticipación de la agenda (DD-099). La tarifa de producción la da EL
CLIENTE.

## 5. El ingreso total acumulado

Recomendación: la suma de los montos de todas sus entregas completadas, desde su alta, sin reiniciarse. Es lo que dice
"total acumulado". La pantalla lo acompaña de una línea: "Es informativo. El pago se hace fuera de la app." Así no se
confunde con una liquidación.

## 6. El repartidor propio de una lavandería

Recomendación: la misma cifra, con otra línea: "Tu pago lo acuerdas con tu lavandería." Quién se queda con el envío de
un pedido que lleva un repartidor propio es DD-013 y DD-019. La app no lo resuelve.

## 7. Qué se construye cuando Arthur apruebe el mecanismo

- Una clave de la configuración de la plaza con la tarifa por entrega, y una columna en `pedidos` que la guarda al
  aceptar el repartidor, con su fila en `vault/arquitectura/modelo-de-datos.md` antes de la migración (ADR-0016).
- repartidor-E26 y E29 reescritos con esa regla, pruebas primero, y las pantallas del historial y las estadísticas.
- administracion-E14 sigue bloqueada hasta que DD-019 diga si hay retención (opción C).

Tamaño: S en el servidor y S en la app (tareas 3.9 y 3.10).

## Preguntas abiertas

| Pregunta | Quién responde | Qué bloquea |
|---|---|---|
| ¿Se aprueba el mecanismo B, una tarifa por entrega de la plaza, guardada en el pedido? | Arthur (técnico) | repartidor-E26 y E29 |
| ¿Cuánto es la tarifa por entrega y la plataforma retiene algo al repartidor? | EL CLIENTE, vía Nadir (DD-019) | Los valores de producción; la opción C; administracion-E14 |
| ¿Cuánto paga el usuario de envío? | EL CLIENTE, vía Nadir (DD-019 y DD-025) | confirmacion-E03; el cobro del envío |

Enlaces: [[unit-economics]], [[acta-2026-12-19-asuetos-borrado-y-tableta]], [[deuda-de-decision]].
