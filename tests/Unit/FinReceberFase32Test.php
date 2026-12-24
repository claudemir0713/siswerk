<?php

namespace Tests\Unit;

use App\Services\Comercial\ComRenegociacaoService;
use App\Services\Financeiro\FinReceberService;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Schema;

/** Expõe a transação do serviço (tx) para simular a transação do serviço de origem (reajuste definitivo). */
class FinReceberFase32Harness extends FinReceberService
{
    public function emTransacao(callable $f)
    {
        return $this->tx($f);
    }
}

/** Fase 3.2 do Contas a Receber: reajuste definitivo ao lado da parcela e renegociação pelo saldo atualizado. SQLite em memória. */
class FinReceberFase32Test extends FinReceberTestCase
{
    private function h(): FinReceberFase32Harness
    {
        return new FinReceberFase32Harness();
    }

    private function emp()
    {
        return $this->db->table('emp_empreendimentos')->where('id', 152)->first();
    }

    private function parcela(int $recebivelId)
    {
        return $this->db->table('fin_receber_parcelas')->where('recebivel_id', $recebivelId)->first();
    }

    /** Cálculo definitivo: o anterior da mesma parcela deixa de ser vigente (como ComReajusteService faz). */
    private function calculo(int $rid, float $original, float $atualizado, string $ref = '2026-12-10', array $x = []): int
    {
        $this->db->table('com_reajuste_calculos')->where('recebivel_id', $rid)->update(['vigente' => 0]);
        return (int) $this->db->table('com_reajuste_calculos')->insertGetId($x + ['chave' => md5($rid . $ref . $atualizado), 'emp_id' => 152, 'contrato_id' => 1, 'recebivel_id' => $rid, 'data_referencia' => $ref,
            'valor_original' => $original, 'correcao' => round(($atualizado - $original) * 0.8, 2), 'juros' => round(($atualizado - $original) * 0.2, 2), 'multa' => 0, 'mora' => 0, 'abatimentos' => 0, 'valor_atualizado' => $atualizado, 'vigente' => 1]);
    }

    private function sync()
    {
        return $this->h()->emTransacao(function () { return $this->h()->espelharEmTransacao($this->emp(), 1, 'ComReajusteService::calcular', 'reajuste'); });
    }

    // ------------------------------------------------------------------ espelho do reajuste

    public function test_espelha_o_calculo_vigente_ao_lado_sem_mexer_no_valor_original_nem_no_devido()
    {
        $a = $this->recebivel(1, 1000); $b = $this->recebivel(2, 900);
        $c = $this->calculo($a, 1000, 1100);
        $this->sync();
        $p = $this->parcela($a);
        $this->assertSame($c, (int) $p->reajuste_calculo_id);
        $this->assertEquals([1000.0, 1000.0, 1000.0], [$p->valor_original, $p->valor_devido, $p->saldo], 'original, devido e saldo continuam os do recebível');
        $this->assertEquals([1100.0, 80.0, 20.0, 0.0, 1100.0], [$p->valor_atualizado, $p->correcao, $p->juros, $p->multa, $p->saldo_atualizado]);
        $this->assertSame('2026-12-10', (string) $p->reajuste_ref);
        $q = $this->parcela($b);
        $this->assertNull($q->reajuste_calculo_id); $this->assertNull($q->valor_atualizado); $this->assertNull($q->saldo_atualizado);
        $this->assertSame('FIN_RECEBER:reajuste', $this->db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->value('origem'));
    }

    public function test_novo_calculo_troca_o_vigente_e_o_mesmo_calculo_nao_muda_nada()
    {
        $a = $this->recebivel(1, 1000);
        $c1 = $this->calculo($a, 1000, 1100);
        $this->sync();
        $v = $this->parcela($a)->versao; $hist = $this->db->table('com_historicos')->count();
        $this->sync();
        $this->assertSame([$v, $hist], [$this->parcela($a)->versao, $this->db->table('com_historicos')->count()], 'idempotente: nada muda nem audita de novo');
        $c2 = $this->calculo($a, 1000, 1150, '2027-01-10');
        $this->sync();
        $p = $this->parcela($a);
        $this->assertSame([$c2, $v + 1], [(int) $p->reajuste_calculo_id, (int) $p->versao]);
        $this->assertEquals(1150.0, $p->valor_atualizado);
        $this->assertNotSame($c1, (int) $p->reajuste_calculo_id);
        $this->assertSame(2, $this->db->table('com_reajuste_calculos')->where('recebivel_id', $a)->count(), 'o calculo anterior continua gravado (so deixou de ser vigente)');
        $this->assertSame(0, (int) $this->db->table('com_reajuste_calculos')->where('id', $c1)->value('vigente'));
    }

    public function test_saldo_atualizado_desconta_o_recebido_e_zera_quando_quitada_ou_substituida()
    {
        $a = $this->recebivel(1, 1000); $b = $this->recebivel(2, 1000); $c = $this->recebivel(3, 1000);
        foreach ([$a, $b, $c] as $r) { $this->calculo($r, 1000, 1100); }
        $this->db->table('com_recebiveis')->where('id', $a)->update(['valor_recebido' => 300]);                 // parcial
        $this->db->table('com_recebiveis')->where('id', $b)->update(['valor_recebido' => 1000, 'situacao' => 'RECEBIDA']); // quitada
        $this->db->table('com_recebiveis')->where('id', $c)->update(['situacao' => 'SUBSTITUIDA', 'substituido_por' => 9]);
        $this->sync();
        $this->assertEquals([1100.0, 800.0, 'PARCIAL'], [$this->parcela($a)->valor_atualizado, $this->parcela($a)->saldo_atualizado, $this->parcela($a)->situacao]);
        $this->assertEquals([1100.0, 0.0, 'QUITADA'], [$this->parcela($b)->valor_atualizado, $this->parcela($b)->saldo_atualizado, $this->parcela($b)->situacao], 'quitada: guarda o historico, sem saldo atualizado');
        $this->assertEquals([1100.0, 0.0, 'SUBSTITUIDA'], [$this->parcela($c)->valor_atualizado, $this->parcela($c)->saldo_atualizado, $this->parcela($c)->situacao]);
        $this->assertEquals(1000.0, $this->parcela($c)->valor_original, 'valor original preservado');
    }

    public function test_valor_atualizado_ja_liquido_de_abatimentos_nao_desconta_o_recebido_duas_vezes()
    {
        $a = $this->recebivel(1, 1000);
        // calculo feito quando ja havia 300 recebidos: valor_atualizado = 1100 - 300 = 800 (liquido), abatimentos = 300
        $this->calculo($a, 1000, 800, '2026-12-10', ['abatimentos' => 300]);
        $this->db->table('com_recebiveis')->where('id', $a)->update(['valor_recebido' => 300]);
        $this->sync();
        $p = $this->parcela($a);
        $this->assertEquals([800.0, 300.0, 800.0], [$p->valor_atualizado, $p->abatimentos, $p->saldo_atualizado], 'saldo = 800 + 300 - 300');
        $this->db->table('com_recebiveis')->where('id', $a)->update(['valor_recebido' => 500]);   // recebeu mais 200 depois do calculo
        $this->sync();
        $this->assertEquals(600.0, $this->parcela($a)->saldo_atualizado);
    }

    public function test_saldo_atualizado_nunca_e_negativo()
    {
        $a = $this->recebivel(1, 1000);
        $this->calculo($a, 1000, 1100);
        $this->db->table('com_recebiveis')->where('id', $a)->update(['valor_recebido' => 1200]);
        $this->sync();
        $this->assertEquals(0.0, $this->parcela($a)->saldo_atualizado);
    }

    public function test_conferencia_acusa_parcela_ligada_a_calculo_que_deixou_de_ser_vigente()
    {
        $a = $this->recebivel(1, 1000);
        $this->calculo($a, 1000, 1100);
        $this->sync();
        $this->assertTrue($this->svc()->conferirContrato(152, 1)['ok']);
        $this->calculo($a, 1000, 1200, '2027-01-10'); // novo calculo SEM espelhar
        $r = $this->svc()->conferirContrato(152, 1);
        $this->assertFalse($r['ok']);
        $campos = array_column(array_filter($r['divergencias'], function ($d) { return $d['gravidade'] === 'ERRO'; }), 'campo');
        $this->assertContains('reajuste_calculo_id', $campos);
        $this->assertContains('valor_atualizado', $campos);
    }

    public function test_o_espelho_nao_altera_os_calculos_nem_os_recebiveis()
    {
        $a = $this->recebivel(1, 1000);
        $this->calculo($a, 1000, 1100); $this->calculo($a, 1000, 1150, '2027-01-10');
        $calc = $this->db->table('com_reajuste_calculos')->orderBy('id')->get()->toArray(); $rec = $this->db->table('com_recebiveis')->get()->toArray();
        $this->sync();
        $this->assertEquals($calc, $this->db->table('com_reajuste_calculos')->orderBy('id')->get()->toArray());
        $this->assertEquals($rec, $this->db->table('com_recebiveis')->get()->toArray());
    }

    public function test_falha_do_espelho_desfaz_o_calculo_na_mesma_transacao()
    {
        $a = $this->recebivel(1, 1000);
        $this->db->table('fin_receber')->insert(['id' => 99, 'origem_tipo' => 'X', 'origem_id' => 99, 'chave' => 'RC:X:99']);
        $this->db->table('fin_receber_parcelas')->insert(['receber_id' => 99, 'origem_tipo' => 'X', 'origem_id' => 99, 'chave' => 'RP:X:99', 'recebivel_id' => 999, 'ordem' => 1, 'tipo' => 'PARCELA', 'valor_original' => 1, 'valor_devido' => 1, 'saldo' => 1, 'fluxo_n' => 5001]);
        try {
            $this->h()->emTransacao(function () use ($a) {
                $this->calculo($a, 1000, 1100);   // o que calcular(definitivo) grava
                $this->h()->espelharEmTransacao($this->emp(), 1, 'ComReajusteService::calcular', 'reajuste');
            });
            $this->fail('deveria falhar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('já pertence a outra parcela', $e->getMessage());
        }
        $this->assertSame(0, $this->db->table('com_reajuste_calculos')->count(), 'o calculo nao foi gravado');
        $this->assertSame(0, $this->db->table('fin_receber')->where('contrato_id', 1)->count());
    }

    public function test_centro_de_custo_invalido_bloqueia_o_reajuste_sem_efeito_parcial()
    {
        $a = $this->recebivel(1, 1000);
        $this->db->table('emp_empreendimentos')->where('id', 152)->update(['ca_cod' => 0]);
        try {
            $this->h()->emTransacao(function () use ($a) { $this->calculo($a, 1000, 1100); $this->h()->espelharEmTransacao($this->emp(), 1, 'ComReajusteService::calcular', 'reajuste'); });
            $this->fail('deveria bloquear');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('centro de custo', $e->getMessage());
        }
        $this->assertSame(0, $this->db->table('com_reajuste_calculos')->count());
    }

    public function test_base_sem_a_migration_da_fase_32_segue_funcionando_como_antes()
    {
        Schema::table('fin_receber_parcelas', function ($t) { $t->dropColumn(['reajuste_calculo_id', 'reajuste_ref', 'valor_atualizado', 'correcao', 'juros', 'multa', 'mora', 'abatimentos', 'saldo_atualizado']); });
        $a = $this->recebivel(1, 1000);
        $this->calculo($a, 1000, 1100);
        $r = $this->sync();
        $this->assertSame(1, $r['criadas']);
        $this->assertTrue($this->svc()->conferirContrato(152, 1)['ok']);
    }

    public function test_calcular_definitivo_chama_o_espelho_na_mesma_transacao_depois_de_gravar_os_calculos()
    {
        $src = file_get_contents(base_path('app/Services/Comercial/ComReajusteService.php'));
        $corpo = substr($src, strpos($src, 'public function calcular('));
        $corpo = substr($corpo, 0, strpos($corpo, 'public function pendencias('));
        $pos = function (string $x) use ($corpo) { $p = strpos($corpo, $x); $this->assertNotFalse($p, "'$x' não encontrado"); return $p; };
        $ins = $pos("->insert(['chave' => \$chave"); $esp = $pos("espelharEmTransacao(\$e, \$cid, 'ComReajusteService::calcular', 'reajuste')"); $aud = $pos("'REAJUSTE CALCULADO (DEFINITIVO)'");
        $this->assertGreaterThan($ins, $esp, 'depois de gravar os calculos'); $this->assertLessThan($aud, $esp, 'antes da auditoria final');
        $this->assertStringContainsString('$e = $this->empAcesso($empId);', $corpo);
        $this->assertStringContainsString('return $definitivo ? $this->tx($run) : $run();', $corpo, 'definitivo roda dentro de tx; a simulacao nao grava nada');
        $this->assertStringNotContainsString('catch', $corpo);
        $this->assertStringNotContainsString("table('fluxo')", $corpo, 'o reajuste nao toca o fluxo');
    }

    // ------------------------------------------------------------------ renegociação pelo saldo atualizado

    private function esquemaReneg(): void
    {
        Schema::create('com_renegociacoes', function ($t) { $t->increments('id'); $t->string('numero')->nullable(); $t->integer('emp_id')->default(152); $t->string('situacao')->default('SIMULADA'); });
        Schema::create('com_reneg_parcelas', function ($t) {
            $t->increments('id'); $t->integer('reneg_id'); $t->string('lado'); $t->integer('ordem')->default(1); $t->integer('recebivel_id')->nullable(); $t->string('tipo')->nullable(); $t->date('vencimento')->nullable(); $t->decimal('valor', 16, 2)->default(0); $t->integer('fluxo_n')->nullable(); $t->text('fluxo_anterior')->nullable();
        });
        Schema::create('fluxo', function ($t) { $t->integer('N')->primary(); $t->decimal('Valor', 16, 2)->nullable(); $t->date('DataPagto')->nullable(); $t->string('Obs')->nullable(); });
    }

    private function reneg(): ComRenegociacaoService
    {
        return new ComRenegociacaoService();
    }

    private function privado(string $metodo, array $args)
    {
        $m = new \ReflectionMethod(ComRenegociacaoService::class, $metodo); $m->setAccessible(true);
        return $m->invokeArgs($this->reneg(), $args);
    }

    private function titulo(int $n, float $valor): void
    {
        $this->db->table('fluxo')->insert(['N' => $n, 'Valor' => $valor, 'DataPagto' => null, 'Obs' => 'Receita venda']);
    }

    public function test_elegiveis_usa_o_saldo_atualizado_e_informa_o_reajuste()
    {
        $this->esquemaReneg();
        $a = $this->recebivel(1, 1000); $b = $this->recebivel(2, 900);
        $this->titulo(5001, 1000); $this->titulo(5002, 900);
        $this->calculo($a, 1000, 1100);
        $el = collect($this->reneg()->elegiveis(1))->keyBy('id');
        $this->assertEquals([1100.0, 1000.0, null], [$el[$a]['valor'], $el[$a]['valor_original'], $el[$a]['motivo']]);
        $this->assertEquals([100.0, false], [$el[$a]['reajuste']['encargos'], $el[$a]['reajuste']['reconciliado']], 'titulo ainda no valor original: nao reconciliado');
        $this->assertEquals([900.0, null], [$el[$b]['valor'], $el[$b]['reajuste']], 'sem reajuste segue o valor original');
    }

    public function test_elegiveis_aceita_o_titulo_ja_atualizado_e_marca_reconciliado()
    {
        $this->esquemaReneg();
        $a = $this->recebivel(1, 1000);
        $this->titulo(5001, 1100); // o titulo do financeiro ja reflete o reajuste
        $this->calculo($a, 1000, 1100);
        $el = $this->reneg()->elegiveis(1)[0];
        $this->assertNull($el['motivo'], 'titulo = valor atualizado tambem confere com o recebivel');
        $this->assertTrue($el['reajuste']['reconciliado']);
    }

    public function test_elegiveis_recusa_titulo_com_valor_que_nao_e_nem_original_nem_atualizado()
    {
        $this->esquemaReneg();
        $a = $this->recebivel(1, 1000);
        $this->titulo(5001, 1234);
        $this->calculo($a, 1000, 1100);
        $this->assertSame('Valor do título difere do recebível.', $this->reneg()->elegiveis(1)[0]['motivo']);
    }

    public function test_reajuste_sem_diferenca_a_cobrar_e_considerado_reconciliado()
    {
        $this->esquemaReneg();
        $a = $this->recebivel(1, 1000);
        $this->titulo(5001, 1000);
        $this->calculo($a, 1000, 1000);
        $this->assertTrue($this->reneg()->elegiveis(1)[0]['reajuste']['reconciliado']);
    }

    public function test_simulacao_parte_do_saldo_atualizado_e_registra_o_reajuste_nos_parametros()
    {
        $this->esquemaReneg();
        $a = $this->recebivel(1, 1000);
        $this->titulo(5001, 1000);
        $this->calculo($a, 1000, 1100);
        $s = $this->privado('calcular', ['REPARCELAMENTO', ['data_base' => '2026-12-10', 'recebiveis' => [$a], 'n_parcelas' => 2, 'periodicidade' => 1, 'primeiro_vencimento' => '2027-02-10'], $this->reneg()->elegiveis(1)]);
        $this->assertSame(110000, $s['saldo_antes'], 'saldo antes = valor atualizado (em centavos)');
        $this->assertSame(110000, $s['saldo_depois']);
        $this->assertSame($a, $s['params']['reajuste'][0]['recebivel_id']);
        $this->assertEquals([1000.0, 1100.0, 100.0], [$s['params']['reajuste'][0]['valor_original'], $s['params']['reajuste'][0]['valor_atualizado'], $s['params']['reajuste'][0]['encargos']]);
    }

    private function simulada(int $recebivel, float $valorAntes): object
    {
        $id = (int) $this->db->table('com_renegociacoes')->insertGetId(['numero' => 'RNG-1', 'situacao' => 'APROVADA']);
        $this->db->table('com_reneg_parcelas')->insert(['reneg_id' => $id, 'lado' => 'ANTES', 'ordem' => 1, 'recebivel_id' => $recebivel, 'tipo' => 'PARCELA', 'valor' => $valorAntes, 'fluxo_n' => 5001]);
        return $this->db->table('com_renegociacoes')->where('id', $id)->first();
    }

    public function test_aplicar_e_bloqueado_enquanto_o_reajuste_nao_estiver_reconciliado_com_o_titulo()
    {
        $this->esquemaReneg();
        $a = $this->recebivel(1, 1000);
        $this->titulo(5001, 1000);
        $this->calculo($a, 1000, 1100);
        $x = $this->simulada($a, 1100);
        try {
            $this->privado('exigirReajusteReconciliado', [$x]);
            $this->fail('deveria bloquear');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('ainda não foi reconciliado', $e->getMessage());
            $this->assertStringContainsString('Parcela 1', implode(' ', $e->erros()));
        }
        $this->db->table('fluxo')->where('N', 5001)->update(['Valor' => 1100]); // o titulo passa a refletir o reajuste
        $this->privado('exigirReajusteReconciliado', [$x]);
        $this->assertTrue(true);
    }

    public function test_parcela_sem_reajuste_nao_e_bloqueada()
    {
        $this->esquemaReneg();
        $a = $this->recebivel(1, 1000);
        $this->titulo(5001, 1000);
        $x = $this->simulada($a, 1000);
        $this->privado('exigirReajusteReconciliado', [$x]);
        $this->assertTrue(true);
    }

    public function test_revalidar_vale_pelo_saldo_atualizado_vigente()
    {
        $this->esquemaReneg();
        $a = $this->recebivel(1, 1000);
        $this->titulo(5001, 1000);
        $this->calculo($a, 1000, 1100);
        $x = $this->simulada($a, 1100);
        $this->privado('revalidar', [$x]);                                                   // simulada com o atualizado vigente: vale
        $this->db->table('fluxo')->where('N', 5001)->update(['Valor' => 1100]);
        $this->privado('revalidar', [$x]);                                                   // titulo ja atualizado tambem vale
        $this->calculo($a, 1000, 1200, '2027-01-10');                                        // novo calculo vigente: a simulacao envelheceu
        try {
            $this->privado('revalidar', [$x]);
            $this->fail('deveria acusar simulacao desatualizada');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('desatualizada', $e->getMessage());
        }
    }

    public function test_aplicar_chama_a_guarda_do_reajuste_antes_de_gravar_no_legado()
    {
        $src = file_get_contents(base_path('app/Services/Comercial/ComRenegociacaoService.php'));
        $corpo = substr($src, strpos($src, "case 'aplicar':")); $corpo = substr($corpo, 0, strpos($corpo, 'break;'));
        $rev = strpos($corpo, '$this->revalidar($x);'); $gua = strpos($corpo, '$this->exigirReajusteReconciliado($x);'); $apl = strpos($corpo, '$this->aplicar($x, $c, $e, $desfazer)');
        $this->assertNotFalse($gua);
        $this->assertGreaterThan($rev, $gua); $this->assertLessThan($apl, $gua, 'a guarda roda antes de qualquer gravacao no fluxo');
    }
}
