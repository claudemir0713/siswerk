<?php

namespace Tests\Unit;

use App\Services\Comercial\ComContratoService;
use App\Services\Financeiro\FinReceberService;
use App\Services\Terreno\TerrenoException;
use LogicException;

/** Variante que expõe a transação do serviço (tx) para simular o que ComContratoService::ativar faz em volta da chamada. */
class FinReceberAtivacaoHarness extends FinReceberService
{
    public function emTransacao(callable $f)
    {
        return $this->tx($f);
    }
}

/**
 * Fase 2 do Contas a Receber: o espelho financeiro é gerado na ativação do contrato, na mesma transação. SQLite em memória.
 * O legado MyISAM (fluxo/cli) é simulado por uma lista PHP: ela não participa do rollback, só da compensação registrada em $desfazer.
 */
class FinReceberAtivacaoTest extends FinReceberTestCase
{
    private function harness(): FinReceberAtivacaoHarness
    {
        return new FinReceberAtivacaoHarness();
    }

    private function emp()
    {
        return $this->db->table('emp_empreendimentos')->where('id', 152)->first();
    }

    /** O que ativar() faz antes do espelho: contrato vira ATIVO na mesma transação. */
    private function ativarContrato(): void
    {
        $this->db->table('com_contratos')->where('id', 1)->update(['situacao' => 'ATIVO']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->table('com_contratos')->where('id', 1)->update(['situacao' => 'AGUARDANDO_ASSINATURA']);
    }

    public function test_recusa_rodar_fora_da_transacao_da_ativacao_e_nao_grava_nada()
    {
        $this->recebivel(1, 800);
        $this->ativarContrato();
        try {
            $this->harness()->espelharNaAtivacao($this->emp(), 1);
            $this->fail('deveria recusar');
        } catch (LogicException $e) {
            $this->assertStringContainsString('exige a transação', $e->getMessage());
        }
        $this->assertSame(0, $this->db->table('fin_receber')->count());
        $this->assertSame(0, $this->db->table('fin_receber_parcelas')->count());
    }

    public function test_na_ativacao_cria_uma_parcela_por_recebivel_sem_exigir_a_acao_fin_receber_sync_e_audita()
    {
        $r1 = $this->recebivel(1, 800); $r2 = $this->recebivel(2, 1200.5);
        $this->usuarioComum(21, ['ativar_contrato'], [152]); // só pode ativar contrato: a permissão do espelho é a da ativação
        $r = $this->harness()->emTransacao(function () {
            $this->ativarContrato();
            return $this->harness()->espelharNaAtivacao($this->emp(), 1);
        });
        $this->assertSame(2, $r['criadas']);
        $ps = $this->db->table('fin_receber_parcelas')->orderBy('ordem')->get();
        $this->assertSame([$r1, $r2], $ps->pluck('recebivel_id')->map(fn($x) => (int) $x)->all());
        $this->assertEquals([800.0, 800.0, 1200.5], [$ps[0]->valor_original, $ps[0]->valor_devido, $ps[1]->valor_original]);
        $this->assertSame(1, (int) $this->db->table('fin_receber')->value('contrato_id'));
        $h = $this->db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->first();
        $this->assertSame('FIN_RECEBER:ativacao', $h->origem);
        $this->assertSame(21, (int) $h->usuario_id);
        $this->assertSame('ATIVO', $this->db->table('com_contratos')->value('situacao'));
    }

    public function test_e_idempotente_repetir_o_espelho_nao_duplica_nem_audita_de_novo()
    {
        $this->recebivel(1, 800); $this->recebivel(2, 900);
        for ($i = 0; $i < 2; $i++) {
            $r = $this->harness()->emTransacao(function () {
                $this->ativarContrato();
                return $this->harness()->espelharNaAtivacao($this->emp(), 1);
            });
        }
        $this->assertSame([0, 0, 2], [$r['criadas'], $r['atualizadas'], $r['inalteradas']]);
        $this->assertSame(1, $this->db->table('fin_receber')->count());
        $this->assertSame(2, $this->db->table('fin_receber_parcelas')->count());
        $this->assertSame(1, $this->db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->count());
    }

    public function test_falha_no_espelho_desfaz_o_innodb_e_aciona_a_compensacao_do_legado()
    {
        $this->recebivel(1, 800, ['fluxo_n' => 6001]);
        $this->recebivel(2, 900, ['fluxo_n' => 6001]); // título duplicado: o espelho recusa
        $legado = [];
        try {
            $this->harness()->emTransacao(function ($desfazer) use (&$legado) {
                // o que ativar() já fez: InnoDB (contrato ATIVO, histórico) e legado MyISAM (cliente e título no fluxo)
                $this->ativarContrato();
                $this->db->table('com_historicos')->insert(['emp_id' => 152, 'acao' => 'CONTRATO ATIVADO']);
                $legado = ['cli:500', 'fluxo:6001', 'fluxo:6002'];
                $desfazer(function () use (&$legado) { $legado = array_values(array_diff($legado, ['fluxo:6001', 'fluxo:6002'])); });
                $desfazer(function () use (&$legado) { $legado = array_values(array_diff($legado, ['cli:500'])); });
                $this->harness()->espelharNaAtivacao($this->emp(), 1);
            });
            $this->fail('a ativação deveria falhar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('já pertence a outra parcela', $e->getMessage());
        }
        $this->assertSame([], $legado, 'compensação desfez cliente e títulos do legado');
        $this->assertSame('AGUARDANDO_ASSINATURA', $this->db->table('com_contratos')->value('situacao'), 'o contrato não ficou ativo');
        $this->assertSame(0, $this->db->table('com_historicos')->count(), 'nenhum histórico de ativação ficou');
        $this->assertSame(0, $this->db->table('fin_receber')->count());
        $this->assertSame(0, $this->db->table('fin_receber_parcelas')->count());
    }

    public function test_centro_de_custo_invalido_na_ativacao_bloqueia_sem_efeito_parcial()
    {
        $this->recebivel(1, 800);
        foreach ([0, 2905] as $ca) {
            $this->db->table('emp_empreendimentos')->where('id', 152)->update(['ca_cod' => $ca]);
            $legado = ['fluxo:1'];
            try {
                $this->harness()->emTransacao(function ($desfazer) use (&$legado) {
                    $this->ativarContrato();
                    $desfazer(function () use (&$legado) { $legado = []; });
                    $this->harness()->espelharNaAtivacao($this->emp(), 1);
                });
                $this->fail("deveria bloquear ca_cod $ca");
            } catch (TerrenoException $e) {
                $this->assertStringContainsString('centro de custo', $e->getMessage());
            }
            $this->assertSame([], $legado);
            $this->assertSame('AGUARDANDO_ASSINATURA', $this->db->table('com_contratos')->value('situacao'));
            $this->assertSame(0, $this->db->table('fin_receber')->count());
        }
    }

    public function test_recebivel_com_situacao_desconhecida_impede_a_ativacao()
    {
        $this->recebivel(1, 800, ['situacao' => 'XPTO']);
        try {
            $this->harness()->emTransacao(function () {
                $this->ativarContrato();
                $this->harness()->espelharNaAtivacao($this->emp(), 1);
            });
            $this->fail('deveria falhar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('situação desconhecida', $e->getMessage());
        }
        $this->assertSame('AGUARDANDO_ASSINATURA', $this->db->table('com_contratos')->value('situacao'));
        $this->assertSame(0, $this->db->table('fin_receber_parcelas')->count());
    }

    public function test_contrato_sem_recebivel_financeiro_so_permuta_cria_cabecalho_sem_parcelas()
    {
        $this->recebivel(1, 500, ['situacao' => 'NAO_FINANCEIRA', 'fluxo_n' => null]);
        $r = $this->harness()->emTransacao(function () {
            $this->ativarContrato();
            return $this->harness()->espelharNaAtivacao($this->emp(), 1);
        });
        $this->assertSame(0, $r['criadas']);
        $this->assertSame(1, $this->db->table('fin_receber')->count());
        $this->assertSame(0, $this->db->table('fin_receber_parcelas')->count());
    }

    public function test_nao_altera_com_recebiveis_nem_o_valor_dos_contratos()
    {
        $this->recebivel(1, 800); $this->recebivel(2, 900);
        $antes = $this->db->table('com_recebiveis')->get()->toArray();
        $this->harness()->emTransacao(function () {
            $this->ativarContrato();
            $this->harness()->espelharNaAtivacao($this->emp(), 1);
        });
        $this->assertEquals($antes, $this->db->table('com_recebiveis')->get()->toArray());
    }

    /** ativar() é monolítico demais para rodar em SQLite: a posição da chamada é garantida pelo código-fonte. */
    public function test_a_ativacao_chama_o_espelho_depois_dos_recebiveis_na_mesma_transacao_e_sem_engolir_erro()
    {
        $src = file_get_contents(base_path('app/Services/Comercial/ComContratoService.php'));
        $corpo = substr($src, strpos($src, 'public function ativar('));
        $corpo = substr($corpo, 0, strpos($corpo, 'public function cancelar('));
        $pos = function (string $x) use ($corpo) { $p = strpos($corpo, $x); $this->assertNotFalse($p, "'$x' não encontrado em ativar()"); return $p; };
        $espelho = $pos('espelharNaAtivacao($e, $cid)');
        $this->assertGreaterThan($pos('->gerar($c, $e'), $espelho, 'depois de gerar os com_recebiveis');
        $this->assertGreaterThan($pos('->conferir($cid)'), $espelho, 'depois da conferência dos recebíveis');
        $this->assertGreaterThan($pos("'situacao' => 'ATIVO', 'ativado_em'"), $espelho, 'depois de o contrato virar ATIVO');
        $this->assertLessThan($pos("'CONTRATO ATIVADO'"), $espelho, 'antes do histórico final de ativação');
        $this->assertStringContainsString('return $this->tx(function ($desfazer)', $corpo, 'dentro da transação da ativação (com compensações)');
        $this->assertStringNotContainsString('catch', $corpo, 'ativar() não pode engolir a falha do espelho');
        $this->assertStringNotContainsString('->sincronizarContrato(', $corpo, 'usa o ponto de entrada interno, sem outra transação nem outra permissão');
        $this->assertTrue(method_exists(ComContratoService::class, 'ativar'));
    }
}
