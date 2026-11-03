<?php

namespace Tests\Feature\Cobranca;

use App\Models\Cobranca\PendenciaCobranca;
use App\Models\Cobranca\TituloCobranca;
use App\Models\Cobranca\RetornoCobranca;
use App\Services\Cobranca\CobrancaException;
use Illuminate\Support\Facades\Http;

class InterTest extends CobrancaTestCase
{
    private const API = 'cdpj-sandbox.partners.uatinter.co/cobranca/v3/cobrancas';

    private function rotasPadrao(array $mais = []): array
    {
        return $mais + [
            'POST /oauth/v2/token' => Http::response(['access_token' => 'tok-1', 'expires_in' => 3600, 'scope' => 'boleto-cobranca.read boleto-cobranca.write']),
            'POST '.self::API => Http::response(['codigoSolicitacao' => 'cod-111']),
            'GET '.self::API.'/cod-111' => Http::response(['cobranca' => ['codigoSolicitacao' => 'cod-111', 'situacao' => 'A_RECEBER'],
                'boleto' => ['nossoNumero' => '0099', 'linhaDigitavel' => '00190000090123456789', 'codigoBarras' => '0019999'], 'pix' => ['pixCopiaECola' => '000201PIX']]),
        ];
    }

    public function testEmissaoAssincronaFicaProcessandoEConcluiPorConsulta(): void
    {
        $this->fake($this->rotasPadrao(['GET '.self::API.'/cod-111' => Http::response(['cobranca' => ['situacao' => 'EM_PROCESSAMENTO']])]));
        $c = $this->conta('inter');
        $n = $this->fluxo(150.00);

        $t = $this->servico()->emitir($c, $n, []);

        $t = $t->fresh();
        $this->assertSame('processando', $t->status);       // o POST so devolve o codigoSolicitacao
        $this->assertSame('cod-111', $t->codigo_externo);
        $this->assertSame($n, (int) $t->fluxo_ativo);
        $body = Http::recorded(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/cobrancas'))->first()[0]->data();
        $this->assertEquals(150.0, $body['valorNominal']);
        $this->assertSame('1234/1', $body['seuNumero']);
        $this->assertSame(['BOLETO', 'PIX'], $body['formasRecebimento']);

        // o banco conclui: a consulta traz linha digitavel, barras e Pix
        $this->rotas['GET '.self::API.'/cod-111'] = Http::response(['cobranca' => ['situacao' => 'A_RECEBER'], 'boleto' => ['nossoNumero' => '0099', 'linhaDigitavel' => '00190000090123456789', 'codigoBarras' => '0019999'], 'pix' => ['pixCopiaECola' => '000201PIX']]);
        $r = $this->servico()->consultar($t);
        $t->refresh();
        $this->assertTrue($r['ok']);
        $this->assertSame('registrado', $t->status);
        $this->assertSame('00190000090123456789', $t->linha_digitavel);
        $this->assertSame('000201PIX', $t->pix_copia_cola);
        $this->assertNotNull($t->registrado_em);
    }

    public function testNaoPermiteDoisBoletosAtivosParaOMesmoTitulo(): void
    {
        $this->fake($this->rotasPadrao());
        $c = $this->conta('inter');
        $n = $this->fluxo();
        $this->servico()->emitir($c, $n, []);

        $this->expectException(CobrancaException::class);
        $this->expectExceptionMessage('já tem');
        $this->servico()->emitir($c, $n, []);
    }

    public function testTimeoutNaoReenviaAsCegasEAdotaOBoletoJaAceito(): void
    {
        $this->fake($this->rotasPadrao(['POST '.self::API => fn () => Http::failedConnection('cURL error 28: Operation timed out')]));
        $c = $this->conta('inter');
        $n = $this->fluxo();
        $t = $this->servico()->emitir($c, $n, []);
        $this->assertSame('indefinido', $t->fresh()->status);   // pode ter chegado ao banco
        $this->assertSame(1, $this->enviadas('POST', '/cobrancas'));

        // o banco TINHA aceito: a procura por seuNumero acha o codigoSolicitacao
        $this->rotas['GET '.self::API.'?'] = Http::response(['cobrancas' => [['cobranca' => ['codigoSolicitacao' => 'cod-111', 'seuNumero' => '1234/1', 'valorNominal' => 150, 'situacao' => 'A_RECEBER']]]]);
        $this->rotas['GET '.self::API.'/cod-111'] = Http::response(['cobranca' => ['situacao' => 'A_RECEBER'], 'boleto' => ['linhaDigitavel' => '001900']]);
        $this->rotas['POST '.self::API] = Http::response(['codigoSolicitacao' => 'NAO-DEVERIA']);

        $r = $this->servico()->reenviar($t->id);

        $this->assertSame(1, $this->enviadas('POST', '/cobrancas'), 'nao pode haver segundo POST');
        $t->refresh();
        $this->assertSame('cod-111', $t->codigo_externo);
        $this->assertSame('registrado', $t->status);
    }

    public function testErro5xxFicaIndefinidoENaoReenviaDentroDaJanelaDe30Minutos(): void
    {
        $this->fake($this->rotasPadrao(['POST '.self::API => Http::response(['title' => 'indisponivel'], 503)]));
        $c = $this->conta('inter');
        $t = $this->servico()->emitir($c, $this->fluxo(), []);
        $this->assertSame('indefinido', $t->fresh()->status);

        $this->rotas['GET '.self::API.'?'] = Http::response(['cobrancas' => []]);   // nada encontrado
        $r = $this->servico()->reenviar($t->id);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('aguarde', mb_strtolower($r['mensagem']));
        $this->assertSame(1, $this->enviadas('POST', '/cobrancas'));

        // passada a janela de 30 min do Inter e nao encontrado: ai sim reenvia
        \Carbon\Carbon::setTestNow(now()->addMinutes(36));
        $this->rotas['POST '.self::API] = Http::response(['codigoSolicitacao' => 'cod-111']);
        $this->servico()->reenviar($t->id);
        $this->assertSame(2, $this->enviadas('POST', '/cobrancas'));
        $this->assertSame('cod-111', $t->fresh()->codigo_externo);
    }

    public function testRecusaDoBancoLiberaOTituloParaNovoBoleto(): void
    {
        $this->fake($this->rotasPadrao(['POST '.self::API => Http::response(['title' => 'Dados invalidos', 'violacoes' => [['razao' => 'CEP invalido']]], 400)]));
        $c = $this->conta('inter');
        $n = $this->fluxo();
        $t = $this->servico()->emitir($c, $n, [])->fresh();
        $this->assertSame('erro', $t->status);
        $this->assertNull($t->fluxo_ativo);
        $this->assertStringContainsString('recusou', $t->mensagem);

        $this->rotas['POST '.self::API] = Http::response(['codigoSolicitacao' => 'cod-111']);
        $this->assertSame('processando', $this->servico()->emitir($c, $n, [])->fresh()->status);   // nova emissao e aceita
        $this->assertSame(2, \App\Models\Cobranca\TituloCobranca::count());
    }

    public function testPreviaApontaOQueOBancoRecusaria(): void
    {
        $c = $this->conta('inter');
        $n = $this->fluxo(1.00);   // abaixo do minimo de R$ 2,50
        $p = $this->servico()->preparar($c, $n, []);
        $this->assertNotEmpty(array_filter($p['erros'], fn ($e) => str_contains($e, '2,50')));
        $this->expectException(CobrancaException::class);
        $this->servico()->emitir($c, $n, []);
    }

    public function testPagamentoConfirmadoPorConsultaBaixaOFinanceiroUmaSoVez(): void
    {
        $this->fake($this->rotasPadrao());
        $c = $this->conta('inter');
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($c, $n, [])->fresh();
        $this->assertSame('processando', $t->status);   // com a fila sync nao ha consulta encadeada
        $this->servico()->consultar($t);
        $this->assertSame('registrado', $t->fresh()->status);

        $this->rotas['GET '.self::API.'/cod-111'] = Http::response(['cobranca' => ['situacao' => 'RECEBIDO', 'valorTotalRecebido' => '150.00', 'dataSituacao' => '2026-11-05', 'origemRecebimento' => 'PIX']]);
        $r = $this->servico()->consultar($t);
        $this->assertStringContainsString('Baixado', $r['mensagem']);
        $f = $this->fluxoLinha($n);
        $this->assertSame('2026-11-05', $f->DataPagto);
        $this->assertEquals(150.00, $f->ValorPagto);
        $this->assertSame(7, (int) $f->CodBancoMov);
        $this->assertNull($f->DataConc ?? null);   // conciliacao nao e feita aqui
        $t->refresh();
        $this->assertSame('liquidado', $t->status);
        $this->assertEquals(150.00, $t->valor_pago);

        // repeticao (webhook + job + consulta agendada): nada muda, nada duplica
        $this->servico()->consultar($t);
        $this->servico()->consultar($t->fresh());
        $this->assertSame(1, RetornoCobranca::count());
        $this->assertSame(0, PendenciaCobranca::count());
        $this->assertSame('liquidado', $t->fresh()->status);
    }

    public function testPagamentoComValorDiferenteAbreoPendenciaENaoBaixa(): void
    {
        $this->fake($this->rotasPadrao());
        $c = $this->conta('inter');
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($c, $n, [])->fresh();

        $this->rotas['GET '.self::API.'/cod-111'] = Http::response(['cobranca' => ['situacao' => 'RECEBIDO', 'valorTotalRecebido' => '100.00', 'dataSituacao' => '2026-11-05']]);
        $r = $this->servico()->consultar($t);

        $this->assertTrue($r['aviso']);
        $this->assertNull($this->fluxoLinha($n)->ValorPagto, 'financeiro intocado');
        $p = PendenciaCobranca::firstOrFail();
        $this->assertSame('pagamento_parcial', $p->tipo);
        $this->assertSame('aberta', $p->status);
        $this->servico()->consultar($t->fresh());
        $this->assertSame(1, PendenciaCobranca::count(), 'repetir a consulta nao multiplica pendencias');
    }

    public function testBaixaManualDaPendenciaUsaOsDadosConfirmadosPeloUsuario(): void
    {
        $this->fake($this->rotasPadrao());
        $c = $this->conta('inter');
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($c, $n, [])->fresh();
        $this->rotas['GET '.self::API.'/cod-111'] = Http::response(['cobranca' => ['situacao' => 'RECEBIDO', 'valorTotalRecebido' => '100.00', 'dataSituacao' => '2026-11-05']]);
        $this->servico()->consultar($t);
        $p = PendenciaCobranca::firstOrFail();

        $r = app(\App\Services\Cobranca\LiquidacaoService::class)->baixarPendencia($p->id, '2026-11-05', 100.00);

        $this->assertSame('baixado', $r['estado']);
        $this->assertEquals(100.00, $this->fluxoLinha($n)->ValorPagto);
        $this->assertSame('resolvida', $p->fresh()->status);
    }

    public function testTituloJaBaixadoNoFinanceiroNaoEBaixadoDeNovo(): void
    {
        $this->fake($this->rotasPadrao());
        $c = $this->conta('inter');
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($c, $n, [])->fresh();
        \Illuminate\Support\Facades\DB::connection($this->base)->table('fluxo')->where('N', $n)->update(['ValorPagto' => 150, 'DataPagto' => '2026-11-04']);   // alguem baixou na mao
        $this->rotas['GET '.self::API.'/cod-111'] = Http::response(['cobranca' => ['situacao' => 'RECEBIDO', 'valorTotalRecebido' => '150.00', 'dataSituacao' => '2026-11-05']]);

        $this->servico()->consultar($t);

        $this->assertSame('2026-11-04', $this->fluxoLinha($n)->DataPagto);
        $this->assertSame('titulo_baixado', PendenciaCobranca::firstOrFail()->tipo);
    }

    public function testCancelamentoCancelaNoBancoMasNaoBaixaOFinanceiro(): void
    {
        $this->fake($this->rotasPadrao(['POST '.self::API.'/cod-111/cancelar' => Http::response([], 202)]));
        $c = $this->conta('inter');
        $n = $this->fluxo();
        $t = $this->servico()->emitir($c, $n, [])->fresh();

        $r = $this->servico()->cancelar($t->id);

        $this->assertTrue($r['ok']);
        $t->refresh();
        $this->assertSame('cancelado', $t->status);
        $this->assertNull($t->fluxo_ativo);
        $this->assertNull($this->fluxoLinha($n)->ValorPagto);
        $this->assertSame(1, $this->enviadas('POST', '/cod-111/cancelar'));
        $this->expectException(CobrancaException::class);
        $this->servico()->cancelar($t->id);   // ja encerrado
    }

    public function testExcluiSoBoletoQueOBancoNuncaRecebeu(): void
    {
        $this->fake($this->rotasPadrao());
        $c = $this->conta('inter');
        $n = $this->fluxo();
        $t = $this->servico()->emitir($c, $n, [])->fresh();

        try {
            $this->servico()->excluir($t->id);   // o banco devolveu codigo: so cancela
            $this->fail('boleto conhecido pelo banco nao pode ser excluido');
        } catch (CobrancaException $e) {
            $this->assertNotNull(TituloCobranca::find($t->id));
        }

        $t->update(['status' => 'erro', 'fluxo_ativo' => null, 'codigo_externo' => null, 'registrado_em' => null, 'pix_copia_cola' => null]);
        $this->assertTrue($this->servico()->excluir($t->id)['ok']);
        $this->assertNull(TituloCobranca::find($t->id));
        $this->assertSame($n, (int) $this->fluxoLinha($n)->N);   // o titulo do financeiro nao e tocado
    }

    public function testNaoCancelaBoletoLiquidado(): void
    {
        $this->fake($this->rotasPadrao());
        $c = $this->conta('inter');
        $t = $this->servico()->emitir($c, $this->fluxo(), [])->fresh();
        $t->update(['status' => 'liquidado']);
        $this->expectException(CobrancaException::class);
        $this->servico()->cancelar($t->id);
    }

    public function testTokenFicaEmCacheEhReutilizado(): void
    {
        $this->fake($this->rotasPadrao());
        $c = $this->conta('inter');
        $t = $this->servico()->emitir($c, $this->fluxo(), [])->fresh();
        $this->servico()->consultar($t);
        $this->servico()->consultar($t);
        $this->assertSame(1, $this->enviadas('POST', '/oauth/v2/token'));
    }

    public function testNotificacaoDoWebhookSoIdentificaOBoleto(): void
    {
        $p = app(\App\Services\Cobranca\Inter\InterProvedor::class);
        $this->assertSame([['codigo_externo' => 'cod-111']], $p->identificarNotificacao([['codigoSolicitacao' => 'cod-111', 'situacao' => 'RECEBIDO', 'valorTotalRecebido' => '999999']]));
        $this->assertSame([], $p->identificarNotificacao(['lixo' => 1]));
    }
}
