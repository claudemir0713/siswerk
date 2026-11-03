<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddReservaIdFluxo extends Migration
{
    public function up()
    {
        Schema::table('fluxo', function($table) {
            $table->integer('id_reserva')->nullable();
        });

    }

}
