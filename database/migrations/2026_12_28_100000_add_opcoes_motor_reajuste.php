<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Opções do motor de reajuste por contrato, em com_reajuste_regras. Só ADICIONA colunas, todas com padrão que preserva o comportamento
 * anterior (e a regra sem a coluna continua funcionando: o motor assume o padrão). Não altera linhas existentes.
 *  - piso_zero:          meses de variação negativa pós-chaves não deflacionam (0 = aplica o índice como publicado).
 *  - transicao_pos_chaves: VENCIMENTO | COBRANCA (config comercial.transicoes_pos_chaves).
 *  - janela_fase2:        DEFASADA | NIVEL_EVENTO (config comercial.janelas_fase2).
 *  - mora_modalidade:     SIMPLES | COMPOSTA.
 *  - corrige_futuras:     1 = parcelas a vencer também são corrigidas até a data de referência (sem multa/mora).
 * Convenção do projeto: rode sempre com --path (nunca migrate geral).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->bases() as $con) {
            $s = Schema::connection($con);
            if (!$s->hasTable('com_reajuste_regras')) { continue; }
            $s->table('com_reajuste_regras', function (Blueprint $t) use ($s) {
                if (!$s->hasColumn('com_reajuste_regras', 'piso_zero')) { $t->unsignedTinyInteger('piso_zero')->default(0); }
                if (!$s->hasColumn('com_reajuste_regras', 'transicao_pos_chaves')) { $t->string('transicao_pos_chaves', 12)->default('VENCIMENTO'); }
                if (!$s->hasColumn('com_reajuste_regras', 'janela_fase2')) { $t->string('janela_fase2', 14)->default('DEFASADA'); }
                if (!$s->hasColumn('com_reajuste_regras', 'mora_modalidade')) { $t->string('mora_modalidade', 8)->default('SIMPLES'); }
                if (!$s->hasColumn('com_reajuste_regras', 'corrige_futuras')) { $t->unsignedTinyInteger('corrige_futuras')->default(0); }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->bases() as $con) {
            $s = Schema::connection($con);
            if (!$s->hasTable('com_reajuste_regras')) { continue; }
            foreach (['piso_zero', 'transicao_pos_chaves', 'janela_fase2', 'mora_modalidade', 'corrige_futuras'] as $c) { if ($s->hasColumn('com_reajuste_regras', $c)) { $s->table('com_reajuste_regras', function (Blueprint $t) use ($c) { $t->dropColumn($c); }); } }
        }
    }

    private function bases(): array
    {
        return array_keys(array_filter((array) config('database.connections'), function ($c) { return ($c['driver'] ?? '') === 'mysql' && !empty($c['database']); }));
    }
};
