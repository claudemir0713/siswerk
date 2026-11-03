<?php

namespace Tests\Feature\Cobranca;

use App\Models\Cobranca\TituloCobranca;
use App\Services\Cobranca\ConfiguracaoService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class BradescoTest extends CobrancaTestCase
{
    private const REG = 'cobranca-registro/v1/cobranca';

    private const CONS = 'cobranca-consulta/v1/consultar';

    protected function setUp(): void
    {
        parent::setUp();
        config(['cobranca.bradesco.autenticacao_liberada' => true, 'cobranca.bradesco.webhook_liberado' => true]);
        Carbon::setTestNow(Carbon::parse('2026-11-03 10:00:00', config('app.timezone')));
    }

    private function rotas(array $mais = []): array
    {
        return $mais + [
            'POST /token' => Http::response(['access_token' => 'brad-tok', 'expires_in' => 3600]),
            'POST '.self::REG => Http::response(['status' => 0, 'linhaDigitavel' => '23790123456789', 'cdBarras' => '2379999', 'nuTituloGerado' => 1]),
        ];
    }

    public function testSemAutenticacaoLiberadaNadaSai(): void
    {
        config(['cobranca.bradesco.autenticacao_liberada' => false]);
        $this->fake($this->rotas());
        $t = $this->servico()->emitir($this->conta('bradesco'), $this->fluxo(), [])->fresh();
        $this->assertSame('rascunho', $t->status);
        $this->assertStringContainsString('não está liberada', $t->mensagem);
        Http::assertNothingSent();
    }

    public function testRegistroMontaOPayloadDoManual(): void
    {
        $this->fake($this->rotas());
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($this->conta('bradesco', ['multa_percentual' => 2, 'juros_percentual' => 1]), $n, [])->fresh();

        $this->assertSame('registrado', $t->status);
        $this->assertSame('23790123456789', $t->linha_digitavel);
        $this->assertSame('00000000001', $t->nosso_numero);
        $b = Http::recorded(fn ($r) => str_contains($r->url(), self::REG))->first()[0]->data();
        $this->assertSame('123400000001234567', $b['nuNegociacao']);   // agencia + 0000000 + conta
        $this->assertSame(9, $b['idProduto']);
        $this->assertSame(1, $b['nuTitulo']);
        $this->assertEquals(150.0, $b['vlNominalTitulo']);
        $this->assertSame(2, $b['qtdeDiasMulta']);   // dias + 1 (a API subtrai 1)
        $this->assertSame('CLIENTE TESTE LTDA', $b['nomePagador']);
        $this->assertSame(89201, $b['cepPagador']);
        $this->assertSame(0, $b['complementoCepPagador'] - 0);
        $this->assertSame('RUA DAS FLORES', $b['logradouroPagador']);
        $this->assertSame(2, $b['cdIndCpfcnpjPagador']);
    }

    public function testForaDaJanelaDe0hAs3hNadaEEnviado(): void
    {
        $this->fake($this->rotas());
        Carbon::setTestNow(Carbon::parse('2026-11-03 01:30:00', config('app.timezone')));
        $t = $this->servico()->emitir($this->conta('bradesco'), $this->fluxo(), [])->fresh();
        $this->assertSame('rascunho', $t->status);
        $this->assertStringContainsString('00h00 e 03h00', $t->mensagem);
        $this->assertSame(0, $this->enviadas('POST', self::REG));

        Carbon::setTestNow(Carbon::parse('2026-11-03 03:10:00', config('app.timezone')));
        $this->servico()->reenviar($t->id);
        $this->assertSame('registrado', $t->fresh()->status);
    }

    public function testTituloJaCadastradoEConfirmadoPorConsulta(): void
    {
        $this->fake($this->rotas(['POST '.self::REG => Http::response(['status' => 400, 'codStatus10' => 69, 'mensagem' => 'Título já cadastrado']),
            'POST '.self::CONS => Http::response(['titulo' => ['codStatus' => 1, 'linhaDigitavel' => '2379000']])]));
        $t = $this->servico()->emitir($this->conta('bradesco'), $this->fluxo(), [])->fresh();
        $this->assertSame('processando', $t->status);
        $this->servico()->consultar($t);
        $this->assertSame('registrado', $t->fresh()->status);
    }

    public function testConsultaPagoBaixaOFinanceiro(): void
    {
        $this->fake($this->rotas(['POST '.self::CONS => Http::response(['titulo' => ['codStatus' => 61, 'vlrPagto' => '150.00', 'dtPagto' => '05112026']])]));
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($this->conta('bradesco'), $n, [])->fresh();
        $this->servico()->consultar($t);
        $this->assertSame('2026-11-05', $this->fluxoLinha($n)->DataPagto);
        $this->assertSame('liquidado', $t->fresh()->status);
    }

    public function testBaixadoNoBancoEncerraSemMexerNoFinanceiro(): void
    {
        $this->fake($this->rotas(['POST '.self::CONS => Http::response(['titulo' => ['codStatus' => 57]])]));
        $n = $this->fluxo();
        $t = $this->servico()->emitir($this->conta('bradesco'), $n, [])->fresh();
        $this->servico()->consultar($t);
        $this->assertSame('cancelado', $t->fresh()->status);
        $this->assertNull($this->fluxoLinha($n)->ValorPagto);
    }

    public function testCancelamentoEnviaBaixaCodigo57(): void
    {
        $this->fake($this->rotas(['POST cobranca-baixa/v1/baixar' => Http::response(['status' => 200, 'mensagem' => 'OK'])]));
        $t = $this->servico()->emitir($this->conta('bradesco'), $this->fluxo(), [])->fresh();
        $this->assertTrue($this->servico()->cancelar($t->id)['ok']);
        $b = Http::recorded(fn ($r) => str_contains($r->url(), 'cobranca-baixa'))->first()[0]->data();
        $this->assertSame(57, $b['codigoBaixa']);
        $this->assertSame('cancelado', $t->fresh()->status);
    }

    /* ------------------------------ webhook ------------------------------ */

    private function webhook(): array
    {
        $c = $this->conta('bradesco');
        $token = app(ConfiguracaoService::class)->gerarWebhook($c);

        return [$c, $token];
    }

    public function testWebhookSoManda_ConsultarEABaixaDependeDaConfirmacaoDoBanco(): void
    {
        $this->fake($this->rotas(['POST '.self::CONS => Http::response(['titulo' => ['codStatus' => 1, 'vlrPagto' => '0']])]));   // banco diz: ainda em aberto
        [$c, $token] = $this->webhook();
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($c, $n, [])->fresh();

        // aviso falso/forjado de pagamento
        $this->postJson(route('cobranca.webhook', ['provedor' => 'bradesco', 'token' => $token]), ['tipoEvento' => 'P', 'nossoNumero' => '00000000001', 'valorPagamento' => '150.00', 'dataPagamento' => '2026-11-05'])
            ->assertOk()->assertJson(['recebido' => true]);
        $this->assertNull($this->fluxoLinha($n)->ValorPagto, 'o aviso sozinho nao baixa');
        $this->assertSame(1, $this->enviadas('POST', self::CONS), 'o aviso disparou a consulta de confirmacao');

        // agora o banco confirma
        $this->rotas['POST '.self::CONS] = Http::response(['titulo' => ['codStatus' => 61, 'vlrPagto' => '150.00', 'dtPagto' => '05112026']]);
        $this->postJson(route('cobranca.webhook', ['provedor' => 'bradesco', 'token' => $token]), ['tipoEvento' => 'P', 'nossoNumero' => '00000000001'])->assertOk();
        $this->assertSame('2026-11-05', $this->fluxoLinha($n)->DataPagto);
        // aviso repetido: sem baixa em duplicidade
        $this->postJson(route('cobranca.webhook', ['provedor' => 'bradesco', 'token' => $token]), ['tipoEvento' => 'P', 'nossoNumero' => '00000000001'])->assertOk();
        $this->assertSame(1, \App\Models\Cobranca\RetornoCobranca::count());
    }

    public function testWebhookComTokenErradoOuDesligadoNaoRevelaNada(): void
    {
        $this->fake($this->rotas());
        [$c, $token] = $this->webhook();
        $this->postJson(route('cobranca.webhook', ['provedor' => 'bradesco', 'token' => 'sqlite.'.$c->id.'.errado']), ['tipoEvento' => 'P', 'nossoNumero' => '1'])->assertNotFound();
        $this->postJson(route('cobranca.webhook', ['provedor' => 'bradesco', 'token' => 'base_que_nao_existe.1.x']), [])->assertNotFound();
        $this->postJson(route('cobranca.webhook', ['provedor' => 'inter', 'token' => $token]), [])->assertNotFound();   // token de outro banco
        config(['cobranca.bradesco.webhook_liberado' => false]);
        $this->postJson(route('cobranca.webhook', ['provedor' => 'bradesco', 'token' => $token]), ['tipoEvento' => 'P', 'nossoNumero' => '1'])->assertNotFound();
        Http::assertNothingSent();
    }

    public function testWebhookDeBoletoDesconhecidoEhRecebidoMasNaoConsulta(): void
    {
        $this->fake($this->rotas());
        [$c, $token] = $this->webhook();
        $this->postJson(route('cobranca.webhook', ['provedor' => 'bradesco', 'token' => $token]), ['tipoEvento' => 'P', 'nossoNumero' => '99999999999'])->assertOk();
        $this->assertSame(0, TituloCobranca::count());
        Http::assertNothingSent();
    }
}
