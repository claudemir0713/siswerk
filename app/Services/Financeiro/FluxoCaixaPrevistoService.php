<?php

namespace App\Services\Financeiro;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fluxo de Caixa Previsto.
 *
 * saldo acumulado = saldo bancario inicial + entradas - saidas
 *   entradas = recebimentos + provisoes de entrada
 *   saidas   = pagamentos + provisoes de saida + pedidos de compra em aberto
 *
 * Fontes (todas de leitura):
 *  - saldo das contas: soma de fluxo.ValorPagto por bancos.Cod = fluxo.CodBancoMov ate hoje, contas com ConsSaldo <> 0;
 *    a classificacao CONTA x APLICACAO vem de bancos.tipoConta
 *  - receber/pagar: fluxo em aberto com Fornecedor (ver FinanceiroEscopo); vencidos (data < hoje) em linha propria
 *  - provisoes: fluxo em aberto sem Fornecedor e Desp > 0 (tela Previsao)
 *  - pedidos: pedido com status ABERTO e sem nota de compra vinculada (nfc.pedido_id)
 *
 * Navegacao temporal (drill-down): nivel ano -> mes -> dia. As colunas usam as datas reais de vencimento/previsao
 * (nada e rateado). Cada coluna e identificada por uma chave: 'AAAA', 'AAAA-MM' ou 'AAAA-MM-DD'.
 */
class FluxoCaixaPrevistoService
{
    public const LINHAS = [
        'atraso_receber' => ['Contas a receber em atraso', 'in'],
        'receber' => ['Contas a receber', 'in'],
        'prev_receber' => ['Previsões de recebimento', 'in'],
        'atraso_pagar' => ['Contas a pagar em atraso', 'out'],
        'pagar' => ['Contas a pagar', 'out'],
        'prev_pagar' => ['Provisões de despesas', 'out'],
        'pedidos' => ['Pedidos de compra em aberto', 'out'],
    ];

    private const MESES = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    private const MESES_LONGOS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    /** Marca "antes do inicio da visao": entra no saldo de abertura, nao em uma coluna. */
    private const ANTES = '#antes';

    public function filtros(array $in): array
    {
        $bases = FinanceiroEscopo::bases($in['empresa'] ?? null);
        $hoje = Carbon::today();
        $ini = $hoje->copy()->startOfMonth();
        $n = 8;
        if (preg_match('/^(\d{4})-(\d{2})\|(\d{1,2})$/', (string) ($in['periodo'] ?? ''), $m)) {
            $c = Carbon::createFromDate((int) $m[1], (int) $m[2], 1)->startOfMonth();
            if ($c->gte($ini)) $ini = $c;
            $n = max(1, min(36, (int) $m[3]));
        }
        // meses do periodo escolhido
        $range = [];
        for ($i = 0; $i < $n; $i++) {
            $d = $ini->copy()->addMonths($i);
            $range[] = ['ym' => $d->format('Y-m'), 'label' => self::MESES[$d->month - 1] . '/' . $d->format('y'), 'longo' => self::MESES_LONGOS[$d->month - 1] . '/' . $d->year];
        }
        $rangeFim = $ini->copy()->addMonths($n - 1)->endOfMonth();
        $anos = array_values(array_unique(array_map(fn ($x) => substr($x['ym'], 0, 4), $range)));
        $chavesMes = array_column($range, 'ym');

        $nivel = in_array($in['nivel'] ?? '', ['ano', 'mes', 'dia'], true) ? $in['nivel'] : 'mes';
        $ano = in_array($in['ano'] ?? '', $anos, true) ? $in['ano'] : null;
        $mes = in_array($in['mes'] ?? '', $chavesMes, true) ? $in['mes'] : $chavesMes[0];

        $cols = [];
        if ($nivel === 'ano') {
            foreach ($anos as $a) $cols[] = ['ym' => $a, 'label' => $a, 'drill' => 'mes'];
            $inicioVisao = $ini->copy();
            $fimVisao = $rangeFim->copy();
            [$sqlFmt, $len] = ['%Y', 4];
        } elseif ($nivel === 'mes') {
            foreach ($range as $x) if (!$ano || substr($x['ym'], 0, 4) === $ano) $cols[] = ['ym' => $x['ym'], 'label' => $x['label'], 'drill' => 'dia'];
            $inicioVisao = Carbon::createFromFormat('Y-m-d', $cols[0]['ym'] . '-01')->startOfDay();
            $fimVisao = Carbon::createFromFormat('Y-m-d', end($cols)['ym'] . '-01')->endOfMonth();
            [$sqlFmt, $len] = ['%Y-%m', 7];
        } else {
            $primeiro = Carbon::createFromFormat('Y-m-d', $mes . '-01')->startOfDay();
            $inicioVisao = $mes === $hoje->format('Y-m') ? $hoje->copy() : $primeiro->copy();
            $fimVisao = $primeiro->copy()->endOfMonth();
            for ($d = $inicioVisao->copy(); $d->lte($fimVisao); $d->addDay()) $cols[] = ['ym' => $d->toDateString(), 'label' => $d->format('d/m'), 'drill' => null];
            [$sqlFmt, $len] = ['%Y-%m-%d', 10];
        }
        $atual = substr($hoje->toDateString(), 0, $len);
        foreach ($cols as &$c) $c['atual'] = $c['ym'] === $atual;
        unset($c);

        return [
            'bases' => $bases,
            // contas: null = todas; [] = nenhuma ('-'); senao a lista "base|cod" (so de empresas selecionadas)
            'conta' => $this->listaContas((string) ($in['contas'] ?? ''), $bases),
            // obras: null = todas; [] = nenhuma ('-'); senao "base|cod". Filtra titulos, provisoes e pedidos (nao o saldo bancario).
            'obra' => $this->listaContas((string) ($in['obras'] ?? ''), $bases),
            'nivel' => $nivel, 'ano' => $ano, 'mes' => $mes, 'anos' => $anos,
            'opcoesMes' => array_map(fn ($x) => ['ym' => $x['ym'], 'label' => $x['longo']], $range),
            'meses' => $cols,
            'sqlFmt' => $sqlFmt, 'len' => $len,
            'fimVisao' => $fimVisao->toDateString(),
            // nas visoes que comecam em hoje (ou no inicio do periodo) o que vem antes cai na 1a coluna; nas demais vira saldo de abertura
            'clamp' => $inicioVisao->lte($hoje) || $inicioVisao->equalTo($ini),
            'hojeChave' => in_array($atual, array_column($cols, 'ym'), true) ? $atual : null,
            'prov' => !isset($in['prov']) || (string) $in['prov'] !== '0',
            'hoje' => $hoje->toDateString(),
        ];
    }

    /** Codigos de obra selecionados para a base: null = sem filtro; [] = nenhuma obra desta base (a base nao entra). */
    private function obrasDaBase(array $f, string $base): ?array
    {
        if ($f['obra'] === null) return null;
        $cods = [];
        foreach ($f['obra'] as $v) {
            [$b, $c] = explode('|', $v);
            if ($b === $base) $cods[] = (int) $c;
        }
        return $cods;
    }

    private function listaContas(string $raw, array $bases): ?array
    {
        if ($raw === '') return null;
        $lista = [];
        foreach (explode(',', $raw) as $v) {
            $k = FinanceiroEscopo::chave(trim($v), $bases);
            if ($k) $lista[] = $k[0] . '|' . $k[1];
        }
        return $lista;
    }

    /** Opcoes de periodo: proximos 8/12/24 meses e cada ano que tem vencimentos. */
    public function periodos(): array
    {
        $ini = Carbon::today()->startOfMonth();
        $v = $ini->format('Y-m');
        $fmt = fn (Carbon $d) => self::MESES[$d->month - 1] . '/' . $d->year;
        $fim = fn (int $n) => $fmt($ini->copy()->addMonths($n - 1));
        $op = [
            ["$v|8", $fmt($ini) . ' a ' . $fim(8)],
            ["$v|12", $fmt($ini) . ' a ' . $fim(12)],
            ["$v|24", $fmt($ini) . ' a ' . $fim(24)],
        ];
        for ($a = $ini->year + 1; $a <= $ini->year + 2; $a++) $op[] = ["$a-01|12", "Ano de $a"];
        return $op;
    }

    /** Contas bancarias que compoem o saldo (ConsSaldo <> 0), com saldo realizado ate hoje. */
    public function contas(array $f): array
    {
        $r = [];
        foreach ($f['bases'] as $base => $nomeBase) {
            try {
                $c = DB::connection($base);
                $saldos = $c->table('fluxo')->whereNotNull('CodBancoMov')->whereNotNull('ValorPagto')
                    ->where('DataPagto', '<=', $f['hoje'])->groupBy('CodBancoMov')
                    ->selectRaw('CodBancoMov as cod, SUM(ValorPagto) as s')->pluck('s', 'cod');
                foreach ($c->table('bancos')->where('ConsSaldo', '<>', 0)->orderBy('Banco')->get(['Cod', 'Banco', 'tipoConta']) as $b) {
                    $r[] = ['valor' => $base . '|' . $b->Cod, 'base' => $base, 'empresa' => $nomeBase, 'cod' => (int) $b->Cod,
                        'nome' => trim($b->Banco),
                        // classificacao real do cadastro de bancos (bancos.tipoConta), nunca pelo nome
                        'tipo' => stripos((string) $b->tipoConta, 'aplic') === 0 ? 'APLICACAO' : 'CONTA', 'tipoConta' => $b->tipoConta, 'saldo' => round((float) ($saldos[$b->Cod] ?? 0), 2)];
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
        return $r;
    }

    public function dados(array $in): array
    {
        $f = $this->filtros($in);
        $contas = $this->contas($f);
        $contasSel = $f['conta'] === null ? $contas : array_values(array_filter($contas, fn ($c) => in_array($c['valor'], $f['conta'], true)));
        foreach ($contas as &$c) $c['sel'] = $f['conta'] === null || in_array($c['valor'], $f['conta'], true);
        unset($c);
        $saldoInicial = array_sum(array_column($contasSel, 'saldo'));
        $saldoTipo = fn (string $t) => array_sum(array_column(array_filter($contasSel, fn ($c) => $c['tipo'] === $t), 'saldo'));

        $ym = array_column($f['meses'], 'ym');
        $matriz = [];
        foreach (array_keys(self::LINHAS) as $k) $matriz[$k] = array_fill_keys($ym, 0.0);
        $filhos = array_fill_keys(array_keys(self::LINHAS), []);
        $antes = 0.0;   // efeito liquido de tudo que vence antes do inicio desta visao
        $avisos = [];

        foreach ($f['bases'] as $base => $nomeBase) {
            try {
                $this->titulos($base, $f, $matriz, $filhos, $antes);
                $this->pedidos($base, $f, $matriz['pedidos'], $filhos['pedidos'], $antes);
            } catch (\Throwable $e) {
                $avisos[] = "{$nomeBase}: não foi possível ler o financeiro.";
                report($e);
            }
        }

        // saldo acumulado = saldo bancario inicial (+ o que venceu antes desta visao) + entradas - saidas
        $abertura = $saldoInicial + $antes;
        $entradas = $saidas = $saldoPeriodo = $acum = [];
        $corrente = $abertura;
        foreach ($ym as $m) {
            $e = $matriz['atraso_receber'][$m] + $matriz['receber'][$m] + ($f['prov'] ? $matriz['prev_receber'][$m] : 0);
            $s = $matriz['atraso_pagar'][$m] + $matriz['pagar'][$m] + ($f['prov'] ? $matriz['prev_pagar'][$m] : 0) + $matriz['pedidos'][$m];
            $entradas[$m] = $e; $saidas[$m] = $s; $saldoPeriodo[$m] = $e - $s;
            $corrente += $e - $s; $acum[$m] = $corrente;
        }
        $soma = fn (string $k) => array_sum($matriz[$k]);

        return [
            'avisos' => $avisos,
            'prov' => $f['prov'],
            'nivel' => $f['nivel'], 'ano' => $f['ano'], 'mes' => $f['mes'], 'anos' => $f['anos'], 'opcoesMes' => $f['opcoesMes'],
            'meses' => $f['meses'],      // colunas: ym = chave da coluna (ano, mes ou dia)
            'hojeChave' => $f['hojeChave'],
            'contas' => $contas,
            'qtdContas' => count($contasSel),
            'saldoInicial' => $saldoInicial,
            'abertura' => $abertura,
            'saldoCorrente' => $saldoTipo('CONTA'),
            'saldoAplicacao' => $saldoTipo('APLICACAO'),
            'linhas' => $matriz,
            'filhos' => $this->ordenarFilhos($filhos),
            'rotulos' => array_map(fn ($l) => $l[0], self::LINHAS),
            'entradas' => $entradas, 'saidas' => $saidas, 'saldoMes' => $saldoPeriodo, 'acumulado' => $acum,
            'cards' => [
                'receber' => $soma('atraso_receber') + $soma('receber'),
                'pagar' => $soma('atraso_pagar') + $soma('pagar') + $soma('pedidos'),
                'provEntrada' => $soma('prev_receber'),
                'provSaida' => $soma('prev_pagar'),
                'provLiquida' => $soma('prev_receber') - $soma('prev_pagar'),
                'saldoFinal' => $ym ? $acum[end($ym)] : $abertura,
            ],
        ];
    }

    /** Distribui os titulos/provisoes em aberto da base nas linhas e colunas da matriz. */
    private function titulos(string $base, array $f, array &$matriz, array &$filhos, float &$antes): void
    {
        $obras = $this->obrasDaBase($f, $base);
        if ($obras !== null && !$obras) return;
        $rows = FinanceiroEscopo::abertos($base, true)
            ->when($obras !== null, fn ($q) => $q->whereIn('f.CodCa', $obras))
            ->whereRaw(FinanceiroEscopo::DT . ' <= ?', [$f['fimVisao']])
            ->leftJoin('conta as p', 'p.Cod', '=', 'f.Desp')
            ->selectRaw("COALESCE(NULLIF(TRIM(p.Conta), ''), 'Sem conta') as conta, f.Tipo as tipo, (f.Fornecedor IS NULL) as prov, (" . FinanceiroEscopo::DT . " < ?) as atraso,
                DATE_FORMAT(" . FinanceiroEscopo::DT . ", ?) as ym, SUM(" . FinanceiroEscopo::VAL . ") as v", [$f['hoje'], $f['sqlFmt']])
            ->groupByRaw('conta, f.Tipo, prov, atraso, ym')->get();
        foreach ($rows as $r) {
            $in = $r->tipo === 'CRÉDITO';
            if ($r->prov) $linha = $in ? 'prev_receber' : 'prev_pagar';
            elseif ($r->atraso) $linha = $in ? 'atraso_receber' : 'atraso_pagar';
            else $linha = $in ? 'receber' : 'pagar';
            $col = $this->coluna($f, (string) $r->ym, (bool) $r->atraso && !$r->prov);
            if ($col === null) continue;
            if ($col === self::ANTES) {
                if (!$r->prov || $f['prov']) $antes += ($in ? 1 : -1) * (float) $r->v;
                continue;
            }
            $matriz[$linha][$col] += (float) $r->v;
            // nivel 3: plano de contas (titulos em aberto nao tem banco), em todas as linhas
            $filhos[$linha][$r->conta][$col] = ($filhos[$linha][$r->conta][$col] ?? 0.0) + (float) $r->v;
        }
    }

    /** Filhos ordenados pelo maior total: [linha => [[nome, [chave => valor]]]]. */
    private function ordenarFilhos(array $filhos): array
    {
        $r = [];
        foreach ($filhos as $linha => $contas) {
            uasort($contas, fn ($a, $b) => array_sum($b) <=> array_sum($a));
            foreach ($contas as $nome => $meses) $r[$linha][] = ['nome' => (string) $nome, 'meses' => $meses];
        }
        return $r + array_fill_keys(array_keys(self::LINHAS), []);
    }

    private function pedidos(string $base, array $f, array &$linha, array &$filhos, float &$antes): void
    {
        $obras = $this->obrasDaBase($f, $base);
        if ($obras !== null && !$obras) return;
        $rows = DB::connection($base)->table('pedido as p')
            ->when($obras !== null, fn ($q) => $q->whereIn('p.id_centro_custo', $obras))
            ->leftJoin('conta as c', 'c.Cod', '=', 'p.id_conta')
            ->where('p.status', 'ABERTO')->where('p.total', '>', 0)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('nfc')->whereColumn('nfc.pedido_id', 'p.id'))
            ->whereRaw('COALESCE(p.data_entrega, p.data_pedido) <= ?', [$f['fimVisao']])
            ->selectRaw("COALESCE(NULLIF(TRIM(c.Conta), ''), 'Sem conta') as conta, DATE_FORMAT(COALESCE(p.data_entrega, p.data_pedido), ?) as ym, SUM(p.total) as v", [$f['sqlFmt']])
            ->groupBy('conta', 'ym')->get();
        foreach ($rows as $r) {
            $col = $this->coluna($f, (string) $r->ym, false);
            if ($col === null) continue;
            if ($col === self::ANTES) { $antes -= (float) $r->v; continue; }
            $linha[$col] += (float) $r->v;
            $filhos[$r->conta][$col] = ($filhos[$r->conta][$col] ?? 0.0) + (float) $r->v;
        }
    }

    /**
     * Coluna de destino de um lancamento: a propria chave; a 1a coluna (vencidos e anteriores, quando a visao comeca em hoje
     * ou no inicio do periodo); ANTES (saldo de abertura, nas visoes que comecam adiante); ou null (alem do fim).
     */
    private function coluna(array $f, string $chave, bool $atraso): ?string
    {
        $cols = $f['meses'];
        $primeira = $cols[0]['ym'];
        $ultima = end($cols)['ym'];
        if ($atraso || $chave < $primeira) return $f['clamp'] ? $primeira : self::ANTES;
        return $chave > $ultima ? null : $chave;
    }

    /**
     * Lancamentos de uma linha da matriz (e, opcionalmente, de uma coluna), com os mesmos filtros da tela.
     * linha vazia = todas as linhas visiveis do cenario.
     */
    public function detalhe(array $in, ?int $limite = 1000): array
    {
        $f = $this->filtros($in);
        $chaves = array_column($f['meses'], 'ym');
        $linhaSel = isset(self::LINHAS[$in['linha'] ?? '']) ? $in['linha'] : null;
        $colSel = in_array($in['ym'] ?? '', $chaves, true) ? $in['ym'] : null;
        $busca = trim((string) ($in['q'] ?? ''));
        $filho = trim((string) ($in['filho'] ?? ''));
        $linhas = [];
        $dt = FinanceiroEscopo::DT;

        foreach ($f['bases'] as $base => $nomeBase) {
            $obras = $this->obrasDaBase($f, $base);
            if ($obras !== null && !$obras) continue;
            if (!$linhaSel || $linhaSel !== 'pedidos') {
                $q = FinanceiroEscopo::abertos($base, true)
                    ->when($obras !== null, fn ($w) => $w->whereIn('f.CodCa', $obras))
                    ->whereRaw("$dt <= ?", [$f['fimVisao']])
                    ->leftJoin('conta as p', 'p.Cod', '=', 'f.Desp')
                    ->leftJoin('cli as c', 'c.Cod', '=', 'f.Fornecedor')
                    ->selectRaw("$dt as dt, f.Tipo as tipo, (f.Fornecedor IS NULL) as prov, ($dt < ?) as atraso, " . FinanceiroEscopo::VAL . ' as v,
                        f.Dpl as doc, f.Obs as obs, COALESCE(NULLIF(TRIM(p.Conta), \'\'), \'Sem conta\') as conta, '
                        . FinanceiroEscopo::nomePessoa() . ' as pessoa', [$f['hoje']]);
                if ($busca !== '') $this->filtroBusca($q, $busca, ['c.Razao', 'c.Nome', 'f.Dpl', 'p.Conta', 'f.Obs']);
                if ($filho !== '') $q->whereRaw("COALESCE(NULLIF(TRIM(p.Conta), ''), 'Sem conta') = ?", [$filho]);
                foreach ($q->orderByRaw("$dt, f.N")->get() as $r) {
                    $in_ = $r->tipo === 'CRÉDITO';
                    $k = $r->prov ? ($in_ ? 'prev_receber' : 'prev_pagar') : ($r->atraso ? ($in_ ? 'atraso_receber' : 'atraso_pagar') : ($in_ ? 'receber' : 'pagar'));
                    $col = $this->coluna($f, substr((string) $r->dt, 0, $f['len']), (bool) $r->atraso && !$r->prov);
                    if (!$this->visivel($k, $linhaSel, $col, $colSel, $f['prov'])) continue;
                    $linhas[] = ['dt' => $r->dt, 'empresa' => $nomeBase, 'conta' => trim($r->conta), 'pessoa' => trim($r->pessoa), 'doc' => $r->doc,
                        'tipo' => self::LINHAS[$k][0], 'valor' => $in_ ? (float) $r->v : -(float) $r->v];
                }
            }
            if (!$linhaSel || $linhaSel === 'pedidos') {
                $q = DB::connection($base)->table('pedido as pd')
                    ->when($obras !== null, fn ($w) => $w->whereIn('pd.id_centro_custo', $obras))
                    ->leftJoin('cli as c', 'c.Cod', '=', 'pd.fornecedor_id')
                    ->leftJoin('conta as p', 'p.Cod', '=', 'pd.id_conta')
                    ->where('pd.status', 'ABERTO')->where('pd.total', '>', 0)
                    ->whereNotExists(fn ($w) => $w->selectRaw('1')->from('nfc')->whereColumn('nfc.pedido_id', 'pd.id'))
                    ->whereRaw('COALESCE(pd.data_entrega, pd.data_pedido) <= ?', [$f['fimVisao']])
                    ->selectRaw("COALESCE(pd.data_entrega, pd.data_pedido) as dt, pd.total as v, pd.nr_pedido as doc,
                        COALESCE(NULLIF(TRIM(p.Conta), ''), 'Sem conta') as conta, " . FinanceiroEscopo::nomePessoa() . ' as pessoa');
                if ($busca !== '') $this->filtroBusca($q, $busca, ['c.Razao', 'c.Nome', 'pd.nr_pedido', 'p.Conta']);
                if ($filho !== '') $q->whereRaw("COALESCE(NULLIF(TRIM(p.Conta), ''), 'Sem conta') = ?", [$filho]);
                foreach ($q->orderBy('dt')->get() as $r) {
                    $col = $this->coluna($f, substr((string) $r->dt, 0, $f['len']), false);
                    if (!$this->visivel('pedidos', $linhaSel, $col, $colSel, $f['prov'])) continue;
                    $linhas[] = ['dt' => $r->dt, 'empresa' => $nomeBase, 'conta' => trim($r->conta), 'pessoa' => trim($r->pessoa), 'doc' => $r->doc,
                        'tipo' => self::LINHAS['pedidos'][0], 'valor' => -(float) $r->v];
                }
            }
        }
        usort($linhas, fn ($a, $b) => strcmp((string) $a['dt'], (string) $b['dt']));
        $total = array_sum(array_column($linhas, 'valor'));
        $n = count($linhas);
        return ['linhas' => $limite ? array_slice($linhas, 0, $limite) : $linhas, 'truncado' => $limite && $n > $limite, 'total' => $total, 'n' => $n];
    }

    private function visivel(string $k, ?string $linhaSel, ?string $col, ?string $colSel, bool $prov): bool
    {
        if ($col === null || $col === self::ANTES) return false;
        if (!$prov && in_array($k, ['prev_receber', 'prev_pagar'], true)) return false;
        if ($linhaSel && $k !== $linhaSel) return false;
        return !$colSel || $col === $colSel;
    }

    private function filtroBusca($q, string $busca, array $campos): void
    {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $busca) . '%';
        $q->where(function ($w) use ($like, $campos) {
            foreach ($campos as $c) $w->orWhere($c, 'like', $like);
        });
    }
}
