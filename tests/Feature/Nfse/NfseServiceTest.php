<?php

namespace Tests\Feature\Nfse;

use App\Services\Nfse\AssinadorXml;
use App\Services\Nfse\NfseClient;
use App\Services\Nfse\NfseException;
use App\Services\Nfse\NfseService;
use App\Services\Nfse\XmlValidador;
use App\Support\BaseEmpresa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Tests\Unit\Nfse\GeraCertificadoDeTeste;

require_once __DIR__.'/../../../database/migrations/2026_11_26_100000_create_nfse_tables.php';

/**
 * Fluxo de emissao e cancelamento com a Sefin simulada (NfseClient::$transporte). SQLite em memoria, sem rede.
 * O que a "Sefin" recebe e conferido de verdade: GZip+Base64, XSD e assinatura.
 */
class NfseServiceTest extends TestCase
{
    use GeraCertificadoDeTeste;

    /** Chave de acesso com a estrutura real (municipio+ambiente, tipo de inscricao, CNPJ, sequencia): o XSD novo valida o formato do Id do evento. */
    const CHAVE = '42148052214489110000173111111111111111111111111111';

    private NfseService $svc;

    private NfseClient $client;

    private array $pem;

    /** @var array<int, array{0:string,1:string,2:array}> chamadas recebidas pela Sefin simulada */
    private array $chamadas = [];

    /** @var callable */
    private $resposta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        BaseEmpresa::usar('sqlite');
        \CreateNfseTables::criar(Schema::connection('sqlite'));

        $this->pem = $this->certificadoDeTeste();
        $this->client = new NfseClient();
        $this->client->transporte = function (string $metodo, string $url, array $opcoes) {
            $this->chamadas[] = [$metodo, $url, $opcoes];

            return ($this->resposta)($metodo, $url, $opcoes);
        };
        $this->svc = new NfseService(null, null, null, $this->client);
        $this->svc->certificado = fn () => $this->pem;
        $this->resposta = fn () => [500, ''];
    }

    protected function tearDown(): void
    {
        BaseEmpresa::limpar();
        parent::tearDown();
    }

    private function cfg(array $mescla = []): int
    {
        return DB::table('nfse_configuracoes')->insertGetId($mescla + [
            'cnpj' => '11444777000161', 'im' => '1234', 'razao' => 'Empresa Teste', 'cod_municipio' => '4214805', 'ambiente' => 2,
            'serie' => '1', 'proximo_numero' => 1, 'op_simp_nac' => 1, 'reg_esp_trib' => 0, 'versao_leiaute' => '1.01', 'ativo' => 1,
        ]);
    }

    private function servico(int $cfg, array $mescla = []): int
    {
        return DB::table('nfse_servicos')->insertGetId($mescla + [
            'config_id' => $cfg, 'codigo' => 'LOC', 'descricao' => 'Locação', 'c_trib_nac' => '100101', 'x_desc_serv' => 'Locação de imóvel',
            'trib_issqn' => 1, 'tp_ret_issqn' => 1, 'aliquota_iss' => 5, 'ret_irrf_pct' => 1.5, 'ativo' => 1,
        ]);
    }

    private function tomador(): array
    {
        return ['cnpj' => '11222333000181', 'nome' => 'Cliente Teste Ltda', 'email' => 'c@teste.com.br',
            'endereco' => ['logradouro' => 'Rua A', 'numero' => '1', 'bairro' => 'Centro', 'cod_municipio' => '4214805', 'cep' => '89160000']];
    }

    private function nota(array $extra = []): int
    {
        $cfg = DB::table('nfse_configuracoes')->value('id') ?: $this->cfg();
        $srv = DB::table('nfse_servicos')->value('id') ?: $this->servico($cfg);

        return $this->svc->criarNota($cfg, $srv, $this->tomador(), 2000.00, '2026-11-30', $extra);
    }

    private function xmlEnviado(array $chamada): string
    {
        return (string) gzdecode(base64_decode($chamada[2]['json']['dpsXmlGZipB64']));
    }

    private function sefinAceita(): void
    {
        $this->resposta = function ($metodo, $url, $opcoes) {
            if ($metodo === 'POST' && str_ends_with($url, '/nfse')) {
                $nfse = '<NFSe><infNFSe><nNFSe>321</nNFSe></infNFSe></NFSe>';

                return [200, json_encode(['chaveAcesso' => self::CHAVE, 'nfseXmlGZipB64' => base64_encode(gzencode($nfse))])];
            }

            return [200, json_encode(['eventoXmlGZipB64' => base64_encode(gzencode('<evento/>'))])];
        };
    }

    public function test_numeracao_da_dps_e_sequencial_por_serie(): void
    {
        $a = $this->nota();
        $b = $this->nota();
        $notas = DB::table('nfse_notas')->orderBy('id')->get();
        $this->assertSame([1, 2], [(int) $notas[0]->n_dps, (int) $notas[1]->n_dps]);
        $this->assertSame(3, (int) DB::table('nfse_configuracoes')->value('proximo_numero'));
        $this->assertNotSame($notas[0]->id_dps, $notas[1]->id_dps);
        $this->assertGreaterThan($a, $b);
    }

    public function test_emissao_envia_dps_valida_e_assinada_e_grava_a_nota(): void
    {
        $this->sefinAceita();
        $id = $this->nota();

        $r = $this->svc->emitir($id);

        $this->assertSame('emitida', $r['status']);
        $n = DB::table('nfse_notas')->find($id);
        $this->assertSame('emitida', $n->status);
        $this->assertSame(self::CHAVE, $n->chave_acesso);
        $this->assertSame('321', $n->numero_nfse);
        $this->assertStringContainsString('/API/SefinNacional/nfse', $this->chamadas[0][1]);   // ambiente 2 = producao restrita

        $xml = $this->xmlEnviado($this->chamadas[0]);
        $this->assertSame([], (new XmlValidador())->validar($xml, 'DPS', '1.01', config('nfse.ambientes.2.xsd')));   // ambiente 2 = leiaute novo
        $this->assertStringContainsString('<finNFSe>0</finNFSe>', $xml);
        $this->assertStringContainsString('<indDest>0</indDest>', $xml);
        $this->assertTrue((new AssinadorXml())->verificar($xml, 'infDPS', $this->pem['cert']));
        $this->assertStringContainsString('<vRetIRRF>30.00</vRetIRRF>', $xml);                  // 1,5% de 2.000,00 vem do cadastro do servico
        $this->assertSame($n->dps_xml, $xml);
    }

    public function test_rejeicao_da_sefin_guarda_os_erros_e_a_nova_tentativa_usa_outro_numero(): void
    {
        $this->resposta = fn () => [400, json_encode(['erros' => [['codigo' => 'E0312', 'descricao' => 'Alíquota inválida para o serviço']]])];
        $id = $this->nota();
        $nAntes = (int) DB::table('nfse_notas')->find($id)->n_dps;

        try {
            $this->svc->emitir($id);
            $this->fail('Deveria rejeitar.');
        } catch (NfseException $e) {
            $this->assertSame('E0312', $e->erros[0]['Codigo']);
        }
        $n = DB::table('nfse_notas')->find($id);
        $this->assertSame('rejeitada', $n->status);
        $this->assertStringContainsString('Alíquota inválida', (string) $n->erros);

        $this->sefinAceita();
        $this->svc->emitir($id);
        $this->assertSame($nAntes + 1, (int) DB::table('nfse_notas')->find($id)->n_dps);
        $this->assertSame('emitida', DB::table('nfse_notas')->find($id)->status);
    }

    public function test_dados_fiscais_invalidos_nao_chegam_a_sefin(): void
    {
        $cfg = $this->cfg();
        $srv = $this->servico($cfg, ['c_trib_nac' => '1001']);   // 4 digitos: reprovado no XSD
        $id = $this->svc->criarNota($cfg, $srv, $this->tomador(), 100, '2026-11-30');

        try {
            $this->svc->emitir($id);
            $this->fail('Deveria reprovar no XSD.');
        } catch (NfseException $e) {
            $this->assertNotEmpty($e->erros);
        }
        $this->assertSame([], $this->chamadas);
        $this->assertSame('rejeitada', DB::table('nfse_notas')->find($id)->status);
    }

    public function test_producao_fica_bloqueada_sem_a_liberacao_explicita(): void
    {
        $cfg = $this->cfg(['ambiente' => 1]);
        $srv = $this->servico($cfg);
        $id = $this->svc->criarNota($cfg, $srv, $this->tomador(), 100, '2026-11-30');

        $this->expectException(NfseException::class);
        $this->expectExceptionMessage('PRODUÇÃO bloqueada');
        try {
            $this->svc->emitir($id);
        } finally {
            $this->assertSame([], $this->chamadas);
        }
    }

    public function test_queda_de_rede_deixa_a_nota_enviando_e_reconciliar_conclui(): void
    {
        $this->resposta = fn () => throw new NfseException('Falha de comunicação com a Sefin Nacional: timeout');
        $id = $this->nota();
        try {
            $this->svc->emitir($id);
            $this->fail('Deveria propagar a falha de rede.');
        } catch (NfseException $e) {
            $this->assertStringContainsString('timeout', $e->getMessage());
        }
        $this->assertSame('enviando', DB::table('nfse_notas')->find($id)->status);

        $chave = str_repeat('7', 50);
        $this->resposta = function ($metodo, $url) use ($chave) {
            return str_contains($url, '/dps/')
                ? [200, json_encode(['chaveAcesso' => $chave])]
                : [200, json_encode(['nfseXmlGZipB64' => base64_encode(gzencode('<NFSe><nNFSe>9</nNFSe></NFSe>'))])];
        };
        $this->assertSame('emitida', $this->svc->reconciliar($id)['status']);
        $this->assertSame($chave, DB::table('nfse_notas')->find($id)->chave_acesso);
    }

    public function test_cancelamento_envia_evento_assinado_e_marca_a_nota(): void
    {
        $this->sefinAceita();
        $id = $this->nota();
        $this->svc->emitir($id);
        $this->chamadas = [];

        $this->svc->cancelar($id, 1, 'Nota emitida com valor incorreto');

        $this->assertSame('cancelada', DB::table('nfse_notas')->find($id)->status);
        [$metodo, $url, $opcoes] = $this->chamadas[0];
        $this->assertSame('POST', $metodo);
        $this->assertStringEndsWith('/nfse/'.self::CHAVE.'/eventos', $url);
        $xml = (string) gzdecode(base64_decode($opcoes['json']['pedidoRegistroEventoXmlGZipB64']));
        $this->assertSame([], (new XmlValidador())->validar($xml, 'pedRegEvento', '1.01', config('nfse.ambientes.2.xsd')));
        $this->assertTrue((new AssinadorXml())->verificar($xml, 'infPedReg', $this->pem['cert']));
        $this->assertSame('registrado', DB::table('nfse_eventos')->value('status'));
    }

    public function test_cancelamento_exige_nota_emitida_e_motivo_com_15_caracteres(): void
    {
        $id = $this->nota();
        try {
            $this->svc->cancelar($id, 1, 'Nota emitida com valor incorreto');
            $this->fail('Rascunho não cancela.');
        } catch (NfseException $e) {
            $this->assertStringContainsString('emitida', $e->getMessage());
        }

        $this->sefinAceita();
        $this->svc->emitir($id);
        $this->expectExceptionMessage('15 a 255');
        $this->svc->cancelar($id, 1, 'curto');
    }

    public function test_testar_conexao_passa_confere_certificado_e_consulta_so_leitura(): void
    {
        $cfg = $this->cfg();
        $this->resposta = fn () => [200, json_encode(['municipio' => 'Rio do Sul', 'aderente' => true])];

        $r = $this->svc->testarConexao($cfg);

        $this->assertTrue($r['ok']);
        $this->assertSame(['Ambiente', 'Certificado A1', 'Consulta do convênio do município 4214805'], array_column($r['etapas'], 'nome'));
        $this->assertSame([true, true, true], array_column($r['etapas'], 'ok'));
        $this->assertStringContainsString('aderente: sim', $r['etapas'][2]['detalhe']);
        $this->assertCount(1, $this->chamadas);
        $this->assertSame('GET', $this->chamadas[0][0]);
        $this->assertStringEndsWith('/parametros_municipais/4214805/convenio', $this->chamadas[0][1]);
        $this->assertSame(0, DB::table('nfse_notas')->count());                                 // nao grava nem emite nada
    }

    public function test_testar_conexao_explica_certificado_recusado_e_endereco_errado(): void
    {
        $cfg = $this->cfg();
        $this->resposta = fn () => [403, json_encode(['erros' => [['codigo' => 'E403', 'descricao' => 'Certificado sem permissão']]])];
        $r = $this->svc->testarConexao($cfg);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('recusou o acesso', $r['mensagem']);
        $this->assertFalse(end($r['etapas'])['ok']);

        $this->resposta = fn () => [404, ''];
        $this->assertStringContainsString('config/nfse.php', $this->svc->testarConexao($cfg)['mensagem']);
    }

    public function test_testar_conexao_trata_rede_fora_do_ar_e_falta_de_certificado(): void
    {
        $cfg = $this->cfg();
        $this->resposta = fn () => throw new NfseException('Falha de comunicação com a Sefin Nacional: timeout');
        $r = $this->svc->testarConexao($cfg);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('conectar', $r['mensagem']);
        $this->assertStringContainsString('timeout', end($r['etapas'])['detalhe']);

        $this->chamadas = [];
        $this->svc->certificado = fn () => throw new NfseException('Cadastre o certificado A1 antes de emitir NFS-e.');
        $r = $this->svc->testarConexao($cfg);
        $this->assertFalse($r['ok']);
        $this->assertSame('Certificado A1', end($r['etapas'])['nome']);
        $this->assertSame([], $this->chamadas);                                                 // sem certificado nem chega a chamar a Sefin
    }

    public function test_nota_ja_emitida_nao_e_emitida_de_novo(): void
    {
        $this->sefinAceita();
        $id = $this->nota();
        $this->svc->emitir($id);

        $this->expectExceptionMessage('já foi emitida');
        $this->svc->emitir($id);
    }
}
