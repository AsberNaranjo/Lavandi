<?php

/*
|--------------------------------------------------------------------------
| El aspecto del panel de administración (Filament)
|--------------------------------------------------------------------------
|
| UX-25 de la reauditoría del 2026-12-08: el panel llevaba el ámbar de la plantilla de Filament y ningún logotipo. Ahora
| lleva el nombre del producto, que es APP_NAME (config/app.php), el logotipo y el color de la marca. Nada de esto es un
| literal de la marca en el código (CLAUDE.md §5): el logotipo es un archivo de nombre neutro dentro de public/, como el
| de la landing (config/landing.php; C-63 y C-237), y el color es el de acción del design system.
|
| Las horas del panel se leen en la zona de lo que no tiene plaza (app.zona_horaria_sin_plaza, la de México por
| omisión), no en UTC (UX-05). Lo decide openspec/changes/administracion/design.md, decisión del 2026-12-15 (grado D).
|
*/

return [

    /*
     * El logotipo de la barra del panel y de su inicio de sesión, como ruta dentro de public/. Por omisión, el símbolo
     * aprobado por EL CLIENTE (C-63) en su versión de 192 píxeles, el mismo de la landing.
     */
    'logo' => env('PANEL_LOGO', 'marca/logotipo-192.png'),

    /** El alto con que se muestra el logotipo, en una medida de CSS. */
    'alto_del_logo' => env('PANEL_ALTO_DEL_LOGO', '2.5rem'),

    /** El ícono de la pestaña del navegador, como ruta dentro de public/. */
    'favicon' => env('PANEL_FAVICON', 'marca/logotipo-192.png'),

    /*
     * El color principal del panel: el de acción del design system, color.semantico.claro.accion de
     * vault/design-system/tokens.json (Agua Profundo, el que pasa el contraste para texto y botones). Una prueba falla si
     * deja de coincidir con tokens.json.
     */
    'color_primario' => env('PANEL_COLOR_PRIMARIO', '#297899'),

];
