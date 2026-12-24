<?php

namespace App\Console\Commands;

use App\Services\Financeiro\FinConferenciaImportador;
use App\Support\BaseEmpresa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Importa para a Conferência Financeira as divergências do cadastro legado (CUB, residual de baixa, cliente divergente).
 * Lê o legado e grava SÓ em fin_conferencia*. Sem --gravar apenas simula (nada é escrito). Idempotente.
 * Uso: php artisan fin:conferencia-importar {base} [--gravar]
 */
class FinConferenciaImportar extends Command
{
    protected $signature = 'fin:conferencia-importar {base : Nome da base/empresa} {--gravar : Grava as pendências (sem isto só simula)}';
    protected $description = 'Importa as divergências do cadastro legado para a Conferência Financeira (só grava com --gravar)';

    public function handle(): int
    {
        $base = (string) $this->argument('base');
        if (!BaseEmpresa::valida($base)) { $this->error('Base inválida.'); return 1; }
        $db = DB::connection($base);
        if (!$db->getSchemaBuilder()->hasTable('fin_conferencias')) { $this->error('As tabelas fin_conferencia* não existem nesta base. Rode a migration com --path antes.'); return 1; }
        $r = (new FinConferenciaImportador($db, 'Importação (artisan)'))->importar((bool) $this->option('gravar'));
        $this->table(['Chave', 'Tipo', 'Ação', 'Parcelas', 'Diferença', 'Histórico', 'Documentos'], array_map(function ($i) {
            return [$i['chave'], $i['tipo'], $i['acao'], $i['parcelas'], number_format($i['diferenca'], 2, ',', '.'), $i['historico'], $i['documentos']];
        }, $r['itens']));
        $t = $r['totais'];
        $this->info(($r['gravou'] ? 'Gravado' : 'Simulação (nada gravado)') . ': ' . $t['a_criar'] . ' a criar, ' . $t['ja_existentes'] . ' já existente(s); ' . $t['parcelas'] . ' parcela(s), ' . $t['historico'] . ' registro(s) de histórico, ' . $t['documentos'] . ' documento(s).');
        return 0;
    }
}
