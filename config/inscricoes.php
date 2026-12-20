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

];
