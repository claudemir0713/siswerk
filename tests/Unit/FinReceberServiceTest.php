<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Comercial\ComPermissao;
use App\Services\Financeiro\FinReceberService;
use App\Services\Terreno\TerrenoException;
use App\Services\Terreno\TerrenoPermissao;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Financeiro, Fase 1 (Contas a Receber): FinReceberService. SQLite em memória (phpunit.xml): nunca toca os MySQL.
 * Usa as classes reais de permissão (ComPermissao/TerrenoPermissao) sobre tabelas de teste.
 */
class FinReceberServiceTest extends FinReceberTestCase
{
    public function test_sincroniza_cria_cabecalho_e_uma_parcela_por_recebivel_preservando_origem_e_valores()
    {
        $r1 = $this->recebivel(1, 800.00); $r2 = $this->recebivel(2, 1200.50);
        $this->recebivel(3, 300, ['situacao' => 'NAO_FINANCEIRA', 'fluxo_n' => null]); // permuta: não é obrigação em dinheiro
        $r = $this->svc()->sincronizarContrato(152, 1);
        $this->assertSame(2, $r['criadas']);
        $h = $this->db->table('fin_receber')->first();
        $this->assertSame('RC:COM_CONTRATO:1', $h->chave);
        $this->assertSame('COM_CONTRATO', $h->origem_tipo);
        $this->assertEquals([152, 1, 77, 'ATIVA'], [$h->emp_id, $h->contrato_id, $h->cli_cod, $h->situacao]);
        $ps = $this->db->table('fin_receber_parcelas')->orderBy('ordem')->get();
        $this->assertCount(2, $ps, 'a permuta (NAO_FINANCEIRA) não ganha parcela');
        $this->assertSame('RP:COM_RECEBIVEL:' . $r1, $ps[0]->chave);
        $this->assertEquals([$r1, 800.0, 800.0, 0.0, 800.0, 5001, 'ABERTA', '2027-01-10'], [$ps[0]->recebivel_id, $ps[0]->valor_original, $ps[0]->valor_devido, $ps[0]->valor_quitado, $ps[0]->saldo, $ps[0]->fluxo_n, $ps[0]->situacao, $ps[0]->vencimento]);
        $this->assertEquals(1200.50, $ps[1]->valor_devido);
        $this->assertSame(1, $this->db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->count(), 'auditoria da criação');
        $hist = $this->db->table('com_historicos')->first();
        $this->assertSame('FIN: RECEBER SINCRONIZADO', $hist->acao);
        $this->assertSame(1, (int) $hist->usuario_id);
    }

    public function test_e_idempotente_sincronizar_duas_vezes_nao_duplica_nem_regrava()
    {
        $this->recebivel(1, 800); $this->recebivel(2, 900);
        $this->svc()->sincronizarContrato(152, 1);
        $v = $this->db->table('fin_receber_parcelas')->pluck('versao', 'id')->all();
        $r = $this->svc()->sincronizarContrato(152, 1);
        $this->assertSame([0, 0, 2], [$r['criadas'], $r['atualizadas'], $r['inalteradas']]);
        $this->assertSame('inalterado', $r['cabecalho']);
        $this->assertSame(1, $this->db->table('fin_receber')->count());
        $this->assertSame(2, $this->db->table('fin_receber_parcelas')->count());
        $this->assertSame($v, $this->db->table('fin_receber_parcelas')->pluck('versao', 'id')->all(), 'versão não muda sem alteração');
        $this->assertSame(1, $this->db->table('com_historicos')->count(), 'segunda chamada não audita nada');
    }

    public function test_nao_altera_com_contratos_nem_com_recebiveis()
    {
        $this->recebivel(1, 800); $this->recebivel(2, 900);
        $antes = $this->contagens();
        $this->svc()->sincronizarContrato(152, 1);
        $this->svc()->sincronizarContrato(152, 1);
        $this->assertEquals($antes, $this->contagens());
    }

    public function test_acompanha_baixa_parcial_total_e_preserva_valor_original()
    {
        $r1 = $this->recebivel(1, 1000); $r2 = $this->recebivel(2, 500);
        $this->svc()->sincronizarContrato(152, 1);
        $this->db->table('com_recebiveis')->where('id', $r1)->update(['valor_recebido' => 400]);
        $this->db->table('com_recebiveis')->where('id', $r2)->update(['valor_recebido' => 500, 'situacao' => 'RECEBIDA']);
        $r = $this->svc()->sincronizarContrato(152, 1);
        $this->assertSame(2, $r['atualizadas']);
        $p1 = $this->db->table('fin_receber_parcelas')->where('recebivel_id', $r1)->first();
        $p2 = $this->db->table('fin_receber_parcelas')->where('recebivel_id', $r2)->first();
        $this->assertEquals(['PARCIAL', 400.0, 600.0, 1000.0, 2], [$p1->situacao, $p1->valor_quitado, $p1->saldo, $p1->valor_original, $p1->versao]);
        $this->assertEquals(['QUITADA', 500.0, 0.0], [$p2->situacao, $p2->valor_quitado, $p2->saldo]);
        $this->assertSame('ATIVA', $this->db->table('fin_receber')->value('situacao'));
    }

    public function test_renegociacao_marca_substituida_liga_a_nova_e_preserva_o_valor_original()
    {
        $velha = $this->recebivel(1, 1000);
        $this->svc()->sincronizarContrato(152, 1);
        // renegociação: a parcela antiga é substituída (título zerado no fluxo) e nasce uma nova, que vem DEPOIS na ordem
        $nova = $this->recebivel(2, 1100, ['fluxo_n' => 7001, 'reneg_id' => 9]);
        $this->db->table('com_recebiveis')->where('id', $velha)->update(['situacao' => 'SUBSTITUIDA', 'substituido_por' => 9]); // substituido_por = id da renegociacao
        $r = $this->svc()->sincronizarContrato(152, 1);
        $this->assertSame(1, $r['criadas']);
        $pv = $this->db->table('fin_receber_parcelas')->where('recebivel_id', $velha)->first();
        $pn = $this->db->table('fin_receber_parcelas')->where('recebivel_id', $nova)->first();
        $this->assertEquals(['SUBSTITUIDA', null, $pn->id, 1000.0, 9], [$pv->situacao, $pv->fluxo_n, $pv->substituida_por, $pv->valor_original, $pv->reneg_id]);
        $this->assertEquals(['ABERTA', 7001, 1100.0, 9], [$pn->situacao, $pn->fluxo_n, $pn->valor_original, $pn->reneg_id]);
        $c = $this->svc()->contrato(152, 1);
        $this->assertSame('1100.00', $c['totais']['devido'], 'totais ignoram a parcela substituída');
    }

    public function test_cabecalho_encerrado_quando_nenhuma_parcela_esta_aberta_e_cancelado_com_o_contrato()
    {
        $this->recebivel(1, 500, ['situacao' => 'RECEBIDA', 'valor_recebido' => 500]);
        $this->svc()->sincronizarContrato(152, 1);
        $this->assertSame('ENCERRADA', $this->db->table('fin_receber')->value('situacao'));
        $this->db->table('com_contratos')->where('id', 1)->update(['situacao' => 'CANCELADO']);
        $this->svc()->sincronizarContrato(152, 1);
        $this->assertSame('CANCELADA', $this->db->table('fin_receber')->value('situacao'));
    }

    public function test_contrato_cancelado_sem_cabecalho_nao_grava_nada_e_contrato_nao_ativado_e_recusado()
    {
        $this->recebivel(1, 500);
        $this->db->table('com_contratos')->where('id', 1)->update(['situacao' => 'CANCELADO']);
        $r = $this->svc()->sincronizarContrato(152, 1);
        $this->assertNull($r['receber_id']);
        $this->assertSame(0, $this->db->table('fin_receber')->count());
        $this->db->table('com_contratos')->where('id', 1)->update(['situacao' => 'AGUARDANDO_ASSINATURA']);
        $this->expectException(TerrenoException::class);
        $this->expectExceptionMessage('ainda não foi ativado');
        $this->svc()->sincronizarContrato(152, 1);
    }

    public function test_centro_de_custo_invalido_bloqueia_antes_de_qualquer_gravacao()
    {
        $this->recebivel(1, 800);
        foreach ([0, 2905] as $ca) {
            $this->db->table('emp_empreendimentos')->where('id', 152)->update(['ca_cod' => $ca]);
            try {
                $this->svc()->sincronizarContrato(152, 1);
                $this->fail("deveria bloquear ca_cod $ca");
            } catch (TerrenoException $e) {
                $this->assertStringContainsString('centro de custo', $e->getMessage());
            }
            $this->assertSame(0, $this->db->table('fin_receber')->count());
            $this->assertSame(0, $this->db->table('fin_receber_parcelas')->count());
            $this->assertSame(0, $this->db->table('com_historicos')->count());
        }
    }

    public function test_titulo_do_fluxo_ja_usado_por_outra_parcela_e_recusado_e_a_transacao_desfaz_tudo()
    {
        $this->recebivel(1, 800, ['fluxo_n' => 6001]);
        $this->recebivel(2, 900, ['fluxo_n' => 6001]); // dado corrompido: dois recebíveis apontam para o mesmo título
        try {
            $this->svc()->sincronizarContrato(152, 1);
            $this->fail('deveria recusar');
        } catch (TerrenoException $e) {
            $this->assertStringContainsString('já pertence a outra parcela', $e->getMessage());
        }
        $this->assertSame(0, $this->db->table('fin_receber')->count(), 'rollback do cabeçalho');
        $this->assertSame(0, $this->db->table('fin_receber_parcelas')->count(), 'rollback das parcelas');
        $this->assertSame(0, $this->db->table('com_historicos')->count());
    }

    public function test_situacao_desconhecida_do_recebivel_nao_e_espelhada_em_silencio()
    {
        $this->recebivel(1, 800, ['situacao' => 'XPTO']);
        $this->expectException(TerrenoException::class);
        $this->expectExceptionMessage('situação desconhecida');
        $this->svc()->sincronizarContrato(152, 1);
    }

    public function test_vinculo_unico_o_banco_recusa_segunda_parcela_para_o_mesmo_recebivel_e_segundo_cabecalho_do_contrato()
    {
        $r = $this->recebivel(1, 800);
        $this->svc()->sincronizarContrato(152, 1);
        $p = (array) $this->db->table('fin_receber_parcelas')->first(); unset($p['id']); $p['chave'] = 'OUTRA'; $p['fluxo_n'] = null;
        try { $this->db->table('fin_receber_parcelas')->insert($p); $this->fail('recebivel_id deveria ser único'); } catch (QueryException $e) { $this->assertTrue(true); }
        $h = (array) $this->db->table('fin_receber')->first(); unset($h['id']); $h['chave'] = 'OUTRA';
        try { $this->db->table('fin_receber')->insert($h); $this->fail('contrato_id deveria ser único'); } catch (QueryException $e) { $this->assertTrue(true); }
    }

    public function test_conferir_detecta_divergencias_e_fica_ok_apos_sincronizar()
    {
        $r1 = $this->recebivel(1, 800);
        $this->assertSame('SEM_CABECALHO', $this->svc()->conferirContrato(152, 1)['divergencias'][0]['tipo']);
        $this->svc()->sincronizarContrato(152, 1);
        $this->assertTrue($this->svc()->conferirContrato(152, 1)['ok']);
        $this->db->table('com_recebiveis')->where('id', $r1)->update(['vencimento' => '2027-05-20', 'valor_original' => 850]);
        $tipos = array_column($this->svc()->conferirContrato(152, 1)['divergencias'], 'tipo');
        $this->assertContains('VALOR_ORIGINAL_ALTERADO', $tipos);
        $this->assertContains('DESATUALIZADO', $tipos);
        $r2 = $this->recebivel(2, 100);
        $this->assertContains('SEM_PARCELA', array_column($this->svc()->conferirContrato(152, 1)['divergencias'], 'tipo'));
        // baixa integral do Comercial com valor menor que o devido: quitada com saldo
        $this->db->table('com_recebiveis')->where('id', $r2)->update(['situacao' => 'RECEBIDA', 'valor_recebido' => 90]);
        $this->svc()->sincronizarContrato(152, 1);
        $this->assertContains('QUITADA_COM_SALDO', array_column($this->svc()->conferirContrato(152, 1)['divergencias'], 'tipo'));
    }

    public function test_conferir_e_contrato_so_leem_nada_e_gravado()
    {
        $this->recebivel(1, 800);
        $this->svc()->sincronizarContrato(152, 1);
        $antes = [$this->db->table('fin_receber')->get()->toArray(), $this->db->table('fin_receber_parcelas')->get()->toArray(), $this->db->table('com_historicos')->count()];
        $this->svc()->conferirContrato(152, 1);
        $c = $this->svc()->contrato(152, 1);
        $this->assertSame('800.00', $c['totais']['saldo']);
        $this->assertEquals($antes, [$this->db->table('fin_receber')->get()->toArray(), $this->db->table('fin_receber_parcelas')->get()->toArray(), $this->db->table('com_historicos')->count()]);
    }

    public function test_permissao_por_acao_usuario_sem_a_acao_recebe_403()
    {
        $this->recebivel(1, 800);
        $this->usuarioComum(7, ['fin_receber_ver']);
        foreach ([fn() => $this->svc()->sincronizarContrato(152, 1)] as $f) {
            try { $f(); $this->fail('deveria negar'); } catch (TerrenoException $e) { $this->assertSame(403, $e->getCode()); }
        }
        $this->assertSame(0, $this->db->table('fin_receber')->count());
    }

    public function test_permissao_ver_nao_permite_sincronizar_mas_sync_sim_e_ver_exige_a_propria_acao()
    {
        $this->recebivel(1, 800);
        $this->usuarioComum(8, ['fin_receber_sync']);
        $this->svc()->sincronizarContrato(152, 1);                         // tem a ação: passa
        $this->assertSame(1, $this->db->table('fin_receber')->count());
        try { $this->svc()->conferirContrato(152, 1); $this->fail('sem fin_receber_ver'); } catch (TerrenoException $e) { $this->assertSame(403, $e->getCode()); }
        try { $this->svc()->contrato(152, 1); $this->fail('sem fin_receber_ver'); } catch (TerrenoException $e) { $this->assertSame(403, $e->getCode()); }
        $this->usuarioComum(9, ['fin_receber_ver']);
        $this->assertTrue($this->svc()->conferirContrato(152, 1)['ok']);
        try { $this->svc()->sincronizarContrato(152, 1); $this->fail('sem fin_receber_sync'); } catch (TerrenoException $e) { $this->assertSame(403, $e->getCode()); }
    }

    public function test_acesso_por_empreendimento_usuario_restrito_a_outro_empreendimento_e_negado()
    {
        $this->recebivel(1, 800);
        $this->usuarioComum(10, ['fin_receber_sync', 'fin_receber_ver'], [999]);
        try { $this->svc()->sincronizarContrato(152, 1); $this->fail('deveria negar'); } catch (TerrenoException $e) { $this->assertSame(403, $e->getCode()); }
        $this->assertSame(0, $this->db->table('fin_receber')->count());
    }

    public function test_usuario_fora_da_empresa_e_negado()
    {
        $this->recebivel(1, 800);
        $this->db->table('menu_usuario')->insert(['usuarioId' => 11, 'menuId' => 1]);
        $this->db->table('com_permissoes')->insert(['usuario_id' => 11, 'acao' => 'fin_receber_sync']); // sem usuario_base
        $this->entrar(11);
        $this->expectException(TerrenoException::class);
        $this->svc()->sincronizarContrato(152, 1);
    }

    public function test_contrato_de_outro_empreendimento_nao_e_encontrado()
    {
        $this->db->table('emp_empreendimentos')->insert(['id' => 153, 'ca_cod' => 1001]);
        $this->recebivel(1, 800);
        $this->expectException(TerrenoException::class);
        $this->expectExceptionMessage('Contrato não encontrado');
        $this->svc()->sincronizarContrato(153, 1);
    }
}
