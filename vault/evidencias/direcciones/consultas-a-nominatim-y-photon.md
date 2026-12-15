---
estado: vigente
grado: mixto
fuente: consultas reales a nominatim.openstreetmap.org del 2026-12-14, hechas por Claude con curl desde la máquina de Arthur (B, respuestas guardadas en servidor/tests/Fixtures/openstreetmap/); política de uso de Nominatim, consultada el 2026-12-14 (E, SIN VERIFICAR); catálogo de Correos de México cargado en la base local lavandi_stripe, leído sin cambiarlo (E)
fecha: 2026-12-14
dueño: Arthur Naranjo
---
# Lo que devuelven Nominatim y Photon en el territorio (2026-12-14)

Evidencia para las señas del pin (C-291), en `openspec/changes/direcciones/` (direcciones-E25 a E29) y en la adenda
del 2026-12-14 de [[ADR-0009-mapas]] sobre la dirección del pin. Las consultas se hicieron a mano, desde la máquina de
Arthur, para diseñar cómo se leen las respuestas. Las pruebas automáticas no salen a la red: imitan estas respuestas.

## La política de uso de Nominatim

Grado E, `https://operations.osmfoundation.org/policies/nominatim/`, consultada el 2026-12-14, `SIN VERIFICAR`. Quien
use este código o lo cambie debe leer la política completa en esa dirección: la política pide que, si un modelo de
lenguaje sugiere el servicio, apunte a ella de forma visible, y que el código que genere la cumpla toda.

| Lo que pide | Cómo se cumple (B) |
|---|---|
| "an absolute maximum of 1 request per second", por aplicación | Un turno de un segundo para todo el servidor, con un candado de la caché (`servidor/app/Direcciones/ClienteDeOpenStreetMap.php`) |
| Un User-Agent o un Referer que identifique a la aplicación; el de la librería no sirve | `Nombre/1.0 (+APP_URL)`, con el nombre de `APP_NAME` (`ClienteDeOpenStreetMap::agente()`) |
| Caché; quien repite la misma consulta puede quedar bloqueado | Por el punto redondeado a cuatro decimales, siete días, también sin resultado (`GeocodificadorInversoDeNominatim`) |
| La atribución a la vista; los datos son ODbL | "Datos de la dirección: © colaboradores de OpenStreetMap", con enlace a su página de derechos (`movil/src/direcciones/AvisoDeLaSugerencia.tsx`) |
| Prohibido el autocompletado ("you must not implement such a service on the client side using the API") | Nominatim solo da las señas del pin, nunca sugerencias mientras se escribe |
| La aplicación debe poder dejar de usarlo en cualquier momento si se lo piden | `OPENSTREETMAP_ACTIVO=false` en el `.env`, sin otra versión de la app |
| Nada de consultas periódicas ni masivas; puede retirar el acceso sin aviso | Solo se consulta cuando una persona marca una dirección nueva. El riesgo de un corte queda en la adenda |

## Nominatim: dirección de un punto (`/reverse`)

Con `format=jsonv2`, `zoom=18`, `addressdetails=1`, `accept-language=es` y un User-Agent de desarrollo. Las cuatro
respondieron 200. Las de Torreón, Durango y Matamoros están en `servidor/tests/Fixtures/openstreetmap/`.

| Punto | Lo que vino en `address` (B) |
|---|---|
| Torreón, 25.5428, -103.4068 | `road` "Avenida Allende", `city` y `county` "Torreón", `state` "Coahuila", `ISO3166-2-lvl4` "MX-COA", `postcode` "27289". Sin número ni colonia. El lugar más cercano era una fábrica |
| Torreón, 25.5603, -103.4235 | `road` "Calle Río Fuerte", `city` y `county` "Torreón", `state` "Coahuila", `postcode` "27010". Sin número ni colonia |
| Durango, 24.0245, -104.6705 | `road` "Avenida 20 de Noviembre", `neighbourhood` y `suburb` "Zona Centro", `city` "Victoria de Durango", `county` "Municipio de Durango", `state` "Durango", `postcode` "34138" |
| Matamoros, Coahuila, 25.5285, -103.2297 | `road` "Avenida Miguel Hidalgo", `hamlet` "Ejidal", `town` y `county` "Matamoros", `state` "Coahuila", `postcode` "27448" |

Lo que sale de aquí para la lectura (B, en `GeocodificadorInversoDeNominatim`):

- **El municipio viene en `county`**, a veces con "Municipio de" delante. `city` puede ser otra cosa: en Durango es
  "Victoria de Durango".
- **El estado viene corto:** "Coahuila", no "Coahuila de Zaragoza" como en el catálogo. Se empata por el principio del
  nombre.
- **La colonia casi nunca viene** en Torreón. En Durango vino en `neighbourhood` y `suburb`; en Matamoros, como
  `hamlet`.
- **El número no vino** en ningún punto.
- **El código postal vino** en los cuatro.

Además, una búsqueda del Estado de Durango (`/search`, `featureType=state`) dio su caja: latitud de 22.345 a 26.845 y
longitud de -107.210 a -102.473; y la de Matamoros, Coahuila, de 25.371 a 25.776 y de -103.366 a -103.030, dentro de
la de Durango (B). La de Torreón no salió: la búsqueda con el acento no la encontró.

## El empate con el catálogo real

Grado E: el catálogo de Correos de México con la actualización del 13 de diciembre de 2026, cargado en la base local
`lavandi_stripe`, leído sin cambiarlo el 2026-12-14.

- **Los nombres de las colonias no coinciden casi nunca.** El centro de Durango es "Zona Centro" en OpenStreetMap y
  "Victoria de Durango Centro" en el catálogo. Sin coincidencia, la colonia se queda como la dio el servicio y la
  persona la corrige (direcciones-E26).
- **Coincidió "Ejidal" en Matamoros**, pero con otro código postal: el catálogo lo tiene en 27446 y Nominatim dio
  27448. Como pide C-291, el código postal del servicio se queda y el del catálogo solo completa el que falta.
- **Con el código postal, la app ofrece las colonias del catálogo:** 27289 en Torreón trae "Hogares Ferrocarrileros";
  27010, cuatro colonias; 34138 en Durango, tres. Cuando el servicio no da la colonia, la persona la elige de esa lista.

## Lo que falta

- **Google** no se consultó: no hay llave (DD-072). Lo que se lee de sus respuestas es de su documentación, grado E.
- **Un teléfono real** con el APK: estas consultas salieron de la máquina de Arthur, no del servidor de prueba.
