<?php

/**
 * Financeiro: Conferência Financeira (divergências a decidir).
 * Fluxo: PENDENTE → EM_ANALISE → PROPOSTA → EM_APROVACAO → APROVADA.
 * Nesta etapa a tela SÓ registra e aprova decisões: nenhum contrato, parcela, índice ou título do fluxo é alterado.
 */
return [
    'rota_menu' => 'conferenciaFinanceira.index',

    'situacoes' => [
        'PENDENTE'     => 'Pendente',
        'EM_ANALISE'   => 'Em análise',
        'PROPOSTA'     => 'Proposta de correção',
        'EM_APROVACAO' => 'Aprovação',
        'APROVADA'     => 'Aprovada',
    ],

    'tipos' => [
        'CUB_COTACAO'        => 'Divergência de CUB',
        'RESIDUAL_BAIXA'     => 'Residual de baixa',
        'CLIENTE_DIVERGENTE' => 'Cliente divergente',
    ],

    /** Permissões por ação (tabela com_permissoes da empresa, a mesma do Comercial). Quem propõe não aprova a própria proposta. */
    'acoes' => [
        'fin_conf_ver'      => 'Conferência Financeira: consultar pendências',
        'fin_conf_analisar' => 'Conferência Financeira: iniciar análise e registrar documentos',
        'fin_conf_propor'   => 'Conferência Financeira: registrar proposta de correção e enviar para aprovação',
        'fin_conf_aprovar'  => 'Conferência Financeira: aprovar ou devolver proposta (não aprova a própria)',
    ],

    /** valor: nenhum | auto (vem de resumo.valores_auto) | obrigatorio (informado pelo proponente). */
    'correcoes' => [
        'CUB_COTACAO' => [
            'MANTER_QUANTIDADE'     => ['rotulo' => 'Manter a quantidade gravada (corrigir a cotação do contrato)', 'valor' => 'nenhum'],
            'USAR_COTACAO_CONTRATO' => ['rotulo' => 'Usar a cotação do contrato (recalcular a quantidade)', 'valor' => 'nenhum'],
            'OUTRA_COTACAO'         => ['rotulo' => 'Recalcular com outra cotação (R$ por CUB)', 'valor' => 'obrigatorio'],
            'AGUARDAR_DOCUMENTO'    => ['rotulo' => 'Aguardar documento', 'valor' => 'nenhum'],
            'SEM_DIVERGENCIA'       => ['rotulo' => 'Sem divergência (arquivar)', 'valor' => 'nenhum'],
        ],
        'RESIDUAL_BAIXA' => [
            'MANTER_GRAVADO'        => ['rotulo' => 'Manter o residual gravado', 'valor' => 'auto'],
            'CORRIGIR_PROPORCIONAL' => ['rotulo' => 'Corrigir para o residual proporcional', 'valor' => 'auto'],
            'OUTRO_VALOR'           => ['rotulo' => 'Outro valor do residual (R$)', 'valor' => 'obrigatorio'],
            'AGUARDAR_DOCUMENTO'    => ['rotulo' => 'Aguardar documento', 'valor' => 'nenhum'],
        ],
        'CLIENTE_DIVERGENTE' => [
            'MANTER_CLIENTE_CONTRATO' => ['rotulo' => 'Manter o cliente do contrato de recebíveis', 'valor' => 'auto'],
            'MANTER_CLIENTE_RESERVA'  => ['rotulo' => 'Manter o cliente da reserva', 'valor' => 'auto'],
            'OUTRO_CLIENTE'           => ['rotulo' => 'Outro cliente (informar o código)', 'valor' => 'obrigatorio'],
            'AGUARDAR_DOCUMENTO'      => ['rotulo' => 'Aguardar documento', 'valor' => 'nenhum'],
        ],
    ],

    'situacoes_documento' => ['PENDENTE' => 'Pendente', 'RECEBIDO' => 'Recebido', 'NAO_EXISTE' => 'Não existe'],

    /** Textos mínimos (caracteres). */
    'minimos' => ['proposta' => 20, 'decisao' => 10, 'devolucao' => 10],

    /** Parâmetros da importação a partir do cadastro legado. */
    'importacao' => [
        'tolerancia_cub'    => 0.0005,       // 0,05%: diferença entre R$ ÷ quantidade e a cotação do contrato
        'cub_referencia'    => '2026-12',    // CUB usado só na estimativa de impacto
        'titulos_residuais' => [109694],     // títulos residuais de baixa a conferir
        'ajustes_desde'     => '2026-12-15', // lançamentos a partir desta data contam como ajuste manual
        'pasta_backups'     => env('CONFERENCIA_BACKUPS_DIR', 'D:\\web\\werk\\storage'),
    ],
];
