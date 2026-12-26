<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Comercial\ComLegadoContratoService;
use App\Services\Terreno\TerrenoException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;

/**
 * Contratos da base histórica: gera, a partir das vendas do cadastro antigo, os contratos do novo processo comercial.
 *
 * Passo a passo na base oficial (cada passo pode ser repetido; nada do cadastro antigo nem do fluxo é alterado):
 *   1. php artisan comercial:contratos-legado {base} {emp} simular --csv=simulacao.csv   (não grava; lista prontas e pendentes)
 *   2. corrigir no cadastro antigo o que estiver pendente e simular de novo
 *   3. php artisan comercial:contratos-legado {base} {emp} gerar                        (pede confirmação; --confirmar pula)
 *   4. php artisan comercial:contratos-legado {base} {emp} conferir                     (contratos x origem x financeiro)
 *   desfazer um contrato sem movimento: ... desfazer --contrato=ID --motivo="..."
 *
 * {base} é a conexão da empresa (ex.: financeiro); {emp} é o id do empreendimento (emp_empreendimentos.id) ou "todos".
 * --usuario=ID registra quem executou (padrão: o primeiro administrador do Comercial em COM_ADMINS).
 */
class ComercialContratosLegado extends Command
{
    protected $signature = 'comercial:contratos-legado {base : Conexão da empresa} {emp : Id do empreendimento ou "todos"} {acao=simular : simular | gerar | conferir | desfazer}
        {--reserva=* : Só estas reservas principais (gerar)} {--valor=* : Valor da permuta de venda sem títulos e sem valor, no formato RESERVA=VALOR (ex.: 338=3788228.00); exige --reserva} {--contrato= : Contrato a desfazer} {--motivo= : Motivo (desfazer)}
        {--usuario= : Id do usuário que executa} {--csv= : Grava a simulação em CSV (simular)} {--confirmar : Não pergunta antes de gerar ou desfazer}';
    protected $description = 'Gera os contratos das vendas do cadastro antigo no novo processo comercial (simular, gerar, conferir, desfazer)';

    public function handle(ComLegadoContratoService $svc): int
    {
        $base = (string) $this->argument('base');
        if (!\App\Support\BaseEmpresa::valida($base)) { $this->error('Base inválida.'); return 1; }
        session(['base' => $base]);
        $uid = (int) ($this->option('usuario') ?: (config('comercial.administradores')[0] ?? 0));
        $u = $uid ? User::find($uid) : null;
        if (!$u) { $this->error('Informe --usuario=ID (usuário existente) ou configure COM_ADMINS.'); return 1; }
        Auth::setUser($u);
        \App\Services\Comercial\ComPermissao::limpar();

        $emps = $this->argument('emp') === 'todos'
            ? \Illuminate\Support\Facades\DB::connection($base)->table('emp_empreendimentos')->where('ca_cod', '>', 0)->where('status', '<>', 'CANCELADO')->orderBy('id')->pluck('id')->all()
            : [(int) $this->argument('emp')];
        $acao = (string) $this->argument('acao');
        $erro = 0;
        foreach ($emps as $emp) {
            try {
                $erro = max($erro, $this->executar($svc, (int) $emp, $acao));
            } catch (TerrenoException $e) {
                $this->error('Empreendimento ' . $emp . ': ' . implode(' ', $e->erros()));
                $erro = 1;
            }
        }
        return $erro;
    }

    private function executar(ComLegadoContratoService $svc, int $emp, string $acao): int
    {
        switch ($acao) {
            case 'simular':
                $a = $svc->analisar($emp);
                $this->resumo($a);
                if ($this->option('csv')) { $this->csv($a, (string) $this->option('csv')); }
                return 0;
            case 'gerar':
                $valores = [];
                foreach ((array) $this->option('valor') as $par) {
                    if (!preg_match('/^(\d+)=(\d+(?:[.,]\d{1,2})?)$/', trim($par), $m)) { $this->error('Use --valor=RESERVA=VALOR (ex.: 338=3788228.00).'); return 1; }
                    $valores[(int) $m[1]] = (float) str_replace(',', '.', $m[2]);
                }
                if ($valores && array_diff(array_keys($valores), array_map('intval', (array) $this->option('reserva')))) { $this->error('Toda reserva com --valor precisa estar também em --reserva.'); return 1; }
                if ($valores) {   // simula já com os valores, para mostrar o que vai ser gerado
                    $this->resumo($svc->analisar($emp, $valores));
                    if (!$this->option('confirmar') && !$this->confirm('Gerar a(s) reserva(s) ' . implode(', ', (array) $this->option('reserva')) . '?')) { $this->warn('Cancelado.'); return 1; }
                    $r = $svc->gerar($emp, (array) $this->option('reserva'), $valores);
                    foreach ($r['gerados'] as $g) { $this->line('  <info>OK</info> ' . $g['numero'] . '  unidade ' . $g['unidades'] . '  R$ ' . number_format($g['preco'], 2, ',', '.')); }
                    foreach ($r['falhas'] as $f) { $this->line('  <error>FALHA</error> unidade ' . $f['unidades'] . ': ' . $f['motivo']); }
                    $this->info($r['message']);
                    return $r['falhas'] ? 1 : 0;
                }
                $a = $svc->analisar($emp);
                $this->resumo($a);
                if (!$a['totais']['prontas']) { $this->info('Nada a gerar.'); return 0; }
                if (!$this->option('confirmar') && !$this->confirm('Gerar ' . ($this->option('reserva') ? count($this->option('reserva')) : $a['totais']['prontas']) . ' contrato(s) no empreendimento ' . $a['empreendimento']['nome'] . '?')) { $this->warn('Cancelado.'); return 1; }
                $r = $svc->gerar($emp, (array) $this->option('reserva'));
                foreach ($r['gerados'] as $g) { $this->line('  <info>OK</info> ' . $g['numero'] . '  unidade ' . $g['unidades'] . '  R$ ' . number_format($g['preco'], 2, ',', '.') . '  ' . $g['parcelas'] . ' parcela(s), ' . $g['pagas'] . ' paga(s)'); }
                foreach ($r['falhas'] as $f) { $this->line('  <error>FALHA</error> unidade ' . $f['unidades'] . ': ' . $f['motivo']); }
                $this->info($r['message']);
                return $r['falhas'] ? 1 : 0;
            case 'conferir':
                $r = $svc->conferir($emp);
                $this->table(['Nível', 'Contrato', 'Mensagem'], array_map(function ($i) { return [$i['nivel'], $i['contrato'], $i['mensagem']]; }, $r['itens']));
                return collect($r['itens'])->contains('nivel', 'ERRO') ? 1 : 0;
            case 'desfazer':
                $cid = (int) $this->option('contrato');
                if (!$cid) { $this->error('Informe --contrato=ID.'); return 1; }
                if (!$this->option('confirmar') && !$this->confirm('Desfazer o contrato ' . $cid . '?')) { $this->warn('Cancelado.'); return 1; }
                $this->info($svc->desfazer($emp, $cid, $this->option('motivo'))['message']);
                return 0;
        }
        $this->error('Ação inválida: use simular, gerar, conferir ou desfazer.');
        return 1;
    }

    private function resumo(array $a): void
    {
        $t = $a['totais']; $e = $a['empreendimento'];
        $this->line('');
        $this->info($e['codigo'] . ' ' . $e['nome'] . ' (centro de custo ' . $e['ca_cod'] . ')' . ($a['preparado'] ? '' : '  [base sem a migration 2027_01_19_100000]'));
        $this->line('Vendas: ' . $t['vendas'] . ' | prontas: ' . $t['prontas'] . ' (R$ ' . number_format($t['valor_prontas'], 2, ',', '.') . ') | pendentes: ' . $t['pendentes'] . ' | já geradas: ' . $t['geradas']);
        $this->table(['Unidade(s)', 'Comprador', 'Valor', 'Títulos', 'Situação', 'Motivo / aviso'], array_map(function ($v) {
            $nomes = implode(', ', array_filter(array_column($v['clientes'], 'nome')));
            $motivo = $v['status'] === 'GERADA' ? $v['contrato']['numero'] : implode(' ', $v['pendencias'] ?: $v['avisos']);
            return [implode(' + ', $v['unidades']), mb_strimwidth($nomes, 0, 28, '…'), number_format($v['preco'], 2, ',', '.'), $v['titulos'] . ' (' . number_format($v['soma_titulos'], 2, ',', '.') . ')', $v['status'], mb_strimwidth($motivo, 0, 110, '…')];
        }, $a['vendas']));
        foreach ($a['observacoes'] as $o) { $this->comment('Obs.: ' . $o); }
    }

    private function csv(array $a, string $arquivo): void
    {
        $f = fopen($arquivo, 'w');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, ['reserva', 'unidades', 'comprador', 'data_venda', 'valor_negociado', 'titulos', 'soma_titulos', 'pagos', 'recebido', 'situacao', 'contrato', 'pendencias', 'avisos'], ';');
        foreach ($a['vendas'] as $v) {
            fputcsv($f, [$v['reserva_id'], implode(' + ', $v['unidades']), implode(', ', array_filter(array_column($v['clientes'], 'nome'))), $v['data_venda'], number_format($v['preco'], 2, ',', ''), $v['titulos'], number_format($v['soma_titulos'], 2, ',', ''), $v['pagos'], number_format($v['recebido'], 2, ',', ''),
                $v['status'], $v['contrato']['numero'] ?? '', implode(' | ', $v['pendencias']), implode(' | ', $v['avisos'])], ';');
        }
        fclose($f);
        $this->info('Simulação gravada em ' . $arquivo);
    }
}
