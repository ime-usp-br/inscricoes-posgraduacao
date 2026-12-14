<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Aceite de disciplinas
    |--------------------------------------------------------------------------
    |
    | A chave "habilitado" permite publicar a estrutura sem expor o fluxo
    | enquanto o backfill das notificações e os testes de aceite são executados.
    |
    */

    'habilitado' => (bool) env('ACEITE_HABILITADO', false),

    'prazo_dias' => (int) env('ACEITE_PRAZO_DIAS', 5),

    'envio_automatico' => (bool) env('ACEITE_ENVIO_AUTOMATICO', true),

    'reenvio_cooldown_horas' => (int) env('ACEITE_REENVIO_COOLDOWN_HORAS', 24),

];
