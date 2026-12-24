<?php

namespace App\Http\Controllers\financeiro;

use App\Http\Controllers\Controller;
use App\Services\Comercial\ComPermissao;
use App\Services\Financeiro\FinanceiroEscopo;
use App\Services\Financeiro\FinPagarBaixaService;
use App\Services\Financeiro\FinPagarPermissao;
use App\Services\Financeiro\FinPagarService;
use App\Services\Terreno\TerrenoException;
use App\Support\BaseEmpresa;
use Illuminate\Http\Request;

/**
 * Financeiro: Contas a Pagar. Tudo é AJAX (JSON); as regras ficam em FinPagarService e FinPagarBaixaService.
 * Acesso: item de menu liberado (menu_usuario) + empresa do usuário + permissão por ação (com_permissoes) + acesso ao empreendimento.
 * A baixa efetiva só funciona com FIN_BAIXA_EFETIVA ligada; desligada, a tela consulta, sincroniza e captura o que o legado baixou.
 */
class pagarFinanceiroController extends Controller
{
    private const ROTA = 'pagarFinanceiro.index';

    private function executar(callable $acao)
    {
        try {
            if (!BaseEmpresa::valida((string) session('base')) || !ComPermissao::empresaValida()) {
                throw new TerrenoException('Empresa não autorizada para este usuário.', 403);
            }
            return response()->json(['ok' => true] + (array) $acao());
        } catch (TerrenoException $e) {
            $c = $e->getCode();
            return response()->json(['ok' => false, 'erros' => $e->erros()], $c >= 400 && $c < 600 ? $c : 422);
        }
    }

    public function index()
    {
        FinanceiroEscopo::autorizar(self::ROTA);
        abort_unless(BaseEmpresa::valida((string) session('base')) && ComPermissao::empresaValida(), 403, 'Empresa não autorizada para este usuário.');
        return view('financeiro.pagar.index', [
            'permissoes' => FinPagarPermissao::todas(),
            'cfg' => ['situacoes' => config('financeiro.situacoes_parcela'), 'origens' => config('financeiro.origens'), 'baixa_efetiva' => (bool) config('financeiro.baixa_efetiva')],
        ]);
    }

    public function dados(FinPagarService $svc)
    {
        return $this->executar(function () use ($svc) { return ['empreendimentos' => $svc->empreendimentos(), 'bancos' => $svc->bancos()]; });
    }

    public function lista(Request $r, FinPagarService $svc)
    {
        $r->validate(['emp_id' => 'required|integer|min:1', 'situacao' => 'nullable|string|max:10', 'origem' => 'nullable|string|max:14', 'de' => 'nullable|date', 'ate' => 'nullable|date', 'q' => 'nullable|string|max:60']);
        return $this->executar(function () use ($r, $svc) { return $svc->lista((int) $r->input('emp_id'), $r->only(['situacao', 'origem', 'de', 'ate', 'q'])); });
    }

    public function detalhe(Request $r, FinPagarService $svc)
    {
        $r->validate(['emp_id' => 'required|integer|min:1', 'parcela_id' => 'required|integer|min:1']);
        return $this->executar(function () use ($r, $svc) { return $svc->detalhe((int) $r->input('emp_id'), (int) $r->input('parcela_id')); });
    }

    public function conferir(Request $r, FinPagarService $svc)
    {
        $r->validate(['emp_id' => 'required|integer|min:1']);
        return $this->executar(function () use ($r, $svc) { return $svc->conferir((int) $r->input('emp_id')); });
    }

    public function sincronizar(Request $r, FinPagarService $svc)
    {
        $r->validate(['emp_id' => 'required|integer|min:1']);
        return $this->executar(function () use ($r, $svc) { return $svc->sincronizarEmpreendimento((int) $r->input('emp_id')); });
    }

    public function capturar(Request $r, FinPagarBaixaService $svc)
    {
        $r->validate(['emp_id' => 'required|integer|min:1']);
        return $this->executar(function () use ($r, $svc) { return $svc->capturarDoLegado((int) $r->input('emp_id')); });
    }

    public function recuperar(Request $r, FinPagarBaixaService $svc)
    {
        $r->validate(['emp_id' => 'required|integer|min:1']);
        return $this->executar(function () use ($r, $svc) { return $svc->recuperar((int) $r->input('emp_id')); });
    }

    public function baixar(Request $r, FinPagarBaixaService $svc)
    {
        $r->validate([
            'emp_id' => 'required|integer|min:1', 'chave' => 'required|string|max:70', 'data_pagamento' => 'required|date_format:Y-m-d', 'conta_banco' => 'required|integer|min:1', 'observacao' => 'nullable|string|max:500',
            'itens' => 'required|array|min:1|max:50', 'itens.*.parcela_id' => 'required|integer|min:1',
            'itens.*.principal' => 'required|numeric|min:0', 'itens.*.correcao' => 'nullable|numeric|min:0', 'itens.*.juros' => 'nullable|numeric|min:0', 'itens.*.multa' => 'nullable|numeric|min:0', 'itens.*.desconto' => 'nullable|numeric|min:0',
        ]);
        return $this->executar(function () use ($r, $svc) { return $svc->registrarBaixa((int) $r->input('emp_id'), $r->only(['chave', 'data_pagamento', 'conta_banco', 'observacao', 'itens'])); });
    }

    public function estornar(Request $r, FinPagarBaixaService $svc)
    {
        $r->validate(['emp_id' => 'required|integer|min:1', 'baixa_id' => 'required|integer|min:1', 'justificativa' => 'required|string|min:5|max:500']);
        return $this->executar(function () use ($r, $svc) { return $svc->estornar((int) $r->input('emp_id'), (int) $r->input('baixa_id'), (string) $r->input('justificativa')); });
    }
}
