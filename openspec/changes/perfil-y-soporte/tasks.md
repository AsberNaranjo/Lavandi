Cada tarea va en rojo, verde y refactor: primero el test con el identificador del escenario en su nombre, que falla;
luego el código mínimo que lo pone en verde; al final, la limpieza con el test en verde. Tamaños de S-006, banda media:
S = 2 h, M = 5 h, L = 12 h.

## 0. Tablas y migración (`servidor/`)

- [x] 0.1 Migración de `reportes_soporte`, con `created_at` y `updated_at` en `timestamptz`, y su modelo de Eloquent `ReporteSoporte`, sobre `App\Models\Modelo`, con su `$table` y su `$primaryKey` declarados, que sostiene perfil-usuario-E11 a perfil-usuario-E13 (depende de la pregunta abierta de `design.md` sobre la plaza de un reporte sin pedido) — test: `servidor/tests/Feature/PerfilUsuario/MigracionTest.php` y la prueba de esquema de `modelo-de-datos` (modelo-E01 a modelo-E17) — tamaño S

## 1. Servidor (`servidor/`)

- [x] 1.1 perfil-usuario-E01, perfil-usuario-E02 y perfil-usuario-E06: API del perfil para leer y cambiar el nombre, sin guardar ni devolver números de tarjeta — test: `servidor/tests/Feature/PerfilUsuario/PerfilTest.php` — tamaño S
- [x] 1.2 perfil-usuario-E03 y perfil-usuario-E04: subida de la foto al bucket privado, URL firmada y rechazo de archivos inválidos o más grandes que el máximo configurado — test: `servidor/tests/Feature/PerfilUsuario/FotoDePerfilTest.php` — tamaño S. El contrato está en `design.md`, "La foto de perfil"; quitar la foto no tiene escenario (Open Questions)
- [x] 1.3 perfil-usuario-E09 y perfil-usuario-E10: el número de soporte como dato de configuración que lee la app, vacío si no existe (depende de la pregunta abierta de `design.md`) — test: `servidor/tests/Feature/PerfilUsuario/NumeroDeSoporteTest.php` — tamaño S
- [x] 1.4 perfil-usuario-E11, perfil-usuario-E12 y perfil-usuario-E13: guardar el reporte en `reportes_soporte` con descripción obligatoria y pedido propio opcional — test: `servidor/tests/Feature/PerfilUsuario/ReporteTest.php` — tamaño S
- [x] 1.5 perfil-usuario-E15: borrar la cuenta, revocar todos sus tokens y rechazar su inicio de sesión por correo, Google y Apple — test: `servidor/tests/Feature/PerfilUsuario/BorrarCuentaTest.php` — tamaño S
- [x] 1.6 perfil-usuario-E17: el reporte de una cuenta sin plaza se guarda sin ella (migración `2026_11_26_200000_admitir_reportes_soporte_sin_plaza`) y del componente solo lo recibe la administración — test: `servidor/tests/Feature/PerfilUsuario/ReporteTest.php`, `servidor/tests/Feature/PerfilUsuario/MigracionTest.php` y `servidor/tests/Feature/Autorizacion/BarridoContraFugasTest.php` — tamaño S

## 2. App (`movil/`)

- [x] 2.1 perfil-usuario-E01, perfil-usuario-E02 y perfil-usuario-E05: pantalla "Mi perfil" con el nombre editable y las direcciones guardadas — test: `movil/__tests__/perfil-usuario/perfil.test.tsx` — tamaño S
- [x] 2.2 perfil-usuario-E03 y perfil-usuario-E04: foto desde la cámara o la galería, comprimida antes de subirla — test: `movil/__tests__/perfil-usuario/foto-de-perfil.test.tsx` — tamaño M. Reusa la preparación de la foto de la lavandería (`movil/src/alta-lavanderias/foto.ts`) y sus parámetros de compresión, sin dependencias nuevas; se sube en cuanto se tiene, sin otro botón; el error de la API va junto a la foto y la anterior sigue (`movil/src/perfil-usuario/FotoDePerfil.tsx`). El texto del permiso de la cámara y de las fotos ahora nombra también la foto de perfil: en iPhone se ve con el siguiente development build
- [x] 2.3 perfil-usuario-E08: estado del permiso de avisos y acceso a activarlo — test: `movil/__tests__/perfil-usuario/notificaciones.test.tsx` — tamaño S. "Activar avisos" si la persona nunca respondió y "Abrir ajustes" si ya lo negó; sin avisos en la compilación la sección no aparece (`design.md`, decisión 4)
- [x] 2.4 perfil-usuario-E09 y perfil-usuario-E10: abrir el chat de WhatsApp con el número de la configuración, o mostrarlo como no disponible — test: `movil/__tests__/perfil-usuario/whatsapp.test.tsx` — tamaño S
- [x] 2.5 perfil-usuario-E11, perfil-usuario-E12 y perfil-usuario-E17: formulario de reporte con confirmación sin tiempo de respuesta, también para una cuenta sin plaza — test: `movil/__tests__/perfil-usuario/reporte.test.tsx` — tamaño S
- [x] 2.6 perfil-usuario-E15: borrar la cuenta con confirmación previa y volver a la bienvenida — test: `movil/__tests__/perfil-usuario/borrar-cuenta.test.tsx` — tamaño S

## 3. Bloqueadas: no entran al sprint hasta cerrar su fila

3.0 a 3.2 salieron de aquí el 2026-12-15 con la lectura provisional de DD-055 (design.md, decisión 6); la DD sigue
abierta y, si Nadir o EL CLIENTE responden otra cosa, se ajustan.

- [x] 3.0 perfil-usuario-E07 (lectura provisional de DD-055, que sigue abierta; design.md, decisión 6): migración de `clientes_pasarela`, solo con el cliente de la pasarela de cada cuenta, en lugar de `metodos_pago_guardados`, y su modelo `ClientePasarela` — test: `servidor/tests/Feature/PerfilUsuario/TarjetaGuardadaTest.php` (modelo-E01 a E17, E06 y E14 sobre la tabla) — tamaño S
- [x] 3.1 perfil-usuario-E07, E18, E19 y E20: el cliente de la pasarela por cuenta, la lista de tarjetas leída de la pasarela, quitar una y el checkout para agregar otra, con Stripe y con la simulada — test: `servidor/tests/Feature/PerfilUsuario/TarjetaGuardadaTest.php`, `servidor/tests/Feature/Pago/TarjetasConStripeTest.php`, `servidor/tests/Feature/Pago/TarjetaGuardadaAlPagarTest.php` y el barrido contra fugas con `{tarjeta}` — tamaño M
- [x] 3.2 perfil-usuario-E07, E18 y E19: "Métodos de pago" en el perfil, con el estado vacío, "Quitar" con confirmación, "Agregar tarjeta" y el aviso de que OXXO no se guarda — test: `movil/__tests__/perfil-usuario/metodos-de-pago.test.tsx` — tamaño S
- [ ] 3.3 perfil-usuario-E14 (bloqueada: BR-25, DD-108): entregar el reporte a quien lo reciba y responder a la persona — test: `servidor/tests/Feature/PerfilUsuario/DestinoDelReporteTest.php` — tamaño S
- [x] 3.4 perfil-usuario-E16, perfil-usuario-E21 a perfil-usuario-E23 (C-313; lectura provisional de DD-156): eliminación completa de los datos al pedir la baja, sin pedido en curso — test: `servidor/tests/Feature/PerfilUsuario/DatosDeCuentaBorradaTest.php` — tamaño S

## Horas

- **Este archivo:** 27 h listas para entrar y 10 h bloqueadas, 37 h en total.
- **Contra la versión anterior (33 h):** 4 h más. La migración de `reportes_soporte` (0.1, S) entra a las listas; la de
  `metodos_pago_guardados` (3.0, S) entra a las bloqueadas, por DD-055.
- **Contra el plan:** el plan de sprints le da 7 h a este cambio (F-A15, M, y F-A16, S). La diferencia pasa de 26 h a
  30 h. Borrar la cuenta (4 h de las listas) no estaba en el inventario ni en el plan.
