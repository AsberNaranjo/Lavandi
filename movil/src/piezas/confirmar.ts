// La confirmación de una acción que no se deshace, con el diálogo del sistema de cada teléfono, como "Cerrar sesión"
// (src/sesion/CerrarSesion.tsx) y "Eliminar mi cuenta" (src/perfil-usuario/BorrarCuenta.tsx): el título, el texto,
// "Cancelar" y el botón de la acción. Con "Cancelar" no pasa nada. La usan las acciones de la administración (suspender,
// dar de baja, mandar un aviso…) y los botones de los pedidos de la lavandería y del repartidor (auditoría de la app del
// 2026-12-07, hallazgos A2 y M2). El design system no tiene un diálogo propio y el del sistema no necesita uno.
import { Alert } from 'react-native';

export interface Confirmacion {
  /** La pregunta, como "¿Suspender la lavandería?". */
  titulo: string;
  /** Lo que pasa si se confirma, en palabras del dueño del negocio. */
  texto?: string;
  /** El texto del botón que hace la acción. */
  accion: string;
  /** Lo que hace la acción, solo si la persona la confirma. */
  alConfirmar: () => void;
}

/** El botón que deja todo como estaba. */
export const CANCELAR = 'Cancelar';

export function confirmar({ titulo, texto, accion, alConfirmar }: Confirmacion): void {
  Alert.alert(titulo, texto, [
    { text: CANCELAR, style: 'cancel' },
    { text: accion, onPress: alConfirmar },
  ]);
}
