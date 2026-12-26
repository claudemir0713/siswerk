<?php

/**
 * Modulo "Suprimentos e Contratos" (apos Comercial e Vendas). Regras parametrizaveis.
 * Etapa 1: plano de compras do orcamento aprovado (versionado, imutavel) e solicitacoes de compra com controle de saldo orcado.
 * Cria apenas tabelas sup_*; le emp_*, orc_* (somente leitura) e grava no cadastro LEGADO de solicitacoes (solicitacao_compras e
 * solicitacao_compra_items) pelo mesmo caminho da tela antiga, sem alterar nem excluir nada legado.
 */
return [
    // Pasta onde o navegador baixa os XMLs (só vale quando o servidor roda no mesmo computador de quem lança a nota). Vazio = não mexe em nada.
    // Depois do lançamento, o XML de mesmo nome e mesmo conteúdo é movido para "importados" dentro dela.
    'pasta_downloads' => env('SUP_XML_PASTA_DOWNLOADS'),

    'rota_menu'       => 'sup.index',
    'rota_permissoes' => 'sup.permissoes',

    'administradores' => array_values(array_unique(array_filter(array_map('intval', array_merge(
        explode(',', (string) env('SUP_ADMINS', '')),
        explode(',', (string) env('COM_ADMINS', '')),
        explode(',', (string) env('ORC_ADMINS', '')),
        explode(',', (string) env('PRJ_ADMINS', '')),
        explode(',', (string) env('EMP_ADMINS', '')),
        explode(',', (string) env('TERRENO_ADMINS', ''))
    ))))),

    'situacoes_plano' => ['VIGENTE' => 'Vigente', 'SUPERADO' => 'Superado', 'CANCELADO' => 'Cancelado'],
    'tipos_item' => ['MATERIAL' => 'Material', 'CONTRATACAO' => 'Contratação (serviço)'],
    'situacoes_solicitacao' => ['ATIVA' => 'Ativa', 'CANCELADA' => 'Cancelada'],
    // status da solicitacao no cadastro legado (usado so pelo espelho)
    'status_legado_cancelavel' => ['SOLICITADO'],
    'status_legado_cancelado'  => 'CANCELADO',

    // Fonte da verdade: solicitacao, saldo e pedido vivem em sup_*. O espelho (App\Services\Suprimentos\SupLegadoEspelho) grava uma COPIA
    // no cadastro antigo (solicitacao_compras*, pedido*) para que o recebimento e a entrada de nota que ainda estao la continuem a
    // funcionar. Desligue (SUPRIMENTOS_ESPELHAR_LEGADO=false) somente depois que o recebimento proprio (etapa 4) estiver em uso:
    // sem o espelho, pedidos novos nao aparecem no recebimento antigo.
    'espelhar_legado' => filter_var(env('SUPRIMENTOS_ESPELHAR_LEGADO', true), FILTER_VALIDATE_BOOLEAN),
    'atendimentos_solicitacao' => ['PENDENTE' => 'Pendente', 'PARCIAL' => 'Parcial', 'ATENDIDA' => 'Atendida'],

    'segregacao_aprovacao' => true,

    // ------------------------------------------------------------------ etapa 2: cotacao e mapa comparativo
    'situacoes_cotacao' => ['RASCUNHO' => 'Rascunho', 'ABERTA' => 'Aberta (recebendo propostas)', 'EM_ANALISE' => 'Em análise (mapa)', 'AGUARDA_APROVACAO' => 'Aguarda aprovação', 'ADJUDICADA' => 'Adjudicada', 'CANCELADA' => 'Cancelada'],
    'cotacoes_vivas' => ['RASCUNHO', 'ABERTA', 'EM_ANALISE', 'AGUARDA_APROVACAO'],   // seguram os itens (um item em uma cotacao viva por vez)
    'situacoes_fornecedor_cotacao' => ['CONVIDADO' => 'Convidado', 'RESPONDEU' => 'Respondeu', 'DECLINOU' => 'Declinou'],
    'min_propostas' => 3,                                   // minimo de fornecedores com proposta valida (dispensa exige permissao e justificativa)
    'criterios' => ['preco' => 70, 'prazo' => 30],          // pesos do score do mapa (apenas apoio; a decisao e humana e justificada)
    'tipos_alcada' => [
        'VALOR' => 'Valor adjudicado (R$)', 'ACIMA_ORCADO' => 'Preço acima do orçado (%)', 'NAO_MENOR_PRECO' => 'Vencedor acima do menor preço (%)', 'ESTOURO_ORCAMENTO' => 'Estouro do orçado do item (R$)', 'VALOR_CONTRATO' => 'Valor do contrato (R$)', 'ADITIVO' => 'Aditivo contratual (R$ do acréscimo)', 'PAGAMENTO' => 'Liberação de pagamento (R$ da parcela)', 'LIBERACAO_RETENCAO' => 'Liberação de retenção (R$)',
    ],
    'anexo_proposta' => ['extensoes' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 20480],

    // ------------------------------------------------------------------ etapa 3: pedidos e controle orcamentario
    'situacoes_pedido' => ['GERADO' => 'Gerado', 'AGUARDA_APROVACAO' => 'Aguarda aprovação (estouro)', 'APROVADO' => 'Aprovado', 'EMITIDO' => 'Emitido', 'CANCELADO' => 'Cancelado'],
    'pedidos_comprometem' => ['GERADO', 'AGUARDA_APROVACAO', 'APROVADO', 'EMITIDO'],    // situacoes que consomem o orcado
    'tolerancia_estouro_pct' => 0,                          // folga (% do orcado do item) antes de exigir aprovacao de estouro

    // ------------------------------------------------------------------ etapa 4: contratos
    'tipos_contrato' => ['EMPREITADA' => 'Empreitada', 'SERVICO' => 'Prestação de serviço', 'FORNECIMENTO' => 'Fornecimento'],
    'situacoes_contrato' => ['RASCUNHO' => 'Rascunho', 'AGUARDA_APROVACAO' => 'Aguarda aprovação', 'APROVADO' => 'Aprovado', 'AGUARDANDO_ASSINATURA' => 'Aguardando assinatura', 'ATIVO' => 'Ativo', 'ENCERRADO' => 'Encerrado', 'CANCELADO' => 'Cancelado'],
    'contratos_comprometem' => ['AGUARDA_APROVACAO', 'APROVADO', 'AGUARDANDO_ASSINATURA', 'ATIVO', 'ENCERRADO'],   // consomem o orcado do plano
    'tipos_aditivo' => ['VALOR' => 'Valor', 'PRAZO' => 'Prazo', 'VALOR_PRAZO' => 'Valor e prazo'],
    'situacoes_aditivo' => ['RASCUNHO' => 'Rascunho', 'AGUARDA_APROVACAO' => 'Aguarda aprovação', 'APROVADO' => 'Aprovado', 'APLICADO' => 'Aplicado', 'RECUSADO' => 'Recusado', 'CANCELADO' => 'Cancelado'],
    'retencao_max_pct' => 20, 'garantia_max_pct' => 10,
    'anexo_contrato' => ['extensoes' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 20480],

    // ------------------------------------------------------------------ etapa 5: financeiro dos contratos
    'situacoes_parcela' => ['PREVISTA' => 'Prevista', 'LIBERADA' => 'Liberada (a pagar)', 'PAGA' => 'Paga'],

    // ------------------------------------------------------------------ etapa 6: fornecedores
    'situacoes_fornecedor' => ['EM_ANALISE' => 'Em análise', 'QUALIFICADO' => 'Qualificado', 'REPROVADO' => 'Reprovado', 'BLOQUEADO' => 'Bloqueado'],
    // false: fornecedor sem cadastro de qualificação segue permitido (só o bloqueado/irregular é barrado). true: só qualificado e regular.
    'exigir_qualificacao' => false,
    'bloquear_pagamento_irregular' => true,                 // certidão obrigatória vencida também barra a liberação de pagamento
    'qualificacao_validade_meses' => 12,
    'documentos_fornecedor' => [
        'CND_FEDERAL' => ['nome' => 'Certidão negativa federal (RFB/PGFN)', 'obrigatorio' => true, 'validade' => true],
        'FGTS' => ['nome' => 'Certificado de regularidade do FGTS', 'obrigatorio' => true, 'validade' => true],
        'CND_TRABALHISTA' => ['nome' => 'Certidão negativa de débitos trabalhistas', 'obrigatorio' => true, 'validade' => true],
        'CND_ESTADUAL' => ['nome' => 'Certidão negativa estadual', 'obrigatorio' => false, 'validade' => true],
        'CND_MUNICIPAL' => ['nome' => 'Certidão negativa municipal', 'obrigatorio' => false, 'validade' => true],
        'CONTRATO_SOCIAL' => ['nome' => 'Contrato social / cartão CNPJ', 'obrigatorio' => false, 'validade' => false],
        'SEGURO' => ['nome' => 'Seguro (RC / acidentes)', 'obrigatorio' => false, 'validade' => true],
    ],
    'documento_a_vencer_dias' => 30,
    'anexo_fornecedor' => ['extensoes' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 20480],
    'criterios_avaliacao' => ['prazo' => 30, 'qualidade' => 40, 'preco' => 15, 'atendimento' => 15],   // pesos
    'nota_minima_atencao' => 6.0,                           // média abaixo disso (com 3+ avaliações) sinaliza atenção

    // ------------------------------------------------------------------ etapa 7: relatorios e auditoria
    'relatorios' => [
        'PLANO' => 'Plano de compras: orçado, solicitado e saldo', 'SOLICITACOES' => 'Solicitações de compra', 'COTACOES' => 'Cotações: orçado × adjudicado (economia)', 'PEDIDOS' => 'Pedidos: emitidos, recebimento e saldo',
        'CONTRATOS' => 'Carteira de contratos', 'FINANCEIRO' => 'Financeiro dos contratos: parcelas, pagamentos e retenção', 'ORCAMENTARIO' => 'Controle orçamentário: orçado × comprometido × recebido',
        'FORNECEDORES' => 'Fornecedores: situação, regularidade e nota', 'EXCECOES' => 'Decisões fora do padrão (estouros, exceções, preço acima do menor)', 'AUDITORIA' => 'Trilha de auditoria',
    ],

    'acoes' => [
        'visualizar'         => 'Visualizar plano de compras e solicitações',
        'planejar_compras'   => 'Gerar o plano de compras a partir do orçamento aprovado',
        'solicitar'          => 'Criar e cancelar solicitações de compra do plano',
        'autorizar_excedente' => 'Solicitar acima do saldo orçado (limite = % máximo de excesso)',
        'auditar'            => 'Trilha de auditoria do módulo',
        'cotar'              => 'Montar cotações, convidar fornecedores e registrar propostas',
        'adjudicar'          => 'Analisar o mapa comparativo e propor o vencedor',
        'aprovar_cotacao'    => 'Aprovar ou reprovar a adjudicação (alçada)',
        'excecao_cotacao'    => 'Dispensar o mínimo de propostas (com justificativa)',
        'alcadas'            => 'Configurar alçadas de compra',
        'pedir'              => 'Gerar pedidos a partir da cotação adjudicada',
        'emitir_pedido'      => 'Emitir (gravar no cadastro de compras) e cancelar pedidos',
        'aprovar_estouro'    => 'Aprovar ou reprovar pedido que estoura o orçado (alçada)',
        'contratar'          => 'Montar contratos e aditivos, gerar minuta e registrar assinaturas',
        'aprovar_contrato'   => 'Aprovar ou reprovar contratos e aditivos (alçada)',
        'ativar_contrato'    => 'Ativar, encerrar e cancelar contratos; aplicar aditivos assinados',
        'liberar_pagamento'  => 'Liberar parcela do contrato para pagamento (gera título no financeiro; alçada)',
        'liberar_retencao'   => 'Liberar a retenção contratual (gera título no financeiro; alçada)',
        'sincronizar_financeiro' => 'Sincronizar os pagamentos feitos no financeiro',
        'qualificar_fornecedor' => 'Cadastrar qualificação, anexar certidões e qualificar ou reprovar fornecedores',
        'bloquear_fornecedor' => 'Bloquear e desbloquear fornecedores',
        'avaliar_fornecedor' => 'Avaliar o desempenho de fornecedores em contratos e pedidos',
        'excecao_fornecedor' => 'Prosseguir com fornecedor irregular (com justificativa registrada)',
        'relatorios'         => 'Gerar e exportar relatórios do módulo',
        'receber'            => 'Registrar o recebimento de mercadoria, cancelar recebimentos e encerrar pedidos',
        'lancar_nota'        => 'Lançar nota fiscal de compra, manual ou por XML (gera os títulos a pagar no financeiro)',
        'gerar_link_cupom'   => 'Gerar o link do celular para o funcionário da obra enviar a foto do cupom fiscal (sem login, com prazo)',
        'conferir_cupom'     => 'Conferir os cupons enviados pelo celular: ver a foto, escolher fornecedor e conta e lançar o título a pagar, ou recusar',
        'cancelar_nota'      => 'Cancelar nota fiscal lançada (só sem parcela paga)',
        'lancar_item_fora_pedido' => 'Lançar na nota fiscal itens que não estão no pedido (ligados a um produto do cadastro, que pode ser criado na hora)',
        'solicitar_autorizacao' => 'Pedir a autorização de pagamento de uma nota ao diretor (link online ou e-mail) e imprimir a autorização',
        'autorizar_pagamento' => 'Diretor: aprovar ou recusar a autorização de pagamento das notas (pelo link ou pela tela de autorizações) — aparece na lista de diretores',
        'configurar_autorizacao' => 'Ligar ou desligar o bloqueio de pagamento de títulos de compra sem autorização digital',
        'autorizar_excesso_recebimento' => 'Receber acima do saldo do pedido (limite = % máximo de excesso sobre a quantidade pedida)',
    ],

    // ------------------------------------------------------------------ etapa 4: recebimento e nota fiscal próprios
    'situacoes_recebimento_pedido' => ['NENHUM' => 'Aguardando', 'PARCIAL' => 'Parcial', 'TOTAL' => 'Integral', 'DIVERGENTE' => 'Divergente', 'ENCERRADO' => 'Encerrado'],
    'situacoes_recebimento' => ['REGISTRADO' => 'Registrado', 'CANCELADO' => 'Cancelado'],
    'situacoes_nota' => ['LANCADA' => 'Lançada', 'CANCELADA' => 'Cancelada'],
    'tolerancia_preco_unit' => 0.01,            // R$ de diferença no unitário (nota x pedido) a partir da qual a linha fica marcada como divergente
    'tolerancia_total_nota' => 0.05,            // R$ de diferença aceita entre a soma dos itens e o total de produtos da nota (arredondamento do XML)
    'nota_xml' => ['max_kb' => 2048],
    'nota_conta_lanc' => 'CONTA',               // fluxo.Lanc dos títulos de nota (padrão da entrada de nota antiga)
];
