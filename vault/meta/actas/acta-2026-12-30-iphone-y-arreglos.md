---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-30
fecha: 2026-12-30
dueño: Arthur Naranjo
---
# Acta — 2026-12-30 — La prueba de Nadir en iPhone y tres arreglos

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Antes de numerar se revisó el mayor C-NN en todas las ramas: era C-372, en `feat/pedidos-lavanderia-hora-lista`.

## Declaraciones (grado C)

- C-373 (Arthur Naranjo). "iPhone la hizo Nadir y corre bien con Expo Go."
- C-374 (Arthur Naranjo). Sobre los tres arreglos que propuso Claude (la búsqueda de lavanderías que se queda esperando, el
  texto de la landing que nombra a Conekta y dos casos raros de la dirección): "sí, arregla lo de la landing, y lo de la 1
  también; ok, si detectaste ese error, corrige lo de la 3".

## Decisiones

| # | Decisión | Opciones | Quién | Qué cambia |
|---|---|---|---|---|
| 1 | Se hacen los tres arreglos | Dejarlos para después | Arthur (C-374) | cercanas-E31, direcciones-E19 y E28, landing-E11 |
| 2 | La app espera la ubicación 8 segundos con cada una de las dos precisiones, 16 en total | Otro plazo | Claude (D), por confirmar con Arthur | `movil/src/cercanas/ubicacion.ts` |
| 3 | La landing no nombra a ninguna pasarela, como la pantalla de pago de la app | Poner Stripe | Claude (D), por confirmar con Arthur | `servidor/config/landing.php` |

## Lo que la prueba en iPhone no cubre

Lectura de Claude, no de Arthur: Expo Go no es la app compilada para iPhone. Lo que pide el A.4.3, que los avisos lleguen en
iPhone y que la app se entregue para la App Store, sigue esperando la cuenta de Apple (DD-069, DD-017 y DD-084). Tampoco consta
qué pantallas recorrió Nadir ni con qué modelo de iPhone.
