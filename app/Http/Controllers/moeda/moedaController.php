<?php
namespace App\Http\Controllers\moeda;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\moeda;
use App\Models\moeda_ptax;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;
Paginator::useBootstrap();
class moedaController extends Controller
{
    public function listAll(Request $request)
    {
        $filtros=['moeda'=>trim((string)$request->get('moeda','')),'simbolo'=>trim((string)$request->get('simbolo',''))];
        $moedas=moeda::query()->when($filtros['moeda']!=='',fn($q)=>$q->where('moeda','like','%'.$filtros['moeda'].'%'))->when($filtros['simbolo']!=='',fn($q)=>$q->where('simbolo','like','%'.$filtros['simbolo'].'%'))->orderBy('moeda')->paginate(15)->withQueryString();
        return view('moeda.listAll',compact('moedas','filtros'));
    }
    public function listAllPtax(Request $request,$moeda_id)
    {
        $moeda=moeda::findOrFail($moeda_id);$filtros=['data_inicio'=>trim((string)$request->get('data_inicio','')),'data_fim'=>trim((string)$request->get('data_fim',''))];
        $moeda_ptax=moeda_ptax::where('moeda_id',$moeda_id)->when($filtros['data_inicio']!=='',fn($q)=>$q->whereDate('data','>=',$filtros['data_inicio']))->when($filtros['data_fim']!=='',fn($q)=>$q->whereDate('data','<=',$filtros['data_fim']))->orderBy('data','desc')->paginate(15)->withQueryString();
        $codMoeda=$moeda_id;return view('moeda.listAllPtax',compact('moeda_ptax','codMoeda','moeda','filtros'));
    }
    public function formAdd(){return view('moeda.add');}
    public function formAddPtax($moeda_id){$moeda=moeda::findOrFail($moeda_id);$ultima=moeda_ptax::where('moeda_id',$moeda_id)->max('data');$dataPtax=$ultima?Carbon::parse($ultima)->addMonthNoOverflow()->format('Y-m-d'):date('Y-m-d');return view('moeda.addPtax',compact('moeda','dataPtax'));}
    public function store(Request $request)
    {
        $v=$this->validatorMoeda($request);if($v->fails())return $this->validationResponse($v->errors()->first());
        if(moeda::whereRaw('LOWER(moeda)=?',[mb_strtolower(trim($request->moeda),'UTF-8')])->exists())return $this->errorResponse('Já existe uma moeda com esta descrição.');
        try{moeda::create(['simbolo'=>mb_strtoupper(trim($request->simbolo),'UTF-8'),'moeda'=>mb_strtoupper(trim($request->moeda),'UTF-8')]);}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
        return $this->successResponse('Moeda cadastrada com sucesso!');
    }
    public function storePtax(Request $request)
    {
        $v=Validator::make($request->all(),['moeda_id'=>'required|integer','data'=>'required|date','valor'=>'required'],['data.required'=>'Informe a data.','valor.required'=>'Informe o valor PTAX.']);if($v->fails())return $this->validationResponse($v->errors()->first());
        try{$valor=Helper::formataValor($request->valor);moeda_ptax::updateOrCreate(['moeda_id'=>$request->moeda_id,'data'=>$request->data],['ano'=>date('Y',strtotime($request->data)),'mes'=>date('m',strtotime($request->data)),'valor'=>$valor]);}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
        return $this->successResponse('Cotação PTAX gravada com sucesso!');
    }
    public function formEdit($id){$moeda=moeda::findOrFail($id);return view('moeda.edit',compact('moeda'));}
    public function edit($id,Request $request)
    {
        $v=$this->validatorMoeda($request);if($v->fails())return $this->validationResponse($v->errors()->first());$registro=moeda::find($id);if(!$registro)return $this->errorResponse('Moeda não encontrada.');
        if(moeda::whereRaw('LOWER(moeda)=?',[mb_strtolower(trim($request->moeda),'UTF-8')])->where('id','<>',$id)->exists())return $this->errorResponse('Já existe uma moeda com esta descrição.');
        try{$registro->simbolo=mb_strtoupper(trim($request->simbolo),'UTF-8');$registro->moeda=mb_strtoupper(trim($request->moeda),'UTF-8');$registro->save();}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
        return $this->successResponse('Moeda alterada com sucesso!');
    }
    public function destroy($id)
    {
        try{if(moeda_ptax::where('moeda_id',$id)->exists())return $this->errorResponse('A moeda possui cotações PTAX. Exclua as cotações antes de eliminar a moeda.',3500);moeda::where('id',$id)->delete();return $this->successResponse('Moeda eliminada com sucesso!');}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
    }
    public function destroyPtax(Request $request){try{moeda_ptax::where('id',$request->id)->delete();return $this->successResponse('Cotação eliminada com sucesso!');}catch(\Exception $e){return $this->errorResponse($e->getMessage());}}
    public function buscaPtax(Request $request){$ptax=moeda_ptax::where('moeda_id',$request->moeda_id)->whereDate('data','<=',$request->data)->orderBy('data','desc')->first();return response()->json($ptax);}
    private function validatorMoeda(Request $r){return Validator::make($r->all(),['moeda'=>'required|string|max:100','simbolo'=>'nullable|string|max:20'],['moeda.required'=>'Informe a moeda.']);}
    private function validationResponse($m){return response()->json(['message'=>'Error','title'=>'Atenção','type'=>'warning','acao'=>'','html'=>$m,'timer'=>3000],200);}
    private function errorResponse($m,$t=3000){return response()->json(['message'=>'Error','title'=>'Erro','type'=>'error','acao'=>'','html'=>$m,'timer'=>$t],200);}
    private function successResponse($m){return response()->json(['message'=>'Success','title'=>'Sucesso','type'=>'success','acao'=>'voltar','html'=>$m,'timer'=>800],200);}
}
