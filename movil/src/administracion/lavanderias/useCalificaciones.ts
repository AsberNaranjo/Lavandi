// La calificación de cada lavandería, para la lista y la ficha de la administración (administracion-app-E76 y E77;
// tareas 24.6 y 24.7; design.md, sección 4, F-D01, "Con la Propuesta 7"): la fila de cada una en el ranking de
// GET /api/administracion/indicadores/socios (F-I07; NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5, Socios), por su
// id_publico. El ranking trae toda lavandería que no se borró, también la de baja, y no depende del rango
// (servidor/app/Indicadores/RankingDeLavanderias.php:11-16): se pide sin filtros, con la función de consulta de los
// indicadores (consultarIndicadores()), sin leer la respuesta de otra forma.
//
// Es una consulta cruzada: un dato más de la pantalla (design.md, F-D01). Si falla, la lista va sin la línea de la
// calificación y la ficha pone su tarjeta en su estado de error; lo demás sigue. useConsultaCruzada() es la forma de
// las dos consultas cruzadas de las lavanderías, esta y la de la comisión (useComisionDeLaLavanderia.ts):
//
// - se pide al abrir la pantalla y cada vez que vuelve a verse, como la lista y la ficha (useFocusEffect de expo-router),
//   sin consulta periódica: el contrato pide "en tiempo real" solo el monitoreo (ADR-0007). Mientras llega la nueva, se
//   queda la que había;
// - "Intentar de nuevo" la vuelve a pedir sola, sin tocar las demás (reconsultar());
// - cada consulta lleva su número, y solo la respuesta de la última se pinta;
// - un 401 lo atiende el cliente del módulo, que ya llevó al inicio de sesión: no hay nada que mostrar.
//
// La app no calcula ninguna cifra: el promedio, el lugar y el semáforo con su texto los da el servidor.
import { useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';

import {
  useApiDeLaAdministracion,
  type FallaDeLaAdministracion,
  type PedirALaAdministracion,
  type ResultadoDeLaAdministracion,
} from '../api';
import { AGRUPACIONES, consultarIndicadores, type LavanderiaDelRanking } from '../indicadores/api';

/** cargando: se pide al servidor; lista: llegó; error: no llegó. */
export type EstadoDeLaConsultaCruzada<T> =
  | { fase: 'cargando' }
  | { fase: 'lista'; datos: T }
  | { fase: 'error'; falla: FallaDeLaAdministracion };

/**
 * Una consulta cruzada de las pantallas de las lavanderías, con su estado: se pide al abrir y al volver a verse, y
 * reconsultar() la vuelve a pedir sola, desde "cargando". La consulta recibe el cliente del módulo.
 */
export function useConsultaCruzada<T>(
  consulta: (pedir: PedirALaAdministracion) => Promise<ResultadoDeLaAdministracion<T>>,
) {
  const pedir = useApiDeLaAdministracion();
  const [estado, setEstado] = useState<EstadoDeLaConsultaCruzada<T>>({ fase: 'cargando' });
  // El número de la última consulta: la respuesta de una anterior ya no se pinta.
  const ultima = useRef(0);
  // Después de un 401 la pantalla ya no está: lo que llega tarde no se pinta.
  const montada = useRef(true);
  useEffect(() => {
    montada.current = true;
    return () => {
      montada.current = false;
    };
  }, []);

  const consultar = useCallback(async () => {
    const numero = ++ultima.current;
    const resultado = await consulta(pedir);
    if (!montada.current || numero !== ultima.current || (!resultado.ok && resultado.motivo === 'sin-sesion')) {
      return;
    }
    setEstado(resultado.ok ? { fase: 'lista', datos: resultado.datos } : { fase: 'error', falla: resultado });
  }, [consulta, pedir]);

  useFocusEffect(
    useCallback(() => {
      void consultar();
    }, [consultar]),
  );

  const reconsultar = useCallback(() => {
    setEstado({ fase: 'cargando' });
    void consultar();
  }, [consultar]);

  return { estado, reconsultar };
}

/** El ranking de las lavanderías de GET indicadores/socios, sin filtros: no depende del rango. */
async function consultarElRanking(
  pedir: PedirALaAdministracion,
): Promise<ResultadoDeLaAdministracion<LavanderiaDelRanking[]>> {
  // La agrupación solo va en la categoría geográfica; aquí no viaja.
  const resultado = await consultarIndicadores(pedir, 'socios', null, AGRUPACIONES[0]);
  if (!resultado.ok) {
    return resultado;
  }
  // La respuesta es la de la categoría que se pidió (leerRespuesta() de los indicadores); otra, fuera del contrato.
  return resultado.datos.categoria === 'socios'
    ? { ok: true, datos: resultado.datos.indicadores.calificacion_por_lavanderia.lavanderias }
    : { ok: false, motivo: 'servidor' };
}

/** El ranking de las lavanderías, con su estado (administracion-app-E76 y E77). */
export function useCalificaciones() {
  return useConsultaCruzada(consultarElRanking);
}

/** La fila del ranking de esa lavandería, por su id_publico; null si no viene en él. */
export function calificacionDe(
  ranking: readonly LavanderiaDelRanking[],
  idPublico: string,
): LavanderiaDelRanking | null {
  return ranking.find((fila) => fila.id_publico === idPublico) ?? null;
}
