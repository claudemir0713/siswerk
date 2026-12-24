<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aquisição de Terreno: modalidade "Terreno já adquirido" (regularização de um terreno que a empresa já possui).
 *
 * Só acrescenta colunas em terreno_oportunidades (InnoDB) e nada mais:
 *  - modalidade: NOVA (fluxo atual de 8 etapas) ou EXISTENTE (vínculo com um centro de custo existente + regularização).
 *    O padrão é NOVA, então todas as oportunidades que já existem continuam exatamente como estão.
 *  - reg_valor_aquisicao, reg_despesas, reg_data_aquisicao, reg_valor_fonte: valores DECLARADOS na regularização
 *    (o que a empresa afirma ter pago, e em que documento se baseia). Não geram lançamento no fluxo e não substituem
 *    terreno_pagamentos, que continua sendo só do fluxo de aquisição nova.
 *
 * Nenhuma tabela legada (fluxo, cli, ca, reservas, rec_*) é tocada. Sem unique em ca_cod: a duplicidade de vínculo é
 * barrada pelo serviço, sob trava nomeada, porque o fluxo atual também grava ca_cod e não pode ser surpreendido por um índice.
 * Convenção do projeto: percorre as conexões mysql e só age onde existe terreno_oportunidades.
 */
class AddModalidadeToTerreno extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            $s = Schema::connection($nome);
            if (!$s->hasTable('terreno_oportunidades')) {
                continue;
            }
            try {
                if (!$s->hasColumn('terreno_oportunidades', 'modalidade')) {
                    $s->table('terreno_oportunidades', function (Blueprint $t) {
                        $t->string('modalidade', 12)->default('NOVA')->after('status');       // NOVA | EXISTENTE
                        $t->decimal('reg_valor_aquisicao', 16, 2)->nullable();                  // declarado na regularização
                        $t->decimal('reg_despesas', 16, 2)->nullable();
                        $t->date('reg_data_aquisicao')->nullable();
                        $t->string('reg_valor_fonte', 120)->nullable();                         // em que se baseia o valor (escritura, contrato, financeiro...)
                        $t->index(['modalidade', 'status'], 'idx_terreno_modalidade');
                        $t->index('ca_cod', 'idx_terreno_ca_cod');
                    });
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
        // Sem desfazer automático: a coluna passa a guardar a modalidade de registros reais. Reverter é restaurar o backup.
    }
}
