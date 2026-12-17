// Las calificaciones de un pedido (historial-E06 a E08, E11 y E14): manda al servidor la del servicio y la del
// repartidor que lo entregó (C-200), las que tengan estrellas, una tras otra y en ese orden, cada una con su comentario
// tal como se escribió, o null si se dejó vacío o con puros espacios (historial-E06). Sin estrellas en ninguna no manda
// nada (historial-E08). Mientras manda, no manda otra vez: un doble toque no califica dos veces.
//
// Si la primera se guarda y la segunda no, la primera ya no se vuelve a mandar ni se muestra: la pantalla sigue solo con
// la que falta. Lo que el servidor no acepta de cada campo (422) va junto a él, en la calificación que lo rechazó; el
// 409, el 404 y las fallas generales, arriba del botón.
import { useRef, useState } from 'react';

import { useSesion } from '../sesion/ProveedorDeSesion';
import { calificarPedido, CONTRATO_DEL_HISTORIAL, type Calificado, type FallaAlCalificar } from './api';
import { mensajeAlCalificar } from './textos';

const { estrellas: CAMPO_DE_LAS_ESTRELLAS, comentario: CAMPO_DEL_COMENTARIO } = CONTRATO_DEL_HISTORIAL;
const CAMPOS = [CAMPO_DE_LAS_ESTRELLAS, CAMPO_DEL_COMENTARIO];

/** Lo que eligió la persona para una calificación: sus estrellas, o null sin elegir, y su comentario como lo escribió. */
export interface Eleccion {
  estrellas: number | null;
  comentario: string;
}

export function useCalificacion(idPublico: string | undefined, calificados: readonly Calificado[]) {
  const { token } = useSesion();
  const enCamino = useRef(false);
  const [enviando, setEnviando] = useState(false);
  const [guardados, setGuardados] = useState<Calificado[]>([]);
  const [falla, setFalla] = useState<{ de: Calificado; falla: FallaAlCalificar } | null>(null);
  const porCalificar = calificados.filter((calificado) => !guardados.includes(calificado));

  /** Manda las calificaciones con estrellas; true si el servidor las guardó todas. */
  async function calificar(elegidas: Record<Calificado, Eleccion>): Promise<boolean> {
    const porMandar = porCalificar.filter((calificado) => elegidas[calificado].estrellas !== null);
    if (!token || !idPublico || porMandar.length === 0 || enCamino.current) {
      return false;
    }
    enCamino.current = true;
    setEnviando(true);
    setFalla(null);
    for (const calificado of porMandar) {
      const { estrellas, comentario } = elegidas[calificado];
      const resultado = await calificarPedido(
        token,
        idPublico,
        { estrellas: estrellas as number, comentario: comentario.trim() === '' ? null : comentario },
        calificado,
      );
      if (!resultado.ok) {
        enCamino.current = false;
        setEnviando(false);
        setFalla({ de: calificado, falla: resultado });
        return false;
      }
      setGuardados((antes) => [...antes, calificado]);
    }
    enCamino.current = false;
    return true;
  }

  const errorDe = (calificado: Calificado, campo: string) =>
    falla?.de === calificado && falla.falla.motivo === 'invalido' ? falla.falla.errores[campo]?.[0] : undefined;
  // Un 422 sin error en los dos campos de su calificación va arriba del botón, con su mensaje.
  const conErrorDeCampo = falla !== null && CAMPOS.some((campo) => errorDe(falla.de, campo));

  return {
    enviando,
    calificar,
    /** Lo que la pantalla todavía pide calificar: sin lo que ya se guardó. */
    porCalificar,
    errorDeLasEstrellas: (calificado: Calificado) => errorDe(calificado, CAMPO_DE_LAS_ESTRELLAS),
    errorDelComentario: (calificado: Calificado) => errorDe(calificado, CAMPO_DEL_COMENTARIO),
    errorGeneral: falla && !conErrorDeCampo ? mensajeAlCalificar(falla.falla) : undefined,
  };
}
