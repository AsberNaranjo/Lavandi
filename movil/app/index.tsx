// A dónde llega la persona al abrir la app (bienvenida-E01 y bienvenida-E02, C-225): con sesión, a la primera pantalla
// del módulo de su cuenta, el inicio del usuario o los pedidos de la lavandería (registro-E33); sin sesión y sin haber
// visto la bienvenida, a la bienvenida; sin sesión y ya vista, al inicio de sesión, que ofrece registrarse o iniciar
// sesión (bienvenida-E04, C-237): el de "Hola de nuevo" si en este teléfono ya hubo una sesión, o el que saluda a quien
// llega y le ofrece primero crear su cuenta (bienvenida-E08). Mientras lee el teléfono no muestra nada.
import { Redirect, type Href } from 'expo-router';
import { useEffect, useState } from 'react';

import { inicioDeSesionQueToca, leerBienvenidaVista } from '../src/bienvenida/vista';
import { INICIO_DEL_MODULO } from '../src/sesion/modulos';
import { useSesion } from '../src/sesion/ProveedorDeSesion';

export default function Arranque() {
  const { estado, modulo } = useSesion();
  // A dónde va sin sesión: la bienvenida, o el inicio de sesión que le toca; null mientras se lee el teléfono.
  const [sinSesion, setSinSesion] = useState<Href | null>(null);

  useEffect(() => {
    let montado = true;
    leerBienvenidaVista()
      .then((vista) => (vista ? inicioDeSesionQueToca() : '/bienvenida'))
      .then((destino) => {
        if (montado) {
          setSinSesion(destino);
        }
      });
    return () => {
      montado = false;
    };
  }, []);

  if (estado === 'con-sesion' && modulo) {
    return <Redirect href={INICIO_DEL_MODULO[modulo]} />;
  }
  if (estado === 'cargando' || sinSesion === null) {
    return null;
  }
  return <Redirect href={sinSesion} />;
}
