<?php

/**
 * Modulo "Comercial e Vendas" (apos Orcamento Executivo). Regras parametrizaveis.
 * Etapa 1: tabelas de venda versionadas, regras de preco, espelho de unidades, bloqueios e concorrencia.
 * Cria apenas tabelas com_*; le emp_*, orc_* (somente leitura) e cli/fluxo/reservas legados sem alterar.
 */
return [
    'rota_menu'       => 'com.index',
    'rota_permissoes' => 'com.permissoes',

    'administradores' => array_values(array_unique(array_filter(array_map('intval', array_merge(
        explode(',', (string) env('COM_ADMINS', '')),
        explode(',', (string) env('ORC_ADMINS', '')),
        explode(',', (string) env('PRJ_ADMINS', '')),
        explode(',', (string) env('EMP_ADMINS', '')),
        explode(',', (string) env('TERRENO_ADMINS', ''))
    ))))),

    'finalidades' => ['VENDA' => 'Venda direta', 'LANCAMENTO' => 'Lançamento', 'ESTOQUE' => 'Estoque / revenda'],
    'permite_tabelas_simultaneas' => false,    // so uma tabela vigente por empreendimento e finalidade

    'situacoes_tabela' => ['RASCUNHO' => 'Rascunho', 'EM_ANALISE' => 'Em análise', 'APROVADA' => 'Aprovada', 'PUBLICADA' => 'Publicada', 'ENCERRADA' => 'Encerrada', 'SUBSTITUIDA' => 'Substituída'],

    // situacao comercial da unidade
    'situacoes_unidade' => [
        'DISPONIVEL' => 'Disponível', 'EM_PROPOSTA' => 'Em proposta', 'RESERVADA' => 'Reservada', 'VENDIDA' => 'Vendida',
        'BLOQ_COMERCIAL' => 'Bloqueada comercialmente', 'BLOQ_TECNICO' => 'Bloqueada tecnicamente', 'DISTRATADA' => 'Distratada',
        'PERMUTADA' => 'Permutada', 'INDISPONIVEL' => 'Indisponível',
    ],
    // transicoes permitidas pela tela (manuais). As demais so pelos servicos de proposta, reserva e contrato (origem do fluxo).
    'transicoes_manuais' => [
        'DISPONIVEL'     => ['BLOQ_COMERCIAL', 'BLOQ_TECNICO', 'INDISPONIVEL'],
        'BLOQ_COMERCIAL' => ['DISPONIVEL', 'BLOQ_TECNICO', 'INDISPONIVEL'],
        'BLOQ_TECNICO'   => ['DISPONIVEL', 'BLOQ_COMERCIAL', 'INDISPONIVEL'],
        'INDISPONIVEL'   => ['DISPONIVEL', 'BLOQ_COMERCIAL', 'BLOQ_TECNICO'],
        'DISTRATADA'     => ['DISPONIVEL', 'BLOQ_COMERCIAL'],
    ],
    // transicoes de fluxo (usadas pelas proximas etapas via ComUnidadeService::transicao)
    'transicoes_fluxo' => [
        'DISPONIVEL'  => ['EM_PROPOSTA', 'RESERVADA'],
        'EM_PROPOSTA' => ['DISPONIVEL', 'RESERVADA'],
        'RESERVADA'   => ['DISPONIVEL', 'VENDIDA', 'EM_PROPOSTA'],
        'VENDIDA'     => ['DISTRATADA', 'PERMUTADA'],
        'PERMUTADA'   => ['DISTRATADA'],
        'DISTRATADA'  => ['DISPONIVEL', 'EM_PROPOSTA', 'RESERVADA'],
    ],

    'tipos_regra' => [
        'PAVIMENTO'  => 'Por pavimento (valor por andar acima do 1º)', 'SOLAR' => 'Posição solar', 'VISTA' => 'Vista', 'DIFERENCIAL' => 'Diferencial (esquina, terraço, acabamento...)',
        'VAGA_ADICIONAL' => 'Vaga adicional (acima do padrão)', 'ACRESCIMO' => 'Acréscimo geral', 'REDUTOR' => 'Redutor geral',
    ],
    'modos_regra' => ['PCT' => 'Percentual do preço-base', 'VALOR' => 'Valor em R$'],

    'tipos_complemento' => ['VAGA' => 'Vaga de garagem', 'DEPOSITO' => 'Depósito', 'AREA_COMERCIAL' => 'Área comercial'],
    'situacoes_complemento' => ['DISPONIVEL' => 'Disponível', 'VINCULADO' => 'Vinculado à unidade', 'VENDIDO' => 'Vendido', 'BLOQUEADO' => 'Bloqueado'],

    'bloqueadores_tabela' => [
        'EMP_LIBERADO'  => 'Empreendimento liberado comercialmente',
        'PARAMETROS'    => 'Parâmetros da tabela completos',
        'UNID_SEM_PRECO' => 'Unidade sem preço',
        'MARGEM_MINIMA' => 'Margem abaixo do mínimo',
        'PRECO_MANUAL'  => 'Preço manual sem justificativa',
        'VIGENCIA'      => 'Vigência inválida ou sobreposta',
    ],

    // ------------------------------------------------------------------ etapa 2: CRM, propostas e alçadas
    'origens_lead' => ['PORTAL' => 'Portal imobiliário', 'INDICACAO' => 'Indicação', 'CORRETOR' => 'Corretor', 'SITE' => 'Site', 'PLANTAO' => 'Plantão / stand', 'REDES' => 'Redes sociais', 'OUTRO' => 'Outro'],
    'canais' => ['DIRETO' => 'Venda direta', 'IMOBILIARIA' => 'Imobiliária parceira', 'CORRETOR' => 'Corretor autônomo', 'DIGITAL' => 'Digital'],
    'funil' => ['NOVO' => 'Novo contato', 'QUALIFICACAO' => 'Qualificação', 'ATENDIMENTO' => 'Atendimento', 'VISITA' => 'Visita', 'SIMULACAO' => 'Simulação', 'PROPOSTA' => 'Proposta', 'RESERVA' => 'Reserva', 'CONTRATO' => 'Contrato', 'GANHO' => 'Ganho', 'PERDIDO' => 'Perdido'],
    'funil_manual' => ['NOVO', 'QUALIFICACAO', 'ATENDIMENTO', 'VISITA', 'SIMULACAO', 'PERDIDO'],      // proposta, reserva, contrato e ganho seguem o fluxo próprio
    'temperaturas' => ['FRIA' => 'Fria', 'MORNA' => 'Morna', 'QUENTE' => 'Quente'],
    'tipos_contato' => ['CONTATO' => 'Contato', 'VISITA' => 'Visita', 'TAREFA' => 'Tarefa', 'OBSERVACAO' => 'Observação'],
    'motivos_perda' => ['PRECO' => 'Preço', 'CONDICAO' => 'Condição de pagamento', 'CONCORRENTE' => 'Foi para concorrente', 'DESISTIU' => 'Desistiu da compra', 'CREDITO' => 'Crédito negado', 'SEM_RETORNO' => 'Sem retorno', 'OUTRO' => 'Outro'],

    'situacoes_proposta' => ['RASCUNHO' => 'Rascunho', 'CALCULADA' => 'Calculada', 'ENVIADA' => 'Enviada', 'EM_APROVACAO' => 'Em aprovação', 'APROVADA' => 'Aprovada', 'RECUSADA' => 'Recusada', 'EXPIRADA' => 'Expirada', 'CONVERTIDA' => 'Convertida em reserva', 'CANCELADA' => 'Cancelada'],
    'propostas_abertas' => ['ENVIADA', 'EM_APROVACAO', 'APROVADA'],            // seguram a unidade como "em proposta"
    'indices_aceitos' => ['CUB-SC', 'INCC', 'IPCA', 'IGP-M', 'INPC', 'Sem correção'],
    'tipos_parcela' => ['SINAL' => 'Sinal', 'ENTRADA' => 'Entrada', 'MENSAL' => 'Mensal', 'REFORCO' => 'Reforço', 'CHAVES' => 'Parcela nas chaves', 'FINANCIAMENTO' => 'Financiamento', 'PERMUTA' => 'Permuta'],
    'papeis_participante' => ['COMPRADOR' => 'Comprador', 'CONJUGE' => 'Cônjuge', 'PROCURADOR' => 'Procurador', 'PARTICIPANTE' => 'Participante'],
    'segregacao_aprovacao' => true,                                                // quem prepara a proposta não a aprova (administrador é exceção)
    // limites padrão sem alçada (acima disso a proposta exige aprovador com alçada)
    'limites_padrao' => ['mensais_max' => 60, 'carencia_max_meses' => 0, 'reforcos_max_pct' => 30, 'chaves_max_pct' => 30],
    'tipos_alcada' => [
        'DESCONTO' => 'Desconto (%)', 'MARGEM' => 'Margem abaixo do mínimo (pontos %)', 'ENTRADA' => 'Entrada abaixo do mínimo (pontos %)', 'PRAZO' => 'Prazo das mensais (meses acima do padrão)', 'CARENCIA' => 'Carência (meses)',
        'REFORCOS' => 'Reforços (% do preço)', 'SALDO_CHAVES' => 'Saldo nas chaves (% do preço)', 'JUROS' => 'Juros após as chaves (% a.m.)', 'INDICE' => 'Alteração de índice', 'PERMUTA' => 'Permuta (% do preço)',
        'DIFERENCA_PERMUTA' => 'Diferença entre valor informado e avaliado (%)', 'COMISSAO' => 'Comissão (%)', 'RENEGOCIACAO' => 'Renegociação (R$)', 'ANTECIPACAO' => 'Antecipação (R$)', 'QUITACAO' => 'Desconto para quitação (%)', 'DISTRATO' => 'Distrato (R$)',
    ],
    'tipos_alcada_etapa2' => ['DESCONTO', 'MARGEM', 'ENTRADA', 'PRAZO', 'CARENCIA', 'REFORCOS', 'SALDO_CHAVES', 'JUROS', 'INDICE', 'PERMUTA', 'COMISSAO'],

    // ------------------------------------------------------------------ etapa 3: reservas
    'situacoes_reserva' => ['RASCUNHO' => 'Rascunho', 'ATIVA' => 'Ativa', 'EM_ANALISE' => 'Em análise', 'APROVADA' => 'Aprovada', 'CONVERTIDA' => 'Convertida em contrato', 'VENCIDA' => 'Vencida', 'CANCELADA' => 'Cancelada'],
    'reservas_vivas' => ['ATIVA', 'EM_ANALISE', 'APROVADA'],                      // seguram a unidade como "reservada"
    'reserva_horas_padrao' => 72,
    'reserva_prorrogacoes_max' => 2,
    'documentos_reserva' => ['IDENTIFICACAO' => 'Documento de identificação (RG/CNH) e CPF/CNPJ', 'COMPROVANTE_RESIDENCIA' => 'Comprovante de residência', 'COMPROVANTE_RENDA' => 'Comprovante de renda', 'ESTADO_CIVIL' => 'Certidão de estado civil / regime de bens'],
    'destinos_sinal' => ['RETIDO' => 'Retido pela incorporadora', 'DEVOLVIDO' => 'Devolvido ao cliente', 'CREDITO' => 'Crédito para outra unidade'],
    'formas_sinal' => ['PIX' => 'Pix', 'BOLETO' => 'Boleto', 'TRANSFERENCIA' => 'Transferência', 'CARTAO' => 'Cartão', 'DINHEIRO' => 'Dinheiro', 'CHEQUE' => 'Cheque'],
    'anexo_reserva' => ['extensoes' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 10240],

    // ------------------------------------------------------------------ etapa 4: contratos e recebíveis
    'situacoes_contrato' => ['RASCUNHO' => 'Rascunho', 'AGUARDANDO_ASSINATURA' => 'Aguardando assinatura', 'ATIVO' => 'Ativo', 'CANCELADO' => 'Cancelado'],
    'conta_receita_venda' => 132,                                                  // conta (fluxo.Desp) das receitas de venda de unidades
    'eventos_transicao' => ['ENTREGA_CHAVES' => 'Entrega efetiva das chaves', 'TERMO_ENTREGA' => 'Assinatura do termo de entrega', 'HABITE_SE' => 'Emissão do Habite-se', 'DATA_CONTRATUAL' => 'Data contratual', 'QUITACAO' => 'Quitação', 'OUTRO' => 'Outro evento configurado'],
    'situacoes_recebivel' => ['ABERTA' => 'Aberta', 'RECEBIDA_NA_RESERVA' => 'Recebida na reserva', 'NAO_FINANCEIRA' => 'Permuta (aguarda recebimento do bem)', 'RECEBIDA_PERMUTA' => 'Quitada por permuta', 'SUBSTITUIDA' => 'Substituída', 'RECEBIDA' => 'Recebida (baixa no financeiro)'],
    'anexo_contrato' => ['extensoes' => ['pdf'], 'max_kb' => 20480],

    // ------------------------------------------------------------------ etapa 5: índices e reajustes
    'formatos_indice' => ['VALOR' => 'Número-índice (valor)', 'VARIACAO' => 'Variação percentual do período'],
    'periodicidades_reajuste' => ['MENSAL' => 'Mensal', 'ANUAL' => 'Anual (a cada 12 meses da data-base)'],
    'proporcionalidades' => ['NENHUMA' => 'Sem proporcionalidade', 'PRO_RATA_DIA' => 'Pro rata dia no último período'],
    'arredondamentos' => ['CENTAVOS' => 'Arredondar ao centavo', 'TRUNCAR' => 'Truncar no centavo'],
    'tratamentos_pendente' => ['BLOQUEAR' => 'Bloquear o cálculo definitivo', 'SIMULAR_ULTIMO' => 'Permitir simulação com o último índice (nunca definitivo)'],
    'modalidades_juros' => ['SIMPLES' => 'Juros simples', 'COMPOSTO' => 'Juros compostos'],
    'bases_juros' => ['MENSAL' => 'Taxa ao mês', 'ANUAL' => 'Taxa ao ano'],
    'saldos_sujeitos' => ['PARCELAS_ABRANGIDAS' => 'Parcelas abrangidas (após o evento)', 'SALDO_DEVEDOR' => 'Saldo devedor (parcelas em aberto)'],
    // opções do motor de reajuste por contrato (padrão = comportamento anterior; a decisão contratual escolhe)
    'transicoes_pos_chaves' => ['VENCIMENTO' => 'Pelo vencimento da parcela (vence a partir do evento)', 'COBRANCA' => 'Pelo mês da cobrança (cobrança depois do mês do evento, qualquer vencimento)'],
    'janelas_fase2' => ['DEFASADA' => 'Defasagem nas duas pontas: o mês cobrado usa a variação de (mês - defasagem) desde o evento', 'NIVEL_EVENTO' => 'Nível do mês do evento como base: defasagem só na ponta final'],
    'modalidades_mora' => ['SIMPLES' => 'Mora simples pro rata dia', 'COMPOSTA' => 'Mora composta por dia (taxa mensal elevada a dias/30)'],

    // ------------------------------------------------------------------ etapa 6: permutas
    'tipos_bem_permuta' => ['IMOVEL' => 'Imóvel', 'TERRENO' => 'Terreno', 'VEICULO' => 'Veículo', 'MAQUINA' => 'Máquina ou equipamento', 'UNIDADE_FUTURA' => 'Unidade futura', 'CREDITO' => 'Crédito ou direito', 'OUTRO' => 'Outro'],
    'tipo_bem_legado' => ['IMOVEL' => 'Imóvel residencial', 'TERRENO' => 'Terreno', 'VEICULO' => 'Veículo', 'MAQUINA' => 'Máquina/Equipamento', 'UNIDADE_FUTURA' => 'Outro', 'CREDITO' => 'Outro', 'OUTRO' => 'Outro'],
    'situacoes_permuta' => ['OFERECIDO' => 'Bem oferecido', 'DOCUMENTOS' => 'Documentos', 'EM_AVALIACAO' => 'Em avaliação', 'ANALISE_JURIDICA' => 'Análise jurídica', 'AGUARDA_APROVACAO' => 'Aguardando aprovação', 'APROVADA' => 'Aprovada', 'TRANSFERENCIA' => 'Em transferência', 'RECEBIDA' => 'Bem recebido', 'LIQUIDADA' => 'Parcela liquidada', 'RECUSADA' => 'Recusada', 'CANCELADA' => 'Cancelada'],
    'tipos_doc_permuta' => ['PROPRIEDADE' => 'Matrícula / documento de propriedade', 'CERTIDAO_ONUS' => 'Certidão de ônus e gravames', 'IDENTIFICACAO' => 'Identificação do proprietário', 'LAUDO' => 'Laudo de avaliação', 'ESCRITURA' => 'Escritura / contrato de transferência', 'REGISTRO' => 'Registro / transferência averbada', 'COMPROVANTE' => 'Comprovante (ITBI, taxas)', 'OUTRO' => 'Outro'],
    'docs_obrigatorios_permuta' => ['PROPRIEDADE', 'CERTIDAO_ONUS', 'IDENTIFICACAO'],
    'condicoes_transferencia' => ['NA_ASSINATURA' => 'Na assinatura do contrato', 'CONDICAO_SUSPENSIVA' => 'Após condição suspensiva', 'NA_ENTREGA_CHAVES' => 'Na entrega das chaves'],
    'anexo_permuta' => ['extensoes' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 20480],

    // ------------------------------------------------------------------ etapa 7: renegociacoes
    'tipos_renegociacao' => ['REPARCELAMENTO' => 'Reparcelamento do saldo', 'ANTECIPACAO' => 'Antecipação de parcelas', 'CARENCIA' => 'Carência (adiamento de parcelas)', 'QUITACAO' => 'Quitação com desconto'],
    'alcada_renegociacao' => ['REPARCELAMENTO' => 'RENEGOCIACAO', 'CARENCIA' => 'RENEGOCIACAO', 'ANTECIPACAO' => 'ANTECIPACAO', 'QUITACAO' => 'QUITACAO'],
    'situacoes_renegociacao' => ['SIMULADA' => 'Simulada', 'AGUARDA_APROVACAO' => 'Aguarda aprovação', 'APROVADA' => 'Aprovada', 'APLICADA' => 'Aplicada', 'RECUSADA' => 'Recusada', 'CANCELADA' => 'Cancelada'],
    'renegociacoes_vivas' => ['SIMULADA', 'AGUARDA_APROVACAO', 'APROVADA'],       // seguram os recebíveis envolvidos
    'tipos_parcela_reneg' => ['RENEGOCIADA' => 'Parcela renegociada', 'ANTECIPACAO' => 'Antecipação', 'QUITACAO' => 'Quitação'],
    'tipos_doc_reneg' => ['TERMO_ASSINADO' => 'Termo/aditivo assinado', 'COMPROVANTE' => 'Comprovante', 'OUTRO' => 'Outro'],
    'reneg_max_parcelas' => 240,
    'reneg_max_carencia_meses' => 24,
    'anexo_reneg' => ['extensoes' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 20480],

    // ------------------------------------------------------------------ etapa 8: comissoes, carteira, relatorios, auditoria
    'situacoes_comissao' => ['PREVISTA' => 'Prevista', 'LIBERADA' => 'Parcialmente liberada', 'PAGA' => 'Paga', 'CANCELADA' => 'Cancelada'],
    'tipos_beneficiario' => ['CORRETOR' => 'Corretor', 'IMOBILIARIA' => 'Imobiliária', 'GERENTE' => 'Gerente', 'OUTRO' => 'Outro'],
    'situacoes_pagamento_comissao' => ['SOLICITADO' => 'Solicitado', 'APROVADO' => 'Aprovado', 'PAGO' => 'Pago', 'CANCELADO' => 'Cancelado'],
    'formas_pagamento_comissao' => ['PIX' => 'Pix', 'TRANSFERENCIA' => 'Transferência', 'BOLETO' => 'Boleto', 'CHEQUE' => 'Cheque', 'OUTRA' => 'Outra'],
    'aging_faixas' => [[1, 30], [31, 60], [61, 90], [91, 99999]],
    'relatorios' => [
        'VENDAS' => 'Vendas (contratos ativos)', 'ESTOQUE' => 'Estoque e VGV por situação', 'FUNIL' => 'Funil comercial (oportunidades e propostas)', 'CARTEIRA' => 'Carteira de recebíveis (aging)', 'INADIMPLENCIA' => 'Inadimplência por contrato',
        'COMISSOES' => 'Comissões (previstas, liberadas e pagas)', 'RENEGOCIACOES' => 'Renegociações', 'PERMUTAS' => 'Permutas', 'AUDITORIA' => 'Trilha de auditoria',
    ],

    'acoes' => [
        'visualizar'   => 'Visualizar espelho e tabelas',
        'precificar'   => 'Montar tabelas e regras de preço',
        'submeter'     => 'Submeter tabela à análise',
        'aprovar'      => 'Aprovar tabela (alçada por VGV)',
        'excecao'      => 'Aprovar tabela com margem abaixo do mínimo',
        'publicar'     => 'Publicar e encerrar tabelas',
        'espelho'      => 'Bloquear e liberar unidades',
        'complementos' => 'Cadastrar vagas e depósitos',
        'excluir'      => 'Excluir registros sem vínculos',
        'crm'              => 'CRM: leads e oportunidades',
        'propor'           => 'Simular e criar propostas',
        'aprovar_proposta' => 'Aprovar propostas (alçada)',
        'alcadas'          => 'Configurar alçadas',
        'reservar'         => 'Criar reservas, registrar sinal, documentos e prorrogar',
        'autorizar_reserva' => 'Autorizar reserva sem proposta aprovada',
        'analisar_reserva' => 'Análise cadastral e bloqueio de liberação automática',
        'contratar'        => 'Criar contratos, minutas e registrar assinaturas',
        'ativar_contrato'  => 'Ativar contrato (vende a unidade e gera recebíveis)',
        'indices'          => 'Cadastrar e lançar índices (CUB, INCC, IPCA, IGP-M, INPC)',
        'reajustar'        => 'Regras de reajuste, evento de transição e cálculo definitivo',
        'validar_juridico' => 'Validar juros e modalidade das regras de reajuste',
        'permutar'         => 'Registrar bens em permuta e anexar documentos',
        'avaliar_permuta'  => 'Registrar a avaliação (laudo) do bem',
        'analisar_permuta' => 'Análise jurídica da permuta',
        'aprovar_permuta'  => 'Aprovar permuta (alçada pela diferença de valor)',
        'receber_permuta'  => 'Transferência, recebimento e liquidação da permuta',
        'renegociar'       => 'Simular, propor e gerar termo de renegociação',
        'aprovar_renegociacao' => 'Aprovar ou recusar renegociação (alçada)',
        'aplicar_renegociacao' => 'Aplicar renegociação aprovada ao contrato e aos recebíveis',
        'comissionar'      => 'Definir beneficiários, recalcular e solicitar pagamento de comissão',
        'aprovar_comissao' => 'Aprovar ou cancelar pagamento e estornar comissão',
        'pagar_comissao'   => 'Registrar o pagamento da comissão',
        'carteira'         => 'Sincronizar baixas do financeiro e consultar a carteira',
        'relatorios'       => 'Gerar e exportar relatórios',
        'auditar'          => 'Conferência de integridade e trilha de auditoria',
        'consultar_legado' => 'Consultar a carteira de vendas do cadastro antigo e a conferência de divergências',
        'importar_legado'  => 'Importar a carteira do cadastro antigo e sincronizar o retrato dos títulos (não altera o cadastro antigo nem o financeiro)',
        'contratos_legado' => 'Gerar os contratos das vendas do cadastro antigo no novo processo e desfazer os que ainda não têm movimento (não altera o cadastro antigo nem o financeiro antigo)',
        // Financeiro > Conferência Financeira (mesma tabela de permissões; a tela é liberada pelo menu "Conferência Financeira")
        'fin_conf_ver'      => 'Conferência Financeira: consultar pendências',
        'fin_conf_analisar' => 'Conferência Financeira: iniciar análise e registrar documentos',
        'fin_conf_propor'   => 'Conferência Financeira: registrar proposta de correção e enviar para aprovação',
        'fin_conf_aprovar'  => 'Conferência Financeira: aprovar ou devolver proposta (não aprova a própria)',
        'fin_pagar_ver'       => 'Contas a Pagar: consultar parcelas, baixas e conferência',
        'fin_pagar_sync'      => 'Contas a Pagar: sincronizar as obrigações já lançadas e capturar baixas do financeiro legado',
        'fin_pagar_baixar'    => 'Contas a Pagar: registrar baixa efetiva (total, parcial ou em várias parcelas)',
        'fin_pagar_estornar'  => 'Contas a Pagar: estornar baixa efetiva',
        'fin_pagar_recuperar' => 'Contas a Pagar: recuperar baixa interrompida (restaura o financeiro pelo plano)',
    ],
];
