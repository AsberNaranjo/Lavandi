---
estado: vigente
grado: B
fuente: sesión de Arthur Naranjo del 2026-12-28; acta-2026-12-28-unir-mi-lavanderia.md (C-354 a C-357)
fecha: 2026-12-28
dueño: Arthur Naranjo
rama: feat/registro-de-lavanderia
situacion: en-curso
toca: openspec/changes/alta-de-lavanderias/, openspec/changes/registro-e-inicio-de-sesion/, servidor/app/Http/Controllers/Api/RegistroDeSocioController.php, movil/app/registro-de-lavanderia.tsx, movil/src/acceso/
---
# Unir mi lavandería desde el registro

**Para qué.** Que una lavandería cree su cuenta desde la app, sin esperar un correo ([[acta-2026-12-28-unir-mi-lavanderia]]).
La rama sale del `main` de Nadir, que ya trae el PR #15.

**Cómo quedó.** El registro pregunta "¿Qué quieres hacer?" y suma "Unir mi lavandería". La cuenta nace con el rol de
socio lavandería y la app abre el registro del negocio, que queda pendiente hasta su alta en la administración.

**Cómo se comprobó.** Con todos los cambios de la rama: la app completa, 3,052 de 3,052, con tipos y estilo limpios; el
servidor completo, 2,153 de 2,153, con el análisis estático y el estilo limpios.

**Los registros, más seguros (C-355).** Un límite por dirección de internet en las entradas públicas y el rechazo de
contraseñas fáciles (registro-E39 y E40; [[ADR-0018-sesion-y-recuperacion]], adenda del 2026-12-28).
La revisión del código, antes del PR, encontró que un correo escrito a propósito reiniciaba el tope por hora, que en IPv6 no
frenaba y que la ruta de los repartidores de una lavandería quedaba fuera: los tres se corrigieron con su prueba.

**El recorrido completo, en el servidor de prueba.** Por la API y con datos inventados: la cuenta se crea, el negocio se
registra en Durango y queda pendiente, el cliente no lo ve, la administración lo aprueba y entonces el cliente lo ve. Al
terminar se dio de baja. Salió un hueco del entorno, no del código: a esa base le faltaba el catálogo del territorio y sin él
ninguna lavandería puede elegir municipio. Se cargó con `direcciones:cargar-catalogo`; producción también lo necesita, y
usarlo ahí espera la licencia (DD-138). Falta tocar las pantallas de este recorrido en el celular.

**La prueba en el celular.** Arthur autorizó un túnel de Cloudflare hacia un servidor de prueba en su PC, con una base
aparte y datos inventados (C-357). En su Wi-Fi la app no conectaba, y con una APK que usa IPv4 primero, sí. Ese ajuste **no
está en el proyecto**: se decide en [[DD-162]].

**Falta.** Subir la rama, abrir el PR y que Nadir confirme DD-053. Quedan abiertas [[DD-161]], [[DD-162]] y [[DD-163]].
