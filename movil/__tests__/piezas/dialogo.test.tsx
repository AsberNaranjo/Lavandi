// Spec: openspec/changes/estados-del-pedido/specs/estados/spec.md, estados-E35 (C-322): las confirmaciones salen en un
// diálogo de la app, no en el del teléfono. Aquí se abre el diálogo de verdad; las pruebas de cada pantalla lo simulan.
import { act, fireEvent, render, screen } from '@testing-library/react-native';
import { Alert } from 'react-native';

import { confirmar } from '../../src/piezas/confirmar';
import { Dialogo } from '../../src/piezas/Dialogo';

async function preguntar(destructiva = false) {
  const alConfirmar = jest.fn();
  await render(<Dialogo />);
  await act(async () =>
    confirmar({
      titulo: '¿Aceptar el pedido 7KQ2M9XA?',
      texto: 'El cliente recibe el aviso.',
      accion: 'Aceptar',
      alConfirmar,
      destructiva,
    }),
  );
  return alConfirmar;
}

describe('estados-E35: la confirmación, con el diálogo de la app', () => {
  test('estados-E35 — muestra la pregunta, lo que pasa y los dos botones, sin abrir el diálogo del teléfono', async () => {
    const delTelefono = jest.spyOn(Alert, 'alert').mockImplementation(() => {});
    await preguntar();

    expect(screen.getByRole('header', { name: '¿Aceptar el pedido 7KQ2M9XA?' })).toBeOnTheScreen();
    expect(screen.getByText('El cliente recibe el aviso.')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'Aceptar' })).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'Cancelar' })).toBeOnTheScreen();
    expect(delTelefono).not.toHaveBeenCalled();
  });

  test('estados-E35 — la acción se hace una sola vez y el diálogo se cierra', async () => {
    const alConfirmar = await preguntar();
    const aceptar = screen.getByRole('button', { name: 'Aceptar' });

    await fireEvent.press(aceptar);

    expect(alConfirmar).toHaveBeenCalledTimes(1);
    expect(screen.queryByRole('button', { name: 'Aceptar' })).toBeNull();
  });

  test.each([
    ['"Cancelar"', () => fireEvent.press(screen.getByRole('button', { name: 'Cancelar' }))],
    ['tocar fuera', () => fireEvent.press(screen.getByTestId('velo-del-dialogo', { includeHiddenElements: true }))],
    ['"atrás" en Android', () => fireEvent(screen.getByTestId('dialogo'), 'requestClose')],
  ])('estados-E35 — con %s se cierra sin hacer nada', async (_como, cerrar) => {
    const alConfirmar = await preguntar();

    await cerrar();

    expect(alConfirmar).not.toHaveBeenCalled();
    expect(screen.queryByRole('button', { name: 'Aceptar' })).toBeNull();
  });

  test('estados-E35 — lo que quita algo lleva el ícono de alerta', async () => {
    await preguntar(true);

    expect(screen.getByTestId('icono-alerta', { includeHiddenElements: true })).toBeOnTheScreen();
  });
});
