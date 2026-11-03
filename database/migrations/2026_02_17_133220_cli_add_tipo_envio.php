<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CliAddTipoEnvio extends Migration
{
    public function up()
    {
        Schema::table('cli', function (Blueprint $table) {
            $table->string('tipo_envio',100)->nullable();
        });
    }
}
