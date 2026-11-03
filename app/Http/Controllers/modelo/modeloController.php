<?php
namespace App\Http\Controllers\modelo;
use App\Http\Controllers\Controller;
use App\Models\documento_modelo;
use App\Models\documento_modelo_tags;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;
use Ramsey\Uuid\Uuid;
Paginator::useBootstrap();
class modeloController extends Controller
{
 public function listAllModelo(Request $r){$f=['descricao'=>trim((string)$r->get('descricao','')),'tipo'=>trim((string)$r->get('tipo',''))];$modelos=documento_modelo::query()->when($f['descricao']!=='',fn($q)=>$q->where('descricao','like','%'.$f['descricao'].'%'))->when($f['tipo']!=='',fn($q)=>$q->where('tipo',$f['tipo']))->orderBy('tipo')->orderBy('ordem')->orderBy('descricao')->paginate(15)->withQueryString();return view('modelo.listAllModelo',compact('modelos','f'));}
 public function addModelo(){$dicionarios=documento_modelo_tags::orderBy('descricao')->get();return view('modelo.addModelo',compact('dicionarios'));}
 public function stroreModelo(Request $r){$v=$this->validator($r);if($v->fails())return $this->validation($v->errors()->first());try{documento_modelo::create($this->dados($r)+['uuid'=>Uuid::uuid1()->toString()]);}catch(\Exception $e){return $this->error($e->getMessage());}return $this->success('Documento cadastrado com sucesso!');}
 public function formEditModelo($id){$modelo=documento_modelo::findOrFail($id);$dicionarios=documento_modelo_tags::orderBy('descricao')->get();return view('modelo.editModelo',compact('modelo','dicionarios'));}
 public function edit($id,Request $r){$v=$this->validator($r);if($v->fails())return $this->validation($v->errors()->first());try{$m=documento_modelo::findOrFail($id);$m->fill($this->dados($r));$m->save();}catch(\Exception $e){return $this->error($e->getMessage());}return $this->success('Documento alterado com sucesso!');}
 public function destroy($id){try{documento_modelo::where('id',$id)->delete();return $this->success('Documento eliminado com sucesso!');}catch(\Exception $e){return $this->error('O documento possui vínculos e não pode ser eliminado.');}}
 private function dados(Request $r){return ['descricao'=>mb_strtoupper(trim($r->descricao),'UTF-8'),'tamanho'=>$r->tamanho,'tipo'=>$r->tipo,'botaoCor'=>$r->botaoCor,'botaoImagem'=>$r->botaoImagem,'modelo'=>$r->modelo,'margin_left'=>$r->margin_left?:0,'margin_rigth'=>$r->margin_rigth?:0,'margin_top'=>$r->margin_top?:0,'margin_bottom'=>$r->margin_bottom?:0,'margin_header'=>$r->margin_header?:0,'margin_footer'=>$r->margin_footer?:0,'ordem'=>$r->ordem?:0,'informa_filial'=>$r->boolean('informa_filial')];}
 private function validator(Request $r){return Validator::make($r->all(),['descricao'=>'required|string|max:255','tamanho'=>'required','tipo'=>'required','modelo'=>'required'],['descricao.required'=>'Informe a descrição.','tamanho.required'=>'Informe o tamanho.','tipo.required'=>'Informe o tipo.','modelo.required'=>'Informe o conteúdo do documento.']);}
 private function validation($m){return response()->json(['message'=>'Error','title'=>'Atenção','type'=>'warning','html'=>$m,'timer'=>3000],200);} private function error($m){return response()->json(['message'=>'Error','title'=>'Erro','type'=>'error','html'=>$m,'timer'=>3500],200);} private function success($m){return response()->json(['message'=>'Success','title'=>'Sucesso','type'=>'success','html'=>$m,'timer'=>800],200);}
}
