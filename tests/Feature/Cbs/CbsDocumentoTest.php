<?php

namespace Tests\Feature\Cbs;

use App\Services\Cbs\CbsDocumentoService;
use App\Services\Cbs\CbsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

require_once __DIR__.'/../../../database/migrations/2026_12_19_100000_create_cbs_apuracao_tables.php';

/** Detalhe do documento apurado: leitura da chave, fornecedor pelo cadastro e produtos pelo XML anexado. SQLite em memoria. */
class CbsDocumentoTest extends TestCase
{
    private string $chave;

    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        Storage::fake('local');
        \CreateCbsApuracaoTables::criar(Schema::connection('sqlite'));
        Schema::connection('sqlite')->create('cli', function ($t) {
            $t->increments('N');
            $t->integer('Cod');
            foreach (['Razao', 'Nome', 'Cnpj'] as $c) {
                $t->string($c)->nullable();
            }
        });
        // NFC-e 119911, serie 1, SC, 11/2026, com digito verificador correto
        $base = '4226111122233300018165001000119911190005599';
        $soma = 0;
        $peso = 2;
        for ($i = 42; $i >= 0; $i--) {
            $soma += ((int) $base[$i]) * $peso;
            $peso = $peso >= 9 ? 2 : $peso + 1;
        }
        $this->chave = $base.($soma % 11 < 2 ? 0 : 11 - $soma % 11);
        $this->id = (int) DB::table('cbs_itens')->insertGetId(['tipo' => 'credito', 'ni' => '99888777', 'pa' => '11/2026', 'chave' => $this->chave, 'origem' => 0, 'documento' => 65,
            'apurado' => 10.38, 'valores' => '{"apurado":10.38,"apropriacao":{"aApropriar":10.38,"utilizacao":{"naoUtilizado":{"saldoCredor":0}}}}']);
        DB::table('cli')->insert(['Cod' => 7, 'Razao' => 'Mercado Teste Ltda', 'Cnpj' => '11.222.333/0001-81']);
    }

    private function xml(string $chave): string
    {
        return '<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe"><NFe><infNFe Id="NFe'.$chave.'"><ide><mod>65</mod><serie>1</serie><nNF>119911</nNF><dhEmi>2026-11-26T10:00:00-03:00</dhEmi></ide>'
            .'<emit><CNPJ>11222333000181</CNPJ><xNome>Mercado do XML</xNome></emit><det nItem="1"><prod><cProd>1</cProd><xProd>Cafe 500g</xProd><uCom>un</uCom><qCom>2</qCom><vUnCom>15.00</vUnCom><vProd>30.00</vProd></prod>'
            .'<imposto><IBSCBS><gIBSCBS><gCBS><vCBS>0.27</vCBS></gCBS></gIBSCBS></IBSCBS></imposto></det></infNFe></NFe></nfeProc>';
    }

    public function test_detalhe_traz_dados_da_chave_e_fornecedor_do_cadastro(): void
    {
        $r = (new CbsDocumentoService('sqlite'))->detalhe($this->id);

        $this->assertSame(['11222333000181', '119911', '1', 'SC'], [$r['emitente']['cnpj'], $r['documento']['numero'], $r['documento']['serie'], $r['documento']['uf']]);
        $this->assertSame('Mercado Teste Ltda', $r['emitente']['nome']);
        $this->assertNull($r['xml']);
        $this->assertTrue($r['aceita_xml']);
        $this->assertContains(['campo' => 'apropriacao.aApropriar', 'valor' => 10.38], $r['valores']);
    }

    public function test_xml_anexado_mostra_os_produtos(): void
    {
        $svc = new CbsDocumentoService('sqlite');
        $svc->anexarXml($this->id, $this->xml($this->chave));

        $r = $svc->detalhe($this->id);

        $this->assertSame('Anexado nesta tela', $r['xml']['origem']);
        $this->assertSame(['Cafe 500g', 30.0, 0.27], [$r['xml']['itens'][0]['descricao'], $r['xml']['itens'][0]['valor'], $r['xml']['itens'][0]['v_cbs']]);
        $this->assertSame('Mercado do XML', $r['emitente']['nome']);
    }

    private function nfe(string $dias = 'now'): array
    {
        Schema::connection('sqlite')->create('nfe_distribuicao', function ($t) {
            $t->increments('id');
            $t->string('nsu', 15)->unique();
            foreach (['chave', 'tipo', 'cnpj_emitente', 'nome_emitente', 'dh_emissao', 'situacao', 'tp_evento', 'manifestacao', 'manifestada_em', 'xml_arquivo', 'created_at'] as $c) {
                $t->string($c)->nullable();
            }
            $t->decimal('valor_nf', 15, 2)->default(0);
        });
        // mesma nota como NF-e (modelo 55)
        $chave = substr_replace($this->chave, '55', 20, 2);
        DB::table('cbs_itens')->where('id', $this->id)->update(['chave' => $chave, 'documento' => 55, 'emissao' => date('Y-m-d H:i:s', strtotime($dias))]);

        return [$chave, \Mockery::mock(\App\Services\Fiscal\SefazDistribuicaoService::class)];
    }

    public function test_ciencia_manual_busca_o_xml_e_marca_a_nota(): void
    {
        [$chave, $sefaz] = $this->nfe();
        $sefaz->shouldReceive('manifestarCiencia')->once()->with($chave)->andReturn(['cStat' => '135']);
        $sefaz->shouldReceive('marcarCienciaSemResumo')->once();
        $sefaz->shouldReceive('consultarChave')->once()->with($chave)->andReturn(['cStat' => '138', 'motivo' => 'ok', 'xml' => true]);

        $r = (new CbsDocumentoService('sqlite', $sefaz))->buscarNaSefaz($this->id, true);

        $this->assertTrue($r['xml']);
        $this->assertStringContainsString('Ciência registrada', $r['mensagem']);
    }

    public function test_buscar_sem_pedir_ciencia_nao_manifesta_e_prazo_vencido_bloqueia(): void
    {
        [, $sefaz] = $this->nfe('-30 days');
        $sefaz->shouldNotReceive('manifestarCiencia');
        $sefaz->shouldReceive('consultarChave')->once()->andReturn(['cStat' => '137', 'motivo' => 'nada', 'xml' => false]);
        $svc = new CbsDocumentoService('sqlite', $sefaz);

        $this->assertFalse($svc->detalhe($this->id)['sefaz']['pode_ciencia']);
        $this->assertFalse($svc->buscarNaSefaz($this->id, false)['xml']);
        $this->expectException(CbsException::class);
        $this->expectExceptionMessage('prazo');
        $svc->buscarNaSefaz($this->id, true);
    }

    public function test_xml_de_nfe_anexado_fica_disponivel_para_as_notas(): void
    {
        [$chave] = $this->nfe();
        $xml = str_replace(['<mod>65</mod>', '</NFe></nfeProc>'], ['<mod>55</mod>', '</NFe><protNFe><infProt><chNFe>'.$chave.'</chNFe><cStat>100</cStat></infProt></protNFe></nfeProc>'], $this->xml($chave));
        $dv = \App\Services\Suprimentos\SupNfeXml::dvValido($chave);
        if (!$dv) {   // recalcula o digito verificador da chave como NF-e
            $soma = 0;
            $peso = 2;
            for ($i = 42; $i >= 0; $i--) {
                $soma += ((int) $chave[$i]) * $peso;
                $peso = $peso >= 9 ? 2 : $peso + 1;
            }
            $nova = substr($chave, 0, 43).($soma % 11 < 2 ? 0 : 11 - $soma % 11);
            $xml = str_replace($chave, $nova, $xml);
            $chave = $nova;
            DB::table('cbs_itens')->where('id', $this->id)->update(['chave' => $chave]);
        }
        $svc = new CbsDocumentoService('sqlite');

        try {
            $this->assertTrue($svc->anexarXml($this->id, $xml));
            $this->assertSame('procNFe', DB::table('nfe_distribuicao')->where('chave', $chave)->value('tipo'));
            $this->assertNotNull((new \App\Services\Fiscal\SefazDistribuicaoService())->xmlCompleto($chave));
        } finally {
            @unlink(storage_path('app/nfe_dist/'.$chave.'.xml'));
        }
    }

    public function test_recusa_xml_de_outro_documento(): void
    {
        DB::table('cbs_itens')->where('id', $this->id)->update(['chave' => str_repeat('1', 44)]);

        $this->expectException(CbsException::class);
        $this->expectExceptionMessage('outro documento');
        (new CbsDocumentoService('sqlite'))->anexarXml($this->id, $this->xml($this->chave));
    }
}
