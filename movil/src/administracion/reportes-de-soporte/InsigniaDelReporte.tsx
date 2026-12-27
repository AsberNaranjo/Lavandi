// El estado de un reporte de Soporte, en la lista y en la ficha (administracion-app-E90 y E91): la insignia de la app
// (src/piezas/InsigniaDeEstado.tsx) en su forma cuadrada, con el color que le da el panel (ReportesSoporteTable): sin
// atender en atención y atendido en éxito. El nombre siempre va escrito: el color nunca va solo.
import { InsigniaDeEstado } from '../../piezas/InsigniaDeEstado';
import { color } from '../../tema/theme';
import type { EstadoDelReporte } from './api';
import { TEXTOS_DE_LOS_REPORTES as TEXTOS } from './textos';

const TONO: Record<EstadoDelReporte, string> = {
  recibido: color.estado.atencion,
  atendido: color.estado.exito,
};

export function InsigniaDelReporte({ estado, testID }: { estado: EstadoDelReporte; testID?: string }) {
  return (
    <InsigniaDeEstado codigo={estado} nombre={TEXTOS.estados[estado]} forma="cuadrada" tono={TONO[estado]} testID={testID} />
  );
}
