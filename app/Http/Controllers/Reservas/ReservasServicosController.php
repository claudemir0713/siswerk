<?php

namespace App\Http\Controllers\Reservas;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\ReservasServicos;
use App\Helpers\Helper;
use Illuminate\Pagination\Factory;
use Illuminate\Pagination\LengthAwarePaginator;



class ReservervasServicosController extends Controller
{
    public function listAllServico(Request $request ){
        $filtroServico = $request->get('servico');
        $filtros=[];
        if($request->get('servico')){
            $filtros[]=['servico','like',$request->get('servico').'%'];
        }
        $servicos = ReservasServicos::where($filtros)->orderBy('servico', 'ASC')->simplePaginate(20);

        return view('servico.listAllServico' , compact('servicos','filtroServico'));
    }

    public function formAddServico()
    {
        return view('servico.addServico');
    }

    public function stroreServico(Request $request)
    {
        $servico = new ReservasServicos([
            "servico"  => $request->servico
        ]);

        $servico->save();

        //return redirect()->route('clientes.formAddClientes')->with('success','Cadastro efetuado com sucesso!');
        return null;
    }
    public function formEditServico($idServico)
    {
        $servico = ReservasServicos::where('Id','=',$idServico)->first();
        return view('servico.editServico' , compact('servico'));
    }
    public function edit($idServico, Request $request)
    {

        $servico = ReservasServicos::find($idServico);
        $servico->servico        =  $request->servico;
        $servico->save();
        //return redirect()->route('clientes.listAll');
        return null;
    }
}
