<?php

namespace App\Http\Controllers\prod;

use App\Http\Controllers\Controller;
use App\Models\proConversao;
use App\Models\proGrupo;
use App\Models\proSubGrupo;
use App\Services\Produto\ProdutoSincronizacaoException;
use App\Services\Produto\ProdutoSincronizadoService;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\DB;
use App\Models\prod;
use App\Models\und_medida;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
Paginator::useBootstrap();


class prodController extends Controller
{
    public function listAllProd(Request $request){
        $filtroProduto = $request->get('descricao');
        $filtroCodigo = $request->get('codigo');

        $filtros=[];
        if($request->get('descricao')){
            $filtros[]=['descricao','like','%'.$request->get('descricao').'%'];
        }
        if($request->get('codigo')){
            $filtros[]=['Id','=',$request->get('codigo')];
        }
        $prod = prod::where($filtros)->orderBy('descricao')->Paginate(10);
        return view('prod.listAllProd' , compact('prod','filtroProduto','filtroCodigo'));
    }

    public function formAddProd(Request $request, ProdutoSincronizadoService $sincronizacao){
        $proGrupo = proGrupo::orderBy('gru_des')->get();
        $und_medida = und_medida::orderBy('descricao')->get();
        $basesSincronizadas = $sincronizacao->nomesBases();

        // Vindo do modal "Definir codigo do item" (analise da solicitacao): so descricao
        // e unidade chegam por GET; a unidade so e marcada se existir no cadastro.
        $preDescricao = mb_substr(trim((string) $request->query('descricao', '')), 0, 100);
        $preUnidade = '';
        $unidadePedida = mb_strtoupper(trim((string) $request->query('unidade', '')));
        if ($unidadePedida !== '') {
            $encontrada = $und_medida->first(function ($und) use ($unidadePedida) {
                return mb_strtoupper(trim((string) $und->und)) === $unidadePedida;
            });
            $preUnidade = $encontrada ? $encontrada->und : '';
        }

        return view('prod.addProd',compact('proGrupo','und_medida','basesSincronizadas','preDescricao','preUnidade'));
    }

    public function stroreProd(Request $request, ProdutoSincronizadoService $sincronizacao)
    {
        $dados = $this->validarProduto($request);

        try {
            $produto = $sincronizacao->cadastrar($dados, $this->basesDaRequisicao($request));
        } catch (ProdutoSincronizacaoException $e) {
            return response()->json([
                'message' => 'Error',
                'title' => $e->getCode() === 422 ? 'Cadastro bloqueado' : 'Erro',
                'type' => $e->getCode() === 422 ? 'warning' : 'error',
                'acao' => '',
                'html' => $e->getMessage(),
                'timer' => null,
            ], $e->getCode() ?: 500);
        } catch (\Throwable $e) {
            return $this->respostaErro($e);
        }

        return response()->json([
            'message' => 'Success',
            'title' => 'Produto cadastrado com sucesso',
            'type' => 'success',
            'acao' => 'voltar',
            'html' => view('prod._resultado_sincronizacao', compact('produto'))->render(),
            'timer' => null,
            'produto' => ['codigo' => $produto['codigo'], 'descricao' => $produto['descricao']],
        ], 200);
    }

    /** Previa do cadastro sincronizado: correspondencias, duplicidade e codigo comum. */
    public function validarBases(Request $request, ProdutoSincronizadoService $sincronizacao)
    {
        try {
            return response()->json($sincronizacao->analisar($request->all(), $this->basesDaRequisicao($request)));
        } catch (\Throwable $e) {
            return $this->respostaErro($e);
        }
    }

    public function formEditProd($idProd)
    {
        $prod = prod::where('Id','=',$idProd)->first();
        $proConversao = proConversao::where('id_prod',$idProd)->get();
        $proGrupo = proGrupo::orderBy('gru_des')->get();
        $proSubGrupo = proSubGrupo::where('gru_cod',$prod->gru_cod)->orderBy('sub_des')->get();
        $und_medida = und_medida::orderBy('descricao')->get();

        return view('prod.editProd' , compact('prod','proConversao','proGrupo','proSubGrupo','und_medida'));
    }
    public function edit($prod, Request $request)
    {
        $dados = $this->validarProduto($request);

        try {
            DB::connection((new prod())->getConnectionName())->transaction(function () use ($prod, $dados) {
                $produto = prod::findOrFail($prod);
                $produto->fill([
                    'gru_cod' => $dados['grupo'],
                    'sub_cod' => $dados['SubGrupo'],
                    'descricao' => trim($dados['descricao']),
                    'und' => $dados['und'],
                    'tipo' => $dados['tipo'],
                    'mov_estoque' => $dados['mov_estoque'],
                ]);
                $produto->save();
                $produto->prodConversao()->delete();
                $this->salvarConversoes($produto, $dados);
            });
        } catch (\Throwable $e) {
            return $this->respostaErro($e);
        }

        return $this->respostaSucesso('Produto alterado com sucesso!');
    }

    /** todas_bases=0 (cadastro a partir da nota de compra) grava so na base ativa; sem o campo, segue em todas as bases. */
    private function basesDaRequisicao(Request $request): ?array
    {
        if ($request->has('todas_bases') && !$request->boolean('todas_bases')) {
            return [session('base')];
        }
        return null;
    }

    private function validarProduto(Request $request): array
    {
        return $request->validate([
            'grupo' => ['required', 'integer'],
            'SubGrupo' => ['required', 'integer'],
            'descricao' => ['required', 'string', 'max:100'],
            'und' => ['required', 'string', 'max:20'],
            'tipo' => ['required', 'string', 'max:20'],
            'mov_estoque' => ['required'],
            'und_conv' => ['nullable', 'array'],
            'und_conv.*' => ['nullable', 'string', 'max:20'],
            'conversao' => ['nullable', 'array'],
            'conversao.*' => ['nullable', 'numeric', 'gt:0'],
            'operador' => ['nullable', 'array'],
            'operador.*' => ['nullable', 'in:*,/'],
        ], [
            'grupo.required' => 'Selecione o grupo.',
            'SubGrupo.required' => 'Selecione o subgrupo.',
            'descricao.required' => 'Informe a descricao do produto.',
            'und.required' => 'Selecione a unidade de medida.',
            'tipo.required' => 'Selecione o tipo do produto.',
            'mov_estoque.required' => 'Informe se o produto movimenta estoque.',
            'conversao.*.numeric' => 'O fator de conversao deve ser numerico.',
            'conversao.*.gt' => 'O fator de conversao deve ser maior que zero.',
        ]);
    }

    private function salvarConversoes(prod $produto, array $dados): void
    {
        $unidades = $dados['und_conv'] ?? [];
        $fatores = $dados['conversao'] ?? [];
        $operadores = $dados['operador'] ?? [];

        foreach ($unidades as $indice => $unidade) {
            if ($unidade === null || $unidade === '') {
                continue;
            }
            proConversao::create([
                'id_prod' => $produto->Id,
                'und' => $unidade,
                'fator' => $fatores[$indice] ?? 1,
                'operador' => $operadores[$indice] ?? '*',
            ]);
        }
    }

    private function respostaSucesso(string $mensagem)
    {
        return response()->json([
            'message' => 'Success',
            'title' => 'Sucesso',
            'type' => 'success',
            'acao' => 'voltar',
            'html' => $mensagem,
            'timer' => 800,
        ], 200);
    }

    private function respostaErro(\Throwable $e)
    {
        report($e);
        return response()->json([
            'message' => 'Error',
            'title' => 'Erro',
            'type' => 'error',
            'acao' => '',
            'html' => config('app.debug') ? $e->getMessage() : 'Nao foi possivel salvar o produto.',
            'timer' => 4000,
        ], 500);
    }

    public function destroy(prod $prod, Request $request)
    {
        $filtroProduto = $request->get('descricao');
        $prod->delete();
        $prod = prod::orderBy('descricao')->Paginate(10);
        return view('prod.listAllProd',compact('prod','filtroProduto'));
    }


    public function grupo_subGrupo(Request $request)
    {
        $grupo = $request->grupo;
        $subGrupo = proSubGrupo::where('gru_cod',$grupo)->get();
        return response()->json($subGrupo);
    }

}
