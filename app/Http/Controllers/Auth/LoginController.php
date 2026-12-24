<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Auth\AuthenticatesUsers;


use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Models\usuario_base;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');

    }

    public function showLoginForm()
    {
        // Antes esta tela carregava TODOS os funcionarios ativos num select.
        // Na rede interna era comodidade; publicada na internet, entregava a
        // lista de nomes do escritorio para qualquer visitante. Agora o e-mail
        // e digitado, e a empresa e definida depois da autenticacao.
        return view('auth.login');
    }

    public function login(Request $request)
    {
        // O trait AuthenticatesUsers ja traz throttle de login, mas este metodo
        // o sobrescreve. Na rede interna isso nao fazia diferenca; exposto na
        // internet, significava tentativa de senha ilimitada.
        if ($this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);

            return $this->sendLockoutResponse($request);
        }

        // 'ativo' entra como credencial: o Auth::attempt so conferia e-mail e
        // senha. Enquanto a tela listava os usuarios num select, o filtro
        // ativo='S' daquela consulta escondia quem estava desligado. Com o
        // e-mail digitado esse filtro deixaria de valer, e um funcionario
        // desativado voltaria a conseguir entrar.
        $credenciais = [
            'email'    => $request->email,
            'password' => $request->password,
            'ativo'    => 'S',
        ];

        if (Auth::validate($credenciais)) {
            $usuario = User::where('email', $request->email)
                ->where('ativo', 'S')
                ->first();

            // A base vinha do formulario e ia para a sessao sem nunca ser
            // conferida contra usuario_base — a tabela so alimentava o select.
            // Na pratica, qualquer usuario autenticado alcancava qualquer uma
            // das tres empresas trocando o campo no formulario. Agora a
            // permissao e verificada antes de a sessao ser criada.
            $bases = usuario_base::where('usuario_id', $usuario->id)
                ->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->orderBy('bases.nome')
                ->get(['bases.id', 'bases.nome', 'bases.base']);

            // So entram as bases vinculadas ao usuario. Se ele informar uma
            // (campo opcional), ela precisa estar na lista; senao, a primeira.
            $escolhida = $request->filled('base')
                ? $bases->firstWhere('base', $request->base)
                : $bases->first();

            if (! $escolhida) {
                $this->incrementLoginAttempts($request);

                return redirect()->route('login')->withErrors([
                    $this->username() => 'Você não tem acesso a nenhuma empresa. Procure o administrador.',
                ]);
            }

            Auth::login($usuario);
            $request->session()->regenerate();

            $this->clearLoginAttempts($request);
            $request->session()->put([
                'base' => (string) $escolhida->base,
                'base_id' => (int) $escolhida->id,
                'empresa_nome' => (string) $escolhida->nome,
            ]);

            return redirect('/home');
        }

        $this->incrementLoginAttempts($request);

        // Antes nao havia retorno quando a senha estava errada, o que devolvia
        // tela em branco para o usuario.
        return $this->sendFailedLoginResponse($request);
    }

}
