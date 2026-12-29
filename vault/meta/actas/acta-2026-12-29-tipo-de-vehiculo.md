---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-29
fecha: 2026-12-29
dueño: Arthur Naranjo
---
# Acta — 2026-12-29 — El tipo de vehículo de una lista y la Orden de Cambio de la hora

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Antes de numerar se revisó el mayor C-NN en todas las ramas: era C-363 ([[acta-2026-12-29-mejora-visual]], del mismo día).

## Declaraciones (grado C)

- C-364 (Arthur Naranjo). Al dar de alta a un repartidor desde su lavandería de prueba: "tipo de vehículo debe ser un select;
  debemos tener ese catálogo para que diga moto, bicicleta, automóvil, etc., porfa, al dar de alta a los repartidores; bici
  es broma, pero era el ejemplo".
- C-365 (Arthur Naranjo). Sobre la Orden de Cambio de la hora en que estará lista la ropa: "génerame la orden de cambio bien,
  para tenerla de respaldo; igual ya se la mandé a Nadir, y la orden sería con fecha de ayer".
- C-366 (Arthur Naranjo). Sobre el número de esa Orden de Cambio: "es la 2, porque ya mandó Nadir una".

## Decisiones

| # | Decisión | Opciones | Quién | Qué cambia |
|---|---|---|---|---|
| 1 | El tipo de vehículo se elige de una lista. Revoca, solo en ese punto, la decisión 53 de C-245 (texto libre), que se tomó por delegación de Arthur | Seguir con texto libre | Arthur (C-364) | `openspec/changes/repartidor/` (lectura 3 y repartidor-E58) |
| 2 | La lista: Motocicleta, Automóvil y Camioneta. Moto y automóvil los dijo Arthur; Camioneta es propuesta de Claude para el "etc."; bicicleta queda fuera porque dijo que era broma | Otros tipos | Claude (D), por confirmar con Arthur | La misma |

El dato está en el contrato: "Nombre, teléfono, correo, foto de perfil y tipo de vehículo"
(`NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3`, Módulo C #1). Elegirlo de una lista no agranda el alcance.

## La Orden de Cambio

Con C-365, [[2026-12-28-oc-borrador-hora-en-que-estara-lista-la-ropa]] lleva fecha del 28 de diciembre de 2026, el día en que se
redactó, y el número 2 (C-366). El plazo y el precio van como espacios para llenar: los deciden Arthur y Nadir ([[DD-161]]).
La primera, la que mandó Nadir, no está en el repositorio con su número: falta que Nadir diga cuál es y la archive. Sigue sin
firmar y sin constancia de que se haya enviado a EL CLIENTE. Mientras no se firme, no se construye
(`NSV-2026-001-v8.pdf:8:Cláusula IV`). El Word y el PDF se le dieron a Arthur; no se versionan.
