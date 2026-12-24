<?php

return [
    // Caminho do pdftotext (poppler) para ler extrato em PDF. Vazio = procura no PATH. OFX não precisa disso.
    'pdftotext' => env('EXTRATO_PDFTOTEXT'),

    /*
     | Baixa EFETIVA de contas a pagar (escreve no fluxo). DESLIGADA por padrão: enquanto estiver false o módulo só acompanha o que o
     | financeiro legado já baixou (captura em modo sombra) e recusa baixa e estorno manuais. Só ligue depois de provar a integridade e a
     | recuperação de falhas no fluxo (MyISAM, sem rollback) na cópia isolada e de a conferência financeira estar fechada.
     */
    'baixa_efetiva' => (bool) env('FIN_BAIXA_EFETIVA', false),

    // Espelho de contas a pagar nas operações de Suprimentos e Projetos. Ligado: falha do espelho desfaz a operação de origem.
    'pagar_espelho' => (bool) env('FIN_PAGAR_ESPELHO', true),

    // Item de menu que libera a tela de Contas a Pagar (e as ações fin_pagar_* em com_permissoes).
    'rota_menu_pagar' => 'pagarFinanceiro.index',

    // Baixa PENDENTE mais antiga que isto (minutos) é tratada como interrompida e pode ser recuperada. Mais nova: ainda em andamento.
    'pendente_minutos' => 5,

    // Estados das parcelas e origens das obrigações a pagar.
    'situacoes_parcela' => ['ABERTA' => 'Em aberto', 'PARCIAL' => 'Parcial', 'QUITADA' => 'Quitada', 'CANCELADA' => 'Cancelada'],
    'origens' => [
        'SUP_CONTRATO' => 'Contrato de suprimentos', 'SUP_NOTA' => 'Nota de compra', 'PRJ_CONTRATO' => 'Contrato de projeto',
    ],
];
