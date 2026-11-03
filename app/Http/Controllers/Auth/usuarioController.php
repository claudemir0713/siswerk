<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class usuarioController extends Controller
{
    public function listAll(Request $request)
    {
        $filtros=[];
        $filtroNome = $request->nome;
        $filtroAtivo = $request->ativo;
        if($filtroNome){
            $filtros[]=['users.name','like','%'.$request->nome.'%'];
        }
        if($filtroAtivo){
            $filtros[]=['users.ativo','=',$request->ativo];
        }
        $filtroAtivo = ($request->get('ativo')) ? $request->get('ativo') : session('filtroAtivo');
        session()->put('filtroAtivo', $filtroAtivo);
        $usuarios = User::where($filtros)->get();
        return view('auth.listAll',compact('usuarios','filtroNome','filtroAtivo'));
    }

    public function formAdd()
    {
        $conexao = (new User())->getConnectionName() ?: config('database.default');
        $bases = DB::connection($conexao)->table('bases')->orderBy('id')->get();
        return view('auth.formAdd', compact('bases'));
    }

    public function store(Request $request)
    {
        $conexao = (new User())->getConnectionName() ?: config('database.default');
        $tabelaUsuarios = $conexao.'.users';

        $dados = $request->validate([
            'name' => ['required','string','max:255'],
            'email' => ['required','string','email:rfc','max:255','unique:'.$tabelaUsuarios.',email'],
            'bases' => ['required','array','min:1'],
            'bases.*' => ['required','integer'],
        ], [
            'name.required' => 'Informe o nome do usuário.',
            'email.required' => 'Informe o e-mail do usuário.',
            'email.email' => 'Informe um e-mail válido.',
            'email.unique' => 'Este e-mail já está cadastrado.',
            'bases.required' => 'Selecione pelo menos uma base.',
            'bases.min' => 'Selecione pelo menos uma base.',
        ]);

        DB::connection($conexao)->transaction(function () use ($dados, $conexao) {
            $usuario = User::create([
                'name' => trim($dados['name']),
                'email' => mb_strtolower(trim($dados['email'])),
                'password' => Hash::make('schmmit@123'),
                'ativo' => 'S',
            ]);

            $idsBases = array_values(array_unique(array_map('intval', $dados['bases'])));
            $bases = DB::connection($conexao)->table('bases')->whereIn('id', $idsBases)->get();

            if($bases->count() !== count($idsBases)){
                throw new \RuntimeException('Uma ou mais bases selecionadas são inválidas.');
            }

            foreach($bases as $base){
                DB::connection($conexao)->table('usuario_base')->insert([
                    'usuario_id' => $usuario->id,
                    'base_id' => $base->id,
                    'base' => $base->base,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return redirect()->route('usuario.formAdd')->with('success', 'Usuário cadastrado com sucesso. Senha inicial: schmmit@123. Agora libere os menus necessários.');
    }

    public function formSenhaInicial()
    {
        if(!Hash::check('schmmit@123', Auth::user()->password)){
            return redirect()->route('home');
        }
        return view('auth.senhaInicial');
    }

    public function updateSenhaInicial(Request $request)
    {
        $dados = $request->validate([
            'password' => ['required','string','min:8','confirmed',function($attribute,$value,$fail){
                if($value === 'schmmit@123'){
                    $fail('A nova senha não pode ser igual à senha inicial.');
                }
            }],
        ], [
            'password.required' => 'Informe a nova senha.',
            'password.min' => 'A nova senha deve possuir no mínimo 8 caracteres.',
            'password.confirmed' => 'A confirmação da senha não confere.',
        ]);

        $usuario = Auth::user();
        $usuario->password = Hash::make($dados['password']);
        $usuario->save();
        $request->session()->regenerate();

        return redirect()->route('home')->with('success', 'Senha alterada com sucesso.');
    }

    public function ativaUsuario(Request $request)
    {
        $error = 'success';
        try{
            $usuario = User::find($request->usuario_id);
            $usuario->ativo = $request->ativo;
            $usuario->save();
        }catch(\Exception $e){
            $error = $e;
        }
        return response()->json($error);
    }

    public function nivelUsuario(Request $request)
    {
        $error = 'success';
        try{
            $usuario = User::find($request->usuario_id);
            $usuario->nivel = $request->nivel;
            $usuario->save();
        }catch(\Exception $e){
            $error = $e;
        }
        return response()->json($error);
    }

    public function updateSenha(Request $request)
    {
        $usuario = Auth::user();
        $usuario_id = $usuario->id;
        try{
            $usuario = User::find($usuario_id);
            $usuario->password = bcrypt($request->novaSenha);
            $usuario->save();
        }catch(\Exception $e){
            return response()->json(['message'=>'Error','title'=>'Error','type'=>'error','acao'=>'','html'=>$e->getMessage(),'timer'=>3000], 200);
        }
        return response()->json(['message'=>'Success','title'=>'Success','type'=>'success','acao'=>'voltar','html'=>'Senha alterada com sucesso!','timer'=>500], 200);
    }
}
