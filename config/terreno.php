<?php

/**
 * Modulo "Aquisicao de Terreno". Regras de negocio parametrizaveis (nada disso e tabela legada).
 */
return [
    // Rotas do menu (tabela central menu/menu_usuario) que liberam a tela e a administracao de permissoes.
    'rota_menu'       => 'terrenos.index',
    'rota_permissoes' => 'terrenos.permissoes',

    // Ids de usuario (users.id) com todas as acoes, mesmo antes de existir qualquer permissao cadastrada. Ex.: TERRENO_ADMINS=1,2
    'administradores' => array_values(array_filter(array_map('intval', explode(',', (string) env('TERRENO_ADMINS', ''))))),

    // Quando ligada (TERRENO_SEGREGACAO=true), quem prepara o pacote de aprovacao nao pode dar a aprovacao final.
    'segregacao_aprovacao' => (bool) env('TERRENO_SEGREGACAO', false),

    // Quando ligada (TERRENO_BLOQUEAR_PENDENCIAS=true), as pendencias da etapa impedem o botao "Avancar"; desligada, avanca e registra no historico.
    'bloquear_avanco_pendencias' => (bool) env('TERRENO_BLOQUEAR_PENDENCIAS', false),

    // Margem minima projetada (%) para a viabilidade poder seguir para aprovacao.
    'margem_minima' => (float) env('TERRENO_MARGEM_MINIMA', 12),

    // Validade padrao da autorizacao de aprovacao (dias) sugerida na tela.
    'validade_aprovacao_dias' => 15,

    'etapas' => [
        'OPORTUNIDADE'  => 'Oportunidade',
        'TRIAGEM'       => 'Triagem inicial',
        'DUE_DILIGENCE' => 'Due diligence',
        'VIABILIDADE'   => 'Viabilidade',
        'APROVACAO'     => 'Aprovação',
        'NEGOCIACAO'    => 'Negociação',
        'CONTRATO'      => 'Contrato',
        'FECHAMENTO'    => 'Compra',
        'CONCLUIDA'     => 'Concluída',
    ],

    'status' => ['ATIVA', 'RECUSADA', 'CANCELADA', 'CONCLUIDA'],

    // Modalidades: NOVA = fluxo atual de 8 etapas; EXISTENTE = terreno que a empresa ja possui (vinculo com centro de custo + regularizacao).
    'modalidades' => ['NOVA' => 'Nova aquisição', 'EXISTENTE' => 'Terreno já adquirido'],

    // Etapas da modalidade EXISTENTE. Ficam FORA de 'etapas' de proposito: o fluxo de 8 etapas (barra, filtros, avanço) nao muda.
    'etapas_existente' => [
        'VINCULO'       => 'Vínculo',
        'REGULARIZACAO' => 'Regularização',
        'CONCLUIDA'     => 'Concluída',
    ],

    // Regularizacao de terreno ja adquirido.
    'regularizacao' => [
        // Documentos que bloqueiam a conclusao (os demais do dossie ficam como orientacao).
        'documentos_bloqueadores' => ['Matrícula atualizada', 'Certidão de ônus reais', 'Certidões dos proprietários'],
        // Contas (fluxo.Desp) de aquisicao de terreno: o fluxo e lido SOMENTE para referencia, nunca gravado. Ex.: TERRENO_CONTAS_AQUISICAO=112,191,221,226
        'contas_aquisicao' => array_values(array_filter(array_map('intval', explode(',', (string) env('TERRENO_CONTAS_AQUISICAO', '112,191,221,226'))))),
        // Limite de lancamentos de referencia mostrados na tela.
        'limite_referencia' => 200,
    ],

    'origens'    => ['Corretor', 'Proprietário', 'Prospecção interna', 'Parceiro'],
    'prioridades' => ['Normal', 'Alta', 'Estratégica'],
    'tipos_negocio' => ['Compra direta', 'Permuta física', 'Permuta financeira', 'Compra + permuta', 'Opção de compra'],

    // Acao => descricao. A acao "aprovar" aceita valor_limite (alçada) por usuario.
    'acoes' => [
        'visualizar'         => 'Visualizar oportunidades',
        'criar'              => 'Cadastrar e editar oportunidades',
        'avancar'            => 'Avançar etapas e retornar',
        'analisar'           => 'Registrar análises, documentos e viabilidade',
        'parecer_engenharia' => 'Parecer de Engenharia',
        'parecer_arquitetura' => 'Parecer de Arquitetura',
        'parecer_prefeitura' => 'Parecer de Prefeitura (consultas e índices urbanísticos)',
        'parecer_juridico'   => 'Parecer Jurídico',
        'parecer_financeiro' => 'Parecer Financeiro',
        'preparar_aprovacao' => 'Preparar aprovação',
        'aprovar'            => 'Aprovar / recusar aquisição (alçada)',
        'negociar'           => 'Propostas e contrapropostas',
        'contratar'          => 'Contrato, assinatura e pagamentos',
        'fechar'             => 'Fechamento, financeiro e conversão',
        'excluir'            => 'Excluir oportunidade sem vínculos',
    ],

    // Itens criados ao entrar em Due diligence. [tipo, item, bloqueador]
    'analises_padrao' => [
        ['JURIDICA', 'Matrícula atualizada e proprietários conferidos', true],
        ['JURIDICA', 'Ônus, ações reais e pessoais reipersecutórias', true],
        ['JURIDICA', 'Certidões dos proprietários', true],
        ['JURIDICA', 'Confrontações e perímetro', false],
        ['URBANISTICA', 'Zoneamento e uso permitido', true],
        ['URBANISTICA', 'Coeficiente de aproveitamento e taxa de ocupação', false],
        ['URBANISTICA', 'Recuos e gabarito', false],
        ['AMBIENTAL', 'Faixa de curso d\'água / APP', true],
        ['AMBIENTAL', 'Passivo ambiental (certidão)', true],
        ['AMBIENTAL', 'Vegetação relevante', false],
        ['TECNICA', 'Levantamento planialtimétrico', true],
        ['TECNICA', 'Sondagem do solo', true],
        ['TECNICA', 'Disponibilidade de redes (água, esgoto, energia)', false],
    ],

    // Dossie documental. [tipo, obrigatorio, bloqueador]
    'documentos_padrao' => [
        ['Matrícula atualizada', true, true],
        ['Certidão de ônus reais', true, true],
        ['Certidões dos proprietários', true, true],
        ['Consulta de zoneamento', true, false],
        ['Certidão ambiental', true, true],
        ['Levantamento topográfico', true, false],
        ['Sondagem preliminar', false, false],
        ['Mapa, croqui ou levantamento', false, false],
        ['Fotos do terreno', false, false],
    ],

    // Areas de parecer exigidas antes da aprovacao (a permissao de cada uma e "parecer_" + chave em minusculas).
    'pareceres_areas' => [
        'ENGENHARIA'  => 'Engenharia',
        'ARQUITETURA' => 'Arquitetura',
        'PREFEITURA'  => 'Prefeitura',
        'JURIDICO'    => 'Jurídico',
        'FINANCEIRO'  => 'Financeiro',
    ],

    // Documentos a conferir por area antes de um parecer favoravel. [item, obrigatorio]. Podem ser incluidos outros na tela.
    'pareceres_checklist' => [
        'ENGENHARIA' => [
            ['Estudo de sondagem do solo (SPT)', true],
            ['Levantamento planialtimétrico', true],
            ['Estudo de terraplenagem e contenções', false],
            ['Viabilidade de redes (água, esgoto, energia, drenagem)', true],
            ['Estimativa preliminar de custo de obra', false],
        ],
        'ARQUITETURA' => [
            ['Estudo de massa e implantação', true],
            ['Quadro de áreas e aproveitamento (CA, TO, permeabilidade)', true],
            ['Estudo de mix e número de unidades', false],
            ['Conferência de recuos e gabarito', false],
        ],
        'PREFEITURA' => [
            ['Consulta de viabilidade', true],
            ['Índice urbanístico', true],
            ['Certidão de uso e ocupação do solo', false],
            ['Diretrizes de licenciamento e contrapartidas', false],
        ],
        'JURIDICO'   => [],
        'FINANCEIRO' => [],
    ],

    'situacoes_analise' => ['Pendente', 'Em análise', 'Conforme', 'Verificar', 'Não conforme', 'Dispensado'],
    // Situacoes que liberam um item bloqueador.
    'situacoes_ok' => ['Conforme', 'Dispensado'],

    'tipos_pagamento' => ['SINAL', 'PARCELA', 'ITBI', 'EMOLUMENTOS', 'CORRETAGEM', 'OUTROS'],
    // Tipos que compoem o preco do terreno (soma deve fechar com o contrato).
    'tipos_preco' => ['SINAL', 'PARCELA'],

    'anexo' => [
        'extensoes' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'dwg', 'kml', 'kmz'],
        'max_kb'    => 20480,
    ],
];
