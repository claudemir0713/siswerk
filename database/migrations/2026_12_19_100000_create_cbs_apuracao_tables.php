<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Apuracao assistida da CBS (API da Receita Federal, somente consulta de debitos e creditos).
 *  - cbs_credenciais: client_id / client_secret (criptografado) gerados no portal da Receita com o e-CNPJ. A API NAO usa o certificado A1.
 *  - cbs_solicitacoes: cada consulta assincrona (tiquete, situacao, erro). A urlAssinada nunca e gravada: e um segredo temporario.
 *  - cbs_itens: um registro por documento fiscal apurado (debito ou credito), com upsert por (tipo, pa, chave, origem).
 * Idempotente e por base: so cria onde a base tem a tabela empresa. Usa colunas simples e JSON em text (MySQL antigo).
 */
class CreateCbsApuracaoTables extends Migration
{
    private function conexoes(): array
    {
        $lista = [];
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') === 'mysql') {
                $lista[] = $nome;
            }
        }

        return $lista;
    }

    /** Cria as tabelas que ainda nao existem no schema informado (usado tambem pelos testes, em SQLite). */
    public static function criar($s): void
    {
        if (!$s->hasTable('cbs_credenciais')) {
            $s->create('cbs_credenciais', function (Blueprint $t) {
                $t->increments('id');
                $t->string('cnpj', 14);                       // CNPJ da matriz (a API usa so os 8 primeiros digitos)
                $t->string('client_id', 150);
                $t->text('client_secret_cript');              // Crypt::encryptString
                $t->boolean('ativo')->default(true);
                $t->timestamps();
            });
        }
        if (!$s->hasTable('cbs_solicitacoes')) {
            $s->create('cbs_solicitacoes', function (Blueprint $t) {
                $t->increments('id');
                $t->string('tipo', 10);                       // debito | credito
                $t->string('ni', 8);                          // CNPJ base consultado
                $t->string('tiquete', 120)->nullable();
                $t->string('situacao', 20)->default('ENVIADA'); // ENVIADA, PENDENTE, EM_PROCESSAMENTO, CONCLUIDA, IMPORTADA, ERRO, EXPIRADA
                $t->string('codigo_erro', 60)->nullable();
                $t->text('mensagem_erro')->nullable();
                $t->unsignedInteger('itens')->default(0);
                $t->timestamp('enviada_em')->nullable();
                $t->timestamp('concluida_em')->nullable();
                $t->timestamps();
                $t->index(['tipo', 'situacao']);
                $t->index('enviada_em');
                $t->unique('tiquete');
            });
        }
        if (!$s->hasTable('cbs_itens')) {
            $s->create('cbs_itens', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('solicitacao_id')->nullable();
                $t->string('tipo', 10);                       // debito | credito
                $t->string('ni', 8);
                $t->char('pa', 7);                            // mm/aaaa
                $t->string('chave', 100);                     // chave do DF-e
                $t->unsignedSmallInteger('origem')->default(0);
                $t->unsignedSmallInteger('documento');        // 55 NF-e, 57 CT-e, 65 NFC-e, 91 NFS-e...
                $t->dateTime('emissao')->nullable();
                $t->dateTime('registro')->nullable();
                $t->dateTime('atualizacao')->nullable();
                $t->decimal('apurado', 18, 2)->default(0);
                $t->decimal('excedente', 18, 2)->default(0);
                $t->decimal('suspenso', 18, 2)->default(0);
                $t->decimal('saldo', 18, 2)->default(0);      // saldoDevedor (debito) ou saldoCredor (credito)
                $t->decimal('extinto', 18, 2)->default(0);    // debito: extinto | credito: utilizado
                $t->text('valores');                          // JSON completo do grupo cbs, como a Receita enviou
                $t->timestamps();
                $t->unique(['tipo', 'pa', 'chave', 'origem'], 'cbs_itens_uq');
                $t->index(['tipo', 'pa']);
                $t->index('chave');
            });
        }
    }

    public function up()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                $s = Schema::connection($nome);
                if ($s->hasTable('empresa')) {
                    self::criar($s);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                $s = Schema::connection($nome);
                foreach (['cbs_itens', 'cbs_solicitacoes', 'cbs_credenciais'] as $tab) {
                    $s->dropIfExists($tab);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
