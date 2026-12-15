// Los dibujos provisionales de las tres informativas (bienvenida-E05 y E07), mientras EL CLIENTE no entregue sus
// imágenes (DD-081). Uno distinto por pantalla, cada uno con la idea de su texto: el teléfono con el pin (pide desde tu
// teléfono), la lavadora de carga frontal (recogemos, lavamos y entregamos) y los pasos del pedido con el actual
// resaltado (sigue tu pedido). La lavadora, el pin y el recorrido son los elementos del símbolo de la marca
// (vault/marca/decision-visual.md), sin el símbolo ni el nombre.
//
// Están hechos con vistas y los tokens de la capa semántica (ADR-0013; design-system.md, decisión 3): los tres
// ilustracion_* son Cielo, Agua y Limón, los colores que la paleta reserva para ilustración. No hay imagen de terceros
// ni archivo que licenciar. Son decorativos: el lector de pantalla los salta, porque el título y el texto de la
// informativa ya dicen lo que importa.
import type { ComponentType } from 'react';
import { StyleSheet, View } from 'react-native';

import { color, espaciado, grosor, radio } from '../tema/theme';

/** Los tres dibujos, uno por informativa. */
export type NombreDelDibujo = 'pedir' | 'recoger' | 'seguir';

// El lado del cuadro de cada dibujo: 3 × 64, el mismo de los mapas chicos de la app.
const LADO = 3 * espaciado[8];
// El trazo de los dibujos, un poco más grueso que el contorno de foco para que se lea de lejos.
const TRAZO = grosor.foco + grosor.control;

const FIGURAS: Record<NombreDelDibujo, ComponentType> = {
  pedir: Telefono,
  recoger: Lavadora,
  seguir: Pasos,
};

export function Dibujo({ nombre }: { nombre: NombreDelDibujo }) {
  const Figura = FIGURAS[nombre];
  return (
    <View
      style={estilos.espacio}
      testID={`dibujo-${nombre}`}
      accessible={false}
      accessibilityElementsHidden
      importantForAccessibility="no-hide-descendants"
    >
      <View style={estilos.cuadro}>
        <View style={estilos.circuloDeFondo} />
        <Figura />
      </View>
    </View>
  );
}

// El teléfono con un mapa y el pin de la lavandería, y el botón abajo.
function Telefono() {
  return (
    <View style={estilos.telefono}>
      <View style={estilos.pantallaDelTelefono}>
        <View style={[estilos.calle, estilos.calleHorizontal]} />
        <View style={[estilos.calle, estilos.calleVertical]} />
        <View style={estilos.pin}>
          <View style={estilos.centroDelPin} />
        </View>
      </View>
      <View style={estilos.botonDelTelefono} />
    </View>
  );
}

// La lavadora de carga frontal: el panel con sus botones y la perilla, y la puerta con el agua.
function Lavadora() {
  return (
    <View style={estilos.lavadora}>
      <View style={estilos.panel}>
        <View style={estilos.botonesDelPanel}>
          <View style={estilos.botonDelPanel} />
          <View style={estilos.botonDelPanel} />
        </View>
        <View style={estilos.perilla} />
      </View>
      <View style={estilos.puerta}>
        <View style={estilos.agua} />
        <View style={[estilos.burbuja, estilos.burbujaGrande]} />
        <View style={[estilos.burbuja, estilos.burbujaChica]} />
      </View>
    </View>
  );
}

// Los pasos del pedido en una tarjeta: dos cumplidos, el actual resaltado y dos por llegar, y dos renglones de texto.
function Pasos() {
  return (
    <View style={estilos.tarjeta}>
      <View style={estilos.riel}>
        <View style={estilos.lineaDelRiel} />
        <View style={[estilos.marca, estilos.marcaCumplida]} />
        <View style={[estilos.marca, estilos.marcaCumplida]} />
        <View style={[estilos.marca, estilos.marcaActual]} />
        <View style={estilos.marca} />
        <View style={estilos.marca} />
      </View>
      <View style={[estilos.renglon, estilos.renglonLargo]} />
      <View style={[estilos.renglon, estilos.renglonCorto]} />
    </View>
  );
}

const MARCA = espaciado[5] - espaciado[1];
const MARCA_ACTUAL = espaciado[5] + espaciado[1];
const PIN = espaciado[6] + espaciado[1];
const PUERTA = espaciado[8] + espaciado[1];

const estilos = StyleSheet.create({
  // El dibujo al centro del espacio que le deja la pantalla, como la imagen que reemplaza.
  espacio: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  cuadro: {
    width: LADO,
    height: LADO,
    alignItems: 'center',
    justifyContent: 'center',
  },
  circuloDeFondo: {
    position: 'absolute',
    top: 0,
    right: 0,
    bottom: 0,
    left: 0,
    borderRadius: radio.pildora,
    backgroundColor: color.semantico.ilustracion_fondo,
  },

  // El teléfono.
  telefono: {
    width: LADO / 2,
    height: (LADO * 3) / 4,
    padding: espaciado[2],
    gap: espaciado[2],
    borderWidth: TRAZO,
    borderColor: color.semantico.ilustracion_trazo,
    borderRadius: radio.mayor,
    backgroundColor: color.semantico.superficie,
  },
  pantallaDelTelefono: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
    borderRadius: radio.medio,
    backgroundColor: color.semantico.ilustracion_fondo,
  },
  calle: {
    position: 'absolute',
    backgroundColor: color.semantico.superficie,
  },
  calleHorizontal: {
    left: 0,
    right: 0,
    top: '62%',
    height: espaciado[1],
  },
  calleVertical: {
    top: 0,
    bottom: 0,
    left: '30%',
    width: espaciado[1],
  },
  // La gota del pin: un cuadro con tres esquinas redondas, girado para que la punta quede abajo.
  pin: {
    width: PIN,
    height: PIN,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: espaciado[3],
    borderTopLeftRadius: radio.pildora,
    borderTopRightRadius: radio.pildora,
    borderBottomLeftRadius: radio.pildora,
    borderWidth: grosor.foco,
    borderColor: color.semantico.ilustracion_trazo,
    backgroundColor: color.semantico.ilustracion_acento,
    transform: [{ rotate: '45deg' }],
  },
  centroDelPin: {
    width: espaciado[3],
    height: espaciado[3],
    borderRadius: radio.pildora,
    backgroundColor: color.semantico.superficie,
  },
  botonDelTelefono: {
    height: espaciado[3],
    borderRadius: radio.pildora,
    backgroundColor: color.semantico.ilustracion_trazo,
  },

  // La lavadora.
  lavadora: {
    width: (LADO * 9) / 16,
    height: (LADO * 2) / 3,
    alignItems: 'center',
    borderWidth: TRAZO,
    borderColor: color.semantico.ilustracion_trazo,
    borderRadius: radio.grande,
    backgroundColor: color.semantico.superficie,
  },
  panel: {
    alignSelf: 'stretch',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: espaciado[2],
    height: espaciado[5],
    borderBottomWidth: TRAZO,
    borderBottomColor: color.semantico.ilustracion_trazo,
  },
  botonesDelPanel: {
    flexDirection: 'row',
    gap: espaciado[1],
  },
  botonDelPanel: {
    width: espaciado[2],
    height: espaciado[2],
    borderRadius: radio.pildora,
    backgroundColor: color.semantico.ilustracion_trazo,
  },
  perilla: {
    width: espaciado[3],
    height: espaciado[3],
    borderRadius: radio.pildora,
    borderWidth: grosor.control,
    borderColor: color.semantico.ilustracion_trazo,
    backgroundColor: color.semantico.ilustracion_acento,
  },
  puerta: {
    width: PUERTA,
    height: PUERTA,
    marginTop: espaciado[3],
    overflow: 'hidden',
    borderWidth: TRAZO,
    borderColor: color.semantico.ilustracion_trazo,
    borderRadius: radio.pildora,
    backgroundColor: color.semantico.ilustracion_fondo,
  },
  agua: {
    position: 'absolute',
    left: 0,
    right: 0,
    bottom: 0,
    height: '45%',
    backgroundColor: color.semantico.ilustracion_trazo,
  },
  burbuja: {
    position: 'absolute',
    borderRadius: radio.pildora,
    borderWidth: grosor.control,
    borderColor: color.semantico.superficie,
  },
  burbujaGrande: {
    width: espaciado[3],
    height: espaciado[3],
    top: espaciado[3],
    left: espaciado[4],
  },
  burbujaChica: {
    width: espaciado[2],
    height: espaciado[2],
    top: espaciado[5],
    right: espaciado[4],
  },

  // Los pasos.
  tarjeta: {
    width: (LADO * 13) / 16,
    padding: espaciado[3],
    gap: espaciado[2],
    borderWidth: TRAZO,
    borderColor: color.semantico.ilustracion_trazo,
    borderRadius: radio.grande,
    backgroundColor: color.semantico.superficie,
  },
  riel: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    height: MARCA_ACTUAL,
    marginBottom: espaciado[1],
  },
  lineaDelRiel: {
    position: 'absolute',
    left: MARCA / 2,
    right: MARCA / 2,
    height: grosor.foco,
    backgroundColor: color.semantico.ilustracion_trazo,
  },
  marca: {
    width: MARCA,
    height: MARCA,
    borderRadius: radio.pildora,
    borderWidth: grosor.foco,
    borderColor: color.semantico.ilustracion_trazo,
    backgroundColor: color.semantico.superficie,
  },
  marcaCumplida: {
    backgroundColor: color.semantico.ilustracion_trazo,
  },
  marcaActual: {
    width: MARCA_ACTUAL,
    height: MARCA_ACTUAL,
    backgroundColor: color.semantico.ilustracion_acento,
  },
  renglon: {
    height: espaciado[2],
    borderRadius: radio.pildora,
    backgroundColor: color.semantico.ilustracion_fondo,
  },
  renglonLargo: {
    width: '90%',
  },
  renglonCorto: {
    width: '60%',
  },
});
