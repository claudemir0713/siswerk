<?php

/**
 * Modulo "Projetos, Compatibilizacao e Licencas" (apos a Estruturacao do Empreendimento). Regras parametrizaveis.
 * Estende as tabelas emp_projetos/emp_projeto_versoes/emp_compatibilizacoes/emp_licencas (so colunas novas) e cria prj_*.
 */
return [
    'rota_menu'       => 'prj.index',
    'rota_permissoes' => 'prj.permissoes',

    // Ids de usuario (users.id) com todas as acoes. Os administradores dos modulos de Estruturacao e Terrenos tambem valem.
    'administradores' => array_values(array_unique(array_filter(array_map('intval', array_merge(
        explode(',', (string) env('PRJ_ADMINS', '')),
        explode(',', (string) env('EMP_ADMINS', '')),
        explode(',', (string) env('TERRENO_ADMINS', ''))
    ))))),

    // Ciclo de vida da disciplina (a situacao de emp_projetos continua usando os valores que a Estruturacao ja aceita).
    'fases' => [
        'PLANEJADA' => 'Planejada', 'A_CONTRATAR' => 'A contratar', 'CONTRATADA' => 'Contratada', 'EM_EXECUCAO' => 'Em execução',
        'COMPATIBILIZACAO' => 'Compatibilização', 'APROVADO' => 'Aprovado internamente', 'ENTREGUE' => 'Entregue',
    ],
    'status_versao' => ['Em análise', 'Aprovada', 'Superada', 'Rejeitada'],
    'tipos_arquivo' => ['PROJETO' => 'Projeto', 'MEMORIAL' => 'Memorial', 'ESPECIFICACAO' => 'Especificação', 'OUTRO' => 'Outro'],

    'prioridades'   => ['Crítica', 'Alta', 'Média', 'Baixa'],
    'etapas_compat' => ['Identificado', 'Em análise', 'Em correção', 'Validação', 'Encerrado'],

    'situacoes_proposta' => ['Recebida', 'Recomendada', 'Escolhida', 'Descartada'],
    'situacoes_contrato' => ['Rascunho', 'Aprovado', 'Em execução', 'Concluído', 'Cancelado'],
    'situacoes_etapa'    => ['Prevista', 'Liberada', 'Lançada', 'Cancelada'],
    'situacoes_aditivo'  => ['Proposto', 'Aprovado', 'Recusado'],

    'conselhos'  => ['CREA', 'CAU', 'CFT'],
    'tipos_art'  => ['ART', 'RRT', 'TRT'],
    'situacoes_art' => ['Pendente', 'Válida', 'Vencida', 'Cancelada'],

    'situacoes_licenca'    => ['Não iniciada', 'Preparação', 'Protocolada', 'Em análise', 'Pendente', 'Aprovada', 'Reprovada'],
    'bloqueia'             => ['Orçamento', 'Obra', 'Comercial'],
    'situacoes_exigencia'  => ['Aberta', 'Em correção', 'Respondida', 'Reenviada', 'Atendida'],

    // Catalogo inicial de licencas (municipio/UF em branco = vale para qualquer municipio). Editavel na tela, por municipio e orgao.
    'licencas_modelo_padrao' => [
        ['Consulta de viabilidade municipal', 'Prefeitura', null],
        ['Aprovação do projeto arquitetônico', 'Prefeitura', 'Orçamento'],
        ['Licenciamento ambiental', 'Órgão ambiental', null],
        ['Projeto preventivo contra incêndio', 'Corpo de Bombeiros', null],
        ['Alvará de construção', 'Prefeitura', 'Obra'],
        ['Registro da incorporação', 'Registro de Imóveis', 'Comercial'],
    ],

    'bloqueadores' => [
        'CONFLITO_CRITICO'          => 'Nenhum conflito crítico aberto',
        'PROJETO_OBRIGATORIO'       => 'Projetos obrigatórios presentes e aprovados',
        'VERSAO_DIVERGENTE'         => 'Versões coerentes entre as disciplinas',
        'QUADRO_AREAS'              => 'Quadro de áreas consistente',
        'ART_RRT'                   => 'ART/RRT obrigatória presente',
        'MEMORIAL'                  => 'Memoriais compatíveis com os projetos',
        'EXIGENCIA_IMPEDITIVA'      => 'Sem exigência impeditiva de órgão em aberto',
        'VIABILIDADE_ATUALIZADA'    => 'Viabilidade atualizada após alterações relevantes',
        'ARQUIVO_SUBSTITUIDO'       => 'Nenhum arquivo aprovado alterado sem nova versão',
    ],

    'situacoes_pacote' => ['RASCUNHO', 'BLOQUEADO', 'LIBERADO', 'SUPERADO'],

    'acoes' => [
        'visualizar'    => 'Visualizar projetos e licenças',
        'planejar'      => 'Plano de projetos e cronograma',
        'contratar'     => 'Propostas, contratos, aditivos e pagamentos',
        'aprovar'       => 'Aprovar contratação e aditivos (alçada)',
        'versionar'     => 'Enviar e aprovar versões; ciência',
        'compatibilizar' => 'Compatibilização',
        'licenciar'     => 'ART/RRT, licenças e exigências',
        'pacote'        => 'Gerar o pacote de orçamento executivo',
        'liberar'       => 'Liberar o pacote ao orçamento executivo',
        'excluir'       => 'Excluir registros sem vínculos',
    ],

    'anexo' => [
        'extensoes' => ['pdf', 'jpg', 'jpeg', 'png', 'dwg', 'dxf', 'doc', 'docx', 'xls', 'xlsx', 'zip', 'rvt', 'ifc', 'skp', 'kml'],
        'max_kb'    => 102400,
    ],
];
