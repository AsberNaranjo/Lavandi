// "Elige tu lavandería": la lista de lavanderías cercanas que abre "Pedido nuevo" en la pantalla principal, primer paso
// del pedido (cercanas-E15). Cada lavandería va en su tarjeta, que abre su perfil (cercanas-E12); sin ninguna, lo dice
// igual que la pantalla principal (cercanas-E14 y E26). Consulta con el punto que le pasa la pantalla principal; si se
// abre sin él, lo busca igual que ella (cercanas-E03 y E04). El servidor la limita igual: solo las de la plaza cuya
// zona contiene el punto (cercanas-E08; C-293).
//
// Arriba, los filtros de distancia y calificación, con los cortes de la configuración (cercanas-E21), y el de
// disponibilidad (cercanas-E19, lectura provisional de DD-083: el servidor decide cuál está disponible): la lista
// muestra lo que el servidor devuelve con ellos, y si no queda ninguna lo dice y ofrece "Quitar filtros", que quita los
// tres. Los filtros se ven cuando ya hay un punto con qué consultar, salvo si el punto está fuera de la zona de
// servicio: ahí no hay nada que filtrar, y la lista dice que no hay servicio (cercanas-E23).
//
// El título, el encabezado con "Regresar" y los filtros son los del tablero "Búsqueda" de la Propuesta 5 corregida
// (C-233) y la imagen a04-busqueda de la Propuesta 04. De ese tablero no entran la búsqueda por nombre ni el orden, que
// quedaron fuera del contrato (DD-136).
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';

import { AvisoDeLaBusqueda } from '../../src/cercanas/AvisoDeLaBusqueda';
import { FiltrosDeLaBusqueda } from '../../src/cercanas/FiltrosDeLaBusqueda';
import { puntoDeLosParametros, rutaDelPerfil, type ParametrosDeLaLista } from '../../src/cercanas/rutas';
import { detalleDeLavanderia, mensajeDeLaFalla, TEXTOS, textoSinLavanderias } from '../../src/cercanas/textos';
import { useLavanderiasCercanas } from '../../src/cercanas/useLavanderiasCercanas';
import { useRegresar } from '../../src/navegacion/regresar';
import { Boton } from '../../src/piezas/Boton';
import { FallaConReintento } from '../../src/piezas/FallaConReintento';
import { Pantalla } from '../../src/piezas/Pantalla';
import { Parrafo } from '../../src/piezas/Parrafo';
import { TarjetaDeLavanderia } from '../../src/piezas/TarjetaDeLavanderia';

export default function ElegirLavanderia() {
  const router = useRouter();
  const regresar = useRegresar('/inicio');
  const parametros = useLocalSearchParams<Record<keyof ParametrosDeLaLista, string>>();
  const [distanciaMaximaMetros, setDistanciaMaximaMetros] = useState<number | null>(null);
  const [calificacionMinima, setCalificacionMinima] = useState<number | null>(null);
  const [soloDisponibles, setSoloDisponibles] = useState(false);
  const { estado, permitir, reintentar } = useLavanderiasCercanas(puntoDeLosParametros(parametros), {
    distanciaMaximaMetros,
    calificacionMinima,
    soloDisponibles,
  });

  const conFiltros = distanciaMaximaMetros !== null || calificacionMinima !== null || soloDisponibles;
  const vacia = estado.fase === 'lista' && estado.lavanderias.length === 0;
  const fueraDeZona = estado.fase === 'lista' && estado.enZonaDeServicio === false;
  // Sin filtros, o fuera de la zona, la lista vacía es el estado vacío; con filtros en la zona, es que ninguna
  // coincide.
  const sinLavanderias = vacia && (!conFiltros || fueraDeZona);
  const sinCoincidencias = vacia && conFiltros && !fueraDeZona;

  function quitarFiltros() {
    setDistanciaMaximaMetros(null);
    setCalificacionMinima(null);
    setSoloDisponibles(false);
  }

  return (
    <Pantalla desplazable encabezado={{ titulo: TEXTOS.tituloDeLaLista, alRegresar: regresar }}>
      {'punto' in estado && !fueraDeZona ? (
        <FiltrosDeLaBusqueda
          distanciaMaximaMetros={distanciaMaximaMetros}
          calificacionMinima={calificacionMinima}
          soloDisponibles={soloDisponibles}
          alCambiarDistancia={setDistanciaMaximaMetros}
          alCambiarCalificacion={setCalificacionMinima}
          alCambiarDisponibilidad={setSoloDisponibles}
        />
      ) : null}
      {sinLavanderias ? (
        <Parrafo alineacion="inicio">{textoSinLavanderias(estado.enZonaDeServicio)}</Parrafo>
      ) : null}
      {sinCoincidencias ? (
        <>
          <Parrafo alineacion="inicio">{TEXTOS.sinCoincidencias}</Parrafo>
          <Boton variante="secundario" onPress={quitarFiltros}>
            {TEXTOS.quitarFiltros}
          </Boton>
        </>
      ) : null}
      {estado.fase === 'lista'
        ? estado.lavanderias.map((lavanderia) => (
            <TarjetaDeLavanderia
              key={lavanderia.id_publico}
              testID={`tarjeta-${lavanderia.id_publico}`}
              nombre={lavanderia.nombre}
              detalle={detalleDeLavanderia(lavanderia)}
              alTocar={() => router.push(rutaDelPerfil(lavanderia.id_publico))}
            />
          ))
        : null}
      {estado.fase === 'error' ? (
        <FallaConReintento texto={mensajeDeLaFalla(estado.falla)} alReintentar={reintentar} />
      ) : null}
      <AvisoDeLaBusqueda estado={estado} permitir={permitir} reintentar={reintentar} />
    </Pantalla>
  );
}
