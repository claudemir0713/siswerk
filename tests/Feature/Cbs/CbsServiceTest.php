<?php

namespace Tests\Feature\Cbs;

use App\Services\Cbs\CbsClient;
use App\Services\Cbs\CbsException;
use App\Services\Cbs\CbsService;
use App\Support\BaseEmpresa;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

require_once __DIR__.'/../../../database/migrations/2026_12_19_100000_create_cbs_apuracao_tables.php';

/** Apuracao CBS: credencial, consulta assincrona, importacao de debitos/creditos e cota. API da Receita simulada, SQLite em memoria. */
class CbsServiceTest extends TestCase
{
    private CbsService $svc;

    /** @var array<int,array{0:string,1:string,2:array}> */
    private array $chamadas = [];

    /** @var array<string,array{0:int,1:string}> metodo+caminho => resposta */
    private array $respostas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        BaseEmpresa::usar('sqlite');
        Cache::flush();
        \Illuminate\Support\Facades\Storage::fake('local');
        \CreateCbsApuracaoTables::criar(Schema::connection('sqlite'));
        Schema::connection('sqlite')->create('empresa', function ($t) {
            $t->increments('id');
            $t->string('cnpj')->nullable();
        });

        $client = new CbsClient();
        $client->transporte = function (string $m, string $url, array $o) {
            $this->chamadas[] = [$m, $url, $o];
            $caminho = parse_url($url, PHP_URL_PATH);
            foreach ($this->respostas as $k => $resp) {
                if ($k === $m.' '.$caminho) {
                    return $resp;
                }
            }

            return [500, '{}'];
        };
        $this->svc = new CbsService('sqlite', $client);
        $this->respostas['POST /token'] = [200, json_encode(['access_token' => 'TOK', 'expires_in' => 3600])];
        $this->svc->salvarCredencial('11.222.333/0001-81', 'meu-client-id-123', 'segredo');
        $this->chamadas = [];
        Cache::flush();   // os testes contam as chamadas de token: parte sem token guardado
    }

    protected function tearDown(): void
    {
        BaseEmpresa::limpar();
        parent::tearDown();
    }

    private function debitoJson(): array
    {
        return ['tiqueteSolicitacao' => 'T1', 'ni' => '11222333', 'niConsumidor' => '11222333000181', 'geradoEm' => '2026-12-01T10:00:00Z', 'apuracao' => [
            ['pa' => '06/2026', 'debitos' => [
                ['origem' => 0, 'documento' => 55, 'chave' => str_repeat('1', 44), 'emissao' => '2026-06-03T04:53:58Z', 'registro' => '2026-08-13T21:19:16.190202Z', 'atualizacao' => '2026-08-13T21:19:16.190202Z',
                    'cbs' => ['excedente' => 10, 'apurado' => 70, 'inexigivel' => 5, 'suspenso' => 15, 'extinto' => 10, 'saldoDevedor' => 40]],
            ]],
            ['pa' => '08/2026', 'debitos' => [
                ['origem' => 0, 'documento' => 91, 'chave' => str_repeat('2', 44), 'emissao' => '2026-08-13T04:53:56Z', 'registro' => '2026-08-14T12:40:16Z', 'atualizacao' => '2026-08-14T12:40:16Z',
                    'cbs' => ['apurado' => 40, 'saldoDevedor' => 40]],
            ]],
        ]];
    }

    private function creditoJson(): array
    {
        return ['tiqueteSolicitacao' => 'T2', 'ni' => '11222333', 'niConsumidor' => '11222333000181', 'geradoEm' => '2026-12-01T10:00:00-03:00', 'apuracao' => [
            ['pa' => '08/2026', 'creditos' => [
                ['origem' => 0, 'documento' => 55, 'chave' => str_repeat('3', 44), 'emissao' => '2026-07-10T09:49:49-03:00', 'registro' => '2026-03-10T00:37:01-03:00', 'atualizacao' => '2026-09-14T12:01:32-03:00',
                    'cbs' => ['apurado' => 3002, 'apropriacao' => ['apropriado' => 3002, 'utilizacao' => ['utilizado' => 884.51, 'naoUtilizado' => ['saldoCredor' => 0, 'pedidoRessarcimento' => 2117.49]]]]],
                ['origem' => 0, 'documento' => 55, 'chave' => str_repeat('4', 44), 'emissao' => '2026-07-10T09:49:49-03:00', 'registro' => '2026-03-10T00:37:01-03:00', 'atualizacao' => '2026-09-14T12:01:32-03:00',
                    'cbs' => ['apurado' => 3000, 'apropriacao' => ['aApropriar' => 500, 'apropriado' => 2500, 'utilizacao' => ['naoUtilizado' => ['saldoCredor' => 2500]]]]],
            ]],
        ]];
    }

    public function test_secret_e_gravado_criptografado_e_nunca_volta_no_resumo(): void
    {
        $linha = DB::table('cbs_credenciais')->where('ativo', 1)->first();
        $this->assertNotSame('segredo', $linha->client_secret_cript);
        $this->assertSame('11222333000181', $linha->cnpj);
        $resumo = json_encode($this->svc->credencialResumo());
        $this->assertStringNotContainsString('segredo', $resumo);
        $this->assertStringNotContainsString('meu-client-id-123', $resumo);
    }

    public function test_troca_a_credencial_mesmo_com_limite_de_token_e_nao_troca_se_a_receita_recusa(): void
    {
        $this->respostas['POST /token'] = [429, '{}'];
        $r = $this->svc->salvarCredencial('07.455.659/0001-81', 'outro-id', 'outro-segredo');
        $this->assertFalse($r['validada']);
        $this->assertStringContainsString('2 tokens por hora', $r['aviso']);
        $this->assertSame('07455659000181', DB::table('cbs_credenciais')->where('ativo', 1)->value('cnpj'), 'limite de token nao impede a troca');

        $this->respostas['POST /token'] = [401, '{}'];
        try {
            $this->svc->salvarCredencial('99.888.777/0001-66', 'errado', 'errado');
            $this->fail('Deveria recusar.');
        } catch (CbsException $e) {
            $this->assertStringContainsString('recusou', $e->getMessage());
        }
        $this->assertSame('07455659000181', DB::table('cbs_credenciais')->where('ativo', 1)->value('cnpj'), 'credencial recusada nao substitui a atual');

        $this->svc->salvarCredencial('99.888.777/0001-66', 'qualquer', 'qualquer', false);
        $this->assertSame('99888777000166', DB::table('cbs_credenciais')->where('ativo', 1)->value('cnpj'), 'salvar sem validar sempre troca');
    }

    public function test_salvar_a_mesma_credencial_nao_gasta_outro_token(): void
    {
        $this->svc->salvarCredencial('11.222.333/0001-81', 'meu-client-id-123', 'segredo');
        $this->svc->salvarCredencial('11.222.333/0001-81', 'meu-client-id-123', 'segredo');
        $this->svc->testarCredencial();

        $this->assertSame(1, count(array_filter($this->chamadas, fn ($c) => str_ends_with($c[1], '/token'))), 'so 1 token (a Receita permite 2 por hora)');
        $this->assertSame(1, DB::table('cbs_credenciais')->count());
    }

    public function test_solicitar_pega_token_em_cache_e_consulta_com_cnpj_base(): void
    {
        $this->respostas['POST /apuracao-cbs/v2/debitos/11222333'] = [201, json_encode(['tiqueteSolicitacao' => 'T1', 'tEASegundos' => 120])];
        $this->respostas['POST /apuracao-cbs/v2/creditos/11222333'] = [201, json_encode(['tiqueteSolicitacao' => 'T2', 'tEASegundos' => -1])];

        $this->svc->solicitar('debito');
        $this->svc->solicitar('credito');

        $tokens = array_filter($this->chamadas, fn ($c) => str_ends_with($c[1], '/token'));
        $this->assertCount(1, $tokens, 'o token deve ser reutilizado (limite de 2 por hora)');
        $post = array_values(array_filter($this->chamadas, fn ($c) => str_contains($c[1], '/debitos/')))[0];
        $this->assertSame('Bearer TOK', $post[2]['headers']['Authorization']);
        $this->assertSame(['urlRetorno' => ''], $post[2]['json']);
        $this->assertSame(['ENVIADA', 'ENVIADA'], DB::table('cbs_solicitacoes')->orderBy('id')->pluck('situacao')->all());
    }

    public function test_nao_permite_duas_consultas_do_mesmo_tipo_em_andamento(): void
    {
        $this->respostas['POST /apuracao-cbs/v2/debitos/11222333'] = [201, json_encode(['tiqueteSolicitacao' => 'T1'])];
        $this->svc->solicitar('debito');

        $this->expectException(CbsException::class);
        $this->expectExceptionMessage('em andamento');
        $this->svc->solicitar('debito');
    }

    public function test_cota_diaria_bloqueia_a_consulta_automatica_antes_da_manual(): void
    {
        config(['cbs.cota_diaria' => 4, 'cbs.cota_automatica' => 3]);
        for ($i = 1; $i <= 3; $i++) {
            DB::table('cbs_solicitacoes')->insert(['tipo' => 'debito', 'ni' => '11222333', 'tiquete' => "X$i", 'situacao' => 'IMPORTADA', 'enviada_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->respostas['POST /apuracao-cbs/v2/debitos/11222333'] = [201, json_encode(['tiqueteSolicitacao' => 'T9'])];

        try {
            $this->svc->solicitar('debito', true);
            $this->fail('A consulta automatica deveria ser bloqueada na 4a chamada do dia.');
        } catch (CbsException $e) {
            $this->assertStringContainsString('Cota diária', $e->getMessage());
        }
        $this->svc->solicitar('debito');                       // a manual ainda usa a 4a
        $this->assertSame(4, $this->svc->cotaUsada('debito'));
    }

    public function test_atualizar_importa_debitos_e_e_idempotente(): void
    {
        $this->respostas['POST /apuracao-cbs/v2/debitos/11222333'] = [201, json_encode(['tiqueteSolicitacao' => 'T1'])];
        $this->respostas['GET /apuracao-cbs/v2/situacao/T1'] = [200, json_encode(['situacao' => 'CONCLUIDA'])];
        $this->respostas['GET /apuracao-cbs/v2/download/T1'] = [200, json_encode(['urlAssinada' => 'https://s3.exemplo.gov.br/arq.json?X-Amz-Signature=SEGREDO'])];
        $this->respostas['GET /arq.json'] = [200, json_encode($this->debitoJson())];
        $this->svc->solicitar('debito');

        $r = $this->svc->atualizar();

        $this->assertSame(1, $r['importadas']);
        $this->assertSame('IMPORTADA', DB::table('cbs_solicitacoes')->where('tiquete', 'T1')->value('situacao'));
        $this->assertSame(2, DB::table('cbs_itens')->count());
        $i = DB::table('cbs_itens')->where('pa', '06/2026')->first();
        $this->assertEquals([70.0, 40.0, 15.0, 10.0, 10.0], [$i->apurado, $i->saldo, $i->suspenso, $i->extinto, $i->excedente]);
        $this->assertSame('11222333', $i->ni);
        // o download da urlAssinada nao leva Bearer
        $dl = array_values(array_filter($this->chamadas, fn ($c) => str_contains($c[1], 'arq.json')))[0];
        $this->assertArrayNotHasKey('Authorization', $dl[2]['headers']);

        // mesma carga de novo (consulta incremental reenvia o item): atualiza, nao duplica
        $json = $this->debitoJson();
        $json['apuracao'][0]['debitos'][0]['cbs']['saldoDevedor'] = 25;
        $this->svc->importar(1, 'debito', $json);
        $this->assertSame(2, DB::table('cbs_itens')->count());
        $this->assertEquals(25.0, DB::table('cbs_itens')->where('pa', '06/2026')->value('saldo'));
    }

    public function test_guarda_o_arquivo_original_e_permite_baixar_de_novo(): void
    {
        $bruto = json_encode($this->debitoJson());
        $this->respostas['POST /apuracao-cbs/v2/debitos/11222333'] = [201, json_encode(['tiqueteSolicitacao' => 'T1'])];
        $this->respostas['GET /apuracao-cbs/v2/situacao/T1'] = [200, json_encode(['situacao' => 'CONCLUIDA'])];
        $this->respostas['GET /apuracao-cbs/v2/download/T1'] = [200, json_encode(['urlAssinada' => 'https://s3.exemplo.gov.br/arq.json'])];
        $this->respostas['GET /arq.json'] = [200, $bruto];
        $id = $this->svc->solicitar('debito');
        $this->svc->atualizar();

        $caminho = $this->svc->arquivoGuardado($id);
        $this->assertSame("cbs/sqlite/$id-debito.json", $caminho);
        $this->assertSame($bruto, \Illuminate\Support\Facades\Storage::disk('local')->get($caminho));
        $this->assertTrue($this->svc->solicitacoes()[0]['pode_baixar']);

        DB::table('cbs_itens')->delete();
        $this->assertSame(2, $this->svc->rebaixar($id));
        $this->assertSame(2, DB::table('cbs_itens')->count());
        $this->assertSame(1, $this->svc->cotaUsada('debito'), 'baixar de novo nao gasta cota de consulta');
    }

    public function test_importa_creditos_com_campos_zerados_omitidos(): void
    {
        $n = $this->svc->importar(1, 'credito', $this->creditoJson());

        $this->assertSame(2, $n);
        $a = DB::table('cbs_itens')->where('chave', str_repeat('3', 44))->first();
        $this->assertEquals([3002.0, 0.0, 884.51, 0.0], [$a->apurado, $a->saldo, $a->extinto, $a->suspenso]);   // saldoCredor 0 e utilizado preenchido
        $b = DB::table('cbs_itens')->where('chave', str_repeat('4', 44))->first();
        $this->assertEquals([3000.0, 2500.0, 0.0], [$b->apurado, $b->saldo, $b->extinto]);                       // utilizado omitido = 0
        $this->assertSame('credito', $b->tipo);
    }

    public function test_resumo_calcula_cbs_a_pagar_por_competencia(): void
    {
        $this->svc->importar(1, 'debito', $this->debitoJson());
        $this->svc->importar(2, 'credito', $this->creditoJson());

        $linhas = collect($this->svc->resumo()['competencias'])->keyBy('pa');
        $this->assertEquals(40.0 - 2500.0, $linhas['08/2026']['a_pagar']);
        $this->assertEquals(40.0, $linhas['06/2026']['a_pagar']);
        $this->assertSame('08/2026', $this->svc->resumo()['competencias'][0]['pa'], 'competencia mais recente primeiro');
    }

    public function test_situacao_erro_e_gravada_sem_importar(): void
    {
        $this->respostas['POST /apuracao-cbs/v2/creditos/11222333'] = [201, json_encode(['tiqueteSolicitacao' => 'T2'])];
        $this->respostas['GET /apuracao-cbs/v2/situacao/T2'] = [200, json_encode(['situacao' => 'ERRO', 'codigoErro' => 'ERRO_INTERNO', 'mensagemErro' => 'falhou'])];
        $this->svc->solicitar('credito');

        $r = $this->svc->atualizar();

        $this->assertSame(0, $r['importadas']);
        $s = DB::table('cbs_solicitacoes')->where('tiquete', 'T2')->first();
        $this->assertSame(['ERRO', 'ERRO_INTERNO', 'falhou'], [$s->situacao, $s->codigo_erro, $s->mensagem_erro]);
        $this->assertSame(0, DB::table('cbs_itens')->count());
    }

    public function test_credencial_recusada_gera_mensagem_clara_sem_vazar_secret(): void
    {
        $this->respostas['POST /token'] = [401, '{"error":"invalid_client"}'];
        Cache::flush();

        try {
            $this->svc->testarCredencial();
            $this->fail('Deveria recusar.');
        } catch (CbsException $e) {
            $this->assertStringContainsString('recusou as credenciais', $e->getMessage());
            $this->assertStringNotContainsString('segredo', $e->getMessage());
        }
    }
}
