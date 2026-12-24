<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Plano de projetos: ordem manual das disciplinas (arrastar e soltar). Preenche a ordem atual (por id) em cada empreendimento. */
class AddOrdemEmpProjetos extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('emp_projetos') || $s->hasColumn('emp_projetos', 'ordem')) {
                    continue;
                }
                $s->table('emp_projetos', function (Blueprint $t) {
                    $t->unsignedSmallInteger('ordem')->default(0);
                });
                $db = \DB::connection($nome);
                $n = [];
                foreach ($db->table('emp_projetos')->orderBy('id')->get(['id', 'emp_id']) as $p) {
                    $n[$p->emp_id] = ($n[$p->emp_id] ?? 0) + 1;
                    $db->table('emp_projetos')->where('id', $p->id)->update(['ordem' => $n[$p->emp_id]]);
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
