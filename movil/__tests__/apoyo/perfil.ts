// Apoyo de las pruebas: el usuario cierra su sesión desde "Mi perfil", al que se llega por la barra inferior (registro-E13;
// C-329). No es una prueba: Jest no lo corre como tal (testPathIgnorePatterns en package.json).
import { fireEvent, screen } from 'expo-router/testing-library';

/** Desde la pantalla principal, abre "Mi perfil" y devuelve su botón "Cerrar sesión". */
export async function botonDeCerrarSesion() {
  await fireEvent.press(await screen.findByRole('link', { name: 'Mi perfil' }));
  return screen.findByRole('button', { name: 'Cerrar sesión' });
}
