<?php

namespace Tests\Feature\Nfse;

use App\Models\User;
use App\Services\Nfse\NfseClient;
use App\Services\Nfse\NfseService;
use App\Support\BaseEmpresa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\TestCase;
use Tests\Unit\Nfse\GeraCertificadoDeTeste;

require_once __DIR__.'/../../../database/migrations/2026_11_26_100000_create_nfse_tables.php';
require_once __DIR__.'/../../../database/migrations/2026_11_26_110000_nfse_municipios_e_correcoes.php';

/** Tela de NFS-e: permissao de menu, cadastros (configuracao/servico), criacao de nota, previa, emissao e cancelamento. SQLite em memoria, Sefin simulada. */
class NfseTelaTest extends TestCase
{
    use GeraCertificadoDeTeste;

    /** Chave de acesso com a estrutura real (municipio+ambiente, tipo de inscricao, CNPJ, sequencia): o XSD novo valida o formato do Id do evento. */
    const CHAVE = '42148052214489110000173111111111111111111111111111';

    private array $chamadas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        BaseEmpresa::usar('sqlite');
        session(['base' => 'sqlite']);
        $s = Schema::connection('sqlite');
        \CreateNfseTables::criar($s);
        $s->create('menu', function ($t) {
            $t->increments('id');
            $t->string('rota')->nullable();
        });
        $s->create('menu_usuario', function ($t) {
            $t->increments('id');
            $t->integer('usuarioId');
            $t->integer('menuId');
            $t->timestamp('deleted_at')->nullable();
        });
        $s->create('empresa', function ($t) {
            $t->increments('id');
            $t->string('cnpj')->nullable();
            $t->string('razao')->nullable();
            $t->string('fantasia')->nullable();
        });
        $s->create('cli', function ($t) {
            $t->increments('N');
            foreach (['Cod' => 'integer', 'Cli' => 'integer', 'Razao' => 'string', 'Nome' => 'string', 'Cnpj' => 'string', 'Email' => 'string', 'Fone' => 'string', 'Ender' => 'string', 'Bairro' => 'string', 'Mun' => 'string', 'Uf' => 'string', 'Cep' => 'string'] as $c => $tipo) {
                $t->{$tipo}($c)->nullable();
            }
            $t->timestamp('updated_at')->nullable();
        });
        \NfseMunicipiosECorrecoes::criar(DB::connection('sqlite'));
        DB::table('empresa')->insert(['cnpj' => '11.444.777/0001-61', 'razao' => 'EMPRESA TESTE LTDA']);
        DB::table('cli')->insert(['Cod' => 5, 'Cli' => -1, 'Razao' => 'Cliente Alfa Ltda', 'Cnpj' => '11222333000181', 'Email' => 'alfa@teste.com.br', 'Ender' => 'Rua A, 1', 'Bairro' => 'Centro', 'Mun' => 'Rio do Sul', 'Uf' => 'SC', 'Cep' => '89160000']);
        DB::table('cli')->insert(['Cod' => 6, 'Cli' => -1, 'Razao' => 'CASA DO COLONO', 'Cnpj' => 'N', 'Ender' => 'N', 'Bairro' => 'N', 'Mun' => 'N', 'Uf' => 'N', 'Cep' => 'N']);

        // Sefin simulada e certificado de teste no lugar dos reais
        $pem = $this->certificadoDeTeste();
        $client = new NfseClient();
        $client->transporte = function (string $metodo, string $url, array $opcoes) {
            $this->chamadas[] = [$metodo, $url];
            if ($metodo === 'POST' && str_ends_with($url, '/nfse')) {
                return [200, json_encode(['chaveAcesso' => self::CHAVE, 'nfseXmlGZipB64' => base64_encode(gzencode('<NFSe><infNFSe><nNFSe>77</nNFSe></infNFSe></NFSe>'))])];
            }

            return [200, json_encode(['eventoXmlGZipB64' => base64_encode(gzencode('<evento/>'))])];
        };
        $svc = new NfseService(null, null, null, $client);
        $svc->certificado = fn () => $pem;
        $this->app->instance(NfseService::class, $svc);
    }

    protected function tearDown(): void
    {
        BaseEmpresa::limpar();
        parent::tearDown();
    }

    private function usuario(bool $permitido = true): void
    {
        if ($permitido) {
            $id = DB::table('menu')->insertGetId(['rota' => 'nfse.index']);
            DB::table('menu_usuario')->insert(['usuarioId' => 1, 'menuId' => $id]);
        }
        View::composer('layouts.model', fn ($v) => $v->with('menu', ''));
        $this->actingAs(new User(['id' => 1, 'name' => 'Teste']));
    }

    private function config(array $mescla = []): int
    {
        $r = $this->postJson('/nfse/configuracao', $mescla + [
            'cnpj' => '11.444.777/0001-61', 'im' => '1234', 'razao' => 'EMPRESA TESTE LTDA', 'cod_municipio' => '4214805', 'ambiente' => 2, 'serie' => '1',
            'op_simp_nac' => 1, 'reg_esp_trib' => 0, 'ativo' => 1,
        ]);
        $r->assertOk()->assertJson(['ok' => true]);

        return (int) $r->json('id');
    }

    private function servico(int $config, array $mescla = []): int
    {
        $r = $this->postJson('/nfse/servicos', $mescla + [
            'config_id' => $config, 'codigo' => 'LOC', 'descricao' => 'Locação', 'c_trib_nac' => '100101', 'x_desc_serv' => 'Locação de imóvel', 'trib_issqn' => 1, 'tp_ret_issqn' => 1,
            'aliquota_iss' => '5', 'ret_irrf_pct' => '1.5', 'ativo' => 1,
        ]);
        $r->assertOk()->assertJson(['ok' => true]);

        return (int) $r->json('id');
    }

    private function nota(int $config, int $servico): int
    {
        $r = $this->postJson('/nfse/notas', [
            'config_id' => $config, 'servico_id' => $servico, 'valor' => '2000.00', 'competencia' => '2026-11-30',
            'tomador' => ['documento' => '11.222.333/0001-81', 'nome' => 'Cliente Alfa Ltda', 'email' => 'alfa@teste.com.br'],
        ]);
        $r->assertOk()->assertJson(['ok' => true]);

        return (int) $r->json('id');
    }

    public function test_sem_permissao_de_menu_a_tela_e_os_dados_dao_403(): void
    {
        $this->usuario(false);
        $this->get('/nfse')->assertForbidden();
        $this->getJson('/nfse/dados/notas')->assertForbidden();
        $this->postJson('/nfse/notas', [])->assertForbidden();
    }

    public function test_tela_abre_e_mostra_pendencias_de_configuracao(): void
    {
        $this->usuario();
        $this->get('/nfse')->assertOk()->assertSee('NFS-e')->assertSee('Nova NFS-e', false);
        $r = $this->getJson('/nfse/dados/resumo')->assertOk();
        $this->assertFalse($r->json('configurado'));
        $this->assertFalse($r->json('certificado.configurado'));
    }

    public function test_configuracao_nao_duplica_e_nao_altera_a_identidade_da_dps(): void
    {
        $this->usuario();
        $id = $this->config();
        $this->postJson('/nfse/configuracao', ['cnpj' => '11444777000161', 'cod_municipio' => '4214805', 'ambiente' => 2, 'serie' => '1', 'op_simp_nac' => 1, 'reg_esp_trib' => 0])
            ->assertStatus(422)->assertJsonPath('mensagem', 'Já existe uma configuração para este CNPJ, ambiente e série.');

        // editar com outro CNPJ/serie: o servidor ignora (o Id da DPS depende deles); o ambiente muda porque a configuracao nao tem notas emitidas
        $this->postJson('/nfse/configuracao', ['id' => $id, 'cnpj' => '99999999000191', 'cod_municipio' => '4214805', 'ambiente' => 1, 'serie' => '9', 'op_simp_nac' => 1,
            'reg_esp_trib' => 0, 'im' => '555'])->assertOk();
        $c = DB::table('nfse_configuracoes')->find($id);
        $this->assertSame(['11444777000161', 1, '1', '555', 0], [$c->cnpj, (int) $c->ambiente, $c->serie, $c->im, (int) $c->producao_liberada]);

        // liberar a producao e uma escolha explicita; so vale com ambiente = 1
        $this->postJson('/nfse/configuracao', ['id' => $id, 'cnpj' => '11444777000161', 'serie' => '1', 'cod_municipio' => '4214805', 'ambiente' => 1, 'op_simp_nac' => 1, 'reg_esp_trib' => 0, 'producao_liberada' => 1])->assertOk();
        $this->assertSame(1, (int) DB::table('nfse_configuracoes')->find($id)->producao_liberada);
        $this->postJson('/nfse/configuracao', ['id' => $id, 'cnpj' => '11444777000161', 'serie' => '1', 'cod_municipio' => '4214805', 'ambiente' => 2, 'op_simp_nac' => 1, 'reg_esp_trib' => 0, 'producao_liberada' => 1])->assertOk();
        $this->assertSame([2, 0], [(int) DB::table('nfse_configuracoes')->find($id)->ambiente, (int) DB::table('nfse_configuracoes')->find($id)->producao_liberada]);

        // com nota emitida, o ambiente nao muda mais (crie outra configuracao)
        $nota = $this->nota($id, $this->servico($id));
        DB::table('nfse_notas')->where('id', $nota)->update(['status' => 'emitida']);
        $this->postJson('/nfse/configuracao', ['id' => $id, 'cnpj' => '11444777000161', 'serie' => '1', 'cod_municipio' => '4214805', 'ambiente' => 1, 'op_simp_nac' => 1, 'reg_esp_trib' => 0])->assertStatus(422);
        $this->assertSame(2, (int) DB::table('nfse_configuracoes')->find($id)->ambiente);
    }

    public function test_proximo_numero_so_avanca_depois_de_emitir(): void
    {
        $this->usuario();
        $cfg = $this->config();
        $srv = $this->servico($cfg);
        $nota = $this->nota($cfg, $srv);               // usa o n.1; proximo = 2
        $base = ['id' => $cfg, 'cnpj' => '11444777000161', 'cod_municipio' => '4214805', 'ambiente' => 2, 'serie' => '1', 'op_simp_nac' => 1, 'reg_esp_trib' => 0];

        // sem nota emitida a numeracao pode ser reiniciada; o numero 1 continua com a nota existente, entao a proxima pula para o 2
        $this->postJson('/nfse/configuracao', $base + ['proximo_numero' => 1])->assertOk();
        $this->assertSame(1, (int) DB::table('nfse_configuracoes')->value('proximo_numero'));
        $this->postJson('/nfse/configuracao', $base + ['proximo_numero' => 2])->assertOk();

        // depois de emitida, so avanca
        DB::table('nfse_notas')->where('id', $nota)->update(['status' => 'emitida']);
        $this->postJson('/nfse/configuracao', $base + ['proximo_numero' => 1])->assertStatus(422);
        $this->postJson('/nfse/configuracao', $base + ['proximo_numero' => 50])->assertOk();
        $this->assertSame(50, (int) DB::table('nfse_configuracoes')->value('proximo_numero'));
    }

    public function test_servico_valida_ctribnac_e_json_do_ibscbs(): void
    {
        $this->usuario();
        $cfg = $this->config();
        $this->postJson('/nfse/servicos', ['config_id' => $cfg, 'codigo' => 'X', 'descricao' => 'X', 'c_trib_nac' => '1001', 'x_desc_serv' => 'x', 'trib_issqn' => 1, 'tp_ret_issqn' => 1])
            ->assertStatus(422);
        $this->postJson('/nfse/servicos', ['config_id' => $cfg, 'codigo' => 'X', 'descricao' => 'X', 'c_trib_nac' => '100101', 'x_desc_serv' => 'x', 'trib_issqn' => 1, 'tp_ret_issqn' => 1,
            'ibscbs' => 'isto nao e json'])->assertStatus(422)->assertJsonPath('mensagem', 'O campo IBS/CBS precisa ser um JSON válido (objeto).');
        $this->servico($cfg);
        $this->postJson('/nfse/servicos', ['config_id' => $cfg, 'codigo' => 'LOC', 'descricao' => 'Outra', 'c_trib_nac' => '100101', 'x_desc_serv' => 'x', 'trib_issqn' => 1, 'tp_ret_issqn' => 1])
            ->assertStatus(422)->assertJsonPath('mensagem', 'Já existe um serviço com este código nesta configuração.');
    }

    public function test_nota_em_rascunho_previa_valida_e_exclusao(): void
    {
        $this->usuario();
        $cfg = $this->config();
        $id = $this->nota($cfg, $this->servico($cfg));

        $p = $this->getJson("/nfse/notas/$id/previa")->assertOk();
        $this->assertTrue($p->json('ok'), json_encode($p->json('erros')));
        $this->assertStringContainsString('<vRetIRRF>30.00</vRetIRRF>', $p->json('xml'));

        $this->deleteJson("/nfse/notas/$id")->assertOk();
        $this->assertSame(0, DB::table('nfse_notas')->count());
        $this->deleteJson('/nfse/notas/999')->assertStatus(422);
    }

    public function test_emitir_e_cancelar_pela_tela(): void
    {
        $this->usuario();
        $cfg = $this->config();
        $id = $this->nota($cfg, $this->servico($cfg));

        $this->postJson("/nfse/notas/$id/emitir")->assertOk()->assertJson(['ok' => true, 'chave' => self::CHAVE]);
        $this->assertSame('emitida', DB::table('nfse_notas')->find($id)->status);
        $this->deleteJson("/nfse/notas/$id")->assertStatus(422);                         // emitida nao se exclui

        $lista = $this->getJson('/nfse/dados/notas')->assertOk()->json('notas');
        $this->assertSame('emitida', $lista[0]['status']);
        $this->assertSame('77', $lista[0]['numero']);

        $this->postJson("/nfse/notas/$id/cancelar", ['motivo_codigo' => 1, 'motivo' => 'curto'])->assertStatus(422);
        $this->postJson("/nfse/notas/$id/cancelar", ['motivo_codigo' => 1, 'motivo' => 'Nota emitida com valor incorreto'])->assertOk();
        $this->assertSame('cancelada', DB::table('nfse_notas')->find($id)->status);
        $this->get("/nfse/notas/$id/xml/nfse")->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->get("/nfse/notas/$id/xml/xyz")->assertNotFound();
    }

    public function test_botao_testar_conexao_responde_por_etapa_e_exige_permissao(): void
    {
        $this->usuario(false);
        $this->postJson('/nfse/configuracao/1/testar')->assertForbidden();

        $this->usuario();
        $cfg = $this->config();
        $r = $this->postJson("/nfse/configuracao/$cfg/testar")->assertOk();
        $this->assertTrue($r->json('ok'));
        $this->assertSame('Certificado A1', $r->json('etapas.1.nome'));
        $this->assertSame('GET', $this->chamadas[0][0]);
        $this->postJson('/nfse/configuracao/999/testar')->assertStatus(422);
    }

    public function test_nota_com_cpf_cnpj_de_digito_errado_e_recusada_antes_de_criar_o_rascunho(): void
    {
        $this->usuario();
        $cfg = $this->config();
        $srv = $this->servico($cfg);
        $this->postJson('/nfse/notas', ['config_id' => $cfg, 'servico_id' => $srv, 'valor' => '100', 'competencia' => '2026-11-30',
            'tomador' => ['documento' => '11.222.333/0001-82', 'nome' => 'Cliente']])->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains($m, 'Corrigir cadastro'));
        $this->assertSame(0, DB::table('nfse_notas')->count());
    }

    public function test_auditoria_lista_pendencias_e_o_detalhe_do_cliente(): void
    {
        $this->usuario();
        $a = $this->getJson('/nfse/auditoria/clientes')->assertOk()->json();
        $this->assertSame(['clientes' => 2, 'ok' => 1, 'erro' => 1], array_intersect_key($a['contadores'], array_flip(['clientes', 'ok', 'erro'])));
        $this->assertCount(2, $a['itens']);                                                  // sem filtro: todos os clientes
        $pend = $this->getJson('/nfse/auditoria/clientes?situacao=pendente')->json('itens');      // o que a tela pede por padrao
        $this->assertCount(1, $pend);
        $this->assertSame(['CASA DO COLONO', 'erro'], [$pend[0]['nome'], $pend[0]['situacao']]);

        $d = $this->getJson('/nfse/auditoria/clientes/6')->assertOk()->json();
        $this->assertContains('DOC_AUSENTE', array_column($d['pendencias'], 'codigo'));
        $this->assertSame('N', $d['cadastro']['Ender']);                                     // mostra o valor original para comparar
        $this->getJson('/nfse/auditoria/clientes/999')->assertNotFound();
        $this->getJson('/nfse/auditoria/clientes?situacao=xyz')->assertStatus(422);

        $m = $this->getJson('/nfse/municipios?q=rio do sul')->assertOk()->json();
        $this->assertSame('4214805', $m[0]['codigo']);
    }

    public function test_corrigir_cliente_exige_a_permissao_de_clientes_e_grava_com_trilha(): void
    {
        $this->usuario();                                                                    // so tem nfse.index
        $corpo = ['documento' => '11.222.333/0001-81', 'logradouro' => 'Rua das Flores', 'numero' => '123', 'bairro' => 'Centro', 'cep' => '89160-000', 'cod_municipio' => '4214805'];
        $this->postJson('/nfse/auditoria/clientes/6', $corpo)->assertForbidden();
        $this->assertSame('N', DB::table('cli')->where('Cod', 6)->value('Ender'));

        DB::table('menu_usuario')->insert(['usuarioId' => 1, 'menuId' => DB::table('menu')->insertGetId(['rota' => 'clientes.listAll'])]);
        $r = $this->postJson('/nfse/auditoria/clientes/6', $corpo)->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('ok', $r->json('cliente.situacao'));
        $row = DB::table('cli')->where('Cod', 6)->first();
        $this->assertSame(['Rua das Flores, 123', 'RIO DO SUL', 'SC'], [$row->Ender, $row->Mun, $row->Uf]);
        $this->assertSame(1, DB::table('nfse_cadastro_correcoes')->count());

        $this->postJson('/nfse/auditoria/clientes/6', ['documento' => '11.222.333/0001-82'])->assertStatus(422)->assertJsonPath('mensagem', 'CPF/CNPJ inválido (confira os dígitos).');
        $this->postJson('/nfse/auditoria/clientes/6', ['cod_municipio' => '123'])->assertStatus(422);               // validacao de formato
    }

    public function test_sem_a_tabela_de_municipios_a_busca_funciona_e_a_auditoria_avisa(): void
    {
        $this->usuario();
        Schema::connection('sqlite')->drop('nfse_municipios');
        $c = $this->getJson('/nfse/clientes?q=alfa')->assertOk()->json();
        $this->assertContains('MUNICIPIO_NAO_ENCONTRADO', array_column($c[0]['pendencias'], 'codigo'));
        $this->getJson('/nfse/auditoria/clientes')->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains($m, 'php artisan migrate'));
        $this->getJson('/nfse/municipios?q=rio')->assertStatus(422);
    }

    public function test_producao_bloqueada_pela_tela_e_busca_de_clientes(): void
    {
        $this->usuario();
        $cfg = $this->config(['serie' => '2', 'ambiente' => 1]);
        $id = $this->nota($cfg, $this->servico($cfg));
        $this->postJson("/nfse/notas/$id/emitir")->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains($m, 'PRODUÇÃO bloqueada'));
        $this->assertSame([], $this->chamadas);

        $c = $this->getJson('/nfse/clientes?q=alfa')->assertOk()->json();
        $this->assertSame('Cliente Alfa Ltda', $c[0]['nome']);
        $this->assertSame('11222333000181', $c[0]['documento']);
        $this->assertSame(['Rua A', '1', 'Centro', '89160000', '4214805', 'ok'], [$c[0]['logradouro'], $c[0]['numero'], $c[0]['bairro'], $c[0]['cep'], $c[0]['cod_municipio'], $c[0]['situacao']]);
        $this->assertSame([], $this->getJson('/nfse/clientes?q=a')->json());             // minimo 2 caracteres
    }
}
