<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mensagens de autenticacao
    |--------------------------------------------------------------------------
    |
    | Estas sao as mensagens que a tela de login exibe. Nao existe pt_BR para
    | validation/pagination/passwords: nesses casos o Laravel cai no
    | fallback_locale ('en'), que e o comportamento que ja existia.
    |
    */

    'failed'   => 'Usuário ou senha inválidos.',
    'password' => 'A senha informada está incorreta.',
    'throttle' => 'Muitas tentativas de login. Tente novamente em :seconds segundos.',

];
