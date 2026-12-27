<?php

/*
|--------------------------------------------------------------------------
| Las direcciones de la cuenta
|--------------------------------------------------------------------------
|
| openspec/changes/direcciones/design.md, decisión 15; direcciones-E30; C-297.
|
*/

return [

    'usadas_antes' => [

        /*
         * Cuántas direcciones "Usadas antes" da GET /api/direcciones/usadas-antes: las más recientes. Es un número de la
         * pantalla, no del negocio: lo eligió Claude (grado D, decisión 15 de design.md) para que la lista quepa en el
         * paso de la dirección sin volverse un historial. Un valor que no sea un entero de 1 en adelante no se aplica:
         * se usa el de omisión.
         */
        'limite' => env('DIRECCIONES_USADAS_ANTES_LIMITE', 10),

    ],

];
