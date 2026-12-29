// Las "Usadas antes" de la cuenta (C-297; direcciones-E30 y E31): las direcciones que guardó o usó y no son favoritas.
// Las pide al servidor con la sesión al abrirse la pantalla, así que siguen ahí después de cerrar y abrir la app. Con la
// lavandería del pedido, cada una dice si sirve para ella. Traen su punto guardado: elegirlas no geocodifica
// (direcciones-E07).
import { useCallback, useEffect, useState } from 'react';

import type { Falla } from '../configuracion/api';
import { useReintento, type ConReintento } from '../configuracion/reintento';
import { useSesion } from '../sesion/ProveedorDeSesion';
import { consultarUsadasAntes, type UsadaAntes } from './api';

/** cargando: se piden al servidor; listas: llegaron; error: no llegaron. */
export type EstadoDeLasUsadasAntes =
  | { fase: 'cargando' }
  | { fase: 'listas'; usadas: UsadaAntes[] }
  | { fase: 'error'; falla: Falla };

export function useUsadasAntes(lavanderia?: string): ConReintento<EstadoDeLasUsadasAntes> {
  const { token } = useSesion();
  const [estado, setEstado] = useState<EstadoDeLasUsadasAntes>({ fase: 'cargando' });
  const { intento, reintentar } = useReintento(useCallback(() => setEstado({ fase: 'cargando' }), []));

  useEffect(() => {
    // La pantalla solo se ve con sesión (app/_layout.tsx); mientras se lee, se espera.
    if (!token) {
      return;
    }
    let vigente = true;
    consultarUsadasAntes(token, lavanderia).then((resultado) => {
      if (vigente) {
        setEstado(resultado.ok ? { fase: 'listas', usadas: resultado.datos } : { fase: 'error', falla: resultado });
      }
    });
    return () => {
      vigente = false;
    };
  }, [token, lavanderia, intento]);

  return { ...estado, reintentar };
}
