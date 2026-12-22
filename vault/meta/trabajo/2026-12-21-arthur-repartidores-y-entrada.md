---
estado: vigente
grado: B
fuente: sesión de Arthur Naranjo del 2026-12-21; acta-2026-12-21-repartidores-y-entrada.md (C-320 y C-321)
fecha: 2026-12-21
dueño: Arthur Naranjo
rama: feat/lavanderia-sus-repartidores
situacion: en-curso
toca: openspec/changes/repartidor/, openspec/changes/registro-e-inicio-de-sesion/, servidor/app/Repartidores/, servidor/app/Http/Controllers/Api/RepartidoresDeLaLavanderiaController.php, movil/app/lavanderia/, movil/src/repartidores-lavanderia/, movil/src/piezas/
---
# Los repartidores de la lavandería, el ojo de la contraseña y el reintento

**Para qué.** Lo que Arthur pidió mientras probaba la app en su celular ([[acta-2026-12-21-repartidores-y-entrada]]).
La rama sale de `feat/asuetos-borrado-y-tableta` ([[2026-12-19-arthur-asuetos-y-borrado]]).

| Qué | Cómo quedó |
|---|---|
| La lavandería y sus repartidores (C-320) | "Mis repartidores", desde sus pedidos: los ve con su estado y registra a uno, que queda pendiente del alta (repartidor-E50 a E52). Fuera del contrato: [[DD-159]] |
| Asignar un pedido | Ya existía: "Asignar repartidor" en cada pedido aceptado (repartidor-E38 a E42) |
| El ojo de la contraseña (C-321) | En todos los campos de contraseña de la app (registro-E37) |
| Reintentar la conexión (C-321) | "Intentar de nuevo" en las pantallas que no lo tenían (registro-E38) |

**Falta.** Que la lavandería dé de baja o desligue a un repartidor sigue siendo de la administración: no se pidió.

**Comprobado hasta ahora.** Pasan las pruebas nuevas: 5 del servidor y 15 de la app, más tipos y estilo de la app. Las
suites completas estaban corriendo al escribir esto; el código se guarda cuando terminen, y después se arma la APK.
