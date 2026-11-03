<?php

namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\reservas_alteracao_projeto;
use Illuminate\Support\Facades\Auth;

class HomeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index()
    {
        $nrOrcamento    = reservas_alteracao_projeto::where('status','=','Orçamento')->count();
        $nrAprovado     = reservas_alteracao_projeto::where('status','=','Em Aprovação')->count();
        $nrAgendamento  = reservas_alteracao_projeto::where('status','=','Agendamento')->count();
        $nrExecucao     = reservas_alteracao_projeto::where('status','=','Execução')->count();
        $nrCancelado    = reservas_alteracao_projeto::where('status','=','Cancelado')->count();

        $sqlFinanceiro = "
            SELECT
                count(reservas_alteracao_projeto.id) qtd
                ,reservas_alteracao_projeto.status
            FROM reservas_alteracao_projeto
            LEFT JOIN reservas ON reservas.Id = reservas_alteracao_projeto.id_reserva
            LEFT JOIN ca ON ca.Cod = reservas.centro_custo
            LEFT JOIN cli ON cli.Cod = reservas.cod_cli

            WHERE reservas_alteracao_projeto.cobranca_gerada = 'N' AND reservas_alteracao_projeto.status in ('Financeiro')
            group by reservas_alteracao_projeto.status
        ";
        $nrFinanceiro = DB::connection(session('base'))->select($sqlFinanceiro);

        $sqlConcluido = "
            SELECT
                count(reservas_alteracao_projeto.id) qtd
            FROM reservas_alteracao_projeto
            LEFT JOIN reservas ON reservas.Id = reservas_alteracao_projeto.id_reserva
            LEFT JOIN ca ON ca.Cod = reservas.centro_custo
            LEFT JOIN cli ON cli.Cod = reservas.cod_cli

            WHERE reservas_alteracao_projeto.cobranca_gerada = 'N'
            AND reservas_alteracao_projeto.status = 'Concluído'
            AND reservas_alteracao_projeto.Tipo NOT IN ('Bonificacao')
        ";
        $nrConcluido = DB::connection(session('base'))->select($sqlConcluido);

        return view('home',compact('nrOrcamento','nrAprovado','nrFinanceiro','nrAgendamento','nrExecucao','nrConcluido','nrCancelado'));
    }

    public function logout()
    {
        Auth::logout();
        return redirect('/login');
    }
}
