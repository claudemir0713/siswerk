<?php
namespace App\Helpers;
use App\Models\fluxo;
use App\Models\num;
use App\Models\serie;

class addFluxo{
    public static function addFluxo($Tipo, $NF, $CodSerie, $Dpl, $Boleto, $Imprimir, $Lanc, $Doc, $Fornecedor, $CodCa, $Desp, $Valor, $DataCom, $DataVenc, $ValorVenc, $DataVencBaixa, $DataPagto, $ValorPagto, $Obs, $CodBancoMov, $DataConc)
    {
        $multiplicador = 1;
        if($Tipo=="DÉBITO"){ $multiplicador = -1;};
        try{
            ($ValorVenc)?$ValorVenc : $Valor;
            $fluxo = new fluxo([
                'Tipo'          => $Tipo
                , 'NF'          => $NF
                , 'CodSerie'    => $CodSerie
                , 'Dpl'         => $Dpl
                , 'Boleto'      => $Boleto
                , 'Imprimir'    => $Imprimir
                , 'Lanc'        => $Lanc
                , 'Doc'         => $Doc
                , 'Fornecedor'  => $Fornecedor
                , 'CodCa'       => $CodCa
                , 'Desp'        => $Desp
                , 'Valor'       => ($Valor)? $Valor*$multiplicador : null
                , 'DataCom'     => $DataCom
                , 'DataVenc'    => $DataVenc
                , 'ValorVenc'   => ($ValorVenc)?$ValorVenc*$multiplicador :null
                , 'DataVencBaixa'=> $DataVencBaixa
                , 'DataPagto'   => $DataPagto
                , 'ValorPagto'  => ($ValorPagto)? $ValorPagto *$multiplicador : null
                , 'Obs'         => $Obs
                , 'CodBancoMov' => $CodBancoMov
                , 'DataConc'    => $DataConc
            ]);
            $fluxo->save();
        }catch(\Exception $e){
            return response()->json([
                'message'   => 'Error',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => 'atualizar',
                'html'      => $e->getMessage(),
                'timer'     => 3000
            ], 200);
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

}

