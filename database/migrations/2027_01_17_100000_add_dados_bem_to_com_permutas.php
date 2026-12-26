<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Dados do bem recebido em permuta como na tela financeira da unidade (cartório, situação, referência, observações e conta de saída). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('com_permutas')) { return; }
        Schema::table('com_permutas', function (Blueprint $t) {
            if (!Schema::hasColumn('com_permutas', 'cartorio')) { $t->string('cartorio', 120)->nullable(); }
            if (!Schema::hasColumn('com_permutas', 'situacao_bem')) { $t->string('situacao_bem', 30)->nullable(); }
            if (!Schema::hasColumn('com_permutas', 'referencia')) { $t->string('referencia', 150)->nullable(); }
            if (!Schema::hasColumn('com_permutas', 'observacoes')) { $t->text('observacoes')->nullable(); }
            if (!Schema::hasColumn('com_permutas', 'conta_saida_id')) { $t->unsignedInteger('conta_saida_id')->nullable(); }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('com_permutas')) { return; }
        Schema::table('com_permutas', function (Blueprint $t) {
            foreach (['cartorio', 'situacao_bem', 'referencia', 'observacoes', 'conta_saida_id'] as $c) { if (Schema::hasColumn('com_permutas', $c)) { $t->dropColumn($c); } }
        });
    }
};
