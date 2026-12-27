// La lista de reportes de Soporte para su pantalla (administracion-app-E90): la pide al servidor con el filtro por estado
// y la página, al abrirse, al cambiar cualquiera de los dos y cada vez que la pantalla vuelve a verse, por ejemplo al
// regresar de una ficha donde se atendió un reporte, como la lista de usuarios (src/administracion/usuarios/
// useListaDeUsuarios.ts).
//
// La respuesta se guarda con la consulta que la pidió: con otra, la pantalla espera la suya y no muestra la de otro
// filtro. Con un 401, el cliente de la administración ya llevó al inicio de sesión: la pantalla no tiene nada que mostrar.
import { useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';

import { useApiDeLaAdministracion, type FallaDeLaAdministracion, type ResultadoDeLaAdministracion } from '../api';
import { consultarReportes, type EstadoDelReporte, type ListaDeReportes } from './api';

/** cargando: se pide al servidor; lista: llegó la página; error: no llegó. */
export type EstadoDeLosReportes =
  | { fase: 'cargando' }
  | { fase: 'lista'; lista: ListaDeReportes }
  | { fase: 'error'; falla: FallaDeLaAdministracion };

interface Respuesta {
  clave: string;
  resultado: ResultadoDeLaAdministracion<ListaDeReportes>;
}

export function useReportes(
  estado: EstadoDelReporte | null,
  pagina: number,
): { estado: EstadoDeLosReportes; volverAConsultar: () => void } {
  const pedir = useApiDeLaAdministracion();
  const [respuesta, setRespuesta] = useState<Respuesta | null>(null);
  // Cambia con "Intentar de nuevo": la misma consulta, otra vez, y la pantalla espera la suya.
  const [intento, setIntento] = useState(0);
  const clave = `${intento}:${pagina}:${estado ?? 'todos'}`;

  useFocusEffect(
    useCallback(() => {
      let vigente = true;
      const estaClave = `${intento}:${pagina}:${estado ?? 'todos'}`;
      consultarReportes(pedir, { estado, pagina }).then((resultado) => {
        if (vigente) {
          setRespuesta({ clave: estaClave, resultado });
        }
      });
      return () => {
        vigente = false;
      };
    }, [pedir, estado, pagina, intento]),
  );

  const volverAConsultar = useCallback(() => setIntento((anterior) => anterior + 1), []);

  if (respuesta === null || respuesta.clave !== clave) {
    return { estado: { fase: 'cargando' }, volverAConsultar };
  }
  const { resultado } = respuesta;
  if (resultado.ok) {
    return { estado: { fase: 'lista', lista: resultado.datos }, volverAConsultar };
  }
  return {
    estado: resultado.motivo === 'sin-sesion' ? { fase: 'cargando' } : { fase: 'error', falla: resultado },
    volverAConsultar,
  };
}
