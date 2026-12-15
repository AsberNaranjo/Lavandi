// Mandar la invitación del socio lavandería desde "Invitar socio lavandería" (administracion-app-E82): manda el correo y
// el nombre como se escribieron (POST lavanderias/invitaciones). La app no valida por su cuenta: el servidor aplica la
// misma validación del panel (InvitacionDeSocioLavanderia) y responde 422 con el error de cada campo; la pantalla lo pone
// junto a su campo y no sale nada. Con el 201 o el 200, la invitación salió: la pantalla dice a quién, y si la cuenta ya
// existía. Mientras manda, el botón queda ocupado: no sale otra invitación encima.
import { useRef, useState } from 'react';

import { mensajeGeneral } from '../../acceso/mensajes';
import { useApiDeLaAdministracion, type FallaDeLaAdministracion } from '../api';
import { errorDelCampo } from '../avisos/textos';
import { CONTRATO_DE_LA_INVITACION, invitarSocio, type DatosDeLaInvitacion, type InvitacionDeSocio } from './api';
import { mensajeDeLaAdministracion } from './textos';

/** Los campos que la pantalla muestra, cada uno con su error junto a él. */
const CAMPOS_VISIBLES: readonly string[] = [CONTRATO_DE_LA_INVITACION.correo, CONTRATO_DE_LA_INVITACION.nombre];

export interface EnvioDeLaInvitacion {
  enviando: boolean;
  /** La última invitación que salió, hasta que se manda otra. */
  mandada: InvitacionDeSocio | null;
  /** El error del servidor para ese campo. */
  errorDe(campo: string): string | undefined;
  /** El mensaje del último envío que no salió, si no va junto a un campo. */
  aviso: string | undefined;
  /** Manda la invitación; con la respuesta, llama a alMandar. */
  mandar(datos: DatosDeLaInvitacion, alMandar?: () => void): void;
}

export function useInvitacionDeSocio(): EnvioDeLaInvitacion {
  const pedir = useApiDeLaAdministracion();
  const [enviando, setEnviando] = useState(false);
  const [falla, setFalla] = useState<FallaDeLaAdministracion | null>(null);
  const [mandada, setMandada] = useState<InvitacionDeSocio | null>(null);
  const enCurso = useRef(false);

  async function mandar(datos: DatosDeLaInvitacion, alMandar?: () => void) {
    if (enCurso.current) {
      return;
    }
    enCurso.current = true;
    setEnviando(true);
    setFalla(null);
    setMandada(null);
    const resultado = await invitarSocio(pedir, datos);
    enCurso.current = false;
    setEnviando(false);
    if (resultado.ok) {
      setMandada(resultado.datos);
      alMandar?.();
      return;
    }
    setFalla(resultado);
  }

  return {
    enviando,
    mandada,
    errorDe: (campo) => errorDelCampo(falla, campo),
    aviso: falla ? mensajeDeLaFalla(falla) : undefined,
    mandar: (datos, alMandar) => void mandar(datos, alMandar),
  };
}

// El mensaje general: con un 422, solo si el error es de un campo que la pantalla no muestra; con un 401, ninguno,
// porque el cliente del módulo ya volvió al inicio de sesión.
function mensajeDeLaFalla(falla: FallaDeLaAdministracion): string | undefined {
  if (falla.motivo === 'sin-sesion') {
    return undefined;
  }
  if (falla.motivo === 'invalido') {
    return mensajeGeneral(falla, CAMPOS_VISIBLES);
  }
  return mensajeDeLaAdministracion(falla);
}
