<?php

namespace App\Http\Controllers\Clientes;

use App\Http\Controllers\Controller;
use App\Models\cli_complemento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\clientes;
use App\Models\fluxo;
use App\Models\nfc;
use App\Models\reservas;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
Paginator::useBootstrap();



class ClientesController extends Controller
{
    public function listAllClientes(Request $request)
    {
        $filtroCliente = trim((string) $request->get('cliente', ''));
        $documento = preg_replace('/\D+/', '', $filtroCliente);

        $cliente = clientes::query()
            ->where('Cli', '=', '-1')
            ->when($filtroCliente !== '', function ($query) use ($filtroCliente, $documento) {
                $texto = '%' . mb_strtoupper($filtroCliente, 'UTF-8') . '%';

                $query->where(function ($filtro) use ($texto, $documento) {
                    $filtro->whereRaw("UPPER(COALESCE(`Razao`, '')) LIKE ?", [$texto])
                        ->orWhereRaw("UPPER(COALESCE(`Nome`, '')) LIKE ?", [$texto]);

                    if ($documento !== '') {
                        $filtro->orWhereRaw(
                            "REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(`Cnpj`, ''), '.', ''), '/', ''), '-', ''), ' ', '') LIKE ?",
                            ['%' . $documento . '%']
                        );
                    }
                });
            })
            ->orderBy('Razao', 'ASC')
            ->paginate(7);

        return view('clientes.listAllClientes', compact('cliente', 'filtroCliente'));
    }

    public function formAddClientes()
    {
        return view('clientes.addClientes');
    }
    public function stroreClientes(Request $request)
    {
        $CodClientes= DB::connection(session('base'))->select('SELECT coalesce(max(Cod),0)+1 AS Cod FROM cli');
        foreach($CodClientes as $CodCliente){
            $Cod = $CodCliente->Cod;
        };
        try{
            $cliente = new clientes([
                "Cod"           => $Cod
                , "Razao"       => strtoupper($request->Razao)
                , "Nome"        => strtoupper($request->Nome)
                , "Ender"       => strtoupper($request->Ender)
                , "numero"      => trim((string) $request->numero) ?: null
                , "complemento" => strtoupper(trim((string) $request->complemento)) ?: null
                , "contribuinte_ibs" => $request->boolean('contribuinte_ibs')
                , "Bairro"      => strtoupper($request->Bairro)
                , "Mun"         => strtoupper($request->Mun)
                , "Uf"          => strtoupper($request->Uf)
                , "Cep"         => strtoupper($request->Cep)
                , "Cnpj"        => strtoupper($request->Cnpj)
                , "Ie"          => strtoupper($request->Ie)
                , "Fone"        => strtoupper($request->Fone)
                , "Fax"         => strtoupper($request->Fax)
                , "Email"       => strtolower($request->Email)
                , "Cont"        => strtoupper($request->Cont)
                , "Transp"      => strtoupper($request->Transp)
                , "Banc"        => strtoupper($request->Banc)
                , "Cab"         => strtoupper($request->Cab)
                , "Obs"         => strtoupper($request->Obs)
                , "Cli"         => -1
                , "Forn"        => -1
                , "Limite"      => strtoupper($request->Limite)
                , "Bloq"        => strtoupper($request->Bloq)
                , "Cont"        => strtoupper($request->Cont)
                , "preferencia" => strtoupper($request->preferencia)
                , "profissao_empresa" => strtoupper($request->profissao_empresa)
            ]);
            $cliente->save();
        }catch(\Exception $e){
            return response()->json([
                'message'   => 'Error',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => '',
                'html'      => $e->getMessage(),
                'timer'     => 3000
            ], 500);
        }
        return response()->json([
                'message'   => 'Success',
                'title'     => 'Success',
                'type'      => 'success',
                'acao'      => 'voltar',
                'html'      => 'Cadastro alterado com sucesso!',
                'timer'     => 500
            ], 200);
    }
    public function formEditClientes($idCliente)
    {
        $cliente = clientes::where('Cod','=',$idCliente)->first();
        return view('clientes.editClientes' , compact('cliente'));
    }
    public function edit(clientes $cliente, Request $request)
    {
        try{
            $cliente->Razao 	            =  strtoupper($request->Razao);
            $cliente->Ender	                =  strtoupper($request->Ender);
            $cliente->numero = trim((string) $request->numero) ?: null;
            $cliente->complemento = strtoupper(trim((string) $request->complemento)) ?: null;
            $cliente->contribuinte_ibs = $request->boolean('contribuinte_ibs');
            $cliente->Bairro                =  strtoupper($request->Bairro);
            $cliente->Mun                   =  strtoupper($request->Mun);
            $cliente->Uf                    =  strtoupper($request->Uf);
            $cliente->Cep                   =  strtoupper($request->Cep);
            $cliente->Cnpj                  =  strtoupper($request->Cnpj);
            $cliente->Fone                  =  strtoupper($request->Fone);
            $cliente->Email                 =  strtolower($request->Email);
            $cliente->Cont                  =  strtoupper($request->Cont);
            $cliente->preferencia           =  strtoupper($request->preferencia);
            $cliente->profissao_empresa     =  strtoupper($request->profissao_empresa);
            $cliente->tipo_cli              =  strtoupper($request->tipo_cli);
            $cliente->save();
        }catch(\Exception $e){
            return response()->json([
                'message'   => 'Error',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => '',
                'html'      => $e->getMessage(),
                'timer'     => 3000
            ], 500);
        }
        return response()->json([
                'message'   => 'Success',
                'title'     => 'Success',
                'type'      => 'success',
                'acao'      => 'voltar',
                'html'      => 'Cadastro alterado com sucesso!',
                'timer'     => 500
            ], 200);
    }

    public function destroy(Request $request){
        $id = $request->id;
        $fluxo = fluxo::where('Fornecedor',$id)->count();
        $reserva = reservas::where('cod_cli',$id)->count();
        $nfc = nfc::where('id_fornecedor',$id)->count();

        if($fluxo+$reserva+$nfc>0){
        return response()->json([
                'message'   => 'Erro',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => 'voltar',
                'html'      => 'Pessoa com movimentação!',
                'timer'     => 3500
            ], 200);
        }else{
            clientes::where('N', $id)->delete();
            return response()->json([
                    'message'   => 'Success',
                    'title'     => 'Success',
                    'type'      => 'success',
                    'acao'      => 'voltar',
                    'html'      => 'Cadastro Eliminado!',
                    'timer'     => 500
                ], 200);

        }
    }

    /******************** buscaCep *******************************************/
    public function buscaCep(Request $request){
        $cep = $request->get('cep');

        // Remove os caracteres especiais do cep
        $cep = preg_replace('/[^0-9]/', '' , $cep);

        // Faz a chamada na API
        $curl = curl_init();

        $url = "https://viacep.com.br/ws/{$cep}/json/";
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_TIMEOUT, 3);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $json = curl_exec($curl);
        //dd($json);
        curl_close($curl);
        return response($json);
    }

    public function buscaCnpj(Request $request){
        $cnpj = preg_replace('/[^0-9]/', '', (string) $request->get('cnpj'));
        if (strlen($cnpj) !== 14) {
            return response()->json(['erro' => 'O CNPJ tem 14 números.'], 422);
        }

        $curl = curl_init("https://api.opencnpj.org/{$cnpj}");
        curl_setopt($curl, CURLOPT_TIMEOUT, 10);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        // sem identificação o serviço responde 403
        curl_setopt($curl, CURLOPT_USERAGENT, 'SistemaGestao/1.0');

        $json = curl_exec($curl);
        $http = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        // erro volta com status de erro: a tela de clientes não apaga os campos com uma resposta sem dados
        if ($http === 404) {
            return response()->json(['erro' => 'CNPJ não encontrado na consulta pública.'], 422);
        }
        if ($http === 429) {
            return response()->json(['erro' => 'Muitas consultas seguidas. Aguarde um minuto e tente de novo.'], 422);
        }
        if ($json === false || $http !== 200) {
            return response()->json(['erro' => 'O serviço de consulta de CNPJ não respondeu.'], 422);
        }
        return response($json)->header('Content-Type', 'application/json');

    }

    public function verificaNaBase(Request $request)
    {
        $cliente = clientes::where('Cnpj',$request->cnpj)->count();
        return $cliente;
    }

    public function listAllComplemento($cod){
        $cli = clientes::where('Cod',$cod)->first();
        $complemento = cli_complemento::where('cli_cod',$cod)->get();
        return view('clientes.listAllComplemento', compact('cli','complemento'));
    }

    public function formAddComplemento($cod){
        $cli = clientes::where('Cod',$cod)->first();
        return view('clientes.addComplemento',compact('cli','cod'));
    }


    public function stroreComplemento(Request $request)
    {
        try{
            $cliente = new cli_complemento([
                'cli_cod'           => strtoupper($request->cod_cli)
                , 'nome'            => strtoupper($request->nome)
                , 'data_nascimento' => strtoupper($request->data_nascimento)
                , 'naturalidade'    => strtoupper($request->naturalidade)
                , 'profissao'       => strtoupper($request->profissao)
                , 'cpf'             => strtoupper($request->cpf)
                , 'ci'              => strtoupper($request->ci)
                , 'cnh'             => strtoupper($request->cnh)
                , 'estado_civil'    => strtoupper($request->estado_civil)
            ]);
            $cliente->save();
        }catch(\Exception $e){
            return response()->json([
                'message'   => 'Error',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => '',
                'html'      => $e->getMessage(),
                'timer'     => 3000
            ], 500);
        }
        return response()->json([
                'message'   => 'Success',
                'title'     => 'Success',
                'type'      => 'success',
                'acao'      => 'voltar',
                'html'      => 'Cadastro alterado com sucesso!',
                'timer'     => 500
            ], 200);
    }


    public function formEditComplemento($id)
    {
        $complemento = cli_complemento::find($id);
        return view('clientes.editComplemento' , compact('complemento'));
    }

    public function editComplemento(cli_complemento $cliente, Request $request)
    {
        try{
            $cliente->nome 	                =  strtoupper($request->nome);
            $cliente->data_nascimento	    =  strtoupper($request->data_nascimento);
            $cliente->naturalidade          =  strtoupper($request->naturalidade);
            $cliente->profissao             =  strtoupper($request->profissao);
            $cliente->cpf                   =  strtoupper($request->cpf);
            $cliente->ci                    =  strtoupper($request->ci);
            $cliente->cnh                   =  strtoupper($request->cnh);
            $cliente->estado_civil          =  strtoupper($request->estado_civil);
            $cliente->save();
        }catch(\Exception $e){
            return response()->json([
                'message'   => 'Error',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => '',
                'html'      => $e->getMessage(),
                'timer'     => 3000
            ], 500);
        }
        return response()->json([
                'message'   => 'Success',
                'title'     => 'Success',
                'type'      => 'success',
                'acao'      => 'voltar',
                'html'      => 'Cadastro alterado com sucesso!',
                'timer'     => 500
            ], 200);
    }
    public function destroyComplemento(Request $request){

        $id = $request->id;

        cli_complemento::find($id)->delete();
        return response()->json([
                'message'   => 'Success',
                'title'     => 'Success',
                'type'      => 'success',
                'acao'      => 'voltar',
                'html'      => 'Cadastro Eliminado!',
                'timer'     => 500
            ], 200);

    }

}
