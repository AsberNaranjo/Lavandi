---
estado: vigente
grado: B
fuente: sesión de Arthur Naranjo del 2026-12-28; acta-2026-12-28-unir-mi-lavanderia.md (C-354 y C-355)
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

**Cómo se comprobó.** La app completa pasa, 3,051 de 3,051, con tipos y estilo limpios. En el servidor pasan las 180 pruebas de registro, invitación y
autorización, el análisis estático y el estilo; la suite completa del servidor la corre la integración continua.

**Los registros, más seguros (C-355).** Un límite por dirección de internet en las entradas públicas y el rechazo de
contraseñas fáciles (registro-E39 y E40; [[ADR-0018-sesion-y-recuperacion]], adenda del 2026-12-28). Con este cambio corrió
la suite completa del servidor en tres partes: 2,136 de 2,137. La que falla, medicion-E02 en `ContenedorDeEtiquetasTest`,
depende del orden en que se repartieron las carpetas: falla igual sin el cambio y pasa en el orden normal. En la app
corrieron las 152 pruebas de `movil/__tests__/registro/`.

**El recorrido completo, en el servidor de prueba.** Por la API y con datos inventados: la cuenta se crea, el negocio se
registra en Durango y queda pendiente, el cliente no lo ve, la administración lo aprueba y entonces el cliente lo ve. Al
terminar se dio de baja. Salió un hueco del entorno, no del código: a esa base le faltaba el catálogo del territorio y sin él
ninguna lavandería puede elegir municipio. Se cargó con `direcciones:cargar-catalogo`; producción también lo necesita, y
usarlo ahí espera la licencia (DD-138). Falta tocar las pantallas de este recorrido en el celular.

**La prueba en el celular.** Arthur autorizó un túnel de Cloudflare hacia un servidor de prueba en su PC, con una base
aparte y datos inventados. En su Wi-Fi, la app no conectaba: la red anuncia IPv6 y no lo entrega, y Android lo intenta
primero hasta agotar el tiempo. La APK de prueba usa IPv4 primero; ese ajuste **no está en el proyecto** y falta decidir si
se pasa, porque le puede ocurrir a un cliente.

**Falta.** Subir la rama, abrir el PR y que Nadir confirme DD-053.
