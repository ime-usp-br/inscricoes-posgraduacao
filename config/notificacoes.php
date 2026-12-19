<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Notificações transacionais ao candidato
    |--------------------------------------------------------------------------
    |
    | Controla o envio de e-mails de acompanhamento para o candidato em
    | eventos do fluxo de inscrição, pagamento e análise.
    |
    */

    'habilitado' => (bool) env('NOTIFICACOES_CANDIDATO_HABILITADO', true),

];
