<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddGrupoIdReservas extends Migration
{

    public function up()
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->integer('grupo_id')->after('Id')->nullable();
            $table->integer('grupo_id')->after('Id')->nullable();
            $table->integer('grupo_id')->after('Id')->nullable();

        });
    }

}
