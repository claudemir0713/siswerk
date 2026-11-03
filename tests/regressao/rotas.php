<?php

/**
 * O que a varredura GET precisa saber alem da lista de rotas do proprio app.
 *
 * - PARAMETROS: para cada rota com {parametro}, uma consulta que devolve os
 *   valores (colunas na ordem dos parametros da URI). O banco "base" e a
 *   empresa da sessao; "acesso" e o schmitt_acesso. Sempre o primeiro e o
 *   ultimo registro, para nao depender de nenhum dado especifico.
 * - VARIANTES: query strings extras para telas sem parametro (filtros,
 *   paginacao, buscas por AJAX).
 * - FORA: rotas que a varredura nao chama, com o motivo. Cada uma e coberta
 *   nos fluxos ou e de escrita/sessao.
 */

$primeiroUltimo = function (string $tabela, string $coluna, string $onde = '1=1', ?string $alias = null): string {
    $alias = $alias ?? $coluna;
    return "(SELECT `$coluna` AS `$alias` FROM `$tabela` WHERE $onde ORDER BY `$coluna` LIMIT 1)"
        . " UNION (SELECT `$coluna` FROM `$tabela` WHERE $onde ORDER BY `$coluna` DESC LIMIT 1)";
};

return [
    'PARAMETROS' => [
        'menu/editar/{menu}' => ['acesso', $primeiroUltimo('menu', 'id', 'deleted_at IS NULL')],
        'usuario/edit/{usuario}' => ['acesso', $primeiroUltimo('users', 'id')],

        'clientes/editar/{cliente}' => ['base', $primeiroUltimo('cli', 'Cod')],
        'clientes/complemento/{cliente}' => ['base', $primeiroUltimo('cli', 'Cod')],
        'clientes/complemento/novo/{cliente}' => ['base', $primeiroUltimo('cli', 'Cod')],
        'clientes/complemento/editar/{cliente}' => ['base', $primeiroUltimo('cli_complemento', 'id')],

        // Contrato/documento gerado a partir de um modelo, para uma reserva com cliente.
        'pdf/{modelo}/{id}' => ['base', "SELECT m.id, r.Id FROM documento_modelo m
            JOIN (SELECT MIN(r.Id) Id FROM reservas r JOIN cli c ON c.Cod = r.cod_cli) r
            ORDER BY m.id LIMIT 6"],

        'projetos/editar/{projeto}' => ['base', $primeiroUltimo('reservas', 'Id')],
        'projetos/alteracaoApto/{idProjeto}' => ['base', $primeiroUltimo('reservas_alteracao_projeto', 'id_reserva', 'id_reserva IS NOT NULL')],
        'projetos/listaFinanceiro/{codCli}' => ['base', $primeiroUltimo('reservas', 'cod_cli', 'cod_cli IS NOT NULL')],
        'projetos/geraFinanceiroAlteracao/{codCli}' => ['base', $primeiroUltimo('reservas', 'cod_cli', 'cod_cli IS NOT NULL')],
        'projetos/editarAlteracao/{idProjeto}/{idAlteracao}' => ['base', "(SELECT id_reserva, Id FROM reservas_alteracao_projeto ORDER BY Id LIMIT 1)
            UNION (SELECT id_reserva, Id FROM reservas_alteracao_projeto ORDER BY Id DESC LIMIT 1)"],
        'projetos/novaAlteracao/{idProjeto}' => ['base', $primeiroUltimo('reservas', 'Id')],
        'projetos/custo/{idAlteracao}/{idReserva}' => ['base', "(SELECT Id, id_reserva FROM reservas_alteracao_projeto ORDER BY Id LIMIT 1)
            UNION (SELECT Id, id_reserva FROM reservas_alteracao_projeto ORDER BY Id DESC LIMIT 1)"],
        'projetos/novoCusto/{idProjetos}/{idAlteracao}' => ['base', "(SELECT id_reserva, Id FROM reservas_alteracao_projeto ORDER BY Id LIMIT 1)
            UNION (SELECT id_reserva, Id FROM reservas_alteracao_projeto ORDER BY Id DESC LIMIT 1)"],
        'projetos/editarCusto/{idProjeto}/{idAlteracao}/{idReserva}' => ['base', "(SELECT p.id_reserva, p.Id, c.Id FROM reservas_alteracao_custo c
            JOIN reservas_alteracao_projeto p ON p.Id = c.id_reserva_alteracao ORDER BY c.Id LIMIT 1)
            UNION (SELECT p.id_reserva, p.Id, c.Id FROM reservas_alteracao_custo c
            JOIN reservas_alteracao_projeto p ON p.Id = c.id_reserva_alteracao ORDER BY c.Id DESC LIMIT 1)"],
        'projetos/orcamentoPdf/{id_altercaco}' => ['base', $primeiroUltimo('reservas_alteracao_projeto', 'Id')],
        'projetos/cobrancaPdf/{id_altercaco}' => ['base', $primeiroUltimo('reservas', 'cod_cli', 'cod_cli IS NOT NULL')],
        'projetos/orcamentoAnexo/{id_altercaco}/{codCa}' => ['base', "(SELECT p.Id, r.centro_custo FROM reservas_alteracao_projeto p
            JOIN reservas r ON r.Id = p.id_reserva ORDER BY p.Id LIMIT 1)
            UNION (SELECT p.Id, r.centro_custo FROM reservas_alteracao_projeto p
            JOIN reservas r ON r.Id = p.id_reserva ORDER BY p.Id DESC LIMIT 1)"],
        'projetos/formFinanceiroApto/{cod_cli}/{centro_custo}/{grupo_id}/{reserva_id}' => ['base', "(SELECT cod_cli, centro_custo, COALESCE(grupo_id, 0), Id FROM reservas
            WHERE Status = 'Vendido' AND cod_cli IS NOT NULL ORDER BY Id LIMIT 1)
            UNION (SELECT cod_cli, centro_custo, COALESCE(grupo_id, 0), Id FROM reservas
            WHERE Status = 'Vendido' AND cod_cli IS NOT NULL ORDER BY Id DESC LIMIT 1)"],
        'projetos/projetoAnexo/{reserva_id}' => ['base', $primeiroUltimo('reservas', 'Id')],

        'ca/editar/{ca}' => ['base', $primeiroUltimo('ca', 'N')],
        'conta/editar/{id}' => ['base', $primeiroUltimo('conta', 'Cod')],
        'serie/editar/{id}' => ['base', $primeiroUltimo('serie', 'Cod')],
        'banco/editar/{N}' => ['base', $primeiroUltimo('bancos', 'N')],
        'tipo_pagamento/editar/{N}' => ['base', $primeiroUltimo('tipo_pagamento', 'id')],
        'prod/editar/{prod}' => ['base', $primeiroUltimo('prod', 'Id')],
        'cub/editar/{cub}' => ['base', $primeiroUltimo('cub', 'Id')],
        'servico/editar/{servico}' => ['base', $primeiroUltimo('reservas_alteracao_servico', 'Id')],

        'nfc/editar/{nfc}' => ['base', $primeiroUltimo('nfc', 'Id')],
        'nfc/autorizacaoPdf/{nfc}/{codFor}' => ['base', "(SELECT Id, id_fornecedor FROM nfc WHERE id_fornecedor IS NOT NULL ORDER BY Id LIMIT 1)
            UNION (SELECT Id, id_fornecedor FROM nfc WHERE id_fornecedor IS NOT NULL ORDER BY Id DESC LIMIT 1)"],
        'nfc/autorizacaoPdfData/{dataI}/{dataF}/{notas}' => ['base', "SELECT DATE_FORMAT(MIN(created_at), '%Y-%m-%d'), DATE_FORMAT(MAX(created_at), '%Y-%m-%d'), 'todas' FROM nfc"],

        'financeiro/imprimeRecibo/{N}' => ['base', $primeiroUltimo('fluxo', 'N', 'DataPagto IS NOT NULL')],
        'previsao/editar/{N}' => ['base', $primeiroUltimo('fluxo', 'N')],
        'requisicao/editar/{requisicao}' => ['base', $primeiroUltimo('requis', 'Id')],

        'moeda/moedaPetax/{moeda_id}' => ['base', $primeiroUltimo('moedas', 'id')],
        'moeda/novoPtax/{moeda_id}' => ['base', $primeiroUltimo('moedas', 'id')],
        'moeda/editar/{id}' => ['base', $primeiroUltimo('moedas', 'id')],
        'modelo/editar/{modelo}' => ['base', $primeiroUltimo('documento_modelo', 'id')],

        'pedido/relatorio-fornecedor/{id}' => ['base', $primeiroUltimo('pedido', 'id')],
        'solicitacao-compra/editar/{id}' => ['base', $primeiroUltimo('solicitacao_compras', 'id')],
        'solicitacao-compra/analise/{id}' => ['base', $primeiroUltimo('solicitacao_compras', 'id')],
        'solicitacao-compra/relatorio/{id}' => ['base', $primeiroUltimo('solicitacao_compras', 'id')],
        'solicitacao-compra/item-imagem/{id}' => ['base', $primeiroUltimo('solicitacao_compra_item_anexos', 'id')],

        'carimbo/lote/{lote}' => ['base', $primeiroUltimo('carimbo_lotes', 'id')],
        'carimbo/lote/{lote}/pdf' => ['base', $primeiroUltimo('carimbo_lotes', 'id')],
        'carimbo/lote/{lote}/zip' => ['base', $primeiroUltimo('carimbo_lotes', 'id')],
        'carimbo/nota/{id}/{tipo}' => ['base', "SELECT n.id, t.tipo FROM carimbo_notas n
            JOIN (SELECT 'original' tipo UNION SELECT 'carimbada') t ORDER BY n.id, t.tipo LIMIT 4"],
    ],

    'VARIANTES' => [
        // paginacao (exercita a view de paginacao do framework)
        'clientes' => [['page' => 2], ['cliente' => 'a']],
        'banco' => [['page' => 2]],
        'ca' => [['page' => 2], ['tipo_ca' => 'D']],
        'conta' => [['page' => 2]],
        'servico' => [['page' => 2]],
        'prod' => [['page' => 2]],
        'projetos' => [['page' => 2], ['Status' => 'Vendido']],
        'permutas' => [['page' => 2], ['situacao' => 'ativa']],
        'carimbo' => [['page' => 2]],
        // filtros por periodo nas telas que abrem no mes corrente
        'financeiro' => [['TipoDataF' => 'DataVenc', 'dtI' => '2026-07-01', 'dtF' => '2026-07-31'], ['dtI' => '2026-07-01', 'dtF' => '2026-07-31']],
        'nfc' => [['dtI' => '2026-07-01', 'dtF' => '2026-07-31']],
        'pedido' => [['status' => 'ABERTO']],
        'solicitacao-compra' => [['status' => 'SOLICITADO']],
        'financeiro/baixaContabildiade' => [['ano' => '2026', 'mes' => '07']],
        'financeiro/ImprimirbaixaCaConta' => [['ano' => '2026', 'mes' => '07']],
        'financeiro/listBaixaContabilidade' => [['ano' => '2026', 'mes' => '07']],
        'nfc/gerarNfContabilidade' => [['dtI' => '2026-07-01', 'dtF' => '2026-07-31']],
        // buscas por AJAX
        'solicitacao-compra/pesquisar-produtos' => [['termo' => 'cimento']],
        'solicitacao-compra/autocomplete-produtos' => [['termo' => 'tijolo']],
        'auditoria-sincronizacao/checar' => [['tipo' => 'produtos'], ['tipo' => 'contas']],
        'auditoria-sincronizacao/detalhe' => [['tipo' => 'produtos', 'codigo' => 1], ['tipo' => 'contas', 'codigo' => 1]],
        'auditoria-sincronizacao/lote/previa' => [['tipo' => 'produtos'], ['tipo' => 'contas']],
        'projetos/formListFinanceiroApto/projeto/empreendimento/cliente_id' => 'formListFinanceiroApto',
        'projetos/formListComissao/projeto/empreendimento/cliente_id' => 'formListFinanceiroApto',
    ],

    // Query strings montadas do banco (rotas que a propria tela chama com filtros).
    'VARIANTES_SQL' => [
        'formListFinanceiroApto' => ['base', "(SELECT Id AS projeto, centro_custo AS empreendimento, cod_cli AS cliente_id FROM reservas
            WHERE Status = 'Vendido' AND cod_cli IS NOT NULL ORDER BY Id LIMIT 1)
            UNION (SELECT Id, centro_custo, cod_cli FROM reservas
            WHERE Status = 'Vendido' AND cod_cli IS NOT NULL ORDER BY Id DESC LIMIT 1)"],
    ],

    'FORA' => [
        'logout' => 'encerra a sessao',
        'empresa/abrir-solicitacao-compra/{base}/{id}' => 'troca a empresa da sessao; coberta nos fluxos',
        'login' => 'tela de quem nao esta logado; coberta na varredura anonima',
        'api/user' => 'API sem uso (guard token); coberta na varredura anonima',
    ],
];
