<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatUsuarioBase extends Migration
{
    public function up()
    {
        Schema::create('usuario_base', function (Blueprint $table) {
            $table->id();
            $table->integer('usuario_id')->index();
            $table->integer('base_id')->index();
            $table->string('base',255)->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('usuario_base');
    }
}
