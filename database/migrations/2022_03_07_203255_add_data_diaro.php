<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDataDiaro extends Migration
{
    public function up()
    {
        Schema::table('diarioObra', function($table) {
            $table->date('data')->nullable();
        });
    }

}
