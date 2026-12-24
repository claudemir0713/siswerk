<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Quem ja tinha parecer_engenharia recebe parecer_arquitetura e parecer_prefeitura (ajustavel em Permissoes). Idempotente. */
class LiberaParecerArquiteturaPrefeitura extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                if (!Schema::connection($nome)->hasTable('terreno_permissoes')) {
                    continue;
                }
                $db = DB::connection($nome);
                foreach ($db->table('terreno_permissoes')->where('acao', 'parecer_engenharia')->pluck('usuario_id') as $uid) {
                    foreach (['parecer_arquitetura', 'parecer_prefeitura'] as $acao) {
                        if (!$db->table('terreno_permissoes')->where('usuario_id', $uid)->where('acao', $acao)->exists()) {
                            $db->table('terreno_permissoes')->insert(['usuario_id' => $uid, 'acao' => $acao, 'created_at' => now(), 'updated_at' => now()]);
                        }
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function down()
    {
    }
}
