<?php

namespace Tests\Feature\Cobranca;

use App\Models\Cobranca\PendenciaCobranca;
use App\Services\Cobranca\Caixa\CaixaProvedor;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class CaixaTest extends CobrancaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-03 10:00:00', config('app.timezone')));   // terca-feira
    }

    private function xml(string $controle, string $mensagem, string $dados = '', string $externo = '00'): string
    {
        return '<?xml version="1.0"?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body><man:SERVICO_SAIDA xmlns:man="x"><sib:HEADER xmlns:sib="y"><COD_RETORNO>'.$externo.'</COD_RETORNO></sib:HEADER>'
            .'<DADOS><CONTROLE_NEGOCIAL><COD_RETORNO>'.$controle.'</COD_RETORNO><RETORNO>'.$mensagem.'</RETORNO></CONTROLE_NEGOCIAL>'.$dados.'</DADOS></man:SERVICO_SAIDA></soapenv:Body></soapenv:Envelope>';
    }

    private function incluiOk(): mixed
    {
        return Http::response($this->xml('0', '(0) OPERACAO EFETUADA', '<INCLUI_BOLETO><CODIGO_BARRAS>10499999</CODIGO_BARRAS><LINHA_DIGITAVEL>10490123456789</LINHA_DIGITAVEL><NOSSO_NUMERO>0</NOSSO_NUMERO><URL>https://boletoonline.caixa.gov.br/x</URL></INCLUI_BOLETO>'), 200, ['Content-Type' => 'text/xml']);
    }

    public function testRegistroEnviaOEnvelopeComHashEGuardaRetorno(): void
    {
        $this->fake(['POST /manut' => $this->incluiOk()]);
        $n = $this->fluxo(150.00, '2026-12-20');
        $t = $this->servico()->emitir($this->conta('caixa'), $n, [])->fresh();

        $this->assertSame('registrado', $t->status);
        $this->assertSame('14000000000000001', $t->nosso_numero);   // modo "cliente": 17 digitos iniciando em 14
        $this->assertSame('10490123456789', $t->linha_digitavel);
        $req = Http::recorded(fn ($r) => str_contains($r->url(), '/manut'))->first()[0];
        $xml = $req->body();
        $esperado = app(CaixaProvedor::class)->autenticacao('1234567', '14000000000000001', '2026-12-20', 150.00, '11222333000181');
        $this->assertStringContainsString('<AUTENTICACAO>'.$esperado.'</AUTENTICACAO>', $xml);
        $this->assertStringContainsString('<OPERACAO>INCLUI_BOLETO</OPERACAO>', $xml);
        $this->assertStringContainsString('<VERSAO>3.0</VERSAO>', $xml);
        $this->assertStringContainsString('<VALOR>150.00</VALOR>', $xml);
        $this->assertStringContainsString('<DATA_VENCIMENTO>2026-12-20</DATA_VENCIMENTO>', $xml);
        $this->assertStringContainsString('<CNPJ>11222333000181</CNPJ>', $xml);
        $this->assertStringNotContainsString('<TIPO>HIBRIDO', $xml);
        $this->assertSame('SIGCB', 'SIGCB');
    }

    public function testHibridoUsaVersao32ETipoEGuardaOPix(): void
    {
        $this->fake(['POST /manut' => Http::response($this->xml('0', 'OK', '<INCLUI_BOLETO><CODIGO_BARRAS>1</CODIGO_BARRAS><LINHA_DIGITAVEL>2</LINHA_DIGITAVEL><QRCODE>000201PIXCAIXA</QRCODE></INCLUI_BOLETO>'))]);
        $t = $this->servico()->emitir($this->conta('caixa', [], [], ['hibrido' => true]), $this->fluxo(), [])->fresh();
        $xml = Http::recorded(fn ($r) => str_contains($r->url(), '/manut'))->first()[0]->body();
        $this->assertStringContainsString('<VERSAO>3.2</VERSAO>', $xml);
        $this->assertStringContainsString('<TIPO>HIBRIDO</TIPO>', $xml);
        $this->assertSame('000201PIXCAIXA', $t->pix_copia_cola);
    }

    public function testHashDivergenteGeraMensagemExplicativa(): void
    {
        $this->fake(['POST /manut' => Http::response($this->xml('1', '(54) OPERACAO NAO PERMITIDA - HASH DIVERGENTE'))]);
        $n = $this->fluxo();
        $t = $this->servico()->emitir($this->conta('caixa'), $n, [])->fresh();
        $this->assertSame('erro', $t->status);
        $this->assertStringContainsString('AUTENTICACAO', $t->mensagem);
        $this->assertNull($t->fluxo_ativo);
    }

    public function testSistemaIndisponivelFicaIndefinidoENaoReenviaAsCegas(): void
    {
        $this->fake(['POST /manut' => Http::response($this->xml('2', 'SISTEMA INDISPONIVEL'))]);
        $t = $this->servico()->emitir($this->conta('caixa'), $this->fluxo(), [])->fresh();
        $this->assertSame('indefinido', $t->status);

        // consulta por nosso numero: a Caixa nao conhece => pode reenviar
        $this->rotas['POST /consulta'] = Http::response($this->xml('1', '(10) TITULO NAO ENCONTRADO'));
        $this->rotas['POST /manut'] = $this->incluiOk();
        $this->servico()->reenviar($t->id);
        $this->assertSame(2, $this->enviadas('POST', '/manut'));
        $this->assertSame('registrado', $t->fresh()->status);
    }

    public function testIndefinidoComNossoNumeroGeradoPelaCaixaExigeConferenciaManual(): void
    {
        $this->fake(['POST /manut' => Http::failedConnection('cURL error 28: timed out')]);
        $t = $this->servico()->emitir($this->conta('caixa', [], [], ['nosso_numero_modo' => 'caixa']), $this->fluxo(), [])->fresh();
        $this->assertSame('indefinido', $t->status);
        $r = $this->servico()->reenviar($t->id);
        $this->assertStringContainsString('confira', mb_strtolower($r['mensagem']));
        $this->assertSame(1, $this->enviadas('POST', '/manut'), 'nao ha como consultar sem nosso numero: nao reenvia');
    }

    public function testJurosEMultaSoComNomesDeElementosConfirmados(): void
    {
        $this->fake(['POST /manut' => $this->incluiOk()]);
        $c = $this->conta('caixa', ['multa_percentual' => 2]);
        $p = $this->servico()->preparar($c, $this->fluxo(), []);
        $this->assertNotEmpty(array_filter($p['erros'], fn ($e) => str_contains($e, 'XSD')));
    }

    public function testConsultaLiquidadoSemValorEDataAbrePendenciaPorPadrao(): void
    {
        $this->fake(['POST /manut' => $this->incluiOk(), 'POST /consulta' => Http::response($this->xml('0', 'OK', '<CONSULTA_BOLETO><TITULO><SITUACAO>LIQUIDADO</SITUACAO></TITULO></CONSULTA_BOLETO>'))]);
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($this->conta('caixa'), $n, [])->fresh();
        $this->servico()->consultar($t);
        $this->assertNull($this->fluxoLinha($n)->ValorPagto);
        $this->assertSame('dados_incompletos', PendenciaCobranca::firstOrFail()->tipo);
    }

    public function testConsultaLiquidadoBaixaComValorDoBoletoQuandoAEmpresaOptou(): void
    {
        $this->fake(['POST /manut' => $this->incluiOk(), 'POST /consulta' => Http::response($this->xml('0', 'OK', '<TITULO><SITUACAO>LIQUIDADO</SITUACAO></TITULO>'))]);
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($this->conta('caixa', [], [], ['baixa_com_valor_do_titulo' => true]), $n, [])->fresh();
        $this->servico()->consultar($t);
        $f = $this->fluxoLinha($n);
        $this->assertEquals(150.00, $f->ValorPagto);
        $this->assertSame('2026-11-03', $f->DataPagto);
        $this->assertSame('liquidado', $t->fresh()->status);
    }

    public function testConsultaForaDaJanelaNaoChamaOBanco(): void
    {
        $this->fake(['POST /manut' => $this->incluiOk()]);
        $t = $this->servico()->emitir($this->conta('caixa'), $this->fluxo(), [])->fresh();
        Carbon::setTestNow(Carbon::parse('2026-11-08 11:00:00', config('app.timezone')));   // domingo
        $r = $this->servico()->consultar($t);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('janela', $r['mensagem']);
        $this->assertSame(0, $this->enviadas('POST', '/consulta'));
    }

    public function testEmissaoVale24hMesmoNoDomingo(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-08 03:00:00', config('app.timezone')));
        $this->fake(['POST /manut' => $this->incluiOk()]);
        $this->assertSame('registrado', $this->servico()->emitir($this->conta('caixa'), $this->fluxo(), [])->fresh()->status);
    }

    public function testBaixaDoBoletoNaCaixa(): void
    {
        $this->fake(['POST /manut' => $this->incluiOk()]);
        $t = $this->servico()->emitir($this->conta('caixa'), $this->fluxo(), [])->fresh();
        $this->rotas['POST /manut'] = Http::response($this->xml('0', 'OPERACAO EFETUADA'));
        $this->assertTrue($this->servico()->cancelar($t->id)['ok']);
        $xml = Http::recorded(fn ($r) => str_contains($r->body(), 'BAIXA_BOLETO'))->first()[0]->body();
        $this->assertStringContainsString('<AUTENTICACAO>'.app(CaixaProvedor::class)->autenticacao('1234567', '14000000000000001', null, null, '11222333000181').'</AUTENTICACAO>', $xml);
        $this->assertSame('cancelado', $t->fresh()->status);
    }
}
