// La comisión de una lavandería, para su ficha (administracion-app-E77; tarea 24.7; design.md, sección 4, F-D01, "Con la
// Propuesta 7"; NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #5, "Porcentaje de comisión por socio o
// global."): su fila de GET /api/administracion/comisiones, por su id_publico, con la función de consulta de Comisiones
// (consultarComisiones()), sin leer la respuesta de otra forma. La ruta trae todas las lavanderías, de todas las plazas
// y en cualquier estado, y en cada una "aplica": el propio si tiene, si no el global, y null si no tiene propio y no
// hay global (servidor/app/Http/Controllers/Api/Administracion/ComisionesController.php). Cuál le aplica lo decide el
// servidor, con App\Comisiones\PorcentajesDeComision::queAplica(): la app no lo vuelve a decidir.
//
// Es una consulta cruzada, como la calificación (useCalificaciones.ts, con useConsultaCruzada()): se pide al abrir la
// ficha y al volver a verla, "Intentar de nuevo" la pide sola, y si falla, la tarjeta de la comisión va en su estado de
// error y lo demás de la ficha sigue.
import { useCallback } from 'react';

import type { PedirALaAdministracion, ResultadoDeLaAdministracion } from '../api';
import { consultarComisiones, type ComisionDeLaLavanderia } from '../comisiones/api';
import { useConsultaCruzada } from './useCalificaciones';

/** La comisión de esa lavandería, con su estado: su fila de GET comisiones, o null si no viene en ella. */
export function useComisionDeLaLavanderia(idPublico: string) {
  const consulta = useCallback(
    async (pedir: PedirALaAdministracion): Promise<ResultadoDeLaAdministracion<ComisionDeLaLavanderia | null>> => {
      const resultado = await consultarComisiones(pedir);
      if (!resultado.ok) {
        return resultado;
      }
      const suya = resultado.datos.lavanderias.find((lavanderia) => lavanderia.id_publico === idPublico);
      return { ok: true, datos: suya ?? null };
    },
    [idPublico],
  );
  return useConsultaCruzada(consulta);
}
