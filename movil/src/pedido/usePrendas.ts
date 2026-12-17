// El catálogo de prendas para el paso del servicio (C-298 y C-299): lo pide al servidor con la sesión al abrirse la
// pantalla. Si no llega, la pantalla lo dice y deja seguir con los kilos de otras prendas.
import { useEffect, useState } from 'react';

import { useSesion } from '../sesion/ProveedorDeSesion';
import { consultarPrendas, type PrendaDelCatalogo } from './prendas';

export type EstadoDeLasPrendas =
  | { fase: 'cargando' }
  | { fase: 'lista'; prendas: PrendaDelCatalogo[] }
  | { fase: 'error' };

export function usePrendas(): EstadoDeLasPrendas {
  const { token } = useSesion();
  const [estado, setEstado] = useState<EstadoDeLasPrendas>({ fase: 'cargando' });

  useEffect(() => {
    if (!token) {
      return;
    }
    let vigente = true;
    consultarPrendas(token).then((resultado) => {
      if (vigente) {
        setEstado(resultado.ok ? { fase: 'lista', prendas: resultado.datos } : { fase: 'error' });
      }
    });
    return () => {
      vigente = false;
    };
  }, [token]);

  return estado;
}
