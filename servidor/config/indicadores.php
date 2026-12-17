<?php

/*
|--------------------------------------------------------------------------
| El panel de indicadores
|--------------------------------------------------------------------------
|
| Lo que depende de un valor que todavía no existe va aquí, como dato de configuración, y no en el código
| (openspec/changes/indicadores/design.md, Goals). Cambiar un valor es cambiar el .env, sin tocar el código.
|
*/

return [

    /*
     * Cada cuánto se refrescan solos los indicadores con la página abierta, en el formato del sondeo de Livewire: "30s"
     * o "1500ms" (NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.4; indicadores-E21).
     *
     * Cada 30 s, la consulta periódica de ADR-0007: lo fija su adenda del 2026-11-22, que cierra DD-116
     * (indicadores-E22). Cada entorno lo cambia con INDICADORES_REFRESCO sin tocar el código; vacío, vale el de la
     * adenda. Un valor que no sirve, como "no", deja los widgets sin sondear: las cifras se actualizan al abrir o recargar
     * la página.
     */
    'refresco' => env('INDICADORES_REFRESCO') ?: '30s',

    /*
     * Los dos cortes del semáforo del ranking de lavanderías, en estrellas de 1 a 5 (NSV-2026-001-v8.pdf:22:ANEXO A,
     * Sección A.5, "Ranking con semáforo"; indicadores-E13). Verde desde el corte alto; amarillo desde el bajo y por
     * debajo del alto; rojo por debajo del bajo.
     *
     * Sus valores los da EL CLIENTE (indicadores-E14; DD-114), con INDICADORES_SEMAFORO_CORTE_ALTO y _BAJO. Mientras no
     * lleguen, los dos vacíos, valen los provisionales de abajo, y el panel y la app dicen que son provisionales. Unos
     * cortes que no son números entre 1 y 5, con uno solo, o con el bajo arriba del alto, no sirven: el ranking se
     * muestra sin semáforo.
     */
    'semaforo' => [
        'corte_alto' => env('INDICADORES_SEMAFORO_CORTE_ALTO'),
        'corte_bajo' => env('INDICADORES_SEMAFORO_CORTE_BAJO'),

        /*
         * Los cortes provisionales, mientras EL CLIENTE no da los suyos: una recomendación de Claude, no una decisión de
         * EL CLIENTE (DD-114 sigue abierta; implementación provisional del 2026-12-15). Parten la escala de 1 a 5
         * estrellas sin dato del negocio: verde de 4 estrellas para arriba, amarillo de 3 a menos de 4 y rojo por debajo
         * de 3. Para quitarlos sin dar los de EL CLIENTE, se dejan vacíos aquí.
         */
        'provisionales' => [
            'corte_alto' => 4.0,
            'corte_bajo' => 3.0,
        ],
    ],

    /*
     * El mapa de calor por zona (indicadores-E20): cuánto se simplifica el polígono de cada zona antes de mandarlo al
     * panel, en grados, como la cobertura de la portada (config/landing.php). 0.0005 grados son unos 55 metros: no
     * cambia la forma a la escala del mapa y quita los vértices de más.
     */
    'mapa' => [
        'simplificacion' => (float) env('INDICADORES_MAPA_SIMPLIFICACION', 0.0005),
    ],

];
