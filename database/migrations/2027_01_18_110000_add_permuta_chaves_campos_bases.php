<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campos do bem em permuta (cartório, situação, referência, observações e conta de saída) e base de correção das
 * parcelas geradas na entrega das chaves. Aplica em todas as bases que já têm as tabelas do Comercial
 * (as migrations 2027_01_17 e 2027_01_18_100000 só olhavam a conexão padrão).
 */
class AddPermutaChavesCamposBases extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') { continue; }
            try {
                $s = Schema::connection($nome);
                if ($s->hasTable('com_permutas')) {
                    $s->table('com_permutas', function (Blueprint $t) use ($s) {
                        if (!$s->hasColumn('com_permutas', 'cartorio')) { $t->string('cartorio', 120)->nullable(); }
                        if (!$s->hasColumn('com_permutas', 'situacao_bem')) { $t->string('situacao_bem', 30)->nullable(); }
                        if (!$s->hasColumn('com_permutas', 'referencia')) { $t->string('referencia', 150)->nullable(); }
                        if (!$s->hasColumn('com_permutas', 'observacoes')) { $t->text('observacoes')->nullable(); }
                        if (!$s->hasColumn('com_permutas', 'conta_saida_id')) { $t->unsignedInteger('conta_saida_id')->nullable(); }
                    });
                }
                if ($s->hasTable('com_recebiveis') && !$s->hasColumn('com_recebiveis', 'base_correcao')) {
                    $s->table('com_recebiveis', function (Blueprint $t) { $t->string('base_correcao', 7)->nullable(); });
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') { continue; }
            try {
                $s = Schema::connection($nome);
                if ($s->hasTable('com_permutas')) {
                    foreach (['cartorio', 'situacao_bem', 'referencia', 'observacoes', 'conta_saida_id'] as $c) { if ($s->hasColumn('com_permutas', $c)) { $s->table('com_permutas', function (Blueprint $t) use ($c) { $t->dropColumn($c); }); } }
                }
                if ($s->hasTable('com_recebiveis') && $s->hasColumn('com_recebiveis', 'base_correcao')) { $s->table('com_recebiveis', function (Blueprint $t) { $t->dropColumn('base_correcao'); }); }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
