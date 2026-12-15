<?php

/*
|--------------------------------------------------------------------------
| La búsqueda de lavanderías cercanas
|--------------------------------------------------------------------------
|
| openspec/changes/lavanderias-cercanas/design.md; cercanas-E08; DD-083; C-293.
|
| El límite de cercanía tiene hoy una forma provisional, que propuso Claude y aceptó Arthur (C-293): el punto de la
| consulta se resuelve a la plaza activa cuya zona activa lo contiene, y solo salen las lavanderías de esa plaza. Un
| punto fuera de toda zona no ve ninguna. Esa forma no lleva ningún número.
|
*/

return [

    /*
     * El radio de cercanía, en metros, en línea recta desde el punto de la consulta, encima de la zona: una lavandería
     * de la plaza más lejos que esto no sale. Si la app pide además una distancia máxima (cercanas-E16), rige la menor
     * de las dos.
     *
     * Vacío, sin radio: así queda mientras DD-083 no responda. El valor lo fija EL CLIENTE vía Nadir (DD-083); no se
     * inventa aquí. Un valor que no sea un entero de 1 en adelante no se aplica, y se anota en el registro.
     */
    'radio_maximo_metros' => env('CERCANAS_RADIO_MAXIMO_METROS'),

];
