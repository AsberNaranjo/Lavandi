---
estado: vigente
grado: B
fuente: sesión con Arthur Naranjo del 2026-12-30
fecha: 2026-12-30
dueño: Arthur Naranjo
rama: fix/cercanas-direcciones-detalles
situacion: terminada
toca: movil/src/cercanas, movil/src/direcciones, servidor/config/landing.php, openspec de cercanas, direcciones y landing
---
# Tres arreglos chicos: la ubicación, la dirección y la landing

**Para qué.** Los pidió Arthur (C-374, [[acta-2026-12-30-iphone-y-arreglos]]).

**La rama** sale de `feat/registro-sesion-sin-uso` (PR #19): se une después de ella. No lleva la Orden de Cambio 3.

**Qué cambió.**

- La app ya no se queda en "Buscando lavanderías cercanas…" si el teléfono no contesta: a los 16 segundos usa la última
  ubicación que recuerda o lo dice, con "Intentar de nuevo" (cercanas-E31).
- Al corregir el código postal ya no se borra la colonia que escribió la persona, ni queda el municipio de un pin anterior
  (direcciones-E19 y E28).
- "Pagos seguros", en la landing del servidor, ya no nombra a Conekta (landing-E11). La vista previa publicada en Cloudflare ya
  había salido sin ese nombre.

**Cómo quedó.** App: 3,153 pruebas en verde, con tipos y estilo limpios. Servidor: solo cambió ese texto y corrieron las 143
pruebas de la landing, en verde; la suite completa del servidor no se repitió. Falta verlo en un teléfono.

**Vista previa de la landing.** Arthur pidió subirla ("ok, el de la landing súbelo a Cloudflare", 2026-12-30). Reemplaza la copia del
2026-12-27 en la misma dirección, con las mismas condiciones: formularios desactivados, el mapa marcado como de ejemplo y fuera
de los buscadores. No es la publicación del contrato. La copia está en `notas-locales/landing-vista-previa-2026-12-30/`.

**Pull request.** Arthur pidió prepararlo el 2026-12-30; lo publica Arthur, después del PR #19.

**Al unir.** El acta no está en [[indice]] para no chocar con el PR #18, que cambia ese mismo renglón: se agrega al unirlos.
