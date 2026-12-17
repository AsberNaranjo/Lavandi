// La espera "Procesando pago" del cobro (openspec/changes/pago, pago-E08 y pago-E33), por el id_publico del cobro que dio
// el checkout. La abre la pantalla de pago al volver la persona del checkout, o el enlace de regreso si abre la app
// (app/+native-intent.tsx). Regresar del checkout no confirma nada (pago-E07): lo confirma el servidor.
//
// - Mientras el cobro sigue pendiente y su pago va en camino, "Procesando pago", y lo consulta cada 5 segundos
//   (src/pago/useEsperaDelCobro.ts).
// - Cuando el servidor lo da por pagado, abre la confirmación del pedido con su folio (confirmacion-E09) en su lugar.
// - Cuando informa que el intento se rechazó, vuelve a la pantalla de pago del pedido, que lo dice y vuelve a intentar
//   con el mismo cobro (pago-E04).
// - Cuando la pasarela dice que la persona no completó el pago (cerró la página de pago o venció), "No se completó el
//   pago" con "Intentar de nuevo", que abre la pantalla de pago del pedido (pago-E33).
// - Cuando dice que la persona eligió OXXO y su ficha espera el pago, "Tu ficha de OXXO está lista", con "Ver mi ficha",
//   que la vuelve a abrir, y lo que pasa después: el pedido se confirma al pagarla en la tienda (pago-E12 y pago-E33).
// - A los 3 minutos sin respuesta, deja de esperar: el pago sigue en revisión y "Volver a consultar" espera de nuevo.
// - Si el cobro no existe o ya no se puede pagar, lo dice y deja de consultar.
//
// La composición es la de la espera del mock A10, sin el nombre de la pasarela (ADR-0024).
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect } from 'react';
import { ActivityIndicator, StyleSheet, View } from 'react-native';

import { mensajeDeLaFalla } from '../../../../src/cercanas/textos';
import type { Falla } from '../../../../src/configuracion/api';
import { RUTA_DEL_HISTORIAL } from '../../../../src/historial/rutas';
import { useRegresar } from '../../../../src/navegacion/regresar';
import { rutaDelPagoRechazado } from '../../../../src/pago/rutas';
import { TEXTOS_DE_LA_ESPERA, TEXTOS_DEL_PAGO } from '../../../../src/pago/textos';
import { useEsperaDelCobro, type FaseDeLaEspera } from '../../../../src/pago/useEsperaDelCobro';
import { usePagoDelPedido } from '../../../../src/pago/usePagoDelPedido';
import { rutaDeLaConfirmacion, rutaDelPago } from '../../../../src/pedido/rutas';
import { Boton } from '../../../../src/piezas/Boton';
import { MensajeDeError } from '../../../../src/piezas/MensajeDeError';
import { Pantalla } from '../../../../src/piezas/Pantalla';
import { Presentacion } from '../../../../src/piezas/Presentacion';
import { color, espaciado } from '../../../../src/tema/theme';

export default function ProcesandoPago() {
  const { cobro } = useLocalSearchParams<{ cobro: string }>();
  const router = useRouter();
  const regresar = useRegresar('/inicio');
  const { espera, falla, volverAConsultar } = useEsperaDelCobro(cobro);
  const pedido = 'pedido' in espera ? espera.pedido : undefined;
  // "Ver mi ficha" abre otra vez el checkout del mismo cobro, que es la página de la ficha, y al volver sigue esperando.
  const ficha = usePagoDelPedido(pedido, undefined, volverAConsultar);

  // El resultado lo muestra la pantalla que sigue, en lugar de la espera.
  useEffect(() => {
    if (espera.fase === 'pagado') {
      router.replace(rutaDeLaConfirmacion(espera.pedido));
    } else if (espera.fase === 'rechazado') {
      router.replace(rutaDelPagoRechazado(espera.pedido));
    }
  }, [espera, router]);

  const procesando = espera.fase === 'esperando' || espera.fase === 'pagado' || espera.fase === 'rechazado';

  return (
    <Pantalla
      encabezado={{ titulo: TEXTOS_DEL_PAGO.encabezado, alRegresar: regresar }}
      acciones={
        CON_ACCIONES.includes(espera.fase) ? (
          <Acciones espera={espera} ficha={ficha} volverAConsultar={volverAConsultar} />
        ) : undefined
      }
    >
      {procesando ? (
        <>
          <Presentacion
            titulo={TEXTOS_DE_LA_ESPERA.procesando}
            texto={TEXTOS_DE_LA_ESPERA.esperamos}
            alineacion="inicio"
          />
          <View style={estilos.indicador}>
            <ActivityIndicator color={color.semantico.accion} />
          </View>
        </>
      ) : null}
      {espera.fase === 'en-revision' ? (
        <Presentacion titulo={TEXTOS_DE_LA_ESPERA.enRevision} texto={TEXTOS_DE_LA_ESPERA.todaviaNo} alineacion="inicio" />
      ) : null}
      {espera.fase === 'sin-completar' ? (
        <Presentacion
          titulo={TEXTOS_DE_LA_ESPERA.sinCompletar}
          texto={TEXTOS_DE_LA_ESPERA.sinCompletarTexto}
          alineacion="inicio"
        />
      ) : null}
      {espera.fase === 'pago-en-tienda' ? (
        <Presentacion titulo={TEXTOS_DE_LA_ESPERA.fichaLista} texto={TEXTOS_DE_LA_ESPERA.fichaListaTexto} alineacion="inicio" />
      ) : null}
      <MensajeDeError texto={mensajeDeLaEspera(espera, falla)} />
    </Pantalla>
  );
}

// Los resultados que dejan de esperar en esta misma pantalla, con sus botones.
const CON_ACCIONES: readonly FaseDeLaEspera['fase'][] = ['en-revision', 'sin-completar', 'pago-en-tienda'];

interface PropiedadesDeLasAcciones {
  espera: FaseDeLaEspera;
  ficha: ReturnType<typeof usePagoDelPedido>;
  volverAConsultar: () => void;
}

// Los botones de cada resultado que no lleva a otra pantalla.
function Acciones({ espera, ficha, volverAConsultar }: PropiedadesDeLasAcciones) {
  const router = useRouter();
  switch (espera.fase) {
    case 'en-revision':
      return <Boton onPress={volverAConsultar}>{TEXTOS_DE_LA_ESPERA.volverAConsultar}</Boton>;
    case 'sin-completar':
      return (
        <>
          <Boton onPress={() => router.replace(rutaDelPago(espera.pedido))}>{TEXTOS_DE_LA_ESPERA.intentarDeNuevo}</Boton>
          <Boton variante="secundario" onPress={() => router.replace(RUTA_DEL_HISTORIAL)}>
            {TEXTOS_DE_LA_ESPERA.verMisPedidos}
          </Boton>
        </>
      );
    case 'pago-en-tienda':
      return (
        <>
          <MensajeDeError texto={ficha.mensaje} />
          <Boton ocupado={ficha.ocupado} onPress={() => void ficha.pagar()}>
            {TEXTOS_DE_LA_ESPERA.verMiFicha}
          </Boton>
          <Boton variante="secundario" onPress={() => router.replace(RUTA_DEL_HISTORIAL)}>
            {TEXTOS_DE_LA_ESPERA.verMisPedidos}
          </Boton>
        </>
      );
    default:
      return null;
  }
}

// El cobro que no existe o que ya no se paga; mientras se espera, la falla de la última consulta.
function mensajeDeLaEspera({ fase }: FaseDeLaEspera, falla: Falla | null): string | undefined {
  if (fase === 'no-encontrado') {
    return TEXTOS_DE_LA_ESPERA.noEncontrado;
  }
  if (fase === 'ya-no-se-puede') {
    return TEXTOS_DE_LA_ESPERA.yaNoSePuedePagar;
  }
  return falla ? mensajeDeLaFalla(falla) : undefined;
}

const estilos = StyleSheet.create({
  indicador: {
    alignItems: 'flex-start',
    paddingVertical: espaciado[3],
  },
});
