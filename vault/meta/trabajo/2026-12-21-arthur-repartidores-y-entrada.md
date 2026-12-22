---
estado: vigente
grado: B
fuente: sesión de Arthur Naranjo del 2026-12-21; acta-2026-12-21-repartidores-y-entrada.md (C-320 a C-324)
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
| Las confirmaciones (C-322) | Un diálogo de la app en lugar del de Android, en todos los módulos (estados-E35) |
| Más amigable (C-323) | Íconos y tarjetas en los módulos de la lavandería y del repartidor; ADR-0013, adenda del 2026-12-21 |
| De quién es cada repartidor (C-324) | "Tus repartidores" y "De tu lavandería" al asignar; "Independiente" en la administración (repartidor-E53) |

**Falta.** Los íconos en el módulo del usuario y en la administración, según lo que Arthur opine de estos. Que la lavandería dé de baja o desligue a un repartidor sigue siendo de la administración: no se pidió.

**En curso (C-322 a C-324).** El código está escrito y sin commit; la suite completa de la app está corriendo. En las pruebas
afectadas fallaron 6 de 526, ya corregidas y por confirmar.

**Comprobado (C-320 y C-321).** Las suites completas del servidor y de la app corrieron. En la app fallaron 2 pruebas de 3,023: pedían que
no hubiera botón para ver la contraseña. Se actualizaron por C-321 y su archivo pasa (33 de 33). En el servidor falló 1 de 2,097:
el barrido contra fugas topó con el límite de intentos del registro nuevo, sin fuga de datos. El límite pasó a contar por
cuenta; después corrieron solo esas pruebas y las de autorización (48 de 48), no la suite completa. Falta la APK y ver las
pantallas nuevas en un teléfono.
