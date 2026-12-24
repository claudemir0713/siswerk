<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comercial e Vendas, etapa 8: comissões (beneficiários, liberação proporcional ao recebido, pagamentos com aprovação e
 * estorno), carteira de recebíveis (baixas sincronizadas do financeiro), relatórios com registro de execução e auditoria.
 * Cria tabelas com_* e acrescenta colunas nulas ou com padrão a com_comissoes e com_recebiveis. Nada legado é alterado ou excluído.
 */
class CreateComercialEtapa8Tables extends Migration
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
                if (!$s->hasTable('com_renegociacoes')) {
                    continue;
                }
                $this->criar($s);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function tabela($s, string $nome, callable $def): void
    {
        if (!$s->hasTable($nome)) {
            $s->create($nome, function (Blueprint $t) use ($def) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $def($t);
            });
        }
    }

    private function coluna($s, string $tabela, string $col, callable $def): void
    {
        if ($s->hasTable($tabela) && !$s->hasColumn($tabela, $col)) {
            $s->table($tabela, function (Blueprint $t) use ($def) { $def($t); });
        }
    }

    private function criar($s): void
    {
        $this->coluna($s, 'com_comissoes', 'base_original', function (Blueprint $t) { $t->decimal('base_original', 16, 2)->nullable(); });
        $this->coluna($s, 'com_comissoes', 'versao', function (Blueprint $t) { $t->unsignedInteger('versao')->default(1); });
        $this->coluna($s, 'com_comissoes', 'recalculada_em', function (Blueprint $t) { $t->dateTime('recalculada_em')->nullable(); });
        $this->coluna($s, 'com_recebiveis', 'data_baixa', function (Blueprint $t) { $t->date('data_baixa')->nullable(); });

        $this->tabela($s, 'com_comissao_beneficiarios', function (Blueprint $t) {
            $t->unsignedInteger('comissao_id')->index();
            $t->string('tipo', 12);                                            // CORRETOR | IMOBILIARIA | GERENTE | OUTRO
            $t->string('nome', 120);
            $t->string('documento', 20)->nullable();
            $t->decimal('percentual', 7, 4);                                   // rateio sobre a comissão (soma 100)
            $t->timestamps();
        });
        $this->tabela($s, 'com_comissao_pagamentos', function (Blueprint $t) {
            $t->unsignedInteger('comissao_id')->index();
            $t->unsignedInteger('emp_id')->index();
            $t->unsignedInteger('beneficiario_id')->index();
            $t->string('tipo', 10)->default('PAGAMENTO');                      // PAGAMENTO | ESTORNO
            $t->unsignedInteger('estorno_de')->nullable()->unique();           // um estorno por pagamento
            $t->decimal('valor', 16, 2);
            $t->string('situacao', 12)->default('SOLICITADO');                 // SOLICITADO | APROVADO | PAGO | CANCELADO
            $t->string('forma', 12)->nullable();
            $t->string('referencia', 80)->nullable();
            $t->date('pago_em')->nullable();
            $t->text('motivo')->nullable();
            $t->unsignedInteger('solicitado_por_id')->nullable();
            $t->string('solicitado_por', 100)->nullable();
            $t->unsignedInteger('aprovado_por_id')->nullable();
            $t->string('aprovado_por', 100)->nullable();
            $t->dateTime('aprovado_em')->nullable();
            $t->string('pago_por', 100)->nullable();
            $t->unsignedInteger('versao')->default(1);
            $t->timestamps();
        });
        $this->tabela($s, 'com_relatorio_execucoes', function (Blueprint $t) {
            $t->unsignedInteger('emp_id')->index();
            $t->string('tipo', 24);
            $t->string('formato', 6);                                          // TELA | CSV
            $t->text('filtros')->nullable();
            $t->unsignedInteger('linhas')->default(0);
            $t->string('hash_sha256', 64)->nullable();
            $t->unsignedInteger('usuario_id')->nullable();
            $t->string('usuario', 100)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down()
    {
        // Intencionalmente vazio: não removemos dados comerciais.
    }
}
