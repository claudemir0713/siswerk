<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NF-e ABI emitida a partir do contrato do Comercial (com_contratos), sem passar pela unidade legada (reservas).
 * nfeabi_notas ganha contrato_id (id_reserva e id_registro passam a aceitar vazio) e os dados fiscais que o contrato
 * não tem (tipo do imóvel, matrícula, instrumento...) ficam em nfeabi_contratos. Só acrescenta; pode rodar mais de uma vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('nfeabi_notas', 'contrato_id')) {
            Schema::table('nfeabi_notas', function (Blueprint $t) {
                $t->unsignedInteger('contrato_id')->nullable()->after('id_registro')->index();
            });
        }
        Schema::table('nfeabi_notas', function (Blueprint $t) {
            $t->integer('id_reserva')->nullable()->change();
            $t->unsignedInteger('id_registro')->nullable()->change();
        });

        if (! Schema::hasTable('nfeabi_contratos')) {
            Schema::create('nfeabi_contratos', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('contrato_id')->unique();
                $t->string('tipo_imovel', 30)->nullable();
                $t->string('uso_imovel', 15)->nullable();
                $t->string('matricula', 40)->nullable();
                $t->string('inscricao_imobiliaria', 60)->nullable();
                $t->string('cib', 20)->nullable();
                $t->date('dt_contrato')->nullable();
                $t->char('tp_instrumento', 2)->nullable();
                $t->char('det_operacao', 2)->nullable();
                $t->decimal('redutor_ajuste', 15, 2)->nullable();
                $t->decimal('redutor_social', 15, 2)->nullable();
                $t->unsignedBigInteger('usuario_id')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nfeabi_contratos');
        if (Schema::hasColumn('nfeabi_notas', 'contrato_id')) {
            Schema::table('nfeabi_notas', fn (Blueprint $t) => $t->dropColumn('contrato_id'));
        }
    }
};
