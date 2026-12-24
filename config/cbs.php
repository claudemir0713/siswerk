<?php

/**
 * Apuracao assistida da CBS (Receita Federal). Somente consulta de debitos e creditos.
 * Doc: https://docs.receitafederal.gov.br/apuracao-cbs/ | Token: "Receita Integra - Documentacao Tecnica" v1.4 (OAuth2 Client Credentials).
 * Tudo que pode mudar (enderecos, formato do POST do token, cota diaria) fica aqui ou no .env.
 */
return [
    // desliga a sincronizacao automatica (a tela continua abrindo)
    'ativo' => env('CBS_ATIVO', true),

    'api' => rtrim(env('CBS_API', 'https://api.receitafederal.gov.br/apuracao-cbs/v2'), '/'),
    'token_url' => env('CBS_TOKEN_URL', 'https://api.receitafederal.gov.br/token'),

    // O manual nao detalha o POST do token. Padrao OAuth2: 'basic' (client_id:secret no Authorization) ou 'body' (client_id/client_secret no corpo).
    'token_modo' => env('CBS_TOKEN_MODO', 'basic'),

    // limite da Receita: 4 chamadas por API, por credencial e por dia (reinicia 00:00). Deixamos 1 de folga para consulta manual.
    'cota_diaria' => (int) env('CBS_COTA_DIARIA', 4),
    'cota_automatica' => (int) env('CBS_COTA_AUTOMATICA', 3),

    // a Receita processa em ate 240 min; depois disso a solicitacao vira ERRO/EXPIRADA
    'timeout_minutos' => 240,
    'http_timeout' => (int) env('CBS_HTTP_TIMEOUT', 60),

    // horario da sincronizacao diaria (consulta incremental: janela de ate 8 dias, ver documentacao)
    'horario' => env('CBS_HORARIO', '06:40'),

    // bases (conexoes) que sincronizam; vazio = todas as que tiverem credencial ativa
    'bases' => array_filter(array_map('trim', explode(',', (string) env('CBS_BASES', '')))),

    'tipos' => ['debito' => 'debitos', 'credito' => 'creditos'],
];
