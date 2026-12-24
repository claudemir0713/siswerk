<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** NF-e ABI: eventos registrados na SEFAZ (cancelamento). Pode rodar mais de uma vez. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nfeabi_eventos')) return;

        Schema::create('nfeabi_eventos', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('id_nota')->index();
            $t->char('tipo', 6);
            $t->string('justificativa', 255);
            $t->string('protocolo', 20)->nullable();
            $t->string('cstat', 4);
            $t->mediumText('xml');
            $t->unsignedBigInteger('usuario_id')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nfeabi_eventos');
    }
};
