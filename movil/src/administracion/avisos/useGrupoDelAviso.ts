// El grupo de "Escribir aviso" (administracion-app-E44 y E45; lectura provisional de DD-113): las plazas que se pueden
// elegir, de GET /api/administracion/plazas (las activas, las mismas del alta del repartidor), y a cuántas cuentas y
// teléfonos le llegaría el aviso con el papel y la plaza elegidos, de GET avisos-masivos/alcance. El alcance se vuelve a
// pedir cada vez que cambia el grupo; cada respuesta se guarda con el grupo que contó, así la de un grupo que ya no es
// el elegido no se pinta, y mientras llega la del grupo nuevo la pantalla dice que está contando.
//
// Sin las plazas, el selector de plaza queda deshabilitado y el aviso puede ir a todas. Sin el alcance, la pantalla lo
// dice y el aviso se puede mandar igual: la confirmación dice entonces que sale a todos los teléfonos del grupo.
import { useEffect, useState } from 'react';

import { useApiDeLaAdministracion, type FallaDeLaAdministracion } from '../api';
import { consultarPlazas } from '../repartidores/api';
import { consultarAlcance, type Alcance, type Segmento } from './api';

export interface GrupoDelAviso {
  /** Los nombres de las plazas; null mientras no llegan o si no llegaron. */
  plazas: string[] | null;
  /** A cuántos le llega con el grupo elegido; null mientras se cuenta o si no se pudo contar. */
  alcance: Alcance | null;
  /** Por qué no se pudo contar; null si se contó o si todavía no responde. */
  fallaDelAlcance: FallaDeLaAdministracion | null;
}

/** La última respuesta del alcance, con el grupo que contó. */
interface AlcanceContado {
  grupo: string;
  alcance: Alcance | null;
  falla: FallaDeLaAdministracion | null;
}

export function useGrupoDelAviso({ papel, plaza }: Segmento): GrupoDelAviso {
  const pedir = useApiDeLaAdministracion();
  const [plazas, setPlazas] = useState<string[] | null>(null);
  const [contado, setContado] = useState<AlcanceContado | null>(null);
  const grupo = JSON.stringify([papel, plaza]);

  useEffect(() => {
    let activa = true;
    void consultarPlazas(pedir).then((resultado) => {
      if (activa && resultado.ok) {
        setPlazas(resultado.datos.map(({ nombre }) => nombre));
      }
    });
    return () => {
      activa = false;
    };
  }, [pedir]);

  useEffect(() => {
    let vigente = true;
    void consultarAlcance(pedir, { papel, plaza }).then((resultado) => {
      if (vigente) {
        setContado(
          resultado.ok ? { grupo, alcance: resultado.datos, falla: null } : { grupo, alcance: null, falla: resultado },
        );
      }
    });
    return () => {
      vigente = false;
    };
  }, [pedir, papel, plaza, grupo]);

  const delGrupo = contado?.grupo === grupo ? contado : null;
  return { plazas, alcance: delGrupo?.alcance ?? null, fallaDelAlcance: delGrupo?.falla ?? null };
}
