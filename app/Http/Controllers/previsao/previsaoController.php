<?php

namespace App\Http\Controllers\previsao;

use App\Helpers\addFluxo;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ca;
use App\Models\conta;
use App\Models\fluxo;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
Paginator::useBootstrap();




class previsaoController extends Controller
{
    public function listAll(Request $request ){
        $dateForm = array_filter([
            'Desp'     => $request->input('Desp', session('dateForm.Desp')),
            'CodCa'    => $request->input('CodCa', session('dateForm.CodCa')),
            'dti'      => $request->input('dti', session('dateForm.dti')),
            'dtf'      => $request->input('dtf', session('dateForm.dtf')),
        ], fn ($v) => !is_null($v) && $v !== '');
        session()->put('dateForm', $dateForm);

        $query = fluxo::leftJoin('conta','conta.Cod','fluxo.Desp')
            ->leftJoin('ca','ca.Cod','fluxo.CodCa')
            ->select([
                'fluxo.N'
                ,'fluxo.Desp'
                ,'fluxo.CodCa'
                ,'fluxo.Obs'
                ,'fluxo.Tipo'
                ,'fluxo.Doc'
                ,'fluxo.DataVencBaixa'
                ,'fluxo.ValorVenc'
                ,'conta.Conta'
                ,'ca.Ca'
            ])
            ->where('Desp', '>', 0)
            ->whereNull('Fornecedor')
            ->when(!empty($dateForm['Desp'] ?? null), function ($q) use ($dateForm) {
                $q->where('Desp', '=', $dateForm['Desp']);
            })
            ->when(!empty($dateForm['CodCa'] ?? null), function ($q) use ($dateForm) {
                $q->where('CodCa', '=', $dateForm['CodCa']);
            })
            ->when(!empty($dateForm['dti'] ?? null), function ($q) use ($dateForm) {
                $q->where('DataVencBaixa', '>=', $dateForm['dti']);
            })
            ->when(!empty($dateForm['dtf'] ?? null), function ($q) use ($dateForm) {
                $q->where('DataVencBaixa', '<=', $dateForm['dtf']);
            })
            ->orderBy('DataVencBaixa', 'ASC');

        // dd($query->toSql(), $query->getBindings());
        $previsao = $query->get();

        $conta = conta::orderby('Conta')->get();
        $ca = ca::orderby('Ca')->get();
        return view('previsao.listAll' , compact('previsao','conta','ca','dateForm' ));
    }
    public function formAdd()
    {
        $ca = ca::orderBy('Ca')->get();
        $conta = conta::orderBy('Conta')->get();
        return view('previsao.add',compact('ca','conta'));
    }
    public function store(Request $request)
    {
        $parcelas       = (int)$request->parcelas;
        $Tipo           = $request->Tipo;
        $NF             = null;
        $CodSerie       = null;
        $Dpl            = null;
        $Boleto         = 'Não';
        $Imprimir       = 'Sim';
        $Lanc           = null;
        $Doc            = 'Provisão';
        $Fornecedor     = null;
        $CodCa          = $request->CodCa;
        $Desp           = $request->CodConta;
        $Valor          = null;
        $DataCom        = null;
        $DataVenc       = null;
        $ValorVenc      = Helper::formataValor($request->ValorVenc);
        $DataVencBaixa  = $request->DataVencBaixa;
        $DataPagto      = null;
        $ValorPagto     = null;
        $Obs            = $request->Obs;
        $CodBancoMov    = null;
        $DataConc       = null;

        //Base de DataVencBaixa (normaliza para início do dia, opcional)
        $dataBase = Carbon::parse($request->DataVencBaixa)->startOfDay();
        for ($i = 0; $i < $parcelas; $i++) {
            // Para a parcela 1, somamos +0 meses; para a 2, +1; etc.
            $DataVencBaixaParcela = $dataBase->copy()->addMonthsNoOverflow($i);
            // Se quiser formatar a data para 'Y-m-d' (depende do que addFluxo espera):
            $DataVencBaixa = $DataVencBaixaParcela->format('Y-m-d');
            $fluxo = addFluxo::addFluxo($Tipo, $NF, $CodSerie, $Dpl, $Boleto, $Imprimir, $Lanc, $Doc, $Fornecedor, $CodCa, $Desp, $Valor, $DataCom, $DataVenc, $ValorVenc, $DataVencBaixa, $DataPagto, $ValorPagto, $Obs, $CodBancoMov, $DataConc);
        }
        return $fluxo;

    }
    public function formEdit($N)
    {
        $ca = ca::orderBy('Ca')->get();
        $conta = conta::orderBy('Conta')->get();
        $provisao = fluxo::find($N);
        return view('previsao.edit',compact('provisao','ca','conta'));
    }

    public function edit($N, Request $request)
    {
        try{
            $fluxo = fluxo::find($N);
            $fluxo->Tipo        = $request->Tipo;
            $fluxo->CodCa       = $request->CodCa;
            $fluxo->Desp        = $request->CodConta;
            $fluxo->ValorVenc   = ($request->Tipo=='DÉBITO')? Helper::formataValor($request->ValorVenc)*-1 : Helper::formataValor($request->ValorVenc);
            $fluxo->DataVencBaixa= $request->DataVencBaixa;
            $fluxo->Obs         = $request->Obs;
            $fluxo->save();
        }catch(\Exception $e){
            return response()->json([
                'message'   => 'Error',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => '',
                'html'      => $e->getMessage(),
                'timer'     => 3000
            ], 200);
        }
        return response()->json([
                'message'   => 'Success',
                'title'     => 'Success',
                'type'      => 'success',
                'acao'      => 'voltar',
                'html'      => 'Cadastro alterado com sucesso!',
                'timer'     => 500
            ], 200);

    }

    public function destroy(Request $request){
        $id = $request->id;
        fluxo::where('N',$id)->delete();
        return response()->json([
                'message'   => 'Success',
                'title'     => 'Success',
                'type'      => 'success',
                'acao'      => 'voltar',
                'html'      => 'Cadastro Eliminado!',
                'timer'     => 500
            ], 200);

    }
    public function destroyVario(Request $request){

        $ns = (array) $request->input('N', []);
        $ns = array_map('intval', $ns);
        try{
            fluxo::whereIn('N', $ns)->delete();
        }catch(\Exception $e){
            return response()->json([
                'message'   => 'Error',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => '',
                'html'      => $e->getMessage(),
                'timer'     => 3000
            ], 200);
        }
        return response()->json([
                'message'   => 'Success',
                'title'     => 'Success',
                'type'      => 'success',
                'acao'      => 'voltar',
                'html'      => 'Cadastro Eliminado com sucesso!',
                'timer'     => 500
            ], 200);
    }


}
