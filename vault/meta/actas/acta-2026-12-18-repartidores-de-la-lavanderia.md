---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-18
fecha: 2026-12-18
dueño: Arthur Naranjo
---
# Acta — 2026-12-18 — Los repartidores de la lavandería y los independientes

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Antes de numerar se revisó el mayor C-NN y el mayor DD en todas las ramas locales, de `origin` y de `upstream`: eran
C-305 (`acta-2026-12-17-fotos-de-la-entrega.md`, rama `feat/repartidor-fotos-de-entrega`, sin unir) y DD-151 (rama
`cliente/reunion-2026-12-03` de Nadir, sin unir).

## Declaraciones (grado C)

- C-306 (Arthur Naranjo). Después de ver cómo asigna la lavandería: "a lo que voy es que debemos tener una forma de
  distinguir a los de lavandería de los independientes, porque los independientes se dan de alta ellos; los de
  lavandería, ellos deberían de darlos de alta, o algo con lo que podamos vincularlos". Y luego: "en teoría la
  lavandería debería proporcionarles usuarios". Se lee así: hay dos clases de repartidor, los de una lavandería y los
  independientes; los independientes se registran solos en la app, y a los de una lavandería la lavandería debería
  crearles su cuenta, o al menos debe haber algo que los ligue a ella.

## Decisiones tomadas en la sesión
| # | Decisión | Opciones consideradas | Quién decide | ADR / nota resultante |
|---|---|---|---|---|

Ninguna. Lo que ya existe: la liga del repartidor con su lavandería (`repartidores.id_lavanderias`, migración
`servidor/database/migrations/2026_12_15_100000_asignar_pedidos_a_repartidores.php`), que la administración pone con la
acción "Lavandería" del panel; sin lavandería, el repartidor es independiente y solo la administración le asigna pedidos
(repartidor-E13 y E41; C-260). Que la lavandería cree las cuentas de sus repartidores **está fuera del contrato**: "El
alta, validación y autorización del repartidor corresponden a EL CLIENTE" (`NSV-2026-001-v8.pdf:18:ANEXO A, Sección
A.3`, Módulo C #1), la gestión de repartidores es de la administración (`NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3`,
Módulo D #2) y las seis funciones de la lavandería (Módulo B) no incluyen repartidores. Queda como posible Orden de
Cambio en DD-152.

## Preguntas abiertas que salieron de la sesión
| # | Pregunta | Bloquea | Fila en `deuda-de-decision.md` |
|---|---|---|---|
| 1 | ¿La lavandería crea las cuentas de sus repartidores? | Que la lavandería lo haga desde su módulo; mientras, la administración los liga desde el panel | [[DD-152]] |

## Datos grado E que Nadir confirmó (suben a C)
| Dato | Fuente original (E) | Confirmación |
|---|---|---|
