<?php

namespace Tests\Unit;

use App\Services\Financeiro\FinBaixaService;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Schema;

/** Fase 4A: fin_baixas e fin_baixas_vinculos em modo sombra. SQLite em memória; nunca toca os MySQL nem o fluxo real. */
class FinBaixaFase4ATest extends FinReceberTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('fin_baixas', function ($t) {
            $t->increments('id'); $t->string('chave', 80)->unique(); $t->string('hash', 64); $t->string('tipo', 8)->default('BAIXA'); $t->integer('baixa_origem_id')->nullable()->unique();
            $t->string('modo', 8)->default('SOMBRA'); $t->string('origem_tipo', 14)->default('MANUAL'); $t->integer('emp_id'); $t->date('data_pagamento');
            foreach (['principal', 'correcao', 'juros', 'multa', 'desconto', 'nao_decomposto', 'valor_total'] as $c) { $t->decimal($c, 16, 2)->default(0); }
            $t->string('situacao', 10)->default('CONFIRMADA'); $t->text('justificativa')->nullable(); $t->integer('versao')->default(1); $t->integer('usuario_id')->nullable(); $t->string('usuario')->nullable(); $t->timestamps();
        });
        Schema::create('fin_baixas_vinculos', function ($t) {
            $t->increments('id'); $t->integer('baixa_id'); $t->integer('parcela_id'); $t->string('tipo', 8)->default('BAIXA');
            foreach (['principal', 'correcao', 'juros', 'multa', 'desconto', 'nao_decomposto', 'valor_total'] as $c) { $t->decimal($c, 16, 2)->default(0); }
            $t->decimal('saldo_antes', 16, 2); $t->decimal('saldo_depois', 16, 2); $t->integer('fluxo_n_original')->nullable(); $t->integer('fluxo_n_pago')->nullable(); $t->integer('fluxo_n_residual')->nullable();
            $t->integer('ativo')->nullable(); $t->integer('vinculo_origem_id')->nullable()->unique(); $t->timestamps();
            $t->unique(['baixa_id', 'parcela_id']); $t->unique(['fluxo_n_pago', 'ativo']); $t->unique(['fluxo_n_residual', 'ativo']);
        });
        Schema::create('fluxo', function ($t) { $t->increments('N'); $t->double('Valor')->default(0); $t->date('DataPagto')->nullable(); $t->double('ValorPagto')->nullable(); $t->double('valor_correcao')->nullable(); $t->double('valor_juros')->nullable(); $t->string('Dpl')->nullable(); });
    }

    private function bx(): FinBaixaService { return new FinBaixaService(); }

    /** Contrato 1 com duas parcelas (1.000 e 500) já espelhadas no financeiro: parcelas 1 e 2. */
    private function parcelas(): void
    {
        $this->recebivel(1, 1000.00); $this->recebivel(2, 500.00);
        $this->svc()->sincronizarContrato(152, 1);
    }

    private function fluxo(int $n, float $valor, ?string $pago = null, ?float $vp = null, array $x = []): void
    {
        $this->db->table('fluxo')->insert($x + ['N' => $n, 'Valor' => $valor, 'DataPagto' => $pago, 'ValorPagto' => $vp]);
    }

    private function item(int $pid, string $principal, array $x = []): array { return $x + ['parcela_id' => $pid, 'principal' => $principal]; }

    private function pedido(string $chave, array $itens, string $data = '2027-01-12'): array { return ['chave' => $chave, 'data_pagamento' => $data, 'itens' => $itens]; }

    private function erro(callable $f): string
    {
        try { $f(); } catch (TerrenoException $e) { return implode(' ', $e->erros()); }
        $this->fail('Esperava TerrenoException.');
    }

    private function cont(): array
    {
        return ['baixas' => $this->db->table('fin_baixas')->count(), 'vinc' => $this->db->table('fin_baixas_vinculos')->count(),
            'hist' => $this->db->table('com_historicos')->where('entidade', 'FIN_BAIXA')->count()];
    }

    public function test_baixa_total_separa_componentes_sem_tocar_no_fluxo_nem_no_espelho()
    {
        $this->parcelas(); $this->fluxo(5001, 1000, '2027-01-12', 1025);
        $fluxoAntes = $this->db->table('fluxo')->get()->toArray(); $parcAntes = $this->db->table('fin_receber_parcelas')->get()->toArray(); $recAntes = $this->contagens();
        $r = $this->bx()->registrarBaixa(152, $this->pedido('teste-total-0001', [$this->item(1, '1000.00', ['juros' => '20', 'multa' => '10', 'desconto' => '5', 'fluxo_n_pago' => 5001])]));
        $this->assertFalse($r['repetida']); $this->assertSame('1025.00', $r['valor_total']);
        $v = $this->db->table('fin_baixas_vinculos')->first();
        $this->assertSame(['1000.00', '0.00', '20.00', '10.00', '5.00', '1025.00'], [(string) number_format($v->principal, 2, '.', ''), number_format($v->correcao, 2, '.', ''), number_format($v->juros, 2, '.', ''), number_format($v->multa, 2, '.', ''), number_format($v->desconto, 2, '.', ''), number_format($v->valor_total, 2, '.', '')]);
        $this->assertSame('1000.00', number_format($v->saldo_antes, 2, '.', '')); $this->assertSame('0.00', number_format($v->saldo_depois, 2, '.', ''));
        $this->assertSame(5001, (int) $v->fluxo_n_pago); $this->assertSame(5001, (int) $v->fluxo_n_original); $this->assertSame(1, (int) $v->ativo);
        $b = $this->db->table('fin_baixas')->first(); $this->assertSame('SOMBRA', $b->modo); $this->assertSame('CONFIRMADA', $b->situacao); $this->assertSame('1025.00', number_format($b->valor_total, 2, '.', ''));
        $this->assertEquals($fluxoAntes, $this->db->table('fluxo')->get()->toArray(), 'o fluxo não pode mudar');
        $this->assertEquals($parcAntes, $this->db->table('fin_receber_parcelas')->get()->toArray(), 'o espelho do Comercial não pode mudar');
        $this->assertEquals($recAntes, $this->contagens(), 'com_recebiveis e com_contratos não podem mudar');
    }

    public function test_baixas_parciais_acumulam_e_o_excesso_de_principal_e_recusado()
    {
        $this->parcelas();
        $this->bx()->registrarBaixa(152, $this->pedido('teste-parc-0001', [$this->item(1, '400.00')]));
        $r2 = $this->bx()->registrarBaixa(152, $this->pedido('teste-parc-0002', [$this->item(1, '350.00')]));
        $this->assertSame([1], $r2['parciais'], 'ainda sobra saldo na parcela 1');
        $v2 = $this->db->table('fin_baixas_vinculos')->orderByDesc('id')->first();
        $this->assertSame(['600.00', '250.00'], [number_format($v2->saldo_antes, 2, '.', ''), number_format($v2->saldo_depois, 2, '.', '')]);
        $m = $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-parc-0003', [$this->item(1, '250.01')])); });
        $this->assertStringContainsString('maior que o saldo em aberto', $m);
        $this->bx()->registrarBaixa(152, $this->pedido('teste-parc-0004', [$this->item(1, '250.00')]));
        $e = $this->bx()->extrato(152, 1);
        $this->assertSame('1000.00', $e['principal_baixado']); $this->assertSame('0.00', $e['saldo_principal']); $this->assertCount(3, $e['baixas']);
    }

    public function test_baixa_multipla_liga_varias_parcelas_a_uma_baixa()
    {
        $this->parcelas();
        $r = $this->bx()->registrarBaixa(152, $this->pedido('teste-mult-0001', [$this->item(1, '1000.00', ['correcao' => '30']), $this->item(2, '200.00', ['juros' => '5'])]));
        $this->assertSame('1235.00', $r['valor_total']);
        $this->assertSame(1, $this->db->table('fin_baixas')->count()); $this->assertSame(2, $this->db->table('fin_baixas_vinculos')->count());
        $this->assertSame([2], $r['parciais']);
        $e = $this->bx()->extrato(152, 2); $this->assertSame('300.00', $e['saldo_principal']);
        $erro = $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-mult-0002', [$this->item(1, '1.00'), $this->item(1, '2.00')])); });
        $this->assertStringContainsString('mais de uma vez', $erro);
    }

    public function test_repeticao_da_operacao_nao_grava_de_novo_e_chave_com_conteudo_diferente_e_recusada()
    {
        $this->parcelas();
        $p = $this->pedido('teste-idem-0001', [$this->item(1, '300.00')]);
        $a = $this->bx()->registrarBaixa(152, $p); $antes = $this->cont();
        $b = $this->bx()->registrarBaixa(152, $p);
        $this->assertTrue($b['repetida']); $this->assertSame($a['baixa_id'], $b['baixa_id']); $this->assertSame($antes, $this->cont(), 'repetir não grava baixa, vínculo nem auditoria');
        $m = $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-idem-0001', [$this->item(1, '301.00')])); });
        $this->assertStringContainsString('conteúdo diferente', $m); $this->assertSame($antes, $this->cont());
        $this->assertStringContainsString('chave da operação', $this->erro(function () { $this->bx()->registrarBaixa(152, ['chave' => 'x', 'data_pagamento' => '2027-01-01', 'itens' => [$this->item(1, '1')]]); }));
    }

    public function test_estorno_cria_nova_baixa_libera_saldo_e_linha_do_fluxo_e_e_idempotente()
    {
        $this->parcelas(); $this->fluxo(5001, 1000, '2027-01-12', 1000);
        $r = $this->bx()->registrarBaixa(152, $this->pedido('teste-est-0001', [$this->item(1, '1000.00', ['fluxo_n_pago' => 5001])]));
        $this->assertStringContainsString('já pertence a outra baixa ativa', $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-est-0002', [$this->item(2, '10.00', ['fluxo_n_pago' => 5001])])); }));
        $this->assertStringContainsString('justificativa', $this->erro(function () use ($r) { $this->bx()->estornar(152, $r['baixa_id'], 'x'); }));
        $e = $this->bx()->estornar(152, $r['baixa_id'], 'Pagamento lançado na parcela errada');
        $this->assertFalse($e['repetida']);
        $o = $this->db->table('fin_baixas')->find($r['baixa_id']); $es = $this->db->table('fin_baixas')->find($e['estorno_id']);
        $this->assertSame('ESTORNADA', $o->situacao); $this->assertSame('ESTORNO', $es->tipo); $this->assertSame($o->id, (int) $es->baixa_origem_id);
        $this->assertSame('1000.00', number_format($es->valor_total, 2, '.', ''));
        $this->assertNull($this->db->table('fin_baixas_vinculos')->where('baixa_id', $r['baixa_id'])->value('ativo'));
        $ve = $this->db->table('fin_baixas_vinculos')->where('baixa_id', $e['estorno_id'])->first();
        $this->assertSame(['0.00', '1000.00'], [number_format($ve->saldo_antes, 2, '.', ''), number_format($ve->saldo_depois, 2, '.', '')]);
        $this->assertSame('1000.00', $this->bx()->extrato(152, 1)['saldo_principal']);
        $antes = $this->cont(); $de = $this->bx()->estornar(152, $r['baixa_id'], 'Repetido');
        $this->assertTrue($de['repetida']); $this->assertSame($antes, $this->cont());
        $this->assertStringContainsString('já é um estorno', $this->erro(function () use ($e) { $this->bx()->estornar(152, $e['estorno_id'], 'Estorno do estorno'); }));
        // a linha do fluxo volta a ficar livre e a mesma parcela pode ser baixada de novo
        $n = $this->bx()->registrarBaixa(152, $this->pedido('teste-est-0003', [$this->item(1, '1000.00', ['fluxo_n_pago' => 5001])]));
        $this->assertFalse($n['repetida']); $this->assertTrue($this->bx()->conferir(152)['ok']);
    }

    public function test_linha_residual_so_e_ligada_com_origem_comprovada()
    {
        $this->parcelas(); $this->fluxo(5001, 400, '2027-01-12', 400); $this->fluxo(9001, 600); $this->fluxo(9002, 599); $this->fluxo(9003, 600, '2027-01-02', 600); $this->fluxo(9004, 600);
        $this->assertStringContainsString('sem origem comprovada', $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-res-0001', [$this->item(1, '400.00', ['fluxo_n_pago' => 5001, 'fluxo_n_residual' => 9002])])); }));
        $this->assertStringContainsString('já está baixada', $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-res-0002', [$this->item(1, '400.00', ['fluxo_n_pago' => 5001, 'fluxo_n_residual' => 9003])])); }));
        $this->assertStringContainsString('não existe no fluxo', $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-res-0003', [$this->item(1, '400.00', ['fluxo_n_pago' => 5001, 'fluxo_n_residual' => 9999])])); }));
        $this->assertSame(0, $this->db->table('fin_baixas')->count());
        $this->bx()->registrarBaixa(152, $this->pedido('teste-res-0004', [$this->item(1, '400.00', ['fluxo_n_pago' => 5001, 'fluxo_n_residual' => 9001])]));
        $v = $this->db->table('fin_baixas_vinculos')->first(); $this->assertSame([5001, 9001], [(int) $v->fluxo_n_pago, (int) $v->fluxo_n_residual]);
        $this->assertStringContainsString('já pertence a outra baixa ativa', $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-res-0005', [$this->item(2, '10.00', ['fluxo_n_residual' => 9001])])); }));
    }

    public function test_residual_com_mesmo_valor_mas_outra_identidade_nao_e_ligada()
    {
        $this->parcelas(); $this->fluxo(5001, 400, '2027-01-12', 400, ['Dpl' => 'C1/1']); $this->fluxo(9001, 600, null, null, ['Dpl' => 'C1/7']); $this->fluxo(9002, 600, null, null, ['Dpl' => 'C1/1']);
        $this->assertStringContainsString('diverge da linha paga em Dpl', $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-id-0001', [$this->item(1, '400.00', ['fluxo_n_pago' => 5001, 'fluxo_n_residual' => 9001])])); }));
        $this->assertStringContainsString('junto com a linha paga', $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-id-0002', [$this->item(1, '400.00', ['fluxo_n_residual' => 9002])])); }));
        $this->assertSame(0, $this->db->table('fin_baixas')->count());
        $this->bx()->registrarBaixa(152, $this->pedido('teste-id-0003', [$this->item(1, '400.00', ['fluxo_n_pago' => 5001, 'fluxo_n_residual' => 9002])]));
        $this->assertSame(9002, (int) $this->db->table('fin_baixas_vinculos')->value('fluxo_n_residual'));
    }

    public function test_linha_paga_precisa_existir_e_estar_baixada_no_fluxo()
    {
        $this->parcelas(); $this->fluxo(5001, 1000);
        $this->assertStringContainsString('não está baixado', $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-pag-0001', [$this->item(1, '1000.00', ['fluxo_n_pago' => 5001])])); }));
        $this->assertStringContainsString('não existe no fluxo', $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-pag-0002', [$this->item(1, '1000.00', ['fluxo_n_pago' => 7777])])); }));
        $this->assertSame(0, $this->db->table('fin_baixas')->count());
    }

    public function test_falha_simulada_depois_de_gravar_desfaz_a_baixa_inteira()
    {
        $this->parcelas(); $this->fluxo(5001, 1000, '2027-01-12', 1000);
        $antes = $this->cont();
        // duas parcelas apontando para a mesma linha paga: a validação por banco passa nas duas, e a chave única estoura DEPOIS do 1º vínculo já gravado
        try {
            $this->bx()->registrarBaixa(152, $this->pedido('teste-falha-0001', [$this->item(1, '100.00', ['fluxo_n_pago' => 5001]), $this->item(2, '100.00', ['fluxo_n_pago' => 5001])]));
            $this->fail('Esperava falha.');
        } catch (\Throwable $e) { $this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e); }
        $this->assertSame($antes, $this->cont(), 'a falha depois de gravar desfaz baixa, vínculos e auditoria');
        $this->assertSame(1, $this->db->table('fluxo')->where('N', 5001)->count());
        $this->bx()->registrarBaixa(152, $this->pedido('teste-falha-0001', [$this->item(1, '100.00', ['fluxo_n_pago' => 5001])]));
        $this->assertSame(1, $this->db->table('fin_baixas')->count(), 'a mesma chave pode ser reusada: nada ficou preso');
    }

    public function test_centro_de_custo_invalido_bloqueia_antes_de_gravar()
    {
        $this->parcelas();
        foreach ([0, 2905] as $ca) {
            $this->db->table('emp_empreendimentos')->where('id', 152)->update(['ca_cod' => $ca]);
            $this->assertNotSame('', $this->erro(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-ca-0001', [$this->item(1, '10.00')])); }));
        }
        $this->assertSame(['baixas' => 0, 'vinc' => 0, 'hist' => 0], $this->cont());
    }

    public function test_permissao_por_acao_e_por_empreendimento()
    {
        $this->parcelas(); $this->usuarioComum(5, ['fin_baixa_ver'], [152]);
        $this->assertSame(403, $this->codigo(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-perm-0001', [$this->item(1, '10.00')])); }));
        $this->assertSame(403, $this->codigo(function () { $this->bx()->estornar(152, 1, 'sem permissão'); }));
        $this->assertSame(403, $this->codigo(function () { $this->bx()->capturarDoLegado(152); }));
        $this->assertIsArray($this->bx()->conferir(152));
        $this->usuarioComum(6, ['fin_baixa_registrar'], [999]);
        $this->assertSame(403, $this->codigo(function () { $this->bx()->registrarBaixa(152, $this->pedido('teste-perm-0002', [$this->item(1, '10.00')])); }), 'sem acesso ao empreendimento');
        $this->usuarioComum(7, ['fin_baixa_registrar'], [152]);
        $this->assertFalse($this->bx()->registrarBaixa(152, $this->pedido('teste-perm-0003', [$this->item(1, '10.00')]))['repetida']);
        $this->assertSame(7, (int) $this->db->table('fin_baixas')->value('usuario_id'), 'auditoria: usuário gravado');
        $this->assertSame(1, $this->db->table('fin_baixas')->count());
    }

    private function codigo(callable $f): int
    {
        try { $f(); } catch (TerrenoException $e) { return (int) $e->getCode(); }
        $this->fail('Esperava TerrenoException.');
    }

    public function test_captura_do_legado_decompoe_o_que_o_legado_informa_e_e_idempotente()
    {
        $this->recebivel(1, 1000.00, ['situacao' => 'RECEBIDA', 'valor_recebido' => 1060.00, 'data_baixa' => '2027-01-15']);
        $this->recebivel(2, 500.00, ['situacao' => 'RECEBIDA', 'valor_recebido' => 540.00, 'data_baixa' => '2027-02-15']);
        $this->recebivel(3, 800.00, ['valor_recebido' => 300.00, 'fluxo_n' => 5003]); // parcial: segue ABERTA
        $this->svc()->sincronizarContrato(152, 1);
        $this->fluxo(5001, 1000, '2027-01-15', 1060, ['valor_correcao' => 50, 'valor_juros' => 10]);
        $this->fluxo(5002, 500, '2027-02-15', 540); // sem composição no legado
        $this->fluxo(5003, 300, '2027-03-10', 300);
        $fluxoAntes = $this->db->table('fluxo')->get()->toArray();
        $r = $this->bx()->capturarDoLegado(152);
        $this->assertSame([3, 0, 0, 0], [$r['criadas'], $r['ja_registradas'], count($r['divergentes']), count($r['falhas'])]);
        $v1 = $this->db->table('fin_baixas_vinculos')->where('parcela_id', 1)->first();
        $this->assertSame(['1000.00', '50.00', '10.00', '0.00'], array_map(function ($c) use ($v1) { return number_format($v1->$c, 2, '.', ''); }, ['principal', 'correcao', 'juros', 'nao_decomposto']));
        $v2 = $this->db->table('fin_baixas_vinculos')->where('parcela_id', 2)->first();
        $this->assertSame(['500.00', '0.00', '40.00', '540.00'], array_map(function ($c) use ($v2) { return number_format($v2->$c, 2, '.', ''); }, ['principal', 'correcao', 'nao_decomposto', 'valor_total']));
        $v3 = $this->db->table('fin_baixas_vinculos')->where('parcela_id', 3)->first();
        $this->assertSame(['300.00', '500.00'], [number_format($v3->principal, 2, '.', ''), number_format($v3->saldo_depois, 2, '.', '')]);
        $this->assertSame(5003, (int) $v3->fluxo_n_pago); $this->assertNull($v3->fluxo_n_residual, 'a linha residual do legado nunca é ligada sozinha');
        $this->assertSame('LEGADO_FLUXO', $this->db->table('fin_baixas')->value('origem_tipo'));
        $antes = $this->cont(); $r2 = $this->bx()->capturarDoLegado(152);
        $this->assertSame([0, 3], [$r2['criadas'], $r2['ja_registradas']]); $this->assertSame($antes, $this->cont());
        $this->assertEquals($fluxoAntes, $this->db->table('fluxo')->get()->toArray());
        $this->assertTrue($this->bx()->conferir(152)['ok']);
        $this->assertSame([], array_values(array_filter($this->bx()->conferir(152)['divergencias'], function ($d) { return $d['tipo'] === 'QUITADO_DIVERGE_SOMBRA'; })));
    }

    public function test_captura_nao_recria_baixa_estornada_e_sinaliza_divergente_e_falha_sem_data()
    {
        $this->recebivel(1, 1000.00, ['situacao' => 'RECEBIDA', 'valor_recebido' => 1000.00, 'data_baixa' => '2027-01-15']);
        $this->recebivel(2, 500.00, ['situacao' => 'RECEBIDA', 'valor_recebido' => 500.00, 'fluxo_n' => 5002]); // sem data em lugar nenhum
        $this->recebivel(3, 300.00, ['situacao' => 'RECEBIDA', 'valor_recebido' => 300.00, 'data_baixa' => '2027-01-20']);
        $this->svc()->sincronizarContrato(152, 1);
        $this->bx()->registrarBaixa(152, $this->pedido('teste-cap-0001', [$this->item(3, '100.00')])); // baixa manual com total diferente do quitado
        $r = $this->bx()->capturarDoLegado(152);
        $this->assertSame(1, $r['criadas']); $this->assertCount(1, $r['divergentes']); $this->assertSame(3, $r['divergentes'][0]['parcela_id']); $this->assertCount(1, $r['falhas']); $this->assertSame(2, $r['falhas'][0]['parcela_id']);
        $this->assertStringContainsString('sem data de pagamento', $r['falhas'][0]['motivo']);
        $b1 = (int) $this->db->table('fin_baixas')->where('chave', 'BX:LEGADO:P1')->value('id');
        $this->bx()->estornar(152, $b1, 'Teste de estorno da captura');
        $r2 = $this->bx()->capturarDoLegado(152);
        $this->assertSame(0, $r2['criadas'], 'baixa estornada de propósito não é recriada pela captura');
    }

    public function test_conferir_acusa_total_divergente_e_quitado_sem_baixa()
    {
        $this->recebivel(1, 1000.00, ['situacao' => 'RECEBIDA', 'valor_recebido' => 1000.00]); $this->recebivel(2, 500.00);
        $this->svc()->sincronizarContrato(152, 1);
        $c = $this->bx()->conferir(152);
        $this->assertTrue($c['ok']); $this->assertSame('QUITADO_SEM_BAIXA_SOMBRA', $c['divergencias'][0]['tipo']);
        $this->bx()->registrarBaixa(152, $this->pedido('teste-conf-0001', [$this->item(2, '100.00')]));
        $tipos = array_column($this->bx()->conferir(152)['divergencias'], 'tipo'); $this->assertContains('QUITADO_DIVERGE_SOMBRA', $tipos); $this->assertContains('QUITADO_SEM_BAIXA_SOMBRA', $tipos);
        $this->db->table('fin_baixas')->update(['valor_total' => 999]);
        $c = $this->bx()->conferir(152); $this->assertFalse($c['ok']);
        $this->assertContains('TOTAL_DIVERGE_VINCULOS', array_column($c['divergencias'], 'tipo'));
    }

    public function test_o_servico_nunca_escreve_no_fluxo_nem_no_comercial()
    {
        $src = file_get_contents(__DIR__ . '/../../app/Services/Financeiro/FinBaixaService.php');
        $this->assertDoesNotMatchRegularExpression("/table\('fluxo'\)->(insert|update|delete)/", $src);
        $this->assertDoesNotMatchRegularExpression('/->(lancar|atualizar|excluir|consumirProvisao)\(/', $src, 'FluxoPonte só para leitura');
        $this->assertDoesNotMatchRegularExpression("/table\('(com_recebiveis|com_contratos|com_reajuste_calculos|fin_receber|fin_receber_parcelas)'\)->(insert|update|delete)/", $src);
        $this->assertDoesNotMatchRegularExpression("/table\('fin_receber_parcelas( as p)?'\)->(insert|update|delete)/", $src);
    }
}
