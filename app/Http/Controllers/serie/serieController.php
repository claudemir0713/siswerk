<?php
namespace App\Http\Controllers\serie;

use App\Http\Controllers\Controller;
use App\Models\fluxo;
use App\Models\serie;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;

Paginator::useBootstrap();

class serieController extends Controller
{
    public function listAll(Request $request)
    {
        $filtroCodigo = trim((string) $request->get('codigo', ''));
        $filtroSerie = trim((string) $request->get('serie', ''));
        $filtroNumero = trim((string) $request->get('numero', ''));

        $series = serie::query()
            ->when($filtroCodigo !== '', function ($query) use ($filtroCodigo) {
                $query->where('Cod', $filtroCodigo);
            })
            ->when($filtroSerie !== '', function ($query) use ($filtroSerie) {
                $query->where('Serie', 'like', '%'.$filtroSerie.'%');
            })
            ->when($filtroNumero !== '', function ($query) use ($filtroNumero) {
                $query->where('NumNf', $filtroNumero);
            })
            ->orderBy('Serie')
            ->paginate(15)
            ->withQueryString();

        return view('serie.listAll', compact('series', 'filtroCodigo', 'filtroSerie', 'filtroNumero'));
    }

    public function formAdd()
    {
        $proximoCodigo = ((int) serie::max('Cod')) + 1;
        return view('serie.add', compact('proximoCodigo'));
    }

    public function strore(Request $request)
    {
        $validator = $this->validator($request);
        if ($validator->fails()) {
            return $this->validationResponse($validator->errors()->first());
        }

        if (serie::where('Cod', $request->Cod)->exists()) {
            return $this->errorResponse('Já existe uma série cadastrada com este código.');
        }

        try {
            serie::create([
                'Cod' => $request->Cod,
                'Serie' => mb_strtoupper(trim($request->Serie), 'UTF-8'),
                'NumNf' => $request->NumNf,
            ]);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage());
        }

        return $this->successResponse('Cadastro realizado com sucesso!');
    }

    public function formEdit($id)
    {
        $serie = serie::where('Cod', $id)->firstOrFail();
        return view('serie.edit', compact('serie'));
    }

    public function edit($id, Request $request)
    {
        $validator = $this->validator($request);
        if ($validator->fails()) {
            return $this->validationResponse($validator->errors()->first());
        }

        if ((string) $id !== (string) $request->Cod && serie::where('Cod', $request->Cod)->exists()) {
            return $this->errorResponse('Já existe uma série cadastrada com este código.');
        }

        try {
            $registro = serie::findOrFail($id);
            $registro->Cod = $request->Cod;
            $registro->Serie = mb_strtoupper(trim($request->Serie), 'UTF-8');
            $registro->NumNf = $request->NumNf;
            $registro->save();
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage());
        }

        return $this->successResponse('Cadastro alterado com sucesso!');
    }

    public function destroy(Request $request)
    {
        try {
            if (fluxo::where('CodSerie', $request->id)->exists()) {
                return $this->errorResponse('Série com movimentação. A exclusão não é permitida.', 3500);
            }

            serie::where('Cod', $request->id)->delete();
            return $this->successResponse('Cadastro eliminado com sucesso!');
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage());
        }
    }

    private function validator(Request $request)
    {
        return Validator::make($request->all(), [
            'Cod' => 'required|integer|min:1',
            'Serie' => 'required|string|max:50',
            'NumNf' => 'required|integer|min:0',
        ], [
            'Cod.required' => 'Informe o código.',
            'Cod.integer' => 'O código deve ser numérico.',
            'Serie.required' => 'Informe a série.',
            'Serie.max' => 'A série deve possuir no máximo 50 caracteres.',
            'NumNf.required' => 'Informe o último número da nota.',
            'NumNf.integer' => 'O último número da nota deve ser numérico.',
        ]);
    }

    private function validationResponse($message)
    {
        return response()->json(['message' => 'Error', 'title' => 'Atenção', 'type' => 'warning', 'acao' => '', 'html' => $message, 'timer' => 3000], 200);
    }

    private function errorResponse($message, $timer = 3000)
    {
        return response()->json(['message' => 'Error', 'title' => 'Erro', 'type' => 'error', 'acao' => '', 'html' => $message, 'timer' => $timer], 200);
    }

    private function successResponse($message)
    {
        return response()->json(['message' => 'Success', 'title' => 'Sucesso', 'type' => 'success', 'acao' => 'voltar', 'html' => $message, 'timer' => 800], 200);
    }
}
