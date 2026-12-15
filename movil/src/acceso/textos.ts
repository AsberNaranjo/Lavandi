// Los textos de la entrada a la app que no son mensajes de error (esos viven en ./mensajes.ts), juntos para revisarlos
// en un solo lugar. Ninguno trae el nombre del producto ni el dominio (CLAUDE.md §5).
//
// La elección del registro, "¿Quieres pedir o repartir?" (C-256; registro-E35 y repartidor-E04): al registrarse, la
// persona elige si pide el servicio (Módulo A, el usuario) o reparte (Módulo C, el socio repartidor). La lavandería no
// se registra aquí: la da de alta la administración, que le manda el correo para crear su contraseña (C-256;
// alta-lavanderias-E32; lectura provisional de DD-053), y la nota lo dice.
//
// Provisional: son textos nuevos de la app, sin imagen en las propuestas de los mocks. Esperan que Arthur los apruebe en
// la spec o en una adenda de los mocks.

export const TEXTOS_DE_LA_ENTRADA = {
  /** La pregunta sobre las pestañas de los dos registros. */
  quieresPedirORepartir: '¿Quieres pedir o repartir?',
  /** La pestaña del registro del usuario. */
  pedir: 'Pedir',
  /** La pestaña del registro del repartidor. */
  repartir: 'Repartir',
  /** La nota para quien tiene una lavandería: su cuenta no sale de este registro. */
  tienesUnaLavanderia:
    '¿Tienes una lavandería? La administración te da de alta y te manda un correo para crear tu contraseña.',

  // El saludo del inicio de sesión (bienvenida-E04): a quien vuelve, el del mock a02-inicio-sesion; a quien llega sin
  // que en el teléfono haya habido una sesión, uno que no dice "de nuevo" y le ofrece primero crear su cuenta.
  holaDeNuevo: 'Hola de nuevo',
  paraQuienVuelve: (nombreDeLaApp: string) => `Entra a ${nombreDeLaApp}.`,
  bienvenida: 'Te damos la bienvenida',
  paraQuienLlega: (nombreDeLaApp: string) =>
    `Crea tu cuenta para pedir en ${nombreDeLaApp}. Si ya tienes una, entra con tu correo.`,
  crearCuenta: 'Crear cuenta',
  oEntra: 'o entra con tu cuenta',

  // El nombre en el registro del usuario (registro-E36): la lavandería y el repartidor necesitan saber a quién recogen.
  nombre: 'Tu nombre',
} as const;
