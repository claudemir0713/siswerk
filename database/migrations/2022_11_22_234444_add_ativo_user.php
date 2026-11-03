<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddAtivoUser extends Migration
{
    public function up()
    {
        Schema::table('usuario', function($table) {
            $table->string('ativo',1)->default('S');
        });
    }
    public function down()
    {
        //
    }
}

