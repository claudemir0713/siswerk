<?php

namespace Tests\Feature\Cobranca;

use App\Models\Cobranca\ConfiguracaoCobranca;
use App\Models\Cobranca\TituloCobranca;
use App\Support\BaseEmpresa;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

require_once __DIR__.'/../../../database/migrations/2026_11_02_100000_create_cobranca_bancaria_tables.php';

/**
 * Base dos testes da cobranca. TUDO roda em SQLite na memoria (phpunit.xml forca DB_CONNECTION=sqlite): o "banco da empresa"
 * e o central sao a mesma conexao. Nenhuma chamada de rede real: Http::fake em cada teste; sem fake, preventStrayRequests.
 */
abstract class CobrancaTestCase extends TestCase
{
    protected string $base = 'sqlite';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'), 'Os testes de cobrança só podem rodar em SQLite.');
        config(['cobranca.producao_liberada' => false, 'queue.default' => 'sync', 'cache.default' => 'array']);
        Cache::flush();
        Http::preventStrayRequests();
        BaseEmpresa::usar($this->base);
        session(['base' => $this->base]);

        \CreateCobrancaBancariaTables::criar(Schema::connection($this->base));
        $s = Schema::connection($this->base);
        $s->create('fluxo', function ($t) {
            $t->increments('N');
            $t->integer('NF')->nullable();
            $t->string('Dpl')->nullable();
            $t->integer('Fornecedor')->nullable();
            $t->integer('Desp')->nullable();
            $t->double('Valor')->nullable();
            $t->double('ValorVenc')->nullable();
            $t->date('DataVenc')->nullable();
            $t->date('DataVencBaixa')->nullable();
            $t->date('DataCom')->nullable();
            $t->date('DataPagto')->nullable();
            $t->double('ValorPagto')->nullable();
            $t->string('Tipo')->nullable();
            $t->integer('CodBancoMov')->nullable();
            $t->string('Obs')->nullable();
        });
        $s->create('cli', function ($t) {
            $t->increments('N');
            foreach (['Cod' => 'integer', 'Razao' => 'string', 'Nome' => 'string', 'Ender' => 'string', 'Bairro' => 'string', 'Mun' => 'string', 'Uf' => 'string', 'Cep' => 'string', 'Cnpj' => 'string', 'Email' => 'string', 'Fone' => 'string'] as $c => $tipo) {
                $t->{$tipo}($c)->nullable();
            }
        });
        $s->create('bancos', function ($t) {
            $t->increments('N');
            $t->integer('Cod')->nullable();
            $t->string('Banco')->nullable();
        });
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
        DB::connection($this->base)->table('bancos')->insert(['Cod' => 7, 'Banco' => 'Banco Teste']);
        DB::connection($this->base)->table('cli')->insert(['Cod' => 10, 'Razao' => 'Cliente Teste Ltda', 'Ender' => 'Rua das Flores, 123 - sala 4', 'Bairro' => 'Centro', 'Mun' => 'Joinville',
            'Uf' => 'SC', 'Cep' => '89201000', 'Cnpj' => '11222333000181', 'Email' => 'cliente@example.com', 'Fone' => '47999998888']);
    }

    protected function tearDown(): void
    {
        BaseEmpresa::limpar();
        \Carbon\Carbon::setTestNow();
        parent::tearDown();
    }

    /** Titulo a receber (CREDITO em aberto) no fluxo. */
    protected function fluxo(float $valor = 150.00, string $venc = '2026-12-20', array $extra = []): int
    {
        return DB::connection($this->base)->table('fluxo')->insertGetId($extra + ['NF' => 1234, 'Dpl' => '1234/1', 'Fornecedor' => 10, 'Desp' => 1, 'Valor' => $valor, 'ValorVenc' => $valor,
            'DataVenc' => $venc, 'DataCom' => '2026-11-01', 'Tipo' => 'CRÉDITO']);
    }

    protected function conta(string $provedor, array $attr = [], array $cred = [], array $opcoes = []): ConfiguracaoCobranca
    {
        $padrao = match ($provedor) {
            'inter' => ['cnpj_beneficiario' => '11222333000181', 'conta' => '12345678', 'credenciais' => ['client_id' => 'cid', 'client_secret' => 'SEGREDO-INTER-123']],
            'itau' => ['cnpj_beneficiario' => '11222333000181', 'agencia' => '1500', 'conta' => '00001234', 'carteira' => '109', 'especie' => 1,
                'opcoes' => ['url_api' => 'https://itau.teste/cash_management/v2', 'url_consulta' => 'https://itau.teste/boletoscash/v2', 'url_sts' => 'https://itau.teste/sts/token', 'etapa' => 'validacao'],
                'credenciais' => ['client_id' => 'itau-cid', 'certificado_pem' => "-----BEGIN CERTIFICATE-----\nAAAA\n-----END CERTIFICATE-----\n", 'chave_pem' => "-----BEGIN PRIVATE KEY-----\nBBBB\n-----END PRIVATE KEY-----\n",
                    'chave_jwt_pem' => $this->chavePrivada()]],
            'bradesco' => ['cnpj_beneficiario' => '11222333000181', 'agencia' => '1234', 'conta' => '1234567', 'carteira' => '9', 'especie' => 2,
                'opcoes' => ['url_token' => 'https://brad.teste/token'], 'credenciais' => ['client_id' => 'bid', 'client_secret' => 'SEGREDO-BRAD']],
            'caixa' => ['cnpj_beneficiario' => '11222333000181', 'agencia' => '1234', 'codigo_beneficiario' => '1234567', 'especie' => 99,
                'opcoes' => ['url_manutencao' => 'https://caixa.teste/manut', 'url_consulta' => 'https://caixa.teste/consulta', 'nosso_numero_modo' => 'cliente']],
        };
        $c = new ConfiguracaoCobranca($attr + ['provedor' => $provedor, 'ambiente' => 'sandbox', 'ativo' => true, 'banco_cod' => 7, 'baixa_automatica' => true, 'consulta_agendada' => true] + $padrao);
        $c->credenciais = array_merge($padrao['credenciais'] ?? [], $cred);
        $c->opcoes = array_merge($padrao['opcoes'] ?? [], $opcoes);
        $c->save();

        return $c;
    }

    protected function chavePrivada(): string
    {
        static $pem = null;
        if ($pem === null) {
            // PHP no Windows nao acha o openssl.cnf sozinho: tenta os caminhos comuns
            $cnf = array_values(array_filter([getenv('OPENSSL_CONF') ?: null, dirname(PHP_BINARY).'/extras/ssl/openssl.cnf', '/etc/ssl/openssl.cnf'], 'is_file'))[0] ?? null;
            $opt = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + ($cnf ? ['config' => $cnf] : []);
            $k = @openssl_pkey_new($opt);
            if (! $k) {
                $this->markTestSkipped('openssl_pkey_new indisponível neste PHP');
            }
            openssl_pkey_export($k, $pem, null, $cnf ? ['config' => $cnf] : []);
        }

        return $pem;
    }

    /** @var array<string, mixed> 'METODO trecho-da-url' => Response|callable. Pode ser alterado no meio do teste. */
    protected array $rotas = [];

    /** Liga o fake de HTTP: responde pela primeira rota que casa; qualquer outra chamada vira erro 599 (e aparece na asserção). */
    protected function fake(array $rotas = []): void
    {
        $this->rotas = $rotas;
        Http::fake(function ($req) {
            foreach ($this->rotas as $padrao => $resp) {
                [$m, $trecho] = explode(' ', $padrao, 2);
                if (($m === '*' || $m === $req->method()) && str_contains($req->url(), $trecho)) {
                    return is_callable($resp) ? $resp($req) : $resp;
                }
            }

            return Http::response(['erro' => 'sem rota fake: '.$req->method().' '.$req->url()], 599);
        });
    }

    protected function servico(): \App\Services\Cobranca\CobrancaService
    {
        return app(\App\Services\Cobranca\CobrancaService::class);
    }

    protected function titulo(int $id): TituloCobranca
    {
        return TituloCobranca::findOrFail($id);
    }

    protected function fluxoLinha(int $n): object
    {
        return DB::connection($this->base)->table('fluxo')->where('N', $n)->first();
    }

    /** Quantas chamadas HTTP (nao contando token) foram feitas para URLs que contem $trecho com este metodo. */
    protected function enviadas(string $metodo, string $trecho): int
    {
        return Http::recorded(fn ($req) => $req->method() === $metodo && str_contains($req->url(), $trecho))->count();
    }
}
