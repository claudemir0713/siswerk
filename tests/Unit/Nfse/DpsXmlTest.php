<?php

namespace Tests\Unit\Nfse;

use App\Services\Nfse\AssinadorXml;
use App\Services\Nfse\DpsBuilder;
use App\Services\Nfse\XmlValidador;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** DPS e evento gerados passam no XSD oficial 1.01 e a assinatura confere. Sem banco e sem rede. */
class DpsXmlTest extends TestCase
{
    use GeraCertificadoDeTeste;

    /** Chave de acesso com a estrutura real (municipio+ambiente, tipo de inscricao, CNPJ, sequencia): o XSD novo valida o formato do Id do evento. */
    const CHAVE = '42148052214489110000173111111111111111111111111111';

    public static function dados(array $mescla = []): array
    {
        return array_replace_recursive([
            'ambiente' => 2,
            'data_emissao' => new \DateTimeImmutable('2026-12-04 10:30:00', new \DateTimeZone('America/Sao_Paulo')),
            'ver_aplic' => 'siswerk-1.0',
            'serie' => '1',
            'n_dps' => 7,
            'competencia' => '2026-11-30',
            'cod_municipio' => '4214805',
            'prestador' => ['cnpj' => '11444777000161', 'im' => '1234', 'op_simp_nac' => 1, 'reg_esp_trib' => 0],
            'tomador' => [
                'cnpj' => '11222333000181', 'nome' => 'Cliente Teste Ltda', 'email' => 'cliente@teste.com.br',
                'endereco' => ['logradouro' => 'Rua das Flores', 'numero' => '100', 'bairro' => 'Centro', 'cod_municipio' => '4214805', 'cep' => '89160000'],
            ],
            'servico' => ['c_trib_nac' => '100101', 'descricao' => 'Locação de imóvel referente a novembro/2026', 'info_complementar' => 'Competência 11/2026'],
            'valores' => ['servico' => 1500.5, 'trib_issqn' => 1, 'tp_ret_issqn' => 1, 'aliquota_iss' => 5],
        ], $mescla);
    }

    /** @param string|null $pasta pacote de XSD: null = 1.01 (producao); 'novo' = 1.01-restrita-20261124 (producao restrita) */
    private function valida(string $xml, string $tipo, ?string $pasta = null): void
    {
        $pasta = $pasta === 'novo' ? '1.01-restrita-20261124' : null;
        $this->assertSame([], (new XmlValidador())->validar($xml, $tipo, '1.01', $pasta), $xml);
    }

    public function test_dps_minima_passa_no_xsd_e_o_id_tem_45_posicoes(): void
    {
        [$xml, $id] = (new DpsBuilder())->dps(self::dados());
        $this->valida($xml, 'DPS');
        $this->assertSame('DPS421480521144477700016100001000000000000007', $id);
        $this->assertSame(45, strlen($id));
        $this->assertStringContainsString('Id="'.$id.'"', $xml);
        $this->assertStringContainsString('<vServ>1500.50</vServ>', $xml);
        $this->assertStringContainsString('<pAliq>5.00</pAliq>', $xml);
    }

    /** Regressao do erro E1229 da Sefin ("Xml nao esta utilizando codificacao UTF-8"): o XML enviado precisa da declaracao UTF-8. */
    public function test_xml_sai_com_a_declaracao_utf8_na_dps_assinada_e_no_evento(): void
    {
        $decl = '<?xml version="1.0" encoding="UTF-8"?>';
        $pem = $this->certificadoDeTeste();
        $b = new DpsBuilder();

        [$dps] = $b->dps(self::dados(['servico' => ['descricao' => 'Locação de imóvel — açaí']]));
        $this->assertStringStartsWith($decl.'<DPS', $dps);
        $assinada = (new AssinadorXml())->assinar($dps, 'infDPS', $pem);
        $this->assertStringStartsWith($decl.'<DPS', $assinada);
        $this->assertSame([], (new XmlValidador())->validar($assinada, 'DPS'));
        $this->assertTrue((new AssinadorXml())->verificar($assinada, 'infDPS', $pem['cert']));          // a declaracao nao interfere na assinatura
        $this->assertTrue(mb_check_encoding($assinada, 'UTF-8'));
        $this->assertStringContainsString('açaí', $assinada);                                             // acento sai como UTF-8 de verdade, sem entidade

        [$evt] = $b->cancelamento(['chave' => self::CHAVE, 'ambiente' => 2, 'cnpj_autor' => '11444777000161', 'data_evento' => new \DateTimeImmutable('now'),
            'motivo_codigo' => 1, 'motivo' => 'Nota emitida com valor incorreto']);
        $this->assertStringStartsWith($decl.'<pedRegEvento', (new AssinadorXml())->assinar($evt, 'infPedReg', $pem));
    }

    /** Leiaute novo da producao restrita (XSD de 24/11/2026): finNFSe e indDest obrigatorios, nesta ordem. Regressao do erro E1235 da Sefin. */
    public function test_leiaute_novo_inclui_finNFSe_e_indDest_na_ordem_do_xsd_e_valida_no_pacote_novo(): void
    {
        [$xml] = (new DpsBuilder())->dps(self::dados(['rtc' => true]));
        $this->valida($xml, 'DPS', 'novo');
        $this->assertMatchesRegularExpression('~<tpEmit>1</tpEmit><finNFSe>0</finNFSe><cLocEmi>~', $xml);
        $this->assertMatchesRegularExpression('~</toma><indDest>0</indDest><serv>~', $xml);

        // o leiaute antigo (producao) NAO leva esses campos e continua valido no pacote antigo
        [$antigo] = (new DpsBuilder())->dps(self::dados());
        $this->assertStringNotContainsString('finNFSe', $antigo);
        $this->valida($antigo, 'DPS');
        // e cada um e reprovado no pacote do outro (garante que a escolha por ambiente importa)
        $this->assertNotSame([], (new XmlValidador())->validar($antigo, 'DPS', '1.01', '1.01-restrita-20261124'));
        $this->assertNotSame([], (new XmlValidador())->validar($xml, 'DPS', '1.01', '1.01'));
    }

    /** Diagnostico do E0715 da Sefin: por padrao so o certificado do emitente vai no KeyInfo; a cadeia (ACs) so sai quando ligada. */
    public function test_cadeia_de_certificacao_so_vai_no_keyinfo_quando_ligada_e_a_assinatura_continua_valida(): void
    {
        $emitente = $this->certificadoDeTeste();
        $ac = $this->certificadoDeTeste();
        $pem = array_merge($emitente, ['extra' => [$ac['cert']]]);
        [$xml] = (new DpsBuilder())->dps(self::dados(['rtc' => true]));
        $contar = fn (string $x) => substr_count($x, '<X509Certificate>');
        $der = fn (string $c) => preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $c);

        $so = (new AssinadorXml())->assinar($xml, 'infDPS', $pem);
        $this->assertSame(1, $contar($so));                                                           // padrao: so o emitente

        config(['nfse.assinatura.incluir_cadeia' => true]);
        $com = (new AssinadorXml())->assinar($xml, 'infDPS', $pem);
        $this->assertSame(2, $contar($com));
        $this->assertTrue(strpos($com, $der($emitente['cert'])) < strpos($com, $der($ac['cert'])));   // emitente primeiro, AC depois
        $this->valida($com, 'DPS', 'novo');
        $this->assertTrue((new AssinadorXml())->verificar($com, 'infDPS', $emitente['cert']));
    }

    public function test_leiaute_novo_sem_tomador_tambem_leva_indDest_e_assina(): void
    {
        $pem = $this->certificadoDeTeste();
        [$xml] = (new DpsBuilder())->dps(self::dados(['rtc' => true, 'tomador' => null]));
        $this->assertStringContainsString('<indDest>0</indDest>', $xml);
        $assinado = (new AssinadorXml())->assinar($xml, 'infDPS', $pem);
        $this->valida($assinado, 'DPS', 'novo');
        $this->assertTrue((new AssinadorXml())->verificar($assinado, 'infDPS', $pem['cert']));
    }

    public function test_cancelamento_valida_nos_dois_pacotes_com_chave_de_estrutura_real(): void
    {
        [$xml] = (new DpsBuilder())->cancelamento([
            'chave' => self::CHAVE, 'ambiente' => 2, 'cnpj_autor' => '11444777000161', 'data_evento' => new \DateTimeImmutable('2026-12-04 11:00:00', new \DateTimeZone('America/Sao_Paulo')),
            'motivo_codigo' => 1, 'motivo' => 'Nota emitida com valor incorreto',
        ]);
        $this->valida($xml, 'pedRegEvento');
        $this->valida($xml, 'pedRegEvento', 'novo');
    }

    public function test_retencoes_federais_e_pis_cofins_passam_no_xsd(): void
    {
        [$xml] = (new DpsBuilder())->dps(self::dados(['valores' => [
            'pis_cofins' => ['cst' => '01', 'base' => 1500.5, 'aliq_pis' => 0.65, 'aliq_cofins' => 3, 'v_pis' => 9.75, 'v_cofins' => 45.02, 'tp_ret' => 2],
            'ret_irrf' => 22.51, 'ret_csll' => 15.01, 'ret_cp' => 0,
        ]]));
        $this->valida($xml, 'DPS');
        $this->assertStringContainsString('<vRetIRRF>22.51</vRetIRRF>', $xml);
        $this->assertStringNotContainsString('vRetCP', $xml);
    }

    public function test_tomador_pessoa_fisica_e_sem_endereco(): void
    {
        [$xml] = (new DpsBuilder())->dps(self::dados(['tomador' => ['cnpj' => null, 'cpf' => '12345678909', 'endereco' => null]]));
        $this->valida($xml, 'DPS');
        $this->assertStringContainsString('<CPF>12345678909</CPF>', $xml);
    }

    public function test_dps_invalida_e_reprovada_pelo_xsd(): void
    {
        [$xml] = (new DpsBuilder())->dps(self::dados(['servico' => ['c_trib_nac' => '1001']]));   // cTribNac precisa de 6 digitos
        $this->assertNotSame([], (new XmlValidador())->validar($xml, 'DPS'));
    }

    public function test_cancelamento_passa_no_xsd(): void
    {
        [$xml, $id] = (new DpsBuilder())->cancelamento([
            'chave' => self::CHAVE, 'ambiente' => 2, 'cnpj_autor' => '11444777000161',
            'data_evento' => new \DateTimeImmutable('2026-12-04 11:00:00', new \DateTimeZone('America/Sao_Paulo')),
            'motivo_codigo' => 1, 'motivo' => 'Nota emitida com valor incorreto',
        ]);
        $this->valida($xml, 'pedRegEvento');
        $this->assertSame('PRE'.self::CHAVE.'101101', $id);
    }

    #[DataProvider('algoritmos')]
    public function test_assinatura_da_dps_confere_e_continua_valida_no_xsd(string $digest, string $algo): void
    {
        config(['nfse.assinatura' => ['digest' => $digest, 'algoritmo' => $algo]]);
        $pem = $this->certificadoDeTeste();
        [$xml] = (new DpsBuilder())->dps(self::dados());
        $assinado = (new AssinadorXml())->assinar($xml, 'infDPS', $pem);

        $this->valida($assinado, 'DPS');
        $this->assertTrue((new AssinadorXml())->verificar($assinado, 'infDPS', $pem['cert']));
        // adulterar o valor depois de assinar tem que quebrar a verificacao
        $this->assertFalse((new AssinadorXml())->verificar(str_replace('<vServ>1500.50', '<vServ>9999.50', $assinado), 'infDPS', $pem['cert']));
    }

    public static function algoritmos(): array
    {
        return ['sha256' => ['sha256', 'rsa-sha256'], 'sha1' => ['sha1', 'rsa-sha1']];
    }

    public function test_assinatura_do_cancelamento_passa_no_xsd(): void
    {
        $pem = $this->certificadoDeTeste();
        [$xml] = (new DpsBuilder())->cancelamento([
            'chave' => self::CHAVE, 'ambiente' => 2, 'cnpj_autor' => '11444777000161',
            'data_evento' => new \DateTimeImmutable('2026-12-04 11:00:00', new \DateTimeZone('America/Sao_Paulo')),
            'motivo_codigo' => 9, 'motivo' => 'Cancelamento solicitado pelo cliente',
        ]);
        $assinado = (new AssinadorXml())->assinar($xml, 'infPedReg', $pem);
        $this->valida($assinado, 'pedRegEvento');
        $this->assertTrue((new AssinadorXml())->verificar($assinado, 'infPedReg', $pem['cert']));
    }
}
