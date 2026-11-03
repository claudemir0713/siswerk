<?php

namespace App\Http\Controllers\base;

use App\Http\Controllers\Controller;
use App\Services\NovaBase\NovaBaseException;
use App\Services\NovaBase\NovaBaseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Rotina "Criar nova base": assistente em 4 etapas (identificacao, conteudo, usuarios, revisao). */
class novaBaseController extends Controller
{
    public function index(NovaBaseService $nova)
    {
        $this->autorizar();
        return view('nova_base.index', [
            'modelos' => $nova->modelos(),
            'usuarios' => $nova->usuarios(),
            'classificacao' => $nova->classificacao(),
            'etapas' => NovaBaseService::ETAPAS,
        ]);
    }

    /** Etapa 1: valida a identificacao sem gravar nada. */
    public function validar(Request $request, NovaBaseService $nova)
    {
        $this->autorizar();
        return $this->resposta(function () use ($request, $nova) {
            $nova->validarIdentificacao($request->only(['nome_exibicao', 'codigo', 'banco_novo', 'base_modelo']));
            return ['success' => true];
        });
    }

    /** Etapas 1 a 3 concluidas: registra a solicitacao pendente e devolve o resumo da revisao. */
    public function preparar(Request $request, NovaBaseService $nova)
    {
        $this->autorizar();
        return $this->resposta(function () use ($request, $nova) {
            $resumo = $nova->preparar(
                $request->only(['nome_exibicao', 'codigo', 'banco_novo', 'base_modelo', 'cadastros_basicos', 'usuarios']),
                (int) auth()->id(),
                $request->ip()
            );
            return ['success' => true, 'resumo' => $resumo];
        });
    }

    /** Etapa 4: executa (unica vez por solicitacao) apos a confirmacao explicita. */
    public function executar(Request $request, NovaBaseService $nova)
    {
        $this->autorizar();
        $dados = $request->validate(['operacao' => ['required', 'string', 'size:36'], 'confirmacao' => ['required', 'string', 'max:64']]);
        return $this->resposta(function () use ($dados, $nova) {
            $relatorio = $nova->executar($dados['operacao'], (int) auth()->id(), $dados['confirmacao']);
            Log::info('Nova base criada', ['usuario_id' => auth()->id(), 'banco' => $relatorio['banco_novo'], 'operacao' => $dados['operacao']]);
            return ['success' => true, 'message' => 'Base criada com sucesso.', 'relatorio' => $relatorio];
        });
    }

    public function andamento(Request $request, NovaBaseService $nova)
    {
        $this->autorizar();
        $dados = $request->validate(['operacao' => ['required', 'string', 'size:36']]);
        return $this->resposta(function () use ($dados, $nova) {
            return ['success' => true] + $nova->andamento($dados['operacao'], (int) auth()->id());
        });
    }

    /** Acesso pelo menu: o usuario precisa ter este item liberado em Menu Usuario. */
    private function autorizar(): void
    {
        $permitido = DB::table('menu_usuario')
            ->join('menu', 'menu.id', '=', 'menu_usuario.menuId')
            ->where('menu_usuario.usuarioId', auth()->id())
            ->where('menu.rota', config('nova_base.rota_menu'))
            ->whereNull('menu_usuario.deleted_at')
            ->exists();
        abort_unless($permitido, 403, 'Você não tem permissão para criar bases.');
    }

    private function resposta(callable $acao)
    {
        try {
            return response()->json($acao());
        } catch (NovaBaseException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'erros' => $e->erros ?: [$e->getMessage()]], 422);
        } catch (\Throwable $e) {
            Log::error('Nova base: ' . $e->getMessage(), ['usuario_id' => auth()->id()]);
            return response()->json(['success' => false, 'message' => 'Erro interno ao processar a solicitação. Consulte o log.', 'erros' => ['Erro interno ao processar a solicitação.']], 500);
        }
    }
}
