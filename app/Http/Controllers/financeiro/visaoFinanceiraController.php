<?php

namespace App\Http\Controllers\financeiro;

use App\Exports\FinanceiroPlanilhas;
use App\Http\Controllers\Controller;
use App\Services\Financeiro\FinanceiroEscopo;
use App\Services\Financeiro\VisaoFinanceiraService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/** Visao Financeira: Visao, Contas a Receber e Contas a Pagar (somente leitura). */
class visaoFinanceiraController extends Controller
{
    private const ROTA = 'visaoFinanceira.index';
    private const FILTROS = ['empresa', 'obra', 'periodo'];

    public function index(VisaoFinanceiraService $svc)
    {
        FinanceiroEscopo::autorizar(self::ROTA);
        $empresas = FinanceiroEscopo::empresas();
        $atual = collect($empresas)->contains('base', session('base')) ? session('base') : 'todas';
        $bases = FinanceiroEscopo::bases($atual);
        return view('financeiro.visao.index', [
            'empresas' => $empresas,
            'baseAtual' => $atual,
            'obras' => FinanceiroEscopo::obras($bases),
            'periodos' => $svc->periodos($bases),
        ]);
    }

    /** Obras e periodos disponiveis para a empresa escolhida. */
    public function opcoes(Request $request, VisaoFinanceiraService $svc)
    {
        FinanceiroEscopo::autorizar(self::ROTA);
        $bases = FinanceiroEscopo::bases($request->input('empresa'));
        return response()->json(['obras' => FinanceiroEscopo::obras($bases), 'periodos' => $svc->periodos($bases)]);
    }

    public function dados(Request $request, VisaoFinanceiraService $svc)
    {
        FinanceiroEscopo::autorizar(self::ROTA);
        return response()->json($svc->dados($request->only(self::FILTROS)));
    }

    public function detalhe(Request $request, VisaoFinanceiraService $svc)
    {
        FinanceiroEscopo::autorizar(self::ROTA);
        return response()->json($svc->detalhe($request->only([...self::FILTROS, 'tipo', 'dim', 'chave', 'q'])));
    }

    public function exportar(Request $request, VisaoFinanceiraService $svc)
    {
        FinanceiroEscopo::autorizar(self::ROTA);
        $in = $request->only([...self::FILTROS, 'tipo', 'dim', 'chave', 'q']);
        $d = $svc->dados($in);
        $det = $svc->detalhe($in, null);
        $c = $svc->completo($in);

        $resumo = [
            ['Total a receber', $d['visao']['receber']],
            ['Total a pagar', $d['visao']['pagar']],
            ['Saldo potencial', $d['visao']['saldo']],
            ['Índice receber/pagar', $d['visao']['indice']],
            ['Títulos a receber', $d['receber']['titulos']],
            ['Títulos a pagar', $d['pagar']['titulos']],
            ['Clientes com saldo', $d['receber']['pessoas']],
            ['Fornecedores com saldo', $d['pagar']['pessoas']],
            ['Concentração do principal cliente (%)', $d['receber']['concentracao']],
            ['Concentração do principal fornecedor (%)', $d['pagar']['concentracao']],
        ];
        $pareto = fn (array $l, string $campo) => array_map(fn ($i) => [$i['nome'], $i[$campo], $i['pct'], $i['acum'], $i['classe']], $l);
        $cab = fn (string $n) => [$n, 'Valor', '% do total', '% acumulado', 'Classe (Pareto)'];
        $linhas = array_map(fn ($l) => [
            $l['dt'] ? date('d/m/Y', strtotime($l['dt'])) : '', $l['empresa'], $l['obra'], $l['pessoa'], $l['conta'], $l['doc'], $l['obs'], $l['entrada'], $l['saida'],
        ], $det['linhas']);

        $abas = [
            ['titulo' => 'Resumo', 'cabecalho' => ['Indicador', 'Valor'], 'linhas' => $resumo, 'moeda' => ['B']],
            ['titulo' => 'Por obra', 'cabecalho' => ['Obra', 'A receber', 'A pagar', 'Saldo potencial'],
                'linhas' => array_map(fn ($o) => [$o['nome'], $o['receber'], $o['pagar'], $o['saldo']], $c['obras']), 'moeda' => ['B', 'C', 'D']],
            ['titulo' => 'Categorias a pagar', 'cabecalho' => $cab('Categoria'), 'linhas' => $pareto($c['categorias'], 'pagar'), 'moeda' => ['B']],
            ['titulo' => 'Fornecedores', 'cabecalho' => $cab('Fornecedor'), 'linhas' => $pareto($c['fornecedores'], 'pagar'), 'moeda' => ['B']],
            ['titulo' => 'Clientes', 'cabecalho' => $cab('Cliente'), 'linhas' => $pareto($c['clientes'], 'receber'), 'moeda' => ['B']],
            ['titulo' => 'Lançamentos', 'cabecalho' => ['Vencimento', 'Empresa', 'Obra', 'Cliente / fornecedor', 'Plano de contas', 'Documento', 'Observação', 'Entrada', 'Saída'], 'linhas' => $linhas, 'moeda' => ['H', 'I']],
        ];
        return Excel::download(new FinanceiroPlanilhas($abas), 'visao_financeira_' . date('Ymd_His') . '.xlsx');
    }
}
