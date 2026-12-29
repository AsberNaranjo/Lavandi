---
estado: vigente
grado: mixto
fuente: C-310 y C-316 (C); Ley Federal del Trabajo, artículo 74 (E); date.nager.at, el código de Yasumi y de date-holidays, calendarific.com y prensa sobre la elección de 2027, consultados el 2026-12-19 (E, SIN VERIFICAR); servidor/app/Agenda/ (B)
fecha: 2026-12-19
dueño: Arthur Naranjo
---
# Cómo tener los días de asueto siempre al día, por región

Arthur pidió, el 2026-12-19: "investígame cómo los podemos tener actualizados siempre según la región. Inicialmente
sería México, y deberíamos tener una API o algo que aparezca, obvio solo las de ley, porque tenemos asuetos como Semana
Santa que no son válidos al 100 % ya que no son oficiales" (C-316).

## 1. Qué dice la ley (E)

En México, los días de descanso obligatorio los fija el artículo 74 de la Ley Federal del Trabajo, que aplica igual en
todo el país (texto en [[acta-2026-12-19-asuetos-borrado-y-tableta]]). Son nueve fracciones:

| Fracción | Día | ¿Se puede calcular? |
|---|---|---|
| I, IV, V, VIII | 1 de enero, 1 de mayo, 16 de septiembre, 25 de diciembre | Sí, fecha fija |
| II, III, VI | Primer lunes de febrero, tercer lunes de marzo, tercer lunes de noviembre | Sí, regla fija |
| VII | 1 de octubre, cada seis años, con el cambio de presidente (2030, 2036…) | Sí |
| IX | La jornada electoral que fijen las leyes electorales, federal y de cada estado | **No**: cambia con cada elección y por estado |

La Semana Santa, el 2 de noviembre, el 12 de diciembre y el 24 y el 31 de diciembre **no están en la ley**: cada negocio
decide si los da.

Lo único que cambia por región dentro de México es la fracción IX. Las elecciones de cada estado no caen siempre el
mismo día ni todos los años. La próxima federal es el **domingo 6 de junio de 2027**; según la prensa, Coahuila no tendría
elecciones locales ordinarias ese año (SIN VERIFICAR: confirmarlo con el INE y los institutos electorales de Durango y
Coahuila).

## 2. Las fuentes automáticas que se revisaron (E, SIN VERIFICAR)

| Fuente | Qué es | Lo bueno | El problema |
|---|---|---|---|
| Nager.Date | API gratuita, sin llave, de código abierto | Separa los días oficiales ("Public") de los de bancos y escuelas: Jueves y Viernes Santo salen como "Bank, School, Authorities". Trae el 1 de octubre de 2030 | **Pone el Día del Trabajo de 2027 el 30 de abril**; la ley dice 1 de mayo. No trae la jornada electoral |
| Yasumi | Librería de PHP, MIT | Tiene proveedor de México; separa oficiales de "observance" (Semana Santa, 12 de diciembre). Calcula el 1 de octubre cada seis años | Una dependencia más. No trae la jornada electoral |
| date-holidays | Librería de JavaScript | Tiene México | **Pone el cambio de presidente el 1 de diciembre**, la regla anterior a 2024: en 2030 daría un día equivocado |
| Calendarific | API de pago, con plan gratuito | Muchos países | Gratis solo 500 consultas al mes y con atribución; mezcla oficiales con celebraciones (44 días de México en 2025) |

Ninguna trae la jornada electoral ni días por estado. Dos de las cuatro tienen un error en fechas de México.

## 3. Lo que se hizo (B)

En lugar de depender de una API en cada consulta de la agenda, **cada plaza dice en su configuración qué calendario usa**
(`App\Agenda\CalendarioDeAsuetos`; agenda-E18 a agenda-E20):

```json
{ "pais": "MX", "agregados": [ { "fecha": "2027-06-06", "nombre": "Jornada electoral" } ] }
```

- **El país** trae sus reglas en el código, probadas año por año (`App\Agenda\DiasDeAsueto`, fracciones I a VIII). Hoy
  solo hay México. Otro país es una clase con sus reglas.
- **Los días agregados** son por plaza: la jornada electoral de su estado o un día nuevo que publique el DOF antes de
  que se cambie el código.
- Es una clave de la configuración de la plaza con su vigencia: cambiarla es cargar una fila, sin desplegar.
- Una plaza sin calendario no tiene asuetos. **Las plazas reales tienen que llevarlo** al cargarse, junto con su
  anticipación y sus días hacia adelante (DD-099). Las de prueba ya lo llevan.

## 4. Cómo se mantiene al día

1. **Cada año, en diciembre:** revisar en el DOF si hubo reforma al artículo 74 y comparar los días del año siguiente
   con una fuente como Nager.Date. Si no coinciden, se revisa a mano cuál tiene razón.
2. **Cada elección:** cuando el INE y el instituto de cada estado fijen la fecha, agregar la jornada electoral a las
   plazas de ese estado.
3. **Si cambia la ley:** se cambia `DiasDeAsueto` y sus pruebas. Mientras llega el cambio, el día se agrega por plaza.

## 5. La Semana Santa y los días que cada negocio decide

No se cierran por omisión, como pidió Arthur. Si se quiere que **cada lavandería** pueda cerrar un día que la ley no
marca, se puede agregar a la misma pantalla de asuetos una lista de días opcionales, abiertos por omisión, que la
lavandería cierre si quiere. Lectura de Claude: cerrar un día es ajustar su disponibilidad, que el contrato sí pide
(`NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo B #6`, "ventanas de disponibilidad"). **No está construido**:
decide Arthur.

## Fuentes consultadas el 2026-12-19

- Ley Federal del Trabajo: https://www.diputados.gob.mx/LeyesBiblio/pdf/LFT.pdf
- Nager.Date: https://date.nager.at/api/v3/PublicHolidays/2027/MX y https://date.nager.at/api/v3/PublicHolidays/2030/MX
- Yasumi, proveedor de México: https://raw.githubusercontent.com/azuyalabs/yasumi/develop/src/Yasumi/Provider/Mexico.php
- date-holidays, México: https://cdn.jsdelivr.net/npm/date-holidays@3.28.0/data/countries/MX.yaml
- Calendarific, precios: https://calendarific.com/pricing
- Elección de 2027: https://politica.expansion.mx/mexico/2026/09/30/guia-electoral-2027-fechas-y-ruta-por-estado y
  https://www.unotv.com/estados/coahuila/elecciones-2027-en-mexico-por-que-coahuila-sera-el-unico-estado-sin-comicios-locales/
