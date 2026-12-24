<?php

namespace Tests\Feature\Nfse;

use App\Services\Nfse\NfseClient;
use App\Services\Nfse\NfseDistribuicaoService;
use App\Services\Nfse\NfseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

require_once __DIR__.'/../../../database/migrations/2026_12_20_100000_create_nfse_recebidas_tables.php';

/** Distribuicao das NFS-e recebidas: paginacao por NSU, gravacao do XML e cancelamento. API simulada, SQLite em memoria. */
class NfseDistribuicaoTest extends TestCase
{
    const CNPJ = '11222333000181';

    /** @var string[] */
    private array $urls = [];

    /** @var array<int,array{0:int,1:string}> */
    private array $respostas = [];

    private NfseDistribuicaoService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        \CreateNfseRecebidasTables::criar(Schema::connection('sqlite'));
        Schema::connection('sqlite')->create('empresa', function ($t) {
            $t->increments('id');
            $t->string('cnpj')->nullable();
        });
        DB::table('empresa')->insert(['cnpj' => '11.222.333/0001-81']);
        $c = new NfseClient();
        $c->transporte = function (string $m, string $url) {
            $this->urls[] = $url;

            return array_shift($this->respostas);
        };
        $this->svc = new NfseDistribuicaoService('sqlite', $c, fn () => []);
    }

    private function chave(int $n): string
    {
        return str_pad((string) $n, 50, '0', STR_PAD_LEFT);
    }

    private function nota(int $nsu, int $n): array
    {
        $xml = '<NFSe xmlns="http://www.sped.fazenda.gov.br/nfse"><infNFSe Id="NFS'.$this->chave($n).'"><xLocEmi>Rio do Sul</xLocEmi><nNFSe>'.$n.'</nNFSe>'
            .'<emit><CNPJ>99888777000166</CNPJ><xNome>Prestador Teste</xNome></emit><valores><vLiq>95.00</vLiq></valores><IBSCBS><totCIBS><gCBS><vCBS>0.90</vCBS></gCBS></totCIBS></IBSCBS>'
            .'<DPS><infDPS><dhEmi>2026-11-10T10:00:00-03:00</dhEmi><dCompet>2026-11-10</dCompet><toma><CNPJ>'.self::CNPJ.'</CNPJ><xNome>Minha Empresa</xNome></toma>'
            .'<serv><cServ><cTribNac>010101</cTribNac><xDescServ>Servico de teste</xDescServ></cServ></serv><valores><vServPrest><vServ>100.00</vServ></vServPrest></valores></infDPS></DPS></infNFSe></NFSe>';

        return ['NSU' => $nsu, 'ChaveAcesso' => $this->chave($n), 'TipoDocumento' => 'NFSE', 'ArquivoXml' => base64_encode(gzencode($xml))];
    }

    private function resposta(array $docs): array
    {
        return [200, json_encode(['StatusProcessamento' => 'DOCUMENTOS_LOCALIZADOS', 'LoteDFe' => $docs])];
    }

    public function test_le_lotes_ate_o_fim_grava_o_xml_e_continua_do_ultimo_nsu(): void
    {
        $primeiro = array_map(fn ($i) => $this->nota($i, $i), range(1, 50));
        $this->respostas = [$this->resposta($primeiro), $this->resposta([$this->nota(51, 51)])];

        $r = $this->svc->sincronizar(5);

        $this->assertSame([51, 51, false], [$r['notas'], $r['ultimo_nsu'], $r['mais']]);
        $this->assertStringContainsString('/DFe/0?cnpjConsulta='.self::CNPJ.'&lote=true', $this->urls[0]);
        $this->assertStringContainsString('/DFe/50?', $this->urls[1]);
        $n = DB::table('nfse_recebidas')->where('chave', $this->chave(7))->first();
        $this->assertSame(['tomador', '7', 'Prestador Teste', 'Servico de teste', '2026-11-10'], [$n->papel, $n->numero, $n->prestador_nome, $n->descricao, $n->competencia]);
        $this->assertEquals([100.0, 95.0, 0.9], [$n->valor_servico, $n->valor_liquido, $n->valor_cbs]);
        $this->assertStringContainsString('<nNFSe>7</nNFSe>', $n->xml);

        $this->respostas = [[404, json_encode(['StatusProcessamento' => 'NENHUM_DOCUMENTO_LOCALIZADO'])]];
        $this->assertSame(0, $this->svc->sincronizar(5)['notas']);
        $this->assertStringContainsString('/DFe/51?', $this->urls[2]);
        $this->assertSame(51, DB::table('nfse_recebidas')->count());
    }

    public function test_cancelamento_marca_a_nota_e_pedido_indeferido_nao(): void
    {
        $evento = fn (int $nsu, int $n, string $tipo) => ['NSU' => $nsu, 'ChaveAcesso' => $this->chave($n), 'TipoDocumento' => 'EVENTO', 'TipoEvento' => $tipo, 'ArquivoXml' => base64_encode(gzencode('<evento/>'))];
        $this->respostas = [$this->resposta([$this->nota(1, 1), $this->nota(2, 2), $evento(3, 1, 'CANCELAMENTO'), $evento(4, 2, 'CANCELAMENTO_INDEFERIDO_ANALISE_FISCAL')])];

        $r = $this->svc->sincronizar(1);

        $this->assertSame(2, $r['eventos']);
        $this->assertEquals(1, DB::table('nfse_recebidas')->where('chave', $this->chave(1))->value('cancelada'));
        $this->assertEquals(0, DB::table('nfse_recebidas')->where('chave', $this->chave(2))->value('cancelada'));
        $this->assertSame(1, $this->svc->listar(['ativas' => 1])['total']);
    }

    public function test_rejeicao_nao_avanca_o_nsu(): void
    {
        $this->respostas = [[400, json_encode(['StatusProcessamento' => 'REJEICAO', 'Erros' => []])]];

        try {
            $this->svc->sincronizar(1);
            $this->fail('Deveria rejeitar.');
        } catch (NfseException $e) {
            $this->assertStringContainsString('rejeitou', $e->getMessage());
        }
        $this->assertSame(0, (int) DB::table('nfse_dist_controle')->value('ultimo_nsu'));
    }
}
