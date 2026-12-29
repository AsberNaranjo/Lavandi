---
estado: vigente
grado: B
fuente: sesión con Arthur Naranjo del 2026-12-29
fecha: 2026-12-29
dueño: Arthur Naranjo
rama: feat/base-aspecto-nuevo
situacion: en-curso
toca: movil/, servidor/app/Lavanderias/, tokens.json, ADR-0013, openspec de base, bienvenida, registro, cercanas, perfil y estados
---
# El aspecto nuevo en cinco pantallas de la app

**Para qué.** Arthur aprobó la muestra y pidió aplicarla (C-362, [[acta-2026-12-29-mejora-visual]]). Es aspecto: no agrega
funciones ni cambia el alcance.

**Toca.** Las cinco pantallas (Bienvenida, Iniciar sesión, Inicio, Lavandería y Tu pedido), las piezas que comparten, los
tokens 0.4.0 ([[ADR-0013-adaptador-de-tokens]]) y la consulta de lavanderías cercanas, que ahora da la foto principal.

**Escenarios.** base-E14, base-E15, bienvenida-E09, registro-E41, cercanas-E29, cercanas-E30, perfil-lavanderia-E20 y
estados-E36; cambia estados-E33.

**La rama** sale de `feat/registro-de-lavanderia`, la del PR #16: se une después de él.

**Al terminar.** `situacion: terminada`, enlace al pull request y a lo que produjo.
