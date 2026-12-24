<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Estruturacao do Empreendimento: area por item da estrutura (emp_estrutura.area_construida / computavel) e vinculo do quadro de areas
 * informado com o grupo calculado (emp_areas.vinculo). So adiciona colunas, so onde faltam (SHOW COLUMNS: o servidor MySQL 5.1 nao
 * suporta o hasColumn do Laravel 12). Nada e apagado ou sobrescrito.
 */
class AddAreaEstruturaEmpreendimento extends Migration
{
    private function conexoes(): array
    {
        $lista = [];
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') === 'mysql') {
                $lista[] = $nome;
            }
        }
        return $lista;
    }

    private function falta($c, string $tabela, string $coluna): bool
    {
        return count($c->select("SHOW COLUMNS FROM `$tabela` LIKE '$coluna'")) === 0;
    }

    public function up()
    {
        foreach ($this->conexoes() as $nome) {
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('emp_estrutura') || !$s->hasTable('emp_areas')) {
                    continue;
                }
                $c = DB::connection($nome);
                if ($this->falta($c, 'emp_estrutura', 'area_construida')) {
                    $c->statement('ALTER TABLE `emp_estrutura` ADD COLUMN `area_construida` DECIMAL(14,2) NOT NULL DEFAULT 0, ADD COLUMN `computavel` TINYINT(1) NOT NULL DEFAULT 1');
                }
                if ($this->falta($c, 'emp_areas', 'vinculo')) {
                    $c->statement('ALTER TABLE `emp_areas` ADD COLUMN `vinculo` VARCHAR(15) NULL');
                }
            } catch (\Throwable $e) {
                report($e); // base inacessivel nesta maquina: segue para a proxima
            }
        }
    }

    public function down()
    {
        // Intencionalmente nao remove colunas: podem conter dados.
    }
}
