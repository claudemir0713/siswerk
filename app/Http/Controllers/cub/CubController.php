<?php
namespace App\Http\Controllers\cub;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\cub;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;
Paginator::useBootstrap();
class CubController extends Controller
{
    public function listAllCub(Request $request){$filtros=['ano'=>trim((string)$request->get('ano','')),'mes'=>trim((string)$request->get('mes',''))];$cub=cub::query()->when($filtros['ano']!=='',fn($q)=>$q->where('ano',$filtros['ano']))->when($filtros['mes']!=='',fn($q)=>$q->where('mes',$filtros['mes']))->orderBy('ano','desc')->orderBy('mes','desc')->paginate(15)->withQueryString();return view('cub.listAllCub',compact('cub','filtros'));}
    public function formAddCub(){return view('cub.addCub');}
    public function stroreCub(Request $request){$v=$this->validator($request);if($v->fails())return $this->validationResponse($v->errors()->first());if(cub::where('ano',$request->ano)->where('mes',$request->mes)->exists())return $this->errorResponse('Já existe CUB cadastrado para esta competência.');try{cub::create(['ano'=>$request->ano,'mes'=>$request->mes,'valor_cub'=>Helper::formataValor($request->valor_cub)]);}catch(\Exception $e){return $this->errorResponse($e->getMessage());}return $this->successResponse('CUB cadastrado com sucesso!');}
    public function formEditCub($id){$cub=cub::where('Id',$id)->firstOrFail();return view('cub.editCub',compact('cub'));}
    public function edit($id,Request $request){$v=$this->validator($request);if($v->fails())return $this->validationResponse($v->errors()->first());$registro=cub::where('Id',$id)->first();if(!$registro)return $this->errorResponse('CUB não encontrado.');if(cub::where('ano',$request->ano)->where('mes',$request->mes)->where('Id','<>',$id)->exists())return $this->errorResponse('Já existe CUB cadastrado para esta competência.');try{$registro->ano=$request->ano;$registro->mes=$request->mes;$registro->valor_cub=Helper::formataValor($request->valor_cub);$registro->save();}catch(\Exception $e){return $this->errorResponse($e->getMessage());}return $this->successResponse('CUB alterado com sucesso!');}
    public function destroy(Request $request){try{cub::where('Id',$request->id)->delete();return $this->successResponse('CUB eliminado com sucesso!');}catch(\Exception $e){return $this->errorResponse($e->getMessage());}}
    private function validator(Request $r){return Validator::make($r->all(),['ano'=>'required|integer|min:1900|max:2200','mes'=>'required|integer|min:1|max:12','valor_cub'=>'required'],['ano.required'=>'Informe o ano.','mes.required'=>'Informe o mês.','valor_cub.required'=>'Informe o valor do CUB.']);}
    private function validationResponse($m){return response()->json(['message'=>'Error','title'=>'Atenção','type'=>'warning','acao'=>'','html'=>$m,'timer'=>3000],200);}
    private function errorResponse($m,$t=3000){return response()->json(['message'=>'Error','title'=>'Erro','type'=>'error','acao'=>'','html'=>$m,'timer'=>$t],200);}
    private function successResponse($m){return response()->json(['message'=>'Success','title'=>'Sucesso','type'=>'success','acao'=>'voltar','html'=>$m,'timer'=>800],200);}
}
