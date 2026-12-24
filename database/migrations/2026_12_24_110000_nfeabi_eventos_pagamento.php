<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** NF-e ABI: evento de pagamento de parcela (112310), um por título recebido. Pode rodar mais de uma vez. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nfeabi_eventos', function (Blueprint $t) {
            if (! Schema::hasColumn('nfeabi_eventos', 'id_fluxo')) $t->unsignedInteger('id_fluxo')->nullable()->index()->after('tipo');
            if (! Schema::hasColumn('nfeabi_eventos', 'sequencia')) $t->unsignedSmallInteger('sequencia')->nullable()->after('id_fluxo');
            if (! Schema::hasColumn('nfeabi_eventos', 'valor')) $t->decimal('valor', 15, 2)->nullable()->after('sequencia');
            $t->string('justificativa', 255)->nullable()->change();
        });
        // um evento de pagamento por título: dois cliques não informam a mesma parcela duas vezes
        if (! collect(Schema::getIndexes('nfeabi_eventos'))->contains('name', 'nfeabi_eventos_tipo_fluxo_unique')) {
            Schema::table('nfeabi_eventos', fn (Blueprint $t) => $t->unique(['id_nota', 'tipo', 'id_fluxo'], 'nfeabi_eventos_tipo_fluxo_unique'));
        }
        Schema::table('nfeabi_config', function (Blueprint $t) {
            if (! Schema::hasColumn('nfeabi_config', 'pag_cst')) $t->string('pag_cst', 3)->nullable()->after('reducao');
            if (! Schema::hasColumn('nfeabi_config', 'pag_cclasstrib')) $t->string('pag_cclasstrib', 6)->nullable()->after('pag_cst');
        });
    }

    public function down(): void
    {
        Schema::table('nfeabi_eventos', function (Blueprint $t) {
            if (collect(Schema::getIndexes('nfeabi_eventos'))->contains('name', 'nfeabi_eventos_tipo_fluxo_unique')) $t->dropUnique('nfeabi_eventos_tipo_fluxo_unique');
            foreach (['id_fluxo', 'sequencia', 'valor'] as $c) if (Schema::hasColumn('nfeabi_eventos', $c)) $t->dropColumn($c);
        });
        Schema::table('nfeabi_config', function (Blueprint $t) {
            foreach (['pag_cst', 'pag_cclasstrib'] as $c) if (Schema::hasColumn('nfeabi_config', $c)) $t->dropColumn($c);
        });
    }
};
