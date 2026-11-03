<?php
namespace App\Http\Controllers\tipo_pagamento;
use App\Http\Controllers\Controller;
use App\Models\bancos;
use App\Models\contrato_financeiro;
use App\Models\tipo_pagamento;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;
Paginator::useBootstrap();
class tipo_pagamentoController extends Controller
{
    public function listAll(Request $request)
    {
        $filtros=['descricao'=>trim((string)$request->get('descricao','')),'tipo'=>trim((string)$request->get('tipo',''))];
        $tipo_pagamento=tipo_pagamento::query()->when($filtros['descricao']!=='',fn($q)=>$q->where('descricao','like','%'.$filtros['descricao'].'%'))->when($filtros['tipo']!=='',fn($q)=>$q->where('tipo',$filtros['tipo']))->orderBy('descricao')->paginate(15)->withQueryString();
        return view('tipo_pagamento.listAll',compact('tipo_pagamento','filtros'));
    }
    public function formAdd(){$banco=bancos::orderBy('Banco')->get();return view('tipo_pagamento.add',compact('banco'));}
    public function strore(Request $request)
    {
        $v=$this->validator($request);if($v->fails())return $this->validationResponse($v->errors()->first());$descricao=mb_strtoupper(trim($request->descricao),'UTF-8');
        if(tipo_pagamento::whereRaw('LOWER(descricao)=?',[mb_strtolower($descricao,'UTF-8')])->exists())return $this->errorResponse('Já existe um tipo de pagamento com esta descrição.');
        try{tipo_pagamento::create(['descricao'=>$descricao,'tipo'=>$request->tipo,'banco_id'=>$request->banco_id?:null]);}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
        return $this->successResponse('Tipo de pagamento cadastrado com sucesso!');
    }
    public function formEdit($id){$tipo_pagamento=tipo_pagamento::findOrFail($id);$banco=bancos::orderBy('Banco')->get();return view('tipo_pagamento.edit',compact('tipo_pagamento','banco'));}
    public function edit($id,Request $request)
    {
        $v=$this->validator($request);if($v->fails())return $this->validationResponse($v->errors()->first());$registro=tipo_pagamento::find($id);if(!$registro)return $this->errorResponse('Tipo de pagamento não encontrado.');$descricao=mb_strtoupper(trim($request->descricao),'UTF-8');
        if(tipo_pagamento::whereRaw('LOWER(descricao)=?',[mb_strtolower($descricao,'UTF-8')])->where('id','<>',$id)->exists())return $this->errorResponse('Já existe um tipo de pagamento com esta descrição.');
        try{$registro->descricao=$descricao;$registro->tipo=$request->tipo;$registro->banco_id=$request->banco_id?:null;$registro->save();}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
        return $this->successResponse('Tipo de pagamento alterado com sucesso!');
    }
    public function destroy(Request $request)
    {
        try{if(contrato_financeiro::where('tipo_pagamento_id',$request->id)->exists())return $this->errorResponse('Tipo de pagamento com movimentação. A exclusão não é permitida.',3500);tipo_pagamento::where('id',$request->id)->delete();return $this->successResponse('Tipo de pagamento eliminado com sucesso!');}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
    }
    private function validator(Request $r){return Validator::make($r->all(),['descricao'=>'required|string|max:255','tipo'=>'required|in:Duplicata,Permuta','banco_id'=>'nullable|integer'],['descricao.required'=>'Informe a descrição.','tipo.required'=>'Informe o tipo.']);}
    private function validationResponse($m){return response()->json(['message'=>'Error','title'=>'Atenção','type'=>'warning','acao'=>'','html'=>$m,'timer'=>3000],200);}
    private function errorResponse($m,$t=3000){return response()->json(['message'=>'Error','title'=>'Erro','type'=>'error','acao'=>'','html'=>$m,'timer'=>$t],200);}
    private function successResponse($m){return response()->json(['message'=>'Success','title'=>'Sucesso','type'=>'success','acao'=>'voltar','html'=>$m,'timer'=>800],200);}
}
