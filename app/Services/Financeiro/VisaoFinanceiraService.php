<?php

namespace App\Services\Financeiro;

/** Visao Financeira: carteira em aberto (contas a receber x contas a pagar) por obra, categoria e pessoa. */
class VisaoFinanceiraService
{
    /** Filtros normalizados: bases permitidas, obra [base, cod] e periodo (AAAA ou AAAA-MM). */
    public function filtros(array $in): array
    {
        $bases = FinanceiroEscopo::bases($in['empresa'] ?? null);
        $periodo = $in['periodo'] ?? '';
        if (!preg_match('/^\d{4}(-\d{2})?$/', (string) $periodo)) $periodo = '';
        return [
            'bases' => $bases,
            // obra informada mas de outra empresa/inexistente = false (resultado vazio, nunca "todas")
            'obra' => ($in['obra'] ?? '') === '' ? null : (FinanceiroEscopo::chave($in['obra'], $bases) ?? false),
            'periodo' => $periodo,
        ];
    }

    /** Anos e meses que tem titulos em aberto: ['2026' => ['2026-10', ...]]. */
    public function periodos(array $bases): array
    {
        $ym = [];
        foreach ($bases as $base => $nome) {
            try {
                $rows = FinanceiroEscopo::abertos($base)
                    ->selectRaw("DISTINCT DATE_FORMAT(" . FinanceiroEscopo::DT . ", '%Y-%m') as ym")->pluck('ym');
                foreach ($rows as $v) $ym[$v] = true;
            } catch (\Throwable $e) {
            }
        }
        ksort($ym);
        $anos = [];
        foreach (array_keys($ym) as $v) $anos[substr($v, 0, 4)][] = $v;
        return $anos;
    }

    private function consulta(string $base, array $f)
    {
        if ($f['obra'] === false || ($f['obra'] && $f['obra'][0] !== $base)) return null;
        $q = FinanceiroEscopo::abertos($base)
            ->leftJoin('ca as o', 'o.Cod', '=', 'f.CodCa')
            ->leftJoin('conta as p', 'p.Cod', '=', 'f.Desp')
            ->leftJoin('cli as c', 'c.Cod', '=', 'f.Fornecedor');
        if ($f['obra']) $q->where('f.CodCa', $f['obra'][1]);
        if ($f['periodo']) {
            $q->whereRaw('DATE_FORMAT(' . FinanceiroEscopo::DT . ', ?) = ?', [strlen($f['periodo']) === 4 ? '%Y' : '%Y-%m', $f['periodo']]);
        }
        return $q;
    }

    /** Agrupamentos completos por obra, categoria e pessoa (receber e pagar lado a lado). */
    private function agrupar(array $f): array
    {
        $multi = count($f['bases']) > 1;
        $obras = $cats = $pessoas = $avisos = [];
        foreach ($f['bases'] as $base => $nomeBase) {
            try {
                $sufixo = $multi ? ' · ' . $nomeBase : '';
                $this->acumular($obras, $this->consulta($base, $f), 'f.CodCa', "COALESCE(NULLIF(TRIM(o.Ca), ''), 'Sem obra')", $base, $sufixo);
                $this->acumular($cats, $this->consulta($base, $f), 'f.Desp', "COALESCE(NULLIF(TRIM(p.Conta), ''), 'Sem conta')", $base, $sufixo);
                $this->acumular($pessoas, $this->consulta($base, $f), 'f.Fornecedor', FinanceiroEscopo::nomePessoa(), $base, $sufixo);
            } catch (\Throwable $e) {
                $avisos[] = "{$nomeBase}: não foi possível ler o financeiro.";
                report($e);
            }
        }
        return [array_values($obras), array_values($cats), array_values($pessoas), $avisos];
    }

    private function acumular(array &$acc, $q, string $campo, string $nomeSql, string $base, string $sufixo): void
    {
        if (!$q) return;
        $rows = $q->selectRaw("$campo as cod, $nomeSql as nome, f.Tipo as tipo, SUM(" . FinanceiroEscopo::VAL . ') as v, COUNT(*) as n')
            ->groupByRaw("$campo, $nomeSql, f.Tipo")->get();
        foreach ($rows as $r) {
            $k = $base . '|' . ($r->cod ?? 0);
            $acc[$k] ??= ['chave' => $k, 'nome' => trim($r->nome) . $sufixo, 'receber' => 0.0, 'pagar' => 0.0, 'nReceber' => 0, 'nPagar' => 0, 'saldo' => 0.0, 'total' => 0.0];
            if ($r->tipo === 'CRÉDITO') { $acc[$k]['receber'] += (float) $r->v; $acc[$k]['nReceber'] += (int) $r->n; }
            else { $acc[$k]['pagar'] += (float) $r->v; $acc[$k]['nPagar'] += (int) $r->n; }
            $acc[$k]['saldo'] = $acc[$k]['receber'] - $acc[$k]['pagar'];
            $acc[$k]['total'] = $acc[$k]['receber'] + $acc[$k]['pagar'];
        }
    }

    public function dados(array $in): array
    {
        $f = $this->filtros($in);
        [$obras, $cats, $pessoas, $avisos] = $this->agrupar($f);

        $tot = ['receber' => 0.0, 'pagar' => 0.0, 'nReceber' => 0, 'nPagar' => 0];
        foreach ($obras as $o) {
            $tot['receber'] += $o['receber']; $tot['pagar'] += $o['pagar'];
            $tot['nReceber'] += $o['nReceber']; $tot['nPagar'] += $o['nPagar'];
        }
        $clientes = FinanceiroEscopo::pareto(array_values(array_filter($pessoas, fn ($p) => $p['receber'] > 0)), 'receber');
        $fornec = FinanceiroEscopo::pareto(array_values(array_filter($pessoas, fn ($p) => $p['pagar'] > 0)), 'pagar');
        $categ = FinanceiroEscopo::pareto(array_values(array_filter($cats, fn ($c) => $c['pagar'] > 0)), 'pagar');
        usort($obras, fn ($a, $b) => $b['total'] <=> $a['total']);

        $maiorR = $maiorP = null;
        foreach ($obras as $o) {
            if (!$maiorR || $o['receber'] > $maiorR['receber']) $maiorR = $o;
            if (!$maiorP || $o['pagar'] > $maiorP['pagar']) $maiorP = $o;
        }

        return [
            'avisos' => $avisos,
            'visao' => [
                'receber' => $tot['receber'], 'pagar' => $tot['pagar'], 'saldo' => $tot['receber'] - $tot['pagar'],
                'indice' => $tot['pagar'] > 0 ? round($tot['receber'] / $tot['pagar'], 2) : null,
                'maiorReceber' => $maiorR && $maiorR['receber'] > 0 ? ['nome' => $maiorR['nome'], 'valor' => $maiorR['receber']] : null,
                'maiorPagar' => $maiorP && $maiorP['pagar'] > 0 ? ['nome' => $maiorP['nome'], 'valor' => $maiorP['pagar']] : null,
                'obras' => array_slice($obras, 0, 6),
                'categorias' => array_slice($categ, 0, 6),
                'fornecedores' => array_slice($fornec, 0, 5),
                'clientes' => array_slice($clientes, 0, 5),
            ],
            'receber' => [
                'total' => $tot['receber'], 'titulos' => $tot['nReceber'], 'pessoas' => count($clientes),
                'ticket' => $tot['nReceber'] ? $tot['receber'] / $tot['nReceber'] : 0,
                'principal' => $clientes[0] ?? null,
                'concentracao' => $clientes && $tot['receber'] > 0 ? round($clientes[0]['receber'] / $tot['receber'] * 100, 1) : 0,
                'clientes' => array_slice($clientes, 0, 5),
                'carteira' => $this->carteira($clientes, 'receber', $tot['receber']),
            ],
            'pagar' => [
                'total' => $tot['pagar'], 'titulos' => $tot['nPagar'], 'pessoas' => count($fornec),
                'ticket' => $tot['nPagar'] ? $tot['pagar'] / $tot['nPagar'] : 0,
                'principal' => $fornec[0] ?? null,
                'concentracao' => $fornec && $tot['pagar'] > 0 ? round($fornec[0]['pagar'] / $tot['pagar'] * 100, 1) : 0,
                'fornecedores' => array_slice($fornec, 0, 5),
                'categorias' => array_slice($categ, 0, 6),
            ],
        ];
    }

    /** Listas completas (sem corte do top-N) com Pareto, usadas na exportacao. */
    public function completo(array $in): array
    {
        [$obras, $cats, $pessoas] = $this->agrupar($this->filtros($in));
        usort($obras, fn ($a, $b) => $b['total'] <=> $a['total']);
        return [
            'obras' => $obras,
            'categorias' => FinanceiroEscopo::pareto(array_values(array_filter($cats, fn ($c) => $c['pagar'] > 0)), 'pagar'),
            'fornecedores' => FinanceiroEscopo::pareto(array_values(array_filter($pessoas, fn ($p) => $p['pagar'] > 0)), 'pagar'),
            'clientes' => FinanceiroEscopo::pareto(array_values(array_filter($pessoas, fn ($p) => $p['receber'] > 0)), 'receber'),
        ];
    }

    /** Quatro maiores + demais, para a rosca "Carteira por cliente". */
    private function carteira(array $ordenado, string $campo, float $total): array
    {
        $fatias = [];
        $soma = 0.0;
        foreach (array_slice($ordenado, 0, 4) as $i) { $fatias[] = ['nome' => $i['nome'], 'valor' => $i[$campo]]; $soma += $i[$campo]; }
        if ($total - $soma > 0.005) $fatias[] = ['nome' => 'Demais', 'valor' => $total - $soma];
        return $fatias;
    }

    /**
     * Lancamentos do detalhamento, com os mesmos filtros da tela.
     * tipo: receber|pagar|todos. dim/chave restringem a um item (obra|categoria|pessoa).
     * Sem chave, devolve tambem o Pareto da dimensao.
     */
    public function detalhe(array $in, ?int $limite = 1000): array
    {
        $f = $this->filtros($in);
        $tipo = in_array($in['tipo'] ?? '', ['receber', 'pagar'], true) ? $in['tipo'] : 'todos';
        $dim = in_array($in['dim'] ?? '', ['obra', 'categoria', 'pessoa'], true) ? $in['dim'] : null;
        $item = $dim ? FinanceiroEscopo::chave($in['chave'] ?? null, $f['bases']) : null;
        $busca = trim((string) ($in['q'] ?? ''));
        $dt = FinanceiroEscopo::DT;
        $linhas = [];
        $total = ['entrada' => 0.0, 'saida' => 0.0, 'n' => 0];

        foreach ($f['bases'] as $base => $nomeBase) {
            $q = $this->consulta($base, $f);
            if (!$q) continue;
            if ($tipo !== 'todos') $q->where('f.Tipo', $tipo === 'receber' ? 'CRÉDITO' : 'DÉBITO');
            if ($item) {
                if ($item[0] !== $base) continue;
                $q->where($dim === 'obra' ? 'f.CodCa' : ($dim === 'categoria' ? 'f.Desp' : 'f.Fornecedor'), $item[1]);
            }
            if ($busca !== '') {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $busca) . '%';
                $q->where(function ($w) use ($like) {
                    $w->where('c.Razao', 'like', $like)->orWhere('c.Nome', 'like', $like)->orWhere('f.Dpl', 'like', $like)
                        ->orWhere('o.Ca', 'like', $like)->orWhere('p.Conta', 'like', $like)->orWhere('f.Obs', 'like', $like);
                });
            }
            foreach ((clone $q)->selectRaw('f.Tipo as tipo, SUM(' . FinanceiroEscopo::VAL . ') as v, COUNT(*) as n')->groupBy('f.Tipo')->get() as $a) {
                $total[$a->tipo === 'CRÉDITO' ? 'entrada' : 'saida'] += (float) $a->v;
                $total['n'] += (int) $a->n;
            }
            $q->selectRaw("$dt as dt, f.Tipo as tipo, " . FinanceiroEscopo::VAL . ' as v, f.Dpl as doc, f.Obs as obs,
                    COALESCE(NULLIF(TRIM(o.Ca), \'\'), \'Sem obra\') as obra, COALESCE(NULLIF(TRIM(p.Conta), \'\'), \'Sem conta\') as conta,
                    ' . FinanceiroEscopo::nomePessoa() . ' as pessoa')->orderByRaw("$dt, f.N");
            if ($limite) $q->limit($limite);
            foreach ($q->get() as $r) {
                $linhas[] = [
                    'dt' => $r->dt, 'empresa' => $nomeBase, 'obra' => trim($r->obra), 'pessoa' => trim($r->pessoa),
                    'conta' => trim($r->conta), 'doc' => $r->doc, 'obs' => $r->obs,
                    'entrada' => $r->tipo === 'CRÉDITO' ? (float) $r->v : null,
                    'saida' => $r->tipo === 'DÉBITO' ? (float) $r->v : null,
                ];
            }
        }
        usort($linhas, fn ($a, $b) => strcmp($a['dt'], $b['dt']));
        $truncado = $limite && count($linhas) > $limite;

        return [
            'linhas' => $limite ? array_slice($linhas, 0, $limite) : $linhas,
            'truncado' => $truncado,
            'total' => $total,
            'pareto' => ($dim && !$item) ? $this->paretoDimensao($f, $dim, $tipo) : null,
        ];
    }

    private function paretoDimensao(array $f, string $dim, string $tipo): array
    {
        [$obras, $cats, $pessoas] = $this->agrupar($f);
        $lista = match ($dim) { 'obra' => $obras, 'categoria' => $cats, default => $pessoas };
        $campo = $tipo === 'receber' ? 'receber' : ($tipo === 'pagar' || $dim === 'categoria' ? 'pagar' : 'total');
        $lista = array_values(array_filter($lista, fn ($i) => $i[$campo] > 0));
        return array_map(fn ($i) => ['chave' => $i['chave'], 'nome' => $i['nome'], 'valor' => $i[$campo], 'pct' => $i['pct'], 'acum' => $i['acum'], 'classe' => $i['classe']],
            FinanceiroEscopo::pareto($lista, $campo));
    }
}
