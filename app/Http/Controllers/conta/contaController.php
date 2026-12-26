<?php
namespace App\Http\Controllers\conta;
use App\Http\Controllers\Controller;
use App\Models\conta;
use App\Models\fluxo;
use App\Services\Conta\ContaSincronizacaoException;
use App\Services\Conta\ContaSincronizadaService;
use App\Support\BasesSincronizadas;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;
Paginator::useBootstrap();
class contaController extends Controller
{
    public function listAll(Request $request)
    {
        $filtros=['cod'=>trim((string)$request->get('cod','')),'conta'=>trim((string)$request->get('conta','')),'tipo'=>trim((string)$request->get('tipo','')),'adiantamento'=>trim((string)$request->get('adiantamento','')),'celular'=>trim((string)$request->get('celular',''))];
        $conta=conta::query()->when($filtros['cod']!=='',fn($q)=>$q->where('Cod',$filtros['cod']))->when($filtros['conta']!=='',fn($q)=>$q->where('Conta','like','%'.$filtros['conta'].'%'))->when($filtros['tipo']==='debito',fn($q)=>$q->where('Debito',-1))->when($filtros['tipo']==='credito',fn($q)=>$q->where('Credito',-1))->when($filtros['tipo']==='ambos',fn($q)=>$q->where('Debito',-1)->where('Credito',-1))->when($filtros['adiantamento']==='S',fn($q)=>$q->where('adiantamento','S'))->when($filtros['adiantamento']==='N',fn($q)=>$q->where(function($x){$x->where('adiantamento','N')->orWhereNull('adiantamento');}))->when($filtros['celular']==='S',fn($q)=>$q->where('cupom_celular',1))->when($filtros['celular']==='N',fn($q)=>$q->where(function($x){$x->where('cupom_celular',0)->orWhereNull('cupom_celular');}))->orderBy('Conta')->paginate(15)->withQueryString();
        return view('conta.listAll',compact('conta','filtros'));
    }
    public function formAdd(ContaSincronizadaService $sincronizacao)
    {
        // Codigo comum das tres bases (so exibicao: o definitivo e calculado de novo ao salvar).
        $novaConta = $sincronizacao->analisar([])['codigo'];
        $basesSincronizadas = BasesSincronizadas::nomes();
        return view('conta.add', compact('novaConta', 'basesSincronizadas'));
    }
    public function strore(Request $request, ContaSincronizadaService $sincronizacao)
    {
        // Codigo nao vem da tela: e o maior das tres bases + 1, calculado dentro da trava.
        $v=Validator::make($request->all(),['Conta'=>'required|string|max:50','Debito'=>'required|in:-1,0','Credito'=>'required|in:-1,0','adiantamento'=>'required|in:S,N'],['Conta.required'=>'Informe a conta.','Conta.max'=>'A conta deve ter no máximo 50 caracteres.']);
        if($v->fails()) return $this->validationResponse($v->errors()->first());
        try{ $conta=$sincronizacao->cadastrar($request->only(['Conta','Debito','Credito','adiantamento'])); }
        catch(ContaSincronizacaoException $e){ return $e->getCode()===422 ? $this->validationResponse($e->getMessage()) : $this->errorResponse($e->getMessage(),null); }
        catch(\Throwable $e){ report($e); return $this->errorResponse(config('app.debug') ? $e->getMessage() : 'Não foi possível salvar a conta.'); }
        return response()->json(['message'=>'Success','title'=>'Conta cadastrada com sucesso','type'=>'success','acao'=>'voltar','html'=>view('conta._resultado_sincronizacao',compact('conta'))->render(),'timer'=>null],200);
    }
    /** Previa do cadastro sincronizado: codigo comum e duplicidade nas tres bases. */
    public function validarBases(Request $request, ContaSincronizadaService $sincronizacao)
    {
        try{ return response()->json($sincronizacao->analisar($request->only(['Conta']))); }
        catch(\Throwable $e){ report($e); return $this->errorResponse(config('app.debug') ? $e->getMessage() : 'Não foi possível validar nas três bases.'); }
    }
    public function formEdit($id){$conta=conta::where('Cod',$id)->firstOrFail();return view('conta.edit',compact('conta'));}
    public function edit($id,Request $request)
    {
        $v=$this->validator($request);if($v->fails())return $this->validationResponse($v->errors()->first());
        $registro=conta::find($id);if(!$registro)return $this->errorResponse('Conta não encontrada.');
        if((string)$registro->Cod!==(string)$request->Cod && conta::where('Cod',$request->Cod)->exists())return $this->errorResponse('Já existe uma conta cadastrada com este código.');
        try{$registro->Cod=$request->Cod;$registro->Conta=mb_strtoupper(trim($request->Conta),'UTF-8');$registro->Debito=$request->Debito;$registro->Credito=$request->Credito;$registro->adiantamento=$request->adiantamento;if(\Illuminate\Support\Facades\Schema::connection($registro->getConnectionName())->hasColumn('conta','cupom_celular'))$registro->cupom_celular=$request->boolean('cupom_celular')?1:0;$registro->save();}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
        return $this->successResponse('Conta alterada com sucesso!');
    }
    /** Liga/desliga, direto na listagem, uma das opções da conta (débito, crédito, adiantamento, aparece no celular). */
    public function alternar(Request $request)
    {
        $campos=['Debito'=>[-1,0],'Credito'=>[-1,0],'adiantamento'=>['S','N'],'cupom_celular'=>[1,0]];
        $campo=(string)$request->campo;
        if(!isset($campos[$campo])||!is_numeric($request->Cod)||!in_array((string)$request->marcado,['0','1'],true))return response()->json(['ok'=>false,'erro'=>'Dados inválidos.'],422);
        $registro=conta::where('Cod',$request->Cod)->first();
        if(!$registro)return response()->json(['ok'=>false,'erro'=>'Conta não encontrada.'],404);
        if($campo==='cupom_celular'&&!\Illuminate\Support\Facades\Schema::connection($registro->getConnectionName())->hasColumn('conta','cupom_celular'))return response()->json(['ok'=>false,'erro'=>'Esta base ainda não tem o campo do celular.'],422);
        $ligado=(string)$request->marcado==='1';
        $registro->{$campo}=$ligado?$campos[$campo][0]:$campos[$campo][1];$registro->save();
        return response()->json(['ok'=>true,'marcado'=>$ligado?1:0,'conta'=>$registro->Conta]);
    }
    public function destroy(Request $request)
    {
        try{if(fluxo::where('Desp',$request->id)->exists())return $this->errorResponse('Conta com movimentação. A exclusão não é permitida.',3500);conta::where('Cod',$request->id)->delete();return $this->successResponse('Conta eliminada com sucesso!');}catch(\Exception $e){return $this->errorResponse($e->getMessage());}
    }
    private function validator(Request $r){return Validator::make($r->all(),['Cod'=>'required','Conta'=>'required|string|max:255','Debito'=>'required|in:-1,0','Credito'=>'required|in:-1,0','adiantamento'=>'required|in:S,N'],['Cod.required'=>'Informe o código.','Conta.required'=>'Informe a conta.']);}
    private function validationResponse($m){return response()->json(['message'=>'Error','title'=>'Atenção','type'=>'warning','acao'=>'','html'=>$m,'timer'=>3000],200);}
    private function errorResponse($m,$t=3000){return response()->json(['message'=>'Error','title'=>'Erro','type'=>'error','acao'=>'','html'=>$m,'timer'=>$t],200);}
    private function successResponse($m){return response()->json(['message'=>'Success','title'=>'Sucesso','type'=>'success','acao'=>'voltar','html'=>$m,'timer'=>800],200);}
}
