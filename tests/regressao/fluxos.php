<?php

/**
 * Fluxos que gravam: as mesmas requisicoes, com o mesmo payload, que o JS e
 * os formularios das telas fazem. Rodam em sequencia, sempre na mesma ordem,
 * sobre o snapshot recem-restaurado; por isso os ids gerados sao os mesmos a
 * cada rodada e o estado final do banco pode ser comparado tabela a tabela.
 *
 * Cada passo grava a resposta em "fluxos/<fluxo>/<passo>". Um fluxo que nao
 * consegue seguir (ex.: o passo anterior nao gravou) para e deixa uma nota;
 * os outros fluxos continuam.
 *
 * Nenhum passo chama servico externo: o Telegram e as IAs ficam sem chave no
 * docker-compose, e as rotas que consultam CEP/CNPJ na internet ficam fora.
 */
class Fluxos
{
    private const BASE = 'schmitt';

    /** POST vazio: fora por chamar servico externo, encerrar a sessao ou ja ter fluxo proprio. */
    private const SEM_POST_VAZIO = [
        'login' => 'fluxo de login',
        'logout' => 'encerra a sessao; fluxo de login',
        'empresa/trocar' => 'fluxo de login',
        'clientes/buscaCep' => 'consulta CEP na internet',
        'clientes/buscaCnpj' => 'consulta CNPJ na internet',
        'api/telegram/compras' => 'fluxo do bot',
    ];

    private Cliente $c;
    private string $fluxo = '';
    private array $dados = [];

    public function __construct(
        private string $url,
        private array $cred,
        private Registro $reg,
        private Banco $banco,
        private string $fixtures,
        private array $rotas = []
    ) {
    }

    public function executar(): void
    {
        $this->dados = $this->dadosDeApoio();
        foreach (['login', 'solicitacao', 'pedido', 'entradaNota', 'importarPedido', 'nfc', 'financeiro', 'carimbo', 'projetos', 'permutas', 'cadastros', 'bot',
            'cadastrosEdicao', 'previsao', 'financeiroLote', 'nfcDevolucao', 'projetosEdicao', 'usuarios'] as $fluxo) {
            info("fluxo $fluxo");
            $this->fluxo = $fluxo;
            try {
                $this->c = $this->entrar(self::BASE, false);
                $this->$fluxo();
            } catch (FluxoParado $e) {
                $this->reg->anotar("fluxos/$fluxo/parou", ['situacao' => 'fluxo parou: ' . $e->getMessage()]);
            } catch (PDOException $e) {
                // Consulta de apoio da propria rede (nao do app) que falhou.
                $this->reg->anotar("fluxos/$fluxo/parou", ['situacao' => 'consulta da rede falhou: ' . $e->getCode()]);
            }
        }
    }

    /** POST vazio em cada rota de escrita: valida o caminho de erro (validacao, 404, 419, 500). */
    public function postVazio(): void
    {
        $this->fluxo = 'post-vazio';
        $this->c = $this->entrar(self::BASE, false);
        $escritas = [];
        foreach ($this->rotas as $r) {
            foreach (explode('|', $r['method']) as $m) {
                if (in_array($m, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !isset(self::SEM_POST_VAZIO[$r['uri']])) {
                    $escritas["$m {$r['uri']}"] = [$m, $r['uri']];
                }
            }
        }
        ksort($escritas);
        foreach ($escritas as $id => [$metodo, $uri]) {
            // Parametro de rota: um id que nao existe, para nao mexer em registro real.
            $caminho = preg_replace('/\{\w+\??\}/', '999999', $uri);
            $r = $this->c->ajax($metodo, $caminho, []);
            $this->reg->registrar("post-vazio/$id", $r);
            if ($this->caiuSessao($r) || $r->status === 419) {
                $this->reg->anotar("post-vazio/$id", ['situacao' => 'sessao caiu; novo login']);
                $this->c = $this->entrar(self::BASE, false);
            }
        }
    }

    // -----------------------------------------------------------------------
    // Fluxos
    // -----------------------------------------------------------------------

    private function login(): void
    {
        $email = $this->cred['REGRESSAO_EMAIL'];
        $senha = $this->cred['REGRESSAO_SENHA'];

        $c = new Cliente($this->url, $this->reg->pastaTmp());
        $this->passo('tela', $c->get('/login'));
        $this->passo('senha-errada', $c->post('/login', ['email' => $email, 'password' => 'senha-errada', 'base' => 'schmitt']));
        $this->passo('tela-com-erro', $c->get('/login'));
        $this->passo('sem-base', $c->post('/login', ['email' => $email, 'password' => $senha]));
        $this->passo('base-inexistente', $c->post('/login', ['email' => $email, 'password' => $senha, 'base' => 'outra']));
        $this->passo('ok', $c->post('/login', ['email' => $email, 'password' => $senha, 'base' => 'schmitt']));
        $this->passo('inicio', $c->get('/'));
        $this->passo('home', $c->get('/home'));
        $ids = array_column($this->banco->linhas('schmitt_acesso', 'SELECT id, base FROM bases'), 'id', 'base');
        $this->passo('empresas-opcoes', $c->ajax('GET', '/empresa/opcoes'));
        foreach (['dma', 'dsz', 'schmitt'] as $base) {
            $this->passo("trocar-para-$base", $c->ajax('POST', '/empresa/trocar', ['base_id' => $ids[$base] ?? 0]));
            $this->passo("depois-de-trocar-para-$base", $c->get('/home'));
        }
        $this->passo('trocar-para-base-inexistente', $c->ajax('POST', '/empresa/trocar', ['base_id' => 999999]));
        $this->passo('trocar-sem-base', $c->ajax('POST', '/empresa/trocar', []));
        $this->passo('logout', $c->post('/logout'));
        $this->passo('depois-do-logout', $c->get('/home'));

        // Usuario so com a base DMA
        $d = new Cliente($this->url, $this->reg->pastaTmp());
        $this->passo('so-dma/em-schmitt', $d->login($this->cred['REGRESSAO_EMAIL_DMA'], $senha, 'schmitt'));
        $this->passo('so-dma/em-schmitt-tela', $d->get('/login'));
        $this->passo('so-dma/em-dma', $d->login($this->cred['REGRESSAO_EMAIL_DMA'], $senha, 'dma'));
        $this->passo('so-dma/home', $d->get('/home'));
        $this->passo('so-dma/trocar-para-dsz', $d->ajax('POST', '/empresa/trocar', ['base_id' => $ids['dsz'] ?? 0]));
        $this->passo('so-dma/home-depois', $d->get('/home'));

        // Bloqueio por tentativas (email que nao existe, para nao travar os usuarios da rede)
        $t = new Cliente($this->url, $this->reg->pastaTmp());
        $t->get('/login');
        for ($i = 1; $i <= 7; $i++) {
            $this->passo("tentativas/$i", $t->post('/login', ['email' => 'ninguem@teste.local', 'password' => 'x', 'base' => 'schmitt']));
        }
        $this->passo('tentativas/tela', $t->get('/login'));

        // CSRF: POST com token errado
        $x = new Cliente($this->url, $this->reg->pastaTmp());
        $x->get('/login');
        $this->passo('csrf-invalido', $x->post('/login', ['_token' => 'token-invalido', 'email' => $email, 'password' => $senha, 'base' => 'schmitt']));
        $this->passo('csrf-invalido-ajax', $x->ajax('POST', '/empresa/trocar', ['_token' => 'token-invalido', 'base_id' => 1]));

        // CSRF: logado, POST sem token, com o Sec-Fetch-Site que o navegador manda.
        // O Laravel 8 so olha o token; o 13 aceita "same-origin" sem token.
        // nfc/consultaItem so consulta; o logout fica por ultimo.
        $s = $this->entrar(self::BASE, false);
        foreach (['same-origin', 'same-site', 'cross-site'] as $origem) {
            $this->passo("csrf-sem-token-$origem", $s->bruto('POST', '/nfc/consultaItem', '', [
                'X-Requested-With: XMLHttpRequest',
                'Accept: application/json, text/javascript, */*; q=0.01',
                'Content-Type: application/x-www-form-urlencoded',
                "Sec-Fetch-Site: $origem",
            ]));
        }
        $this->passo('csrf-sem-token-same-origin-logout', $s->bruto('POST', '/logout', '', [
            'Content-Type: application/x-www-form-urlencoded',
            'Sec-Fetch-Site: same-origin',
        ]));
        $this->passo('csrf-sem-token-same-origin-depois', $s->get('/home'));
    }

    private function solicitacao(): void
    {
        $d = $this->dados;
        $c = $this->c;
        $this->passo('tela-nova', $c->get('/solicitacao-compra/create'));
        $this->passo('pesquisar-produtos', $c->ajax('GET', '/solicitacao-compra/pesquisar-produtos', ['termo' => 'a']));
        $this->passo('opcoes-produto-automatico', $c->ajax('GET', '/solicitacao-compra/opcoes-produto-automatico'));

        $base = [
            'id_centro_custo' => $d['ca'],
            'id_conta' => '',
            'data_solicitacao' => '2026-08-27',
            'data_necessidade' => '2026-09-10',
            'obs' => 'Solicitacao ficticia da rede de regressao',
        ];
        $this->passo('salvar-invalida', $c->ajax('POST', '/solicitacao-compra/store', $base));
        $this->passo('salvar-anexo-invalido', $c->ajax('POST', '/solicitacao-compra/store', $base + ['itens' => [
            ['descricao' => 'ITEM COM ANEXO ERRADO', 'und' => $d['und'], 'quantidade' => '1', 'imagem' => $this->arquivo('nfe-ficticia.xml', 'text/xml')],
        ]]));
        $r = $this->passo('salvar', $c->ajax('POST', '/solicitacao-compra/store', $base + ['itens' => [
            ['descricao' => 'TIJOLO DE TESTE 6 FUROS', 'und' => $d['und'], 'quantidade' => '1.000,5', 'produto_id' => $d['prod'], 'obs' => 'com foto', 'imagem' => $this->arquivo('item.png', 'image/png')],
            ['descricao' => 'AREIA FICTICIA PEDIDA EM TEXTO LIVRE', 'und' => $d['und'], 'quantidade' => '3', 'data_necessidade' => '2026-09-05'],
            ['descricao' => 'CIMENTO FICTICIO', 'und' => $d['und'], 'quantidade' => '10'],
        ]]));
        $this->exigir(($r->json()['type'] ?? '') === 'success', 'solicitacao nao foi salva');
        $id = (int) $this->v('SELECT MAX(id) FROM solicitacao_compras');
        $itens = array_column($this->banco->linhas(self::BASE, 'SELECT id FROM solicitacao_compra_items WHERE solicitacao_compra_id = ? ORDER BY id', [$id]), 'id');
        $anexo = $this->v('SELECT MAX(id) FROM solicitacao_compra_item_anexos');

        $this->passo('lista', $c->get('/solicitacao-compra'));
        $this->passo('minhas', $c->get('/solicitacao-compra/minhas'));
        $this->passo('editar', $c->get("/solicitacao-compra/editar/$id"));
        $this->passo('atualizar', $c->ajax('POST', "/solicitacao-compra/atualizar/$id", $base + ['obs' => 'Solicitacao ficticia (editada)', 'itens' => [
            ['id' => $itens[0], 'descricao' => 'TIJOLO DE TESTE 6 FUROS', 'und' => $d['und'], 'quantidade' => '1000', 'produto_id' => $d['prod']],
            ['id' => $itens[1], 'descricao' => 'AREIA FICTICIA PEDIDA EM TEXTO LIVRE', 'und' => $d['und'], 'quantidade' => '4'],
            ['id' => $itens[2], 'descricao' => 'CIMENTO FICTICIO', 'und' => $d['und'], 'quantidade' => '10'],
        ]]));
        $itens = array_column($this->banco->linhas(self::BASE, 'SELECT id FROM solicitacao_compra_items WHERE solicitacao_compra_id = ? ORDER BY id', [$id]), 'id');
        $this->exigir(count($itens) === 3, 'itens da solicitacao nao conferem apos editar');
        $anexo = $this->v('SELECT MAX(id) FROM solicitacao_compra_item_anexos') ?: $anexo;
        if ($anexo) {
            $this->passo('imagem-item', $c->get("/solicitacao-compra/item-imagem/$anexo"));
        }
        $this->passo('imagem-item-inexistente', $c->get('/solicitacao-compra/item-imagem/999999'));

        $this->passo('analise', $c->get("/solicitacao-compra/analise/$id"));
        $this->passo('analise-salvar', $c->ajax('POST', "/solicitacao-compra/analise/$id/salvar", []));
        $this->passo('definir-produto', $c->ajax('POST', "/solicitacao-compra/analise/$id/item/{$itens[1]}/produto", ['produto_id' => $d['prod'], 'und' => $d['und'], 'quantidade' => '4']));
        $this->passo('definir-produto-inexistente', $c->ajax('POST', "/solicitacao-compra/analise/$id/item/{$itens[2]}/produto", ['produto_id' => 999999]));
        $this->passo('subgrupos', $c->ajax('GET', '/solicitacao-compra/subgrupos-produto-automatico', ['grupo' => $d['grupo']]));

        $pedido = [
            'fornecedor_padrao_id' => $d['fornecedor'],
            'conta_padrao_id' => $d['conta'],
            'frete_total' => '15,50',
            'entrega_geral' => '2026-09-08',
            'cond_pgto' => '30 DIAS',
            'fluxo' => 'recarregar',
        ];
        $this->passo('gerar-pedidos-sem-valor', $c->ajax('POST', "/solicitacao-compra/analise/$id/gerar-pedidos", $pedido + ['itens' => [
            $itens[0] => ['selecionado' => 1, 'quantidade' => '1000', 'valor_unitario' => '0'],
        ]]));
        $r = $this->passo('gerar-pedidos', $c->ajax('POST', "/solicitacao-compra/analise/$id/gerar-pedidos", $pedido + ['itens' => [
            $itens[0] => ['selecionado' => 1, 'quantidade' => '600', 'valor_unitario' => '0,85', 'desconto_tipo' => 'P', 'desconto_valor' => '5', 'data_entrega' => '2026-09-03'],
            $itens[1] => ['selecionado' => 1, 'quantidade' => '4', 'valor_unitario' => '120', 'desconto_tipo' => 'V', 'desconto_valor' => '10'],
            $itens[2] => ['selecionado' => 0, 'quantidade' => '10', 'valor_unitario' => '35'],
        ]]));
        $this->exigir(($r->json()['type'] ?? '') === 'success', 'pedidos nao foram gerados');
        $this->passo('analise-com-pedido', $c->get("/solicitacao-compra/analise/$id"));
        $this->passo('relatorio-pdf', $c->get("/solicitacao-compra/relatorio/$id"));

        $nota = [
            'nr_nota' => '990101',
            'nr_serie' => '1',
            'dt_emissao' => '2026-08-26',
            'dt_chegada' => '2026-08-27',
            'fornecedor_id' => $d['fornecedor'],
            'conta_padrao_id' => $d['conta'],
            'cond_pagamento' => '2X',
            'vl_despesas' => '0',
            'vl_desconto' => '0',
        ];
        // nfc/fluxo sao MyISAM: o rollBack do erro abaixo nao desfaz a nota gravada antes da
        // validacao das parcelas (anterior ao upgrade). Por isso a tentativa valida usa outro numero.
        $this->passo('nota-financeiro-parcelas-erradas', $c->ajax('POST', "/solicitacao-compra/analise/$id/gerar-nota-financeiro", array_merge($nota, ['nr_nota' => '990100']) + [
            'itens' => [['id' => $itens[2], 'selecionado' => 1, 'quantidade' => '10', 'valor_unitario' => '35', 'fornecedor_id' => $d['fornecedor']]],
            'parcelas_json' => json_encode([['valor' => '100,00', 'data_vencimento' => '2026-09-27']]),
        ]));
        $this->passo('nota-financeiro', $c->ajax('POST', "/solicitacao-compra/analise/$id/gerar-nota-financeiro", $nota + [
            'itens' => [['id' => $itens[2], 'selecionado' => 1, 'quantidade' => '10', 'valor_unitario' => '35', 'fornecedor_id' => $d['fornecedor']]],
            'parcelas_json' => json_encode([['valor' => '175,00', 'data_vencimento' => '2026-09-27'], ['valor' => '175,00', 'data_vencimento' => '2026-10-27']]),
        ]));
        $this->passo('nota-financeiro-duplicada', $c->ajax('POST', "/solicitacao-compra/analise/$id/gerar-nota-financeiro", $nota + [
            'itens' => [['id' => $itens[0], 'selecionado' => 1, 'quantidade' => '1', 'valor_unitario' => '1', 'fornecedor_id' => $d['fornecedor']]],
            'parcelas_json' => json_encode([['valor' => '1', 'data_vencimento' => '2026-09-27']]),
        ]));
        $this->passo('analise-final', $c->get("/solicitacao-compra/analise/$id"));
        $this->passo('excluir-com-pedido', $c->ajax('DELETE', "/solicitacao-compra/excluir/$id"));

        // Segunda solicitacao: criada e excluida
        $r = $this->passo('salvar-para-excluir', $c->ajax('POST', '/solicitacao-compra/store', $base + ['itens' => [
            ['descricao' => 'ITEM PARA EXCLUIR', 'und' => $d['und'], 'quantidade' => '2', 'imagem' => $this->arquivo('anexo.pdf', 'application/pdf')],
        ]]));
        $outra = (int) $this->v('SELECT MAX(id) FROM solicitacao_compras');
        $this->passo('excluir', $c->ajax('DELETE', "/solicitacao-compra/excluir/$outra"));
        $this->passo('excluir-inexistente', $c->ajax('DELETE', '/solicitacao-compra/excluir/999999'));
        $this->passo('analise-inexistente', $c->get('/solicitacao-compra/analise/999999'));
        $this->passo('nova-redirect', $c->get('/solicitacao-compra/nova'));
        $this->passo('abrir-pelo-aviso-do-bot', $c->get("/empresa/abrir-solicitacao-compra/schmitt/$id"));
        $this->passo('abrir-pelo-aviso-do-bot-outra-base', $c->get("/empresa/abrir-solicitacao-compra/dma/$id"));
        $this->passo('abrir-pelo-aviso-do-bot-base-invalida', $c->get("/empresa/abrir-solicitacao-compra/outra/$id"));
    }

    private function pedido(): void
    {
        $d = $this->dados;
        $c = $this->c;
        $this->passo('tela-nova', $c->get('/pedido/create'));
        $pedido = [
            'id_centro_custo' => $d['ca'],
            'id_conta' => $d['conta'],
            'fornecedor_id' => $d['fornecedor'],
            'data_pedido' => '2026-08-27',
            'data_entrega' => '2026-09-15',
            'nr_pedido' => '',
            'cond_pgto' => '28 DIAS',
            'obs' => 'Pedido manual ficticio',
        ];
        $this->passo('salvar-sem-itens', $c->ajax('POST', '/pedido/store', $pedido));
        $r = $this->passo('salvar', $c->ajax('POST', '/pedido/store', $pedido + ['itens' => [
            ['descricao' => 'TIJOLO DE TESTE 6 FUROS', 'und' => $d['und'], 'quantidade' => '500', 'valor_unitario' => '0,90', 'produto_id' => $d['prod']],
            ['descricao' => 'PRODUTO FICTICIO SEM CODIGO', 'und' => $d['und'], 'quantidade' => '2', 'valor_unitario' => '45,00'],
        ]]));
        $this->exigir(($r->json()['type'] ?? '') === 'success', 'pedido manual nao foi salvo');
        $id = (int) $this->v('SELECT MAX(id) FROM pedido');
        $this->passo('lista', $c->get('/pedido'));
        $this->passo('lista-filtro', $c->get('/pedido', ['fornecedor' => $d['fornecedor'], 'status' => 'ABERTO']));
        $this->passo('relatorio-fornecedor', $c->get("/pedido/relatorio-fornecedor/$id"));

        $r = $this->passo('salvar-para-eliminar', $c->ajax('POST', '/pedido/store', array_merge($pedido, ['nr_pedido' => '990900']) + ['itens' => [
            ['descricao' => 'ITEM PARA ELIMINAR', 'und' => $d['und'], 'quantidade' => '1', 'valor_unitario' => '10'],
        ]]));
        $outro = (int) $this->v("SELECT MAX(id) FROM pedido WHERE nr_pedido LIKE '990900%'");
        $this->passo('eliminar', $c->ajax('POST', '/pedido/destroy', ['id' => $outro]));
        $this->passo('eliminar-sem-id', $c->ajax('POST', '/pedido/destroy', []));
        $this->passo('eliminar-inexistente', $c->ajax('POST', '/pedido/destroy', ['id' => 999999]));
    }

    private function entradaNota(): void
    {
        $d = $this->dados;
        $c = $this->c;
        $pedido = (int) $this->v('SELECT MAX(id) FROM pedido WHERE fornecedor_id = ?', [$d['fornecedor']]);
        $this->exigir($pedido > 0, 'sem pedido do fornecedor para dar entrada');
        $item = $this->banco->linhas(self::BASE, 'SELECT id, quantidade_saldo FROM pedido_items WHERE pedido_id = ? ORDER BY id LIMIT 1', [$pedido])[0] ?? null;
        $this->exigir($item !== null, 'pedido sem itens');

        $this->passo('tela', $c->get('/pedido/entrada-nota'));
        $this->passo('buscar-pedidos', $c->ajax('GET', '/pedido/entrada-nota/buscar-pedidos-com-saldo', ['fornecedor_id' => $d['fornecedor']]));
        $this->passo('buscar-pedidos-por-numero', $c->ajax('GET', '/pedido/entrada-nota/buscar-pedidos-com-saldo', ['nr_pedido' => '99', 'data_inicial' => '2026-08-01', 'data_final' => '2026-08-31']));
        $this->passo('montar', $c->ajax('POST', '/pedido/entrada-nota/montar', ['pedido_ids' => [$pedido], 'cond_pagamento' => '28 DIAS']));
        $nota = [
            'nr_nota' => '990201',
            'nr_serie' => '1',
            'dt_emissao' => '2026-08-25',
            'dt_chegada' => '2026-08-27',
            'fornecedor_id' => $d['fornecedor'],
            'id_centro_custo' => $d['ca'],
            'id_conta' => $d['conta'],
            'cond_pagamento' => '28 DIAS',
            'vl_despesas' => '12,00',
            'vl_desconto' => '2,00',
        ];
        $this->passo('salvar-sem-itens', $c->ajax('POST', '/pedido/entrada-nota/salvar', $nota));
        $this->passo('salvar-acima-do-saldo', $c->ajax('POST', '/pedido/entrada-nota/salvar', $nota + ['itens' => [
            ['pedido_item_id' => $item['id'], 'qtd_entrada' => (string) ((float) $item['quantidade_saldo'] + 1), 'valor_unitario' => '0,90'],
        ]]));
        $this->passo('salvar', $c->ajax('POST', '/pedido/entrada-nota/salvar', $nota + [
            'itens' => [['pedido_item_id' => $item['id'], 'qtd_entrada' => '200', 'valor_unitario' => '0,90']],
            'parcelas_json' => json_encode([
                ['parcela' => 1, 'dias' => 28, 'data_vencimento' => '2026-09-24', 'valor' => '95,00'],
                ['parcela' => 2, 'dias' => 56, 'data_vencimento' => '2026-10-22', 'valor' => '95,00'],
            ]),
        ]));
        $this->passo('lista-pedidos-depois', $c->get('/pedido'));
    }

    private function importarPedido(): void
    {
        $d = $this->dados;
        $c = $this->c;
        $this->passo('tela', $c->get('/pedido/importar'));
        $this->passo('ler-sem-arquivo', $c->ajax('POST', '/pedido/importar-excel/ler', []));
        $this->passo('ler-arquivo-errado', $c->ajax('POST', '/pedido/importar-excel/ler', ['arquivo' => $this->arquivo('anexo.pdf', 'application/pdf')]));
        $r = $this->passo('ler', $c->ajax('POST', '/pedido/importar-excel/ler', ['arquivo' => $this->arquivo('pedido-ficticio.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')]));
        $lido = $r->json();
        $this->exigir(is_array($lido) && !empty($lido['dados']['itens'] ?? $lido['itens'] ?? null), 'planilha nao foi lida');
        $dadosLidos = $lido['dados'] ?? $lido;
        $itens = [];
        foreach ($dadosLidos['itens'] as $i => $item) {
            $itens[] = [
                'item' => $item['item'],
                'cod' => $item['cod'],
                'descricao' => $item['descricao'],
                'und' => $item['und'],
                'quantidade' => $item['quantidade'],
                'valor_unitario' => $i === 0 ? '0,95' : '12,50',
                'fornecedor_id' => $d['fornecedor'],
            ];
        }
        $p = $dadosLidos['pedido'];
        $this->passo('salvar', $c->ajax('POST', '/pedido/importar-excel/salva', [
            'nr_pedido' => $p['nr_pedido'],
            'obra' => $p['obra'],
            'etapa' => $p['etapa'],
            'data_pedido' => $p['data_pedido'],
            'data_entrega' => $p['data_entrega'],
            'obs' => $p['obs'],
            'id_centro_custo' => $d['ca'],
            'id_conta' => $d['conta'],
            'itens' => $itens,
        ]));
        $this->passo('ler-de-novo-ja-existe', $c->ajax('POST', '/pedido/importar-excel/ler', ['arquivo' => $this->arquivo('pedido-ficticio.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')]));
    }

    private function nfc(): void
    {
        $d = $this->dados;
        $c = $this->c;
        // Importacao de XML de NF-e (fornecedor ficticio: cadastra na hora)
        $this->passo('upload-xml-tela', $c->get('/nfc/uploadXml'));
        $r = $this->passo('upload-xml', $c->post('/nfc/uploadDoc', ['arquivo' => $this->arquivo('nfe-ficticia.xml', 'text/xml')]));
        $this->exigir($r->status === 302 && $r->location(), 'upload do XML nao redirecionou');
        $this->passo('importar-xml', $c->get($r->location()));
        $fornecedorXml = $this->v("SELECT Cod FROM cli WHERE Cnpj = '11.222.333/0001-81' ORDER BY N DESC LIMIT 1");
        $this->exigir($fornecedorXml !== null, 'fornecedor do XML nao foi cadastrado');
        $this->passo('importar-xml-de-novo', $c->get($r->location()));
        $this->passo('vincular-produto-fornecedor', $c->ajax('POST', '/nfc/ConsultaProdutoFornecedor', ['codfor' => $fornecedorXml, 'ProdutoId' => $d['prod'], 'pro_cod_xml' => 'FT-001']));
        $this->passo('importar-xml-vinculado', $c->get($r->location()));
        $this->passo('verifica-cnpj', $c->ajax('POST', '/nfc/verificaCnpj', ['cnpj' => '11.222.333/0001-81']));
        $this->passo('consulta-nota-compra', $c->ajax('POST', '/nfc/consultaNotaCompra', ['nr_nota' => '990001', 'fornecedor' => $fornecedorXml]));

        // Gravacao da nota (o mesmo formulario da importacao e da entrada manual)
        $this->passo('tela-nova', $c->get('/nfc/novo'));
        $r = $this->passo('salvar', $c->ajax('POST', '/nfc/store', [
            'fornecedor' => $fornecedorXml,
            'dtEmissao' => '2026-08-20',
            'dtChegada' => '2026-08-27',
            'nrNota' => '990001',
            'nr_serie' => '1',
            'Ca' => $d['ca'],
            'Conta' => $d['conta'],
            'vlrDespesas' => '0',
            'vlrDesconto' => '10',
            'vlrTotalNf' => '1210',
            'Produto' => [$d['prod'], $d['prod']],
            'und' => [$d['und'], $d['und']],
            'UndNota' => ['UN', 'M3'],
            'qtd' => ['1000', '0'],
            'qtdXml' => ['1000', '3'],
            'conversor' => ['', ''],
            'vl_unt' => ['0.85', '120'],
            'total' => ['850', '350'],
            'vencimento' => ['2026-09-20', '2026-10-20'],
            'valorDpl' => ['600', '600'],
            'dpl' => ['990001/1', '990001/2'],
            'obsDpl' => ['', 'segunda parcela'],
        ]));
        $nfc = (int) $this->v('SELECT MAX(Id) FROM nfc');
        $this->passo('lista', $c->get('/nfc', ['dtI' => '2026-08-01', 'dtF' => '2026-08-31']));
        $this->passo('lista-itens', $c->get('/nfc/consultaItem'));
        $this->passo('editar', $c->get("/nfc/editar/$nfc"));
        $this->passo('autorizacao-pdf', $c->get("/nfc/autorizacaoPdf/990001/$fornecedorXml"));
        $this->passo('autorizacao-pdf-periodo', $c->get('/nfc/autorizacaoPdfData/2026-08-01/2026-08-31/todas'));
        $this->passo('lista-contabilidade', $c->get('/nfc/listaNfContabilidade'));
        $this->passo('eliminar', $c->ajax('POST', '/nfc/destroy', ['id' => $nfc]));
        $this->passo('lista-depois', $c->get('/nfc', ['dtI' => '2026-08-01', 'dtF' => '2026-08-31']));
    }

    private function financeiro(): void
    {
        $d = $this->dados;
        $c = $this->c;
        $this->passo('tela', $c->get('/financeiro', ['TipoDataF' => 'DataVenc', 'dtI' => '2026-08-01', 'dtF' => '2026-09-30']));
        $this->passo('tela-sem-tipo-de-data', $c->get('/financeiro', ['dtI' => '2026-08-01', 'dtF' => '2026-09-30']));
        $lanc = [
            'Tipo' => 'DÉBITO',
            'NF' => '990301',
            'CodSerie' => $d['serie'],
            'Boleto' => 'Não',
            'Imprimir' => 'Sim',
            'Lanc' => '1',
            'Doc' => 'DOC-TESTE',
            'Fornecedor' => $d['fornecedor'],
            'CodCa' => $d['ca'],
            'Desp' => $d['conta'],
            'DataCom' => '2026-08-27',
            'Obs' => 'Lancamento ficticio da rede',
        ];
        $this->passo('novo-a-vista', $c->ajax('POST', '/financeiro/fluxoNovo', $lanc + [
            'Condicao' => 'aVista', 'Dpl' => '990301/1', 'Valor' => '250.40', 'ValorPagto' => '250.40',
            'DataVenc' => '2026-08-27', 'ValorVenc' => '250.40', 'DataVencBaixa' => '2026-08-27', 'CodBancoMov' => $d['banco'],
        ]));
        $this->passo('novo-parcelado', $c->ajax('POST', '/financeiro/fluxoNovo', array_merge($lanc, ['NF' => '990302']) + [
            'Condicao' => 'aPrazo', 'emissao_vencimento' => 'N',
            'Dpl' => ['990302/1', '990302/2', '990302/3'],
            'Valor' => ['100.00', '100.00', '100.01'],
            'DataVenc' => ['2026-09-27', '2026-10-27', '2026-11-27'],
        ]));
        $this->passo('novo-credito', $c->ajax('POST', '/financeiro/fluxoNovo', array_merge($lanc, ['Tipo' => 'CRÉDITO', 'NF' => '']) + [
            'Condicao' => 'aPrazo', 'emissao_vencimento' => 'S',
            'Dpl' => ['C-1'], 'Valor' => ['1500.00'], 'DataVenc' => ['2026-09-10'],
        ]));
        $parcelas = array_column($this->banco->linhas(self::BASE, "SELECT N FROM fluxo WHERE NF = '990302' ORDER BY N"), 'N');
        $this->exigir(count($parcelas) === 3, 'parcelas nao foram gravadas');

        $baixa = $this->banco->linhas(self::BASE, 'SELECT * FROM fluxo WHERE N = ?', [$parcelas[0]])[0];
        $campos = ['N', 'Tipo', 'Dpl', 'Boleto', 'Lanc', 'Doc', 'Fornecedor', 'CodCa', 'Desp', 'Valor', 'DataCom', 'DataVenc', 'DataVencBaixa', 'Obs'];
        $baixa = array_intersect_key($baixa, array_flip($campos));
        $baixa['Valor'] = abs((float) $baixa['Valor']);
        $this->passo('consulta-titulo', $c->ajax('POST', '/financeiro/consultaTitulo', ['N' => $parcelas[0]]));
        $this->passo('baixa-total', $c->ajax('POST', '/financeiro/baixa', $baixa + [
            'NovaParcela' => 'N', 'DataPagto' => '2026-08-27', 'ValorPagto' => '100.00', 'CodBancoMov' => $d['banco'], 'DataConc' => '', 'CPFCedente' => '', 'Cedente' => '',
        ]));
        $baixa2 = array_intersect_key($this->banco->linhas(self::BASE, 'SELECT * FROM fluxo WHERE N = ?', [$parcelas[1]])[0], array_flip($campos));
        $baixa2['Valor'] = abs((float) $baixa2['Valor']);
        $this->passo('baixa-parcial-nova-parcela', $c->ajax('POST', '/financeiro/baixa', $baixa2 + [
            'NovaParcela' => 'S', 'DataPagto' => '2026-08-27', 'ValorPagto' => '60.00', 'CodBancoMov' => $d['banco'], 'DataConc' => '', 'CPFCedente' => '', 'Cedente' => '',
        ]));
        $this->passo('conciliar', $c->ajax('POST', '/financeiro/conciliar', ['id' => $parcelas[0], 'DataConc' => '2026-08-27']));
        $this->passo('transferencia', $c->ajax('POST', '/financeiro/transferencia', [
            'tCodBancoMovD' => $d['banco'], 'tCodBancoMovC' => $d['banco2'], 'tDataPagto' => '2026-08-27',
            'tValorPagto' => '333.33', 'tDoc' => 'TRF-TESTE', 'tObs' => 'Transferencia ficticia',
        ]));
        $this->passo('eliminar', $c->ajax('POST', '/financeiro/destroy', ['id' => $parcelas[2]]));
        $this->passo('tela-depois', $c->get('/financeiro', ['TipoDataF' => 'DataVenc', 'dtI' => '2026-08-01', 'dtF' => '2026-11-30']));
        $this->passo('baixa-contabilidade', $c->get('/financeiro/baixaContabildiade', ['ano' => '2026', 'mes' => '08']));
        $this->passo('lista-baixa-contabilidade', $c->get('/financeiro/listBaixaContabilidade', ['ano' => '2026', 'mes' => '08']));
    }

    private function carimbo(): void
    {
        $d = $this->dados;
        $c = $this->c;
        $this->passo('tela-assinatura', $c->get('/carimbo/assinatura'));
        $this->passo('assinatura-invalida', $c->ajax('POST', '/carimbo/assinatura', ['assinatura' => $this->arquivo('anexo.pdf', 'application/pdf')]));
        $this->passo('assinatura', $c->ajax('POST', '/carimbo/assinatura', ['assinatura' => $this->arquivo('assinatura.png', 'image/png')]));
        $this->passo('tela-nova', $c->get('/carimbo/novo'));
        $r = $this->passo('lote', $c->ajax('POST', '/carimbo/lote', []));
        $lote = (int) ($r->json()['id'] ?? 0);
        $this->exigir($lote > 0, 'lote nao foi criado');
        $carimbo = ['ca_cod' => $d['obra'], 'data_carimbo' => '2026-08-27', 'quantidade' => 'C', 'nota' => 'C', 'qualidade' => 'C'];
        $this->passo('nota-sem-arquivo', $c->ajax('POST', "/carimbo/lote/$lote/nota", $carimbo));
        $this->passo('nota-arquivo-errado', $c->ajax('POST', "/carimbo/lote/$lote/nota", $carimbo + ['arquivo' => $this->arquivo('item.png', 'image/png')]));
        $this->passo('nota-obra-inexistente', $c->ajax('POST', "/carimbo/lote/$lote/nota", array_merge($carimbo, ['ca_cod' => 999999]) + ['arquivo' => $this->arquivo('nota-ficticia.pdf', 'application/pdf')]));
        $this->passo('nota-conforme', $c->ajax('POST', "/carimbo/lote/$lote/nota", $carimbo + ['arquivo' => $this->arquivo('nota-ficticia.pdf', 'application/pdf')]));
        $r = $this->passo('nota-nao-conforme', $c->ajax('POST', "/carimbo/lote/$lote/nota", array_merge($carimbo, ['qualidade' => 'NC', 'qualidade_obs' => 'Tijolo quebrado na entrega']) + ['arquivo' => $this->arquivo('nota-ficticia.pdf', 'application/pdf')]));
        $nota = (int) ($r->json()['id'] ?? 0);
        $this->exigir($nota > 0, 'nota nao foi carimbada');
        $this->passo('lote-tela', $c->get("/carimbo/lote/$lote"));
        $this->passo('nota-carimbada', $c->get("/carimbo/nota/$nota/carimbada"));
        $this->passo('nota-original', $c->get("/carimbo/nota/$nota/original"));
        $this->passo('lote-pdf', $c->get("/carimbo/lote/$lote/pdf"));
        $this->passo('lote-zip', $c->get("/carimbo/lote/$lote/zip"));
        $this->passo('atualizar', $c->ajax('POST', "/carimbo/nota/$nota/atualizar", array_merge($carimbo, ['nota' => 'NC', 'nota_obs' => 'Valor diverge do pedido'])));
        $this->passo('nota-carimbada-depois', $c->get("/carimbo/nota/$nota/carimbada"));
        $primeira = (int) $this->v('SELECT MIN(id) FROM carimbo_notas WHERE lote_id = ?', [$lote]);
        $this->passo('excluir', $c->ajax('POST', "/carimbo/nota/$primeira/excluir"));
        $this->passo('lista', $c->get('/carimbo'));
        $this->passo('lote-inexistente', $c->get('/carimbo/lote/999999'));
        $this->passo('lote-vazio-pdf', $c->get('/carimbo/lote/' . (int) ($this->passo('lote-vazio', $c->ajax('POST', '/carimbo/lote', []))->json()['id'] ?? 0) . '/pdf'));
    }

    private function permutas(): void
    {
        $base = $this->baseCom('SELECT MIN(id) FROM permutas');
        $id = $this->banco->valor($base, 'SELECT MIN(id) FROM permutas');
        $c = $this->c = $this->entrar($base, false);
        $this->passo('lista', $c->get('/permutas'));
        $this->passo('atualizar-invalida', $c->ajax('PATCH', "/permutas/$id", ['situacao' => '']));
        $this->passo('atualizar', $c->ajax('PATCH', "/permutas/$id", ['situacao' => 'Recebida', 'valor_atual' => '123456.78', 'observacoes' => 'Atualizada pela rede de regressao']));
        $this->passo('lista-depois', $c->get('/permutas', ['situacao' => 'Recebida']));
        // A rota fica fora do grupo `auth` (anterior ao upgrade; listada no PR).
        $anon = new Cliente($this->url, $this->reg->pastaTmp());
        $anon->get('/login');
        $this->passo('anonimo-lista', $anon->get('/permutas'));
        $this->passo('anonimo-atualizar', $anon->ajax('PATCH', "/permutas/$id", ['situacao' => 'Anonima']));
    }

    /**
     * Nenhuma base do dump tem alteracao de projeto nem permuta: o fluxo cria
     * uma alteracao (com custo e anexo) e o financeiro de um apartamento
     * vendido com permuta, numa reserva que ja tem cliente.
     */
    private function projetos(): void
    {
        $d = $this->dados;
        $sql = "SELECT Id, centro_custo, cod_cli FROM reservas WHERE cod_cli IS NOT NULL AND centro_custo IS NOT NULL ORDER BY Id DESC LIMIT 1";
        $base = $this->baseCom($sql);
        $reserva = $this->banco->linhas($base, $sql)[0];
        $c = $this->c = $this->entrar($base, false);
        $conta = $this->banco->valor($base, 'SELECT Cod FROM conta WHERE Cod IS NOT NULL ORDER BY Cod LIMIT 1');
        $prod = $this->banco->linhas($base, 'SELECT Id, und FROM prod ORDER BY Id LIMIT 1')[0] ?? ['Id' => null, 'und' => 'UN'];
        [$res, $ca, $cli] = [$reserva['Id'], $reserva['centro_custo'], $reserva['cod_cli']];

        $this->passo('alteracoes', $c->get("/projetos/alteracaoApto/$res"));
        $this->passo('nova-alteracao-tela', $c->get("/projetos/novaAlteracao/$res"));
        $r = $this->passo('nova-alteracao', $c->ajax('POST', '/projetos/storeAlteracao', [
            'servico' => 'SERVICO FICTICIO', 'descricao' => 'Troca de piso (teste)', 'Tipo' => 'Alteração', 'status' => 'A Executar',
            'solicitante' => 'cliente', 'obs' => 'Alteracao ficticia da rede', 'idProjeto' => $res, 'data' => '2026-08-27',
        ]));
        $alt = (int) ($r->json()['id_reserva'] ?? 0);
        $this->exigir($alt > 0, 'alteracao nao foi criada');
        $this->passo('editar-alteracao', $c->get("/projetos/editarAlteracao/$res/$alt"));
        $this->passo('novo-custo-tela', $c->get("/projetos/novoCusto/$res/$alt"));
        $this->passo('incluir-custo', $c->ajax('POST', '/projetos/incluirCusto', [
            'produto' => $prod['Id'], 'descricao' => 'PISO FICTICIO', 'data' => '2026-08-27', 'qtd' => '12', 'und' => $prod['und'], 'total' => '1450.90', 'custos_cub' => '0', 'idAlteracao' => $alt,
        ]));
        $custo = (int) $this->banco->valor($base, 'SELECT MAX(Id) FROM reservas_alteracao_custo WHERE id_reserva_alteracao = ?', [$alt]);
        $this->passo('custos', $c->get("/projetos/custo/$alt/$res"));
        if ($custo) {
            $this->passo('editar-custo', $c->get("/projetos/editarCusto/$res/$alt/$custo"));
        }
        $this->passo('status', $c->ajax('PATCH', "/projetos/atualizaStatus/$alt", ['status' => 'Andamento']));
        $this->passo('orcamento-pdf', $c->get("/projetos/orcamentoPdf/$alt"));
        $this->passo('anexos', $c->get("/projetos/orcamentoAnexo/$alt/$ca"));
        $this->passo('upload', $c->post('/projetos/upload', [
            'nomeArquivo' => 'Anexo ficticio', 'nomeAnexo' => 'anexo_teste', 'idAlteracao' => $alt, 'codCa' => $ca,
            'arquivo' => $this->arquivo('anexo.pdf', 'application/pdf'),
        ]));
        $this->passo('anexos-depois', $c->get("/projetos/orcamentoAnexo/$alt/$ca"));
        $this->passo('email', $c->ajax('POST', '/projetos/email', [
            'status' => 'Andamento', 'orcamento' => $alt, 'email' => 'cliente@exemplo.invalid', 'nome' => 'Cliente Ficticio',
        ]));

        $financeiro = [
            'id_reserva' => $res, 'nrNota' => '990401', 'fornecedor' => $cli, 'Conta' => $conta, 'Ca' => $ca, 'dtEmissao' => '2026-08-27',
            'vencimento' => ['2026-09-27', '2026-10-27'], 'valorDpl' => ['150000', '150000'], 'dpl' => ['990401/1', '990401/2'],
            'obsDpl' => ['', ''], 'Lanc' => ['CONTA', 'CONTA'], 'vlrTotalNf' => '350000', 'total_geral_cub' => '0', 'valor_do_cub' => '0',
            'valor_em_cub' => ['0', '0'], 'moeda_id' => '', 'valor_da_moeda' => '', 'valor_em_moeda' => ['0', '0'],
            'vlrPermuta' => '50000', 'permuta_tipo_bem' => 'Veiculo', 'permuta_descricao' => 'VEICULO FICTICIO', 'permuta_conta_saida' => $conta,
            'permuta_identificacao' => 'PLACA TST0000', 'permuta_cartorio' => '', 'permuta_endereco' => '', 'permuta_data_entrega' => '2026-09-01',
            'permuta_situacao' => '', 'permuta_observacoes' => 'Permuta ficticia', 'permuta_referencia' => 'Apto teste',
        ];
        $this->passo('financeiro-apto-sem-bem', $c->ajax('POST', '/projetos/gravaFinanceiroApto', array_merge($financeiro, ['permuta_tipo_bem' => ''])));
        $this->passo('financeiro-apto', $c->ajax('POST', '/projetos/gravaFinanceiroApto', $financeiro));
        $this->passo('financeiro-apto-duplicado', $c->ajax('POST', '/projetos/gravaFinanceiroApto', $financeiro));
        $this->passo('lista-financeiro', $c->get("/projetos/listaFinanceiro/$cli"));
    }

    private function cadastros(): void
    {
        $d = $this->dados;
        $c = $this->c;
        $this->passo('produto-tela', $c->get('/prod/novo'));
        $produto = ['grupo' => $d['grupo'], 'SubGrupo' => $d['subgrupo'], 'descricao' => 'PRODUTO FICTICIO SINCRONIZADO', 'und' => $d['und3'], 'tipo' => 'Consumo', 'mov_estoque' => 'S'];
        $this->passo('produto-validar', $c->ajax('POST', '/prod/validar-bases', $produto));
        $this->passo('produto-invalido', $c->ajax('POST', '/prod/store', ['descricao' => '']));
        $this->passo('produto', $c->ajax('POST', '/prod/store', $produto));
        $this->passo('produto-duplicado', $c->ajax('POST', '/prod/store', $produto));
        $this->passo('produto-lista', $c->get('/prod', ['page' => 1]));

        $conta = ['Conta' => 'CONTA FICTICIA SINCRONIZADA', 'Debito' => '-1', 'Credito' => '0', 'adiantamento' => 'N'];
        $this->passo('conta-validar', $c->ajax('POST', '/conta/validar-bases', $conta));
        $this->passo('conta-invalida', $c->ajax('POST', '/conta/store', ['Conta' => '']));
        $this->passo('conta', $c->ajax('POST', '/conta/store', $conta));
        $this->passo('conta-duplicada', $c->ajax('POST', '/conta/store', $conta));

        $this->passo('auditoria-checar-produtos', $c->ajax('GET', '/auditoria-sincronizacao/checar', ['tipo' => 'produtos']));
        $this->passo('auditoria-checar-contas', $c->ajax('GET', '/auditoria-sincronizacao/checar', ['tipo' => 'contas']));

        $this->passo('moeda-invalida', $c->ajax('POST', '/moeda/store', ['moeda' => '']));
        $this->passo('moeda', $c->ajax('POST', '/moeda/store', ['moeda' => 'MOEDA FICTICIA', 'simbolo' => 'MF$']));
        $moeda = $this->v("SELECT MAX(id) FROM moedas WHERE moeda = 'MOEDA FICTICIA'");
        if ($moeda) {
            $this->passo('ptax', $c->ajax('POST', '/moeda/storePtax', ['moeda_id' => $moeda, 'data' => '2026-08-27', 'valor' => '5,4321']));
            $this->passo('ptax-busca', $c->ajax('POST', '/moeda/buscaPtax', ['moeda_id' => $moeda, 'data' => '2026-08-27']));
        }

        $this->passo('cliente', $c->ajax('POST', '/clientes/store', [
            'Razao' => 'CLIENTE FICTICIO DE TESTE', 'Nome' => 'CLIENTE FICTICIO', 'Cnpj' => '529.982.247-25', 'Ender' => 'RUA DO TESTE, 1',
            'Bairro' => 'CENTRO', 'Mun' => 'CIDADE TESTE', 'Uf' => 'SC', 'Cep' => '88000-000', 'Fone' => '(48) 0000-0000',
            'Email' => 'cliente@exemplo.invalid', 'Cli' => '-1', 'Forn' => '0',
        ]));
        $this->passo('cliente-verifica-na-base', $c->ajax('POST', '/cliente/verificaNaBase', ['cnpj' => '529.982.247-25']));
        $this->passo('banco', $c->ajax('POST', '/banco/store', ['Banco' => 'BANCO FICTICIO', 'Cod' => '9901', 'ConsSaldo' => 'S', 'MonitoraAplicacao' => 'N', 'cod_ca' => $d['ca'], 'tipoConta' => 'Conta Corrente']));
        $this->passo('ca', $c->ajax('POST', '/ca/store', ['Cod' => '9901', 'Ca' => 'CENTRO DE CUSTO FICTICIO', 'tipo_ca' => 'D']));
        $this->passo('serie', $c->ajax('POST', '/serie/store', ['Cod' => '99', 'Serie' => 'SERIE FICTICIA', 'NumNf' => '0']));
        $this->passo('tipo-pagamento', $c->ajax('POST', '/tipo_pagamento/store', ['descricao' => 'TIPO FICTICIO', 'tipo' => 'Duplicata', 'banco_id' => $d['banco']]));
        $cliente = $this->v("SELECT Cod FROM cli WHERE Razao = 'CLIENTE FICTICIO DE TESTE' ORDER BY N DESC LIMIT 1");
        if ($cliente) {
            $this->passo('cliente-complemento', $c->ajax('POST', '/clientes/complemento/store', [
                'cod_cli' => $cliente, 'nome' => 'CONJUGE FICTICIO', 'cpf' => '111.444.777-35', 'ci' => '0000000', 'cnh' => '',
                'data_nascimento' => '1990-01-01', 'estado_civil' => 'Casado', 'naturalidade' => 'CIDADE TESTE', 'profissao' => 'Engenheiro',
            ]));
            $this->passo('cliente-complemento-lista', $c->get("/clientes/complemento/$cliente"));
        }
    }

    private function bot(): void
    {
        $anon = new Cliente($this->url, $this->reg->pastaTmp());
        $update = ['update_id' => 1, 'message' => ['message_id' => 1, 'date' => 1787828400, 'chat' => ['id' => 990001, 'type' => 'private'], 'from' => ['id' => 990001, 'is_bot' => false, 'first_name' => 'Teste'], 'text' => '/start']];
        $this->passo('webhook-sem-segredo', $anon->bruto('POST', '/api/telegram/compras', json_encode($update), ['Content-Type: application/json']));
        $this->passo('webhook-segredo-errado', $this->webhook($anon, 'errado', $update));
        $this->passo('webhook-start', $this->webhook($anon, 'segredo-de-teste', $update));
        $update['message']['text'] = 'preciso de 10 sacos de cimento';
        $this->passo('webhook-texto-usuario-desconhecido', $this->webhook($anon, 'segredo-de-teste', $update));
        $this->passo('webhook-corpo-invalido', $this->webhook($anon, 'segredo-de-teste', null));
        $c = $this->c;
        $this->passo('acessos', $c->get('/bot-compras'));
    }

    /**
     * Edicao e exclusao do que o fluxo `cadastros` criou, a auditoria de
     * sincronizacao recriando o que foi excluido numa base, e os cadastros
     * simples que ele nao cria (CUB, modelo, servico, menu, requisicao).
     * So exclui registros criados pela propria rede.
     */
    private function cadastrosEdicao(): void
    {
        $d = $this->dados;
        $c = $this->c;

        $prod = $this->v("SELECT MAX(Id) FROM prod WHERE descricao = 'PRODUTO FICTICIO SINCRONIZADO'");
        $this->exigir($prod !== null, 'produto do fluxo cadastros nao existe');
        $produto = ['grupo' => $d['grupo'], 'SubGrupo' => $d['subgrupo'], 'descricao' => 'PRODUTO FICTICIO EDITADO', 'und' => $d['und3'], 'tipo' => 'Consumo', 'mov_estoque' => 'N',
            'und_conv' => [$d['und']], 'conversao' => ['2.5'], 'operador' => ['*']];
        $this->passo('produto-editar-invalido', $c->ajax('PATCH', "/prod/edit/$prod", ['descricao' => '']));
        $this->passo('produto-editar-conversao-invalida', $c->ajax('PATCH', "/prod/edit/$prod", array_merge($produto, ['conversao' => ['0']])));
        $this->passo('produto-editar', $c->ajax('PATCH', "/prod/edit/$prod", $produto));
        $this->passo('produto-editar-inexistente', $c->ajax('PATCH', '/prod/edit/999999', $produto));
        // Sem conversao antes de excluir: a exclusao nao apaga as conversoes, e a auditoria recusa gerar com conversao orfa.
        $this->passo('produto-editar-sem-conversao', $c->ajax('PATCH', "/prod/edit/$prod", array_merge($produto, ['und_conv' => [''], 'conversao' => [''], 'operador' => ['']])));
        $this->passo('produto-excluir', $c->ajax('DELETE', "/prod/destroy/$prod"));
        $this->passo('auditoria-previa-produtos', $c->ajax('GET', '/auditoria-sincronizacao/lote/previa', ['tipo' => 'produtos']));
        $this->passo('auditoria-gerar-produto-tipo-invalido', $c->ajax('POST', '/auditoria-sincronizacao/gerar', ['tipo' => 'outro', 'codigo' => $prod, 'base' => self::BASE]));
        $this->passo('auditoria-gerar-produto', $c->ajax('POST', '/auditoria-sincronizacao/gerar', ['tipo' => 'produtos', 'codigo' => $prod, 'base' => self::BASE]));
        $this->passo('auditoria-gerar-produto-de-novo', $c->ajax('POST', '/auditoria-sincronizacao/gerar', ['tipo' => 'produtos', 'codigo' => $prod, 'base' => self::BASE]));
        $this->passo('auditoria-detalhe-produto', $c->ajax('GET', '/auditoria-sincronizacao/detalhe', ['tipo' => 'produtos', 'codigo' => $prod]));

        $conta = $this->banco->linhas(self::BASE, "SELECT N, Cod FROM conta WHERE Conta = 'CONTA FICTICIA SINCRONIZADA' ORDER BY N DESC LIMIT 1")[0] ?? null;
        if ($conta) {
            $editada = ['Cod' => $conta['Cod'], 'Conta' => 'Conta ficticia editada', 'Debito' => '-1', 'Credito' => '-1', 'adiantamento' => 'S'];
            $this->passo('conta-editar-invalida', $c->ajax('PATCH', "/conta/edit/{$conta['N']}", array_merge($editada, ['Debito' => '5'])));
            $this->passo('conta-editar', $c->ajax('PATCH', "/conta/edit/{$conta['N']}", $editada));
            $this->passo('conta-excluir', $c->ajax('POST', '/conta/destroy', ['id' => $conta['Cod']]));
            $this->passo('auditoria-previa-contas', $c->ajax('GET', '/auditoria-sincronizacao/lote/previa', ['tipo' => 'contas']));
            $this->passo('auditoria-gerar-lote-contas', $c->ajax('POST', '/auditoria-sincronizacao/lote/gerar', [
                'tipo' => 'contas', 'itens' => [['codigo' => $conta['Cod'], 'base' => self::BASE]],
            ]));
            $this->passo('auditoria-gerar-lote-vazio', $c->ajax('POST', '/auditoria-sincronizacao/lote/gerar', ['tipo' => 'contas']));
        }

        $moeda = $this->v("SELECT MAX(id) FROM moedas WHERE moeda = 'MOEDA FICTICIA'");
        if ($moeda) {
            $ptax = $this->v('SELECT MAX(id) FROM moeda_ptax WHERE moeda_id = ?', [$moeda]);
            $this->passo('moeda-editar', $c->ajax('PATCH', "/moeda/edit/$moeda", ['moeda' => 'Moeda ficticia editada', 'simbolo' => 'mf']));
            $this->passo('moeda-excluir-com-ptax', $c->ajax('DELETE', "/moeda/destroy/$moeda"));
            $this->passo('ptax-excluir', $c->ajax('POST', '/moeda/destroyPtax', ['id' => $ptax]));
            $this->passo('moeda-excluir', $c->ajax('DELETE', "/moeda/destroy/$moeda"));
        }

        $cliente = $this->v("SELECT MAX(N) FROM cli WHERE Razao = 'CLIENTE FICTICIO DE TESTE'");
        if ($cliente) {
            $this->passo('cliente-editar', $c->ajax('PATCH', "/clientes/edit/$cliente", [
                'Razao' => 'Cliente ficticio editado', 'Ender' => 'Rua do teste, 2', 'Bairro' => 'Centro', 'Mun' => 'Cidade teste', 'Uf' => 'sc',
                'Cep' => '88000-001', 'Cnpj' => '529.982.247-25', 'Fone' => '(48) 0000-0001', 'Email' => 'Cliente.Editado@Exemplo.invalid',
                'Cont' => 'contato ficticio', 'preferencia' => 'email', 'profissao_empresa' => 'engenheiro', 'tipo_cli' => 'pf',
            ]));
            $complemento = $this->v("SELECT MAX(id) FROM cli_complemento WHERE nome = 'CONJUGE FICTICIO'");
            if ($complemento) {
                $this->passo('cliente-complemento-editar', $c->ajax('PATCH', "/clientes/complemento/edit/$complemento", [
                    'nome' => 'Conjuge ficticio editado', 'data_nascimento' => '1991-02-03', 'naturalidade' => 'Cidade teste', 'profissao' => 'Arquiteta',
                    'cpf' => '111.444.777-35', 'ci' => '0000001', 'cnh' => '', 'estado_civil' => 'Casado',
                ]));
                $this->passo('cliente-complemento-excluir', $c->ajax('POST', '/clientes/complemento/destroy', ['id' => $complemento]));
            }
            $this->passo('cliente-excluir', $c->ajax('POST', '/clientes/destroy', ['id' => $cliente]));
        }

        $banco = $this->v("SELECT MAX(N) FROM bancos WHERE Banco = 'BANCO FICTICIO'");
        if ($banco) {
            $this->passo('banco-editar', $c->ajax('PATCH', "/banco/edit/$banco", ['Banco' => 'Banco ficticio editado', 'Cod' => '9901', 'ConsSaldo' => 'N', 'MonitoraAplicacao' => 'S', 'cod_ca' => $d['ca'], 'tipoConta' => 'Aplicacao']));
            $this->passo('banco-excluir', $c->ajax('POST', '/banco/destroy', ['id' => $banco]));
        }
        $ca = $this->v("SELECT MAX(N) FROM ca WHERE Ca = 'CENTRO DE CUSTO FICTICIO'");
        if ($ca) {
            $this->passo('ca-editar-invalido', $c->ajax('PATCH', "/ca/edit/$ca", ['Cod' => '9901', 'Ca' => 'X', 'tipo_ca' => 'Z']));
            $this->passo('ca-editar', $c->ajax('PATCH', "/ca/edit/$ca", [
                'Cod' => '9901', 'Ca' => 'Centro de custo ficticio editado', 'tipo_ca' => 'D', 'Cep' => '88000-000', 'Uf' => 'SC', 'Mun' => 'Cidade teste',
                'Ender' => 'Rua da obra, 10', 'Bairro' => 'Centro', 'nome_obra' => 'Obra ficticia', 'incorporacao' => 'N', 'prev_conclusao' => '2027-12-31',
            ]));
            $this->passo('ca-excluir', $c->ajax('POST', '/ca/destroy', ['id' => $ca]));
        }
        $this->passo('serie-editar', $c->ajax('PATCH', '/serie/edit/99', ['Cod' => '99', 'Serie' => 'Serie ficticia editada', 'NumNf' => '5']));
        $this->passo('serie-excluir', $c->ajax('POST', '/serie/destroy', ['id' => '99']));
        $tipo = $this->v("SELECT MAX(id) FROM tipo_pagamento WHERE descricao = 'TIPO FICTICIO'");
        if ($tipo) {
            $this->passo('tipo-pagamento-editar', $c->ajax('PATCH', "/tipo_pagamento/edit/$tipo", ['descricao' => 'Tipo ficticio editado', 'tipo' => 'Boleto', 'banco_id' => $d['banco']]));
            $this->passo('tipo-pagamento-excluir', $c->ajax('POST', '/tipo_pagamento/destroy', ['id' => $tipo]));
        }

        // CUB de uma competencia que nao existe no dump (2099), excluido no fim
        $this->passo('cub-invalido', $c->ajax('POST', '/cub/store', ['ano' => '', 'mes' => '13', 'valor_cub' => '']));
        $this->passo('cub', $c->ajax('POST', '/cub/store', ['ano' => '2099', 'mes' => '12', 'valor_cub' => '2.345,67']));
        $this->passo('cub-duplicado', $c->ajax('POST', '/cub/store', ['ano' => '2099', 'mes' => '12', 'valor_cub' => '1,00']));
        $cub = $this->v('SELECT MAX(Id) FROM cub WHERE ano = 2099 AND mes = 12');
        if ($cub) {
            $this->passo('cub-editar', $c->ajax('PATCH', "/cub/edit/$cub", ['ano' => '2099', 'mes' => '11', 'valor_cub' => '2.400,10']));
            $this->passo('cub-excluir', $c->ajax('POST', '/cub/destroy', ['id' => $cub]));
        }

        $modelo = ['descricao' => 'Modelo ficticio da rede', 'tamanho' => 'A4', 'tipo' => 'Contrato', 'modelo' => '<p>Contrato ficticio de teste</p>', 'margin_top' => '15', 'ordem' => '99'];
        $this->passo('modelo-invalido', $c->ajax('POST', '/modelo/store', ['descricao' => '']));
        $this->passo('modelo', $c->ajax('POST', '/modelo/store', $modelo));
        $idModelo = $this->v("SELECT MAX(id) FROM documento_modelo WHERE descricao = 'MODELO FICTICIO DA REDE'");
        if ($idModelo) {
            $this->passo('modelo-editar', $c->ajax('PATCH', "/modelo/edit/$idModelo", array_merge($modelo, ['descricao' => 'Modelo ficticio editado', 'informa_filial' => '1'])));
            $this->passo('modelo-excluir', $c->ajax('DELETE', "/modelo/destroy/$idModelo"));
        }

        $this->passo('servico', $c->ajax('POST', '/servico/store', ['servico' => 'Servico ficticio da rede']));
        $this->passo('servico-duplicado', $c->ajax('POST', '/servico/store', ['servico' => 'SERVICO FICTICIO DA REDE']));
        $servico = $this->v("SELECT MAX(Id) FROM reservas_alteracao_servico WHERE servico = 'SERVICO FICTICIO DA REDE'");
        if ($servico) {
            $this->passo('servico-editar', $c->ajax('PATCH', "/servico/edit/$servico", ['servico' => 'Servico ficticio editado']));
            $this->passo('servico-excluir', $c->ajax('DELETE', "/servico/destroy/$servico"));
        }

        // Menu (banco de acesso). A exclusao aponta para um metodo que nao existe (bug anterior).
        $menu = ['descricao' => 'Menu ficticio da rede', 'ordem' => '999', 'tipo' => 'Link', 'rota' => 'home', 'icone' => 'fa fa-circle'];
        $this->passo('menu-invalido', $c->ajax('POST', '/menu/store', ['descricao' => '']));
        $this->passo('menu', $c->ajax('POST', '/menu/store', $menu));
        $idMenu = $this->banco->valor('schmitt_acesso', "SELECT MAX(id) FROM menu WHERE descricao = 'Menu ficticio da rede'");
        if ($idMenu) {
            $this->passo('menu-editar', $c->ajax('PATCH', "/menu/edit/$idMenu", array_merge($menu, ['descricao' => 'Menu ficticio editado', 'ordem' => '998'])));
            $this->passo('menu-excluir', $c->ajax('DELETE', "/menu/destroy/$idMenu"));
        }

        // Requisicao de material: o valor vem da ultima nota do produto
        $material = $this->v('SELECT id_prod FROM nfc_itens WHERE id_prod IS NOT NULL ORDER BY Id DESC LIMIT 1');
        $this->passo('requisicao', $c->ajax('POST', '/requisicao/store', [
            'material' => $material, 'data' => '2026-08-27', 'qtd' => '3', 'despesa' => $d['conta'], 'destino' => $d['obra'], 'origem' => $d['ca'],
        ]));
        $requisicao = $this->v("SELECT MAX(Id) FROM requis WHERE DATA = '2026-08-27' AND Cod_Prod = ?", [$material]);
        if ($requisicao) {
            $this->passo('requisicao-excluir', $c->ajax('DELETE', "/requisicao/destroy/$requisicao"));
        }
    }

    /** Previsao financeira: parcelas mensais a partir de 31/01 (fim de mes no Carbon), edicao e exclusao. */
    private function previsao(): void
    {
        $d = $this->dados;
        $c = $this->c;
        $this->passo('nova', $c->ajax('POST', '/previsao/store', [
            'parcelas' => '3', 'Tipo' => 'DÉBITO', 'CodCa' => $d['ca'], 'CodConta' => $d['conta'], 'ValorVenc' => '1.234,56',
            'DataVencBaixa' => '2026-01-31', 'Obs' => 'Previsao ficticia da rede',
        ]));
        $ns = array_column($this->banco->linhas(self::BASE, "SELECT N FROM fluxo WHERE Obs = 'Previsao ficticia da rede' ORDER BY N"), 'N');
        $this->exigir(count($ns) === 3, 'previsao nao gravou 3 parcelas');
        $this->passo('editar', $c->ajax('PATCH', "/previsao/edit/{$ns[0]}", [
            'Tipo' => 'CRÉDITO', 'CodCa' => $d['ca'], 'CodConta' => $d['conta'], 'ValorVenc' => '999,99', 'DataVencBaixa' => '2026-02-15', 'Obs' => 'Previsao ficticia editada',
        ]));
        $this->passo('excluir', $c->ajax('POST', '/previsao/destroy', ['id' => $ns[1]]));
        $this->passo('excluir-varios', $c->ajax('POST', '/previsao/destroyVario', ['N' => [$ns[2], 'x']]));
    }

    /** Financeiro em lote: baixa e conciliacao de varios, fatura, cheque, exclusoes. */
    private function financeiroLote(): void
    {
        $d = $this->dados;
        $c = $this->c;
        $this->passo('busca-despesa-debito', $c->ajax('POST', '/financeiro/buscaDespesa', ['Tipo' => 'DÉBITO']));
        $this->passo('busca-despesa-credito', $c->ajax('POST', '/financeiro/buscaDespesa', ['Tipo' => 'CRÉDITO']));
        $this->passo('numero-nota', $c->ajax('POST', '/financeiro/geraNrNotaFin', ['CodSerie' => $d['serie']]));
        $lanc = [
            'Tipo' => 'DÉBITO', 'NF' => '990311', 'CodSerie' => $d['serie'], 'Boleto' => 'Não', 'Imprimir' => 'Sim', 'Lanc' => '1', 'Doc' => 'DOC-LOTE',
            'Fornecedor' => $d['fornecedor'], 'CodCa' => $d['ca'], 'Desp' => $d['conta'], 'DataCom' => '2026-08-27', 'Obs' => 'Lote ficticio da rede',
            'Condicao' => 'aPrazo', 'emissao_vencimento' => 'N',
            'Dpl' => ['990311/1', '990311/2', '990311/3', '990311/4', '990311/5'],
            'Valor' => ['10.00', '20.00', '30.00', '40.00', '50.00'],
            'DataVenc' => ['2026-09-01', '2026-09-02', '2026-09-03', '2026-09-04', '2026-09-05'],
        ];
        $this->passo('novo-lote', $c->ajax('POST', '/financeiro/fluxoNovo', $lanc));
        $this->passo('novo-credito-cheque', $c->ajax('POST', '/financeiro/fluxoNovo', array_merge($lanc, [
            'Tipo' => 'CRÉDITO', 'NF' => '990312', 'Dpl' => ['990312/1'], 'Valor' => ['1000.00'], 'DataVenc' => ['2026-09-10'], 'Obs' => 'Credito ficticio pago em cheque',
        ])));
        $ps = array_column($this->banco->linhas(self::BASE, "SELECT N FROM fluxo WHERE NF = '990311' ORDER BY N"), 'N');
        $this->exigir(count($ps) === 5, 'lote nao gravou 5 parcelas');
        $this->passo('baixa-varios', $c->ajax('POST', '/financeiro/baixaVarios', ['N' => [$ps[0], $ps[1], 'todos'], 'mbvDatBaixa' => '2026-08-27', 'mbvCodBancoMov' => $d['banco'], 'DataConc' => '']));
        $this->passo('conciliar-varios', $c->ajax('POST', '/financeiro/conciliarVarios', ['id' => [$ps[0], $ps[1]], 'DataConc' => '2026-08-28']));
        $this->passo('gerar-fatura', $c->ajax('POST', '/financeiro/geraFatura', ['N' => [$ps[2], $ps[3]]]));
        $this->passo('excluir-varios', $c->ajax('POST', '/financeiro/destroyVario', ['N' => [$ps[4]]]));

        $cheque = $this->v("SELECT N FROM fluxo WHERE NF = '990312' ORDER BY N LIMIT 1");
        if ($cheque) {
            $this->passo('baixa-com-cheque', $c->ajax('POST', '/financeiro/baixaComCheque', [
                'Tipo' => 'CRÉDITO', 'N' => $cheque, 'Dpl' => ['CH-990312-1', 'CH-990312-2'], 'Valor' => ['400', '600'], 'ValorVenc' => ['400', '600'],
                'DataCom' => '2026-08-27', 'DataVenc' => '2026-09-10', 'VenctoCh' => ['2026-09-10', '2026-10-10'], 'DataVencBaixa' => '2026-09-10',
                'DataPagto' => '2026-08-27', 'ValorPagto' => ['400', '600'], 'CodBancoMov' => $d['banco'], 'CodBancoCh' => $d['banco'], 'DataConc' => '',
                'Cedente' => ['CEDENTE FICTICIO', 'CEDENTE FICTICIO'], 'CPFCedente' => ['111.444.777-35', '111.444.777-35'],
            ]));
        }
        $this->passo('consulta-cheques', $c->ajax('POST', '/financeiro/consultaChp', ['CodBancoMov' => $d['banco'], 'Cedente' => 'CEDENTE FICTICIO']));
        $transferencia = $this->v("SELECT MIN(N) FROM fluxo WHERE Doc = 'TRF-TESTE'");
        if ($transferencia) {
            $this->passo('excluir-transferencia', $c->ajax('POST', '/financeiro/destroyTransf', ['id' => $transferencia]));
        }
        $this->passo('recebimentos', $c->ajax('POST', '/financeiro/listaRecebimentoDados', ['ca' => $d['ca'], 'ano' => '2026', 'mes' => '09']));
        $this->passo('tela-depois', $c->get('/financeiro', ['TipoDataF' => 'DataVenc', 'dtI' => '2026-08-01', 'dtF' => '2026-10-31']));
    }

    /** Nota de compra editada e devolvida (nota de devolucao, compensacao) e as consultas de produto da tela. */
    private function nfcDevolucao(): void
    {
        $d = $this->dados;
        $c = $this->c;
        $nota = [
            'fornecedor' => $d['fornecedor'], 'dtEmissao' => '2026-08-21', 'dtChegada' => '2026-08-27', 'nrNota' => '990011', 'nr_serie' => '1',
            'Ca' => $d['ca'], 'Conta' => $d['conta'], 'vlrDespesas' => '0', 'vlrDesconto' => '0', 'vlrTotalNf' => '425',
            'Produto' => [$d['prod']], 'und' => [$d['und']], 'UndNota' => [$d['und']], 'qtd' => ['500'], 'qtdXml' => ['500'], 'conversor' => [''],
            'vl_unt' => ['0.85'], 'total' => ['425'], 'vencimento' => ['2026-09-21'], 'valorDpl' => ['425'], 'dpl' => ['990011/1'], 'obsDpl' => [''],
        ];
        $this->passo('salvar', $c->ajax('POST', '/nfc/store', $nota));
        $nfc = $this->v("SELECT MAX(Id) FROM nfc WHERE nr_nota = '990011'");
        $this->exigir($nfc !== null, 'nota nao foi gravada');
        $this->passo('editar', $c->ajax('PATCH', "/nfc/edit/$nfc", array_merge($nota, ['vlrDespesas' => '15', 'vlrTotalNf' => '440', 'valorDpl' => ['440']])));
        $this->passo('editar-tela', $c->get("/nfc/editar/$nfc"));
        $item = $this->v('SELECT MIN(Id) FROM nfc_itens WHERE id_nfc = ?', [$nfc]);
        $this->passo('localizar-para-devolucao', $c->ajax('POST', '/nfc/localizaNfDevolucao', ['dtI' => '2026-08-01', 'dtF' => '2026-08-31', 'Nota' => '990011', 'fornecedor' => $d['fornecedor']]));
        $this->passo('devolucao', $c->ajax('POST', '/nfc/devolucaoStore', [
            'nf_id' => [$nfc], 'Data_devolucao' => '2026-08-27', 'Nota_devolucao' => '990012', 'somaValor' => '85',
            'qtdDev' => ['100'], 'nfi_id' => [$item], 'vlrDev' => ['85'],
        ]));
        $this->passo('devolucoes-abertas', $c->ajax('POST', '/nfc/veririfcaNfDevolucao', ['Nota' => '990012']));
        $devolucao = $this->v("SELECT MAX(Id) FROM nfc WHERE nr_nota = '990012'");
        if ($devolucao) {
            $this->passo('compensar-devolucao', $c->ajax('POST', '/nfc/baixarDevolucao', ['nf_id' => $devolucao]));
            $this->passo('devolucoes-abertas-depois', $c->ajax('POST', '/nfc/veririfcaNfDevolucao', ['Nota' => '990012']));
        }
        $this->passo('consulta-produto', $c->ajax('POST', '/nfc/ConsultaProduto', ['ProdutoId' => $d['prod']]));
        $this->passo('consulta-unidades', $c->ajax('POST', '/nfc/consultaUndModal', ['ProdutoId' => $d['prod']]));
        $this->passo('consulta-produto-modal', $c->ajax('POST', '/nfc/consultaProdutoModal', ['produto' => 'CIMENTO']));
        $this->passo('conversao-produto', $c->ajax('POST', '/nfc/conversaoPrdNf', ['id_prod' => $d['prod'], 'und' => 'CX', 'fator' => '12', 'operador' => '*']));
        $this->passo('consulta-unidades-depois', $c->ajax('POST', '/nfc/consultaUndModal', ['ProdutoId' => $d['prod']]));
    }

    /**
     * Continua sobre a alteracao e o financeiro que o fluxo `projetos` criou:
     * edicao, markup e impostos, custos, copia, financeiro da alteracao,
     * "refazer financeiro" (que cria a tabela de auditoria pelo Schema do
     * framework), e uma reserva nova com anexo, excluida no fim.
     */
    private function projetosEdicao(): void
    {
        $sql = "SELECT Id, centro_custo, cod_cli, no_apto FROM reservas WHERE cod_cli IS NOT NULL AND centro_custo IS NOT NULL ORDER BY Id DESC LIMIT 1";
        $base = $this->baseCom($sql);
        $reserva = $this->banco->linhas($base, $sql)[0];
        [$res, $ca, $cli] = [$reserva['Id'], $reserva['centro_custo'], $reserva['cod_cli']];
        $c = $this->c = $this->entrar($base, false);
        $alt = (int) $this->banco->valor($base, 'SELECT MAX(Id) FROM reservas_alteracao_projeto WHERE id_reserva = ?', [$res]);
        $this->exigir($alt > 0, 'a alteracao do fluxo projetos nao existe');
        $custo = (int) $this->banco->valor($base, 'SELECT MAX(Id) FROM reservas_alteracao_custo WHERE id_reserva_alteracao = ?', [$alt]);
        $conta = $this->banco->valor($base, 'SELECT Cod FROM conta WHERE Cod IS NOT NULL ORDER BY Cod LIMIT 1');
        $prod = $this->banco->linhas($base, 'SELECT Id, und FROM prod ORDER BY Id LIMIT 1')[0] ?? ['Id' => null, 'und' => 'UN'];

        $this->passo('editar-alteracao', $c->ajax('PATCH', "/projetos/editAlteracao1/$alt", [
            'servico' => 'SERVICO FICTICIO', 'Tipo' => 'Alteração', 'descricao' => 'Troca de piso e rodape (teste)', 'obs' => 'Alteracao ficticia editada',
            'solicitante' => 'cliente', 'status' => 'Orçamento', 'data' => '2026-08-27', 'validadeProposta' => '2026-09-30',
        ]));
        $this->passo('bdi', $c->ajax('PATCH', "/projetos/atualizaBDI/$alt", ['markup' => '25']));
        $this->passo('imposto', $c->ajax('PATCH', "/projetos/atualizaImposto/$alt", ['imposto' => '8.5', 'markup' => '25']));
        $this->passo('cobra-cliente', $c->ajax('PATCH', "/projetos/atualizaCobraCli/$alt", ['markup' => '25', 'gera_fatura' => 'S', 'imposto' => '8.5']));
        $this->passo('gera-financeiro', $c->ajax('PATCH', "/projetos/atualizaGeraFinanceiro/$alt", ['geraFinanceiro' => 'S']));
        if ($custo) {
            $this->passo('alterar-custo', $c->ajax('PATCH', "/projetos/alteraCusto/$custo", [
                'produto' => $prod['Id'], 'qtd' => '15', 'und' => $prod['und'], 'total' => '1800.75', 'custos_cub' => '0', 'data' => '2026-08-27', 'descricao' => 'PISO FICTICIO (15 M2)',
            ]));
        }
        $this->passo('copiar-custo', $c->ajax('POST', '/projetos/copiarCusto', ['nrAlteracao' => $alt, 'idAlteracao' => $alt]));
        $this->passo('copiar', $c->ajax('POST', '/projetos/copiar', ['nrAlteracao' => $alt, 'idProjeto' => $res]));
        $copia = (int) $this->banco->valor($base, 'SELECT MAX(Id) FROM reservas_alteracao_projeto WHERE id_reserva = ?', [$res]);
        $this->passo('cards', $c->ajax('POST', '/projetos/atualizaCard', []));
        $this->passo('custos-depois', $c->get("/projetos/custo/$alt/$res"));
        $this->passo('financeiro-alteracao', $c->ajax('POST', '/projetos/gravaFinanceiroAlteracao', [
            'fornecedor' => $cli, 'dtEmissao' => '2026-08-27', 'nrNota' => '990402', 'Ca' => $ca, 'Conta' => $conta, 'Status' => 'Financeiro',
            'vencimento' => ['2026-09-15', '2026-10-15'], 'obsDpl' => ['', 'segunda parcela'], 'valorDpl' => ['1000.50', '1000.50'], 'dpl' => ['990402/1', '990402/2'],
        ]));
        $this->passo('diario', $c->ajax('POST', '/projetos/listaDiario', ['cc' => $ca, 'apto' => $reserva['no_apto']]));
        $status = ['Orçamento', 'Andamento', 'A Executar', 'Execução', 'Financeiro'];
        $this->passo('servicos-obra', $c->ajax('POST', '/projetos/servicosObra', ['origem' => '', 'empreendimento' => $ca, 'servico' => '', 'unidade' => '', 'status' => $status]));
        $this->passo('servicos-obra-pdf', $c->post('/projetos/listServicosObrasPdf', ['origem' => '', 'cc' => $ca, 'servico' => '', 'unidade' => '', 'status' => $status]));
        $moeda = $this->banco->valor($base, 'SELECT MIN(id) FROM moedas');
        $this->passo('valor-cub', $c->ajax('POST', '/projetos/buscaValorCub', ['ano' => '2026', 'mes' => '08', 'moeda_id' => '']));
        $this->passo('valor-moeda', $c->ajax('POST', '/projetos/buscaValorMoeda', ['ano' => '2026', 'mes' => '08', 'moeda_id' => $moeda]));
        $this->passo('grupo', $c->ajax('POST', '/projetos/gravaGrupo', ['dados' => [['id' => $res, 'grupo_id' => '1']]]));

        $this->passo('refazer-reserva-nao-vendida', $c->ajax('POST', '/projetos/refazerFinanceiro/analisar', ['id' => $res]));

        // Reserva nova: vendida, com financeiro e permuta, "refazer financeiro"
        // (que cria a tabela de auditoria pelo Schema do framework), anexo, e
        // excluida no fim
        $nova = [
            'Id' => '', 'centro_custo' => $ca, 'no_apto' => '9901', 'Desc_apto' => 'APTO FICTICIO DA REDE', 'no_vagas_garagem' => '1', 'vl_negociado' => '450000',
            'vlrPermuta' => '0', 'Vlr_comissao' => '0', 'cubs' => '0', 'dt_reserva' => '2026-08-27', 'Status' => 'Reservado', 'cod_cli' => $cli, 'nome_cli' => 'Cliente ficticio',
            'm2' => '70.5', 'm2_total' => '85.25', 'data_base' => '2026-08-01', 'moeda_id' => '', 'valor_cotacao' => '', 'valor_convertido' => '',
            'entrega_moeda_id' => '', 'entrega_data' => '', 'entrega_acrescimo' => '', 'nome_cliente' => 'Selecione', 'indicador' => '', 'usuario' => 'rede',
        ];
        $this->passo('reserva-nova', $c->ajax('POST', '/projetos/store', $nova));
        $idNova = (int) $this->banco->valor($base, "SELECT MAX(Id) FROM reservas WHERE Desc_apto = 'APTO FICTICIO DA REDE'");
        if ($idNova) {
            $this->passo('reserva-editar', $c->ajax('PATCH', "/projetos/edit/$idNova", array_merge($nova, ['Desc_apto' => 'APTO FICTICIO DA REDE', 'vl_negociado' => '455000', 'Status' => 'Vendido'])));
            $this->passo('reserva-financeiro', $c->ajax('POST', '/projetos/gravaFinanceiroApto', [
                'id_reserva' => $idNova, 'nrNota' => '990403', 'fornecedor' => $cli, 'Conta' => $conta, 'Ca' => $ca, 'dtEmissao' => '2026-08-27',
                'vencimento' => ['2026-09-27', '2026-10-27'], 'valorDpl' => ['200000', '205000'], 'dpl' => ['990403/1', '990403/2'],
                'obsDpl' => ['', ''], 'Lanc' => ['CONTA', 'CONTA'], 'vlrTotalNf' => '455000', 'total_geral_cub' => '0', 'valor_do_cub' => '0',
                'valor_em_cub' => ['0', '0'], 'moeda_id' => '', 'valor_da_moeda' => '', 'valor_em_moeda' => ['0', '0'],
                'vlrPermuta' => '50000', 'permuta_tipo_bem' => 'Imovel', 'permuta_descricao' => 'TERRENO FICTICIO', 'permuta_conta_saida' => $conta,
                'permuta_identificacao' => 'MATRICULA 0000', 'permuta_cartorio' => 'CARTORIO FICTICIO', 'permuta_endereco' => 'RUA FICTICIA, 1', 'permuta_data_entrega' => '2026-10-01',
                'permuta_situacao' => '', 'permuta_observacoes' => 'Permuta ficticia', 'permuta_referencia' => 'Apto 9901',
            ]));
            $this->passo('refazer-analisar', $c->ajax('POST', '/projetos/refazerFinanceiro/analisar', ['id' => $idNova]));
            $this->passo('refazer-sem-confirmar', $c->ajax('POST', '/projetos/refazerFinanceiro/confirmar', ['id' => $idNova, 'confirmacao' => 'sim']));
            $this->passo('refazer', $c->ajax('POST', '/projetos/refazerFinanceiro/confirmar', ['id' => $idNova, 'confirmacao' => 'refazer']));
            $this->passo('refazer-analisar-depois', $c->ajax('POST', '/projetos/refazerFinanceiro/analisar', ['id' => $idNova]));
            $this->passo('reserva-anexo-invalido', $c->ajax('POST', '/projetos/uploadReserva', ['reserva_id' => $idNova, 'nomeArquivo' => 'Contrato', 'arquivo' => $this->arquivo('nfe-ficticia.xml', 'text/xml')]));
            $this->passo('reserva-anexo', $c->ajax('POST', '/projetos/uploadReserva', ['reserva_id' => $idNova, 'nomeArquivo' => 'Contrato ficticio', 'arquivo' => $this->arquivo('anexo.pdf', 'application/pdf')]));
            $this->passo('reserva-anexos', $c->get("/projetos/projetoAnexo/$idNova"));
            $anexo = $this->banco->valor($base, 'SELECT MAX(Id) FROM reservas_anexos WHERE reserva_id = ?', [$idNova]);
            if ($anexo) {
                $this->passo('reserva-anexo-excluir', $c->ajax('POST', '/projetos/destroyAnexoReserva', ['id' => $anexo]));
            }
            $this->passo('reserva-excluir', $c->ajax('POST', '/projetos/destroy', ['id' => $idNova]));
        }
        $this->passo('reserva-com-movimento-excluir', $c->ajax('POST', '/projetos/destroy', ['id' => $res]));

        // Exclusoes na alteracao: anexo, custo e a copia
        $anexoAlt = (int) $this->banco->valor($base, 'SELECT MAX(Id) FROM reservas_alteracao_anexo WHERE id_reserva_alteracao = ?', [$alt]);
        if ($anexoAlt) {
            $this->passo('anexo-excluir', $c->ajax('DELETE', "/projetos/destroyAnexo/$anexoAlt", ['nomeAnexo' => 'anexo_teste', 'idAlteracao' => $alt, 'codCa' => $ca]));
        }
        if ($custo) {
            $this->passo('custo-excluir', $c->ajax('DELETE', "/projetos/custoDestroy/$custo", ['id_reserva_alteracao' => $alt, 'Id_reserva' => $res, 'id_reserva_alteracao_custo' => $custo]));
        }
        if ($copia && $copia !== $alt) {
            $this->passo('copia-excluir', $c->ajax('DELETE', "/projetos/destroyAlteraco/$copia", ['projeto' => $res]));
        }
        $this->passo('alteracoes-depois', $c->get("/projetos/alteracaoApto/$res"));
    }

    /**
     * Usuarios (banco de acesso): cadastro, ativacao, nivel, menus liberados e
     * celular do bot de um usuario novo; troca de senha do usuario sintetico
     * so-DMA (que nenhum fluxo usa depois), voltando a senha original no fim.
     *
     * O cadastro e a troca de senha vao pelo usuario so-DMA: o `throttle` do
     * app conta por usuario, somando todas as rotas limitadas, e com o relogio
     * parado a contagem do usuario principal nunca zera.
     */
    private function usuarios(): void
    {
        $c = $this->c;
        $email = $this->cred['REGRESSAO_EMAIL_DMA'];
        $senha = $this->cred['REGRESSAO_SENHA'];
        $u = new Cliente($this->url, $this->reg->pastaTmp());
        $this->passo('login-so-dma', $u->login($email, $senha, 'dma'));
        $u->get('/home');
        $acesso = 'schmitt_acesso';
        $bases = array_column($this->banco->linhas($acesso, 'SELECT id, base FROM bases'), 'id', 'base');
        $novo = ['name' => 'Usuario Ficticio da Rede', 'email' => 'Usuario.Ficticio@Exemplo.invalid', 'bases' => [$bases['schmitt'] ?? 0, $bases['dma'] ?? 0]];
        $this->passo('tela-novo', $u->get('/usuario/novo'));
        $this->passo('novo-sem-base', $u->post('/usuario/store', array_merge($novo, ['bases' => []])));
        $this->passo('novo-email-invalido', $u->post('/usuario/store', array_merge($novo, ['email' => 'nao-e-email'])));
        $this->passo('novo-base-inexistente', $u->post('/usuario/store', array_merge($novo, ['email' => 'base.invalida@exemplo.invalid', 'bases' => [999999]])));
        $this->passo('novo', $u->post('/usuario/store', $novo));
        $this->passo('tela-novo-depois', $u->get('/usuario/novo'));
        $this->passo('novo-duplicado', $u->post('/usuario/store', $novo));
        $id = $this->banco->valor($acesso, "SELECT id FROM users WHERE email = 'usuario.ficticio@exemplo.invalid'");
        $this->exigir($id !== null, 'usuario nao foi cadastrado');

        $this->passo('desativar', $c->ajax('POST', '/usuario/ativaUsuario', ['usuario_id' => $id, 'ativo' => 'N']));
        $this->passo('ativar', $c->ajax('POST', '/usuario/ativaUsuario', ['usuario_id' => $id, 'ativo' => 'S']));
        $this->passo('nivel', $c->ajax('POST', '/usuario/nivelUsuario', ['usuario_id' => $id, 'nivel' => '1']));
        $this->passo('editar-tela', $c->get("/usuario/edit/$id"));

        $menus = array_column($this->banco->linhas($acesso, "SELECT id FROM menu WHERE tipo <> 'Título' ORDER BY ordem, id LIMIT 3"), 'id');
        $this->passo('menus-consultar', $c->ajax('POST', '/menu/permissoes/consultar', ['usuario_id' => $id]));
        $this->passo('menus-salvar-invalido', $c->ajax('POST', '/menu/permissoes/salvar', ['usuario_id' => $id, 'menus' => [999999]]));
        $this->passo('menus-salvar', $c->ajax('POST', '/menu/permissoes/salvar', ['usuario_id' => $id, 'menus' => $menus]));
        $this->passo('menus-consultar-depois', $c->ajax('POST', '/menu/permissoes/consultar', ['usuario_id' => $id]));

        $this->passo('bot-celular-invalido', $c->ajax('POST', "/bot-compras/usuario/$id", ['telefone' => '123', 'avisos_compra' => '1']));
        $this->passo('bot-celular', $c->ajax('POST', "/bot-compras/usuario/$id", ['telefone' => '(54) 90000-0001', 'avisos_compra' => '1']));
        $this->passo('bot-inexistente', $c->ajax('POST', '/bot-compras/usuario/999999', ['telefone' => '(54) 90000-0002']));
        $this->passo('bot-acessos-depois', $c->get('/bot-compras'));

        // Troca de senha (usuario sintetico so-DMA)
        $nova = $senha . '-trocada';
        $this->passo('senha/trocar', $u->ajax('POST', '/usuario/updateSenha', ['novaSenha' => $nova]));
        $this->passo('senha/logout', $u->post('/logout'));
        $this->passo('senha/login-senha-antiga', $u->login($email, $senha, 'dma'));
        $this->passo('senha/login-senha-nova', $u->login($email, $nova, 'dma'));
        $u->get('/home'); // token CSRF da sessao nova
        $this->passo('senha/tela-inicial', $u->get('/alterar-senha-inicial'));
        $this->passo('senha/inicial-curta', $u->post('/alterar-senha-inicial', ['password' => 'curta', 'password_confirmation' => 'curta']));
        $this->passo('senha/inicial-nao-confere', $u->post('/alterar-senha-inicial', ['password' => $senha, 'password_confirmation' => $nova]));
        $this->passo('senha/inicial', $u->post('/alterar-senha-inicial', ['password' => $senha, 'password_confirmation' => $senha]));
        $this->passo('senha/home-depois', $u->get('/home'));
        $v = new Cliente($this->url, $this->reg->pastaTmp());
        $this->passo('senha/login-original-de-novo', $v->login($email, $senha, 'dma'));
    }

    // -----------------------------------------------------------------------
    // Apoio
    // -----------------------------------------------------------------------

    /** Valores reais do snapshot usados como chave estrangeira (escolhidos por consulta, nunca fixos). */
    private function dadosDeApoio(): array
    {
        $b = self::BASE;
        $v = fn(string $sql) => $this->banco->valor($b, $sql);
        $unidades = "SELECT UPPER(TRIM(u.und)) FROM schmitt.und_medida u
            JOIN dma.und_medida d ON UPPER(TRIM(d.und)) = UPPER(TRIM(u.und))
            JOIN dsz.und_medida z ON UPPER(TRIM(z.und)) = UPPER(TRIM(u.und))";
        $grupo = $this->banco->linhas($b, 'SELECT s.gru_cod, s.sub_cod FROM schmitt.prod_sub_grupo s
            JOIN dma.prod_sub_grupo d ON d.gru_cod = s.gru_cod AND d.sub_cod = s.sub_cod
            JOIN dsz.prod_sub_grupo z ON z.gru_cod = s.gru_cod AND z.sub_cod = s.sub_cod
            JOIN schmitt.prod_grupo g ON g.gru_cod = s.gru_cod
            ORDER BY s.gru_cod, s.sub_cod LIMIT 1')[0] ?? ['gru_cod' => null, 'sub_cod' => null];
        $prod = $this->banco->linhas($b, 'SELECT p.Id, TRIM(u.und) AS und FROM prod p
            JOIN und_medida u ON UPPER(TRIM(u.und)) = UPPER(TRIM(p.und)) ORDER BY p.Id LIMIT 1')[0] ?? ['Id' => null, 'und' => 'UN'];
        $bancos = array_column($this->banco->linhas($b, 'SELECT Cod FROM bancos ORDER BY N LIMIT 2'), 'Cod');
        $dados = [
            'ca' => $v("SELECT Cod FROM ca WHERE tipo_ca = 'D' AND Cod IS NOT NULL ORDER BY Cod LIMIT 1"),
            'obra' => $v("SELECT Cod FROM ca WHERE tipo_ca = 'D' AND Cod IS NOT NULL ORDER BY Ca LIMIT 1"),
            'conta' => $v('SELECT Cod FROM conta WHERE Cod IS NOT NULL ORDER BY Cod LIMIT 1'),
            'fornecedor' => $v('SELECT Cod FROM cli WHERE Forn = -1 AND Cod IS NOT NULL ORDER BY Cod LIMIT 1'),
            'serie' => $v('SELECT Cod FROM serie ORDER BY Cod LIMIT 1'),
            'banco' => $bancos[0] ?? null,
            'banco2' => $bancos[1] ?? null,
            'prod' => $prod['Id'],
            'und' => $prod['und'],
            'und3' => $v("$unidades ORDER BY 1 LIMIT 1"),
            'grupo' => $grupo['gru_cod'],
            'subgrupo' => $grupo['sub_cod'],
        ];
        // So os nomes das chaves que faltam (nunca o conteudo) vao para o indice.
        $faltando = array_keys(array_filter($dados, fn($x) => $x === null || $x === ''));
        $this->reg->anotar('fluxos/dados-de-apoio', ['situacao' => $faltando ? 'faltando: ' . implode(', ', $faltando) : 'completos']);
        return $dados;
    }

    /** A primeira base (na ordem fixa) em que a consulta devolve algo. */
    private function baseCom(string $sql): string
    {
        foreach (Banco::BASES as $base) {
            if ($this->banco->valor($base, $sql) !== null) {
                $this->reg->anotar("fluxos/{$this->fluxo}/base", ['situacao' => "dados em $base"]);
                return $base;
            }
        }
        throw new FluxoParado('nenhuma base tem dados para o fluxo');
    }

    private function entrar(string $base, bool $registrar = true): Cliente
    {
        $c = new Cliente($this->url, $this->reg->pastaTmp());
        $r = $c->login($this->cred['REGRESSAO_EMAIL'], $this->cred['REGRESSAO_SENHA'], $base);
        if ($registrar) {
            $this->passo('login', $r);
        }
        if ($r->status !== 302 || $this->caiuSessao($r)) {
            throw new FluxoParado("login em $base falhou ({$r->status})");
        }
        $c->get('/home'); // token CSRF da sessao logada
        return $c;
    }

    private function passo(string $nome, Resposta $r): Resposta
    {
        $this->reg->registrar("fluxos/{$this->fluxo}/$nome", $r);
        return $r;
    }

    private function exigir(bool $condicao, string $motivo): void
    {
        if (!$condicao) {
            throw new FluxoParado($motivo);
        }
    }

    private function v(string $sql, array $p = [])
    {
        return $this->banco->valor(self::BASE, $sql, $p);
    }

    private function arquivo(string $nome, string $mime): CURLFile
    {
        return new CURLFile($this->fixtures . '/' . $nome, $mime, $nome);
    }

    private function caiuSessao(Resposta $r): bool
    {
        return $r->status === 302 && preg_match('#/login$#', (string) $r->location());
    }

    private function webhook(Cliente $c, string $segredo, ?array $update): Resposta
    {
        $corpo = $update === null ? '{nao e json' : json_encode($update);
        return $c->bruto('POST', '/api/telegram/compras', $corpo, ['Content-Type: application/json', "X-Telegram-Bot-Api-Secret-Token: $segredo"]);
    }
}

class FluxoParado extends RuntimeException
{
}
