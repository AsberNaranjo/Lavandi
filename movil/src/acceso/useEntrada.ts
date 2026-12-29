// Lo que comparten el registro y el inicio de sesión: mandar la petición, guardar la sesión y entrar al módulo de la
// cuenta, o quedarse con los errores a la vista (registro-E04, E09 y E19). Cada cuenta entra a su módulo por su rol: la
// de usuario al inicio, la de lavandería a sus pedidos, la de repartidor a los suyos, o a la espera de su alta, y la de
// administración al inicio de su módulo (administracion-app-E02); la que no tiene ningún rol de la app no entra y la
// pantalla muestra el aviso (registro-E33), que no menciona ninguna otra entrada (administracion-app-E09). El aviso sale
// igual si el servidor no le da token (403) que si se lo da y la sesión no se abre.
//
// Con Google, el rechazo del idToken va bajo su botón: el error de id_token es de un campo que la pantalla muestra, como
// el 422 a la cuenta de administración, que no entra con Google (administracion-app-E08).
//
// El registro del repartidor también abre su sesión al registrarse (repartidor-E01) y muestra más campos: los suyos se
// le pasan a useEntrada, para que sus errores vayan junto a cada uno y no se repitan arriba del botón.
//
// Si no se pudo llegar al servidor, sinConexion lo dice y la pantalla ofrece "Intentar de nuevo" (registro-E38): manda
// lo que esté escrito en ese momento. Con Google no: se vuelve a tocar su botón.
import { useRouter } from 'expo-router';
import { useState } from 'react';

import { INICIO_DEL_MODULO } from '../sesion/modulos';
import { useSesion } from '../sesion/ProveedorDeSesion';
import { iniciarSesionConGoogle, type Falla, type ResultadoDeEntrada, type SesionNueva } from './api';
import { pedirIdTokenDeGoogle } from './google';
import { errorDeCampo, MENSAJES, mensajeGeneral } from './mensajes';

// Los campos que el registro y el inicio de sesión muestran: sus errores van junto a ellos, el del idToken bajo el botón de
// Google; los demás, arriba del botón.
const CAMPOS = ['correo', 'password', 'id_token'] as const;

/**
 * campos: los que la pantalla muestra, cada uno con su error junto a él; por omisión, el correo, la contraseña y el
 * idToken de Google.
 */
export function useEntrada(campos: readonly string[] = CAMPOS) {
  const router = useRouter();
  const { iniciar, aviso, olvidarAviso } = useSesion();
  const [falla, setFalla] = useState<Falla>();
  const [errorGeneral, setErrorGeneral] = useState<string>();
  const [enviando, setEnviando] = useState(false);
  const [conGoogle, setConGoogle] = useState(false);

  function limpiar() {
    setFalla(undefined);
    setErrorGeneral(undefined);
    olvidarAviso();
  }

  /** Manda la petición; con la sesión nueva la guarda y entra al módulo de la cuenta. */
  async function entrarCon(pedir: () => Promise<ResultadoDeEntrada<SesionNueva>>, esConGoogle = false) {
    limpiar();
    setConGoogle(esConGoogle);
    setEnviando(true);
    const resultado = await pedir();
    if (resultado.ok) {
      const modulo = await iniciar(resultado.datos.token, resultado.datos.usuario.rol);
      if (modulo) {
        // La pila la vacía la sesión que se acaba de abrir: las pantallas de entrada solo existen sin sesión
        // (Stack.Protected de app/_layout.tsx), así que salen de la historia y "atrás" ya no regresa al formulario. Por
        // eso aquí no se pide además vaciarla: esa orden llegaba a una pila que ya no tenía a dónde volver y dejaba el
        // aviso de desarrollo "The action 'POP_TO_TOP' was not handled by any navigator" (D2 de la prueba como cliente
        // nuevo del 2026-12-15).
        router.replace(INICIO_DEL_MODULO[modulo]);
        return;
      }
      // La cuenta no usa la app: la sesión no se abrió y la pantalla muestra el aviso.
      setEnviando(false);
      return;
    }
    if (resultado.motivo === 'sin-acceso') {
      // Sin token, nada que guardar ni que revocar: la pantalla muestra el aviso (registro-E33).
      setErrorGeneral(MENSAJES.sinAccesoALaApp);
      setEnviando(false);
      return;
    }
    setFalla(resultado);
    setErrorGeneral(mensajeGeneral(resultado, campos));
    setEnviando(false);
  }

  /** "Continuar con Google": si la persona cierra la ventana, no pasa nada ni se muestra error (registro-E19). */
  async function entrarConGoogle() {
    limpiar();
    const google = await pedirIdTokenDeGoogle();
    if (google.tipo === 'cancelado') {
      return;
    }
    if (google.tipo === 'error') {
      setErrorGeneral(MENSAJES.google);
      return;
    }
    await entrarCon(() => iniciarSesionConGoogle(google.idToken), true);
  }

  return {
    enviando,
    sinConexion: falla?.motivo === 'sin-conexion' && !conGoogle,
    errorGeneral: errorGeneral ?? aviso ?? undefined,
    errorDe: (campo: string) => errorDeCampo(falla, campo),
    entrarCon,
    entrarConGoogle,
  };
}
