<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDocumentoModeloTags extends Migration
{
    public function up()
    {
        Schema::create('documento_modelo_tags', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('tag', 250);
            $table->string('descricao', 250);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('documento_modelo_tags');
    }
}
