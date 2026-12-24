<?php

/**
 * Financeiro (fin_*): ações de permissão e situações. As ações usam a mesma tabela de permissões por empresa do Comercial
 * (com_permissoes, coluna `acao`) e o mesmo acesso por empreendimento (com_acessos): nenhuma tabela de permissão nova.
 * Administradores: os mesmos do Comercial (config/comercial.php). A tela de permissões ainda não lista estas ações.
 */
return [
    'acoes' => [
        'fin_receber_ver'  => 'Contas a Receber: consultar e conferir a parcela financeira do contrato',
        'fin_receber_sync' => 'Contas a Receber: sincronizar o contrato (cria/atualiza o cabeçalho e as parcelas financeiras)',
        'fin_baixa_ver'       => 'Baixas (modo sombra): consultar extrato e conferir',
        'fin_baixa_registrar' => 'Baixas (modo sombra): registrar baixa total, parcial ou múltipla',
        'fin_baixa_estornar'  => 'Baixas (modo sombra): estornar uma baixa registrada',
        'fin_baixa_sombra'    => 'Baixas (modo sombra): capturar as baixas que o legado já fez',
    ],

    'situacoes_receber' => ['ATIVA' => 'Ativa', 'ENCERRADA' => 'Encerrada', 'CANCELADA' => 'Cancelada'],
    'situacoes_receber_parcela' => ['ABERTA' => 'Aberta', 'PARCIAL' => 'Parcial', 'QUITADA' => 'Quitada', 'SUBSTITUIDA' => 'Substituída', 'CANCELADA' => 'Cancelada'],

    // com_recebiveis.situacao -> fin_receber_parcelas.situacao. NAO_FINANCEIRA (permuta) não é obrigação em dinheiro: não ganha parcela.
    'mapa_situacao_recebivel' => [
        'ABERTA' => 'ABERTA',
        'RECEBIDA' => 'QUITADA',
        'RECEBIDA_NA_RESERVA' => 'QUITADA',
        'RECEBIDA_PERMUTA' => 'QUITADA',
        'SUBSTITUIDA' => 'SUBSTITUIDA',
    ],
];
