<?php

namespace Tests\Unit;

use App\Services\Comercial\ComCarteiraService;
use App\Services\Financeiro\FinReceberService;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Schema;
use LogicException;

/** Expõe a transação do serviço (tx) para simular a transação do serviço de origem (renegociação, permuta, baixa). */
class FinReceberFase31Harness extends FinReceberService
{
    public function emTransacao(callable $f)
    {
        return $this->tx($f);
    }
}

/**
 * Fase 3.1 do Contas a Receber: o espelho acompanha renegociação, liquidação de permuta e baixa do financeiro, na transação do dono.
 * SQLite em memória; o legado MyISAM (fluxo/cli) é simulado por listas PHP que não participam do rollback, só da compensação.
 */
class FinReceberFase31Test extends FinReceberTestCase
{
    private function h(): FinReceberFase31Harness
    {
        return new FinReceberFase31Harness();
    }

    private function emp()
    {
        return $this->db->table('emp_empreendimentos')->where('id', 152)->first();
    }

    private function parcela(int $recebivelId)
    {
        return $this->db->table('fin_receber_parcelas')->where('recebivel_id', $recebivelId)->first();
    }

    private function fluxo(): void
    {
        Schema::create('fluxo', function ($t) { $t->integer('N')->primary(); $t->decimal('Valor', 16, 2)->nullable(); $t->decimal('ValorPagto', 16, 2)->nullable(); $t->date('DataPagto')->nullable(); });
    }

    private function baixar(int $n, float $valor, ?float $pago, ?string $data = '2026-12-10'): void
    {
        $this->db->table('fluxo')->insert(['N' => $n, 'Valor' => $valor, 'ValorPagto' => $pago, 'DataPagto' => $data]);
    }

    // ------------------------------------------------------------------ ponto de entrada

    public function test_recusa_rodar_fora_da_transacao_do_servico_de_origem()
    {
        $this->recebivel(1, 800);
        try {
            $this->h()->espelharEmTransacao($this->emp(), 1, 'ComRenegociacaoService::aplicar', 'renegociacao');
            $this->fail('deveria recusar');
        } catch (LogicException $e) {
            $this->assertStringContainsString('exige a transação', $e->getMessage());
        }
        $this->assertSame(0, $this->db->table('fin_receber')->count());
    }

    public function test_cria_o_espelho_sob_demanda_para_contrato_ativo_sem_envelope_e_nao_duplica()
    {
        $this->recebivel(1, 800); $this->recebivel(2, 900);
        $this->assertSame(0, $this->db->table('fin_receber')->count(), 'contrato ativado antes da Fase 2: sem envelope');
        for ($i = 0; $i < 2; $i++) {
            $r = $this->h()->emTransacao(function () { return $this->h()->espelharEmTransacao($this->emp(), 1, 'ComRenegociacaoService::aplicar', 'renegociacao'); });
        }
        $this->assertSame([0, 0, 2], [$r['criadas'], $r['atualizadas'], $r['inalteradas']]);
        $this->assertSame(1, $this->db->table('fin_receber')->count());
        $this->assertSame(2, $this->db->table('fin_receber_parcelas')->count());
        $this->assertSame(1, $this->db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->count());
        $this->assertSame('FIN_RECEBER:renegociacao', $this->db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->value('origem'));
    }

    public function test_nao_exige_a_acao_fin_receber_sync_a_permissao_e_a_da_operacao_de_origem()
    {
        $this->recebivel(1, 800);
        $this->usuarioComum(31, ['aplicar_renegociacao'], [152]);
        $r = $this->h()->emTransacao(function () { return $this->h()->espelharEmTransacao($this->emp(), 1, 'ComRenegociacaoService::aplicar', 'renegociacao'); });
        $this->assertSame(1, $r['criadas']);
        $this->assertSame(31, (int) $this->db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->value('usuario_id'));
    }

    // ------------------------------------------------------------------ renegociação

    public function test_renegociacao_substitui_as_parcelas_preserva_o_valor_original_e_liga_a_substituta()
    {
        $a = $this->recebivel(1, 1000); $b = $this->recebivel(2, 1000);
        $this->h()->emTransacao(function () { $this->h()->espelharEmTransacao($this->emp(), 1, 'ComContratoService::ativar', 'ativacao'); });
        // o que aplicar() faz: antigos viram SUBSTITUIDA e nasce um novo recebível com reneg_id
        $this->h()->emTransacao(function () use ($a, $b) {
            $novo = $this->recebivel(3, 2100, ['fluxo_n' => 7001, 'reneg_id' => 9]);
            $this->db->table('com_recebiveis')->whereIn('id', [$a, $b])->update(['situacao' => 'SUBSTITUIDA', 'substituido_por' => 9]);
            $this->h()->espelharEmTransacao($this->emp(), 1, 'ComRenegociacaoService::aplicar', 'renegociacao');
        });
        $pa = $this->parcela($a); $novoP = $this->db->table('fin_receber_parcelas')->where('reneg_id', 9)->where('situacao', 'ABERTA')->first();
        $this->assertSame('SUBSTITUIDA', $pa->situacao);
        $this->assertEquals(1000.0, $pa->valor_original, 'valor original preservado');
        $this->assertSame((int) $novoP->id, (int) $pa->substituida_por);
        $this->assertEquals(2100.0, $novoP->valor_original);
        $this->assertSame('ABERTA', $novoP->situacao);
        $this->assertSame(3, $this->db->table('fin_receber_parcelas')->count(), 'nenhuma parcela duplicada');
    }

    /** substituido_por e o id da RENEGOCIACAO: nunca pode ligar a parcela antiga a um recebivel que so tem o mesmo numero de id. */
    public function test_substituida_por_usa_a_renegociacao_e_nao_confunde_com_recebivel_de_mesmo_id()
    {
        $a = $this->recebivel(1, 1000); $b = $this->recebivel(2, 900); // b tem id 2 e nao tem nada a ver com a renegociacao 2
        $this->h()->emTransacao(function () { $this->h()->espelharEmTransacao($this->emp(), 1, 'ComContratoService::ativar', 'ativacao'); });
        $this->h()->emTransacao(function () use ($a) {
            $c1 = $this->recebivel(3, 500, ['fluxo_n' => 7001, 'reneg_id' => 2]); $c2 = $this->recebivel(4, 500, ['fluxo_n' => 7002, 'reneg_id' => 2]);
            $this->db->table('com_recebiveis')->where('id', $a)->update(['situacao' => 'SUBSTITUIDA', 'substituido_por' => 2]);
            $this->h()->espelharEmTransacao($this->emp(), 1, 'ComRenegociacaoService::aplicar', 'renegociacao');
        });
        $pa = $this->parcela($a); $pb = $this->parcela($b); $p3 = $this->parcela(3);
        $this->assertSame((int) $p3->id, (int) $pa->substituida_por, 'aponta para a 1a parcela criada pela renegociacao 2');
        $this->assertNotSame((int) $pb->id, (int) $pa->substituida_por);
        $this->assertSame(2, (int) $pa->reneg_id);
        $this->assertNull($pb->substituida_por);
    }

    public function test_falha_do_espelho_na_renegociacao_desfaz_o_innodb_e_compensa_o_legado()
    {
        $a = $this->recebivel(1, 1000); $b = $this->recebivel(2, 1000, ['fluxo_n' => 5002]);
        $this->h()->emTransacao(function () { $this->h()->espelharEmTransacao($this->emp(), 1, 'ComContratoService::ativar', 'ativacao'); });
        $this->db->table('fin_receber')->insert(['id' => 99, 'origem_tipo' => 'X', 'origem_id' => 99, 'chave' => 'RC:X:99']);
        $this->db->table('fin_receber_parcelas')->insert(['receber_id' => 99, 'origem_tipo' => 'X', 'origem_id' => 99, 'chave' => 'RP:X:99', 'recebivel_id' => 999, 'ordem' => 1, 'tipo' => 'PARCELA', 'valor_original' => 1, 'valor_devido' => 1, 'saldo' => 1, 'fluxo_n' => 7777]);
        $legado = ['fluxo:5001=1000', 'fluxo:5002=1000'];
        try {
            $this->h()->emTransacao(function ($desfazer) use ($a, $b, &$legado) {
                // aplicar(): zera os títulos antigos no legado e cria o novo; a compensação restaura
                $legado = ['fluxo:5001=0', 'fluxo:5002=0', 'fluxo:7001=2000'];
                $desfazer(function () use (&$legado) { $legado = ['fluxo:5001=1000', 'fluxo:5002=1000']; });
                $novo = $this->recebivel(3, 2000, ['fluxo_n' => 7777, 'reneg_id' => 9]); // título já usado por outra parcela: o espelho recusa
                $this->db->table('com_recebiveis')->whereIn('id', [$a, $b])->update(['situacao' => 'SUBSTITUIDA', 'substituido_por' => 9]);
                $this->db->table('com_historicos')->insert(['emp_id' => 152, 'acao' => 'RENEGOCIAÇÃO APLICADA']);
                $this->h()->espelharEmTransacao($this->emp(), 1, 'ComRenegociacaoService::aplicar', 'renegociacao');
            });
            $this->fail('a renegociação deveria falhar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('já pertence a outra parcela', $e->getMessage());
        }
        $this->assertSame(['fluxo:5001=1000', 'fluxo:5002=1000'], $legado, 'compensação restaurou o fluxo');
        $this->assertSame(2, $this->db->table('com_recebiveis')->count(), 'o recebível novo foi desfeito');
        $this->assertSame(['ABERTA', 'ABERTA'], $this->db->table('com_recebiveis')->orderBy('id')->pluck('situacao')->all());
        $this->assertSame(0, $this->db->table('com_historicos')->where('acao', 'RENEGOCIAÇÃO APLICADA')->count());
        $this->assertSame(3, $this->db->table('fin_receber_parcelas')->count(), 'o espelho voltou ao que era (2 do contrato + a parcela alheia)');
    }

    // ------------------------------------------------------------------ permuta

    public function test_liquidacao_de_permuta_espelha_a_parcela_quitada_sem_titulo_no_fluxo()
    {
        $p = $this->recebivel(1, 5000, ['tipo' => 'PERMUTA', 'situacao' => 'NAO_FINANCEIRA', 'fluxo_n' => null]);
        $c = $this->recebivel(2, 800);
        $this->h()->emTransacao(function () { $this->h()->espelharEmTransacao($this->emp(), 1, 'ComContratoService::ativar', 'ativacao'); });
        $this->assertNull($this->parcela($p), 'a permuta não financeira não ganha parcela');
        $this->h()->emTransacao(function () use ($p) {
            $this->db->table('com_recebiveis')->where('id', $p)->update(['valor_recebido' => 5000, 'situacao' => 'RECEBIDA_PERMUTA']);
            $this->h()->espelharEmTransacao($this->emp(), 1, 'ComPermutaService::liquidar', 'permuta');
        });
        $x = $this->parcela($p);
        $this->assertSame('QUITADA', $x->situacao);
        $this->assertEquals([5000.0, 5000.0, 0.0], [$x->valor_original, $x->valor_quitado, $x->saldo]);
        $this->assertNull($x->fluxo_n);
        $this->assertSame('ABERTA', $this->parcela($c)->situacao, 'as demais parcelas não mudam');
    }

    public function test_liquidacao_parcial_de_permuta_nao_quita()
    {
        $p = $this->recebivel(1, 5000, ['tipo' => 'PERMUTA', 'situacao' => 'NAO_FINANCEIRA', 'fluxo_n' => null]);
        $this->h()->emTransacao(function () use ($p) {
            $this->db->table('com_recebiveis')->where('id', $p)->update(['valor_recebido' => 2000]); // permanece NAO_FINANCEIRA (faltam outros bens)
            $this->h()->espelharEmTransacao($this->emp(), 1, 'ComPermutaService::liquidar', 'permuta');
        });
        $this->assertNull($this->parcela($p), 'enquanto não quitada a permuta segue fora do financeiro');
    }

    // ------------------------------------------------------------------ baixa em lote

    private function carteira(): ComCarteiraService
    {
        return new ComCarteiraService();
    }

    public function test_baixa_total_do_financeiro_quita_a_parcela_e_cria_o_espelho_sob_demanda()
    {
        $this->fluxo();
        $a = $this->recebivel(1, 800); $b = $this->recebivel(2, 900);
        $this->baixar(5001, 800, 800.0);
        $r = $this->carteira()->sincronizar(152);
        $this->assertSame([1, 800.0, [], []], [$r['baixados'], (float) $r['valor'], $r['parciais'], $r['falhas']]);
        $rec = $this->db->table('com_recebiveis')->where('id', $a)->first();
        $this->assertSame(['RECEBIDA', '2026-12-10'], [$rec->situacao, $rec->data_baixa ?? '2026-12-10']);
        $this->assertSame('QUITADA', $this->parcela($a)->situacao);
        $this->assertEquals(0.0, $this->parcela($a)->saldo);
        $this->assertSame('ABERTA', $this->db->table('com_recebiveis')->where('id', $b)->value('situacao'));
        $this->assertSame(2, $this->db->table('fin_receber_parcelas')->count(), 'o envelope do contrato inteiro foi criado sob demanda');
    }

    public function test_baixa_em_lote_e_idempotente()
    {
        $this->fluxo();
        $this->recebivel(1, 800); $this->recebivel(2, 900);
        $this->baixar(5001, 800, 800.0); $this->baixar(5002, 900, 900.0);
        $this->carteira()->sincronizar(152);
        $antes = [$this->db->table('fin_receber_parcelas')->get()->toArray(), $this->db->table('com_historicos')->count()];
        $r = $this->carteira()->sincronizar(152);
        $this->assertSame(0, $r['baixados']);
        $this->assertSame('Nenhum recebível em aberto com título no financeiro.', $r['message']);
        $this->assertEquals($antes[0], $this->db->table('fin_receber_parcelas')->get()->toArray());
        $this->assertSame($antes[1], $this->db->table('com_historicos')->count());
    }

    public function test_baixa_parcial_nao_quita_registra_o_recebido_e_nao_liga_a_linha_residual()
    {
        $this->fluxo();
        $a = $this->recebivel(1, 1000);
        $this->baixar(5001, 1000, 400.0);                       // a tela legada paga 400 no título original...
        $this->db->table('fluxo')->insert(['N' => 9001, 'Valor' => 600, 'ValorPagto' => null, 'DataPagto' => null]); // ...e cria a linha residual de 600
        $r = $this->carteira()->sincronizar(152);
        $this->assertSame(0, $r['baixados']);
        $this->assertCount(1, $r['parciais']);
        $this->assertEquals([1000.0, 400.0, 600.0], [$r['parciais'][0]['devido'], $r['parciais'][0]['pago'], $r['parciais'][0]['saldo']]);
        $rec = $this->db->table('com_recebiveis')->where('id', $a)->first();
        $this->assertSame('ABERTA', $rec->situacao, 'parcial nunca vira RECEBIDA');
        $this->assertEquals(400.0, $rec->valor_recebido);
        $p = $this->parcela($a);
        $this->assertSame('PARCIAL', $p->situacao);
        $this->assertEquals([1000.0, 400.0, 600.0], [$p->valor_original, $p->valor_quitado, $p->saldo]);
        $this->assertSame(5001, (int) $p->fluxo_n, 'continua ligada ao título original');
        $this->assertSame(0, $this->db->table('fin_receber_parcelas')->where('fluxo_n', 9001)->count(), 'a linha residual 9001 não foi ligada a nada');
        $this->assertSame(2, $this->db->table('fluxo')->count());
        $this->assertSame(0, $this->db->table('com_recebiveis')->where('fluxo_n', 9001)->count());
        // repetir não muda nada (idempotente) e continua relatando a parcial
        $v = $this->parcela($a)->versao;
        $r2 = $this->carteira()->sincronizar(152);
        $this->assertCount(1, $r2['parciais']);
        $this->assertSame($v, $this->parcela($a)->versao);
    }

    public function test_valor_pago_acima_do_devido_quita_e_fica_como_aviso_nao_como_bloqueio()
    {
        $this->fluxo();
        $a = $this->recebivel(1, 800);
        $this->baixar(5001, 800, 850.0); // juros pagos
        $r = $this->carteira()->sincronizar(152);
        $this->assertSame([1, []], [$r['baixados'], $r['falhas']]);
        $this->assertSame('RECEBIDA', $this->db->table('com_recebiveis')->where('id', $a)->value('situacao'));
    }

    public function test_falha_de_um_titulo_nao_cancela_os_demais_e_so_o_titulo_com_falha_volta_atras()
    {
        $this->fluxo();
        $this->db->table('com_contratos')->insert(['id' => 2, 'numero' => 'CT-2', 'emp_id' => 152, 'situacao' => 'ATIVO']);
        $a = $this->recebivel(1, 800);
        $b = $this->recebivel(2, 900, ['contrato_id' => 2, 'fluxo_n' => 5002]);
        // o título 5002 já pertence a outra parcela financeira: o espelho do contrato 2 recusa
        $this->db->table('fin_receber')->insert(['id' => 99, 'origem_tipo' => 'X', 'origem_id' => 99, 'chave' => 'RC:X:99']);
        $this->db->table('fin_receber_parcelas')->insert(['receber_id' => 99, 'origem_tipo' => 'X', 'origem_id' => 99, 'chave' => 'RP:X:99', 'recebivel_id' => 999, 'ordem' => 1, 'tipo' => 'PARCELA', 'valor_original' => 1, 'valor_devido' => 1, 'saldo' => 1, 'fluxo_n' => 5002]);
        $this->baixar(5001, 800, 800.0); $this->baixar(5002, 900, 900.0);
        $r = $this->carteira()->sincronizar(152);
        $this->assertSame(1, $r['baixados']);
        $this->assertCount(1, $r['falhas']);
        $this->assertSame($b, $r['falhas'][0]['recebivel_id']);
        $this->assertStringContainsString('já pertence a outra parcela', $r['falhas'][0]['motivo']);
        $this->assertSame('RECEBIDA', $this->db->table('com_recebiveis')->where('id', $a)->value('situacao'), 'o outro título foi baixado');
        $rb = $this->db->table('com_recebiveis')->where('id', $b)->first();
        $this->assertSame(['ABERTA', 0.0], [$rb->situacao, (float) $rb->valor_recebido], 'o título com falha voltou atrás');
        $this->assertNull($this->db->table('fin_receber')->where('contrato_id', 2)->first(), 'sem espelho meio criado');
        $this->assertStringContainsString('1 título(s) não sincronizado(s)', $r['message']);
        $h = $this->db->table('com_historicos')->where('acao', 'CARTEIRA: BAIXAS SINCRONIZADAS DO FINANCEIRO')->first();
        $this->assertStringContainsString('"falhas"', (string) $h->dados_novos, 'a falha ficou registrada na auditoria');
    }

    public function test_centro_de_custo_invalido_bloqueia_cada_titulo_sem_baixar_nada()
    {
        $this->fluxo();
        $a = $this->recebivel(1, 800);
        $this->baixar(5001, 800, 800.0);
        $this->db->table('emp_empreendimentos')->where('id', 152)->update(['ca_cod' => 0]);
        $r = $this->carteira()->sincronizar(152);
        $this->assertSame(0, $r['baixados']);
        $this->assertCount(1, $r['falhas']);
        $this->assertStringContainsString('centro de custo', $r['falhas'][0]['motivo']);
        $this->assertSame('ABERTA', $this->db->table('com_recebiveis')->where('id', $a)->value('situacao'));
        $this->assertSame(0, $this->db->table('fin_receber')->count());
    }

    public function test_a_baixa_nao_escreve_no_fluxo_legado()
    {
        $this->fluxo();
        $this->recebivel(1, 800); $this->recebivel(2, 900);
        $this->baixar(5001, 800, 800.0); $this->baixar(5002, 900, 300.0);
        $antes = $this->db->table('fluxo')->orderBy('N')->get()->toArray();
        $this->carteira()->sincronizar(152);
        $this->assertEquals($antes, $this->db->table('fluxo')->orderBy('N')->get()->toArray());
    }

    public function test_usuario_com_a_acao_carteira_sincroniza_sem_fin_receber_sync()
    {
        $this->fluxo();
        $this->recebivel(1, 800);
        $this->baixar(5001, 800, 800.0);
        $this->usuarioComum(41, ['carteira'], [152]);
        $r = $this->carteira()->sincronizar(152);
        $this->assertSame(1, $r['baixados']);
        $this->assertSame(41, (int) $this->db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->value('usuario_id'));
    }

    public function test_usuario_sem_a_acao_carteira_e_recusado()
    {
        $this->fluxo();
        $this->usuarioComum(42, ['ver'], [152]);
        $this->expectException(TerrenoException::class);
        $this->carteira()->sincronizar(152);
    }

    // ------------------------------------------------------------------ posição das chamadas no código-fonte

    private function trecho(string $arquivo, string $de, string $ate): string
    {
        $src = file_get_contents(base_path($arquivo));
        $p = strpos($src, $de);
        $this->assertNotFalse($p, "'$de' não encontrado");
        $corpo = substr($src, $p);
        $q = strpos($corpo, $ate);
        return $q === false ? $corpo : substr($corpo, 0, $q);
    }

    public function test_renegociacao_chama_o_espelho_depois_de_aplicar_e_antes_do_historico_sem_engolir_erro()
    {
        $corpo = $this->trecho('app/Services/Comercial/ComRenegociacaoService.php', "case 'aplicar':", 'break;');
        $a = strpos($corpo, '$this->aplicar($x, $c, $e, $desfazer)');
        $b = strpos($corpo, "espelharEmTransacao(\$e, (int) \$c->id, 'ComRenegociacaoService::aplicar', 'renegociacao')");
        $this->assertNotFalse($a); $this->assertNotFalse($b);
        $this->assertGreaterThan($a, $b, 'depois de aplicar');
        $this->assertStringNotContainsString('catch', $corpo);
        $src = file_get_contents(base_path('app/Services/Comercial/ComRenegociacaoService.php'));
        $this->assertStringContainsString('return $this->tx(function ($desfazer) use ($empId, $id, $acao, $in)', $src, 'dentro da transação com compensações');
    }

    public function test_permuta_chama_o_espelho_depois_de_atualizar_o_recebivel_e_antes_de_marcar_liquidada()
    {
        $corpo = $this->trecho('app/Services/Comercial/ComPermutaService.php', "case 'liquidar':", 'break;');
        $up = strpos($corpo, "->update(['valor_recebido' => \$novo");
        $es = strpos($corpo, "espelharEmTransacao(\$empPermuta, (int) \$ct->id, 'ComPermutaService::liquidar', 'permuta')");
        $liq = strpos($corpo, "\$up['situacao'] = 'LIQUIDADA'");
        $this->assertNotFalse($up); $this->assertNotFalse($es); $this->assertNotFalse($liq);
        $this->assertGreaterThan($up, $es);
        $this->assertLessThan($liq, $es);
        $this->assertStringNotContainsString('catch', $corpo);
    }

    public function test_a_carteira_isola_cada_titulo_em_transacao_propria_e_nao_usa_um_tx_unico_do_lote()
    {
        $corpo = $this->trecho('app/Services/Comercial/ComCarteiraService.php', 'public function sincronizar(', 'public function carteira(');
        $this->assertSame(1, preg_match('/foreach \(\$recs as \$r\) \{.*?\$this->tx\(function \(\) use \(\$empId, \$r, \$f\)/s', $corpo), 'um tx por título, dentro do laço');
        $this->assertStringContainsString('catch (TerrenoException $ex)', $corpo);
        $this->assertStringNotContainsString("lockForUpdate()->get()", $corpo, 'a leitura do lote não trava todos os recebíveis');
    }
}
