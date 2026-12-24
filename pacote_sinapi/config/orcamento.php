<?php

/**
 * Modulo "Orcamento Executivo e Planejamento" (apos Projetos, Compatibilizacao e Licencas). Regras parametrizaveis.
 * Le o pacote executivo (prj_pacotes) somente para leitura; cria apenas tabelas orc_*.
 */
return [
    'rota_menu'       => 'orc.index',
    'rota_permissoes' => 'orc.permissoes',

    'administradores' => array_values(array_unique(array_filter(array_map('intval', array_merge(
        explode(',', (string) env('ORC_ADMINS', '')),
        explode(',', (string) env('PRJ_ADMINS', '')),
        explode(',', (string) env('EMP_ADMINS', '')),
        explode(',', (string) env('TERRENO_ADMINS', ''))
    ))))),

    'situacoes' => ['RASCUNHO' => 'Rascunho', 'EM_APROVACAO' => 'Em aprovação', 'APROVADO' => 'Aprovado', 'REPROVADO' => 'Reprovado', 'SUPERADO' => 'Superado'],

    // EAP: tipos e o que cada um aceita como filho. SERVICO e folha (recebe quantitativo e preco).
    'eap_tipos' => [
        'EMPREENDIMENTO' => 'Empreendimento', 'OBRA' => 'Obra', 'BLOCO' => 'Bloco', 'PAVIMENTO' => 'Pavimento',
        'UNIDADE' => 'Unidade', 'AREA_COMUM' => 'Área comum', 'ETAPA' => 'Etapa', 'SERVICO' => 'Serviço',
    ],
    'eap_filhos' => [
        'EMPREENDIMENTO' => ['OBRA', 'BLOCO', 'AREA_COMUM', 'ETAPA'],
        'OBRA'           => ['BLOCO', 'AREA_COMUM', 'ETAPA', 'PAVIMENTO'],
        'BLOCO'          => ['PAVIMENTO', 'AREA_COMUM', 'ETAPA', 'UNIDADE'],
        'PAVIMENTO'      => ['UNIDADE', 'AREA_COMUM', 'ETAPA'],
        'UNIDADE'        => ['ETAPA', 'SERVICO'],
        'AREA_COMUM'     => ['ETAPA', 'SERVICO'],
        'ETAPA'          => ['ETAPA', 'SERVICO'],
        'SERVICO'        => [],
    ],
    // tipo da estrutura fisica (emp_estrutura) -> tipo da EAP
    'estrutura_para_eap' => ['OBRA' => 'OBRA', 'BLOCO' => 'BLOCO', 'PAVIMENTO' => 'PAVIMENTO', 'AREA_COMUM' => 'AREA_COMUM', 'GARAGEM' => 'AREA_COMUM', 'INFRA' => 'AREA_COMUM'],
    // estes tipos precisam apontar para a estrutura fisica (emp_estrutura) ou unidade (emp_unidades)
    'eap_exige_vinculo' => ['OBRA', 'BLOCO', 'PAVIMENTO'],

    'origens_quantitativo' => ['PROJETO' => 'Projeto (pacote executivo)', 'LEVANTAMENTO' => 'Levantamento / planta', 'MEDICAO' => 'Medição em campo', 'IMPORTADO' => 'Planilha importada', 'MANUAL' => 'Informado manualmente'],
    'referencias_quantitativo' => ['' => 'Nenhuma', 'AREA_CONSTRUIDA' => 'Área construída (confronta o quadro de áreas)'],
    'tolerancia_area_pct' => 1.0,          // divergencia aceita entre area do orcamento e do pacote
    'tolerancia_viabilidade_pct' => 5.0,   // diferenca aceita contra a viabilidade sem justificativa
    'memoria_min' => 10,

    'categorias_insumo' => ['MATERIAL' => 'Material', 'MAO_OBRA' => 'Mão de obra', 'EQUIPAMENTO' => 'Equipamento', 'SERVICO' => 'Serviço'],
    'fontes_preco_insumo' => ['SINAPI' => 'SINAPI', 'PRODUTO' => 'Última compra do produto', 'MANUAL' => 'Valor manual'],
    'fontes_preco_item' => ['PROPRIA' => 'Composição própria', 'SINAPI' => 'SINAPI-SC', 'COMPRA' => 'Última compra', 'MANUAL' => 'Valor manual'],
    'situacoes_composicao' => ['RASCUNHO' => 'Rascunho', 'VIGENTE' => 'Vigente', 'SUPERADA' => 'Superada'],

    'sinapi' => [
        'ufs' => ['SC'], 'ufs_aceitas' => ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'],
        'regimes' => ['NAO_DESONERADO' => 'Não desonerado', 'DESONERADO' => 'Desonerado'],
        'tipos_arquivo' => ['INSUMO' => 'Insumos', 'COMPOSICAO' => 'Composições', 'COEFICIENTE' => 'Estrutura das composições (coeficientes)'],
        'extensoes' => ['csv', 'txt'],
        'max_kb' => 40960,
    ],

    'bloqueadores' => [
        'ITEM_SEM_PRECO'        => 'Item sem preço ou composição',
        'QUANT_SEM_ORIGEM'      => 'Quantitativo sem origem ou memória de cálculo',
        'DIVERGENCIA_PROJETO'   => 'Divergência entre projeto e orçamento',
        'VERSAO_PROJETO'        => 'Versão de projeto diferente do pacote aprovado',
        'SINAPI_PENDENTE'       => 'Vínculo SINAPI pendente',
        'COMPOSICAO_INCOMPLETA' => 'Composição incompleta',
        'CRONOGRAMA'            => 'Cronograma físico ou financeiro não fechado',
        'EAP_SEM_VINCULO'       => 'EAP sem vínculo com obra, bloco ou serviço',
        'DIFERENCA_VIABILIDADE' => 'Diferença não justificada contra a viabilidade',
        'PLANO_COMPRAS'         => 'Plano de compras inconsistente',
        'PACOTE_PENDENCIA'      => 'Pendência crítica do pacote executivo',
    ],

    'acoes' => [
        'visualizar' => 'Visualizar orçamentos',
        'estruturar' => 'EAP e quantitativos',
        'precificar' => 'Composições, preços e vínculos',
        'importar'   => 'Importar SINAPI',
        'sinapi_ver'       => 'Automação SINAPI: monitorar',
        'sinapi_executar'  => 'Automação SINAPI: verificar, importar manualmente e reprocessar',
        'sinapi_aprovar'   => 'Automação SINAPI: aprovar, publicar e cancelar competência',
        'sinapi_config'    => 'Automação SINAPI: configurar',
        'planejar'   => 'Cronogramas e plano de compras',
        'revisar'    => 'Criar orçamento e novas revisões',
        'aprovar'    => 'Aprovar orçamento-base (alçada)',
        'excluir'    => 'Excluir registros sem vínculos',
    ],

    'anexo' => ['extensoes' => ['csv', 'txt'], 'max_kb' => 40960],
];
