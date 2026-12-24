<?php

namespace Tests\Unit;

use App\Services\Comercial\ComPermissao;
use App\Services\Financeiro\FinConferenciaImportador;
use App\Services\Financeiro\FinConferenciaPermissao;
use App\Services\Financeiro\FinConferenciaService;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__ . '/../../database/migrations/2026_12_29_100000_create_fin_conferencia_tables.php';

/** Conferência Financeira: fluxo de decisão, segregação de funções, permissões, documentos e importação. SQLite em memória; nunca toca os MySQL. */
class FinConferenciaTest extends FinReceberTestCase
{
    private $dirBackups;

    protected function setUp(): void
    {
        parent::setUp();
        \CreateFinConferenciaTables::criar(Schema::connection('sqlite'));
        $this->db->table('menu')->insert(['id' => 2, 'rota' => 'conferenciaFinanceira.index']);
        $this->dirBackups = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fcf_bkp_' . uniqid();
        mkdir($this->dirBackups);
        config(['fin_conferencia.importacao.pasta_backups' => $this->dirBackups]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dirBackups . DIRECTORY_SEPARATOR . '*') ?: [] as $f) { @unlink($f); }
        @rmdir($this->dirBackups);
        parent::tearDown();
    }

    private function svc2(): FinConferenciaService { return new FinConferenciaService(); }

    /** Usuário comum com o menu da Conferência liberado e as ações informadas. */
    private function comum(int $id, array $acoes): void
    {
        $this->db->table('usuario_base')->insert(['usuario_id' => $id, 'base_id' => 1]);
        $this->db->table('menu_usuario')->insert(['usuarioId' => $id, 'menuId' => 2]);
        foreach ($acoes as $a) { $this->db->table('com_permissoes')->insert(['usuario_id' => $id, 'acao' => $a]); }
        $this->entrar($id);
    }

    private function nova(array $x = []): int
    {
        static $n = 0; $n++;
        return (int) $this->db->table('fin_conferencias')->insertGetId($x + [
            'chave' => 'T:' . $n, 'tipo' => 'CUB_COTACAO', 'titulo' => 'Contrato ' . $n, 'contrato_id' => $n, 'reserva_id' => 100 + $n, 'cliente' => 'Cliente ' . $n, 'unidade' => '10' . $n,
            'parcelas_afetadas' => 2, 'valor_afetado' => 1000, 'diferenca_base' => -10, 'diferenca' => -20, 'situacao' => 'PENDENTE', 'versao' => 1, 'proposta_versao' => 0,
            'resumo' => json_encode(['valores_auto' => ['MANTER_GRAVADO' => 186752.31, 'CORRIGIR_PROPORCIONAL' => 187351.86, 'MANTER_CLIENTE_CONTRATO' => 1894, 'MANTER_CLIENTE_RESERVA' => 731]]),
            'importado_em' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function doc(int $cid, string $codigo = 'CONTRATO'): int
    {
        return (int) $this->db->table('fin_conferencia_documentos')->insertGetId(['conferencia_id' => $cid, 'codigo' => $codigo, 'descricao' => 'Contrato assinado', 'motivo' => 'x', 'situacao' => 'PENDENTE']);
    }

    private function c(int $id): object { return $this->db->table('fin_conferencias')->where('id', $id)->first(); }

    private const JUST = 'A cotação do contrato é a correta, conforme a cláusula do contrato assinado.';

    private function erro(callable $f, int $status = 0, string $contem = ''): TerrenoException
    {
        try { $f(); } catch (TerrenoException $e) {
            if ($status) { $this->assertSame($status, $e->getCode(), $e->getMessage()); }
            if ($contem !== '') { $this->assertStringContainsString($contem, $e->getMessage()); }
            return $e;
        }
        $this->fail('Era esperada uma TerrenoException.');
    }

    /** Leva a pendência até EM_APROVACAO, proposta pelo usuário $por. */
    private function ate_aprovacao(int $id, int $por = 2): void
    {
        $this->comum($por, ['fin_conf_ver', 'fin_conf_analisar', 'fin_conf_propor']);
        $this->svc2()->acao($id, 'iniciar', ['versao' => 1]);
        $this->svc2()->acao($id, 'propor', ['versao' => 2, 'correcao_tipo' => 'USAR_COTACAO_CONTRATO', 'correcao_texto' => self::JUST]);
        $this->svc2()->acao($id, 'submeter', ['versao' => 3]);
    }

    /* ------------------------------------------------------------------ fluxo */

    public function test_fluxo_completo_pendente_ate_aprovada(): void
    {
        $id = $this->nova();
        $this->ate_aprovacao($id, 2);
        $c = $this->c($id);
        $this->assertSame('EM_APROVACAO', $c->situacao);
        $this->assertSame(1, (int) $c->proposta_versao);   // a primeira proposta é a versão 1
        $this->assertSame(4, (int) $c->versao);            // iniciar, propor e submeter: três passos a partir da versão 1
    }

    public function test_aprovacao_por_outra_pessoa_registra_trilha_e_nao_aplica_correcao(): void
    {
        $id = $this->nova();
        $antes = ['ct' => $this->db->table('com_contratos')->get()->toArray(), 'rec' => $this->db->table('com_recebiveis')->get()->toArray(), 'fr' => $this->db->table('fin_receber_parcelas')->get()->toArray()];
        $this->ate_aprovacao($id, 2);
        $this->comum(3, ['fin_conf_ver', 'fin_conf_aprovar']);
        $r = $this->svc2()->acao($id, 'aprovar', ['versao' => 4, 'proposta_versao' => 1, 'decisao_texto' => 'De acordo com o contrato assinado.']);
        $this->assertStringContainsString('Nenhuma correção foi aplicada', $r['message']);
        $c = $this->c($id);
        $this->assertSame('APROVADA', $c->situacao);
        $this->assertSame(3, (int) $c->decisao_por_id);
        $this->assertSame(2, (int) $c->proposta_por_id);
        $h = $this->db->table('fin_conferencia_historico')->where('conferencia_id', $id)->where('categoria', 'FLUXO')->orderBy('id')->get();
        $this->assertSame(['Análise iniciada', 'Proposta registrada', 'Enviada para aprovação', 'Decisão aprovada'], $h->pluck('acao')->all());
        $this->assertFalse(json_decode($h->last()->dados, true)['aplicada']);
        $this->assertSame(2, (int) $h[2]->usuario_id);     // quem enviou foi o proponente
        // nada do legado mudou
        $this->assertEquals($antes['ct'], $this->db->table('com_contratos')->get()->toArray());
        $this->assertEquals($antes['rec'], $this->db->table('com_recebiveis')->get()->toArray());
        $this->assertEquals($antes['fr'], $this->db->table('fin_receber_parcelas')->get()->toArray());
    }

    public function test_quem_propoe_nao_aprova_a_propria_proposta_nem_o_administrador(): void
    {
        $id = $this->nova();
        $this->comum(2, ['fin_conf_ver', 'fin_conf_analisar', 'fin_conf_propor', 'fin_conf_aprovar']);
        $this->svc2()->acao($id, 'iniciar', ['versao' => 1]);
        $this->svc2()->acao($id, 'propor', ['versao' => 2, 'correcao_tipo' => 'MANTER_QUANTIDADE', 'correcao_texto' => self::JUST]);
        $this->svc2()->acao($id, 'submeter', ['versao' => 3]);
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'aprovar', ['versao' => 4, 'proposta_versao' => 1, 'decisao_texto' => 'Aprovo a minha proposta.']); }, 403, 'não pode aprovar');
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'devolver', ['versao' => 4, 'decisao_texto' => 'Devolvo a minha proposta.']); }, 403);
        $d = $this->svc2()->detalhe($id);
        $this->assertNotContains('aprovar', $d['acoes']);
        $this->assertNotEmpty($d['bloqueios']);
        // o administrador (usuário 1) que PROPÕE também não aprova
        $id2 = $this->nova();
        $this->entrar(1);
        $this->svc2()->acao($id2, 'iniciar', ['versao' => 1]);
        $this->svc2()->acao($id2, 'propor', ['versao' => 2, 'correcao_tipo' => 'MANTER_QUANTIDADE', 'correcao_texto' => self::JUST]);
        $this->svc2()->acao($id2, 'submeter', ['versao' => 3]);
        $this->erro(function () use ($id2) { $this->svc2()->acao($id2, 'aprovar', ['versao' => 4, 'proposta_versao' => 1, 'decisao_texto' => 'Aprovo a minha proposta.']); }, 403);
        $this->assertSame('EM_APROVACAO', $this->c($id2)->situacao);
        // mas o administrador aprova a proposta de OUTRA pessoa
        $id3 = $this->nova();
        $this->ate_aprovacao($id3, 2);
        $this->entrar(1);
        $this->svc2()->acao($id3, 'aprovar', ['versao' => 4, 'proposta_versao' => 1, 'decisao_texto' => 'Aprovado pelo administrador.']);
        $this->assertSame('APROVADA', $this->c($id3)->situacao);
    }

    public function test_quem_propos_antes_de_uma_devolucao_nao_aprova_a_proposta_refeita_por_outra_pessoa(): void
    {
        $id = $this->nova();
        $this->ate_aprovacao($id, 2);                                               // usuário 2 propõe e envia (v1)
        $this->comum(3, ['fin_conf_ver', 'fin_conf_aprovar']);
        $this->svc2()->acao($id, 'devolver', ['versao' => 4, 'decisao_texto' => 'Faltou o aditivo do contrato.']);
        $this->comum(4, ['fin_conf_ver', 'fin_conf_analisar', 'fin_conf_propor']);   // outra pessoa refaz a proposta (v2)
        $this->svc2()->acao($id, 'propor', ['versao' => 5, 'correcao_tipo' => 'USAR_COTACAO_CONTRATO', 'correcao_texto' => self::JUST]);
        $this->svc2()->acao($id, 'submeter', ['versao' => 6]);
        // o usuário 2 ganha permissão de aprovar, mas foi ele quem propôs a v1
        $this->db->table('com_permissoes')->insert(['usuario_id' => 2, 'acao' => 'fin_conf_aprovar']);
        $this->entrar(2);
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'aprovar', ['versao' => 7, 'proposta_versao' => 2, 'decisao_texto' => 'Aprovo a proposta refeita.']); }, 403, 'não pode aprovar');
        $this->assertNotContains('aprovar', $this->svc2()->detalhe($id)['acoes']);
        // o aprovador que devolveu (usuário 3) nunca propôs e pode decidir
        $this->entrar(3);
        $this->svc2()->acao($id, 'aprovar', ['versao' => 7, 'proposta_versao' => 2, 'decisao_texto' => 'Aprovada com o aditivo.']);
        $this->assertSame('APROVADA', $this->c($id)->situacao);
    }

    public function test_devolucao_volta_para_analise_e_exige_nova_proposta(): void
    {
        $id = $this->nova();
        $this->ate_aprovacao($id, 2);
        $this->comum(3, ['fin_conf_ver', 'fin_conf_aprovar']);
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'devolver', ['versao' => 4, 'decisao_texto' => 'curto']); }, 0, 'motivo da devolução');
        $this->svc2()->acao($id, 'devolver', ['versao' => 4, 'decisao_texto' => 'Falta anexar o aditivo do contrato.']);
        $c = $this->c($id);
        $this->assertSame('EM_ANALISE', $c->situacao);
        $this->assertNull($c->submetida_por_id);
        $this->assertSame(1, (int) $c->proposta_versao);
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'aprovar', ['versao' => 5, 'proposta_versao' => 1, 'decisao_texto' => 'Aprovo mesmo assim.']); }, 0, 'em aprovação');
        // nova proposta (versão 2) pelo analista
        $this->entrar(2);
        $this->svc2()->acao($id, 'propor', ['versao' => 5, 'correcao_tipo' => 'MANTER_QUANTIDADE', 'correcao_texto' => self::JUST]);
        $this->assertSame(2, (int) $this->c($id)->proposta_versao);
    }

    public function test_transicoes_invalidas_sao_recusadas(): void
    {
        $id = $this->nova();
        $this->comum(2, ['fin_conf_ver', 'fin_conf_analisar', 'fin_conf_propor', 'fin_conf_aprovar']);
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'propor', ['versao' => 1, 'correcao_tipo' => 'MANTER_QUANTIDADE', 'correcao_texto' => self::JUST]); }, 0, 'em análise');
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'submeter', ['versao' => 1]); }, 0, 'proposta registrada');
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'aprovar', ['versao' => 1, 'proposta_versao' => 0, 'decisao_texto' => 'Aprovando direto.']); }, 0, 'em aprovação');
        $this->svc2()->acao($id, 'iniciar', ['versao' => 1]);
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'iniciar', ['versao' => 2]); }, 0, '"Pendente"');
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'excluir', ['versao' => 2]); }, 0, 'Ação inválida');
        $this->assertSame('EM_ANALISE', $this->c($id)->situacao);
    }

    public function test_trava_otimista_e_versao_da_proposta(): void
    {
        $id = $this->nova();
        $this->comum(2, ['fin_conf_ver', 'fin_conf_analisar', 'fin_conf_propor']);
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'iniciar', ['versao' => 9]); }, 409, 'alterada por outra pessoa');
        $this->assertSame('PENDENTE', $this->c($id)->situacao);
        $this->svc2()->acao($id, 'iniciar', ['versao' => 1]);
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'iniciar', ['versao' => 1]); }, 409);
        // aprovador leu a proposta v1; o analista a refez (v2) antes de ele aprovar
        $this->svc2()->acao($id, 'propor', ['versao' => 2, 'correcao_tipo' => 'MANTER_QUANTIDADE', 'correcao_texto' => self::JUST]);
        $this->svc2()->acao($id, 'submeter', ['versao' => 3]);
        $this->comum(3, ['fin_conf_ver', 'fin_conf_aprovar']);
        $this->svc2()->acao($id, 'devolver', ['versao' => 4, 'decisao_texto' => 'Detalhar melhor a justificativa.']);
        $this->entrar(2);
        $this->svc2()->acao($id, 'propor', ['versao' => 5, 'correcao_tipo' => 'USAR_COTACAO_CONTRATO', 'correcao_texto' => self::JUST . ' (revisada)']);
        $this->svc2()->acao($id, 'submeter', ['versao' => 6]);
        $this->entrar(3);
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'aprovar', ['versao' => 7, 'proposta_versao' => 1, 'decisao_texto' => 'Aprovo a proposta antiga.']); }, 409, 'proposta mudou');
        $this->svc2()->acao($id, 'aprovar', ['versao' => 7, 'proposta_versao' => 2, 'decisao_texto' => 'Aprovo a proposta revisada.']);
        $this->assertSame('APROVADA', $this->c($id)->situacao);
    }

    public function test_aprovada_e_definitiva_e_bloqueia_novas_acoes_e_documentos(): void
    {
        $id = $this->nova(); $d = $this->doc($id);
        $this->ate_aprovacao($id, 2);
        $this->comum(3, ['fin_conf_ver', 'fin_conf_analisar', 'fin_conf_propor', 'fin_conf_aprovar']);
        $this->svc2()->acao($id, 'aprovar', ['versao' => 4, 'proposta_versao' => 1, 'decisao_texto' => 'Aprovada conforme contrato.']);
        foreach (['iniciar', 'propor', 'submeter', 'aprovar', 'devolver'] as $a) {
            $this->erro(function () use ($id, $a) { $this->svc2()->acao($id, $a, ['versao' => 5, 'proposta_versao' => 1, 'correcao_tipo' => 'MANTER_QUANTIDADE', 'correcao_texto' => self::JUST, 'decisao_texto' => 'Tentativa depois de aprovada.']); });
        }
        $this->erro(function () use ($id, $d) { $this->svc2()->documento($id, $d, ['situacao' => 'NAO_EXISTE']); }, 0, 'já foi aprovada');
        $this->assertSame('APROVADA', $this->c($id)->situacao);
    }

    /* ------------------------------------------------------------------ validação da proposta */

    public function test_validacao_da_proposta_por_tipo(): void
    {
        $this->comum(2, ['fin_conf_ver', 'fin_conf_analisar', 'fin_conf_propor']);
        $cub = $this->nova(); $res = $this->nova(['tipo' => 'RESIDUAL_BAIXA']); $cli = $this->nova(['tipo' => 'CLIENTE_DIVERGENTE']);
        foreach ([$cub, $res, $cli] as $i) { $this->svc2()->acao($i, 'iniciar', ['versao' => 1]); }
        $p = function ($id, $t, $v = null, $x = self::JUST, $ver = 2) { return $this->svc2()->acao($id, 'propor', ['versao' => $ver, 'correcao_tipo' => $t, 'correcao_valor' => $v, 'correcao_texto' => $x]); };
        $this->erro(function () use ($p, $cub) { $p($cub, 'CORRIGIR_PROPORCIONAL'); }, 0, 'Escolha a correção');        // opção de outro tipo
        $this->erro(function () use ($p, $cub) { $p($cub, 'MANTER_QUANTIDADE', null, 'curto'); }, 0, 'ao menos 20');
        $this->erro(function () use ($p, $cub) { $p($cub, 'OUTRA_COTACAO'); }, 0, 'Informe o valor');
        $this->erro(function () use ($p, $cub) { $p($cub, 'OUTRA_COTACAO', '-5'); }, 0, 'maior que zero');
        $this->erro(function () use ($p, $cli) { $p($cli, 'OUTRO_CLIENTE', '12,5'); }, 0, 'número inteiro');
        $p($cub, 'OUTRA_COTACAO', '2.438,51');
        $this->assertEqualsWithDelta(2438.51, (float) $this->c($cub)->correcao_valor, 0.0001);
        $p($res, 'CORRIGIR_PROPORCIONAL');
        $this->assertEqualsWithDelta(187351.86, (float) $this->c($res)->correcao_valor, 0.001);   // valor vem do cadastro, não do usuário
        $p($cli, 'MANTER_CLIENTE_RESERVA');
        $this->assertEquals(731, (int) $this->c($cli)->correcao_valor);
        $p($cub, 'AGUARDAR_DOCUMENTO', '999', self::JUST, 3);                                        // valor ignorado quando não se aplica
        $this->assertNull($this->c($cub)->correcao_valor);
    }

    public function test_so_o_proponente_altera_ou_envia_a_proposta(): void
    {
        $id = $this->nova();
        $this->comum(2, ['fin_conf_ver', 'fin_conf_analisar', 'fin_conf_propor']);
        $this->svc2()->acao($id, 'iniciar', ['versao' => 1]);
        $this->svc2()->acao($id, 'propor', ['versao' => 2, 'correcao_tipo' => 'MANTER_QUANTIDADE', 'correcao_texto' => self::JUST]);
        $this->comum(4, ['fin_conf_ver', 'fin_conf_analisar', 'fin_conf_propor']);
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'propor', ['versao' => 3, 'correcao_tipo' => 'USAR_COTACAO_CONTRATO', 'correcao_texto' => self::JUST]); }, 403, 'Só quem registrou');
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'submeter', ['versao' => 3]); }, 403);
        $this->assertNotContains('submeter', $this->svc2()->detalhe($id)['acoes']);
        $this->assertSame('PROPOSTA', $this->c($id)->situacao);
    }

    /* ------------------------------------------------------------------ permissões */

    public function test_permissao_por_acao_e_menu(): void
    {
        $id = $this->nova();
        // sem nenhuma permissão nem menu
        $this->db->table('usuario_base')->insert(['usuario_id' => 5, 'base_id' => 1]);
        $this->entrar(5);
        $this->erro(function () { $this->svc2()->lista(); }, 403);
        $this->erro(function () use ($id) { $this->svc2()->detalhe($id); }, 403);
        // só consulta
        $this->comum(6, ['fin_conf_ver']);
        $this->assertCount(1, $this->svc2()->lista()['itens']);
        $this->erro(function () use ($id) { $this->svc2()->acao($id, 'iniciar', ['versao' => 1]); }, 403);
        $this->erro(function () use ($id) { $this->svc2()->documento($id, 1, ['situacao' => 'RECEBIDO']); }, 403);
        $d = $this->svc2()->detalhe($id);
        $this->assertSame([], $d['acoes']);
        // permissão sem o menu liberado não vale
        $this->db->table('usuario_base')->insert(['usuario_id' => 7, 'base_id' => 1]);
        $this->db->table('com_permissoes')->insert(['usuario_id' => 7, 'acao' => 'fin_conf_ver']);
        $this->entrar(7);
        $this->assertFalse(FinConferenciaPermissao::pode('fin_conf_ver'));
        // quem não pertence à empresa não passa nem sendo administrador de outra
        $this->db->table('usuario_base')->where('usuario_id', 6)->delete();
        $this->entrar(6);
        $this->erro(function () { $this->svc2()->lista(); }, 403);
        // as quatro ações existem na tela de permissões do Comercial
        foreach (array_keys(config('fin_conferencia.acoes')) as $a) { $this->assertArrayHasKey($a, config('comercial.acoes')); }
    }

    /* ------------------------------------------------------------------ documentos */

    public function test_documentos_checklist_com_trilha(): void
    {
        $id = $this->nova(); $outra = $this->nova(); $d = $this->doc($id); $dOutra = $this->doc($outra);
        $this->comum(2, ['fin_conf_ver', 'fin_conf_analisar']);
        $this->erro(function () use ($id, $d) { $this->svc2()->documento($id, $d, ['situacao' => 'RECEBIDO']); }, 0, 'referência');
        $this->erro(function () use ($id, $d) { $this->svc2()->documento($id, $d, ['situacao' => 'XXX']); }, 0, 'inválida');
        $this->erro(function () use ($id, $dOutra) { $this->svc2()->documento($id, $dOutra, ['situacao' => 'NAO_EXISTE']); }, 404);
        $this->svc2()->documento($id, $d, ['situacao' => 'RECEBIDO', 'referencia' => 'Pasta 12, pág. 3', 'observacao' => 'Cópia simples']);
        $x = $this->db->table('fin_conferencia_documentos')->where('id', $d)->first();
        $this->assertSame('RECEBIDO', $x->situacao);
        $this->assertSame(2, (int) $x->responsavel_id);
        $h = $this->db->table('fin_conferencia_historico')->where('conferencia_id', $id)->where('categoria', 'DOCUMENTO')->get();
        $this->assertCount(1, $h);
        $this->assertSame('RECEBIDO', json_decode($h[0]->dados, true)['depois']['situacao']);
        $r = $this->svc2()->documento($id, $d, ['situacao' => 'RECEBIDO', 'referencia' => 'Pasta 12, pág. 3', 'observacao' => 'Cópia simples']);   // repetir não duplica
        $this->assertSame('Nada mudou neste documento.', $r['message']);
        $this->assertSame(1, $this->db->table('fin_conferencia_historico')->where('conferencia_id', $id)->where('categoria', 'DOCUMENTO')->count());
        $this->assertSame(0, $this->svc2()->detalhe($id)['docs_pendentes']);
        $this->assertSame('PENDENTE', $this->c($id)->situacao);          // documento não muda a situação
    }

    /* ------------------------------------------------------------------ consulta */

    public function test_lista_filtra_e_conta_por_situacao(): void
    {
        $a = $this->nova(['cliente' => 'Maria Souza', 'diferenca' => -100]); $b = $this->nova(['tipo' => 'RESIDUAL_BAIXA', 'situacao' => 'EM_ANALISE', 'fluxo_n' => 777, 'diferenca' => 599.55]);
        $this->nova(['tipo' => 'CLIENTE_DIVERGENTE', 'situacao' => 'APROVADA']);
        $l = $this->svc2()->lista();
        $this->assertSame(3, $l['kpis']['total']);
        $this->assertSame(1, $l['kpis']['situacoes']['PENDENTE']);
        $this->assertSame(1, $l['kpis']['situacoes']['EM_ANALISE']);
        $this->assertEqualsWithDelta(-100, $l['kpis']['diferenca'], 0.001);              // só CUB entra na soma
        $this->assertCount(1, $this->svc2()->lista(['tipo' => 'RESIDUAL_BAIXA'])['itens']);
        $this->assertCount(1, $this->svc2()->lista(['situacao' => 'APROVADA'])['itens']);
        $this->assertCount(1, $this->svc2()->lista(['q' => 'maria'])['itens']);
        $this->assertCount(1, $this->svc2()->lista(['q' => '777'])['itens']);
        $this->assertCount(0, $this->svc2()->lista(['q' => '%'])['itens']);                // curinga do LIKE escapado
        $this->assertCount(3, $this->svc2()->lista(['tipo' => 'INVALIDO'])['itens']);       // filtro desconhecido é ignorado
        $this->assertSame($a, $this->svc2()->lista(['q' => 'Maria'])['itens'][0]['id']);
        $this->assertSame($b, $this->svc2()->lista(['tipo' => 'RESIDUAL_BAIXA'])['itens'][0]['id']);
    }

    public function test_detalhe_nao_cai_quando_o_cadastro_legado_nao_esta_disponivel(): void
    {
        $id = $this->nova();
        $d = $this->svc2()->detalhe($id);
        $this->assertTrue($d['legado']['contrato']['indisponivel']);
        $this->assertTrue($d['legado']['pagamentos']['indisponivel']);
        $this->assertSame('CUB_COTACAO', $d['conferencia']['tipo']);
        $this->assertContains('iniciar', $d['acoes']);
        $this->assertCount(5, $d['opcoes']);
    }

    public function test_pendencia_inexistente_e_tabelas_ausentes_dao_erro_claro(): void
    {
        $this->erro(function () { $this->svc2()->detalhe(999); }, 404, 'não encontrada');
        $this->erro(function () { $this->svc2()->acao(999, 'iniciar', ['versao' => 1]); }, 404);
        foreach (['fin_conferencia_documentos', 'fin_conferencia_historico', 'fin_conferencia_parcelas', 'fin_conferencias'] as $t) { Schema::drop($t); }
        $this->erro(function () { $this->svc2()->lista(); }, 404, 'ainda não está disponível');
    }

    /* ------------------------------------------------------------------ importação */

    private function legado(): void
    {
        Schema::table('ca', function ($t) { $t->string('Ca')->nullable(); });
        $this->db->table('ca')->where('Cod', 1001)->update(['Ca' => 'Residencial Teste']);
        Schema::create('cub', function ($t) { $t->integer('ano'); $t->integer('mes'); $t->decimal('valor_cub', 12, 2); });
        $this->db->table('cub')->insert([['ano' => 2022, 'mes' => 1, 'valor_cub' => 2428.10], ['ano' => 2022, 'mes' => 2, 'valor_cub' => 2438.51], ['ano' => 2026, 'mes' => 12, 'valor_cub' => 3195.36]]);
        Schema::create('cli', function ($t) { $t->integer('Cod')->primary(); $t->string('Razao')->nullable(); $t->string('Nome')->nullable(); });
        $this->db->table('cli')->insert([['Cod' => 100, 'Razao' => 'Cliente A', 'Nome' => ''], ['Cod' => 101, 'Razao' => '', 'Nome' => 'Cliente B']]);
        Schema::create('reservas', function ($t) { $t->integer('Id')->primary(); $t->string('no_apto')->nullable(); $t->string('Desc_apto')->nullable(); $t->integer('cod_cli')->nullable(); $t->integer('centro_custo')->nullable(); });
        $this->db->table('reservas')->insert([
            ['Id' => 50, 'no_apto' => '1101', 'Desc_apto' => 'Apto', 'cod_cli' => 100, 'centro_custo' => 1001],
            ['Id' => 51, 'no_apto' => '1201', 'Desc_apto' => 'Apto', 'cod_cli' => 101, 'centro_custo' => 1001],
            ['Id' => 52, 'no_apto' => '1301', 'Desc_apto' => 'Apto', 'cod_cli' => 100, 'centro_custo' => 1001],
            ['Id' => 60, 'no_apto' => '1401', 'Desc_apto' => 'Apto', 'cod_cli' => 100, 'centro_custo' => 1001],
        ]);
        Schema::create('rec_contratos', function ($t) { $t->integer('id')->primary(); $t->integer('id_reserva'); $t->integer('cod_cli')->nullable(); $t->integer('moeda_id')->nullable(); $t->decimal('valor_cotacao', 14, 4)->nullable(); $t->date('data_base')->nullable(); });
        $this->db->table('rec_contratos')->insert([
            ['id' => 10, 'id_reserva' => 50, 'cod_cli' => 100, 'moeda_id' => 1, 'valor_cotacao' => 2428.10, 'data_base' => '2022-01-10'],   // CUB divergente
            ['id' => 11, 'id_reserva' => 52, 'cod_cli' => 100, 'moeda_id' => 1, 'valor_cotacao' => 2428.10, 'data_base' => '2022-01-10'],   // CUB certo
            ['id' => 12, 'id_reserva' => 51, 'cod_cli' => 100, 'moeda_id' => 2, 'valor_cotacao' => 1, 'data_base' => '2022-01-10'],          // cliente diverge
        ]);
        Schema::create('fluxo', function ($t) {
            $t->integer('N')->primary(); $t->string('Dpl')->nullable(); $t->decimal('Valor', 14, 2); $t->decimal('valor_em_cub', 14, 8)->nullable(); $t->date('DataPagto')->nullable(); $t->date('DataVenc')->nullable();
            $t->integer('id_reserva')->nullable(); $t->integer('Fornecedor')->nullable(); $t->timestamp('created_at')->nullable(); $t->timestamp('updated_at')->nullable();
        });
        $f = function ($n, $dpl, $valor, $cub, $res, $criado = '2022-03-01 10:00:00', $forn = 100) { return ['N' => $n, 'Dpl' => $dpl, 'Valor' => $valor, 'valor_em_cub' => $cub, 'id_reserva' => $res, 'Fornecedor' => $forn, 'DataVenc' => '2027-03-10', 'created_at' => $criado, 'updated_at' => $criado]; };
        $this->db->table('fluxo')->insert([
            $f(900, '1101/01', 12192.55, 5.0, 50), $f(901, '1101/02', 12140.50, 5.0, 50),                       // 900 diverge (cotação de fev/22), 901 confere
            $f(950, '1301/01', 12140.50, 5.0, 52),                                                                 // contrato 11: confere
            $f(960, '1201/01', 1000, null, 51, '2022-03-01 10:00:00', 100), $f(961, '1201/02', 1000, null, 51, '2022-03-01 10:00:00', 101),
            $f(2000, 'X/01', 37660.19, 15.4439, 60), $f(2001, 'X/01', 186752.31, 76.5846, 60),                     // residual gravado
        ]);
        Schema::create('rec_parcelas', function ($t) { $t->increments('id'); $t->integer('contrato_id'); $t->integer('fluxo_n'); $t->string('tipo')->default('PARCELA'); $t->date('vencimento')->nullable(); $t->decimal('qtd_cub', 14, 8)->nullable(); $t->integer('ativa')->default(1); $t->integer('renegociacao_id')->nullable(); $t->timestamp('updated_at')->nullable(); });
        $this->db->table('rec_parcelas')->insert([
            ['contrato_id' => 10, 'fluxo_n' => 900, 'vencimento' => '2027-03-10', 'qtd_cub' => 5.0, 'updated_at' => '2022-03-01 10:00:00'],
            ['contrato_id' => 10, 'fluxo_n' => 901, 'vencimento' => '2027-04-10', 'qtd_cub' => 5.0, 'updated_at' => '2022-03-01 10:00:00'],
            ['contrato_id' => 11, 'fluxo_n' => 950, 'vencimento' => '2027-03-10', 'qtd_cub' => 5.0, 'updated_at' => '2022-03-01 10:00:00'],
        ]);
        Schema::create('rec_recebimentos', function ($t) { $t->integer('id')->primary(); $t->integer('id_reserva'); $t->date('data'); $t->decimal('valor_recebido', 14, 2); $t->string('usuario')->nullable(); $t->timestamp('created_at')->nullable(); $t->timestamp('estornado_em')->nullable(); });
        $this->db->table('rec_recebimentos')->insert(['id' => 1, 'id_reserva' => 60, 'data' => '2026-12-14', 'valor_recebido' => 50000, 'usuario' => 'financeiro', 'created_at' => '2026-12-14 15:00:00']);
        Schema::create('rec_recebimento_itens', function ($t) { $t->increments('id'); $t->integer('recebimento_id'); $t->integer('fluxo_n'); $t->integer('criado')->default(0); $t->text('antes')->nullable(); $t->decimal('corrigido', 14, 2)->nullable(); $t->decimal('pago', 14, 2)->nullable(); });
        $this->db->table('rec_recebimento_itens')->insert([
            ['recebimento_id' => 1, 'fluxo_n' => 2000, 'criado' => 0, 'antes' => json_encode(['Valor' => 225012.05, 'valor_em_cub' => 92.2744, 'Dpl' => 'X/01']), 'corrigido' => 298739.91, 'pago' => 50000],
            ['recebimento_id' => 1, 'fluxo_n' => 2001, 'criado' => 1, 'antes' => null, 'corrigido' => null, 'pago' => null],
        ]);
        file_put_contents($this->dirBackups . DIRECTORY_SEPARATOR . 'backup_ajuste_teste.json', json_encode(['gerado' => '2026-12-15 21:44:00', 'obs' => 'ajuste de teste', 'unidades' => ['50' => ['x' => 1]]]));
        config(['fin_conferencia.importacao.titulos_residuais' => [2001], 'fin_conferencia.importacao.ajustes_desde' => '2026-12-15']);
    }

    private function importar(bool $gravar)
    {
        return (new FinConferenciaImportador($this->db, 'Teste'))->importar($gravar);
    }

    private function snapshotLegado(): string
    {
        $t = [];
        foreach (['ca', 'cub', 'cli', 'reservas', 'rec_contratos', 'fluxo', 'rec_parcelas', 'rec_recebimentos', 'rec_recebimento_itens', 'com_contratos', 'com_recebiveis', 'fin_receber', 'fin_receber_parcelas'] as $n) { $t[$n] = $this->db->table($n)->get()->toArray(); }
        return md5(json_encode($t));
    }

    public function test_importacao_simula_sem_gravar_e_depois_grava_so_nas_tabelas_da_conferencia(): void
    {
        $this->legado();
        $legado = $this->snapshotLegado();
        $sql = [];
        DB::listen(function ($q) use (&$sql) { $sql[] = $q->sql; });
        $sim = $this->importar(false);
        $this->assertFalse($sim['gravou']);
        $this->assertSame(3, $sim['totais']['a_criar']);
        $this->assertSame(0, $this->db->table('fin_conferencias')->count());
        $r = $this->importar(true);
        $this->assertTrue($r['gravou']);
        $chaves = $this->db->table('fin_conferencias')->orderBy('chave')->pluck('tipo', 'chave')->all();
        $this->assertSame(['CLIENTE:contrato:12' => 'CLIENTE_DIVERGENTE', 'CUB:contrato:10' => 'CUB_COTACAO', 'RESIDUAL:2001' => 'RESIDUAL_BAIXA'], $chaves);
        // legado intacto e toda escrita só em fin_conferencia*
        $this->assertSame($legado, $this->snapshotLegado());
        $escritas = array_filter($sql, function ($q) { return !preg_match('/^\s*(select|pragma|create|drop|alter|savepoint|release)/i', $q); });
        $this->assertNotEmpty($escritas);
        foreach ($escritas as $q) { $this->assertMatchesRegularExpression('/^\s*(insert into|update|delete from)\s+"fin_conferencia/i', $q, $q); }
    }

    public function test_importacao_cub_residual_e_cliente_com_os_valores_do_cadastro(): void
    {
        $this->legado();
        $this->importar(true);
        $cub = $this->db->table('fin_conferencias')->where('chave', 'CUB:contrato:10')->first();
        $this->assertSame(1, (int) $cub->parcelas_afetadas);                      // só a 900; a 901 confere
        $this->assertEqualsWithDelta(12192.55, (float) $cub->valor_afetado, 0.001);
        $this->assertEqualsWithDelta(12192.55 - 5 * 2428.10, (float) $cub->diferenca_base, 0.01);   // 52,05
        $this->assertSame('1101 / Apto', $cub->unidade);
        $this->assertSame('Cliente A', $cub->cliente);
        $this->assertSame('Residencial Teste', $cub->empreendimento);
        $r = json_decode($cub->resumo, true);
        $this->assertSame('2022-01', $r['contrato']['mes_cub_contratual']);
        $this->assertSame('2022-02', $r['contrato']['mes_cub_utilizado']);
        $this->assertSame(1, $r['contrato']['diferenca_meses']);
        $p = $this->db->table('fin_conferencia_parcelas')->where('conferencia_id', $cub->id)->first();
        $this->assertSame(900, (int) $p->fluxo_n);
        $this->assertEqualsWithDelta(2438.51, (float) $p->cotacao_implicita, 0.0001);
        $this->assertSame('2022-02', $p->mes_cub_implicito);

        $res = $this->db->table('fin_conferencias')->where('chave', 'RESIDUAL:2001')->first();
        $this->assertEqualsWithDelta(599.55, (float) $res->diferenca, 0.01);
        $rr = json_decode($res->resumo, true);
        $this->assertEqualsWithDelta(187351.86, $rr['residual_esperado'], 0.01);
        $this->assertEqualsWithDelta(186752.31, $rr['residual_gravado'], 0.001);
        $this->assertEqualsWithDelta(186752.31, $rr['valores_auto']['MANTER_GRAVADO'], 0.001);
        $this->assertEqualsWithDelta(187351.86, $rr['valores_auto']['CORRIGIR_PROPORCIONAL'], 0.01);
        $this->assertSame(2000, $rr['titulo_pago']);

        $cl = $this->db->table('fin_conferencias')->where('chave', 'CLIENTE:contrato:12')->first();
        $rc = json_decode($cl->resumo, true);
        $this->assertSame(100, $rc['cliente_contrato']['cod']);
        $this->assertSame(101, $rc['cliente_reserva']['cod']);
        $this->assertSame('Cliente B', $rc['cliente_reserva']['nome']);            // sem Razao: usa Nome
        $this->assertSame(100, $rc['valores_auto']['MANTER_CLIENTE_CONTRATO']);
        $this->assertCount(2, $rc['titulos_por_cliente']);
        // cada pendência nasce com documentos, histórico de importação e situação PENDENTE
        foreach ($this->db->table('fin_conferencias')->get() as $c) {
            $this->assertSame('PENDENTE', $c->situacao);
            $this->assertGreaterThan(0, $this->db->table('fin_conferencia_documentos')->where('conferencia_id', $c->id)->count());
            $this->assertSame(1, $this->db->table('fin_conferencia_historico')->where('conferencia_id', $c->id)->where('categoria', 'IMPORTACAO')->count());
        }
        // o backup que cita a reserva 50 vira ajuste manual; o legado do recebimento da reserva 60 vira histórico
        $this->assertSame(1, $this->db->table('fin_conferencia_historico')->where('conferencia_id', $cub->id)->where('categoria', 'AJUSTE_MANUAL')->count());
        $this->assertGreaterThan(0, $this->db->table('fin_conferencia_historico')->where('conferencia_id', $res->id)->where('acao', 'Recebimento lançado')->count());
    }

    public function test_importacao_e_idempotente_e_preserva_decisoes(): void
    {
        $this->legado();
        $this->importar(true);
        $antes = [$this->db->table('fin_conferencias')->count(), $this->db->table('fin_conferencia_parcelas')->count(), $this->db->table('fin_conferencia_historico')->count(), $this->db->table('fin_conferencia_documentos')->count()];
        $id = (int) $this->db->table('fin_conferencias')->where('chave', 'CUB:contrato:10')->value('id');
        $this->entrar(1);
        $this->svc2()->acao($id, 'iniciar', ['versao' => 1]);
        $histApos = $this->db->table('fin_conferencia_historico')->count();
        $r = $this->importar(true);
        $this->assertFalse($r['gravou']);
        $this->assertSame(0, $r['totais']['a_criar']);
        $this->assertSame(3, $r['totais']['ja_existentes']);
        $this->assertSame($antes[0], $this->db->table('fin_conferencias')->count());
        $this->assertSame($antes[1], $this->db->table('fin_conferencia_parcelas')->count());
        $this->assertSame($histApos, $this->db->table('fin_conferencia_historico')->count());
        $this->assertSame($antes[3], $this->db->table('fin_conferencia_documentos')->count());
        $this->assertSame('EM_ANALISE', $this->c($id)->situacao);                  // a decisão não é sobrescrita
    }

    public function test_importacao_reverte_tudo_se_algo_falhar_no_meio(): void
    {
        $this->legado();
        Schema::drop('fin_conferencia_documentos');                                // simula falha na última etapa da gravação
        $falhou = false;
        try { $this->importar(true); } catch (\Throwable $e) { $falhou = true; }
        $this->assertTrue($falhou, 'A importação devia falhar com a tabela de documentos ausente.');
        $this->assertSame(0, $this->db->table('fin_conferencias')->count());
        $this->assertSame(0, $this->db->table('fin_conferencia_parcelas')->count());
        $this->assertSame(0, $this->db->table('fin_conferencia_historico')->count());
    }

    public function test_importacao_aceita_legado_sem_tabelas_de_historico(): void
    {
        $this->legado();
        $this->importar(true);
        // rec_ligacoes, rec_vencimentos, rec_renegociacoes e rec_entregas não existem no teste: a importação segue sem esse histórico
        $this->assertSame(3, $this->db->table('fin_conferencias')->count());
    }

    /* ------------------------------------------------------------------ rotas, menu e tela */

    public function test_rotas_menu_e_view_estao_registrados(): void
    {
        foreach (['index', 'lista', 'detalhe', 'acao', 'documento'] as $r) { $this->assertNotNull(route('conferenciaFinanceira.' . $r, [], false), $r); }
        $this->assertSame('/financeiro/conferencia', route('conferenciaFinanceira.index', [], false));
        $this->assertSame('conferenciaFinanceira.index', config('fin_conferencia.rota_menu'));
        $this->assertStringContainsString('conferenciaFinanceira.index', file_get_contents(base_path('database/seeders/MenuFinanceiroSeeder.php')));
        $this->assertStringContainsString('conferenciaFinanceira.index', file_get_contents(base_path('database/seeders/MenuSeeder.php')));
        $php = Blade::compileString(file_get_contents(resource_path('views/financeiro/conferencia/index.blade.php')));
        $f = tempnam(sys_get_temp_dir(), 'bld') . '.php';
        file_put_contents($f, $php);
        exec('"' . PHP_BINARY . '" -l ' . escapeshellarg($f) . ' 2>&1', $out, $cod);
        @unlink($f);
        $this->assertSame(0, $cod, implode("\n", $out));
    }
}
