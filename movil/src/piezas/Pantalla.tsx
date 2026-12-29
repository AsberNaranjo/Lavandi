// El marco de una pantalla: fondo y márgenes del design system, dentro del área segura del teléfono. Con la composición
// de las imágenes de la Propuesta 04 (C-230): el encabezado con regreso y título arriba, si la pantalla lo lleva; el
// contenido con el margen del mock; y, si los hay, los botones fijos abajo, a todo lo ancho.
// Las de formulario son desplazables, para que el teclado no tape los campos ni el botón (registro-E04).
//
// El teclado (UX-01 de la reauditoría del 2026-12-08; E11 de la prueba como cliente nuevo del 2026-12-15): con la app de
// borde a borde, Android ya no achica la ventana cuando sale el teclado, así que el campo con el foco quedaba debajo.
// Ahora, en las dos plataformas:
// - todo el marco va en un KeyboardAvoidingView con "padding": lo que queda a la vista termina donde empieza el
//   teclado, y los botones fijos suben con él;
// - en las desplazables, cuando sale el teclado, y cada vez que el desplazamiento cambia de alto con el teclado abierto,
//   la pantalla se recorre lo justo para que el campo con el foco quede encima del teclado, con un margen.
//
// Y si el contenido se achica con la pantalla ya recorrida, como la lista del repartidor al entregar su último pedido,
// regresa hasta donde queda contenido: Android la dejaba recorrida, con el título fuera de la vista.
//
// En una tableta, la pantalla que lo pide pone su contenido y sus botones fijos en una columna centrada de lectura; el
// encabezado sigue a todo el ancho, como una barra (C-314 y C-318; openspec/changes/pedidos-de-la-lavanderia/design.md,
// "La tableta"). En un celular no cambia nada.
import { useEffect, useMemo, useRef, type ComponentRef, type ReactNode, type Ref } from 'react';
import {
  Keyboard,
  KeyboardAvoidingView,
  ScrollView,
  StyleSheet,
  TextInput,
  View,
  type LayoutChangeEvent,
  type NativeScrollEvent,
  type NativeSyntheticEvent,
  type ViewStyle,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { ANCHO_DE_LECTURA, usePantallaAncha } from '../tema/ancho';
import { color, espaciado } from '../tema/theme';
import { Encabezado } from './Encabezado';

interface Props {
  children: ReactNode;
  testID?: string;
  /** Alineación vertical del contenido. */
  justificar?: ViewStyle['justifyContent'];
  /** Si el contenido se desplaza: las pantallas con campos de texto. */
  desplazable?: boolean;
  /** El encabezado con el título y, si hay a dónde, "‹ Atrás": registro, inicio de sesión y recuperación. */
  encabezado?: { titulo: string; alRegresar?: () => void };
  /** Los botones fijos abajo, fuera del contenido: la bienvenida y las informativas. */
  acciones?: ReactNode;
  /** El desplazamiento de una pantalla desplazable, para llevar la vista a un campo, como al primero con error (C-295). */
  desplazamiento?: Ref<ComponentRef<typeof ScrollView>>;
  /** En una tableta, el contenido y los botones fijos en una columna centrada de lectura (C-314). */
  columnaDeLectura?: boolean;
  /** La barra inferior del Módulo A, debajo de todo y con su propia área segura (src/piezas/BarraInferior.tsx). */
  barra?: ReactNode;
  /** El contenido, sin márgenes ni separación: el mapa de la pantalla principal llega a las orillas. */
  alBorde?: boolean;
}

// Lo que queda entre el campo con el foco y el borde de arriba del teclado.
const MARGEN_SOBRE_EL_TECLADO = espaciado[4];

/** Pone el mismo componente en la ref de la pantalla y en la que le pasaron, sea objeto o función. */
function enLasDos<T>(propia: { current: T | null }, ajena: Ref<T> | undefined) {
  return (componente: T | null) => {
    propia.current = componente;
    if (typeof ajena === 'function') {
      ajena(componente);
    } else if (ajena) {
      ajena.current = componente;
    }
  };
}

/**
 * En una pantalla desplazable, lleva el campo con el foco encima del teclado y no deja el contenido recorrido más allá de
 * su final. Devuelve lo que necesita del desplazamiento: su ref, su posición, su alto y el de su contenido.
 */
function useDesplazamiento(activo: boolean) {
  const desplazamiento = useRef<ComponentRef<typeof ScrollView> | null>(null);
  const desplazado = useRef(0);
  const altoDeLaVista = useRef(0);
  // Dónde empieza el teclado, en la ventana; null sin teclado.
  const arribaDelTeclado = useRef<number | null>(null);

  function llevarAlCampo() {
    const arriba = arribaDelTeclado.current;
    const campo = TextInput.State.currentlyFocusedInput();
    if (arriba === null || !campo || !desplazamiento.current) {
      return;
    }
    campo.measureInWindow((_x, y, _ancho, alto) => {
      const abajoDelCampo = y + alto + MARGEN_SOBRE_EL_TECLADO;
      if (abajoDelCampo > arriba) {
        desplazamiento.current?.scrollTo({ y: desplazado.current + abajoDelCampo - arriba, animated: true });
      }
    });
  }

  useEffect(() => {
    if (!activo) {
      return;
    }
    const alSalir = Keyboard.addListener('keyboardDidShow', ({ endCoordinates }) => {
      arribaDelTeclado.current = endCoordinates.screenY;
      llevarAlCampo();
    });
    const alIrse = Keyboard.addListener('keyboardDidHide', () => {
      arribaDelTeclado.current = null;
    });
    return () => {
      alSalir.remove();
      alIrse.remove();
    };
  }, [activo]);

  return {
    desplazamiento,
    alDesplazar: ({ nativeEvent }: NativeSyntheticEvent<NativeScrollEvent>) => {
      desplazado.current = nativeEvent.contentOffset.y;
    },
    // Con el teclado abierto, el desplazamiento se achica cuando el marco le deja lugar: ahí ya cabe recorrerlo.
    alCambiarDeAlto: ({ nativeEvent }: LayoutChangeEvent) => {
      altoDeLaVista.current = nativeEvent.layout.height;
      llevarAlCampo();
    },
    alCambiarElContenido: (_ancho: number, alto: number) => {
      const final = Math.max(0, alto - altoDeLaVista.current);
      if (desplazado.current > final) {
        desplazamiento.current?.scrollTo({ y: final, animated: false });
      }
    },
  };
}

export function Pantalla({
  children,
  testID,
  justificar = 'flex-start',
  desplazable = false,
  encabezado,
  acciones,
  desplazamiento,
  columnaDeLectura = false,
  barra,
  alBorde = false,
}: Props) {
  const propio = useDesplazamiento(desplazable);
  const enColumna = usePantallaAncha() && columnaDeLectura;
  // La misma función en cada vista, para que React no vacíe y vuelva a llenar las dos refs cada vez.
  const propia = propio.desplazamiento;
  const refDelDesplazamiento = useMemo(() => enLasDos(propia, desplazamiento), [propia, desplazamiento]);
  const contenido = (
    <View
      style={[
        alBorde ? null : estilos.contenido,
        encabezado ? estilos.bajoElEncabezado : null,
        desplazable ? estilos.crece : estilos.ocupa,
        enColumna ? estilos.columna : null,
        { justifyContent: justificar },
      ]}
      testID="contenido"
    >
      {children}
    </View>
  );

  return (
    <SafeAreaView edges={barra ? ['top', 'left', 'right'] : undefined} style={estilos.marco} testID={testID}>
      <KeyboardAvoidingView behavior="padding" style={estilos.ocupa} testID="sobre-el-teclado">
        {encabezado ? <Encabezado titulo={encabezado.titulo} alRegresar={encabezado.alRegresar} /> : null}
        {desplazable ? (
          <ScrollView
            ref={refDelDesplazamiento}
            testID="desplazamiento"
            style={estilos.ocupa}
            contentContainerStyle={estilos.crece}
            keyboardShouldPersistTaps="handled"
            onScroll={propio.alDesplazar}
            scrollEventThrottle={16}
            onLayout={propio.alCambiarDeAlto}
            onContentSizeChange={propio.alCambiarElContenido}
          >
            {contenido}
          </ScrollView>
        ) : (
          contenido
        )}
        {acciones ? (
          <View style={[estilos.acciones, enColumna ? estilos.columna : null]} testID="acciones">
            {acciones}
          </View>
        ) : null}
      </KeyboardAvoidingView>
      {barra}
    </SafeAreaView>
  );
}

const estilos = StyleSheet.create({
  marco: {
    flex: 1,
    backgroundColor: color.semantico.fondo,
  },
  ocupa: {
    flex: 1,
  },
  crece: {
    flexGrow: 1,
  },
  contenido: {
    paddingHorizontal: espaciado[4],
    paddingVertical: espaciado[5],
    gap: espaciado[4],
  },
  columna: {
    width: '100%',
    maxWidth: ANCHO_DE_LECTURA,
    alignSelf: 'center',
  },
  bajoElEncabezado: {
    paddingTop: espaciado[3],
  },
  acciones: {
    paddingHorizontal: espaciado[4],
    paddingTop: espaciado[3],
    paddingBottom: espaciado[4],
    gap: espaciado[2],
  },
});
