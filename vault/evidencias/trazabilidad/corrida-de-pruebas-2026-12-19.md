---
estado: vigente
grado: B
fuente: corridas del verificador de aceptación el 2026-12-19 con php artisan test y jest, en la rama feat/asuetos-borrado-y-tableta (fce2be61) y en una copia de upstream/main (6f1e45bc, PR #14); su salida en evidencias/trazabilidad/corrida-de-pruebas-2026-12-19/
fecha: 2026-12-19
dueño: Arthur Naranjo
---
# Evidencia: las pruebas de SEG-1, SEG-2, SEG-4 y A44-2, en verde en `main` y en la rama

Con estas corridas suben a `implementado` cuatro filas de [[trazabilidad-criterio-test]]: SEG-1, SEG-2, SEG-4 y A44-2.
La regla de la tabla pide que el test pase en `main` y que lo corra quien mueve la fila. Por eso se corrieron dos
veces: en la rama donde se edita la tabla y en `main`.

**Lo que acredita y lo que no.** Acredita que las pruebas existen, que llevan el escenario en su nombre y que pasan.
**No acredita ningún criterio en el entorno de prueba ni en producción:** todo corrió en la máquina local, contra
PostgreSQL local y con la pasarela simulada. El entorno de prueba no existe todavía (DD-070).

## Cómo se corrió

| Pieza | Cuál |
|---|---|
| Rama | `feat/asuetos-borrado-y-tableta`, en `fce2be61`, sin cambios sin commit |
| `main` | `upstream/main` (el repositorio de Nadir) en `6f1e45bc`, el merge del PR #14 del 2026-12-17. Se sacó con `git archive` a una carpeta temporal, sin cambiar de rama. `vendor/` se copió y `node_modules/` se enlazó desde la copia de trabajo: `composer.lock` y `package-lock.json` no cambian entre `main` y la rama |
| Base | `nsv_lavanderia_pruebas_tmp_b`, con `TEST_TOKEN=b` |
| Servidor | `php artisan test` con `tests/Feature/Publicacion/SoloHttpsTest.php`, `tests/Feature/Registro/RegistroConCorreoTest.php`, `SesionTest.php`, `RecuperacionTest.php`, `tests/Feature/Pago/MigracionTest.php`, `WebhookUnaSolaVezTest.php`, `PasarelaStripeTest.php`, `RegresoDelCheckoutTest.php`, `tests/Feature/PerfilUsuario/PerfilTest.php`, `tests/Feature/Exportacion/` y `tests/Feature/AdministracionEnLaApp/DescargasTest.php` |
| App | `npx jest --ci --json` con `__tests__/publicacion/solo-https.test.ts`, `__tests__/pago/abrir-checkout.test.tsx`, `__tests__/administracion/descargas.test.tsx` y `__tests__/administracion/guardar-archivo.test.tsx` |

## Resultado

| Corrida | Resultado | Salida |
|---|---|---|
| Servidor en `main` | 15 clases, 178 pruebas en verde (2288 comprobaciones) | `corrida-de-pruebas-2026-12-19/servidor-main-6f1e45bc.txt:210` |
| Servidor en la rama | 15 clases, 178 pruebas en verde (2288 comprobaciones) | `corrida-de-pruebas-2026-12-19/servidor-rama-fce2be61.txt:210` |
| App en `main` | 4 de 4 archivos, 161 de 161 pruebas en verde | `corrida-de-pruebas-2026-12-19/movil-main-6f1e45bc.txt:1` |
| App en la rama | 4 de 4 archivos, 161 de 161 pruebas en verde | `corrida-de-pruebas-2026-12-19/movil-rama-fce2be61.txt:1` |

La salida de la app es el resumen del JSON de jest: cada archivo y cada prueba con su estado.

## Qué escenario cubre cada fila

| Fila | Escenarios | Pruebas |
|---|---|---|
| SEG-1 | publicacion-E04, E05 y E06 | `servidor/tests/Feature/Publicacion/SoloHttpsTest.php:49` y `:89`; `movil/__tests__/publicacion/solo-https.test.ts:50` |
| SEG-2 | registro-E05, E06 y E24 | `servidor/tests/Feature/Registro/RegistroConCorreoTest.php:247` y `:319`; `SesionTest.php:163`; `RecuperacionTest.php:257` |
| SEG-4 | pago-E05, perfil-usuario-E06 y pago-E02 | `servidor/tests/Feature/Pago/MigracionTest.php:149`; `WebhookUnaSolaVezTest.php:144`; `PasarelaStripeTest.php:535`; `servidor/tests/Feature/PerfilUsuario/PerfilTest.php:135`; `movil/__tests__/pago/abrir-checkout.test.tsx:329` |
| A44-2 | exportacion-E01 a E04, E07 y E08; administracion-app-E56 a E58 y E60 a E62 | `servidor/tests/Feature/Exportacion/DescargaCsvYExcelTest.php:63`; `TodosLosReportesTest.php:93`; `RangoDeFechasTest.php:48`; `EscrituraDelArchivoTest.php:60` y `:80`; `servidor/tests/Feature/AdministracionEnLaApp/DescargasTest.php:110`; `movil/__tests__/administracion/descargas.test.tsx:431` |

## Corrida informativa, solo en la rama

`corrida-de-pruebas-2026-12-19/servidor-rama-fce2be61-informativa.txt:36`: 26 pruebas en verde de
`tests/Feature/Estados/RecorridoCompletoTest.php` (estados-E21), `tests/Feature/Avisos/MomentosDelPedidoTest.php`
(avisos-E09 a E12), `tests/Feature/Avisos/CanalDeAvisosTest.php` (avisos-E16) y
`tests/Feature/Publicacion/PasarelaEnProduccionTest.php` (publicacion-E14). No mueve ninguna fila:
`RecorridoCompletoTest.php` y `PasarelaEnProduccionTest.php` todavía no están en `main`, y sus filas tienen además otros
escenarios sin test.
