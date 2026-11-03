<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bot de compras no Telegram. Fica no banco de acesso porque a conversa comeca
 * antes de se saber a obra (e portanto a base).
 *
 * users.telefone: celular liberado para usar o bot (so digitos).
 * users.telegram_id: preenchido quando a pessoa compartilha o numero no bot.
 * users.avisos_compra: recebe no Telegram as solicitacoes novas.
 */
class CreateBotComprasTables extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('telefone', 20)->nullable()->after('email');
            $table->unsignedBigInteger('telegram_id')->nullable()->unique()->after('telefone');
            $table->boolean('avisos_compra')->default(false)->after('telegram_id');
        });

        Schema::create('bot_compras_conversas', function (Blueprint $table) {
            $table->unsignedBigInteger('chat_id')->primary();
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->string('estado', 20)->nullable();
            $table->text('rascunho')->nullable();
            $table->unsignedBigInteger('ultimo_update_id')->default(0);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('bot_compras_conversas');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['telegram_id']);
            $table->dropColumn(['telefone', 'telegram_id', 'avisos_compra']);
        });
    }
}
