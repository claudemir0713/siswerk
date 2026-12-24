<?php

namespace Tests\Unit;

use App\Services\Financeiro\FinPagarPermissao;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Contas a Pagar (Fase 5): garantias estáticas que não dependem de banco. Os caminhos que escrevem no fluxo MyISAM (baixa, estorno, falha,
 * queda e recuperação) são provados pelo smoke tests/Smoke/financeiro_pagar.php em cópia descartável, porque o SQLite não imita o MyISAM.
 */
class FinPagarIntegracaoTest extends TestCase
{
    private function fonte(string $arquivo): string
    {
        return (string) file_get_contents(base_path($arquivo));
    }

    public function test_baixa_efetiva_nasce_desligada_e_o_espelho_ligado()
    {
        $cfg = $this->fonte('config/financeiro.php');
        $this->assertStringContainsString("env('FIN_BAIXA_EFETIVA', false)", $cfg, 'a baixa efetiva precisa nascer desligada');
        $this->assertStringContainsString("env('FIN_PAGAR_ESPELHO', true)", $cfg);
        $this->assertStringContainsString("'pdftotext'", $cfg, 'a chave do leitor de extrato (outro módulo) precisa continuar no mesmo arquivo');
    }

    public function test_as_cinco_acoes_do_contas_a_pagar_existem_e_so_valem_para_fin_pagar()
    {
        $acoes = array_keys(config('comercial.acoes'));
        foreach (['fin_pagar_ver', 'fin_pagar_sync', 'fin_pagar_baixar', 'fin_pagar_estornar', 'fin_pagar_recuperar'] as $a) {
            $this->assertContains($a, $acoes);
        }
        $this->assertFalse(FinPagarPermissao::pode('fin_conf_ver'), 'a permissão do Contas a Pagar não vale para ações de outros módulos');
        $this->assertFalse(FinPagarPermissao::pode('fin_pagar_inexistente'));
    }

    public function test_rotas_do_contas_a_pagar_registradas_com_o_nome_do_menu()
    {
        foreach (['index', 'dados', 'lista', 'detalhe', 'conferir', 'sincronizar', 'capturar', 'recuperar', 'baixar', 'estornar'] as $r) {
            $this->assertTrue(Route::has('pagarFinanceiro.' . $r), 'rota pagarFinanceiro.' . $r);
        }
        $this->assertSame(config('financeiro.rota_menu_pagar'), 'pagarFinanceiro.index');
    }

    public function test_cada_origem_espelha_logo_depois_de_lancar_no_fluxo()
    {
        $pontos = [
            'app/Services/Suprimentos/SupFinanceiroService.php' => ["'SUP_PARCELA'", "'SUP_RETENCAO'"],
            'app/Services/Suprimentos/SupNotaService.php' => ["'SUP_NOTA'"],
            'app/Services/Projetos/PrjContratoService.php' => ["'PRJ_ETAPA'"],
        ];
        foreach ($pontos as $arq => $tipos) {
            $src = $this->fonte($arq);
            $this->assertStringContainsString('espelharEmTransacao', $src, $arq);
            foreach ($tipos as $t) {
                $this->assertStringContainsString("'origem_tipo' => " . $t, $src, $arq . ' ' . $t);
            }
            // o espelho vem depois do primeiro lançamento no fluxo (em SupFinanceiroService o lançamento está em titulo(), que a precede)
            $this->assertGreaterThan((int) strpos($src, '->lancar('), (int) strpos($src, 'espelharEmTransacao'), $arq);
        }
        $nota = $this->fonte('app/Services/Suprimentos/SupNotaService.php');
        $this->assertStringContainsString('cancelarEmTransacao', $nota, 'cancelar a nota cancela as parcelas a pagar na mesma transação');
    }

    public function test_baixa_so_escreve_colunas_de_baixa_e_nunca_a_conciliacao()
    {
        $ponte = $this->fonte('app/Services/Integracao/FluxoPonte.php');
        $this->assertSame(1, preg_match("/const BAIXA_COLS = \[([^\]]+)\]/", $ponte, $m));
        $this->assertStringNotContainsString('DataConc', $m[1], 'conciliar é passo do financeiro legado');
        $this->assertStringNotContainsString("'Doc'", $m[1]);
    }

    public function test_servico_de_baixa_tem_as_duas_fases_e_a_recuperacao()
    {
        $src = $this->fonte('app/Services/Financeiro/FinPagarBaixaService.php');
        foreach (['abrirBaixa', 'aplicarBaixa', 'abrirEstorno', 'aplicarEstorno', 'recuperarUma', 'FinCompensacaoIncompleta', 'exigirEfetiva', 'exigirSemInterrompida', 'CentroCustoGuarda::exigir'] as $x) {
            $this->assertStringContainsString($x, $src, $x);
        }
        // a intenção (PENDENTE + plano) é gravada em transação própria, antes da execução que escreve no fluxo
        $this->assertLessThan((int) strpos($src, 'private function executar('), (int) strpos($src, 'private function abrirBaixa('));
    }
}
