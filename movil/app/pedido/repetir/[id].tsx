// Repetir un pedido de "Mis pedidos" (openspec/changes/historial-y-calificacion, historial-E05 e historial-E19 a E23;
// NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #13, "opción de repetir pedido"). La abre "Repetir pedido" en la
// tarjeta de un pedido que ya terminó, con su id_publico y su folio.
//
// Pide al servidor lo que se copia del pedido y el perfil de hoy de su lavandería (src/pedido/repeticion.ts) y, con eso,
// empieza el pedido en curso (repetirPedido()) y pasa al paso del servicio, en lugar de esta pantalla: de ahí sigue el
// recorrido normal del pedido nuevo, con una fecha y una hora nuevas, la dirección, el resumen con el precio de hoy y el
// pago. No es un recorrido aparte: esta pantalla solo lo arma.
//
// - Si la lavandería ya no recibe pedidos (suspendida, de baja o en una plaza que ya no opera), lo dice y ofrece elegir
//   otra lavandería, en la pantalla principal (historial-E21). No empieza ningún pedido.
// - Si el pedido no existe o todavía no termina, lo dice (historial-E23). Sin conexión o con el servidor caído, el
//   mensaje general con "Intentar de nuevo".
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';

import { mensajeDeLaFalla } from '../../../src/cercanas/textos';
import { RUTA_DEL_HISTORIAL } from '../../../src/historial/rutas';
import { useAbrirComoPrimera, useRegresar } from '../../../src/navegacion/regresar';
import { repetirPedido } from '../../../src/pedido/pedidoEnCurso';
import { armarRepeticion, type FallaDeLaRepeticion } from '../../../src/pedido/repeticion';
import { RUTA_DEL_SERVICIO } from '../../../src/pedido/rutas';
import { TEXTOS_DE_LA_REPETICION as TEXTOS, yaNoRecibePedidos } from '../../../src/pedido/textos';
import { Boton } from '../../../src/piezas/Boton';
import { FallaConReintento } from '../../../src/piezas/FallaConReintento';
import { Pantalla } from '../../../src/piezas/Pantalla';
import { Parrafo } from '../../../src/piezas/Parrafo';
import { useSesion } from '../../../src/sesion/ProveedorDeSesion';
import { letra } from '../../../src/tema/letra';
import { color, espaciado, tipografia } from '../../../src/tema/theme';

type Estado =
  | { fase: 'cargando' }
  | { fase: 'no-recibe'; lavanderia: string }
  | { fase: 'error'; falla: FallaDeLaRepeticion };

export default function RepetirPedido() {
  const router = useRouter();
  const abrirComoPrimera = useAbrirComoPrimera();
  const regresar = useRegresar(RUTA_DEL_HISTORIAL);
  const { id, folio } = useLocalSearchParams<{ id: string; folio?: string }>();
  const { token } = useSesion();
  const [estado, setEstado] = useState<Estado>({ fase: 'cargando' });
  const [intento, setIntento] = useState(0);

  useEffect(() => {
    if (!token || !id) {
      return;
    }
    let vigente = true;
    armarRepeticion(token, id).then((armada) => {
      if (!vigente) {
        return;
      }
      if (!armada.ok) {
        setEstado({ fase: 'error', falla: armada });
      } else if (!armada.lavanderia) {
        setEstado({ fase: 'no-recibe', lavanderia: armada.repeticion.lavanderia.nombre });
      } else {
        repetirPedido(armada.lavanderia, armada.repeticion, folio ?? null);
        router.replace(RUTA_DEL_SERVICIO);
      }
    });
    return () => {
      vigente = false;
    };
  }, [token, id, folio, intento, router]);

  return (
    <Pantalla
      desplazable
      encabezado={{ titulo: TEXTOS.encabezado, alRegresar: regresar }}
      acciones={
        estado.fase === 'no-recibe' ? (
          <Boton onPress={() => abrirComoPrimera('/inicio')}>{TEXTOS.elegirOtraLavanderia}</Boton>
        ) : undefined
      }
    >
      {estado.fase === 'cargando' ? (
        <View style={estilos.cargando}>
          <ActivityIndicator color={color.semantico.accion} />
          <Text style={[estilos.suave, letra('cuerpo', 'regular')]}>{TEXTOS.armando}</Text>
        </View>
      ) : null}
      {estado.fase === 'no-recibe' ? (
        <Parrafo alineacion="inicio">{yaNoRecibePedidos(estado.lavanderia)}</Parrafo>
      ) : null}
      {estado.fase === 'error' ? (
        <Falla
          falla={estado.falla}
          alReintentar={() => {
            setEstado({ fase: 'cargando' });
            setIntento((antes) => antes + 1);
          }}
        />
      ) : null}
    </Pantalla>
  );
}

// Un pedido que no existe o que todavía no termina se dice sin reintento: reintentar daría lo mismo.
function Falla({ falla, alReintentar }: { falla: FallaDeLaRepeticion; alReintentar: () => void }) {
  if (falla.motivo === 'no-encontrado') {
    return <Parrafo alineacion="inicio">{TEXTOS.noEncontrado}</Parrafo>;
  }
  if (falla.motivo === 'sin-terminar') {
    return <Parrafo alineacion="inicio">{falla.mensaje}</Parrafo>;
  }
  return <FallaConReintento texto={mensajeDeLaFalla(falla)} alReintentar={alReintentar} />;
}

const estilos = StyleSheet.create({
  cargando: {
    alignItems: 'center',
    gap: espaciado[3],
    paddingVertical: espaciado[5],
  },
  suave: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.cuerpo,
  },
});
