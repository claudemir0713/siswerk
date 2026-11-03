<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFaturaFluxo extends Migration
{

    public function up()
    {
        Schema::table('fluxo', function (Blueprint $table) {
            $table->string('nr_fatura')->index()->nullable();
        });
    }

}
