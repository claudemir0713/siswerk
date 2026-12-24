<?php

namespace Tests\Feature\Nfse;

use App\Services\Nfse\MunicipiosIbge;
use App\Services\Nfse\NfseCadastroService;
use App\Services\Nfse\NfseException;
use App\Support\BaseEmpresa;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

require_once __DIR__.'/../../../database/migrations/2026_11_26_110000_nfse_municipios_e_correcoes.php';

/** Leitura do cadastro de clientes (cli) como tomador, auditoria de pendencias e correcao com trilha. SQLite em memoria. */
class NfseCadastroTest extends TestCase
{
    private NfseCadastroService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        BaseEmpresa::usar('sqlite');
        Schema::connection('sqlite')->create('cli', function ($t) {
            $t->increments('N');
            $t->integer('Cod');
            $t->integer('Cli')->default(-1);
            foreach (['Razao', 'Nome', 'Cnpj', 'Email', 'Fone', 'Ender', 'Bairro', 'Mun', 'Uf', 'Cep'] as $c) {
                $t->string($c)->nullable();
            }
            $t->timestamp('updated_at')->nullable();
        });
        \NfseMunicipiosECorrecoes::criar(DB::connection('sqlite'));
        $this->svc = new NfseCadastroService();
    }

    protected function tearDown(): void
    {
        BaseEmpresa::limpar();
        parent::tearDown();
    }

    private function cli(array $m = []): int
    {
        static $n = 100;
        DB::table('cli')->insert($m + ['Cod' => ++$n, 'Cli' => -1, 'Razao' => 'Cliente Teste Ltda', 'Cnpj' => '11.222.333/0001-81', 'Ender' => 'Rua das Flores, 123 - sala 4',
            'Bairro' => 'Centro', 'Mun' => 'RIO DO SUL', 'Uf' => 'SC', 'Cep' => '89160000', 'Email' => 'a@teste.com.br', 'Fone' => '(47) 3521-0000']);

        return $n;
    }

    public function test_tabela_de_municipios_tem_5570_e_resolve_nome_com_acento_e_ambiguidade(): void
    {
        $this->assertSame(5570, DB::table('nfse_municipios')->count());
        $m = new MunicipiosIbge();
        $this->assertSame('4214805', $m->resolver('Rio do Sul', 'SC')['codigo']);
        $this->assertSame('4214805', $m->resolver('RIO DO SUL', null)['codigo']);            // nome unico no pais dispensa a UF
        $this->assertSame('4209102', $m->resolver('JOINVILLE', 'sc')['codigo']);
        $this->assertSame('2100055', $m->resolver('Açailândia', 'MA')['codigo']);            // acento
        $this->assertNull($m->resolver('Santa Luzia', null));                               // existe em varias UFs: ambiguo
        $this->assertNotNull($m->resolver('Santa Luzia', 'BA'));
        $this->assertNull($m->resolver('Cidade Que Nao Existe', 'SC'));
        $this->assertSame('RIO DO SUL', MunicipiosIbge::normalizar("  Rio-do   Sul "));
        $this->assertSame('SAO JOAO D OESTE', MunicipiosIbge::normalizar("São João d'Oeste"));
        $this->assertSame('Rio do Sul', $m->buscar('rio do s')[0]['nome']);
        $this->assertSame('SC', $m->buscar('Rio do Sul/SC')[0]['uf']);
    }

    public function test_validadores_de_cpf_e_cnpj(): void
    {
        $this->assertTrue(NfseCadastroService::cpfValido('12345678909'));
        $this->assertFalse(NfseCadastroService::cpfValido('12345678900'));
        $this->assertFalse(NfseCadastroService::cpfValido('11111111111'));
        $this->assertTrue(NfseCadastroService::cnpjValido('11222333000181'));
        $this->assertTrue(NfseCadastroService::cnpjValido('14489110000173'));
        $this->assertFalse(NfseCadastroService::cnpjValido('11222333000182'));
        $this->assertFalse(NfseCadastroService::cnpjValido('00000000000000'));
        $this->assertSame('11.222.333/0001-81', NfseCadastroService::formatarDocumento('11222333000181'));
        $this->assertSame('123.456.789-09', NfseCadastroService::formatarDocumento('12345678909'));
    }

    #[DataProvider('enderecos')]
    public function test_divide_o_endereco_do_cadastro(string $entrada, array $esperado): void
    {
        $this->assertSame($esperado, NfseCadastroService::dividirEndereco($entrada));
    }

    public static function enderecos(): array
    {
        return [
            'completo' => ['Rua das Flores, 123 - sala 4', ['Rua das Flores', '123', 'sala 4']],
            'so numero' => ['Rua A, 1', ['Rua A', '1', null]],
            'sem virgula' => ['R PADRE DEHON 55', ['R PADRE DEHON', '55', null]],
            'numero no nome da rua' => ['Rua 7 de Setembro, 100', ['Rua 7 de Setembro', '100', null]],
            'sem numero' => ['R PADRE DEHON', ['R PADRE DEHON', null, null]],
            'S/N' => ['AV BRASIL, s/n', ['AV BRASIL', 'S/N', null]],
            'lixo do cadastro antigo' => ['N', [null, null, null]],
        ];
    }

    public function test_cadastro_completo_vira_tomador_da_dps_sem_pendencia_de_erro(): void
    {
        $t = $this->svc->tomador((object) ['Cod' => 5, 'Razao' => 'Cliente Alfa Ltda', 'Cnpj' => '11.222.333/0001-81', 'Ender' => 'Rua das Flores, 123 - sala 4', 'Bairro' => 'Centro',
            'Mun' => 'Rio do Sul', 'Uf' => 'SC', 'Cep' => '89160-000', 'Email' => 'alfa@teste.com.br', 'Fone' => '(47) 3521-0000']);
        $this->assertSame('ok', $t['situacao']);
        $this->assertSame([], $t['pendencias']);
        $this->assertSame(['cnpj', '11222333000181', 'Rua das Flores', '123', 'sala 4', 'Centro', '89160000', '4214805', 'SC', '4735210000'],
            [$t['tipo'], $t['documento'], $t['logradouro'], $t['numero'], $t['complemento'], $t['bairro'], $t['cep'], $t['cod_municipio'], $t['uf'], $t['fone']]);
        $this->assertTrue($t['endereco_completo']);
    }

    public function test_lixo_do_cadastro_antigo_vira_pendencia_e_nao_valor(): void
    {
        $t = $this->svc->tomador((object) ['Cod' => 9, 'Razao' => 'CASA DO COLONO', 'Cnpj' => 'N', 'Ender' => 'N', 'Bairro' => 'N', 'Mun' => 'N', 'Uf' => 'N', 'Cep' => 'N', 'Email' => 'N', 'Fone' => 'N']);
        $codigos = array_column($t['pendencias'], 'codigo');
        $this->assertSame('erro', $t['situacao']);
        foreach (['DOC_AUSENTE', 'LOGRADOURO_AUSENTE', 'BAIRRO_AUSENTE', 'CEP_INVALIDO', 'UF_INVALIDA', 'MUNICIPIO_NAO_ENCONTRADO'] as $c) {
            $this->assertContains($c, $codigos);
        }
        $this->assertNotContains('EMAIL_INVALIDO', $codigos);           // "N" e vazio, nao e e-mail errado
        $this->assertNull($t['logradouro']);
        $this->assertFalse($t['endereco_completo']);
    }

    public function test_documento_com_digito_errado_e_endereco_sem_numero_sao_sinalizados(): void
    {
        $t = $this->svc->tomador((object) ['Cod' => 1, 'Razao' => 'X Ltda', 'Cnpj' => '11.222.333/0001-82', 'Ender' => 'R PADRE DEHON', 'Bairro' => 'VILA', 'Mun' => 'CURITIBA', 'Uf' => 'PR', 'Cep' => '81630090', 'Email' => 'sem-arroba']);
        $this->assertEqualsCanonicalizing(['DOC_INVALIDO', 'NUMERO_AUSENTE', 'EMAIL_INVALIDO'], array_column($t['pendencias'], 'codigo'));
        $this->assertSame('erro', $t['situacao']);
        $this->assertSame('4106902', $t['cod_municipio']);
    }

    public function test_busca_de_clientes_devolve_tomador_pronto_e_aceita_cnpj_com_ou_sem_mascara(): void
    {
        $id = $this->cli(['Razao' => 'Alfa Construcoes']);
        $this->cli(['Razao' => 'Beta Ltda', 'Cnpj' => '11.444.777/0001-61']);

        $this->assertSame($id, $this->svc->buscar('alfa')[0]['id']);
        $this->assertCount(1, $this->svc->buscar('11444777000161'));
        $this->assertCount(1, $this->svc->buscar('11.444.777/0001-61'));
        $this->assertSame([], $this->svc->buscar('a'));
    }

    public function test_auditoria_conta_filtra_e_pagina_so_clientes_por_padrao(): void
    {
        $this->cli();                                                                                   // ok
        $this->cli(['Cnpj' => 'N', 'Ender' => 'N', 'Bairro' => 'N', 'Mun' => 'N', 'Uf' => 'N', 'Cep' => 'N']);   // erro
        $this->cli(['Ender' => 'R PADRE DEHON']);                                                       // aviso (sem numero)
        $this->cli(['Razao' => 'Fornecedor SA', 'Cli' => 0, 'Cnpj' => 'N']);                            // fornecedor: fora do escopo padrao

        $a = $this->svc->auditar();
        $this->assertSame(['clientes' => 3, 'ok' => 1, 'erro' => 1, 'aviso' => 1], array_intersect_key($a['contadores'], array_flip(['clientes', 'ok', 'erro', 'aviso'])));
        $this->assertSame(1, $a['contadores']['por_pendencia']['NUMERO_AUSENTE']);
        $this->assertSame(4, $this->svc->auditar(['escopo' => 'todos'])['contadores']['clientes']);

        $this->assertCount(2, $this->svc->auditar(['situacao' => 'pendente'])['itens']);
        $this->assertCount(1, $this->svc->auditar(['pendencia' => 'DOC_AUSENTE'])['itens']);
        $this->assertCount(1, $this->svc->auditar(['q' => '11222333000181', 'situacao' => 'ok'])['itens']);
        $this->assertArrayNotHasKey('cadastro', $a['itens'][0]);                                        // lista enxuta
    }

    public function test_corrigir_grava_no_formato_do_cadastro_e_registra_a_trilha(): void
    {
        $id = $this->cli(['Cnpj' => 'N', 'Ender' => 'N', 'Bairro' => 'N', 'Mun' => 'N', 'Uf' => 'N', 'Cep' => 'N']);
        $r = $this->svc->corrigir($id, ['documento' => '11.222.333/0001-81', 'logradouro' => 'Rua das Flores', 'numero' => '123', 'complemento' => 'sala 4', 'bairro' => 'Centro',
            'cep' => '89160-000', 'cod_municipio' => '4214805', 'email' => 'novo@teste.com.br'], 7);

        $this->assertSame('ok', $r['cliente']['situacao']);
        $row = DB::table('cli')->where('Cod', $id)->first();
        $this->assertSame(['11.222.333/0001-81', 'Rua das Flores, 123 - sala 4', 'Centro', 'RIO DO SUL', 'SC', '89160000', 'novo@teste.com.br'],
            [$row->Cnpj, $row->Ender, $row->Bairro, $row->Mun, $row->Uf, $row->Cep, $row->Email]);
        $log = DB::table('nfse_cadastro_correcoes')->first();
        $this->assertSame([$id, 7], [(int) $log->cli_cod, (int) $log->usuario_id]);
        $this->assertSame('N', json_decode($log->antes, true)['Ender']);
        $this->assertSame('Rua das Flores, 123 - sala 4', json_decode($log->depois, true)['Ender']);

        $this->assertStringContainsString('Nenhuma alteração', $this->svc->corrigir($id, ['email' => 'novo@teste.com.br'])['mensagem']);
        $this->assertSame(1, DB::table('nfse_cadastro_correcoes')->count());                          // sem mudanca nao polui a trilha
    }

    public function test_corrigir_recusa_dado_ruim_e_correcao_pela_metade(): void
    {
        $id = $this->cli();
        $casos = [
            [['documento' => '11222333000182'], 'CPF/CNPJ inválido'],
            [['email' => 'sem-arroba'], 'E-mail inválido'],
            [['logradouro' => 'Rua A', 'bairro' => 'Centro'], 'informe também: CEP, município'],
            [['logradouro' => 'Rua A', 'bairro' => 'Centro', 'cep' => '123', 'cod_municipio' => '4214805'], 'CEP precisa ter 8 dígitos'],
            [['logradouro' => 'Rua A', 'bairro' => 'Centro', 'cep' => '89160000', 'cod_municipio' => '9999999'], 'Município não encontrado'],
            [[], 'Nada para corrigir'],
        ];
        foreach ($casos as [$dados, $msg]) {
            try {
                $this->svc->corrigir($id, $dados);
                $this->fail("Deveria recusar: $msg");
            } catch (NfseException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }
        $this->assertSame('Rua das Flores, 123 - sala 4', DB::table('cli')->where('Cod', $id)->value('Ender'));   // nada foi gravado
        $this->assertSame(0, DB::table('nfse_cadastro_correcoes')->count());
        $this->expectException(NfseException::class);
        $this->svc->corrigir(99999, ['email' => 'a@b.com']);
    }
}
