<?php

namespace App\Http\Controllers\requisicao;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\requisicao;
use App\Models\ca;
use App\Models\prod;
use App\Models\conta;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
Paginator::useBootstrap();

use Illuminate\Support\Facades\DB;



class requsicaoController extends Controller
{
    public function listAll(){
        $filtros=[];
        $requisicoes = requisicao::select([
                                    'requis.Id'
                                    , 'requis.data'
                                    , 'requis.solicitante'
                                    , 'requis.Status'
                                    , 'requis.Tipo'
                                    , 'requis.Atualiza'
                                    , 'requis.Cod_Prod'
                                    , 'requis.Qtd_solicitada'
                                    , 'requis.Qtd_baixada'
                                    , 'requis.Valor'
                                    , 'requis.Data_baixa'
                                    , 'requis.Despesa'
                                    , 'requis.Centro_custo'
                                    , 'requis.Id_origem'
                                    , 'requis.origem'
                                    , 'requis.obs'
                                    , 'ca.Cod as destino_id'
                                    , 'ca.ca as destino'
                                    , 'origem.Cod as origem_id'
                                    , 'origem.ca as origem'
                                    , 'conta.Conta'
                                    , 'prod.descricao as produto'
                                ])
                                ->leftjoin('ca','ca.Cod','requis.Centro_custo')
                                ->leftjoin('ca as origem','origem.Cod','requis.Id_origem')
                                ->leftjoin('conta','conta.cod','requis.Despesa')
                                ->leftjoin('prod','prod.Id','requis.Cod_Prod')
                                ->where($filtros)
                                ->orderBy('requis.Id','desc')
                                ->Paginate(5);

        return view('requisicao.listAllRquisicao',compact('requisicoes'));
    }

    public function formAddRequisicao(){
        $contas  =  conta::orderBy('Conta')->get();
        $cas = ca::whereBetween('Cod',[2000,2999])->orWhere('Cod','7000')->orderBy('Ca')->get();
        $materiais = prod::orderBy('descricao')->get();
        // dd($cas);
        return view('requisicao.addRquisicao', compact('cas','contas','materiais'));
    }

    public function formEditRequisicao(){

    }

    public function destroy(requisicao $requisicao){
        $requisicao->delete();
        return redirect()->route('requisicao.listAll');

    }
    public function store(Request $request){
        $id_produto = $request->material;
        try{
            $Valor = DB::connection(session('base'))->select("SELECT vl_unt  FROM  nfc_itens WHERE id_prod = $id_produto ORDER BY Id DESC LIMIT 1");
            $vl_unt =$Valor[0]->vl_unt;
            $requisicao = new requisicao();
            $requisicao->DATA		    = $request->data;
            $requisicao->solicitante    = Auth()->user()->usuario;
            $requisicao->Tipo		    = 'M';
            $requisicao->Atualiza		= 'M';
            $requisicao->Status		    = 'Baixado';
            $requisicao->Cod_Prod		= $id_produto;
            $requisicao->Qtd_solicitada	= $request->qtd;
            $requisicao->Qtd_baixada	= $request->qtd;
            $requisicao->Valor		    = $request->qtd * $vl_unt;
            $requisicao->Data_baixa		= $request->data;
            $requisicao->Despesa		= $request->despesa;
            $requisicao->Centro_custo	= $request->destino;
            $requisicao->Id_origem		= $request->origem;
            $requisicao->origem		    = '';
            $requisicao->obs		    = '';

            $requisicao->save();
            $erro='Success';

        }
        catch(\Exception $e){
            $erro=$e;
        }
        return response()->json($erro);
    }
}
