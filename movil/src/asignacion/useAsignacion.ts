// La asignación de un pedido a un repartidor, la misma en la administración y en la lavandería (repartidor-E38 a E41):
// consulta el pedido con los repartidores que se le pueden asignar y, al elegir uno, pide antes la confirmación, con el
// folio y el nombre (src/piezas/confirmar.ts), y manda la asignación. Mientras la manda, no manda otra: un doble toque
// no asigna dos veces, y el servidor tampoco duplica la oferta (repartidor-E39).
//
// Con la respuesta, avisa a la pantalla, que regresa a la lista de pedidos; la lista se consulta de nuevo al volver
// (src/estados/useConsultaPeriodica.ts). Si el servidor no la acepta, el mensaje queda arriba de la lista de
// repartidores, y la lista se vuelve a consultar para verla como está:
// - 422 en "repartidor": ese repartidor ya no se le puede asignar (lo suspendieron, lo desligaron…);
// - 409: el pedido ya no se puede asignar, o el repartidor dejó de operar mientras se elegía;
// - sin conexión o con una falla del servidor, los mensajes generales de la app, y nada cambia.
// Con un 401 de la administración, su cliente ya cerró la sesión (administracion-app-E05): no hay nada que mostrar.
import { useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';

import { MENSAJES } from '../acceso/mensajes';
import { mensajeDeLaFalla } from '../cercanas/textos';
import { confirmar } from '../piezas/confirmar';
import { iconoDelVehiculo } from '../piezas/Icono';
import {
  CAMPO_DEL_REPARTIDOR,
  type AsignacionDelPedido,
  type FallaDeLaAsignacion,
  type PedidoQueSeAsigna,
  type RepartidorQueSeAsigna,
  type ResultadoDeLaAsignacion,
} from './api';
import { confirmarLaAsignacion, queCambiaAlAsignar, TEXTOS_DE_LA_ASIGNACION as TEXTOS } from './textos';

export type { FallaDeLaAsignacion, ResultadoDeLaAsignacion };

/** Cómo pide cada módulo el pedido con sus repartidores y cómo manda la asignación. */
export interface FuentesDeLaAsignacion<P extends PedidoQueSeAsigna> {
  consultar(): Promise<ResultadoDeLaAsignacion<AsignacionDelPedido<P>>>;
  asignar(repartidor: string): Promise<ResultadoDeLaAsignacion<P>>;
}

/** El mensaje para la persona de una falla de la asignación. */
export function mensajeDeLaAsignacion(falla: FallaDeLaAsignacion): string {
  switch (falla.motivo) {
    case 'conflicto':
      return falla.mensaje || TEXTOS.yaCambio;
    case 'no-existe':
      return falla.mensaje || MENSAJES.servidor;
    case 'invalido':
      return falla.errores[CAMPO_DEL_REPARTIDOR]?.[0] ?? (falla.mensaje || MENSAJES.servidor);
    default:
      return mensajeDeLaFalla(falla);
  }
}

export function useAsignacion<P extends PedidoQueSeAsigna>(
  fuentes: FuentesDeLaAsignacion<P> | null,
  alAsignar: (pedido: P) => void,
) {
  const [asignacion, setAsignacion] = useState<AsignacionDelPedido<P> | null>(null);
  const [falla, setFalla] = useState<FallaDeLaAsignacion | null>(null);
  const [enviando, setEnviando] = useState<string | null>(null);
  const [aviso, setAviso] = useState<string | null>(null);
  // Ataja el segundo toque antes de que el botón se bloquee.
  const enCamino = useRef(false);
  // Solo se pinta la respuesta de la última consulta, y nunca con la pantalla ya cerrada.
  const ultima = useRef(0);
  const montada = useRef(true);
  useEffect(() => {
    montada.current = true;
    return () => {
      montada.current = false;
    };
  }, []);

  const consultar = useCallback(async () => {
    if (!fuentes) {
      return;
    }
    const numero = ++ultima.current;
    const resultado = await fuentes.consultar();
    if (!montada.current || numero !== ultima.current) {
      return;
    }
    if (resultado.ok) {
      setAsignacion(resultado.datos);
      setFalla(null);
    } else if (resultado.motivo !== 'sin-sesion') {
      setFalla(resultado);
    }
  }, [fuentes]);

  // Al abrir la pantalla, y al volver a ella, se pide de nuevo: el pedido o los repartidores pudieron cambiar.
  useFocusEffect(
    useCallback(() => {
      void consultar();
    }, [consultar]),
  );

  async function mandar(repartidor: RepartidorQueSeAsigna) {
    if (!fuentes || enCamino.current) {
      return;
    }
    enCamino.current = true;
    setEnviando(repartidor.id_publico);
    setAviso(null);
    const resultado = await fuentes.asignar(repartidor.id_publico);
    enCamino.current = false;
    if (!montada.current) {
      return;
    }
    setEnviando(null);
    if (resultado.ok) {
      alAsignar(resultado.datos);
      return;
    }
    if (resultado.motivo !== 'sin-sesion') {
      setAviso(mensajeDeLaAsignacion(resultado));
    }
    if (resultado.motivo === 'invalido' || resultado.motivo === 'conflicto') {
      void consultar();
    }
  }

  return {
    /** El pedido y sus repartidores; null mientras no llega la primera respuesta. */
    asignacion,
    /** Por qué no llegó la consulta; null si llegó. */
    falla,
    /** El id_publico del repartidor cuya asignación está en camino. */
    enviando,
    /** El mensaje de la última asignación que no salió. */
    aviso,
    consultarDeNuevo: () => {
      setFalla(null);
      void consultar();
    },
    /** Asignar el pedido a ese repartidor, después de confirmarlo. */
    elegir: (repartidor: RepartidorQueSeAsigna) => {
      if (!asignacion) {
        return;
      }
      confirmar({
        titulo: confirmarLaAsignacion(asignacion.pedido.folio, repartidor),
        texto: queCambiaAlAsignar(asignacion.pedido, repartidor),
        accion: TEXTOS.asignar,
        icono: iconoDelVehiculo(repartidor.tipo_vehiculo),
        alConfirmar: () => void mandar(repartidor),
      });
    },
  };
}
