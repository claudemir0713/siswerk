<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCubFluxo extends Migration
{

    public function up()
    {
        Schema::table('fluxo', function (Blueprint $table) {
            $table->double('valor_do_cub')->nullable();
            $table->double('valor_em_cub')->nullable();
        });
    }

}
