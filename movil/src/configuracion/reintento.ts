// Volver a pedir una lectura que falló (UX-02 de la reauditoría del 2026-12-08): las pantallas del usuario que leen del
// servidor ofrecen "Intentar de nuevo" (src/piezas/FallaConReintento.tsx) en lugar de dejar el error sin salida. El gancho
// de cada lectura cuenta los intentos y vuelve a pedir cuando cambia la cuenta.
import { useCallback, useState } from 'react';

/** Lo que una lectura le da a su pantalla, más la forma de volver a pedirla. */
export type ConReintento<T> = T & {
  /** Vuelve a pedir la lectura al servidor. */
  reintentar: () => void;
};

/**
 * La cuenta de intentos de una lectura: va en las dependencias de su efecto, y reintentar la sube. antes: lo que se hace
 * al tocar el botón, como volver a "cargando", para que se vea que se está pidiendo; estable, o el gancho no lo es.
 */
export function useReintento(antes?: () => void): { intento: number; reintentar: () => void } {
  const [intento, setIntento] = useState(0);
  const reintentar = useCallback(() => {
    antes?.();
    setIntento((anterior) => anterior + 1);
  }, [antes]);
  return { intento, reintentar };
}
