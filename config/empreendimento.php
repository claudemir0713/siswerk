<?php

/**
 * Modulo "Estruturacao do Empreendimento" (apos a Aquisicao de Terreno). Regras parametrizaveis; nada aqui e tabela legada.
 */
return [
    'rota_menu'       => 'emp.index',
    'rota_permissoes' => 'emp.permissoes',

    // Ids de usuario (users.id) com todas as acoes. Ex.: EMP_ADMINS=1,2 (os administradores do modulo de Terrenos tambem valem).
    'administradores' => array_values(array_unique(array_filter(array_map('intval', array_merge(
        explode(',', (string) env('EMP_ADMINS', '')),
        explode(',', (string) env('TERRENO_ADMINS', ''))
    ))))),

    // Parametros sugeridos na constituicao (editaveis por empreendimento).
    'parametros' => ['margem_minima' => (float) env('EMP_MARGEM_MINIMA', 18), 'tir_minima' => (float) env('EMP_TIR_MINIMA', 16), 'bdi' => 21.5, 'moeda' => 'BRL', 'indice' => 'CUB-SC'],

    'etapas' => [
        'CONSTITUICAO' => 'Constituição',
        'PRODUTO'      => 'Produto',
        'ESTRUTURA'    => 'Estrutura física',
        'PROJETOS'     => 'Projetos',
        'LICENCAS'     => 'Licenças',
        'VIABILIDADE'  => 'Viabilidade',
        'LIBERACAO'    => 'Liberação',
        'LIBERADO'     => 'Liberado',
    ],

    'tipos'   => ['Residencial vertical', 'Residencial horizontal', 'Comercial', 'Uso misto', 'Loteamento'],
    'padroes' => ['Econômico', 'Médio', 'Alto'],
    'indices' => ['CUB-SC', 'INCC', 'IPCA', 'IGP-M'],

    'tipos_estrutura' => ['OBRA' => 'Obra', 'BLOCO' => 'Bloco', 'PAVIMENTO' => 'Pavimento', 'GARAGEM' => 'Garagem', 'AREA_COMUM' => 'Área comum', 'INFRA' => 'Infraestrutura externa'],
    // Gerador da Estrutura física por intervalos. classes: classificação do pavimento. 'tipo' é o tipo do item em emp_estrutura
    // (GARAGEM e AREA_COMUM carregam área própria no quadro de áreas); 'unidades' diz se o pavimento aceita unidade imobiliária.
    // Lazer só vira AREA_COMUM quando não recebe unidade; com unidade, o item é PAVIMENTO.
    'estrutura_fisica' => [
        'max_pavimentos' => 120,
        'max_por_pavimento' => 30,
        'max_unidades' => 3000,
        'classes' => [
            'TERREO'      => ['rotulo' => 'Térreo',               'tipo' => 'PAVIMENTO',  'unidades' => true],
            'GARAGEM'     => ['rotulo' => 'Garagem',              'tipo' => 'GARAGEM',    'unidades' => false],
            'LAZER'       => ['rotulo' => 'Lazer',                'tipo' => 'AREA_COMUM', 'unidades' => true],
            'RESIDENCIAL' => ['rotulo' => 'Residencial / duplex', 'tipo' => 'PAVIMENTO',  'unidades' => true],
            'COMERCIAL'   => ['rotulo' => 'Comercial',            'tipo' => 'PAVIMENTO',  'unidades' => true],
            'COBERTURA'   => ['rotulo' => 'Cobertura',            'tipo' => 'PAVIMENTO',  'unidades' => true],
            'TECNICO'     => ['rotulo' => 'Técnico',              'tipo' => 'AREA_COMUM', 'unidades' => false],
            'OUTRO'       => ['rotulo' => 'Outro',                'tipo' => 'PAVIMENTO',  'unidades' => true],
        ],
    ],
    'situacoes_unidade' => ['Planejada', 'Configurada', 'Reservada', 'Bloqueada'],
    'posicoes_solares'  => ['Norte', 'Sul', 'Leste', 'Oeste', 'Norte/Leste', 'Norte/Oeste', 'Sul/Leste', 'Sul/Oeste'],

    // Disciplinas criadas na constituicao: [nome, projeto minimo?]
    'disciplinas_padrao' => [
        ['Arquitetônico', true], ['Estrutural', true], ['Hidrossanitário', true], ['Elétrico e telecomunicações', true],
        ['Preventivo contra incêndio', true], ['Fundações e geotecnia', false], ['Paisagismo', false], ['Climatização', false],
    ],
    'situacoes_projeto' => ['Não iniciado', 'Em desenvolvimento', 'Em revisão', 'Compatibilização', 'Aprovado', 'Entregue'],
    'situacoes_projeto_ok' => ['Aprovado', 'Entregue'],
    'situacoes_art' => ['Pendente', 'Recebida', 'Dispensada'],

    // Licencas criadas na constituicao: [nome, orgao, bloqueio]
    'licencas_padrao' => [
        ['Consulta de viabilidade municipal', 'Prefeitura', ''],
        ['Aprovação do projeto arquitetônico', 'Prefeitura', ''],
        ['Licenciamento ambiental', 'Órgão ambiental', ''],
        ['Projeto preventivo contra incêndio', 'CBMSC', ''],
        ['Alvará de construção', 'Prefeitura', 'ALVARA_CONSTRUCAO'],
        ['Registro da incorporação', 'Registro de Imóveis', 'REGISTRO_INCORPORACAO'],
    ],
    'situacoes_licenca' => ['Não iniciada', 'Preparação', 'Protocolada', 'Pendente', 'Aprovada', 'Reprovada'],

    // Bloqueadores da liberacao (configuraveis por empreendimento em emp_bloqueadores).
    'bloqueadores' => [
        'FRACAO_IDEAL'          => 'Soma das frações ideais em 100%',
        'PROJETOS_MINIMOS'      => 'Projetos mínimos aprovados e com ART/RRT',
        'ALVARA_CONSTRUCAO'     => 'Alvará de Construção emitido',
        'REGISTRO_INCORPORACAO' => 'Registro da Incorporação',
        'VIABILIDADE_APROVADA'  => 'Viabilidade consolidada congelada',
    ],

    // Destinos liberados apos a aprovacao final e a eliminacao dos bloqueadores.
    'destinos' => [
        'ORCAMENTO_PLANEJAMENTO' => 'Orçamento e Planejamento',
        'COMERCIAL'              => 'Comercial',
        'ENGENHARIA'             => 'Projetos e Engenharia',
        'FINANCEIRO'             => 'Financeiro do empreendimento',
    ],

    // Cenarios da viabilidade: variacao do VGV (%), do custo (%) e da velocidade de vendas (fator).
    'cenarios' => [
        'CONSERVADOR' => ['VGV -8%, custo +5%, vendas -25%', -8, 5, 0.75],
        'PROVAVEL'    => ['Premissas da versão', 0, 0, 1.0],
        'OTIMISTA'    => ['VGV +5%, custo estável, vendas +25%', 5, 0, 1.25],
    ],

    // Acao => descricao. A acao "aprovar" aceita valor_limite (alcada sobre o custo total).
    'acoes' => [
        'visualizar' => 'Visualizar empreendimentos',
        'estruturar' => 'Dados, produto, estrutura e unidades',
        'projetar'   => 'Projetos e licenças',
        'viabilizar' => 'Viabilidade consolidada',
        'liberar'    => 'Solicitar aprovação final e liberar',
        'aprovar'    => 'Aprovar / recusar liberação (alçada)',
        'excluir'    => 'Excluir registros sem vínculos',
    ],

    'anexo' => [
        'extensoes' => ['pdf', 'jpg', 'jpeg', 'png', 'dwg', 'dxf', 'doc', 'docx', 'xls', 'xlsx', 'zip', 'kml'],
        'max_kb'    => 51200,
    ],
];
