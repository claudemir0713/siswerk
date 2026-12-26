<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lançamento simples por foto do cupom fiscal, feito pelo celular do funcionário da obra (sem login, por link com prazo):
 *  - sup_cupom_links: o link gerado por quem tem permissão; só o SHA-256 do segredo fica gravado.
 *  - sup_cupons: o que o funcionário enviou (foto + dados); fica PENDENTE até o financeiro conferir e lançar o título a pagar (ou recusar).
 * Só cria tabelas novas nas bases que já têm sup_notas; idempotente; não altera nada existente.
 */
class CreateSupCupons extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('sup_notas')) {
                    continue;
                }
                if (!$s->hasTable('sup_cupom_links')) {
                    $s->create('sup_cupom_links', function (Blueprint $t) {
                        $t->bigIncrements('id');
                        $t->unsignedBigInteger('emp_id')->index();
                        $t->char('hash', 64)->index();
                        $t->string('rotulo', 120)->nullable();
                        $t->dateTime('expira_em');
                        $t->boolean('ativo')->default(true);
                        $t->unsignedInteger('envios')->default(0);
                        $t->unsignedBigInteger('criado_por_id')->nullable();
                        $t->string('criado_por', 120)->nullable();
                        $t->timestamps();
                    });
                }
                if (!$s->hasTable('sup_cupons')) {
                    $s->create('sup_cupons', function (Blueprint $t) {
                        $t->bigIncrements('id');
                        $t->unsignedBigInteger('emp_id')->index();
                        $t->unsignedBigInteger('link_id')->nullable()->index();
                        $t->string('situacao', 10)->default('PENDENTE')->index(); // PENDENTE | LANCADO | RECUSADO
                        $t->string('foto_caminho', 255)->nullable();
                        $t->char('chave_acesso', 44)->nullable()->index();
                        $t->string('cnpj_emitente', 14)->nullable();
                        $t->unsignedBigInteger('fornecedor_cli')->nullable();
                        $t->string('fornecedor_nome', 150)->nullable();
                        $t->string('numero', 20)->nullable();
                        $t->string('serie', 5)->nullable();
                        $t->date('emissao')->nullable();
                        $t->decimal('valor', 15, 2)->nullable();
                        $t->unsignedBigInteger('conta_id')->nullable();
                        $t->string('descricao', 255)->nullable();
                        $t->string('enviado_por', 80)->nullable();
                        $t->dateTime('enviado_em')->nullable();
                        $t->string('ip', 45)->nullable();
                        $t->unsignedBigInteger('conferido_por_id')->nullable();
                        $t->string('conferido_por', 120)->nullable();
                        $t->dateTime('conferido_em')->nullable();
                        $t->string('motivo_recusa', 255)->nullable();
                        $t->unsignedBigInteger('fluxo_n')->nullable();
                        $t->timestamps();
                    });
                }
            } catch (\Throwable $e) {
                // base inacessivel ou sem permissao: segue para a proxima
            }
        }
    }

    public function down()
    {
    }
}
