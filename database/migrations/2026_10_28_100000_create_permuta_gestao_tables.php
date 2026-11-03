<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gestao de Permutas: titulacao, documentos e venda do bem recebido em permuta.
 *  - permuta_dados: dados adicionais (titulacao) 1:1 com permutas. O que ja existe em permutas
 *    (cartorio, data de recebimento = data_entrega, valor de entrada = valor) NAO e duplicado.
 *  - permuta_vendas / permuta_venda_parcelas: venda e parcelas, cada parcela com o ID do lancamento em fluxo.
 *  - permuta_documentos: anexos. O historico continua em permuta_historicos.
 * As tabelas novas sao InnoDB (a venda grava nelas dentro de transacao); fluxo e permutas seguem MyISAM,
 * por isso o servico desfaz os lancamentos do fluxo por compensacao. Idempotente e por base.
 */
class CreatePermutaGestaoTables extends Migration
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
                if (!$s->hasTable('permutas') || !$s->hasTable('fluxo')) {
                    continue;
                }

                if (!$s->hasTable('permuta_dados')) {
                    $s->create('permuta_dados', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->increments('id');
                        $t->unsignedInteger('permuta_id')->unique();
                        $t->string('situacao_titulacao', 30)->default('Não iniciada');
                        $t->string('proprietario_atual', 160)->nullable();
                        $t->string('cpf_cnpj', 20)->nullable();
                        $t->string('matricula', 60)->nullable();
                        $t->string('livro', 30)->nullable();
                        $t->string('folha', 30)->nullable();
                        $t->string('inscricao_imobiliaria', 60)->nullable();
                        $t->string('protocolo', 60)->nullable();
                        $t->date('data_escritura')->nullable();
                        $t->date('data_registro')->nullable();
                        $t->date('data_transferencia')->nullable();
                        $t->decimal('valor_escritura', 15, 2)->default(0);
                        $t->decimal('itbi', 15, 2)->default(0);
                        $t->decimal('custo_escritura', 15, 2)->default(0);
                        $t->decimal('custo_registro', 15, 2)->default(0);
                        $t->decimal('outros_custos', 15, 2)->default(0);
                        $t->text('observacoes_documentais')->nullable();
                        $t->timestamps();
                    });
                }

                if (!$s->hasTable('permuta_vendas')) {
                    $s->create('permuta_vendas', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->increments('id');
                        $t->unsignedInteger('permuta_id')->index();
                        $t->unsignedInteger('comprador_id')->index();      // cli.Cod
                        $t->date('data_venda');
                        $t->decimal('valor_venda', 15, 2);
                        $t->string('documento', 60)->nullable();
                        $t->unsignedInteger('conta_id');                   // conta.Cod (receita)
                        $t->unsignedInteger('centro_custo_id');            // ca.Cod
                        $t->unsignedInteger('serie_id')->nullable();       // serie.Cod
                        $t->string('forma_pagamento', 40)->nullable();
                        $t->text('observacoes')->nullable();
                        $t->decimal('valor_original', 15, 2)->default(0);
                        $t->decimal('valor_atual', 15, 2)->default(0);
                        $t->decimal('custo_documental', 15, 2)->default(0);
                        $t->decimal('outros_custos', 15, 2)->default(0);
                        $t->decimal('custo_total', 15, 2)->default(0);
                        $t->decimal('resultado', 15, 2)->default(0);
                        $t->unsignedSmallInteger('qtd_parcelas')->default(0);
                        $t->string('status', 15)->default('ATIVA');        // ATIVA | ENCERRADA | CANCELADA
                        // = permuta_id enquanto a venda esta ativa/encerrada, NULL quando cancelada: o unique impede duas vendas vivas
                        $t->unsignedInteger('permuta_ativa_id')->nullable()->unique();
                        $t->text('justificativa_cancelamento')->nullable();
                        $t->timestamp('cancelada_em')->nullable();
                        $t->string('usuario', 100)->nullable();
                        $t->timestamps();
                    });
                }

                if (!$s->hasTable('permuta_venda_parcelas')) {
                    $s->create('permuta_venda_parcelas', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->increments('id');
                        $t->unsignedInteger('venda_id');
                        $t->unsignedInteger('permuta_id')->index();
                        $t->unsignedInteger('comprador_id');
                        $t->unsignedSmallInteger('numero');
                        $t->date('vencimento');
                        $t->decimal('valor', 15, 2);
                        $t->unsignedInteger('fluxo_id')->nullable()->index();  // fluxo.N
                        $t->string('status', 15)->default('ABERTA');           // ABERTA | CANCELADA
                        $t->timestamps();
                        $t->unique(['venda_id', 'numero'], 'uq_permuta_parcela');
                    });
                }

                if (!$s->hasTable('permuta_documentos')) {
                    $s->create('permuta_documentos', function (Blueprint $t) {
                        $t->engine = 'InnoDB';
                        $t->increments('id');
                        $t->unsignedInteger('permuta_id')->index();
                        $t->string('tipo', 40);
                        $t->string('nome', 255);
                        $t->string('caminho', 500);
                        $t->string('observacao', 255)->nullable();
                        $t->string('usuario', 100)->nullable();
                        $t->timestamp('created_at')->useCurrent();
                    });
                }
            } catch (\Throwable $e) {
                // base inacessivel nao pode impedir as demais
                continue;
            }
        }
    }

    public function down()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                $s = Schema::connection($nome);
                foreach (['permuta_documentos', 'permuta_venda_parcelas', 'permuta_vendas', 'permuta_dados'] as $tabela) {
                    $s->dropIfExists($tabela);
                }
            } catch (\Throwable $e) {
                continue;
            }
        }
    }
}
