<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anexos (imagens) dos itens da solicitacao de compra. A tabela aceita varios
 * arquivos por item; hoje a tela e o controller permitem apenas uma imagem.
 * O arquivo fica no disco privado `local` (storage/app), nunca em public.
 */
class CreateSolicitacaoCompraItemAnexosTable extends Migration
{
    public function up()
    {
        Schema::create('solicitacao_compra_item_anexos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('solicitacao_compra_item_id');
            $table->string('disco', 30)->default('local');
            $table->string('caminho', 255);
            $table->string('nome_original', 255)->nullable();
            $table->string('mime', 60);
            $table->unsignedInteger('tamanho');
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->timestamps();

            $table->foreign('solicitacao_compra_item_id', 'fk_scia_item')
                ->references('id')
                ->on('solicitacao_compra_items')
                ->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::dropIfExists('solicitacao_compra_item_anexos');
    }
}
