// El mapa nativo con las lavanderías cercanas (cercanas-E01, E02, E04 y E12). Es react-native-maps sin proveedor
// (ADR-0009): sin provider, la librería usa MapKit en iPhone y Google Maps en Android. No se le pasa provider en ningún
// caso, ni se fija Google en iPhone. Lleva un pin por lavandería y se abre centrado en el punto de la consulta.
// Si la compilación de Android no trae la llave de Google Maps, el mapa es el alterno, con un marcador por lavandería
// que al tocarse la elige igual (src/cercanas/mapa.ts; ADR-0009, adenda del 2026-12-14). En lugar de showsUserLocation
// lleva el punto de la persona en el centro, que es su ubicación (cercanas-E04); no la sigue si se mueve.
import MapView, { Marker, type Region } from 'react-native-maps';
import { StyleSheet } from 'react-native';

import { MapaAlterno } from '../mapa-alterno/MapaAlterno';
import { vistaAlrededorDe, type FiguraDelMapa } from '../mapa-alterno/pagina';
import { TEXTOS_DEL_MAPA_ALTERNO } from '../mapa-alterno/textos';
import { color } from '../tema/theme';
import type { LavanderiaCercana, Punto } from './api';
import { mapaDeLaApp } from './mapa';

// Cuánto abarca el mapa al abrirse, en grados de latitud y de longitud: unos 5 km alrededor del punto. Lo que se
// muestra no cambia la consulta, que hace el servidor.
const ABARCA_EN_GRADOS = 0.05;

// Lo que dice el lector de pantalla del mapa.
const ETIQUETA = 'Mapa de lavanderías cercanas';

interface Propiedades {
  centro: Punto;
  lavanderias: LavanderiaCercana[];
  /** Al tocar el pin de una lavandería, con su id_publico. */
  alElegir: (idPublico: string) => void;
}

function regionAlrededorDe({ latitud, longitud }: Punto): Region {
  return { latitude: latitud, longitude: longitud, latitudeDelta: ABARCA_EN_GRADOS, longitudeDelta: ABARCA_EN_GRADOS };
}

export function MapaDeLavanderias({ centro, lavanderias, alElegir }: Propiedades) {
  if (mapaDeLaApp() === 'alterno') {
    const marcadores: FiguraDelMapa[] = [
      { tipo: 'ubicacion', punto: [centro.latitud, centro.longitud], etiqueta: TEXTOS_DEL_MAPA_ALTERNO.estasAqui },
      ...lavanderias.map(
        (lavanderia): FiguraDelMapa => ({
          tipo: 'marcador',
          id: lavanderia.id_publico,
          punto: [lavanderia.latitud, lavanderia.longitud],
          etiqueta: lavanderia.nombre,
          relleno: 'lleno',
        }),
      ),
    ];
    return (
      <MapaAlterno
        testID="mapa"
        style={estilos.mapa}
        vista={vistaAlrededorDe([centro.latitud, centro.longitud], ABARCA_EN_GRADOS)}
        accessibilityLabel={ETIQUETA}
        figuras={marcadores}
        // Solo se elige una lavandería de la lista: un id que no es de ella se descarta.
        alTocar={(id) => {
          if (lavanderias.some((lavanderia) => lavanderia.id_publico === id)) {
            alElegir(id);
          }
        }}
      />
    );
  }

  return (
    <MapView
      testID="mapa"
      style={estilos.mapa}
      initialRegion={regionAlrededorDe(centro)}
      showsUserLocation
      accessibilityLabel={ETIQUETA}
    >
      {lavanderias.map((lavanderia) => (
        <Marker
          key={lavanderia.id_publico}
          testID={`pin-${lavanderia.id_publico}`}
          coordinate={{ latitude: lavanderia.latitud, longitude: lavanderia.longitud }}
          pinColor={color.semantico.accion}
          accessibilityLabel={lavanderia.nombre}
          onPress={() => alElegir(lavanderia.id_publico)}
        />
      ))}
    </MapView>
  );
}

const estilos = StyleSheet.create({
  mapa: {
    flex: 1,
  },
});
