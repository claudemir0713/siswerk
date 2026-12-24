<?php

namespace Tests\Unit;

use App\Services\Comercial\ComIndiceService;
use App\Services\Comercial\ComReajusteService;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de reajuste (antes da Fase 4B): janela dos índices, piso zero, transição pós-chaves, mora, parcelas futuras, renegociação
 * sem dupla correção e pagamento parcial com saldo residual. SQLite em memória; nunca toca os MySQL.
 */
class ReajusteMotorTest extends FinReceberTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('com_indices', function ($t) { $t->increments('id'); $t->string('codigo'); $t->string('formato'); $t->integer('ativo')->default(1); });
        Schema::create('com_indice_valores', function ($t) {
            $t->increments('id'); $t->integer('indice_id'); $t->string('competencia'); $t->integer('revisao')->default(1); $t->decimal('valor', 18, 6)->nullable(); $t->decimal('percentual', 12, 6)->nullable(); $t->string('situacao')->default('VIGENTE');
        });
        $this->indice('NIV', 'VALOR');
        $this->indice('VAR', 'VARIACAO');
    }

    private function indice(string $cod, string $fmt): int
    {
        return (int) $this->db->table('com_indices')->insertGetId(['codigo' => $cod, 'formato' => $fmt]);
    }

    private function niveis(array $v): void
    {
        $id = (int) $this->db->table('com_indices')->where('codigo', 'NIV')->value('id');
        foreach ($v as $comp => $x) { $this->db->table('com_indice_valores')->insert(['indice_id' => $id, 'competencia' => $comp, 'valor' => $x]); }
    }

    private function variacoes(array $v): void
    {
        $id = (int) $this->db->table('com_indices')->where('codigo', 'VAR')->value('id');
        foreach ($v as $comp => $x) { $this->db->table('com_indice_valores')->insert(['indice_id' => $id, 'competencia' => $comp, 'percentual' => $x]); }
    }

    private function regra(array $o = []): object
    {
        return (object) ($o + ['indice_ate' => null, 'competencia_base' => '2026-06', 'periodicidade' => 'MENSAL', 'defasagem_meses' => 0, 'proporcionalidade' => 'NENHUMA', 'arredondamento' => 'CENTAVOS', 'indice_apos' => null, 'defasagem2_meses' => 0,
            'juros_pct' => 0, 'juros_base' => 'MENSAL', 'juros_modalidade' => null, 'validada_juridico' => 1, 'multa_pct' => 0, 'mora_pct_mes' => 0]);
    }

    private function rec(string $venc, float $valor = 100000.00, array $o = []): object
    {
        return (object) ($o + ['ordem' => 1, 'tipo' => 'PARCELA', 'vencimento' => $venc, 'valor_original' => $valor, 'valor_recebido' => 0]);
    }

    private function motor(): ComReajusteService
    {
        return new ComReajusteService();
    }

    private function calc($regra, $rec, ?string $evento, string $ref = '2026-12-31'): array
    {
        return $this->motor()->calcularParcela($regra, (object) [], $rec, $evento ? (object) ['data_evento' => $evento] : null, $ref, false);
    }

    // ------------------------------------------------------------------ 3. janela dos índices

    public function test_janela_defasada_mantem_os_meses_de_variacao_que_a_defasagem_deslocaria()
    {
        $this->variacoes(['2026-06' => 0.50, '2026-07' => 0.30, '2026-08' => 0.10, '2026-09' => 0.40, '2026-10' => 0.20, '2026-11' => 0.90]);
        $rec = $this->rec('2026-12-10');
        $def = $this->calc($this->regra(['indice_apos' => 'VAR', 'defasagem2_meses' => 2, 'janela_fase2' => 'DEFASADA']), $rec, '2026-08-07');
        $niv = $this->calc($this->regra(['indice_apos' => 'VAR', 'defasagem2_meses' => 2, 'janela_fase2' => 'NIVEL_EVENTO']), $rec, '2026-08-07');
        // DEFASADA: variações de jul, ago, set e out (4 meses cobrados com o índice de 2 meses antes); NIVEL_EVENTO: só set e out
        $this->assertEqualsWithDelta(1.003 * 1.001 * 1.004 * 1.002, $def['fator'], 1e-7);
        $this->assertEqualsWithDelta(1.004 * 1.002, $niv['fator'], 1e-7);
        $this->assertSame('2026-06', $def['passos'][0]['base']);
        $this->assertSame('2026-10', $def['passos'][0]['referencia']);
        $this->assertSame('DEFASADA', $def['passos'][0]['janela']);
        $this->assertSame('2026-08', $niv['passos'][0]['base']);
    }

    public function test_sem_defasagem_as_duas_janelas_sao_iguais()
    {
        $this->variacoes(['2026-09' => 0.40, '2026-10' => 0.20, '2026-11' => 0.90, '2026-12' => 0.10]);
        $rec = $this->rec('2026-12-10');
        $a = $this->calc($this->regra(['indice_apos' => 'VAR', 'janela_fase2' => 'DEFASADA']), $rec, '2026-08-07');
        $b = $this->calc($this->regra(['indice_apos' => 'VAR', 'janela_fase2' => 'NIVEL_EVENTO']), $rec, '2026-08-07');
        $this->assertSame($a['fator'], $b['fator']);
        $this->assertEqualsWithDelta(1.004 * 1.002 * 1.009 * 1.001, $a['fator'], 1e-7);
    }

    // ------------------------------------------------------------------ 4. piso zero

    public function test_piso_zero_ignora_mes_negativo_e_preserva_a_variacao_publicada_na_memoria()
    {
        $this->variacoes(['2026-09' => 0.40, '2026-10' => -1.20, '2026-11' => 0.90, '2026-12' => 0.10]);
        $rec = $this->rec('2026-12-10');
        $livre = $this->calc($this->regra(['indice_apos' => 'VAR']), $rec, '2026-08-07');
        $piso = $this->calc($this->regra(['indice_apos' => 'VAR', 'piso_zero' => 1]), $rec, '2026-08-07');
        $this->assertEqualsWithDelta(1.004 * 0.988 * 1.009 * 1.001, $livre['fator'], 1e-7);
        $this->assertEqualsWithDelta(1.004 * 1.000 * 1.009 * 1.001, $piso['fator'], 1e-7);
        $v = $piso['passos'][0]['variacoes'];
        $this->assertSame(-1.2, $v[1]['percentual']);           // o índice publicado não é alterado
        $this->assertSame(0.0, $v[1]['aplicado']);
        $this->assertTrue($v[1]['piso']);
        $this->assertGreaterThan($livre['valor_atualizado'], $piso['valor_atualizado']);
    }

    public function test_piso_zero_em_numero_indice_vale_mes_a_mes()
    {
        $this->niveis(['2026-08' => 3000, '2026-09' => 3150, '2026-10' => 3100, '2026-11' => 3255, '2026-12' => 3300]);
        $f = app(ComIndiceService::class);
        $livre = $f->fator('NIV', '2026-08', '2026-12', false); $piso = $f->fator('NIV', '2026-08', '2026-12', true);
        $this->assertEqualsWithDelta(3300 / 3000, $livre['fator'], 1e-9);
        $this->assertEqualsWithDelta((3150 / 3000) * 1.0 * (3255 / 3100) * (3300 / 3255), $piso['fator'], 1e-9);
        $this->assertTrue($piso['passos'][1]['piso']);
    }

    // ------------------------------------------------------------------ 4. transição pós-chaves

    public function test_transicao_por_vencimento_ou_por_cobranca()
    {
        $this->variacoes(['2026-09' => 0.40, '2026-10' => 0.20, '2026-11' => 0.90, '2026-12' => 0.10]);
        $rec = $this->rec('2026-07-10');                                   // venceu antes do evento (07/08)
        $r = ['indice_apos' => 'VAR'];
        $porVenc = $this->calc($this->regra($r + ['transicao_pos_chaves' => 'VENCIMENTO']), $rec, '2026-08-07');
        $porCobr = $this->calc($this->regra($r + ['transicao_pos_chaves' => 'COBRANCA']), $rec, '2026-08-07');
        $this->assertSame('FASE1', $porVenc['fase']);
        $this->assertSame(1.0, $porVenc['fator']);
        $this->assertSame('FASE2', $porCobr['fase']);
        $this->assertEqualsWithDelta(1.004 * 1.002 * 1.009 * 1.001, $porCobr['fator'], 1e-7);
    }

    public function test_padrao_e_vencimento_e_valor_invalido_cai_no_padrao()
    {
        $o = $this->motor()->opcoes($this->regra());
        $this->assertSame(['piso_zero' => false, 'transicao' => 'VENCIMENTO', 'janela' => 'DEFASADA', 'mora' => 'SIMPLES', 'futuras' => false], $o);
        $x = $this->motor()->opcoes($this->regra(['transicao_pos_chaves' => 'XX', 'janela_fase2' => 'YY', 'mora_modalidade' => 'ZZ', 'piso_zero' => 1, 'corrige_futuras' => 1]));
        $this->assertSame(['piso_zero' => true, 'transicao' => 'VENCIMENTO', 'janela' => 'DEFASADA', 'mora' => 'SIMPLES', 'futuras' => true], $x);
    }

    // ------------------------------------------------------------------ 4. mora

    public function test_mora_composta_por_dia_ou_simples()
    {
        $rec = $this->rec('2026-12-20');                                   // 11 dias de atraso em 31/12
        $s = $this->calc($this->regra(['mora_pct_mes' => 1, 'multa_pct' => 2]), $rec, null);
        $c = $this->calc($this->regra(['mora_pct_mes' => 1, 'multa_pct' => 2, 'mora_modalidade' => 'COMPOSTA']), $rec, null);
        $this->assertSame(366.67, $s['mora']);
        $this->assertSame(round(100000 * (pow(1.01, 11 / 30) - 1), 2), $c['mora']);
        $this->assertSame(2000.0, $s['multa']);
        $this->assertSame(2000.0, $c['multa']);
        $this->assertSame('COMPOSTA', $c['opcoes']['mora']);
    }

    // ------------------------------------------------------------------ 4. parcelas futuras

    public function test_parcela_a_vencer_so_e_corrigida_ate_a_data_quando_o_contrato_pede()
    {
        $this->niveis(['2026-06' => 3000, '2026-12' => 3150, '2027-03' => 3300]);
        $rec = $this->rec('2027-03-10');
        $r = ['indice_ate' => 'NIV', 'multa_pct' => 2, 'mora_pct_mes' => 1];
        $padrao = $this->calc($this->regra($r), $rec, null);
        $fut = $this->calc($this->regra($r + ['corrige_futuras' => 1]), $rec, null);
        $this->assertEqualsWithDelta(1.10, $padrao['fator'], 1e-9);        // comportamento anterior: corrige até o vencimento
        $this->assertEqualsWithDelta(1.05, $fut['fator'], 1e-9);           // corrige até a data de referência
        $this->assertSame(105000.0, $fut['valor_atualizado']);
        $this->assertSame(0.0, $fut['multa']);                             // a vencer não tem multa nem mora
        $this->assertSame(0.0, $fut['mora']);
    }

    // ------------------------------------------------------------------ 2. renegociação

    public function test_renegociada_sem_indice_proprio_nao_recebe_correcao_do_contrato_original()
    {
        $this->niveis(['2026-06' => 3000, '2026-11' => 3200, '2026-12' => 3300]);
        $r = $this->regra(['indice_ate' => 'NIV']);
        $normal = $this->calc($r, $this->rec('2026-12-10'), null);
        $reneg = $this->calc($r, $this->rec('2026-12-10', 100000.00, ['reneg_base' => '2026-11', 'indice' => null]), null);
        $this->assertEqualsWithDelta(1.10, $normal['fator'], 1e-9);
        $this->assertSame(1.0, $reneg['fator']);
        $this->assertSame(0.0, $reneg['correcao']);
        $this->assertSame(100000.0, $reneg['valor_atualizado']);
        $this->assertSame('2026-11', $reneg['passos'][0]['renegociada']['data_base']);
    }

    public function test_renegociada_com_indice_proprio_corrige_so_a_partir_da_data_base_da_renegociacao()
    {
        $this->niveis(['2026-06' => 3000, '2026-11' => 3200, '2026-12' => 3300]);
        $r = $this->regra(['indice_ate' => 'NIV']);
        $x = $this->calc($r, $this->rec('2026-12-10', 100000.00, ['reneg_base' => '2026-11', 'indice' => 'NIV']), null);
        $this->assertEqualsWithDelta(3300 / 3200, $x['fator'], 1e-9);
        $y = $this->calc($r, $this->rec('2026-12-10', 100000.00, ['reneg_base' => '2026-11', 'indice' => 'Sem correção']), null);
        $this->assertSame(1.0, $y['fator']);
    }

    public function test_renegociada_depois_do_evento_nao_recebe_os_juros_adicionais_do_contrato()
    {
        $this->variacoes(['2026-09' => 0.40, '2026-10' => 0.20, '2026-11' => 0.90, '2026-12' => 0.10]);
        $r = $this->regra(['indice_apos' => 'VAR', 'juros_pct' => 0.5, 'juros_modalidade' => 'COMPOSTO']);
        $normal = $this->calc($r, $this->rec('2026-12-10'), '2026-08-07');
        $reneg = $this->calc($r, $this->rec('2026-12-10', 100000.00, ['reneg_base' => '2026-11', 'indice' => null]), '2026-08-07');
        $this->assertGreaterThan(0, $normal['juros']);
        $this->assertSame(0.0, $reneg['juros']);
        $this->assertSame(100000.0, $reneg['valor_atualizado']);
    }

    // ------------------------------------------------------------------ 1. pagamento parcial

    public function test_pagamento_parcial_corrige_so_o_saldo_residual()
    {
        $this->niveis(['2026-06' => 3000, '2026-09' => 3150, '2026-12' => 3300]);
        $r = $this->regra(['indice_ate' => 'NIV', 'corrige_futuras' => 1]);
        // 30/09: devido = 100.000 x 3150/3000 = 105.000; pagou 52.500 (metade) -> amortiza metade do nominal
        $rec = $this->rec('2026-12-10', 100000.00, ['valor_recebido' => 52500, 'amortizacoes' => [['data' => '2026-09-30', 'valor' => 52500]]]);
        $x = $this->calc($r, $rec, null);
        $this->assertSame(50000.0, $x['saldo_nominal']);
        $this->assertSame(100000.0, $x['valor_original']);                 // o valor original da parcela nunca muda
        $this->assertSame(55000.0, $x['valor_atualizado']);                // 50.000 x 3300/3000
        $this->assertSame(52500.0, $x['abatimentos']);
        $this->assertSame(0.5, $x['passos'][0]['pagamento_parcial']['fracao']);
        $this->assertSame([], $x['pendencias']);
        // consumidores (saldo bruto = atualizado + abatimentos - quitado) continuam coerentes
        $this->assertSame(55000.0, round($x['valor_atualizado'] + $x['abatimentos'] - 52500, 2));
        // o abatimento nominal antigo deixaria 110.000 - 52.500 = 57.500 (cobra a mais)
        $this->assertLessThan(57500.0, $x['valor_atualizado']);
    }

    public function test_dois_pagamentos_parciais_e_quitacao_zera_o_saldo()
    {
        $this->niveis(['2026-06' => 3000, '2026-09' => 3150, '2026-11' => 3200, '2026-12' => 3300]);
        $r = $this->regra(['indice_ate' => 'NIV', 'corrige_futuras' => 1]);
        $am = [['data' => '2026-09-30', 'valor' => 52500], ['data' => '2026-11-30', 'valor' => 26666.67]];   // 2o: devido = 50.000 x 3200/3000 = 53.333,33 (metade)
        $x = $this->calc($r, $this->rec('2026-12-10', 100000.00, ['valor_recebido' => 79166.67, 'amortizacoes' => $am]), null);
        $this->assertEqualsWithDelta(25000.0, $x['saldo_nominal'], 0.01);
        $this->assertEqualsWithDelta(27500.0, $x['valor_atualizado'], 0.02);
        $quit = $this->calc($r, $this->rec('2026-12-10', 100000.00, ['valor_recebido' => 105000, 'amortizacoes' => [['data' => '2026-09-30', 'valor' => 105000]]]), null);
        $this->assertSame(0.0, $quit['saldo_nominal']);
        $this->assertSame(0.0, $quit['valor_atualizado']);
    }

    public function test_pagamento_depois_da_data_de_referencia_nao_conta()
    {
        $this->niveis(['2026-06' => 3000, '2026-09' => 3150, '2026-12' => 3300]);
        $r = $this->regra(['indice_ate' => 'NIV', 'corrige_futuras' => 1]);
        $x = $this->calc($r, $this->rec('2026-12-10', 100000.00, ['valor_recebido' => 0, 'amortizacoes' => [['data' => '2027-02-01', 'valor' => 50000]]]), null);
        $this->assertSame(100000.0, $x['saldo_nominal']);
        $this->assertSame(110000.0, $x['valor_atualizado']);
    }

    public function test_recebimento_parcial_sem_composicao_fica_pendente_e_nao_vira_definitivo()
    {
        $this->niveis(['2026-06' => 3000, '2026-12' => 3300]);
        $r = $this->regra(['indice_ate' => 'NIV']);
        $x = $this->calc($r, $this->rec('2026-12-10', 100000.00, ['valor_recebido' => 50000]), null);
        $this->assertNotEmpty($x['pendencias']);
        $this->assertStringContainsString('recebimento parcial sem data', $x['pendencias'][0]);
        $this->assertSame(60000.0, $x['valor_atualizado']);                // simulação mantém o abatimento nominal, mas não é definitiva
    }

    public function test_pagamentos_registrados_que_nao_batem_com_o_recebido_ficam_pendentes()
    {
        $this->niveis(['2026-06' => 3000, '2026-09' => 3150, '2026-12' => 3300]);
        $r = $this->regra(['indice_ate' => 'NIV', 'corrige_futuras' => 1]);
        $x = $this->calc($r, $this->rec('2026-12-10', 100000.00, ['valor_recebido' => 40000, 'amortizacoes' => [['data' => '2026-09-30', 'valor' => 52500]]]), null);
        $this->assertNotEmpty($x['pendencias']);
        $this->assertStringContainsString('diferem do recebido', $x['pendencias'][0]);
    }

    public function test_na_transicao_a_fase_1_termina_com_a_mesma_defasagem_da_fase_1()
    {
        // índice em número-índice com defasagem de 1 mês na fase 1 (ex.: INCC): o último nível da fase 1 é o de (mês do evento - 1)
        $this->niveis(['2026-03' => 1000, '2026-06' => 1050, '2026-07' => 1060, '2026-08' => 1100]);
        $this->variacoes(['2026-09' => 0.40, '2026-10' => 0.20]);
        $r = ['indice_ate' => 'NIV', 'competencia_base' => '2026-03', 'defasagem_meses' => 1, 'indice_apos' => 'VAR'];
        $def = $this->calc($this->regra($r + ['janela_fase2' => 'DEFASADA']), $this->rec('2026-10-10'), '2026-08-07', '2026-10-31');
        $niv = $this->calc($this->regra($r + ['janela_fase2' => 'NIVEL_EVENTO']), $this->rec('2026-10-10'), '2026-08-07', '2026-10-31');
        $this->assertSame('2026-07', $def['passos'][0]['referencia']);
        $this->assertEqualsWithDelta((1060 / 1000) * 1.004 * 1.002, $def['fator'], 1e-7);
        $this->assertSame('2026-08', $niv['passos'][0]['referencia']);      // comportamento anterior preservado
        $this->assertEqualsWithDelta((1100 / 1000) * 1.004 * 1.002, $niv['fator'], 1e-7);
    }

    // ------------------------------------------------------------------ carregador do calcular(): renegociação e pagamentos vindos do banco

    public function test_calcular_le_a_renegociacao_e_os_pagamentos_confirmados_do_banco()
    {
        $this->niveis(['2026-06' => 3000, '2026-09' => 3150, '2026-11' => 3200, '2026-12' => 3300]);
        Schema::create('com_reajuste_regras', function ($t) {
            $t->increments('id'); $t->integer('contrato_id'); $t->integer('versao')->default(1); $t->string('situacao')->default('VIGENTE'); $t->string('indice_ate')->nullable(); $t->string('competencia_base')->nullable(); $t->string('periodicidade')->default('MENSAL');
            $t->integer('defasagem_meses')->default(0); $t->string('proporcionalidade')->default('NENHUMA'); $t->string('arredondamento')->default('CENTAVOS'); $t->string('indice_apos')->nullable(); $t->integer('defasagem2_meses')->default(0);
            $t->decimal('juros_pct', 8, 4)->default(0); $t->string('juros_base')->default('MENSAL'); $t->string('juros_modalidade')->nullable(); $t->integer('validada_juridico')->default(1); $t->decimal('multa_pct', 8, 4)->default(0); $t->decimal('mora_pct_mes', 8, 4)->default(0);
            $t->string('indice_pendente')->default('BLOQUEAR'); $t->integer('piso_zero')->default(0); $t->string('transicao_pos_chaves')->default('VENCIMENTO'); $t->string('janela_fase2')->default('DEFASADA'); $t->string('mora_modalidade')->default('SIMPLES'); $t->integer('corrige_futuras')->default(0);
        });
        Schema::create('com_reajuste_eventos', function ($t) { $t->increments('id'); $t->integer('contrato_id'); $t->string('data_evento'); });
        Schema::create('com_renegociacoes', function ($t) { $t->increments('id'); $t->string('data_base'); });
        Schema::create('fin_baixas', function ($t) { $t->increments('id'); $t->string('situacao')->default('CONFIRMADA'); $t->string('data_pagamento'); });
        Schema::create('fin_baixas_vinculos', function ($t) { $t->increments('id'); $t->integer('baixa_id'); $t->integer('parcela_id'); $t->string('tipo')->default('BAIXA'); $t->integer('ativo')->nullable(); $t->decimal('valor_total', 16, 2)->default(0); });
        $this->db->table('com_reajuste_regras')->insert(['contrato_id' => 1, 'indice_ate' => 'NIV', 'competencia_base' => '2026-06', 'corrige_futuras' => 1]);
        $this->db->table('com_renegociacoes')->insert(['id' => 5, 'data_base' => '2026-11-20']);
        $base = ['emp_id' => 152, 'contrato_id' => 1, 'tipo' => 'PARCELA', 'situacao' => 'ABERTA', 'valor_recebido' => 0];
        $this->db->table('com_recebiveis')->insert($base + ['id' => 1, 'ordem' => 1, 'vencimento' => '2026-12-10', 'valor_original' => 100000]);                                  // normal
        $this->db->table('com_recebiveis')->insert($base + ['id' => 2, 'ordem' => 2, 'vencimento' => '2026-12-10', 'valor_original' => 100000, 'reneg_id' => 5, 'indice' => null]); // renegociada
        $this->db->table('com_recebiveis')->insert(['id' => 3, 'ordem' => 3, 'vencimento' => '2026-12-10', 'valor_original' => 100000, 'valor_recebido' => 52500] + $base);       // parcial
        $this->db->table('fin_receber')->insert(['id' => 1, 'origem_tipo' => 'CONTRATO', 'origem_id' => 1, 'chave' => 'c1', 'emp_id' => 152, 'contrato_id' => 1]);
        $this->db->table('fin_receber_parcelas')->insert(['id' => 30, 'receber_id' => 1, 'origem_tipo' => 'RECEBIVEL', 'origem_id' => 3, 'chave' => 'p3', 'recebivel_id' => 3, 'ordem' => 3, 'tipo' => 'PARCELA', 'valor_original' => 100000, 'valor_devido' => 100000]);
        $this->db->table('fin_baixas')->insert(['id' => 1, 'situacao' => 'CONFIRMADA', 'data_pagamento' => '2026-09-30']);
        $this->db->table('fin_baixas')->insert(['id' => 2, 'situacao' => 'ESTORNADA', 'data_pagamento' => '2026-10-15']);
        $this->db->table('fin_baixas_vinculos')->insert(['baixa_id' => 1, 'parcela_id' => 30, 'tipo' => 'BAIXA', 'ativo' => 1, 'valor_total' => 52500]);
        $this->db->table('fin_baixas_vinculos')->insert(['baixa_id' => 2, 'parcela_id' => 30, 'tipo' => 'BAIXA', 'ativo' => null, 'valor_total' => 9999]);       // estornada: não conta
        $x = $this->motor()->calcular(152, 1, '2026-12-31', false);
        $por = []; foreach ($x['parcelas'] as $p) { $por[$p['recebivel_id']] = $p; }
        $this->assertSame(110000.0, $por[1]['valor_atualizado']);                 // desde a data-base do contrato
        $this->assertSame(100000.0, $por[2]['valor_atualizado']);                 // renegociada: sem dupla correção
        $this->assertSame(55000.0, $por[3]['valor_atualizado']);                  // saldo residual corrigido
        $this->assertSame(52500.0, $por[3]['abatimentos']);
        $this->assertSame([], $x['pendencias']);
        $this->assertSame('2026-11', $por[2]['passos'][0]['renegociada']['data_base']);
    }

    // ------------------------------------------------------------------ 5. preservação

    public function test_sem_opcoes_novas_e_janela_nivel_evento_o_resultado_e_o_do_motor_anterior()
    {
        $this->niveis(['2026-06' => 3000, '2026-08' => 3100, '2026-12' => 3300]);
        $this->variacoes(['2026-09' => 0.40, '2026-10' => 0.20, '2026-11' => 0.90, '2026-12' => 0.10]);
        $r = $this->regra(['indice_ate' => 'NIV', 'indice_apos' => 'VAR', 'defasagem2_meses' => 0, 'janela_fase2' => 'NIVEL_EVENTO', 'juros_pct' => 0.5, 'juros_modalidade' => 'SIMPLES', 'multa_pct' => 2, 'mora_pct_mes' => 1]);
        $x = $this->calc($r, $this->rec('2026-12-20'), '2026-08-07');
        $f = (3100 / 3000) * (1.004 * 1.002 * 1.009 * 1.001);
        $corr = round(100000 * ($f - 1), 2); $corrigido = round(100000 + $corr, 2); $juros = round($corrigido * 0.005 * 4, 2);
        $this->assertSame($corr, $x['correcao']);
        $this->assertSame($juros, $x['juros']);
        $this->assertSame(round(($corrigido + $juros) * 0.02, 2), $x['multa']);
        $this->assertSame(round(($corrigido + $juros) * 0.01 * 11 / 30, 2), $x['mora']);
        $this->assertSame(100000.0, $x['valor_original']);
        $this->assertSame('FASE2', $x['fase']);
        $this->assertArrayHasKey('opcoes', $x);                           // a memória registra as opções usadas
    }
}
