<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Registra em runtime a conexao das bases cadastradas em `bases` que nao estao em
 * config/database.php (bases criadas pela rotina "Criar nova base").
 * O nome da conexao e o proprio nome do banco (`bases.base`).
 */
class ConexoesBases
{
    public static function registrar(): void
    {
        try {
            $nomes = DB::connection(config('database.default'))->table('bases')->pluck('base')->all();
        } catch (\Throwable $e) {
            return;
        }
        $modelo = config('database.connections.schmitt');
        if (!$modelo) return;

        foreach ($nomes as $nome) {
            if (!is_string($nome) || !preg_match('/^[a-z][a-z0-9_]{2,47}$/', $nome)) continue;
            if (config('database.connections.' . $nome)) continue;
            config(['database.connections.' . $nome => array_merge($modelo, ['database' => $nome])]);
        }
    }
}
