<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Cobranca bancaria por API (Inter, Itau, Bradesco, Caixa), POR EMPRESA (cada base MySQL). Como as demais migrations
 * de dados, roda em todas as conexoes mysql que tem a tabela `empresa` e e idempotente. So cria tabelas novas
 * (cobranca_*); `fluxo`, `cli` e `bancos` (legadas) nao sao alteradas.
 * InnoDB (a base legada e MyISAM, sem chave unica atomica confiavel para a idempotencia) e JSON em texto (MySQL 5.1).
 */
class CreateCobrancaBancariaTables extends Migration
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

    public function up()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('empresa')) {
                    continue;
                }
                self::criar($s);
            } catch (\Throwable $e) {
                // base inacessivel neste ambiente: segue para as demais
            }
        }
    }

    /** Cria as tabelas num schema (tambem usado pelos testes, com SQLite em memoria). */
    public static function criar(Builder $s): void
    {
        if (!$s->hasTable('cobranca_configuracoes')) {
            $s->create('cobranca_configuracoes', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('provedor', 10);                            // inter | itau | bradesco | caixa
                $t->string('apelido', 60)->nullable();
                $t->string('ambiente', 12)->default('sandbox');         // sandbox | producao
                $t->boolean('ativo')->default(false);
                $t->string('cnpj_beneficiario', 14)->nullable();
                $t->string('agencia', 10)->nullable();
                $t->string('conta', 20)->nullable();
                $t->string('carteira', 10)->nullable();
                $t->string('codigo_beneficiario', 20)->nullable();     // Caixa (7), Bradesco (negociacao), Itau (id_beneficiario)
                $t->unsignedInteger('banco_cod')->nullable();           // bancos.Cod onde a baixa e lancada
                $t->unsignedSmallInteger('especie')->nullable();
                $t->decimal('multa_percentual', 6, 2)->default(0);
                $t->decimal('juros_percentual', 6, 2)->default(0);      // ao mes
                $t->unsignedBigInteger('nosso_numero_proximo')->default(1);
                $t->boolean('baixa_automatica')->default(true);
                $t->boolean('consulta_agendada')->default(true);
                $t->boolean('webhook_ativo')->default(false);
                $t->string('webhook_token_hash', 64)->nullable();       // so o hash; o token aparece uma unica vez
                $t->text('opcoes')->nullable();                         // JSON: URLs, flags, itens "nao confirmados"
                $t->text('credenciais')->nullable();                    // JSON cifrado (Crypt)
                $t->unsignedBigInteger('user_id')->nullable();
                $t->timestamps();
                $t->index('provedor');
            });
        }

        if (!$s->hasTable('cobranca_titulos')) {
            $s->create('cobranca_titulos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('config_id');
                $t->string('provedor', 10);
                $t->unsignedInteger('fluxo_n');                         // fluxo.N: o titulo financeiro de origem
                $t->unsignedInteger('fluxo_ativo')->nullable()->unique(); // = fluxo_n enquanto vale; NULL ao encerrar
                $t->unsignedInteger('cliente_cod')->nullable();
                $t->string('cliente_nome', 70)->nullable();
                $t->string('documento_pagador', 14)->nullable();
                $t->string('seu_numero', 25)->nullable();
                $t->string('nosso_numero', 20)->nullable();
                $t->string('codigo_externo', 60)->nullable();           // Inter: codigoSolicitacao; Itau: id_boleto; Caixa: nosso numero
                $t->date('data_emissao');
                $t->date('data_vencimento');
                $t->decimal('valor', 14, 2);
                $t->decimal('valor_pago', 14, 2)->nullable();
                $t->date('data_pagamento')->nullable();
                // rascunho | enviando | processando | indefinido | registrado | liquidado | cancelado | erro | simulado
                $t->string('status', 14)->default('rascunho');
                $t->string('status_banco', 60)->nullable();            // situacao textual devolvida pelo banco
                $t->string('mensagem', 255)->nullable();
                $t->string('linha_digitavel', 60)->nullable();
                $t->string('codigo_barras', 60)->nullable();
                $t->text('pix_copia_cola')->nullable();
                $t->text('regras')->nullable();                         // JSON: multa, juros, pagador, payload
                $t->unsignedSmallInteger('tentativas')->default(0);
                $t->dateTime('ultima_tentativa_em')->nullable();
                $t->dateTime('registrado_em')->nullable();
                $t->dateTime('cancelado_em')->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('user_nome', 100)->nullable();
                $t->timestamps();
                $t->unique(['config_id', 'codigo_externo'], 'cobranca_tit_externo');
                $t->index('fluxo_n');
                $t->index('status');
            });
        }

        if (!$s->hasTable('cobranca_eventos')) {
            $s->create('cobranca_eventos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->unsignedBigInteger('config_id')->nullable();
                $t->unsignedBigInteger('titulo_id')->nullable();
                $t->string('provedor', 10)->nullable();
                $t->string('operacao', 24);                              // emissao, consulta, cancelamento, liquidacao, webhook, token, config...
                $t->string('origem', 10)->default('usuario');            // usuario | webhook | job
                $t->string('metodo', 6)->nullable();
                $t->string('endpoint', 200)->nullable();
                $t->unsignedSmallInteger('http_status')->nullable();
                $t->string('resultado', 10)->default('sucesso');         // sucesso | erro | pendente
                $t->string('mensagem', 255)->nullable();
                $t->string('identificador', 40)->nullable();
                $t->longText('requisicao')->nullable();                  // sanitizada
                $t->longText('resposta')->nullable();                    // sanitizada
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('user_nome', 100)->nullable();
                $t->dateTime('created_at')->nullable();
                $t->index('titulo_id');
                $t->index('created_at');
            });
        }

        if (!$s->hasTable('cobranca_retornos')) {
            $s->create('cobranca_retornos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('chave', 40)->unique();                       // sha1 do pagamento: nunca processado duas vezes
                $t->string('provedor', 10);
                $t->string('origem', 10)->default('consulta');           // webhook | consulta | cnab
                $t->unsignedBigInteger('config_id')->nullable();
                $t->unsignedBigInteger('titulo_id')->nullable();
                $t->string('codigo_externo', 60)->nullable();
                $t->decimal('valor_pago', 14, 2)->nullable();
                $t->date('data_pagamento')->nullable();
                $t->longText('payload')->nullable();
                $t->string('status', 12)->default('processando');        // processando | processado | pendente | erro
                $t->string('mensagem', 255)->nullable();
                $t->unsignedSmallInteger('tentativas')->default(0);
                $t->dateTime('recebido_em')->nullable();
                $t->dateTime('processado_em')->nullable();
                $t->index('status');
            });
        }

        if (!$s->hasTable('cobranca_pendencias')) {
            $s->create('cobranca_pendencias', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->bigIncrements('id');
                $t->string('chave', 40)->unique();
                $t->string('provedor', 10)->nullable();
                $t->unsignedBigInteger('titulo_id')->nullable();
                $t->unsignedBigInteger('retorno_id')->nullable();
                $t->string('tipo', 24);                                  // valor_divergente, pagamento_parcial, titulo_baixado, vinculo_ausente, baixa_falhou...
                $t->string('motivo', 255);
                $t->decimal('valor_banco', 14, 2)->nullable();
                $t->decimal('valor_financeiro', 14, 2)->nullable();
                $t->date('data_pagamento')->nullable();
                $t->longText('dados')->nullable();
                $t->string('status', 10)->default('aberta');             // aberta | resolvida | descartada
                $t->unsignedBigInteger('resolvida_por')->nullable();
                $t->dateTime('resolvida_em')->nullable();
                $t->timestamps();
                $t->index('status');
            });
        }
    }

    public function down()
    {
        // intencionalmente vazio: historico de cobranca nao deve ser descartado por rollback
    }
}
