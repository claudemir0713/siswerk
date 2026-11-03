<?php

namespace Tests\Feature\Cobranca;

use App\Models\Cobranca\ConfiguracaoCobranca;
use App\Models\Cobranca\EventoCobranca;
use App\Models\Cobranca\TituloCobranca;
use App\Models\User;
use App\Services\Cobranca\CobrancaException;
use App\Services\Cobranca\ConfiguracaoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;

class SegurancaEControleTest extends CobrancaTestCase
{
    private const API = 'cdpj-sandbox.partners.uatinter.co/cobranca/v3/cobrancas';

    private function rotasInter(): array
    {
        return [
            'POST /oauth/v2/token' => Http::response(['access_token' => 'TOKEN-SECRETO-XYZ', 'expires_in' => 3600]),
            'POST '.self::API => Http::response(['codigoSolicitacao' => 'cod-1']),
            'GET '.self::API.'/cod-1' => Http::response(['cobranca' => ['situacao' => 'A_RECEBER'], 'boleto' => ['linhaDigitavel' => '001']]),
        ];
    }

    private function usuario(array $rotas = []): User
    {
        $u = new User(['id' => 1, 'name' => 'Teste']);
        foreach ($rotas as $r) {
            $id = DB::table('menu')->insertGetId(['rota' => $r]);
            DB::table('menu_usuario')->insert(['usuarioId' => 1, 'menuId' => $id]);
        }
        View::composer('layouts.model', fn ($v) => $v->with('menu', ''));
        $this->actingAs($u);

        return $u;
    }

    /* ------------------------------ segredos ------------------------------ */

    public function testCredenciaisFicamCifradasNoBancoENaoVazamNemNaTelaNemNaAuditoria(): void
    {
        $this->fake($this->rotasInter());
        $c = $this->conta('inter');
        $cru = (string) DB::table('cobranca_configuracoes')->where('id', $c->id)->value('credenciais');
        $this->assertStringNotContainsString('SEGREDO-INTER-123', $cru);
        $this->assertStringNotContainsString('client_secret', $cru);
        $this->assertSame('SEGREDO-INTER-123', $c->fresh()->cred('client_secret'));   // descriptografa com a APP_KEY

        $this->servico()->consultar($this->servico()->emitir($c, $this->fluxo(), [])->fresh());

        $publica = json_encode(app(ConfiguracaoService::class)->publica($c->fresh()));
        $this->assertStringNotContainsString('SEGREDO-INTER-123', $publica);
        $this->assertStringNotContainsString('"credenciais"', $publica);
        $this->assertContains('client_secret', json_decode($publica, true)['credenciais_definidas']);

        $trilha = json_encode(EventoCobranca::all()->toArray());
        $this->assertGreaterThan(0, EventoCobranca::count());
        $this->assertStringNotContainsString('SEGREDO-INTER-123', $trilha);
        $this->assertStringNotContainsString('TOKEN-SECRETO-XYZ', $trilha);
        $this->assertStringNotContainsString('Bearer', $trilha);
    }

    public function testProducaoFicaBloqueadaEPeloMenosNenhumaRequisicaoSai(): void
    {
        $this->fake($this->rotasInter());
        $c = $this->conta('inter', ['ambiente' => 'producao']);
        $t = $this->servico()->emitir($c, $this->fluxo(), [])->fresh();
        $this->assertSame('rascunho', $t->status);
        $this->assertStringContainsString('PRODUÇÃO', $t->mensagem);
        Http::assertNothingSent();
        $this->assertFalse(app(\App\Services\Cobranca\FabricaProvedores::class)->daConfig($c)->testar($c)['ok']);
        Http::assertNothingSent();
    }

    public function testSalvarContaMantemSegredoEmBrancoValidaPemEExigeCompletaParaAtivar(): void
    {
        $svc = app(ConfiguracaoService::class);
        $c = $svc->salvar('inter', ['ambiente' => 'sandbox', 'cnpj_beneficiario' => '11.222.333/0001-81', 'client_id' => 'abc', 'client_secret' => 'S1', 'ativo' => '0']);
        $this->assertSame('11222333000181', $c->cnpj_beneficiario);
        $c2 = $svc->salvar('inter', ['client_id' => 'abc2', 'client_secret' => ''], $c->id);   // em branco = mantem
        $this->assertSame('S1', $c2->cred('client_secret'));
        $this->assertSame('abc2', $c2->cred('client_id'));

        try {
            $svc->salvar('inter', ['usa_mtls' => '1', 'ativo' => '1'], $c->id);
            $this->fail('deveria recusar ativar sem certificado');
        } catch (CobrancaException $e) {
            $this->assertStringContainsString('certificado', $e->getMessage());
        }
        try {
            $svc->salvar('inter', ['certificado_pem' => 'isto nao e PEM'], $c->id);
            $this->fail('deveria recusar PEM invalido');
        } catch (CobrancaException $e) {
            $this->assertStringContainsString('PEM', $e->getMessage());
        }
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $svc->salvar('inter', ['ambiente' => 'sandbox'], 999);   // conta inexistente (a tela responde 404)
    }

    public function testTokenDoWebhookEGuardadoSoComoHash(): void
    {
        $c = $this->conta('inter');
        $token = app(ConfiguracaoService::class)->gerarWebhook($c);
        [$base, $id, $segredo] = explode('.', $token);
        $this->assertSame($this->base, $base);
        $c->refresh();
        $this->assertStringNotContainsString($segredo, (string) DB::table('cobranca_configuracoes')->where('id', $c->id)->value('webhook_token_hash'));
        $this->assertTrue(app(ConfiguracaoService::class)->segredoConfere($c, $segredo));
        $this->assertFalse(app(ConfiguracaoService::class)->segredoConfere($c, $segredo.'x'));
    }

    /* ------------------------------ permissao e painel (JSON) ------------------------------ */

    public function testSemPermissaoDeMenuNegaAcesso(): void
    {
        $this->usuario([]);
        $this->get(route('cobranca.index'))->assertForbidden();
        $this->getJson(route('cobranca.dados', 'resumo'))->assertForbidden();
        $this->postJson(route('cobranca.registrar'), ['n' => 1, 'config_id' => 1])->assertForbidden();
        $this->getJson(route('cobranca.configuracao'))->assertForbidden();
    }

    public function testConfiguracaoDeContasUsaAMesmaPermissaoDoPainel(): void
    {
        $this->usuario(['cobranca.index']);
        $this->get(route('cobranca.index'))->assertOk()->assertSee('Cobrança bancária')->assertSee('cbbAbas', false);
        $this->getJson(route('cobranca.dados', 'resumo'))->assertOk()->assertJsonStructure(['kpis' => ['aberto', 'liquidado_mes', 'vencidos', 'pendencias'], 'meses', 'atividade', 'proximos']);
        $this->getJson(route('cobranca.configuracao'))->assertOk();
        $this->get(route('cobranca.configuracao'))->assertOk()->assertSee('cbbAbas', false);   // pelo navegador abre o painel na aba de configuracao
    }

    public function testFluxoPeloPainelGerarBoletoConsultarImprimirECancelar(): void
    {
        $this->fake($this->rotasInter() + ['POST '.self::API.'/cod-1/cancelar' => Http::response([], 202)]);
        $this->usuario(['cobranca.index']);
        $c = $this->conta('inter');
        $n = $this->fluxo(150.00);

        $this->getJson(route('cobranca.elegiveis'))->assertOk()->assertJsonPath('itens.0.n', $n)->assertJsonPath('itens.0.cliente', 'Cliente Teste Ltda');
        $prev = $this->postJson(route('cobranca.previa'), ['n' => $n, 'config_id' => $c->id])->assertOk();
        $prev->assertJsonPath('provedor', 'inter')->assertJsonPath('erros', [])->assertJsonPath('payload.seuNumero', '1234/1')->assertJsonStructure(['regras' => ['multa' => ['percentual'], 'juros' => ['percentual']], 'pagador']);

        $this->postJson(route('cobranca.registrar'), ['n' => $n, 'config_id' => $c->id])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('status', 'processando');
        $t = TituloCobranca::firstOrFail();
        $this->assertSame('Teste', $t->user_nome);
        $this->getJson(route('cobranca.dados', 'boletos'))->assertOk()->assertJsonPath('itens.0.status', 'processando')->assertJsonPath('total', 1);

        $this->postJson(route('cobranca.consultar', $t->id))->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('registrado', $t->fresh()->status);
        $this->getJson(route('cobranca.detalhe', $t->id))->assertOk()->assertJsonPath('boleto.linha_digitavel', '001')->assertJsonStructure(['boleto' => ['regras', 'pagador', 'eventos']]);
        $this->get(route('cobranca.imprimir', $t->id))->assertOk()->assertSee('001');
        $this->getJson(route('cobranca.dados', 'auditoria'))->assertOk()->assertJsonStructure(['itens' => [['id', 'quando', 'operacao', 'resultado', 'mensagem']]]);

        // mesmo titulo de novo: recusa com mensagem, sem criar outro
        $this->postJson(route('cobranca.registrar'), ['n' => $n, 'config_id' => $c->id])->assertStatus(422)->assertJsonPath('ok', false);
        $this->assertSame(1, TituloCobranca::count());

        $this->postJson(route('cobranca.cancelar', $t->id))->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('cancelado', $t->fresh()->status);
        $this->assertNull($this->fluxoLinha($n)->ValorPagto);
    }

    public function testPendenciaPeloPainelBaixarEDescartar(): void
    {
        $this->fake($this->rotasInter());
        $this->usuario(['cobranca.index']);
        $c = $this->conta('inter');
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($c, $n, [])->fresh();
        $this->rotas['GET '.self::API.'/cod-1'] = Http::response(['cobranca' => ['situacao' => 'RECEBIDO', 'valorTotalRecebido' => '100.00', 'dataSituacao' => '2026-11-05']]);
        $this->servico()->consultar($t);

        $r = $this->getJson(route('cobranca.dados', 'pendencias'))->assertOk()->assertJsonPath('abertas', 1)->assertJsonPath('itens.0.tipo_rotulo', 'Pagamento parcial');
        $id = $r->json('itens.0.id');
        $this->getJson(route('cobranca.dados', 'liquidacoes'))->assertOk()->assertJsonPath('kpis.pendentes.qtd', 1);
        $this->postJson(route('cobranca.tratar', $id), ['acao' => 'baixar'])->assertOk()->assertJsonPath('ok', true);
        $this->assertEquals(150.00, $this->fluxoLinha($n)->ValorPagto);   // baixa pelo valor do financeiro, como diz a tela
        $this->postJson(route('cobranca.tratar', $id), ['acao' => 'descartar'])->assertStatus(422);   // ja tratada
    }

    public function testConfiguracaoPeloPainelNaoMostraSegredosESalvaConta(): void
    {
        $this->usuario(['cobranca.index']);
        $c = $this->conta('inter');
        $r = $this->getJson(route('cobranca.configuracao'))->assertOk();
        $this->assertStringNotContainsString('SEGREDO-INTER-123', $r->getContent());
        $this->assertContains('client_secret', $r->json('contas.0.credenciais_definidas'));
        $this->assertArrayHasKey('itau', $r->json('campos'));
        $this->postJson(route('cobranca.configuracao.salvar'), ['provedor' => 'inter', 'id' => $c->id, 'apelido' => 'Conta principal', 'client_secret' => ''])->assertOk()->assertJsonPath('id', $c->id);
        $this->assertSame('Conta principal', $c->fresh()->apelido);
        $this->assertSame('SEGREDO-INTER-123', $c->fresh()->cred('client_secret'));
        $this->postJson(route('cobranca.configuracao.salvar'), ['provedor' => 'inter', 'ativo' => '1', 'usa_mtls' => '1', 'client_id' => 'x', 'client_secret' => 'y'])->assertStatus(422);   // incompleta nao ativa
        $url = $this->postJson(route('cobranca.configuracao.webhook', $c->id))->assertOk()->json('url');
        $this->assertStringContainsString('/webhooks/cobranca/inter/sqlite.'.$c->id.'.', $url);
        $this->get(route('cobranca.ajuda'))->assertOk()->assertSee('Como funciona');
    }

    public function testConsultaAgendadaPeloComandoBaixaOsPagosDeCadaConta(): void
    {
        $this->fake($this->rotasInter());
        $c = $this->conta('inter');
        $n = $this->fluxo(150.00);
        $this->servico()->emitir($c, $n, []);
        $this->rotas['GET '.self::API.'/cod-1'] = Http::response(['cobranca' => ['situacao' => 'RECEBIDO', 'valorTotalRecebido' => '150.00', 'dataSituacao' => '2026-11-05']]);

        $r = $this->servico()->consultarAbertos(null, 'job');

        $this->assertSame(1, $r['consultados']);
        $this->assertSame(1, $r['baixados']);
        $this->assertEquals(150.00, $this->fluxoLinha($n)->ValorPagto);
        $this->assertSame(0, $this->servico()->consultarAbertos()['consultados'], 'liquidado nao e mais consultado');
    }

    public function testContaInativaOuSemConsultaAgendadaNaoEConsultada(): void
    {
        $this->fake($this->rotasInter());
        $c = $this->conta('inter');
        $this->servico()->emitir($c, $this->fluxo(), []);
        $c->update(['consulta_agendada' => false]);
        $this->assertSame(0, $this->servico()->consultarAbertos()['consultados']);
    }

    public function testJobFixaABaseERestauraDepois(): void
    {
        $this->fake($this->rotasInter());
        \App\Support\BaseEmpresa::limpar();
        session()->forget('base');
        $this->assertSame('sqlite', \App\Support\BaseEmpresa::nome());   // cai no padrao sem sessao
        (new \App\Jobs\Cobranca\ConsultarLiquidacoes($this->base))->handle();
        $this->assertNull(\App\Support\BaseEmpresa::forcada(), 'o job nao deixa a base fixada');
        $this->assertFalse(\App\Support\BaseEmpresa::valida('base com espaco; drop table'));
    }
}
