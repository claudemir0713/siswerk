<?php

namespace App\Http\Controllers\financeiro;

use App\Exports\FinanceiroPlanilhas;
use App\Http\Controllers\Controller;
use App\Services\Financeiro\FinanceiroEscopo;
use App\Services\Financeiro\FluxoCaixaPrevistoService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/** Fluxo de Caixa Previsto (somente leitura). */
class fluxoPrevistoController extends Controller
{
    private const ROTA = 'fluxoPrevisto.index';
    private const FILTROS = ['empresa', 'contas', 'obras', 'periodo', 'prov', 'nivel', 'ano', 'mes'];

    public function index(FluxoCaixaPrevistoService $svc)
    {
        FinanceiroEscopo::autorizar(self::ROTA);
        $empresas = FinanceiroEscopo::empresas();
        $atual = collect($empresas)->contains('base', session('base')) ? session('base') : 'todas';
        $f = $svc->filtros(['empresa' => $atual]);
        return view('financeiro.fluxo_previsto.index', [
            'empresas' => $empresas,
            'baseAtual' => $atual,
            'contas' => $svc->contas($f),
            'obras' => FinanceiroEscopo::obras($f['bases']),
            'periodos' => $svc->periodos(),
        ]);
    }

    /** Contas bancarias da empresa escolhida. */
    public function opcoes(Request $request, FluxoCaixaPrevistoService $svc)
    {
        FinanceiroEscopo::autorizar(self::ROTA);
        $f = $svc->filtros($request->only('empresa'));
        return response()->json(['contas' => $svc->contas($f), 'obras' => FinanceiroEscopo::obras($f['bases'])]);
    }

    public function dados(Request $request, FluxoCaixaPrevistoService $svc)
    {
        FinanceiroEscopo::autorizar(self::ROTA);
        return response()->json($svc->dados($request->only(self::FILTROS)));
    }

    public function detalhe(Request $request, FluxoCaixaPrevistoService $svc)
    {
        FinanceiroEscopo::autorizar(self::ROTA);
        return response()->json($svc->detalhe($request->only([...self::FILTROS, 'linha', 'ym', 'q', 'filho'])));
    }

    public function exportar(Request $request, FluxoCaixaPrevistoService $svc)
    {
        FinanceiroEscopo::autorizar(self::ROTA);
        $in = $request->only([...self::FILTROS, 'linha', 'ym', 'q', 'filho']);
        $d = $svc->dados($in);
        $det = $svc->detalhe($in, null);
        $ym = array_column($d['meses'], 'ym');
        $cab = array_merge(['Movimento / Tipo'], array_column($d['meses'], 'label'));
        $col = fn (array $porMes, int $sinal = 1) => array_map(fn ($m) => round($porMes[$m] * $sinal, 2), $ym);

        $mapa = [];
        $linhaMapa = function (string $k, int $sinal, string $rotulo) use (&$mapa, $col, $d) {
            $mapa[] = array_merge([$rotulo], $col($d['linhas'][$k], $sinal));
            foreach ($d['filhos'][$k] ?? [] as $fi) {
                $mapa[] = array_merge(['      ' . $fi['nome']], array_map(fn ($m) => round(($fi['meses'][$m] ?? 0) * $sinal, 2), array_keys($d['linhas'][$k])));
            }
        };
        $mapa[] = array_merge(['ENTRADAS'], $col($d['entradas']));
        foreach (FluxoCaixaPrevistoService::LINHAS as $k => [$rotulo, $grupo]) {
            if ($grupo === 'in' && ($d['prov'] || $k !== 'prev_receber')) $linhaMapa($k, 1, '   ' . $rotulo);
        }
        $mapa[] = array_merge(['SAÍDAS'], $col($d['saidas'], -1));
        foreach (FluxoCaixaPrevistoService::LINHAS as $k => [$rotulo, $grupo]) {
            if ($grupo === 'out' && ($d['prov'] || $k !== 'prev_pagar')) $linhaMapa($k, -1, '   ' . $rotulo);
        }
        // Saldo dos bancos: so no mes corrente; nao compoe o saldo do mes
        $selecionadas = array_values(array_filter($d['contas'], fn ($c) => $c['sel']));
        $noMes = fn ($v) => array_map(fn ($m) => $m === $d['hojeChave'] ? round($v, 2) : null, $ym);
        $mapa[] = array_merge(['SALDO DOS BANCOS'], $noMes($d['saldoInicial']));
        foreach ($selecionadas as $c) $mapa[] = array_merge(['      ' . $c['nome'] . ' (' . ($c['tipo'] === 'APLICACAO' ? 'APLICAÇÃO' : 'CONTA') . ')'], $noMes($c['saldo']));
        $mapa[] = array_merge(['SALDO DO PERÍODO'], $col($d['saldoMes']));
        $mapa[] = array_merge(['SALDO ACUMULADO (abertura ' . round($d['abertura'], 2) . ')'], $col($d['acumulado']));
        $moeda = array_map(fn ($i) => Coordinate::stringFromColumnIndex($i + 2), array_keys($ym));

        $contas = array_map(fn ($c) => [$c['empresa'], $c['nome'], $c['tipo'] === 'APLICACAO' ? 'Aplicação' : 'Conta corrente', $c['sel'] ? 'Sim' : 'Não', $c['saldo']], $d['contas']);
        $linhas = array_map(fn ($l) => [
            $l['dt'] ? date('d/m/Y', strtotime($l['dt'])) : '', $l['empresa'], $l['conta'], $l['pessoa'], $l['doc'], $l['tipo'], $l['valor'],
        ], $det['linhas']);

        $abas = [
            ['titulo' => 'Fluxo ' . ['ano' => 'anual', 'mes' => 'mensal', 'dia' => 'diário'][$d['nivel']], 'cabecalho' => $cab, 'linhas' => $mapa, 'moeda' => $moeda],
            ['titulo' => 'Saldo das contas', 'cabecalho' => ['Empresa', 'Banco / conta', 'Tipo', 'Selecionada', 'Saldo atual'], 'linhas' => $contas, 'moeda' => ['E']],
            ['titulo' => 'Lançamentos', 'cabecalho' => ['Vencimento', 'Empresa', 'Conta', 'Cliente / fornecedor', 'Documento', 'Categoria', 'Valor'], 'linhas' => $linhas, 'moeda' => ['G']],
        ];
        return Excel::download(new FinanceiroPlanilhas($abas), 'fluxo_caixa_previsto_' . $d['nivel'] . '_' . date('Ymd_His') . '.xlsx');
    }
}
