<?php
namespace App\Http\Controllers\Reservas;
use App\Http\Controllers\Controller;
use App\Models\ReservasServicos;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;
Paginator::useBootstrap();
class ReservervasServicosController extends Controller
{
    public function listAllServico(Request $request)
    {
        $filtroServico=trim((string)$request->get('servico',''));
        $servicos=ReservasServicos::query()->when($filtroServico!=='',fn($q)=>$q->where('servico','like','%'.$filtroServico.'%'))->orderBy('servico')->paginate(15)->withQueryString();
        return view('servico.listAllServico',compact('servicos','filtroServico'));
    }
    public function formAddServico(){return view('servico.addServico');}
    public function stroreServico(Request $request)
    {
        $v=$this->validator($request);if($v->fails())return $this->validationResponse($v->errors()->first());
        $nome=mb_strtoupper(trim($request->servico),'UTF-8');
        if(ReservasServicos::whereRaw('LOWER(servico)=?',[mb_strtolower($nome,'UTF-8')])->exists())return $this->errorResponse('Já existe um serviço com esta descrição.');
        try{ReservasServicos::create(['servico'=>$nome]);}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
        return $this->successResponse('Serviço cadastrado com sucesso!');
    }
    public function formEditServico($id){$servico=ReservasServicos::where('Id',$id)->firstOrFail();return view('servico.editServico',compact('servico'));}
    public function edit($id,Request $request)
    {
        $v=$this->validator($request);if($v->fails())return $this->validationResponse($v->errors()->first());$registro=ReservasServicos::where('Id',$id)->first();if(!$registro)return $this->errorResponse('Serviço não encontrado.');
        $nome=mb_strtoupper(trim($request->servico),'UTF-8');
        if(ReservasServicos::whereRaw('LOWER(servico)=?',[mb_strtolower($nome,'UTF-8')])->where('Id','<>',$id)->exists())return $this->errorResponse('Já existe um serviço com esta descrição.');
        try{$registro->servico=$nome;$registro->save();}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
        return $this->successResponse('Serviço alterado com sucesso!');
    }
    public function destroy($id)
    {
        try{$registro=ReservasServicos::where('Id',$id)->first();if(!$registro)return $this->errorResponse('Serviço não encontrado.');$registro->delete();return $this->successResponse('Serviço eliminado com sucesso!');}catch(\Exception $e){return $this->errorResponse('O serviço possui vínculos e não pode ser eliminado.');}
    }
    private function validator(Request $r){return Validator::make($r->all(),['servico'=>'required|string|max:255'],['servico.required'=>'Informe a descrição do serviço.']);}
    private function validationResponse($m){return response()->json(['message'=>'Error','title'=>'Atenção','type'=>'warning','acao'=>'','html'=>$m,'timer'=>3000],200);}
    private function errorResponse($m,$t=3000){return response()->json(['message'=>'Error','title'=>'Erro','type'=>'error','acao'=>'','html'=>$m,'timer'=>$t],200);}
    private function successResponse($m){return response()->json(['message'=>'Success','title'=>'Sucesso','type'=>'success','acao'=>'voltar','html'=>$m,'timer'=>800],200);}
}
