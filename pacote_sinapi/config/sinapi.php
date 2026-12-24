<?php

/**
 * Automacao mensal do SINAPI (CAIXA). Nao existe API publica oficial: o processo le a pagina oficial configurada (HTTPS, dominio permitido),
 * encontra o ZIP/XLSX mensal publicado e passa por: baixar -> validar -> preparar (staging) -> comparar -> aprovacao humana -> importar -> publicar.
 * Tudo aqui e parametrizavel por .env; nada depende de URL fixa de arquivo.
 */
return [
    // Classe que implementa App\Services\Sinapi\SinapiFonteInterface (troque apenas em testes).
    'fonte_classe' => env('SINAPI_FONTE_CLASSE', \App\Services\Sinapi\SinapiArquivoCaixaService::class),

    'fonte' => [
        // Pagina oficial da CAIXA que lista os relatorios mensais (configuravel: a CAIXA ja reorganizou essas paginas).
        'pagina_url'   => env('SINAPI_FONTE_URL', 'https://www.caixa.gov.br/poder-publico/modernizacao-gestao/sinapi/Paginas/default.aspx'),
        // Paginas adicionais opcionais, separadas por virgula (ex.: pagina "Relatorios mensais").
        'paginas_extra' => array_values(array_filter(array_map('trim', explode(',', (string) env('SINAPI_FONTE_URLS_EXTRA', ''))))),
        'dominios'     => array_values(array_filter(array_map('trim', explode(',', (string) env('SINAPI_DOMINIOS', 'caixa.gov.br'))))),
        // Descoberta do ZIP mensal. "sharepoint" (padrao, AUTORIZADO pelo responsavel): le a lista de downloads do proprio site da CAIXA (somente leitura).
        // Nao e API publica documentada: pode mudar sem aviso. Se falhar, o sistema tenta os links do HTML e, por fim, use "Colar link do ZIP".
        // "html": usa so os links presentes no HTML (hoje a CAIXA nao os publica la).
        'modo'         => env('SINAPI_FONTE_MODO', 'sharepoint'),
        'sharepoint'   => [
            'lista_categorias' => 'LT_T077_Downloads_Categorias',
            'lista_arquivos'   => 'Downloads',
            'categoria_titulo' => env('SINAPI_CATEGORIA_TITULO', 'SINAPI - Relatórios mensais - a partir de 2025'),
            'categoria_id'     => (int) env('SINAPI_CATEGORIA_ID', 888),    // reserva caso o titulo mude
            'max_itens'        => 300,
        ],
        'user_agent'   => 'SisWerk-SINAPI/1.0',
        'redirecionamentos_max' => 5,
        'timeout_pagina' => 60,
        // Links de arquivo aceitos: .zip (preferencial) ou .xlsx. O mes/ano e lido do proprio nome do link (AAAA-MM ou MMAAAA).
        'extensoes'    => ['zip', 'xlsx'],
        // Filtros opcionais sobre o link (regex PCRE, sem delimitador). Vazio = qualquer link .zip/.xlsx que contenha "sinapi".
        'link_regex'   => env('SINAPI_LINK_REGEX', ''),
        'mimes_validos' => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream', 'application/x-zip',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    ],

    'download' => [
        'timeout'   => 300,
        'max_mb'    => (int) env('SINAPI_MAX_MB', 500),
    ],

    'zip' => [
        'max_arquivos'        => 50,
        'max_descompactado_mb' => 2048,
        'razao_max'           => 200,        // descompactado / compactado (anti zip bomb)
        'extensoes_permitidas' => ['xlsx'],   // qualquer outra extensao e "arquivo inesperado"
        'extensoes_bloqueadas' => ['exe', 'dll', 'bat', 'cmd', 'com', 'scr', 'msi', 'ps1', 'vbs', 'js', 'jar', 'php', 'phtml', 'sh', 'lnk', 'xlsm', 'xlsb', 'xlam'],
    ],

    // Layout das planilhas: abas candidatas por tipo e regime (comparacao sem acento/caixa). ISD/ICD/CSD/CCD sao as siglas oficiais.
    'abas' => [
        'INSUMO'      => ['NAO_DESONERADO' => ['isd'], 'DESONERADO' => ['icd']],
        'COMPOSICAO'  => ['NAO_DESONERADO' => ['csd'], 'DESONERADO' => ['ccd']],
        'COEFICIENTE' => ['NAO_DESONERADO' => ['analitico'], 'DESONERADO' => ['analitico']],
    ],
    'cabecalho_linhas_busca' => 20,

    'uf'      => env('SINAPI_UF', 'SC'),
    'regimes' => ['NAO_DESONERADO', 'DESONERADO'],

    'comparacao' => [
        'limite_variacao_pct' => (float) env('SINAPI_LIMITE_VARIACAO', 20),
        'tolerancia_total_pct' => 1.0,       // divergencia aceita entre preco da composicao e soma dos componentes
        'tolerancia_total_abs' => 0.05,      // ... e diferenca minima em R$ (os dados oficiais tem arredondamento de centavos)
        'max_linhas_precos'   => 20000,
        'max_linhas_coef'     => 2000,
    ],
    // Pelo menos estas quantidades devem existir na competencia preparada (evita arquivo "vazio" ou de outra UF)
    'minimos' => ['INSUMO' => 100, 'COMPOSICAO' => 100],
    // Variacao total de itens aceita em relacao a competencia anterior antes de alertar (itens removidos, %)
    'removidos_alerta_pct' => 5.0,

    // Fila exclusiva. Para rodar de verdade: QUEUE_CONNECTION=database e php artisan queue:work --queue=sinapi --timeout=1850
    'fila' => [
        'nome'      => 'sinapi',
        'conexao'   => env('SINAPI_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'sync') === 'sync' ? null : 'sinapi'),   // null = sync (executa na hora, sem worker); com fila real usa a conexao propria "sinapi"
        'tentativas' => 3,
        'backoff'   => [60, 300, 900],
        'timeouts'  => ['verificar' => 120, 'baixar' => 300, 'validar' => 900, 'preparar' => 1800, 'importar' => 1800, 'publicar' => 300],
    ],

    // Agendamento: verificacao diaria. O horario vem do .env (a tela mostra, nao reagenda).
    'agenda' => [
        'ativo'   => filter_var(env('SINAPI_AGENDA_ATIVA', false), FILTER_VALIDATE_BOOLEAN),
        'horario' => env('SINAPI_HORARIO', '06:20'),
        // Bases (conexoes) que recebem a automacao. Vazio = todas as bases que possuem orc_sinapi_importacoes.
        'bases'   => array_values(array_filter(array_map('trim', explode(',', (string) env('SINAPI_BASES', ''))))),
    ],

    'estados' => [
        'DETECTADA' => 'Detectada', 'DOWNLOAD_EM_ANDAMENTO' => 'Baixando', 'ARQUIVO_BAIXADO' => 'Arquivo baixado', 'EM_VALIDACAO' => 'Em validação',
        'ARQUIVO_INVALIDO' => 'Arquivo inválido', 'PREPARANDO' => 'Preparando', 'AGUARDANDO_APROVACAO' => 'Aguardando aprovação', 'IMPORTANDO' => 'Importando',
        'IMPORTADA' => 'Importada', 'PUBLICADA' => 'Publicada', 'RETIFICACAO_DETECTADA' => 'Retificação detectada', 'CANCELADA' => 'Cancelada', 'ERRO' => 'Erro',
    ],

    // Notificacao por e-mail (usa a configuracao de e-mail ja existente). Vazio = sem e-mail.
    'notificar' => array_values(array_filter(array_map('trim', explode(',', (string) env('SINAPI_NOTIFICAR', ''))))),

    'upload' => ['extensoes' => ['zip', 'xlsx'], 'max_mb' => (int) env('SINAPI_MAX_MB', 500)],
];
