// La confirmación de una acción que no se deshace, con el diálogo de la app (Dialogo.tsx; C-322), como "Cerrar sesión"
// (src/sesion/CerrarSesion.tsx) y "Eliminar mi cuenta" (src/perfil-usuario/BorrarCuenta.tsx): el título, el texto,
// "Cancelar" y el botón de la acción. Con "Cancelar" no pasa nada. La usan las acciones de la administración (suspender,
// dar de baja, mandar un aviso…; src/administracion/confirmar.ts) y los botones de los pedidos de la lavandería y del
// repartidor (auditoría de la app del 2026-12-07, hallazgos A2 y M2).
//
// Lo que quita algo o deja a alguien fuera (suspender, dar de baja, bloquear) lleva el botón en rojo, con el estilo
// "destructive", como "Cerrar sesión" y "Eliminar mi cuenta" (B9 de la auditoría del 2026-12-07; C-263).
import type { NombreDeIcono } from './Icono';
import { DialogoDeLaApp } from './dialogoDeLaApp';

export interface Confirmacion {
  /** La pregunta, como "¿Suspender la lavandería?". */
  titulo: string;
  /** Lo que pasa si se confirma, en palabras del dueño del negocio. */
  texto?: string;
  /** El texto del botón que hace la acción. */
  accion: string;
  /** Lo que hace la acción, solo si la persona la confirma. */
  alConfirmar: () => void;
  /** Si la acción quita algo o deja a alguien fuera: su botón va en rojo. */
  destructiva?: boolean;
  /**
   * El texto del botón que deja todo como estaba, si el módulo tiene el suyo (la administración lo toma de sus textos).
   * Por omisión, CANCELAR.
   */
  cancelar?: string;
  /** El ícono del diálogo; por omisión, el de una pregunta. */
  icono?: NombreDeIcono;
}

/** El botón que deja todo como estaba. */
export const CANCELAR = 'Cancelar';

export function confirmar({
  titulo,
  texto,
  accion,
  alConfirmar,
  destructiva = false,
  cancelar = CANCELAR,
  icono,
}: Confirmacion): void {
  DialogoDeLaApp.alert(
    titulo,
    texto,
    [
      { text: cancelar, style: 'cancel' },
      destructiva
        ? { text: accion, style: 'destructive', onPress: alConfirmar }
        : { text: accion, onPress: alConfirmar },
    ],
    icono,
  );
}
