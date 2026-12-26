<?php

namespace App\Services\Comercial;

use App\Services\Financeiro\FinReceberService;
use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Renegociações do contrato ATIVO: reparcelamento, antecipação, carência e quitação com desconto.
 *
 * Fluxo: SIMULADA (cálculo em centavos, comparativo antes × depois e hash congelados) -> AGUARDA_APROVACAO -> APROVADA
 * (alçada, segregação de funções) -> termo/aditivo (versão imutável em com_contrato_versoes, tipo ADITIVO) + termo assinado
 * anexado (SHA-256) -> APLICADA.
 *
 * A aplicação SUBSTITUI o fluxo de forma controlada e idempotente: os recebíveis antigos nunca são apagados (ficam
 * SUBSTITUIDA, ligados à renegociação) e o título legado correspondente em `fluxo` é neutralizado (Valor 0, Doc "Renegociado"),
 * com a fotografia do título guardada em com_reneg_parcelas; os novos recebíveis/títulos nascem com chave R{reneg}-{n}.
 * Só entra na renegociação parcela ABERTA, sem recebimento e com título em aberto no financeiro. Valores já recebidos não
 * são tocados. Parcela com reajuste definitivo VIGENTE (com_reajuste_calculos) entra pelo SALDO ATUALIZADO (valor atualizado - recebido), com os encargos do reajuste
 * já incluídos; a aplicação definitiva só vale com o reajuste RECONCILIADO com o título do financeiro (o título do fluxo igual ao valor atualizado,
 * ou sem diferença a cobrar). Enquanto o título não for atualizado (integração financeira), a simulação e a aprovação seguem, mas aplicar é bloqueado.
 */
class ComRenegociacaoService extends ComBase
{
    // ------------------------------------------------------------------ utilitários

    private function c($v): int { return (int) round(((float) $v) * 100); }
    private function r($c): float { return round($c / 100, 2); }
    private function nome(string $sit): string { return mb_strtolower(config('comercial.situacoes_renegociacao')[$sit] ?? $sit); }

    private function reneg(int $empId, int $id, bool $lock = false)
    {
        $q = $this->db()->table('com_renegociacoes')->where('id', $id)->where('emp_id', $empId);
        $x = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$x) { throw new TerrenoException('Renegociação não encontrada.', 404); }
        return $x;
    }

    private function numero(int $empId): string
    {
        $n = (int) $this->db()->table('com_renegociacoes')->where('emp_id', $empId)->count() + 1;
        do { $num = 'RNG-' . $empId . '-' . str_pad((string) $n++, 5, '0', STR_PAD_LEFT); } while ($this->db()->table('com_renegociacoes')->where('numero', $num)->exists());
        return $num;
    }

    private function contratoAtivo(int $empId, int $cid, bool $lock = false)
    {
        $q = $this->db()->table('com_contratos')->where('id', $cid)->where('emp_id', $empId);
        $c = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$c) { throw new TerrenoException('Contrato não encontrado.', 404); }
        if ($c->situacao !== 'ATIVO') { throw new TerrenoException('Só contratos ativos podem ser renegociados (situação atual: ' . mb_strtolower(config('comercial.situacoes_contrato')[$c->situacao] ?? $c->situacao) . ').'); }
        return $c;
    }

    /** Recebíveis do contrato que podem entrar numa renegociação, com o motivo quando não podem. */
    public function elegiveis(int $contratoId, ?int $ignorarReneg = null): array
    {
        $db = $this->db();
        $recs = $db->table('com_recebiveis')->where('contrato_id', $contratoId)->where('situacao', 'ABERTA')->orderBy('vencimento')->orderBy('ordem')->get();
        if ($recs->isEmpty()) { return []; }
        $fl = FluxoPonte::de($db)->titulos($recs->pluck('fluxo_n')->filter()->all(), ['N', 'Valor', 'DataPagto']);
        $vivas = config('comercial.renegociacoes_vivas');
        $q = $db->table('com_reneg_parcelas as p')->join('com_renegociacoes as g', 'g.id', '=', 'p.reneg_id')->where('p.lado', 'ANTES')->whereIn('g.situacao', $vivas)->whereIn('p.recebivel_id', $recs->pluck('id')->all());
        if ($ignorarReneg) { $q->where('g.id', '<>', $ignorarReneg); }
        $emUso = $q->pluck('g.numero', 'p.recebivel_id')->all();
        $calcs = $db->table('com_reajuste_calculos')->where('contrato_id', $contratoId)->where('vigente', 1)->get()->keyBy('recebivel_id');
        $out = [];
        foreach ($recs as $x) {
            $motivo = null;
            if ($x->tipo === 'PERMUTA') { $motivo = 'Parcela de permuta (não financeira).'; }
            elseif ((float) $x->valor_recebido > 0.004) { $motivo = 'Já tem recebimento parcial.'; }
            elseif (!$x->fluxo_n || !isset($fl[$x->fluxo_n])) { $motivo = 'Sem título no financeiro.'; }
            elseif ($fl[$x->fluxo_n]->DataPagto) { $motivo = 'Título já baixado no financeiro.'; }
            elseif (!$this->tituloConfere((float) $fl[$x->fluxo_n]->Valor, (float) $x->valor_original, $calcs->get($x->id))) { $motivo = 'Valor do título difere do recebível.'; }
            elseif (isset($emUso[$x->id])) { $motivo = 'Já está na renegociação ' . $emUso[$x->id] . '.'; }
            $cl = $calcs->get($x->id); $orig = round((float) $x->valor_original, 2); $valor = $orig; $rea = null;
            if ($cl) {
                $valor = $this->saldoAtualizado($x, $cl); $tit = ($x->fluxo_n && isset($fl[$x->fluxo_n])) ? (float) $fl[$x->fluxo_n]->Valor : null;
                $rea = ['calculo_id' => (int) $cl->id, 'data_referencia' => $cl->data_referencia, 'valor_atualizado' => round((float) $cl->valor_atualizado, 2), 'encargos' => round((float) $cl->valor_atualizado - $orig, 2), 'reconciliado' => $this->reconciliado((float) $cl->valor_atualizado, $orig, $tit)];
            }
            $out[] = ['id' => (int) $x->id, 'ordem' => (int) $x->ordem, 'tipo' => $x->tipo, 'vencimento' => $x->vencimento, 'valor' => $valor, 'valor_original' => $orig, 'reajuste' => $rea, 'indice' => $x->indice, 'fluxo_n' => $x->fluxo_n ? (int) $x->fluxo_n : null, 'motivo' => $motivo];
        }
        return $out;
    }

    /** Saldo atualizado da parcela: valor reajustado vigente (liquido dos abatimentos do calculo) + abatimentos - recebido de hoje, nunca negativo. */
    private function saldoAtualizado($rec, $calc): float
    {
        return round(max(0, (float) $calc->valor_atualizado + (float) $calc->abatimentos - (float) $rec->valor_recebido), 2);
    }

    /** O titulo do fluxo confere com o recebivel: igual ao valor original, ou (reajuste vigente ja refletido no titulo) igual ao valor atualizado. */
    private function tituloConfere(float $titulo, float $original, $calc): bool
    {
        return abs($titulo - $original) <= 0.004 || ($calc && abs($titulo - (float) $calc->valor_atualizado) <= 0.004);
    }

    /** Reconciliado = nao ha nada a atualizar no titulo (valor atualizado = original) ou o titulo do fluxo ja esta com o valor atualizado. */
    private function reconciliado(float $atualizado, float $original, ?float $titulo): bool
    {
        return abs($atualizado - $original) <= 0.004 || ($titulo !== null && abs($atualizado - $titulo) <= 0.004);
    }

    /** Bloqueia a aplicacao definitiva enquanto o reajuste de alguma parcela nao estiver reconciliado com o titulo do financeiro. Roda ANTES de gravar no legado. */
    private function exigirReajusteReconciliado($x): void
    {
        $db = $this->db(); $p = [];
        foreach ($db->table('com_reneg_parcelas')->where('reneg_id', $x->id)->where('lado', 'ANTES')->orderBy('id')->get() as $a) {
            $r = $db->table('com_recebiveis')->where('id', $a->recebivel_id)->first();
            $cl = $r ? $db->table('com_reajuste_calculos')->where('recebivel_id', $r->id)->where('vigente', 1)->first() : null;
            if (!$cl) { continue; }
            $fl = $r->fluxo_n ? FluxoPonte::de($db)->titulo((int) $r->fluxo_n) : null;
            if (!$this->reconciliado((float) $cl->valor_atualizado, (float) $r->valor_original, $fl ? (float) $fl->Valor : null)) {
                $p[] = 'Parcela ' . $a->ordem . ': reajuste vigente de R$ ' . number_format((float) $cl->valor_atualizado, 2, ',', '.') . ' (original R$ ' . number_format((float) $r->valor_original, 2, ',', '.') . ') e título do financeiro em R$ ' . number_format($fl ? (float) $fl->Valor : 0, 2, ',', '.') . '.';
            }
        }
        if ($p) { throw new TerrenoException(array_merge(['Aplicação bloqueada: o reajuste das parcelas abaixo ainda não foi reconciliado com o título do financeiro (a atualização do título é feita na integração financeira):'], $p)); }
    }

    // ------------------------------------------------------------------ cálculo

    private function data(string $d): Carbon { return Carbon::createFromFormat('Y-m-d', $d)->startOfDay(); }

    /**
     * Calcula ANTES e DEPOIS em centavos. Devolve ['params','antes','depois','desconto','acrescimos'].
     * ANTES = recebíveis selecionados (elegíveis). DEPOIS = parcelas novas (tipo, vencimento, valor em centavos).
     */
    private function calcular(string $tipo, array $in, array $elegiveis): array
    {
        $cfg = config('comercial'); $erros = [];
        $base = (string) ($in['data_base'] ?? date('Y-m-d'));
        if (!$this->dataValida($base)) { throw new TerrenoException('Data-base inválida.'); }
        $ids = array_values(array_unique(array_map('intval', (array) ($in['recebiveis'] ?? []))));
        $por = []; foreach ($elegiveis as $e) { $por[$e['id']] = $e; }
        if ($tipo === 'QUITACAO') {
            $ids = array_values(array_map(function ($e) { return $e['id']; }, array_filter($elegiveis, function ($e) { return $e['tipo'] !== 'PERMUTA'; })));
            $bloq = array_filter($elegiveis, function ($e) { return $e['tipo'] !== 'PERMUTA' && $e['motivo']; });
            if ($bloq) { throw new TerrenoException(array_merge(['A quitação precisa abranger todo o saldo em aberto, mas há parcelas que não podem ser renegociadas:'], array_map(function ($e) { return 'Parcela ' . $e['ordem'] . ': ' . $e['motivo']; }, $bloq))); }
        }
        if (!$ids) { throw new TerrenoException('Selecione ao menos uma parcela.'); }
        $antes = [];
        foreach ($ids as $id) {
            if (!isset($por[$id])) { throw new TerrenoException('Parcela inexistente ou não está em aberto no contrato.'); }
            if ($por[$id]['motivo']) { throw new TerrenoException('A parcela ' . $por[$id]['ordem'] . ' não pode ser renegociada: ' . $por[$id]['motivo']); }
            $antes[] = ['recebivel_id' => $id, 'ordem' => $por[$id]['ordem'], 'tipo' => $por[$id]['tipo'], 'vencimento' => $por[$id]['vencimento'], 'c' => $this->c($por[$id]['valor']), 'indice' => $por[$id]['indice'], 'fluxo_n' => $por[$id]['fluxo_n']];
        }
        usort($antes, function ($a, $b) { return strcmp((string) $a['vencimento'], (string) $b['vencimento']) ?: $a['ordem'] <=> $b['ordem']; });
        $saldo = array_sum(array_column($antes, 'c'));
        $depois = []; $desc = 0; $acres = 0; $p = ['data_base' => $base];
        $rj = [];
        foreach ($antes as $a) { $rx = $por[$a['recebivel_id']]['reajuste'] ?? null; if ($rx) { $rj[] = ['recebivel_id' => $a['recebivel_id'], 'calculo_id' => $rx['calculo_id'], 'valor_original' => $por[$a['recebivel_id']]['valor_original'], 'valor_atualizado' => $rx['valor_atualizado'], 'encargos' => $rx['encargos']]; } }
        if ($rj) { $p['reajuste'] = $rj; }

        if ($tipo === 'REPARCELAMENTO') {
            $n = (int) ($in['n_parcelas'] ?? 0); $per = (int) ($in['periodicidade'] ?? 1); $pv = (string) ($in['primeiro_vencimento'] ?? '');
            $i = $this->num($in['juros_mensal_pct'] ?? 0) / 100; $enc = $this->c(max(0, $this->num($in['encargos'] ?? 0)));
            if ($n < 1 || $n > $cfg['reneg_max_parcelas']) { $erros[] = 'Número de parcelas entre 1 e ' . $cfg['reneg_max_parcelas'] . '.'; }
            if ($per < 1 || $per > 12) { $erros[] = 'Periodicidade entre 1 e 12 meses.'; }
            if (!$this->dataValida($pv) || $pv < $base) { $erros[] = 'Informe o primeiro vencimento (válido e não anterior à data-base).'; }
            if ($i < 0 || $i > 0.2) { $erros[] = 'Juros mensais entre 0 e 20%.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $total = $saldo + $enc; $acres = $enc;
            $pmt = $i > 0 ? (int) round($total * $i / (1 - pow(1 + $i, -$n))) : (int) floor($total / $n);
            $rest = $total; $d0 = $this->data($pv);
            for ($k = 0; $k < $n; $k++) {
                $jur = $i > 0 ? (int) round($rest * $i) : 0;
                $v = $k === $n - 1 ? $rest + $jur : ($i > 0 ? $pmt : $pmt);
                if ($i == 0 && $k === $n - 1) { $v = $rest; }
                if ($v <= 0) { throw new TerrenoException('Parcelas calculadas inválidas: revise o número de parcelas.'); }
                $rest = $rest + $jur - $v; $acres += $jur;
                $depois[] = ['tipo' => 'RENEGOCIADA', 'vencimento' => $d0->copy()->addMonthsNoOverflow($k * $per)->format('Y-m-d'), 'c' => $v, 'indice' => null];
            }
            $p += ['n_parcelas' => $n, 'periodicidade' => $per, 'primeiro_vencimento' => $pv, 'juros_mensal_pct' => round($i * 100, 4), 'encargos' => $this->r($enc)];
        } elseif ($tipo === 'CARENCIA') {
            $m = (int) ($in['meses'] ?? 0); $j = $this->num($in['juros_carencia_pct'] ?? 0) / 100;
            if ($m < 1 || $m > $cfg['reneg_max_carencia_meses']) { $erros[] = 'Carência entre 1 e ' . $cfg['reneg_max_carencia_meses'] . ' meses.'; }
            if ($j < 0 || $j > 0.2) { $erros[] = 'Juros de carência entre 0 e 20% ao mês.'; }
            if ($erros) { throw new TerrenoException($erros); }
            foreach ($antes as $a) {
                if (!$a['vencimento']) { throw new TerrenoException('A parcela ' . $a['ordem'] . ' não tem vencimento.'); }
                $nv = $this->data($a['vencimento'])->addMonthsNoOverflow($m)->format('Y-m-d');
                if ($nv < $base) { throw new TerrenoException('A parcela ' . $a['ordem'] . ' continuaria vencida após a carência: escolha mais meses ou use reparcelamento.'); }
                $juros = (int) round($a['c'] * $j * $m); $acres += $juros;
                $depois[] = ['tipo' => $a['tipo'], 'vencimento' => $nv, 'c' => $a['c'] + $juros, 'indice' => $a['indice']];
            }
            $p += ['meses' => $m, 'juros_carencia_pct' => round($j * 100, 4)];
        } elseif ($tipo === 'ANTECIPACAO') {
            $pg = (string) ($in['data_pagamento'] ?? ''); $t = $this->num($in['taxa_desconto_pct'] ?? 0) / 100;
            if (!$this->dataValida($pg) || $pg < $base) { $erros[] = 'Informe a data do pagamento (válida e não anterior à data-base).'; }
            if ($t < 0 || $t > 0.2) { $erros[] = 'Campo "Taxa de desconto (% a.m.)": informe de 0% a 20% (0% antecipa sem desconto).'; }
            if ($erros) { throw new TerrenoException($erros); }
            $dp = $this->data($pg); $novo = 0;
            foreach ($antes as $a) {
                if (!$a['vencimento'] || $a['vencimento'] <= $pg) { throw new TerrenoException('A parcela ' . $a['ordem'] . ' vence até a data do pagamento: só parcelas vincendas podem ser antecipadas.'); }
                $dias = $dp->diffInDays($this->data($a['vencimento']));
                $novo += (int) round($a['c'] / pow(1 + $t, $dias / 30));
            }
            if ($novo <= 0) { throw new TerrenoException('Valor antecipado inválido.'); }
            $desc = $saldo - $novo;
            $depois[] = ['tipo' => 'ANTECIPACAO', 'vencimento' => $pg, 'c' => $novo, 'indice' => null];
            $p += ['data_pagamento' => $pg, 'taxa_desconto_pct' => round($t * 100, 4)];
        } else { // QUITACAO
            $pg = (string) ($in['data_pagamento'] ?? ''); $pct = $this->num($in['desconto_pct'] ?? 0); $enc = $this->c(max(0, $this->num($in['encargos'] ?? 0)));
            if (!$this->dataValida($pg) || $pg < $base) { $erros[] = 'Informe a data do pagamento (válida e não anterior à data-base).'; }
            if ($pct < 0 || $pct >= 100) { $erros[] = 'Desconto de quitação entre 0 e 99,99%.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $acres = $enc; $desc = (int) round(($saldo + $enc) * $pct / 100);
            $v = $saldo + $enc - $desc;
            if ($v <= 0) { throw new TerrenoException('Valor de quitação inválido.'); }
            $depois[] = ['tipo' => 'QUITACAO', 'vencimento' => $pg, 'c' => $v, 'indice' => null];
            $p += ['data_pagamento' => $pg, 'desconto_pct' => round($pct, 4), 'encargos' => $this->r($enc)];
        }
        return ['params' => $p, 'antes' => $antes, 'depois' => $depois, 'saldo_antes' => $saldo, 'saldo_depois' => array_sum(array_column($depois, 'c')), 'desconto' => $desc, 'acrescimos' => $acres];
    }

    private function resumo(array $lin): array
    {
        $v = array_filter(array_column($lin, 'vencimento'));
        $tot = array_sum(array_column($lin, 'c'));
        return ['qtd' => count($lin), 'total' => $this->r($tot), 'primeiro' => $v ? min($v) : null, 'ultimo' => $v ? max($v) : null, 'media' => $lin ? $this->r((int) round($tot / count($lin))) : 0];
    }

    private function comparativo(array $s): array
    {
        $a = $this->resumo($s['antes']); $d = $this->resumo($s['depois']);
        $meses = function ($r) { return ($r['primeiro'] && $r['ultimo']) ? (int) round((strtotime($r['ultimo']) - strtotime($r['primeiro'])) / 86400 / 30.4375) : 0; };
        return ['antes' => $a + ['prazo_meses' => $meses($a)], 'depois' => $d + ['prazo_meses' => $meses($d)], 'variacao_total' => round($d['total'] - $a['total'], 2), 'desconto' => $this->r($s['desconto']), 'acrescimos' => $this->r($s['acrescimos'])];
    }

    private function hash(int $cid, string $tipo, array $s): string
    {
        $f = function ($l) { return array_map(function ($x) { return [$x['recebivel_id'] ?? null, $x['tipo'], $x['vencimento'], $x['c']]; }, $l); };
        return hash('sha256', json_encode([$cid, $tipo, $s['params'], $f($s['antes']), $f($s['depois'])]));
    }

    private function gravarLinhas($db, int $id, array $s): void
    {
        $db->table('com_reneg_parcelas')->where('reneg_id', $id)->delete();
        $o = 1;
        foreach ($s['antes'] as $a) { $db->table('com_reneg_parcelas')->insert(['reneg_id' => $id, 'lado' => 'ANTES', 'ordem' => $a['ordem'], 'recebivel_id' => $a['recebivel_id'], 'tipo' => $a['tipo'], 'vencimento' => $a['vencimento'], 'valor' => $this->r($a['c']), 'fluxo_n' => $a['fluxo_n']]); }
        foreach ($s['depois'] as $d) { $db->table('com_reneg_parcelas')->insert(['reneg_id' => $id, 'lado' => 'DEPOIS', 'ordem' => $o++, 'recebivel_id' => null, 'tipo' => $d['tipo'], 'vencimento' => $d['vencimento'], 'valor' => $this->r($d['c']), 'fluxo_n' => null]); }
    }

    /** Alçada exigida: tipo e valor comparado (R$ do saldo para reparcelamento/carência, R$ de desconto para antecipação, % para quitação). */
    private function alcada(string $tipo, array $row): array
    {
        $at = config('comercial.alcada_renegociacao')[$tipo];
        if ($tipo === 'QUITACAO') { $base = (float) $row['saldo_antes'] + (float) $row['acrescimos']; $v = $base > 0 ? round((float) $row['desconto'] / $base * 100, 4) : 0; }
        elseif ($tipo === 'ANTECIPACAO') { $v = (float) $row['desconto']; }
        else { $v = (float) $row['saldo_antes']; }
        return [$at, $v];
    }

    private function dadosLinha(string $tipo, array $s, string $motivo): array
    {
        $row = ['saldo_antes' => $this->r($s['saldo_antes']), 'saldo_depois' => $this->r($s['saldo_depois']), 'desconto' => $this->r($s['desconto']), 'acrescimos' => $this->r($s['acrescimos'])];
        [$at, $av] = $this->alcada($tipo, $row);
        return $row + ['data_base' => $s['params']['data_base'], 'parametros' => json_encode($s['params'], JSON_UNESCAPED_UNICODE), 'qtd_antes' => count($s['antes']), 'qtd_depois' => count($s['depois']), 'comparativo' => json_encode($this->comparativo($s), JSON_UNESCAPED_UNICODE), 'alcada_tipo' => $at, 'alcada_valor' => $av, 'motivo' => $motivo];
    }

    // ------------------------------------------------------------------ criar / recalcular

    public function criar(int $empId, array $in): int
    {
        $this->exigir('renegociar');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId); $this->exigirOperavel($e);
            $db = $this->db();
            $c = $this->contratoAtivo($empId, (int) ($in['contrato_id'] ?? 0), true);
            $tipo = (string) ($in['tipo'] ?? '');
            if (!isset(config('comercial.tipos_renegociacao')[$tipo])) { throw new TerrenoException('Informe o tipo da renegociação.'); }
            $motivo = trim((string) ($in['motivo'] ?? ''));
            if (mb_strlen($motivo) < 10) { throw new TerrenoException('Informe o motivo da renegociação (mínimo de 10 caracteres).'); }
            $s = $this->calcular($tipo, $in, $this->elegiveis((int) $c->id));
            $d = $this->dadosLinha($tipo, $s, $motivo);
            $id = (int) $db->table('com_renegociacoes')->insertGetId($d + ['numero' => $this->numero($empId), 'emp_id' => $empId, 'contrato_id' => $c->id, 'tipo' => $tipo, 'situacao' => 'SIMULADA', 'hash_simulacao' => $this->hash((int) $c->id, $tipo, $s), 'versao' => 1, 'criado_por_id' => auth()->id(), 'criado_por' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->gravarLinhas($db, $id, $s);
            $this->registrar($empId, 'RENEGOCIAÇÃO: SIMULADA', null, ['tipo' => $tipo, 'contrato' => $c->numero] + array_intersect_key($d, array_flip(['saldo_antes', 'saldo_depois', 'desconto', 'acrescimos'])), $motivo, null, null, 'RENEGOCIACAO', $id);
            return $id;
        });
    }

    public function salvar(int $empId, int $id, array $in): void
    {
        $this->exigir('renegociar');
        $this->tx(function () use ($empId, $id, $in) {
            $this->empAcesso($empId);
            $db = $this->db();
            $x = $this->reneg($empId, $id, true);
            if ($x->situacao !== 'SIMULADA') { throw new TerrenoException('A renegociação está ' . $this->nome($x->situacao) . ': a simulação não pode mais ser alterada (cancele e faça outra).'); }
            if (isset($in['versao']) && (int) $in['versao'] !== (int) $x->versao) { throw new TerrenoException('A renegociação foi alterada por outra pessoa. Atualize e tente novamente.', 409); }
            $c = $this->contratoAtivo($empId, (int) $x->contrato_id, true);
            $motivo = array_key_exists('motivo', $in) ? trim((string) $in['motivo']) : (string) $x->motivo;
            if (mb_strlen($motivo) < 10) { throw new TerrenoException('Informe o motivo da renegociação (mínimo de 10 caracteres).'); }
            $s = $this->calcular($x->tipo, $in, $this->elegiveis((int) $c->id, $id));
            $d = $this->dadosLinha($x->tipo, $s, $motivo);
            $db->table('com_renegociacoes')->where('id', $id)->update($d + ['hash_simulacao' => $this->hash((int) $c->id, $x->tipo, $s), 'versao' => (int) $x->versao + 1, 'updated_at' => now()]);
            $this->gravarLinhas($db, $id, $s);
            $this->registrar($empId, 'RENEGOCIAÇÃO: SIMULAÇÃO REFEITA', ['saldo_depois' => (float) $x->saldo_depois, 'hash' => $x->hash_simulacao], ['saldo_depois' => $d['saldo_depois']], $motivo, null, null, 'RENEGOCIACAO', $id);
        });
    }

    // ------------------------------------------------------------------ revalidação

    /** A simulação só vale se os recebíveis continuam exatamente como foram simulados. */
    private function revalidar($x): void
    {
        $db = $this->db(); $p = [];
        $antes = $db->table('com_reneg_parcelas')->where('reneg_id', $x->id)->where('lado', 'ANTES')->get();
        foreach ($antes as $a) {
            $r = $db->table('com_recebiveis')->where('id', $a->recebivel_id)->first();
            $cl = $r ? $db->table('com_reajuste_calculos')->where('recebivel_id', $r->id)->where('vigente', 1)->first() : null;
            $base = !$r ? 0 : ($cl ? $this->saldoAtualizado($r, $cl) : (float) $r->valor_original);   // a simulacao vale pelo saldo atualizado vigente
            if (!$r || $r->situacao !== 'ABERTA' || (float) $r->valor_recebido > 0.004 || abs($base - (float) $a->valor) > 0.004) { $p[] = 'Parcela ' . $a->ordem . ': o recebível mudou desde a simulação.'; continue; }
            $fl = $r->fluxo_n ? FluxoPonte::de($db)->titulo((int) $r->fluxo_n) : null;
            if (!$fl || $fl->DataPagto || !$this->tituloConfere((float) $fl->Valor, (float) $r->valor_original, $cl)) { $p[] = 'Parcela ' . $a->ordem . ': o título do financeiro mudou (baixa ou alteração) desde a simulação.'; }
        }
        if ($p) { throw new TerrenoException(array_merge(['A simulação está desatualizada. Cancele e simule novamente:'], $p)); }
    }

    // ------------------------------------------------------------------ documentos

    public function anexarDocumento(int $empId, int $id, string $tipo, UploadedFile $arq, ?string $assinadoEm = null): void
    {
        $this->exigir('renegociar');
        $cfg = config('comercial');
        if (!isset($cfg['tipos_doc_reneg'][$tipo])) { throw new TerrenoException('Tipo de documento inválido.'); }
        $ext = strtolower($arq->getClientOriginalExtension());
        if (!$arq->isValid() || !in_array($ext, $cfg['anexo_reneg']['extensoes'], true)) { throw new TerrenoException('Arquivo inválido. Aceitos: ' . implode(', ', $cfg['anexo_reneg']['extensoes']) . '.'); }
        if ($arq->getSize() > $cfg['anexo_reneg']['max_kb'] * 1024) { throw new TerrenoException('O arquivo excede ' . ($cfg['anexo_reneg']['max_kb'] / 1024) . ' MB.'); }
        $this->tx(function ($desfazer) use ($empId, $id, $tipo, $arq, $ext, $assinadoEm) {
            $this->empAcesso($empId);
            $x = $this->reneg($empId, $id, true);
            if (in_array($x->situacao, ['RECUSADA', 'CANCELADA'], true)) { throw new TerrenoException('A renegociação está ' . $this->nome($x->situacao) . ' e não recebe documentos.'); }
            if ($tipo === 'TERMO_ASSINADO') {
                if (!$x->termo_versao) { throw new TerrenoException('Gere o termo/aditivo antes de anexar a versão assinada.'); }
                if ($x->situacao !== 'APROVADA') { throw new TerrenoException('O termo assinado só é anexado com a renegociação aprovada e ainda não aplicada.'); }
                if (!$assinadoEm || !$this->dataValida($assinadoEm) || $assinadoEm > date('Y-m-d')) { throw new TerrenoException('Informe a data da assinatura (válida e não futura).'); }
            }
            $hash = hash_file('sha256', $arq->getRealPath());
            $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/' . $empId . '/renegociacoes/' . $id, bin2hex(random_bytes(10)) . '.' . $ext, 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $this->db()->table('com_reneg_documentos')->insert(['reneg_id' => $id, 'tipo' => $tipo, 'nome_arquivo' => mb_substr($this->nomeArquivo($arq), 0, 200), 'caminho' => $caminho, 'hash_sha256' => $hash, 'tamanho' => (int) $arq->getSize(), 'assinado_em' => $tipo === 'TERMO_ASSINADO' ? $assinadoEm : null, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
            $this->registrar($empId, 'RENEGOCIAÇÃO: DOCUMENTO ANEXADO', null, ['tipo' => $tipo, 'sha256' => $hash], null, null, null, 'RENEGOCIACAO', $id);
        });
    }

    public function documento(int $empId, int $docId)
    {
        $this->exigir('visualizar');
        $this->empAcesso($empId);
        $d = $this->db()->table('com_reneg_documentos as d')->join('com_renegociacoes as g', 'g.id', '=', 'd.reneg_id')->where('d.id', $docId)->where('g.emp_id', $empId)->first(['d.*']);
        if (!$d || !Storage::disk('local')->exists($d->caminho)) { throw new TerrenoException('Documento não encontrado.', 404); }
        return $d;
    }

    // ------------------------------------------------------------------ termo / aditivo

    private function textoTermo($x, $c, int $versao): string
    {
        $db = $this->db(); $cfg = config('comercial'); $cp = json_decode($x->comparativo, true);
        $partes = $db->table('com_contrato_partes as p')->join('com_leads as l', 'l.id', '=', 'p.lead_id')->where('p.contrato_id', $c->id)->get(['l.nome', 'l.cpf_cnpj', 'p.papel']);
        $unid = $db->table('emp_unidades')->where('id', $c->unidade_id)->value('numero');
        $money = function ($v) { return 'R$ ' . number_format((float) $v, 2, ',', '.'); };
        $dt = function ($d) { return $d ? date('d/m/Y', strtotime($d)) : '—'; };
        $t = "TERMO ADITIVO Nº " . $versao . " AO CONTRATO " . $c->numero . "\nRenegociação " . $x->numero . " — " . ($cfg['tipos_renegociacao'][$x->tipo] ?? $x->tipo) . "\nUnidade: " . $unid . "\n\nPARTES\n";
        foreach ($partes as $p) { $t .= '- ' . ($cfg['papeis_participante'][$p->papel] ?? $p->papel) . ': ' . $p->nome . ($p->cpf_cnpj ? ' (' . $p->cpf_cnpj . ')' : '') . "\n"; }
        $t .= "\nMOTIVO\n" . $x->motivo . "\n\nPARCELAS SUBSTITUÍDAS (ANTES)\n";
        foreach ($db->table('com_reneg_parcelas')->where('reneg_id', $x->id)->where('lado', 'ANTES')->orderBy('vencimento')->orderBy('ordem')->get() as $a) { $t .= sprintf("  %3d) %-20s %s  %s\n", $a->ordem, $cfg['tipos_parcela'][$a->tipo] ?? $a->tipo, $dt($a->vencimento), $money($a->valor)); }
        $t .= "  Total: " . $money($cp['antes']['total']) . "\n\nNOVAS CONDIÇÕES (DEPOIS)\n";
        foreach ($db->table('com_reneg_parcelas')->where('reneg_id', $x->id)->where('lado', 'DEPOIS')->orderBy('ordem')->get() as $d) { $t .= sprintf("  %3d) %-20s %s  %s\n", $d->ordem, ($cfg['tipos_parcela_reneg'][$d->tipo] ?? $cfg['tipos_parcela'][$d->tipo] ?? $d->tipo), $dt($d->vencimento), $money($d->valor)); }
        $t .= "  Total: " . $money($cp['depois']['total']) . "\n\nRESUMO\n  Desconto concedido: " . $money($x->desconto) . "\n  Encargos/juros incluídos: " . $money($x->acrescimos) . "\n  Variação do total: " . $money($cp['variacao_total']) . "\n  Prazo antes/depois: " . $cp['antes']['prazo_meses'] . ' / ' . $cp['depois']['prazo_meses'] . " meses\n";
        $pr = json_decode((string) $x->parametros, true);
        if (!empty($pr['reajuste'])) {
            $t .= "\nREAJUSTE CONTRATUAL INCLUÍDO NAS PARCELAS SUBSTITUÍDAS\n";
            foreach ($pr['reajuste'] as $j) { $t .= sprintf("  recebível %d: valor original %s, valor atualizado %s (encargos %s)\n", $j['recebivel_id'], $money($j['valor_original']), $money($j['valor_atualizado']), $money($j['encargos'])); }
        }
        $t .= "\nAs demais cláusulas do contrato permanecem inalteradas. Parcelas já pagas e o preço do contrato não são modificados.\nAprovação: " . ($x->decidido_por ?: '—') . ' em ' . ($x->decidido_em ? date('d/m/Y H:i', strtotime($x->decidido_em)) : '—') . "\nHash da simulação: " . $x->hash_simulacao . "\n";
        return $t;
    }

    // ------------------------------------------------------------------ ações

    public function acao(int $empId, int $id, string $acao, array $in = []): array
    {
        $perm = ['enviar_aprovacao' => 'renegociar', 'cancelar' => 'renegociar', 'excluir' => 'renegociar', 'gerar_termo' => 'renegociar', 'aprovar' => 'aprovar_renegociacao', 'recusar' => 'aprovar_renegociacao', 'aplicar' => 'aplicar_renegociacao'];
        if (!isset($perm[$acao])) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm[$acao]);
        return $this->tx(function ($desfazer) use ($empId, $id, $acao, $in) {
            $e = $this->empAcesso($empId); $db = $this->db(); $cfg = config('comercial');
            $x = $this->reneg($empId, $id, true);
            $up = ['versao' => (int) $x->versao + 1, 'updated_at' => now()]; $hist = ''; $just = null; $msg = '';
            $exige = function (array $de) use ($x) { if (!in_array($x->situacao, $de, true)) { throw new TerrenoException('A renegociação está ' . $this->nome($x->situacao) . ': esta etapa não está disponível agora.'); } };
            if ($acao === 'excluir') {
                if ($x->situacao === 'APLICADA' || $x->situacao === 'APROVADA' || $x->termo_versao) { throw new TerrenoException('Só é possível excluir renegociação que ainda não foi aprovada.'); }
                if ($db->table('com_recebiveis')->where('reneg_id', $id)->exists()) { throw new TerrenoException('Esta renegociação já gerou parcelas e não pode ser excluída.'); }
                $arqs = $db->table('com_reneg_documentos')->where('reneg_id', $id)->pluck('caminho')->all();
                $db->table('com_reneg_documentos')->where('reneg_id', $id)->delete();
                $db->table('com_reneg_parcelas')->where('reneg_id', $id)->delete();
                $db->table('com_renegociacoes')->where('id', $id)->delete();
                $this->registrar($empId, 'RENEGOCIAÇÃO: EXCLUÍDA ' . $x->numero, ['situacao' => $x->situacao], null, trim((string) ($in['motivo'] ?? '')) ?: 'Excluída antes da aprovação.', null, null, 'RENEGOCIACAO', $id);
                foreach ($arqs as $a) { try { Storage::disk('local')->delete($a); } catch (\Throwable $e2) {} }
                return ['message' => 'Renegociação ' . $x->numero . ' excluída.'];
            }
            switch ($acao) {
                case 'enviar_aprovacao':
                    $exige(['SIMULADA']);
                    $this->contratoAtivo($empId, (int) $x->contrato_id, true); $this->revalidar($x);
                    $up['situacao'] = 'AGUARDA_APROVACAO'; $hist = 'RENEGOCIAÇÃO: ENVIADA À APROVAÇÃO';
                    $ap = app(ComAlcadaService::class)->aprovadores($empId, $x->alcada_tipo, (float) $x->alcada_valor);
                    $msg = ' Alçada ' . ($cfg['tipos_alcada'][$x->alcada_tipo] ?? $x->alcada_tipo) . ': ' . ($ap ? 'aprovam ' . implode(', ', array_column($ap, 'nome')) . '.' : 'nenhum aprovador cadastrado além dos administradores.'); break;
                case 'aprovar':
                    $exige(['AGUARDA_APROVACAO']);
                    $just = trim((string) ($in['justificativa'] ?? ''));
                    if (mb_strlen($just) < 10) { throw new TerrenoException('Registre a justificativa da aprovação (mínimo de 10 caracteres).'); }
                    $uid = (int) auth()->id(); $adm = in_array($uid, config('comercial.administradores', []), true);
                    if (config('comercial.segregacao_aprovacao') && (int) $x->criado_por_id === $uid && !$adm) { throw new TerrenoException('Quem preparou a renegociação não pode aprová-la (segregação de funções).'); }
                    if (!app(ComAlcadaService::class)->podeAprovar($empId, $x->alcada_tipo, (float) $x->alcada_valor, $uid)) { throw new TerrenoException('Você não tem alçada (' . ($cfg['tipos_alcada'][$x->alcada_tipo] ?? $x->alcada_tipo) . ') para este valor.'); }
                    $this->contratoAtivo($empId, (int) $x->contrato_id, true); $this->revalidar($x);
                    $up += ['situacao' => 'APROVADA', 'parecer' => $just, 'decidido_por' => $this->usuario(), 'decidido_por_id' => $uid, 'decidido_em' => now()]; $hist = 'RENEGOCIAÇÃO: APROVADA'; break;
                case 'recusar':
                    $exige(['SIMULADA', 'AGUARDA_APROVACAO', 'APROVADA']);
                    $just = trim((string) ($in['motivo'] ?? ''));
                    if (mb_strlen($just) < 10) { throw new TerrenoException('A recusa exige motivo (mínimo de 10 caracteres).'); }
                    $up += ['situacao' => 'RECUSADA', 'parecer' => $just, 'decidido_por' => $this->usuario(), 'decidido_por_id' => auth()->id(), 'decidido_em' => now()]; $hist = 'RENEGOCIAÇÃO: RECUSADA'; break;
                case 'cancelar':
                    $exige(['SIMULADA', 'AGUARDA_APROVACAO', 'APROVADA']);
                    $just = trim((string) ($in['motivo'] ?? ''));
                    if (mb_strlen($just) < 10) { throw new TerrenoException('O cancelamento exige motivo (mínimo de 10 caracteres).'); }
                    $up += ['situacao' => 'CANCELADA', 'parecer' => $just]; $hist = 'RENEGOCIAÇÃO: CANCELADA'; break;
                case 'gerar_termo':
                    $exige(['APROVADA']);
                    if ($x->termo_versao) { throw new TerrenoException('O termo/aditivo já foi gerado (versão ' . $x->termo_versao . ') e é imutável. Para alterar, cancele e faça nova renegociação.'); }
                    $c = $this->contratoAtivo($empId, (int) $x->contrato_id, true); $this->revalidar($x);
                    $ver = (int) $db->table('com_contrato_versoes')->where('contrato_id', $c->id)->where('tipo', 'ADITIVO')->max('versao') + 1;
                    $txt = $this->textoTermo($x, $c, $ver); $h = hash('sha256', $txt);
                    $db->table('com_contrato_versoes')->insert(['contrato_id' => $c->id, 'versao' => $ver, 'tipo' => 'ADITIVO', 'conteudo' => $txt, 'hash_sha256' => $h, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
                    $up += ['termo_versao' => $ver, 'termo_hash' => $h, 'termo_em' => now()]; $hist = 'RENEGOCIAÇÃO: TERMO/ADITIVO GERADO'; $msg = ' Aditivo nº ' . $ver . ' (hash ' . substr($h, 0, 12) . '…).'; break;
                case 'aplicar':
                    if ($x->situacao === 'APLICADA') { return ['message' => 'Renegociação já aplicada em ' . date('d/m/Y H:i', strtotime($x->aplicada_em)) . ': nada foi alterado.', 'ja_aplicada' => true]; }
                    $exige(['APROVADA']);
                    if (!$x->termo_versao) { throw new TerrenoException('Gere o termo/aditivo antes de aplicar.'); }
                    if (!$db->table('com_reneg_documentos')->where('reneg_id', $id)->where('tipo', 'TERMO_ASSINADO')->exists()) { throw new TerrenoException('Anexe o termo/aditivo assinado antes de aplicar.'); }
                    $c = $this->contratoAtivo($empId, (int) $x->contrato_id, true);
                    $ids = $db->table('com_reneg_parcelas')->where('reneg_id', $id)->where('lado', 'ANTES')->pluck('recebivel_id')->all();
                    $db->table('com_recebiveis')->whereIn('id', $ids)->lockForUpdate()->get();
                    $this->revalidar($x);
                    $this->exigirReajusteReconciliado($x);   // antes de qualquer gravacao no legado
                    $r = $this->aplicar($x, $c, $e, $desfazer);
                    // espelho financeiro (Contas a Receber) na MESMA transacao: se recusar, a renegociacao nao e aplicada e o legado (fluxo) e compensado
                    app(FinReceberService::class)->espelharEmTransacao($e, (int) $c->id, 'ComRenegociacaoService::aplicar', 'renegociacao');
                    $up += ['situacao' => 'APLICADA', 'chave_aplicacao' => 'RA' . $id, 'aplicada_em' => now(), 'aplicada_por' => $this->usuario()]; $hist = 'RENEGOCIAÇÃO: APLICADA AO CONTRATO';
                    $msg = ' ' . $r['substituidos'] . ' recebível(is) substituído(s) e ' . $r['criados'] . ' criado(s).'; $just = 'Aplicada com o aditivo nº ' . $x->termo_versao; break;
            }
            $db->table('com_renegociacoes')->where('id', $id)->update($up);
            $this->registrar($empId, $hist, ['situacao' => $x->situacao], array_diff_key($up, ['versao' => 1, 'updated_at' => 1]), $just, null, null, 'RENEGOCIACAO', $id);
            return ['message' => 'Renegociação atualizada: ' . $cfg['situacoes_renegociacao'][$up['situacao'] ?? $x->situacao] . '.' . $msg];
        });
    }

    /** Substitui os recebíveis/títulos de forma controlada. Roda dentro da transação do chamador; $desfazer compensa o legado. */
    private function aplicar($x, $c, $e, callable $desfazer): array
    {
        $db = $this->db(); $cfg = config('comercial');
        $conta = (int) $cfg['conta_receita_venda'];
        if (!$db->table('conta')->where('Cod', $conta)->exists()) { throw new TerrenoException('A conta de receita de venda (' . $conta . ') não existe no plano de contas.'); }
        CentroCustoGuarda::exigir($db, $e, 'ComRenegociacaoService::aplicar');
        $unidade = $db->table('emp_unidades')->where('id', $c->unidade_id)->value('numero');
        $antes = $db->table('com_reneg_parcelas')->where('reneg_id', $x->id)->where('lado', 'ANTES')->orderBy('id')->get();
        $depois = $db->table('com_reneg_parcelas')->where('reneg_id', $x->id)->where('lado', 'DEPOIS')->orderBy('ordem')->get();
        $cli = null; $subst = 0; $criados = 0;
        foreach ($antes as $a) {
            $r = $db->table('com_recebiveis')->where('id', $a->recebivel_id)->first();
            $cli = $cli ?: $r->cli_cod;
            $fl = FluxoPonte::de($db)->titulo((int) $r->fluxo_n);
            $snap = FluxoPonte::de($db)->atualizar('COM_RENEG_ANTES', 'RA' . $x->id . '-' . $r->id, (int) $r->fluxo_n, ['Valor' => 0, 'ValorVenc' => 0, 'Doc' => 'Renegociado', 'Obs' => mb_substr('RENEGOCIADO ' . $x->numero . ' - ' . $fl->Obs, 0, 199)], $desfazer, (int) $c->emp_id);
            $db->table('com_reneg_parcelas')->where('reneg_id', $x->id)->where('lado', 'ANTES')->where('recebivel_id', $r->id)->update(['fluxo_anterior' => json_encode($snap, JSON_UNESCAPED_UNICODE)]);
            $db->table('com_recebiveis')->where('id', $r->id)->update(['situacao' => 'SUBSTITUIDA', 'substituido_por' => $x->id, 'updated_at' => now()]);
            $subst++;
        }
        $ordem = (int) $db->table('com_recebiveis')->where('contrato_id', $c->id)->max('ordem');
        $soma = 0.0;
        foreach ($depois as $d) {
            $ordem++; $chave = 'R' . $x->id . '-' . $d->ordem;
            if ($db->table('com_recebiveis')->where('chave', $chave)->exists()) { throw new TerrenoException('Recebível ' . $chave . ' já existe: aplicação duplicada bloqueada.'); }
            $rotulo = $cfg['tipos_parcela_reneg'][$d->tipo] ?? $cfg['tipos_parcela'][$d->tipo] ?? $d->tipo;
            $fid = FluxoPonte::de($db)->lancar('COM_RENEG_DEPOIS', $chave, [
                'NF' => (int) $c->id, 'Dpl' => mb_substr('R' . $x->id . '/' . $d->ordem, 0, 13), 'Fornecedor' => (int) $cli, 'Desp' => $conta, 'Valor' => (float) $d->valor, 'DataCom' => date('Y-m-d'), 'DataVenc' => $d->vencimento, 'DataVencBaixa' => $d->vencimento, 'ValorVenc' => (float) $d->valor,
                'CodCa' => (int) $e->ca_cod, 'Obs' => mb_substr('Receita venda Apto ' . $unidade . ' - contrato ' . $c->numero . ' - ' . $rotulo . ' (renegociação ' . $x->numero . ')', 0, 199), 'Lanc' => 'CONTA', 'Tipo' => 'CRÉDITO', 'Doc' => 'Em Aberto', 'CodSerie' => 1,
            ], $desfazer, (int) $c->emp_id);
            $indice = null;
            if ($x->tipo === 'CARENCIA') { $indice = $antes[$criados]->recebivel_id ? $db->table('com_recebiveis')->where('id', $antes[$criados]->recebivel_id)->value('indice') : null; }
            $rid = (int) $db->table('com_recebiveis')->insertGetId(['chave' => $chave, 'emp_id' => (int) $c->emp_id, 'contrato_id' => (int) $c->id, 'unidade_id' => (int) $c->unidade_id, 'ordem' => $ordem, 'tipo' => $d->tipo, 'vencimento' => $d->vencimento, 'valor_original' => (float) $d->valor, 'valor_recebido' => 0, 'situacao' => 'ABERTA', 'cli_cod' => $cli, 'fluxo_n' => $fid, 'indice' => $indice, 'reneg_id' => $x->id, 'created_at' => now(), 'updated_at' => now()]);
            $db->table('com_reneg_parcelas')->where('id', $d->id)->update(['recebivel_id' => $rid, 'fluxo_n' => $fid]);
            $soma += (float) $d->valor; $criados++;
        }
        if (abs($soma - (float) $x->saldo_depois) > 0.004) { throw new TerrenoException('Os recebíveis criados (R$ ' . number_format($soma, 2, ',', '.') . ') divergem da simulação aprovada.'); }
        $db->table('com_contratos')->where('id', $c->id)->update(['versao' => (int) $c->versao + 1, 'updated_at' => now()]);
        return ['substituidos' => $subst, 'criados' => $criados];
    }

    // ------------------------------------------------------------------ consulta

    public function listar(int $empId): array
    {
        $db = $this->db();
        $gs = $db->table('com_renegociacoes as g')->join('com_contratos as c', 'c.id', '=', 'g.contrato_id')->join('emp_unidades as u', 'u.id', '=', 'c.unidade_id')->where('g.emp_id', $empId)->orderByDesc('g.id')->limit(300)->get(['g.*', 'c.numero as contrato_numero', 'u.numero as unidade_numero']);
        $ids = $gs->pluck('id')->all() ?: [0];
        $pa = $db->table('com_reneg_parcelas')->whereIn('reneg_id', $ids)->orderBy('lado')->orderBy('ordem')->get(['reneg_id', 'lado', 'ordem', 'tipo', 'vencimento', 'valor', 'recebivel_id'])->groupBy('reneg_id');
        $dc = $db->table('com_reneg_documentos')->whereIn('reneg_id', $ids)->orderBy('id')->get(['id', 'reneg_id', 'tipo', 'nome_arquivo', 'hash_sha256', 'assinado_em', 'usuario', 'created_at'])->groupBy('reneg_id');
        foreach ($gs as $g) {
            $g->parametros = json_decode($g->parametros, true); $g->comparativo = json_decode($g->comparativo, true);
            $l = ($pa[$g->id] ?? collect())->values();
            $g->antes = $l->where('lado', 'ANTES')->values()->all(); $g->depois = $l->where('lado', 'DEPOIS')->values()->all(); $g->documentos = ($dc[$g->id] ?? collect())->values()->all();
        }
        $elig = [];
        foreach ($db->table('com_contratos')->where('emp_id', $empId)->where('situacao', 'ATIVO')->pluck('id')->all() as $cid) { $elig[$cid] = $this->elegiveis((int) $cid); }
        return ['lista' => $gs->all(), 'elegiveis' => $elig];
    }
}
