<?php
namespace App\Http\Controllers\banco;
use App\Http\Controllers\Controller;
use App\Models\bancos;
use App\Models\ca;
use App\Models\fluxo;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;
Paginator::useBootstrap();
class bancoController extends Controller
{
    public function listAll(Request $request)
    {
        $filtros=['cod'=>trim((string)$request->get('cod','')),'banco'=>trim((string)$request->get('banco','')),'tipoConta'=>trim((string)$request->get('tipoConta','')),'ConsSaldo'=>trim((string)$request->get('ConsSaldo','')),'MonitoraAplicacao'=>trim((string)$request->get('MonitoraAplicacao',''))];
        $banco=bancos::query()->when($filtros['cod']!=='',fn($q)=>$q->where('Cod',$filtros['cod']))->when($filtros['banco']!=='',fn($q)=>$q->where('Banco','like','%'.$filtros['banco'].'%'))->when($filtros['tipoConta']!=='',fn($q)=>$q->where('tipoConta',$filtros['tipoConta']))->when($filtros['ConsSaldo']!=='',fn($q)=>$q->where('ConsSaldo',$filtros['ConsSaldo']))->when($filtros['MonitoraAplicacao']!=='',fn($q)=>$q->where('MonitoraAplicacao',$filtros['MonitoraAplicacao']))->orderBy('Banco')->paginate(15)->withQueryString();
        return view('banco.listAll',compact('banco','filtros'));
    }
    public function formAdd(){$ca=ca::where('tipo_ca','D')->orderBy('Cod')->get();return view('banco.add',compact('ca'));}
    public function strore(Request $request)
    {
        $v=$this->validator($request);if($v->fails())return $this->validationResponse($v->errors()->first());
        if(bancos::where('Cod',$request->Cod)->exists())return $this->errorResponse('Já existe um banco cadastrado com este código.');
        try{bancos::create(['Cod'=>$request->Cod,'Banco'=>mb_strtoupper(trim($request->Banco),'UTF-8'),'ConsSaldo'=>$request->ConsSaldo,'ContCheque'=>0,'cod_ca'=>$request->cod_ca,'MonitoraAplicacao'=>$request->MonitoraAplicacao,'tipoConta'=>$request->tipoConta]);}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
        return $this->successResponse('Banco cadastrado com sucesso!');
    }
    public function formEdit($N){$banco=bancos::findOrFail($N);$ca=ca::where('tipo_ca','D')->orderBy('Cod')->get();return view('banco.edit',compact('banco','ca'));}
    public function edit($N,Request $request)
    {
        $v=$this->validator($request);if($v->fails())return $this->validationResponse($v->errors()->first());$registro=bancos::find($N);if(!$registro)return $this->errorResponse('Banco não encontrado.');
        if((string)$registro->Cod!==(string)$request->Cod&&bancos::where('Cod',$request->Cod)->exists())return $this->errorResponse('Já existe um banco cadastrado com este código.');
        try{$registro->Cod=$request->Cod;$registro->Banco=mb_strtoupper(trim($request->Banco),'UTF-8');$registro->ConsSaldo=$request->ConsSaldo;$registro->cod_ca=$request->cod_ca;$registro->MonitoraAplicacao=$request->MonitoraAplicacao;$registro->tipoConta=$request->tipoConta;$registro->save();}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
        return $this->successResponse('Banco alterado com sucesso!');
    }
    public function destroy(Request $request)
    {
        try{if(fluxo::where('CodBancoMov',$request->id)->exists())return $this->errorResponse('Banco com movimentação. A exclusão não é permitida.',3500);bancos::where('N',$request->id)->delete();return $this->successResponse('Banco eliminado com sucesso!');}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
    }
    private function validator(Request $r){return Validator::make($r->all(),['Cod'=>'required','Banco'=>'required|string|max:255','ConsSaldo'=>'required|in:S,N','cod_ca'=>'nullable|integer','MonitoraAplicacao'=>'required|in:S,N','tipoConta'=>'required|string|max:50'],['Cod.required'=>'Informe o código.','Banco.required'=>'Informe o banco.','tipoConta.required'=>'Informe o tipo da conta.']);}
    private function validationResponse($m){return response()->json(['message'=>'Error','title'=>'Atenção','type'=>'warning','acao'=>'','html'=>$m,'timer'=>3000],200);}
    private function errorResponse($m,$t=3000){return response()->json(['message'=>'Error','title'=>'Erro','type'=>'error','acao'=>'','html'=>$m,'timer'=>$t],200);}
    private function successResponse($m){return response()->json(['message'=>'Success','title'=>'Sucesso','type'=>'success','acao'=>'voltar','html'=>$m,'timer'=>800],200);}
}
