<?php

namespace Tests\Feature\Cobranca;

use App\Models\Cobranca\PendenciaCobranca;
use App\Services\Cobranca\CobrancaException;
use Illuminate\Support\Facades\Http;

class ItauTest extends CobrancaTestCase
{
    private const API = 'itau.teste/cash_management/v2/boletos';

    private const CONSULTA = 'itau.teste/boletoscash/v2/boletos';

    protected function setUp(): void
    {
        parent::setUp();
        config(['cobranca.itau.autenticacao_confirmada' => true, 'cobranca.itau.efetivacao_liberada' => false]);
    }

    private function rotas(array $mais = []): array
    {
        return $mais + [
            'POST /sts/token' => Http::response(['access_token' => 'itau-tok', 'expires_in' => 300]),
            'POST '.self::API => Http::response(['data' => ['dado_boleto' => ['dados_individuais_boleto' => [['numero_linha_digitavel' => '34191000000000000001', 'codigo_barras' => '3419100000']]]]]),
        ];
    }

    private function consultaItau(string $situacao, array $extra = []): mixed
    {
        return Http::response(['data' => [['dado_boleto' => ['dados_individuais_boleto' => [['situacao_geral_boleto' => $situacao, 'numero_linha_digitavel' => '34191', 'codigo_barras' => '3419', 'dac_titulo' => 2]]] + $extra]]]);
    }

    public function testSemAutenticacaoConfirmadaNadaSaiParaOBanco(): void
    {
        config(['cobranca.itau.autenticacao_confirmada' => false]);
        $this->fake($this->rotas());
        $t = $this->servico()->emitir($this->conta('itau'), $this->fluxo(), [])->fresh();
        $this->assertSame('rascunho', $t->status);
        $this->assertStringContainsString('não está confirmada', $t->mensagem);
        Http::assertNothingSent();
    }

    public function testValidacaoESimulacaoNaoRegistraENaoOcupaOTitulo(): void
    {
        $this->fake($this->rotas());
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($this->conta('itau'), $n, [])->fresh();

        $this->assertSame('simulado', $t->status);
        $this->assertNull($t->fluxo_ativo);
        $this->assertSame('00000001', $t->nosso_numero);
        $post = Http::recorded(fn ($r) => $r->method() === 'POST' && str_contains($r->url(), 'cash_management'))->first()[0];
        $d = $post->data()['data'];
        $this->assertSame('validacao', $d['etapa_processo_boleto']);
        $this->assertSame('API', $d['codigo_canal_operacao']);
        $this->assertSame('150000001234', $d['beneficiario']['id_beneficiario']);   // agencia 4 + conta 7 + DAC 1
        $this->assertSame('00000000000015000', $d['dado_boleto']['dados_individuais_boleto'][0]['valor_titulo']);
        $this->assertSame('J', $d['dado_boleto']['pagador']['pessoa']['tipo_pessoa']['codigo_tipo_pessoa']);
        $this->assertSame('CLIENTE TESTE LTDA', $d['dado_boleto']['pagador']['pessoa']['nome_pessoa']);
        $this->assertTrue($post->hasHeader('x-itau-apikey'));
        $this->assertTrue($post->hasHeader('x-itau-correlationID'));
        $this->assertTrue($post->hasHeader('x-itau-flowID'));
        // uma simulacao nao impede o boleto de verdade
        $this->assertSame(0, \App\Models\Cobranca\TituloCobranca::whereNotNull('fluxo_ativo')->count());
    }

    public function testCorrelationIdMudaACadaChamada(): void
    {
        $this->fake($this->rotas());
        $t = $this->servico()->emitir($this->conta('itau'), $this->fluxo(), [])->fresh();
        $this->rotas['GET '.self::CONSULTA] = $this->consultaItau('Em Aberto');
        $t->update(['status' => 'registrado']);
        $this->servico()->consultar($t);
        $this->servico()->consultar($t);
        $ids = Http::recorded(fn ($r) => str_contains($r->url(), 'itau.teste') && str_contains($r->url(), 'boletos'))->map(fn ($p) => $p[0]->header('x-itau-correlationID')[0])->all();
        $this->assertGreaterThanOrEqual(3, count($ids));
        $this->assertCount(count($ids), array_unique($ids));
    }

    public function testEfetivacaoRealFicaBloqueadaSemLiberacao(): void
    {
        $this->fake($this->rotas());
        $c = $this->conta('itau', [], [], ['etapa' => 'efetivacao']);
        $t = $this->servico()->emitir($c, $this->fluxo(), [])->fresh();
        $this->assertSame('rascunho', $t->status);
        $this->assertStringContainsString('ITAU_EFETIVACAO_LIBERADA', $t->mensagem);
        $this->assertSame(0, $this->enviadas('POST', 'cash_management'));
    }

    public function testResposta202FicaProcessandoEConsultaConclui(): void
    {
        config(['cobranca.itau.efetivacao_liberada' => true]);
        $this->fake($this->rotas(['POST '.self::API => Http::response([], 202)]));
        $c = $this->conta('itau', [], [], ['etapa' => 'efetivacao']);
        $t = $this->servico()->emitir($c, $this->fluxo(), [])->fresh();
        $this->assertSame('processando', $t->status);
        $this->assertNotNull($t->fluxo_ativo);

        $this->rotas['GET '.self::CONSULTA] = Http::response(['data' => []], 404);   // ainda nao existe
        $this->assertFalse($this->servico()->consultar($t)['ok']);
        $this->assertSame('processando', $t->fresh()->status);

        $this->rotas['GET '.self::CONSULTA] = $this->consultaItau('Em Aberto');
        $this->servico()->consultar($t);
        $this->assertSame('registrado', $t->fresh()->status);
        $this->assertSame('34191', $t->fresh()->linha_digitavel);
    }

    public function testErro5xxConsultaAntesDeReenviar(): void
    {
        config(['cobranca.itau.efetivacao_liberada' => true]);
        $this->fake($this->rotas(['POST '.self::API => Http::response(['mensagem' => 'indisponivel'], 503)]));
        $c = $this->conta('itau', [], [], ['etapa' => 'efetivacao']);
        $t = $this->servico()->emitir($c, $this->fluxo(), [])->fresh();
        $this->assertSame('indefinido', $t->status);

        // o Itau TINHA registrado: nao reenvia, adota
        $this->rotas['GET '.self::CONSULTA] = $this->consultaItau('Em Aberto');
        $this->servico()->reenviar($t->id);
        $this->assertSame(1, $this->enviadas('POST', 'cash_management'));
        $this->assertSame('registrado', $t->fresh()->status);
        $this->assertSame('15000000123410900000001', $t->fresh()->codigo_externo);   // id_boleto = beneficiario + carteira + nosso numero
    }

    public function testErro5xxSemRegistroNoBancoReenvia(): void
    {
        config(['cobranca.itau.efetivacao_liberada' => true]);
        $this->fake($this->rotas(['POST '.self::API => Http::response([], 503)]));
        $c = $this->conta('itau', [], [], ['etapa' => 'efetivacao']);
        $t = $this->servico()->emitir($c, $this->fluxo(), [])->fresh();
        $this->rotas['GET '.self::CONSULTA] = Http::response([], 404);
        $this->rotas['POST '.self::API] = Http::response([], 204);
        $this->servico()->reenviar($t->id);
        $this->assertSame(2, $this->enviadas('POST', 'cash_management'));
    }

    public function testPixAparecemComoBaixadaPorLiquidacaoEBaixaOFinanceiro(): void
    {
        config(['cobranca.itau.efetivacao_liberada' => true]);
        $this->fake($this->rotas(['POST '.self::API => Http::response([], 204)]));
        $c = $this->conta('itau', [], [], ['etapa' => 'efetivacao']);
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($c, $n, [])->fresh();

        $this->rotas['GET '.self::CONSULTA] = $this->consultaItau('Baixada', ['baixa' => ['motivo_baixa' => 'Baixa por ter sido liquidado'],
            'pagamentos_cobranca' => [['valor_pago_total_cobranca' => '150.00', 'data_inclusao_pagamento' => '2026-11-06T00:00:00']]]);
        $this->servico()->consultar($t);

        $this->assertSame('2026-11-06', $this->fluxoLinha($n)->DataPagto);
        $this->assertSame('liquidado', $t->fresh()->status);
    }

    public function testBaixadaPorLiquidacaoSemValorENaoBaixaAbrePendencia(): void
    {
        config(['cobranca.itau.efetivacao_liberada' => true]);
        $this->fake($this->rotas(['POST '.self::API => Http::response([], 204)]));
        $c = $this->conta('itau', [], [], ['etapa' => 'efetivacao']);
        $n = $this->fluxo(150.00);
        $t = $this->servico()->emitir($c, $n, [])->fresh();
        $this->rotas['GET '.self::CONSULTA] = $this->consultaItau('Baixada', ['baixa' => ['motivo_baixa' => 'Baixa por ter sido liquidado']]);

        $this->servico()->consultar($t);

        $this->assertNull($this->fluxoLinha($n)->ValorPagto);
        $this->assertSame('dados_incompletos', PendenciaCobranca::firstOrFail()->tipo);
    }

    public function testBaixadaSimplesCancelaSemBaixarFinanceiro(): void
    {
        config(['cobranca.itau.efetivacao_liberada' => true]);
        $this->fake($this->rotas(['POST '.self::API => Http::response([], 204)]));
        $c = $this->conta('itau', [], [], ['etapa' => 'efetivacao']);
        $n = $this->fluxo();
        $t = $this->servico()->emitir($c, $n, [])->fresh();
        $this->rotas['GET '.self::CONSULTA] = $this->consultaItau('Baixada', ['baixa' => ['motivo_baixa' => 'Baixa simples']]);
        $this->servico()->consultar($t);
        $this->assertSame('cancelado', $t->fresh()->status);
        $this->assertNull($this->fluxoLinha($n)->ValorPagto);
    }

    public function testCancelamentoUsaPatchBaixaComIdBoletoComposto(): void
    {
        config(['cobranca.itau.efetivacao_liberada' => true]);
        $this->fake($this->rotas(['POST '.self::API => Http::response([], 204), 'PATCH '.self::API => Http::response([], 204)]));
        $c = $this->conta('itau', [], [], ['etapa' => 'efetivacao']);
        $t = $this->servico()->emitir($c, $this->fluxo(), [])->fresh();
        $this->servico()->cancelar($t->id);
        // agencia(4) + conta com DAC(8) + carteira(3) + nosso numero(8)
        $this->assertSame(1, $this->enviadas('PATCH', '/boletos/15000000123410900000001/baixa'));
        $this->assertSame('cancelado', $t->fresh()->status);
    }

    public function testJurosSemNomeDeCampoConfirmadoSaoRecusadosComExplicacao(): void
    {
        $this->fake($this->rotas());
        $c = $this->conta('itau', ['juros_percentual' => 1]);
        $this->expectException(CobrancaException::class);
        $this->expectExceptionMessage('não está confirmado');
        $this->servico()->emitir($c, $this->fluxo(), []);
    }

    public function testCarteiraEForaDeFaixaDeVencimento(): void
    {
        $this->fake($this->rotas());
        $c = $this->conta('itau', ['carteira' => '176']);   // e-commerce: max +365 dias
        $p = $this->servico()->preparar($c, $this->fluxo(150, now()->addDays(500)->toDateString()), []);
        $this->assertNotEmpty(array_filter($p['erros'], fn ($e) => str_contains($e, 'vencimento')));
    }
}
