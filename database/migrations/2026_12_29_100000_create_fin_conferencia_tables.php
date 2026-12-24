<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Financeiro: Conferência Financeira (divergências a decidir). Quatro tabelas InnoDB, só aditivas:
 *  - fin_conferencias           a pendência (CUB, residual de baixa, cliente divergente), com o retrato (resumo) e a proposta/decisão;
 *  - fin_conferencia_parcelas   as parcelas afetadas, como foram importadas (retrato, não é espelho vivo);
 *  - fin_conferencia_historico  trilha de auditoria (ajustes manuais importados e cada passo do fluxo); só se insere;
 *  - fin_conferencia_documentos checklist de documentos de cada pendência.
 * Não toca no fluxo, em contratos, parcelas nem índices. Sem FK para tabelas MyISAM (fluxo, cli, rec_*): as colunas são só referência.
 * Convenção do projeto: percorre as conexões mysql e só cria onde existe fin_receber_parcelas e a tabela ainda não existe.
 * Rodar sempre com --path (nunca migrate geral).
 */
class CreateFinConferenciaTables extends Migration
{
    /** Cria as tabelas no esquema informado (usado pela migration e pelos testes isolados). */
    public static function criar($s): void
    {
        if (!$s->hasTable('fin_conferencias')) {
            $s->create('fin_conferencias', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->charset = 'utf8mb3';
                $t->collation = 'utf8mb3_unicode_ci';
                $t->increments('id');
                $t->string('chave', 60)->unique('fin_conferencias_chave_unica');       // idempotência da importação
                $t->string('tipo', 20)->index('fin_conferencias_tipo');                  // CUB_COTACAO | RESIDUAL_BAIXA | CLIENTE_DIVERGENTE
                $t->string('titulo', 160);
                $t->unsignedInteger('contrato_id')->nullable()->index('fin_conferencias_contrato'); // rec_contratos.id (referência)
                $t->unsignedInteger('reserva_id')->nullable()->index('fin_conferencias_reserva');
                $t->unsignedInteger('fluxo_n')->nullable();
                $t->unsignedInteger('cli_cod')->nullable();
                $t->string('cliente', 150)->nullable();
                $t->string('unidade', 80)->nullable();
                $t->string('empreendimento', 120)->nullable();
                $t->unsignedInteger('parcelas_afetadas')->default(0);
                $t->decimal('valor_afetado', 16, 2)->default(0);
                $t->decimal('diferenca_base', 16, 2)->default(0);                       // na data-base
                $t->decimal('diferenca', 16, 2)->default(0);                            // estimada na referência
                $t->longText('resumo')->nullable();                                     // retrato em JSON (valores, índices, passos)
                $t->string('situacao', 14)->default('PENDENTE')->index('fin_conferencias_situacao');
                $t->unsignedInteger('versao')->default(1);                              // trava otimista
                $t->unsignedInteger('analista_id')->nullable();
                $t->string('analista', 80)->nullable();
                $t->dateTime('analise_em')->nullable();
                $t->string('correcao_tipo', 30)->nullable();
                $t->decimal('correcao_valor', 16, 4)->nullable();
                $t->text('correcao_texto')->nullable();                                 // justificativa da proposta
                $t->unsignedInteger('proposta_versao')->default(0);
                $t->unsignedInteger('proposta_por_id')->nullable();
                $t->string('proposta_por', 80)->nullable();
                $t->dateTime('proposta_em')->nullable();
                $t->unsignedInteger('submetida_por_id')->nullable();
                $t->string('submetida_por', 80)->nullable();
                $t->dateTime('submetida_em')->nullable();
                $t->unsignedInteger('decisao_por_id')->nullable();
                $t->string('decisao_por', 80)->nullable();
                $t->dateTime('decisao_em')->nullable();
                $t->text('decisao_texto')->nullable();
                $t->dateTime('importado_em')->nullable();
                $t->string('importado_por', 80)->nullable();
                $t->timestamps();
            });
        }
        if (!$s->hasTable('fin_conferencia_parcelas')) {
            $s->create('fin_conferencia_parcelas', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->charset = 'utf8mb3';
                $t->collation = 'utf8mb3_unicode_ci';
                $t->increments('id');
                $t->unsignedInteger('conferencia_id');
                $t->unsignedInteger('fluxo_n');
                $t->string('duplicata', 30)->nullable();
                $t->string('tipo', 20)->nullable();
                $t->date('vencimento')->nullable();
                $t->decimal('valor_original', 16, 2)->default(0);
                $t->decimal('qtd_cub_fluxo', 18, 8)->nullable();
                $t->decimal('qtd_cub_rec', 18, 8)->nullable();
                $t->decimal('cotacao_implicita', 16, 4)->nullable();
                $t->string('mes_cub_implicito', 7)->nullable();
                $t->decimal('cotacao_contratual', 16, 4)->nullable();
                $t->decimal('valor_pela_cotacao', 16, 2)->nullable();
                $t->decimal('dif_data_base', 16, 2)->default(0);
                $t->decimal('dif_referencia', 16, 2)->default(0);
                $t->boolean('ajustada')->default(false);
                $t->unique(['conferencia_id', 'fluxo_n'], 'fin_conf_parcelas_unica');
                $t->foreign('conferencia_id', 'fin_conf_parcelas_fk')->references('id')->on('fin_conferencias');
            });
        }
        if (!$s->hasTable('fin_conferencia_historico')) {
            $s->create('fin_conferencia_historico', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->charset = 'utf8mb3';
                $t->collation = 'utf8mb3_unicode_ci';
                $t->increments('id');
                $t->unsignedInteger('conferencia_id')->index('fin_conf_hist_conf');
                $t->string('categoria', 14);                                            // AJUSTE_MANUAL | LEGADO | FLUXO | IMPORTACAO | DOCUMENTO
                $t->string('acao', 80);
                $t->dateTime('ocorrido_em')->nullable();                                // data do fato (ajustes importados)
                $t->string('de_situacao', 14)->nullable();
                $t->string('para_situacao', 14)->nullable();
                $t->text('detalhe')->nullable();
                $t->text('justificativa')->nullable();
                $t->longText('dados')->nullable();
                $t->unsignedInteger('usuario_id')->nullable();
                $t->string('usuario', 80)->nullable();
                $t->string('ip', 45)->nullable();
                $t->timestamp('created_at')->nullable();
                $t->foreign('conferencia_id', 'fin_conf_hist_fk')->references('id')->on('fin_conferencias');
            });
        }
        if (!$s->hasTable('fin_conferencia_documentos')) {
            $s->create('fin_conferencia_documentos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->charset = 'utf8mb3';
                $t->collation = 'utf8mb3_unicode_ci';
                $t->increments('id');
                $t->unsignedInteger('conferencia_id');
                $t->string('codigo', 24);
                $t->string('descricao', 240);
                $t->string('motivo', 200)->nullable();
                $t->string('situacao', 12)->default('PENDENTE');                        // PENDENTE | RECEBIDO | NAO_EXISTE
                $t->string('referencia', 200)->nullable();
                $t->string('observacao', 500)->nullable();
                $t->unsignedInteger('responsavel_id')->nullable();
                $t->string('responsavel', 80)->nullable();
                $t->dateTime('atualizado_em')->nullable();
                $t->unique(['conferencia_id', 'codigo'], 'fin_conf_docs_unica');
                $t->foreign('conferencia_id', 'fin_conf_docs_fk')->references('id')->on('fin_conferencias');
            });
        }
    }

    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            $s = Schema::connection($nome);
            if (!$s->hasTable('fin_receber_parcelas')) {
                continue;
            }
            try {
                self::criar($s);
            } catch (\Throwable $e) {
                // base inacessível ou sem permissão: não derruba as demais
                report($e);
            }
        }
    }

    public function down()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            $s = Schema::connection($nome);
            try {
                foreach (['fin_conferencia_documentos', 'fin_conferencia_historico', 'fin_conferencia_parcelas', 'fin_conferencias'] as $t) {
                    $s->dropIfExists($t);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
