// El diálogo de la app (estados-E35; C-322): se abre desde cualquier parte, también fuera de un componente, con la misma
// firma que el Alert.alert de React Native. Lo dibuja Dialogo.tsx, que la raíz (app/_layout.tsx) monta una sola vez.
import type { NombreDeIcono } from './Icono';

export interface BotonDelDialogo {
  text: string;
  /** cancel: deja todo como estaba; destructive: quita algo o deja a alguien fuera, y va en rojo. */
  style?: 'cancel' | 'destructive';
  onPress?: () => void;
}

export interface EstadoDelDialogo {
  /** El ícono de arriba; sin él, el de una pregunta o, si la acción quita algo, el de alerta. */
  icono?: NombreDeIcono;
  /** Al cerrarse conserva lo que decía, para que no se vacíe mientras se desvanece. */
  abierto: boolean;
  titulo: string;
  texto?: string;
  botones: readonly BotonDelDialogo[];
}

let estado: EstadoDelDialogo = { abierto: false, titulo: '', botones: [] };
const escuchas = new Set<() => void>();

function cambiar(nuevo: EstadoDelDialogo) {
  estado = nuevo;
  escuchas.forEach((avisar) => avisar());
}

export const DialogoDeLaApp = {
  alert(titulo: string, texto: string | undefined, botones: BotonDelDialogo[], icono?: NombreDeIcono): void {
    cambiar({ abierto: true, titulo, texto, botones, icono });
  },
};

export function leerElDialogo(): EstadoDelDialogo {
  return estado;
}

export function escucharElDialogo(avisar: () => void): () => void {
  escuchas.add(avisar);
  return () => {
    escuchas.delete(avisar);
  };
}

/** Cierra el diálogo y hace lo del botón tocado. Un segundo toque, ya cerrado, no hace nada. */
export function responderElDialogo(boton?: BotonDelDialogo): void {
  if (!estado.abierto) {
    return;
  }
  cambiar({ ...estado, abierto: false });
  boton?.onPress?.();
}
