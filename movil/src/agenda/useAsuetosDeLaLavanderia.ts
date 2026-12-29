// Los días de asueto de la lavandería para su pantalla (agenda-E14 a E16; C-310): se piden al servidor con la sesión al
// abrirla, y cada día se abre o se cierra por su cuenta. El interruptor pasa de inmediato a lo elegido y se bloquea
// mientras se manda, así un segundo toque no manda otra vez (agenda-E15). Si el servidor no lo guarda, el día vuelve a
// como estaba y el aviso va junto a él: el de la fecha si es un 422, el del servidor si ya tiene pedidos ese día (409,
// agenda-E16), o los mensajes generales de la app. El aviso se va con el siguiente cambio de ese día.
import { useCallback, useEffect, useRef, useState } from 'react';

import { mensajeDeLaFalla } from '../cercanas/textos';
import type { Falla } from '../configuracion/api';
import { useReintento } from '../configuracion/reintento';
import { useSesion } from '../sesion/ProveedorDeSesion';
import {
  consultarAsuetosDeLaLavanderia,
  decidirAsueto,
  type AsuetoDeLaLavanderia,
  type FallaDelAsueto,
} from './asuetos';

/** Un día de la lista: el asueto, si se está mandando lo elegido y el aviso del último intento que no se guardó. */
export interface DiaDeAsueto extends AsuetoDeLaLavanderia {
  enviando: boolean;
  aviso?: string;
}

export type EstadoDeLosAsuetos =
  | { fase: 'cargando' }
  | { fase: 'lista'; dias: DiaDeAsueto[] }
  | { fase: 'error'; falla: Falla };

export interface AsuetosDeLaLavanderia {
  estado: EstadoDeLosAsuetos;
  /** Vuelve a pedir la lista que no llegó. */
  reintentar: () => void;
  /** Abre (true) o vuelve a cerrar (false) ese día. */
  decidir: (fecha: string, abre: boolean) => void;
}

function avisoDe(falla: FallaDelAsueto): string {
  if (falla.motivo === 'con-pedidos') {
    return falla.mensaje;
  }
  if (falla.motivo === 'invalido') {
    return falla.errores.fecha?.[0] ?? falla.errores.abre?.[0] ?? (falla.mensaje || mensajeDeLaFalla(falla));
  }
  return mensajeDeLaFalla(falla);
}

export function useAsuetosDeLaLavanderia(idPublico: string | undefined): AsuetosDeLaLavanderia {
  const { token } = useSesion();
  const [estado, setEstado] = useState<EstadoDeLosAsuetos>({ fase: 'cargando' });
  const { intento, reintentar } = useReintento(useCallback(() => setEstado({ fase: 'cargando' }), []));
  // Los días que se están mandando: ataja el segundo cambio antes de que el interruptor se bloquee.
  const enCamino = useRef(new Set<string>());
  // Si la respuesta llega después de salir de la pantalla, no se pinta.
  const montada = useRef(true);

  useEffect(() => {
    montada.current = true;
    return () => {
      montada.current = false;
    };
  }, []);

  useEffect(() => {
    if (!token || !idPublico) {
      return;
    }
    let vigente = true;
    consultarAsuetosDeLaLavanderia(token, idPublico).then((resultado) => {
      if (vigente) {
        setEstado(
          resultado.ok
            ? { fase: 'lista', dias: resultado.datos.map((asueto) => ({ ...asueto, enviando: false })) }
            : { fase: 'error', falla: resultado },
        );
      }
    });
    return () => {
      vigente = false;
    };
  }, [token, idPublico, intento]);

  function cambiarDia(fecha: string, cambio: Partial<DiaDeAsueto>) {
    setEstado((anterior) =>
      anterior.fase === 'lista'
        ? { ...anterior, dias: anterior.dias.map((dia) => (dia.fecha === fecha ? { ...dia, ...cambio } : dia)) }
        : anterior,
    );
  }

  async function decidir(fecha: string, abre: boolean) {
    const antes = estado.fase === 'lista' ? estado.dias.find((dia) => dia.fecha === fecha) : undefined;
    if (!token || !idPublico || !antes || enCamino.current.has(fecha)) {
      return;
    }
    enCamino.current.add(fecha);
    cambiarDia(fecha, { abre, enviando: true, aviso: undefined });
    const resultado = await decidirAsueto(token, idPublico, fecha, abre);
    enCamino.current.delete(fecha);
    if (!montada.current) {
      return;
    }
    cambiarDia(
      fecha,
      resultado.ok
        ? { abre: resultado.datos.abre, enviando: false }
        : { abre: antes.abre, enviando: false, aviso: avisoDe(resultado) },
    );
  }

  return { estado, reintentar, decidir: (fecha, abre) => void decidir(fecha, abre) };
}
