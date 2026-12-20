<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Links de acompanhamento
    |--------------------------------------------------------------------------
    |
    | Validade, em dias, dos links assinados enviados ao candidato para
    | acompanhar a inscrição e retomar o preenchimento quando necessário.
    |
    */

    'link_validade_dias' => (int) env('INSCRICAO_LINK_VALIDADE_DIAS', 90),

    /*
    |--------------------------------------------------------------------------
    | Limite de requisições públicas
    |--------------------------------------------------------------------------
    |
    | Quantidade máxima de requisições por minuto, por IP e rota, aplicada aos
    | endpoints públicos do fluxo do candidato (inscrição, acompanhamento,
    | pagamento, isenção e aceite de disciplinas).
    |
    */

    'throttle_publico_por_minuto' => (int) env('INSCRICAO_THROTTLE_PUBLICO_POR_MINUTO', 60),

];
