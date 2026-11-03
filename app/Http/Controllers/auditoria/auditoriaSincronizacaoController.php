<?php

namespace App\Http\Controllers\auditoria;

use App\Http\Controllers\Controller;
use App\Services\Auditoria\AuditoriaSincronizacaoException;
use App\Services\Auditoria\AuditoriaSincronizacaoService;
use App\Support\BasesSincronizadas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Auditoria de sincronizacao de produtos e contas entre as tres bases. */
class auditoriaSincronizacaoController extends Controller
{
    public function index()
    {
        $basesSincronizadas = BasesSincronizadas::nomes();
        $situacoes = AuditoriaSincronizacaoService::SITUACOES;
        return view('auditoria_sincronizacao.index', compact('basesSincronizadas', 'situacoes'));
    }

    /** Checagem geral de um tipo (somente leitura). */
    public function checar(Request $request, AuditoriaSincronizacaoService $auditoria)
    {
        $dados = $request->validate(['tipo' => ['required', Rule::in(AuditoriaSincronizacaoService::TIPOS)]]);
        try {
            return response()->json($auditoria->checar($dados['tipo']));
        } catch (\Throwable $e) {
            return $this->erro($e);
        }
    }

    /** Comparacao campo a campo de um codigo (somente leitura). */
    public function detalhe(Request $request, AuditoriaSincronizacaoService $auditoria)
    {
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(AuditoriaSincronizacaoService::TIPOS)],
            'codigo' => ['required', 'integer', 'min:1'],
        ]);
        try {
            return response()->json($auditoria->detalhe($dados['tipo'], (int) $dados['codigo']));
        } catch (AuditoriaSincronizacaoException $e) {
            return $this->bloqueio($e);
        } catch (\Throwable $e) {
            return $this->erro($e);
        }
    }

    /** Gera o registro somente na base faltante e devolve a checagem atualizada. */
    public function gerar(Request $request, AuditoriaSincronizacaoService $auditoria)
    {
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(AuditoriaSincronizacaoService::TIPOS)],
            'codigo' => ['required', 'integer', 'min:1'],
            'base' => ['required', Rule::in(BasesSincronizadas::BASES)],
        ]);
        try {
            $resultado = $auditoria->gerar($dados['tipo'], (int) $dados['codigo'], $dados['base']);
        } catch (AuditoriaSincronizacaoException $e) {
            return $this->bloqueio($e);
        } catch (\Throwable $e) {
            return $this->erro($e);
        }
        return response()->json(['type' => 'success', 'title' => 'Cadastro gerado', 'html' => e($resultado['mensagem'])] + $resultado);
    }

    /** Previa de "Gerar todos os faltantes": liberados e bloqueados (somente leitura). */
    public function previaLote(Request $request, AuditoriaSincronizacaoService $auditoria)
    {
        $dados = $request->validate(['tipo' => ['required', Rule::in(AuditoriaSincronizacaoService::TIPOS)]]);
        try {
            return response()->json($auditoria->previaLote($dados['tipo']));
        } catch (\Throwable $e) {
            return $this->erro($e);
        }
    }

    /** Gera, um por vez, os faltantes selecionados na previa. Enviado como JSON (sem limite de max_input_vars). */
    public function gerarLote(Request $request, AuditoriaSincronizacaoService $auditoria)
    {
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(AuditoriaSincronizacaoService::TIPOS)],
            'itens' => ['required', 'array', 'min:1', 'max:5000'],
            'itens.*.codigo' => ['required', 'integer', 'min:1'],
            'itens.*.base' => ['required', Rule::in(BasesSincronizadas::BASES)],
            'itens.*.origem' => ['nullable', Rule::in(BasesSincronizadas::BASES)],
            'itens.*.com_aviso' => ['nullable', 'boolean'],
        ]);
        try {
            return response()->json($auditoria->gerarLote($dados['tipo'], $dados['itens']));
        } catch (AuditoriaSincronizacaoException $e) {
            return $this->bloqueio($e);
        } catch (\Throwable $e) {
            return $this->erro($e);
        }
    }

    private function bloqueio(AuditoriaSincronizacaoException $e)
    {
        $status = in_array($e->getCode(), [404, 409, 422, 500], true) ? $e->getCode() : 422;
        return response()->json(['type' => $status === 500 ? 'error' : 'warning', 'title' => $status === 500 ? 'Erro' : 'Geração bloqueada', 'html' => e($e->getMessage())], $status);
    }

    private function erro(\Throwable $e)
    {
        report($e);
        return response()->json(['type' => 'error', 'title' => 'Erro', 'html' => config('app.debug') ? e($e->getMessage()) : 'Não foi possível concluir a auditoria.'], 500);
    }
}
