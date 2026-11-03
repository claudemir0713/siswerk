<?php
namespace App\Http\Controllers\ca;
use App\Http\Controllers\Controller;
use App\Models\ca;
use App\Models\documento_modelo;
use App\Models\fluxo;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
Paginator::useBootstrap();
class CaController extends Controller
{
    public function listAllCa(Request $request)
    {
        $filtros=['cod'=>trim((string)$request->get('cod','')),'ca'=>trim((string)$request->get('ca','')),'tipo_ca'=>trim((string)$request->get('tipo_ca',''))];
        $ca=ca::query()->when($filtros['cod']!=='',fn($q)=>$q->where('Cod',$filtros['cod']))->when($filtros['ca']!=='',fn($q)=>$q->where('Ca','like','%'.$filtros['ca'].'%'))->when($filtros['tipo_ca']!=='',fn($q)=>$q->where('tipo_ca',$filtros['tipo_ca']))->orderBy('Ca')->paginate(15)->withQueryString();
        return view('ca.listAllCa',compact('ca','filtros'));
    }
    public function formAddCa(){ $novoCc=(int)(ca::where('tipo_ca','D')->max('Cod')??0)+1;$contrato=documento_modelo::where('tipo','Contrato')->orderBy('descricao')->get(['id','descricao']);return view('ca.addCa',compact('novoCc','contrato')); }
    public function strore(Request $request)
    {
        $v=$this->validator($request);if($v->fails())return $this->validationResponse($v->errors()->first());
        if(ca::where('Cod',$request->Cod)->where('tipo_ca',$request->tipo_ca)->exists())return $this->errorResponse('Já existe um centro de atividade com este código e tipo.');
        try{ca::create($this->data($request));}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
        return $this->successResponse('Centro de atividade cadastrado com sucesso!');
    }
    public function formEditCa($id){$ca=ca::findOrFail($id);$contrato=documento_modelo::where('tipo','Contrato')->orderBy('descricao')->get(['id','descricao']);return view('ca.editCa',compact('ca','contrato'));}
    public function edit($id,Request $request)
    {
        $v=$this->validator($request);if($v->fails())return $this->validationResponse($v->errors()->first());$registro=ca::find($id);if(!$registro)return $this->errorResponse('Centro de atividade não encontrado.');
        if(((string)$registro->Cod!==(string)$request->Cod||$registro->tipo_ca!==$request->tipo_ca)&&ca::where('Cod',$request->Cod)->where('tipo_ca',$request->tipo_ca)->exists())return $this->errorResponse('Já existe um centro de atividade com este código e tipo.');
        try{$registro->fill($this->data($request));$registro->save();}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
        return $this->successResponse('Centro de atividade alterado com sucesso!');
    }
    public function destroy(Request $request)
    {
        try{$registro=ca::find($request->id);if(!$registro)return $this->errorResponse('Centro de atividade não encontrado.');if(fluxo::where('CodCa',$registro->Cod)->exists())return $this->errorResponse('Centro de atividade com movimentação. A exclusão não é permitida.',3500);$registro->delete();return $this->successResponse('Centro de atividade eliminado com sucesso!');}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
    }
    public function buscaCep(Request $request){return response()->json(DB::connection(session('base'))->table('ca')->where('cep',$request->get('cep'))->first());}
    private function data(Request $r){return ['Cod'=>$r->Cod,'Ca'=>mb_strtoupper(trim($r->Ca),'UTF-8'),'tipo_ca'=>$r->tipo_ca,'contrato_id'=>$r->contrato_id?:null,'cep'=>$r->Cep,'uf'=>$r->Uf,'cidade'=>$r->Mun,'endereco'=>$r->Ender,'bairro'=>$r->Bairro,'cnpj'=>$r->cnpj1,'nome_obra'=>$r->nome_obra,'incorporacao'=>$r->incorporacao,'prev_conclusao'=>$r->prev_conclusao?:null];}
    private function validator(Request $r){return Validator::make($r->all(),['Cod'=>'required','Ca'=>'required|string|max:255','tipo_ca'=>'required|in:D,C','contrato_id'=>'nullable|integer','prev_conclusao'=>'nullable|date'],['Cod.required'=>'Informe o código.','Ca.required'=>'Informe o centro de atividade.','tipo_ca.required'=>'Informe o tipo.']);}
    private function validationResponse($m){return response()->json(['message'=>'Error','title'=>'Atenção','type'=>'warning','acao'=>'','html'=>$m,'timer'=>3000],200);}
    private function errorResponse($m,$t=3000){return response()->json(['message'=>'Error','title'=>'Erro','type'=>'error','acao'=>'','html'=>$m,'timer'=>$t],200);}
    private function successResponse($m){return response()->json(['message'=>'Success','title'=>'Sucesso','type'=>'success','acao'=>'voltar','html'=>$m,'timer'=>800],200);}
}
