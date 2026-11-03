<?php

/**
 * Cobranca bancaria por API. Credenciais, certificados e chaves NAO ficam aqui: ficam cifrados na configuracao de cada
 * empresa/banco (tabela cobranca_configuracoes). Aqui so o que e do servidor.
 *
 * Fontes: Inter API Cobranca V3, Itau API Boletos v2.75.150, Bradesco API Cobranca v1.6.4, Caixa webservice XML (manual 38.239 v010,
 * confidencial: nao copiado para o repositorio). Itens "nao confirmados" nos resumos ficam configuraveis por conta (campo `opcoes`).
 */
return [
    // SEGURANCA: chamadas contra a PRODUCAO dos bancos so com isto ligado. Desenvolvimento e testes nunca ligam.
    'producao_liberada' => (bool) env('COBRANCA_PRODUCAO_LIBERADA', false),

    // fila dos jobs de emissao/consulta (precisa de QUEUE_CONNECTION real em producao; com "sync" roda dentro da requisicao)
    'fila' => env('COBRANCA_FILA', 'default'),

    'timeout' => (int) env('COBRANCA_TIMEOUT', 25),

    // consulta agendada de recebimentos (comando cobranca:consultar): ate N dias de boleto em aberto por rodada
    'consulta_lote' => (int) env('COBRANCA_CONSULTA_LOTE', 200),
    // processando/indefinido ha mais que isto sem resolver vira pendencia para o usuario ver
    'minutos_processando_alerta' => 60,

    'inter' => [
        'ambientes' => [
            'sandbox' => env('INTER_URL_SANDBOX', 'https://cdpj-sandbox.partners.uatinter.co'),
            'producao' => env('INTER_URL_PRODUCAO', 'https://cdpj.partners.bancointer.com.br'),
        ],
        'token_caminho' => '/oauth/v2/token',
        'cobranca_caminho' => '/cobranca/v3/cobrancas',
        'escopos' => env('INTER_ESCOPOS', 'boleto-cobranca.read boleto-cobranca.write'),
        'valor_minimo' => 2.50,
        'seu_numero_max' => 15,
        'hora_limite_mesmo_dia' => '19:59',
        'idempotencia_minutos' => 30,   // o Inter bloqueia cobranca igual por 30 min: nao reenviar antes
        'num_dias_agenda' => (int) env('INTER_NUM_DIAS_AGENDA', 60),
        'token_folga_segundos' => 120,
        'limite_token_por_minuto' => 5,
    ],

    'itau' => [
        // A documentacao diverge entre abas e entre emissao e consulta: URLs por conta (opcoes.url_api, url_consulta, url_sts).
        'escopo_padrao' => env('ITAU_ESCOPO_PADRAO', 'boletoscash-boletos-consulta_titulo'),
        'token_validade_padrao' => 300,
        'token_folga_segundos' => 30,
        // formato do JWT (RFC 7523) NAO confirmado na documentacao lida: so pede token com isto ligado
        'autenticacao_confirmada' => (bool) env('ITAU_AUTENTICACAO_CONFIRMADA', false),
        // emissao REAL (etapa "efetivacao") so com autorizacao explicita; sem isto so existe a simulacao ("validacao")
        'efetivacao_liberada' => (bool) env('ITAU_EFETIVACAO_LIBERADA', false),
        // carteira => [descricao, tamanho do nosso numero, vencimento min (dias), max (dias), emite Pix]
        'carteiras' => [
            '109' => ['Direta, entrega pelo cliente', 8, -360, 3650, true],
            '175' => ['Direta, entrega pelo cliente', 8, -360, 3650, true],
            '198' => ['Direta, emissao cliente (15 digitos)', 16, -360, 3650, false],
            '148' => ['Direta com IOF 0,38% (descontinuada em 01/01/2027)', 8, -360, 3650, false],
            '153' => ['Direta com IOF 7,38% (descontinuada em 01/01/2027)', 8, -360, 3650, false],
            '176' => ['E-commerce', 8, -5, 365, false],
        ],
        // nomes de campo que a documentacao NAO traz: vazios = bloco nao enviado e emissao recusada com explicacao
        'campos' => [
            'juros' => ['bloco' => env('ITAU_CAMPO_JUROS_BLOCO', ''), 'valor' => env('ITAU_CAMPO_JUROS_VALOR', '')],
            'multa' => ['bloco' => env('ITAU_CAMPO_MULTA_BLOCO', ''), 'valor' => env('ITAU_CAMPO_MULTA_VALOR', '')],
        ],
    ],

    'bradesco' => [
        'ambientes' => [
            'sandbox' => env('BRADESCO_URL_SANDBOX', 'https://openapisandbox.prebanco.com.br'),
            'producao' => env('BRADESCO_URL_PRODUCAO', 'https://openapi.bradesco.com.br'),
        ],
        // [metodo, caminho] de cada operacao (manual v1.6.4)
        'operacoes' => [
            'registro' => ['POST', '/boleto/cobranca-registro/v1/cobranca'],
            'baixa' => ['POST', '/boleto/cobranca-baixa/v1/baixar'],
            'consulta' => ['POST', '/boleto/cobranca-consulta/v1/consultar'],
            'liquidados' => ['POST', '/boleto/cobranca-lista/v1/listar'],
        ],
        // o Bradesco fica indisponivel entre 00h00 e 03h00
        'indisponivel_de' => '00:00',
        'indisponivel_ate' => '03:00',
        // o manual NAO descreve a autenticacao (OAuth/JWT, certificado): so chama o banco com isto ligado e a URL do token na conta
        'autenticacao_liberada' => (bool) env('BRADESCO_AUTENTICACAO_LIBERADA', false),
        // o manual descreve o corpo do webhook mas nao assinatura/cabecalho: a notificacao so identifica o boleto e a baixa so
        // ocorre depois de CONSULTAR o banco. Mesmo assim fica desligado ate o cadastro do webhook no Bradesco.
        'webhook_liberado' => (bool) env('BRADESCO_WEBHOOK_LIBERADO', false),
    ],

    'caixa' => [
        // sem ambiente de testes descrito no manual: nenhuma URL fixa; informadas por conta (opcoes.url_manutencao, url_consulta)
        'usuario_servico' => 'SGCBS02P',
        'sistema_origem' => 'SIGCB',
        'versao' => ['incluir' => '3.0', 'alterar' => '3.0', 'baixar' => '3.0', 'consultar' => '5.2'],
        'ns' => [
            'manutencao' => env('CAIXA_NS_MANUTENCAO', 'http://caixa.gov.br/sibar/manutencao_cobranca_bancaria/boleto/externo'),
            'consulta' => env('CAIXA_NS_CONSULTA', 'http://caixa.gov.br/sibar/consulta_cobranca_bancaria/boleto'),
            'sibar' => env('CAIXA_NS_SIBAR', 'http://caixa.gov.br/sibar'),
        ],
        // domingos e feriados na janela de alterar/baixar/consultar: NAO confirmado no manual; padrao conservador (fechado)
        'domingo_aberto' => (bool) env('CAIXA_DOMINGO_ABERTO', false),
        // nomes dos elementos JUROS_MORA/MULTA do XSD nao confirmados: com false so emite com os dois zerados
        'juros_multa_confirmados' => (bool) env('CAIXA_JUROS_MULTA_CONFIRMADOS', false),
        'dias_devolucao' => (int) env('CAIXA_DIAS_DEVOLUCAO', 60),
        'especie_padrao' => 99,
    ],
];
