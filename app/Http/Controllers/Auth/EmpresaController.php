<?php
namespace App\Http\Controllers\Auth;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
class EmpresaController extends Controller
{
    public function __construct(){ $this->middleware('auth'); }
    private function empresas(){ return DB::connection(config('database.default'))->table('usuario_base')->join('bases','bases.id','=','usuario_base.base_id')->where('usuario_base.usuario_id',Auth::id())->orderBy('bases.nome')->get(['bases.id','bases.nome','bases.base']); }
    public function opcoes(Request $request){ $empresas=$this->empresas();$baseAtual=(string)$request->session()->get('base','');$atual=$empresas->first(function($e)use($baseAtual){return (string)$e->base===$baseAtual;});if(!$atual&&$empresas->count()===1){$atual=$empresas->first();$this->gravar($request,$atual);}return response()->json(['success'=>true,'necessita_selecao'=>!$atual&&$empresas->count()>0,'empresa_atual'=>$atual,'empresas'=>$empresas]); }
    public function trocar(Request $request){ $dados=$request->validate(['base_id'=>['required','integer']]);$empresa=$this->empresas()->firstWhere('id',(int)$dados['base_id']);if(!$empresa)return response()->json(['success'=>false,'message'=>'Seu usuário não possui acesso a esta empresa.'],403);$anterior=(string)$request->session()->get('base','');$this->limpar($request);$this->gravar($request,$empresa);Log::info('Troca de empresa',['usuario_id'=>Auth::id(),'base_anterior'=>$anterior,'base_nova'=>$empresa->base,'base_id'=>$empresa->id,'ip'=>$request->ip()]);return response()->json(['success'=>true,'message'=>'Empresa alterada com sucesso.','empresa'=>$empresa,'redirect'=>route('home')]); }
    public function abrirSolicitacaoCompra(Request $request,$base,$id){ $empresa=$this->empresas()->firstWhere('base',(string)$base);if(!$empresa)return redirect()->route('home')->with('error','Seu usuário não possui acesso a esta empresa.');if((string)$request->session()->get('base','')!==(string)$empresa->base){$anterior=(string)$request->session()->get('base','');$this->limpar($request);$this->gravar($request,$empresa);Log::info('Troca de empresa',['usuario_id'=>Auth::id(),'base_anterior'=>$anterior,'base_nova'=>$empresa->base,'base_id'=>$empresa->id,'origem'=>'aviso do bot de compras']);}return redirect()->route('solicitacaoCompra.analise',['id'=>(int)$id]); }
    private function gravar(Request $request,$e){$request->session()->put(['base_id'=>(int)$e->id,'base'=>(string)$e->base,'empresa_nome'=>(string)$e->nome]);}
    private function limpar(Request $request){foreach(array_keys($request->session()->all()) as $chave){if(strpos($chave,'login_')===0||in_array($chave,['_token','_previous','_flash','password_hash_web','base','base_id','empresa_nome'],true))continue;$request->session()->forget($chave);}}
}
