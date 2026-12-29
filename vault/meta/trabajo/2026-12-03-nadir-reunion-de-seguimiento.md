---
estado: vigente
grado: B
fuente: sesiones del 2026-12-03 y 2026-12-04 de Nadir Hadad Navarrete (C-332 a C-346)
fecha: 2026-12-03
dueño: Nadir Hadad Navarrete
rama: cliente/reunion-2026-12-03
situacion: en-curso
toca: cliente/comunicaciones/, cliente/kit-de-prospeccion/, meta/actas/, meta/instrucciones/encargo-kit-de-prospeccion.md, meta/indice.md, herramientas/kit-de-prospeccion/
---
# Preparación de la reunión de seguimiento con el cliente del 2026-12-03

**Para qué.** Que Arthur lleve la reunión y Nadir atienda la cuenta, con un guion para un cliente que no es de
tecnología y que percibe desinterés (C-332 a C-336).

**Toca.** `cliente/comunicaciones/`, el acta del día, una línea de `meta/indice.md`, y el kit de prospección
(generador, pieza 12 y su encargo). No toca `movil/`, `servidor/`, `openspec/` ni `legal/`.

**Produjo.** [[2026-12-03-guia-de-la-reunion-de-seguimiento]], [[2026-12-03-envio-de-la-presentacion-para-lavanderias]]
y [[acta-2026-12-03-presentacion-para-lavanderias]]. La pieza 12 del kit, presentación completa con las pantallas de la app
(C-337): `herramientas/kit-de-prospeccion/presentacion_completa.py` y sus tres archivos en `cliente/kit-de-prospeccion/`.

Una presentación por cada pieza del kit (C-343): `herramientas/kit-de-prospeccion/presentaciones_por_pieza.py` y
`cliente/kit-de-prospeccion/diapositivas/`; acta [[acta-2026-12-04-presentaciones-por-pieza]]. Una presentación por tipo de lavandería (C-346):
`herramientas/kit-de-prospeccion/presentaciones_por_tipo.py` y `cliente/kit-de-prospeccion/por-tipo/`.

El 2026-12-16: [[acta-2026-12-16-notas-de-conversacion]] y DD-149 a DD-151.

**El 2026-12-27.** La rama se actualizó con `main` (PR #13 y #14 ya unidos) y sus declaraciones C-254 a C-275 cambiaron
de número, porque chocaban con las de Arthur; desde el 2026-12-28 son C-332 a C-353. Se corrigieron las citas de `main` que apuntaban a ellas: DD-020,
DD-122, DD-147, la lista de precios y `openspec/changes/administracion/design.md`.

También el 2026-12-27: la pieza 12 se rehízo con el PDF que corrigió EL CLIENTE (`cliente/recibido/2026-12-27/`) y se
abrió DD-160 por la comisión. Después, las cinco presentaciones por tipo
(pieza 13) pasaron al mismo diseño. Falta: confirmar la comisión y pasar el diseño a las demás piezas.

**El 2026-12-28.** Se unió a `main` el PR #15 de Arthur, que ya usaba C-305 a C-331 y DD-152 a DD-159. En esta rama,
C-305 a C-326 pasaron a C-332 a C-353 (cada número más 27) y DD-152 pasó a DD-160. Los mensajes de commit anteriores
conservan los números viejos.

**Pull request.** https://github.com/nhadadn/Lavandi/pull/8 (abierto el 2026-12-03; sin revisor asignado porque
Arthur no es colaborador del repositorio de Nadir).

**Al terminar.** Después de la reunión, lo que conteste el cliente va en un acta nueva y la tarea pasa a
`terminada` con el enlace al pull request.
