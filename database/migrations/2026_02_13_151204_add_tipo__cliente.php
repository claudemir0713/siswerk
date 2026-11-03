<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTipoCliente extends Migration
{
    public function up()
    {
        Schema::table('Cli', function (Blueprint $table) {
            $table->string('tipo_cli',1)->after('profissao_empresa')->default('F');
        });
    }
}
