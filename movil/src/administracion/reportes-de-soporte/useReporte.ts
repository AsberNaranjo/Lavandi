// La ficha de un reporte de Soporte para su pantalla (administracion-app-E91 y E92): la pide al servidor al abrirse, y lo
// marca atendido con la confirmación del panel. La acción responde la ficha atendida, que es la que se muestra. Si el
// reporte no existe, la ficha lo dice con el mensaje del 404 y no ofrece nada. Con un 401, el cliente de la
// administración ya llevó al inicio de sesión: la pantalla no tiene nada que mostrar.
//
// Una respuesta que llega cuando ya salió otra petición de la ficha no se pinta: gana la última. Mientras la acción va,
// no sale otra: un doble toque manda una sola, como en la ficha del usuario.
import { useCallback, useEffect, useRef, useState } from 'react';

import { useApiDeLaAdministracion, type FallaDeLaAdministracion } from '../api';
import { confirmar } from '../confirmar';
import { atenderElReporte, consultarReporte, type ReporteDeSoporte } from './api';
import { TEXTOS_DE_LOS_REPORTES as TEXTOS } from './textos';

/** cargando: se pide al servidor; lista: llegó la ficha; no-existe: el 404; error: no llegó. */
export type EstadoDelReporteEnPantalla =
  | { fase: 'cargando' }
  | { fase: 'lista'; reporte: ReporteDeSoporte }
  | { fase: 'no-existe'; falla: FallaDeLaAdministracion }
  | { fase: 'error'; falla: FallaDeLaAdministracion };

export interface FichaDelReporte {
  estado: EstadoDelReporteEnPantalla;
  /** Si la atención va en camino, mientras el servidor no responde. */
  atendiendo: boolean;
  /** Por qué no salió la atención, si no salió; la ficha sigue como estaba. */
  fallaDeLaAccion: FallaDeLaAdministracion | null;
  /** Pide la confirmación con el diálogo del sistema y, si la persona confirma, lo marca atendido. */
  marcarComoAtendido: () => void;
  volverAConsultar: () => void;
}

export function useReporte(idPublico: string | undefined): FichaDelReporte {
  const pedir = useApiDeLaAdministracion();
  const [estado, setEstado] = useState<EstadoDelReporteEnPantalla>({ fase: 'cargando' });
  const [atendiendo, setAtendiendo] = useState(false);
  const [fallaDeLaAccion, setFallaDeLaAccion] = useState<FallaDeLaAdministracion | null>(null);
  const ultima = useRef(0);
  const enCamino = useRef(false);

  const consultar = useCallback(() => {
    if (!idPublico) {
      return;
    }
    ultima.current += 1;
    const esta = ultima.current;
    consultarReporte(pedir, idPublico).then((resultado) => {
      if (esta !== ultima.current || (!resultado.ok && resultado.motivo === 'sin-sesion')) {
        return;
      }
      if (resultado.ok) {
        setEstado({ fase: 'lista', reporte: resultado.datos });
      } else {
        setEstado({ fase: resultado.motivo === 'no-existe' ? 'no-existe' : 'error', falla: resultado });
      }
    });
  }, [pedir, idPublico]);

  useEffect(() => {
    consultar();
    return () => {
      // La pantalla se cerró: ninguna respuesta en camino se pinta.
      ultima.current += 1;
    };
  }, [consultar]);

  const volverAConsultar = useCallback(() => {
    setEstado({ fase: 'cargando' });
    consultar();
  }, [consultar]);

  const atender = useCallback(async () => {
    if (!idPublico || enCamino.current) {
      return;
    }
    enCamino.current = true;
    ultima.current += 1;
    const esta = ultima.current;
    setAtendiendo(true);
    setFallaDeLaAccion(null);
    const resultado = await atenderElReporte(pedir, idPublico);
    enCamino.current = false;
    if (esta !== ultima.current) {
      return;
    }
    setAtendiendo(false);
    if (resultado.ok) {
      setEstado({ fase: 'lista', reporte: resultado.datos });
    } else if (resultado.motivo === 'no-existe') {
      setEstado({ fase: 'no-existe', falla: resultado });
    } else if (resultado.motivo !== 'sin-sesion') {
      setFallaDeLaAccion(resultado);
    }
  }, [pedir, idPublico]);

  const marcarComoAtendido = useCallback(() => {
    if (enCamino.current) {
      return;
    }
    confirmar({
      ...TEXTOS.confirmarLaAtencion,
      accion: TEXTOS.marcarComoAtendido,
      alConfirmar: () => void atender(),
    });
  }, [atender]);

  return { estado, atendiendo, fallaDeLaAccion, marcarComoAtendido, volverAConsultar };
}
