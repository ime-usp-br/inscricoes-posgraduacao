<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Replicado (USP)
    |--------------------------------------------------------------------------
    |
    | Configuração exposta para ferramentas da aplicação, como o comando de
    | verificação de integrações. O pacote uspdev/replicado também lê as
    | variáveis REPLICADO_* do ambiente ao estabelecer a conexão.
    |
    */

    'host' => env('REPLICADO_HOST'),

    'port' => (int) env('REPLICADO_PORT', 1433),

    'database' => env('REPLICADO_DATABASE'),

    'username' => env('REPLICADO_USERNAME'),

    'password' => env('REPLICADO_PASSWORD'),

    'timeout' => (int) env('REPLICADO_TIMEOUT_SEGUNDOS', 5),

];
