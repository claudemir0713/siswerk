<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mês a partir do qual a parcela é corrigida pelo próprio índice (parcelas geradas na entrega das chaves). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('com_recebiveis') && !Schema::hasColumn('com_recebiveis', 'base_correcao')) {
            Schema::table('com_recebiveis', function (Blueprint $t) { $t->string('base_correcao', 7)->nullable(); });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('com_recebiveis') && Schema::hasColumn('com_recebiveis', 'base_correcao')) {
            Schema::table('com_recebiveis', function (Blueprint $t) { $t->dropColumn('base_correcao'); });
        }
    }
};
