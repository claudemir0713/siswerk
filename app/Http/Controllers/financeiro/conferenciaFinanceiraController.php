<?php

namespace App\Http\Controllers\financeiro;

use App\Http\Controllers\Controller;
use App\Services\Comercial\ComPermissao;
use App\Services\Financeiro\FinanceiroEscopo;
use App\Services\Financeiro\FinConferenciaPermissao;
use App\Services\Financeiro\FinConferenciaService;
use App\Services\Terreno\TerrenoException;
use App\Support\BaseEmpresa;
use Illuminate\Http\Request;

/**
 * Financeiro: Conferência Financeira. Tudo é AJAX (JSON); as regras ficam em FinConferenciaService.
 * Acesso: item de menu liberado (menu_usuario) + empresa do usuário + permissão por ação (com_permissoes).
 * Esta etapa só registra e aprova decisões: não altera contratos, parcelas, índices nem o fluxo.
 */
class conferenciaFinanceiraController extends Controller
{
    private const ROTA = 'conferenciaFinanceira.index';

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
        return view('financeiro.conferencia.index', [
            'permissoes' => FinConferenciaPermissao::todas(),
            'cfg' => [
                'situacoes' => config('fin_conferencia.situacoes'), 'tipos' => config('fin_conferencia.tipos'), 'correcoes' => config('fin_conferencia.correcoes'),
                'situacoesDocumento' => config('fin_conferencia.situacoes_documento'), 'minimos' => config('fin_conferencia.minimos'),
            ],
        ]);
    }

    public function lista(Request $r, FinConferenciaService $svc)
    {
        return $this->executar(function () use ($r, $svc) { return $svc->lista($r->only(['situacao', 'tipo', 'q'])); });
    }

    public function detalhe(Request $r, FinConferenciaService $svc)
    {
        $r->validate(['id' => 'required|integer|min:1']);
        return $this->executar(function () use ($r, $svc) { return $svc->detalhe((int) $r->input('id')); });
    }

    public function acao(Request $r, FinConferenciaService $svc)
    {
        $r->validate(['id' => 'required|integer|min:1', 'acao' => 'required|string|max:20', 'versao' => 'required|integer|min:1']);
        return $this->executar(function () use ($r, $svc) {
            return $svc->acao((int) $r->input('id'), (string) $r->input('acao'), $r->only(['versao', 'correcao_tipo', 'correcao_valor', 'correcao_texto', 'decisao_texto', 'proposta_versao']));
        });
    }

    public function documento(Request $r, FinConferenciaService $svc)
    {
        $r->validate(['id' => 'required|integer|min:1', 'doc_id' => 'required|integer|min:1', 'situacao' => 'required|string|max:12']);
        return $this->executar(function () use ($r, $svc) {
            return $svc->documento((int) $r->input('id'), (int) $r->input('doc_id'), $r->only(['situacao', 'referencia', 'observacao']));
        });
    }
}
