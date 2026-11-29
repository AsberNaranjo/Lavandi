// La comparación de dos periodos (design.md del cambio administracion-en-la-app, sección 5, "Las piezas nuevas";
// administracion-app-E64): el periodo en curso frente al anterior, como la .comp de la tarjeta "Pedidos" de P7-01 de la
// Propuesta 7 de la administración (C-249), "nov." con 31 y "oct." con 24.
//
// - Dos renglones, el periodo en curso arriba y el anterior abajo; cada uno con su periodo a la izquierda, su barra y su
//   cifra a la derecha, en texto, para leerse sin el dibujo (design system, reglas transversales). El periodo en curso
//   va en el color del texto, y el anterior, en el suave.
// - Cada barra mide su cifra frente a la mayor de las dos. La del periodo en curso va sin relleno, solo con el borde del
//   color de acción, porque el periodo sigue en curso; la del anterior, llena. El borde es sólido: el punteado falla en
//   Android. Una cifra en cero no dibuja barra: su cifra ya lo dice.
// - No pone diferencia, porcentaje ni color de juicio: solo los dos periodos y sus cifras.
// - El periodo y la cifra tienen un solo ancho en los dos renglones (el de la maqueta, o el del más ancho), así las dos
//   pistas miden lo mismo y las barras se comparan. El ancho no se encoge mientras está en pantalla, como en
//   TablaComparativa.
// - Se anuncia al lector de pantalla como una imagen con cada periodo y su cifra: "noviembre 2026, hasta hoy: 31.
//   octubre 2026: 24". Dentro de una TarjetaDeCifra que se toca, el anuncio de la tarjeta lo lleva.
//
// No trae cifras ni textos propios: los periodos y sus cifras llegan por propiedades, ya escritos. No es uno de los seis
// componentes del design system: se arma con las vistas de React Native y los tokens, sin librería (ADR-0013; ADR-0022,
// alternativa 5).
import { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';

import { letra } from '../tema/letra';
import { color, espaciado, grosor, radio, tipografia } from '../tema/theme';

/** Un periodo: su nombre corto, la cifra que da el largo de su barra y cómo se escriben. */
export interface PeriodoComparado {
  /** El periodo corto, a la izquierda de su barra: "nov.". */
  etiqueta: string;
  /** La cifra que da el largo de la barra, frente a la del otro periodo. */
  valor: number;
  /** La cifra como se escribe a la derecha de la barra, si no es el número tal cual. */
  texto?: string;
  /** El periodo completo, para el lector de pantalla: "noviembre 2026, hasta hoy". */
  etiquetaCompleta?: string;
}

interface Propiedades {
  /** El periodo que sigue en curso: arriba, con la barra sin relleno. */
  enCurso: PeriodoComparado;
  /** El periodo anterior: abajo, con la barra llena. */
  anterior: PeriodoComparado;
  testID?: string;
}

type Renglon = 'en-curso' | 'anterior';
type Columna = 'periodo' | 'cifra';

/** El borde de la barra del periodo en curso, como la .comp-b-curso de P7-01. */
const BORDE_DEL_PERIODO_EN_CURSO = 2 * grosor.control;

/** El alto de la pista y de la barra: 10, como la .comp-b de P7-01. */
const ALTO_DE_LA_BARRA = espaciado[2] + BORDE_DEL_PERIODO_EN_CURSO;

/** El ancho mínimo de cada columna, como las de la .comp-f de P7-01 (30 y 24). */
const ANCHO_MINIMO: Record<Columna, number> = {
  periodo: espaciado[6],
  cifra: espaciado[5],
};

export function ComparacionDePeriodos({ enCurso, anterior, testID = 'comparacion-de-periodos' }: Propiedades) {
  const [masAnchos, setMasAnchos] = useState<Record<Columna, number>>(ANCHO_MINIMO);
  const mayor = Math.max(0, enCurso.valor, anterior.valor);
  const anuncio = [enCurso, anterior]
    .map((periodo) => `${periodo.etiquetaCompleta ?? periodo.etiqueta}: ${textoDe(periodo)}`)
    .join('. ');

  function anotarAncho(columna: Columna, ancho: number) {
    setMasAnchos((anteriores) => (ancho > anteriores[columna] ? { ...anteriores, [columna]: ancho } : anteriores));
  }

  const renglones: readonly [Renglon, PeriodoComparado][] = [
    ['en-curso', enCurso],
    ['anterior', anterior],
  ];

  return (
    <View accessible accessibilityRole="image" accessibilityLabel={anuncio} testID={testID} style={estilos.comparacion}>
      {renglones.map(([renglon, periodo]) => (
        <View key={renglon} style={estilos.renglon}>
          <Text
            testID={`periodo-${renglon}`}
            onLayout={(evento) => anotarAncho('periodo', evento.nativeEvent.layout.width)}
            style={[
              estilos.periodo,
              letra('cuerpo', 'regular'),
              renglon === 'anterior' ? estilos.periodoAnterior : null,
              { minWidth: masAnchos.periodo },
            ]}
          >
            {periodo.etiqueta}
          </Text>
          <View testID={`pista-${renglon}`} style={estilos.pista}>
            {mayor > 0 && periodo.valor > 0 ? (
              <View
                testID={`barra-${renglon}`}
                style={[
                  estilos.barra,
                  renglon === 'en-curso' ? estilos.barraEnCurso : estilos.barraLlena,
                  { width: `${(periodo.valor / mayor) * 100}%` },
                ]}
              />
            ) : null}
          </View>
          <Text
            testID={`cifra-${renglon}`}
            onLayout={(evento) => anotarAncho('cifra', evento.nativeEvent.layout.width)}
            style={[estilos.cifra, letra('cuerpo', 'fuerte'), { minWidth: masAnchos.cifra }]}
          >
            {textoDe(periodo)}
          </Text>
        </View>
      ))}
    </View>
  );
}

function textoDe({ valor, texto }: PeriodoComparado): string {
  return texto ?? String(valor);
}

// Las medidas de la .comp de P7-01: ocho entre renglones y entre columnas; la letra menor.
const estilos = StyleSheet.create({
  comparacion: {
    gap: espaciado[2],
  },
  renglon: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: espaciado[2],
  },
  periodo: {
    flexShrink: 0,
    color: color.semantico.texto,
    fontSize: tipografia.escala.menor,
  },
  periodoAnterior: {
    color: color.semantico.texto_suave,
  },
  pista: {
    flexGrow: 1,
    flexDirection: 'row',
    height: ALTO_DE_LA_BARRA,
  },
  barra: {
    height: ALTO_DE_LA_BARRA,
    borderTopRightRadius: radio.chico,
    borderBottomRightRadius: radio.chico,
  },
  barraLlena: {
    backgroundColor: color.semantico.accion,
  },
  // Sin relleno: la superficie de la tarjeta, con el borde sólido del color de acción.
  barraEnCurso: {
    backgroundColor: color.semantico.superficie,
    borderWidth: BORDE_DEL_PERIODO_EN_CURSO,
    borderColor: color.semantico.accion,
    borderStyle: 'solid',
  },
  // Los números tabulares, a la derecha, para que las cifras no bailen (design system, reglas transversales).
  cifra: {
    flexShrink: 0,
    color: color.semantico.texto,
    fontSize: tipografia.escala.menor,
    textAlign: 'right',
    fontVariant: ['tabular-nums'],
  },
});
