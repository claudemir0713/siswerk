<?php

namespace Tests\Unit\Cobranca;

use App\Services\Cobranca\Bradesco\BradescoProvedor;
use App\Services\Cobranca\Caixa\CaixaProvedor;
use App\Services\Cobranca\EventoService;
use App\Services\Cobranca\Normalizador;
use Tests\TestCase;

class NormalizadorEBancosTest extends TestCase
{
    public function testTextoMaiusculoSemAcentoECaracteres(): void
    {
        $n = new Normalizador();
        $this->assertSame('JOSE DA CONCEICAO LTDA', $n->texto('José da Conceição, Ltda.'));
        $this->assertSame('ABC', $n->texto('abcdef', 3));
    }

    public function testDocumentoValidaDigitoVerificador(): void
    {
        $n = new Normalizador();
        $this->assertSame([2, '11222333000181'], $n->documento('11.222.333/0001-81'));
        $this->assertSame([1, '52998224725'], $n->documento('529.982.247-25'));
        $this->assertNull($n->documento('11222333000182'));
        $this->assertNull($n->documento('11111111111'));
        $this->assertNull($n->documento('123'));
    }

    public function testFormatosDoItau(): void
    {
        $n = new Normalizador();
        $this->assertSame('00000000000001000', $n->valor15x2(10.00));
        $this->assertSame('00000000000119900', $n->valor15x2(1199));
        $this->assertSame('000000100000', $n->percentual7x5(1));
    }

    public function testDatasEValores(): void
    {
        $n = new Normalizador();
        $this->assertSame('2026-11-02', $n->dataIso('02112026'));
        $this->assertSame('2026-11-02', $n->dataIso('2026-11-02T10:00:00'));
        $this->assertSame('2026-11-02', $n->dataIso('02/11/2026'));
        $this->assertNull($n->dataIso('31/02/2026'));
        $this->assertSame(100.0, $n->valorRetorno('100.00'));
        $this->assertSame(1.5, $n->valorRetorno(150, true));
        $this->assertSame('1.23', $n->truncar(1.239));
    }

    public function testEnderecoSeparaNumeroEComplemento(): void
    {
        $this->assertSame(['Rua das Flores', '123', 'sala 4'], (new Normalizador())->endereco('Rua das Flores, 123 - sala 4'));
        $this->assertSame(['Rua Sem Numero', 'S/N', ''], (new Normalizador())->endereco('Rua Sem Numero'));
    }

    public function testDigitoDoNossoNumeroBradescoModulo11(): void
    {
        $p = app(BradescoProvedor::class);
        $this->assertSame('1', $p->digitoNossoNumero('9', '1'));   // 0900000000001 => soma 65, resto 10, dv 1
    }

    public function testAutenticacaoDaCaixaMontaACadeiaEFazSha256Base64(): void
    {
        $c = app(CaixaProvedor::class);
        $texto = $c->textoAutenticacao('1234567', '14000000000000001', '2026-12-20', 150.5, '11.222.333/0001-81');
        $this->assertSame('1234567'.'14000000000000001'.'20122026'.'000000000015050'.'11222333000181', $texto);
        $this->assertSame(base64_encode(hash('sha256', $texto, true)), $c->autenticacao('1234567', '14000000000000001', '2026-12-20', 150.5, '11222333000181'));
        // consulta e baixa: vencimento e valor em zeros
        $this->assertSame('1234567'.'14000000000000001'.'00000000'.'000000000000000'.'11222333000181', $c->textoAutenticacao('1234567', '14000000000000001', null, null, '11222333000181'));
    }

    public function testJanelaDaCaixa(): void
    {
        $c = app(CaixaProvedor::class);
        $this->assertTrue($c->janelaAberta('INCLUI_BOLETO', \Carbon\Carbon::parse('2026-11-01 03:00')));   // domingo, inclusao 24h
        $this->assertFalse($c->janelaAberta('CONSULTA_BOLETO', \Carbon\Carbon::parse('2026-11-01 10:00')));   // domingo fechado (nao confirmado)
        $this->assertTrue($c->janelaAberta('CONSULTA_BOLETO', \Carbon\Carbon::parse('2026-11-02 21:59')));   // segunda
        $this->assertFalse($c->janelaAberta('CONSULTA_BOLETO', \Carbon\Carbon::parse('2026-11-02 22:00')));
        $this->assertTrue($c->janelaAberta('BAIXA_BOLETO', \Carbon\Carbon::parse('2026-11-07 19:59')));   // sabado
        $this->assertFalse($c->janelaAberta('BAIXA_BOLETO', \Carbon\Carbon::parse('2026-11-07 20:00')));
    }

    public function testJanelaIndisponivelDoBradesco(): void
    {
        $this->assertTrue(BradescoProvedor::foraDoHorario(\Carbon\Carbon::parse('2026-11-02 00:00')));
        $this->assertTrue(BradescoProvedor::foraDoHorario(\Carbon\Carbon::parse('2026-11-02 02:59')));
        $this->assertFalse(BradescoProvedor::foraDoHorario(\Carbon\Carbon::parse('2026-11-02 03:00')));
    }

    public function testAuditoriaNuncaGravaSegredos(): void
    {
        $e = new EventoService();
        $s = $e->sanear(['client_secret' => 'X', 'access_token' => 'Y', 'nested' => ['senha_chave' => 'Z', 'ok' => 'visivel'], 'Authorization' => 'Bearer abc', 'pdf' => str_repeat('A', 5000)]);
        $this->assertSame('***', $s['client_secret']);
        $this->assertSame('***', $s['access_token']);
        $this->assertSame('***', $s['nested']['senha_chave']);
        $this->assertSame('***', $s['Authorization']);
        $this->assertSame('visivel', $s['nested']['ok']);
        $this->assertStringContainsString('cortado', $s['pdf']);
    }
}
