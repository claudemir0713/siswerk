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
        'UNIDADE' => 'Unidade', 'AREA_COMUM' => 'Área comum', 'ETAPA' => 'Etapa', 'SERVICO' => 'Serviço', 'ATIVIDADE' => 'Atividade',
    ],
    'eap_filhos' => [
        'EMPREENDIMENTO' => ['OBRA', 'BLOCO', 'AREA_COMUM', 'ETAPA'],
        'OBRA'           => ['BLOCO', 'AREA_COMUM', 'ETAPA', 'PAVIMENTO'],
        'BLOCO'          => ['PAVIMENTO', 'AREA_COMUM', 'ETAPA', 'UNIDADE'],
        'PAVIMENTO'      => ['UNIDADE', 'AREA_COMUM', 'ETAPA'],
        'UNIDADE'        => ['ETAPA', 'SERVICO'],
        'AREA_COMUM'     => ['ETAPA', 'SERVICO'],
        'ETAPA'          => ['ETAPA', 'SERVICO'],
        'SERVICO'        => ['SERVICO', 'ATIVIDADE'],   // item orcamentario/subservico e atividade (so o servico recebe preco)
        'ATIVIDADE'      => ['ATIVIDADE'],
    ],
    // EAP recursiva: o nivel e a posicao na arvore; a natureza e o papel do item. A natureza define o "tipo" interno (compatibilidade).
    'eap_nivel_max' => 8,
    'naturezas' => ['AGRUPADOR' => 'Agrupador', 'PACOTE' => 'Pacote de trabalho', 'SERVICO' => 'Serviço', 'ATIVIDADE' => 'Atividade', 'ITEM' => 'Item orçamentário'],
    'natureza_tipo' => ['AGRUPADOR' => 'ETAPA', 'PACOTE' => 'ETAPA', 'SERVICO' => 'SERVICO', 'ITEM' => 'SERVICO', 'ATIVIDADE' => 'ATIVIDADE'],
    'totalizacoes' => ['SOMENTE_FILHOS' => 'Somente soma dos filhos', 'PROPRIO' => 'Valor próprio', 'PROPRIO_FILHOS' => 'Valor próprio + filhos'],
    'totalizacao_padrao' => ['AGRUPADOR' => 'SOMENTE_FILHOS', 'PACOTE' => 'SOMENTE_FILHOS', 'SERVICO' => 'PROPRIO', 'ITEM' => 'PROPRIO', 'ATIVIDADE' => 'PROPRIO'],
    // matriz EAP x Local
    'locais' => ['OBRA' => 'Obra', 'BLOCO' => 'Bloco', 'PAVIMENTOS' => 'Pavimento(s)', 'TIPOLOGIA' => 'Tipologia', 'UNIDADES' => 'Unidade(s) física(s)', 'GARAGEM' => 'Garagem', 'AREAS_COMUNS' => 'Áreas comuns', 'INFRA' => 'Infraestrutura externa'],
    'coberturas' => ['INTEGRAL' => 'Integral', 'PARCIAL' => 'Parcial'],
    // quantitativos
    'situacoes_quantitativo' => ['ESTIMADO' => 'Estimado', 'EM_REVISAO' => 'Em revisão', 'VALIDADO' => 'Validado', 'CONGELADO' => 'Congelado', 'SUBSTITUIDO' => 'Substituído'],
    'origens_arquivo' => ['BIM_IFC', 'REVIT', 'EBERICK', 'QIBUILDER', 'PLANILHA_PROJETISTA'],   // exigem o arquivo/documento de origem
    // unidade de medida: apelidos aceitos -> forma canonica (comparacao em maiusculas)
    'unidades_alias' => ['M²' => 'M2', 'M³' => 'M3', 'UND' => 'UN', 'UNID' => 'UN', 'UNIDADE' => 'UN', 'PC' => 'UN', 'PÇ' => 'UN', 'VERBA' => 'VB', 'SERVIÇO' => 'SV', 'SERVICO' => 'SV', 'MÊS' => 'MES', 'QUILO' => 'KG', 'METRO' => 'M', 'HORA' => 'H'],
    'regras_parametricas' => [
        'UNIDADES_TOTAL' => 'Quantidade de unidades físicas', 'AREA_PRIVATIVA_TOTAL' => 'Área privativa total (unidades)', 'AREA_CONSTRUIDA_TOTAL' => 'Área construída total (estrutura)',
        'AREA_GARAGEM' => 'Área de garagem', 'AREA_COMUM_TOTAL' => 'Área de áreas comuns', 'AREA_INFRA' => 'Área de infraestrutura externa', 'TIPOLOGIA' => 'Unidades de uma tipologia',
        'VERBA' => 'Verba / serviço global (1 SV ou VB)',
    ],
    // unidade (canonica) produzida por cada regra paramétrica; usada para filtrar as regras pelo serviço escolhido
    'regras_und' => ['UNIDADES_TOTAL' => 'UN', 'AREA_PRIVATIVA_TOTAL' => 'M2', 'AREA_CONSTRUIDA_TOTAL' => 'M2', 'AREA_GARAGEM' => 'M2', 'AREA_COMUM_TOTAL' => 'M2', 'AREA_INFRA' => 'M2', 'TIPOLOGIA' => 'UN', 'VERBA' => 'SV'],
    // tipo da estrutura fisica (emp_estrutura) -> tipo da EAP
    'estrutura_para_eap' => ['OBRA' => 'OBRA', 'BLOCO' => 'BLOCO', 'PAVIMENTO' => 'PAVIMENTO', 'AREA_COMUM' => 'AREA_COMUM', 'GARAGEM' => 'AREA_COMUM', 'INFRA' => 'AREA_COMUM'],
    // estes tipos precisam apontar para a estrutura fisica (emp_estrutura) ou unidade (emp_unidades)
    'eap_exige_vinculo' => ['OBRA', 'BLOCO', 'PAVIMENTO'],

    'origens_quantitativo' => ['PROJETO' => 'Projeto (pacote executivo)', 'LEVANTAMENTO' => 'Levantamento / planta', 'MEDICAO' => 'Medição em campo', 'IMPORTADO' => 'Planilha importada', 'MANUAL' => 'Informado manualmente',
        'BIM_IFC' => 'BIM / IFC', 'REVIT' => 'Revit', 'EBERICK' => 'Eberick', 'QIBUILDER' => 'QiBuilder', 'PLANILHA_PROJETISTA' => 'Planilha do projetista',
        'ESTRUTURA_FISICA' => 'Estrutura física', 'TIPOLOGIA' => 'Tipologia', 'PARAMETRICO' => 'Regra paramétrica'],
    'referencias_quantitativo' => ['' => 'Nenhuma', 'AREA_CONSTRUIDA' => 'Área construída (confronta o quadro de áreas)'],
    // Configuracao fisica ATUAL a preservar (somente conferencia: divergencia gera bloqueio, nunca restauracao ou correcao automatica).
    // Aplica-se ao empreendimento cujo centro de custo estiver em 'aplica_ca_cod' (2904 e 2905 = candidatos do caso em apuracao).
    'estrutura_referencia' => [
        'aplica_ca_cod' => [2904, 2905],
        'unidades' => 51, 'tipologias' => ['TIP-A' => 33, 'TIP-B' => 16, 'TIP-C' => 2],
        'area_privativa' => 3569.78, 'garagem' => 900.00, 'areas_comuns' => 1080.00, 'infra' => 600.00,
    ],
    'tolerancia_area_pct' => 1.0,          // divergencia aceita entre area do orcamento e do pacote
    'tolerancia_viabilidade_pct' => 5.0,   // diferenca aceita contra a viabilidade sem justificativa
    'memoria_min' => 10,

    'categorias_insumo' => ['MATERIAL' => 'Material', 'MAO_OBRA' => 'Mão de obra', 'EQUIPAMENTO' => 'Equipamento', 'SERVICO' => 'Serviço'],
    'fontes_preco_insumo' => ['SINAPI' => 'SINAPI', 'PRODUTO' => 'Última compra do produto', 'MANUAL' => 'Valor manual'],
    'fontes_preco_item' => ['PROPRIA' => 'Composição própria', 'SINAPI' => 'SINAPI-SC', 'COMPRA' => 'Última compra', 'MANUAL' => 'Valor manual', 'COTACAO' => 'Cotação', 'CONTRATO' => 'Contrato'],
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
        'EAP_QUANT_VALIDACAO'   => 'Validações da EAP e dos quantitativos (unidade, duplicidade, revisão, dupla contagem)',
        'CENTRO_CUSTO'          => 'Centro de custo/empreendimento não inequívoco',
        'ESTRUTURA_FISICA'      => 'Estrutura física inconsistente ou divergente da configuração preservada',
        'CUSTO_TERRENO'         => 'Custo do terreno divergente entre aprovação, proposta, contrato, ativo, financeiro e viabilidade',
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
