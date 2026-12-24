<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Financeiro, Fase 3.2 (Contas a Receber): reajuste definitivo ao lado da parcela financeira.
 *
 * ADITIVA: só acrescenta colunas NULAS a fin_receber_parcelas. valor_original, valor_devido e saldo continuam sendo o
 * espelho de com_recebiveis (e do título do fluxo); o reajuste fica ao lado, em colunas próprias, com a referência ao
 * cálculo vigente de com_reajuste_calculos (a memória de cálculo continua lá, imutável). Nada de fluxo, nada de cobrança.
 *
 * Convenção do projeto: percorre as conexões mysql e só altera onde a tabela existe e a coluna ainda não existe.
 * down() vazio (convenção do projeto): para voltar, restaurar o backup anterior à migration.
 */
class AddReajusteToFinReceberParcelas extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            $s = Schema::connection($nome);
            if (!$s->hasTable('fin_receber_parcelas') || !$s->hasTable('com_reajuste_calculos')) {
                continue;
            }
            try {
                if (!$s->hasColumn('fin_receber_parcelas', 'reajuste_calculo_id')) {
                    $s->table('fin_receber_parcelas', function (Blueprint $t) {
                        $t->unsignedInteger('reajuste_calculo_id')->nullable()->after('substituida_por');   // cálculo vigente (com_reajuste_calculos.id)
                        $t->date('reajuste_ref')->nullable()->after('reajuste_calculo_id');                  // data de referência do cálculo
                        $t->decimal('valor_atualizado', 16, 2)->nullable()->after('reajuste_ref');           // valor reajustado (informativo; não é o título do fluxo)
                        $t->decimal('correcao', 16, 2)->nullable()->after('valor_atualizado');
                        $t->decimal('juros', 16, 2)->nullable()->after('correcao');
                        $t->decimal('multa', 16, 2)->nullable()->after('juros');
                        $t->decimal('mora', 16, 2)->nullable()->after('multa');
                        $t->decimal('abatimentos', 16, 2)->nullable()->after('mora');
                        $t->decimal('saldo_atualizado', 16, 2)->nullable()->after('abatimentos');           // valor_atualizado + abatimentos - valor_quitado de hoje (0 se quitada/substituída)
                        $t->index('reajuste_calculo_id', 'fin_rec_parc_reaj_idx');
                        $t->foreign('reajuste_calculo_id', 'fin_rec_parc_fk_reaj')->references('id')->on('com_reajuste_calculos');
                    });
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
    }
}
