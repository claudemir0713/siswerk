<?php

/**
 * Modulo "Execucao e Diario de Obra" (apos Suprimentos e Contratos). Regras parametrizaveis.
 * Etapa 1: linha de base (fotografia imutavel do orcamento aprovado: EAP, cronograma fisico e quantidades), atividades vinculadas
 * a EAP/local/projeto, plano mensal derivado e painel. Cria apenas tabelas exe_*; le orc_*, emp_* e prj_* (somente leitura).
 * Medicoes e Estoque/Apropriacao NAO fazem parte deste modulo (integracao futura pelo avanco aprovado e pelo consumo apontado).
 */
return [
    'rota_menu'       => 'exe.index',
    'rota_permissoes' => 'exe.permissoes',

    'administradores' => array_values(array_unique(array_filter(array_map('intval', array_merge(
        explode(',', (string) env('EXE_ADMINS', '')),
        explode(',', (string) env('SUP_ADMINS', '')),
        explode(',', (string) env('COM_ADMINS', '')),
        explode(',', (string) env('ORC_ADMINS', '')),
        explode(',', (string) env('PRJ_ADMINS', '')),
        explode(',', (string) env('EMP_ADMINS', '')),
        explode(',', (string) env('TERRENO_ADMINS', ''))
    ))))),

    'situacoes_linha_base' => ['VIGENTE' => 'Vigente', 'SUPERADA' => 'Superada'],

    // situacao da atividade: so LIBERADA em diante aceita execucao (apontamentos, nas proximas etapas)
    'situacoes_atividade' => [
        'PLANEJADA' => 'Planejada', 'LIBERADA' => 'Liberada', 'EM_EXECUCAO' => 'Em execução',
        'CONCLUIDA' => 'Concluída', 'CANCELADA' => 'Cancelada',
    ],
    'atividade_editavel'   => ['PLANEJADA', 'LIBERADA'],
    'atividade_liberavel'  => ['PLANEJADA'],

    'tipos_local' => [
        'OBRA' => 'Obra', 'BLOCO' => 'Bloco', 'PAVIMENTO' => 'Pavimento', 'UNIDADE' => 'Unidade',
        'AREA_COMUM' => 'Área comum', 'GERAL' => 'Geral',
    ],
    // tipos de no da EAP do orcamento que viram local da atividade
    'eap_tipo_local' => ['OBRA' => 'OBRA', 'BLOCO' => 'BLOCO', 'PAVIMENTO' => 'PAVIMENTO', 'UNIDADE' => 'UNIDADE', 'AREA_COMUM' => 'AREA_COMUM'],

    // a liberacao da atividade exige projeto (disciplina) com versao APROVADA
    'projeto_obrigatorio' => true,
    'status_versao_liberada' => 'Aprovada',
    // pacote do orcamento (prj_pacotes) precisa estar liberado para gerar a linha de base
    'pacote_liberado' => 'LIBERADO',

    // etapa 2: planejamento semanal e restricoes
    'tipos_restricao' => ['PROJETO' => 'Projeto', 'MATERIAL' => 'Material', 'EQUIPE' => 'Equipe', 'EQUIPAMENTO' => 'Equipamento', 'FRENTE' => 'Frente de serviço', 'SEGURANCA' => 'Segurança'],
    'situacoes_restricao' => ['ABERTA' => 'Aberta', 'ELIMINADA' => 'Eliminada', 'CANCELADA' => 'Cancelada'],
    'situacoes_semana' => ['RASCUNHO' => 'Em elaboração', 'COMPROMETIDA' => 'Comprometida', 'ENCERRADA' => 'Encerrada'],
    'lookahead_semanas' => 6,
    // atividade so entra no plano semanal se estiver em uma destas situacoes
    'atividade_planejavel' => ['LIBERADA', 'EM_EXECUCAO'],

    // etapa 3: equipes, equipamentos e alocacoes
    'tipos_equipe' => ['PROPRIA' => 'Própria', 'TERCEIRIZADA' => 'Terceirizada'],
    'posses_equipamento' => ['PROPRIO' => 'Próprio', 'LOCADO' => 'Locado'],
    'tipos_indisponibilidade' => ['MANUTENCAO' => 'Manutenção', 'QUEBRA' => 'Quebra', 'AGUARDA_PECA' => 'Aguardando peça', 'OUTRO' => 'Outro'],
    'situacoes_alocacao' => ['ATIVA' => 'Ativa', 'ENCERRADA' => 'Encerrada', 'CANCELADA' => 'Cancelada'],

    // etapa 4: diario de obra e apontamentos
    'climas' => ['SOL' => 'Sol', 'NUBLADO' => 'Nublado', 'CHUVA' => 'Chuva', 'CHUVA_FORTE' => 'Chuva forte'],
    'situacoes_diario' => ['RASCUNHO' => 'Em elaboração', 'ENVIADO' => 'Enviado', 'CONFERIDO' => 'Conferido', 'APROVADO' => 'Aprovado'],
    'tipos_ocorrencia' => ['PROJETO' => 'Projeto', 'MATERIAL' => 'Material', 'EQUIPE' => 'Equipe', 'EQUIPAMENTO' => 'Equipamento', 'FORNECEDOR' => 'Fornecedor', 'CLIMA' => 'Clima', 'SEGURANCA' => 'Segurança', 'OUTRO' => 'Outro'],
    // quem elaborou o diario nao o confere nem o aprova (administradores ficam isentos)
    'segregacao_diario' => true,
    // acima do previsto: justificativa no apontamento e, na aprovacao, alcada em % do previsto (permissao autorizar_excedente)
    'tolerancia_qtd' => 0.00005,

    // etapa 6: impedimentos, fotos e alteracoes de projeto
    'situacoes_impedimento' => ['REGISTRADO' => 'Registrado', 'EM_TRATAMENTO' => 'Em tratamento', 'VALIDACAO' => 'Em validação', 'ENCERRADO' => 'Encerrado', 'CANCELADO' => 'Cancelado'],
    'prioridades' => ['CRITICA' => 'Crítica', 'ALTA' => 'Alta', 'MEDIA' => 'Média', 'BAIXA' => 'Baixa'],
    'origens_alteracao' => ['CLIENTE' => 'Cliente', 'COMPATIBILIZACAO' => 'Compatibilização', 'CAMPO' => 'Campo', 'PROJETISTA' => 'Projetista', 'OUTRO' => 'Outro'],
    'cobrancas' => ['CLIENTE' => 'Cliente', 'CONSTRUTORA' => 'Construtora', 'TERCEIRO' => 'Terceiro', 'NAO_APLICA' => 'Não aplicável'],
    'situacoes_alteracao' => ['SOLICITADA' => 'Solicitada', 'EM_ANALISE' => 'Em análise', 'EM_APROVACAO' => 'Em aprovação', 'APROVADA' => 'Aprovada', 'LIBERADA' => 'Liberada para execução', 'REPROVADA' => 'Reprovada', 'CANCELADA' => 'Cancelada'],
    'alteracao_abertas' => ['SOLICITADA', 'EM_ANALISE', 'EM_APROVACAO', 'APROVADA'],
    'foto_extensoes' => ['jpg', 'jpeg', 'png', 'webp'],
    'foto_max_kb' => 10240,

    // etapa 7: reprogramacao, relatorios e auditoria
    'situacoes_reprogramacao' => ['RASCUNHO' => 'Em elaboração', 'APROVADA' => 'Aprovada', 'REJEITADA' => 'Rejeitada', 'CANCELADA' => 'Cancelada'],
    'causas_reprogramacao' => ['CHUVA' => 'Chuva / clima', 'PROJETO' => 'Projeto', 'MATERIAL' => 'Material', 'EQUIPE' => 'Equipe', 'CLIENTE' => 'Cliente', 'ALTERACAO' => 'Alteração de projeto', 'OUTRA' => 'Outra'],
    'relatorios' => [
        'LINHA_BASE' => 'Linhas de base e programação vigente × original', 'ATIVIDADES' => 'Atividades: situação, local, responsável e avanço', 'SEMANAS' => 'Planos semanais e compromissos',
        'PPC' => 'PPC semanal', 'RESTRICOES' => 'Restrições das atividades', 'RECURSOS' => 'Alocação de equipes e equipamentos', 'DIARIOS' => 'Diários de obra', 'APONTAMENTOS' => 'Apontamentos',
        'AVANCO' => 'Fechamentos de avanço físico', 'PRODUTIVIDADE' => 'Produtividade: meta × realizado', 'IMPEDIMENTOS' => 'Impedimentos', 'ALTERACOES' => 'Alterações de projeto', 'REPROGRAMACOES' => 'Reprogramações', 'AUDITORIA' => 'Trilha de auditoria',
    ],

    'acoes' => [
        'visualizar'         => 'Visualizar execução e diário de obra',
        'planejar'           => 'Gerar linha de base e editar atividades (local, responsável, projeto)',
        'liberar_atividade'  => 'Liberar atividade para execução (projeto liberado)',
        'cancelar_atividade' => 'Cancelar atividade (com justificativa)',
        'auditar'            => 'Consultar a trilha de auditoria da execução',
        'planejar_semana'    => 'Montar o plano semanal (compromissos por atividade e dia)',
        'comprometer_semana' => 'Comprometer o plano semanal (congela os compromissos)',
        'gerir_restricoes'   => 'Registrar, eliminar e cancelar restrições das atividades',
        'gerir_equipes'      => 'Cadastrar e editar equipes (próprias e terceirizadas)',
        'gerir_equipamentos' => 'Cadastrar equipamentos e registrar indisponibilidades',
        'alocar_recursos'    => 'Alocar equipes e equipamentos às atividades',
        'elaborar_diario'    => 'Elaborar o diário de obra e lançar apontamentos',
        'conferir_diario'    => 'Conferir o diário enviado (ou devolvê-lo)',
        'aprovar_diario'     => 'Aprovar o diário conferido (o avanço físico nasce daqui)',
        'gerir_impedimentos' => 'Registrar e tratar impedimentos',
        'validar_impedimento' => 'Validar o encerramento de impedimentos (quem trata não valida)',
        'anexar_fotos'       => 'Enviar e remover fotos e evidências',
        'solicitar_alteracao' => 'Solicitar alteração de projeto na execução',
        'analisar_alteracao' => 'Analisar prazo e custo da alteração',
        'aprovar_alteracao'  => 'Aprovar alteração de projeto (alçada em R$ do impacto de custo)',
        'liberar_alteracao'  => 'Liberar a execução da alteração (nova versão de projeto aprovada)',
        'reprogramar'        => 'Solicitar reprogramação do cronograma (a linha de base original é preservada)',
        'aprovar_reprogramacao' => 'Aprovar ou rejeitar reprogramações (quem solicita não aprova)',
        'relatorios'         => 'Gerar e exportar relatórios do módulo',
        'fechar_avanco'      => 'Fechar o avanço físico da competência (fotografia para as medições)',
        'autorizar_excedente' => 'Autorizar apontamento acima do previsto (limite em % do previsto)',
    ],
];
