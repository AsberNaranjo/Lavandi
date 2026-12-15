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
} as const;
