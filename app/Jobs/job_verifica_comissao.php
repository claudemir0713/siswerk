<?php

namespace App\Jobs;

use App\Helpers\Helper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class job_verifica_comissao implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public function __construct()
    {
        //
    }

    public function handle()
    {
        $comissao = $this->comissao();
        $email = "claudemir@plannersolucoes.com.br;claudemirconzatti@gmail.com";
        $nome = "Grupo D. Schmitt";
        $mail = explode(';',$email);
        // $nome = explode(';',$nome);
        foreach($mail as $key => $email)
        {
            $data=array(
                'email'     => $email
                ,'name'     => $nome
                ,'comissao' => $comissao
            );
            Helper::env_email_comissao($data);
        }

    }

    static function comissao()
    {
        // $hoje = date('Y-m-d');
        $hoje = '2024-03-14';
        $hojeArray = explode('-',$hoje);
        $ano = $hojeArray[0];
        $mes = $hojeArray[1];
        $inicioMes = $ano.'-'.$mes.'-01';
        $ultimo_dia = date("t", mktime(0,0,0,$mes,'01',$ano));
        $fimMes =$ano.'-'.$mes.'-'.$ultimo_dia;

        // dd($hoje,$inicioMes,$fimMes);

        $sql = "
            SELECT
                Id, Empreendimento, no_apto, Fornecedor, Razao, indicador, qtd_registro, perc_anterior, perc_ate, alerta
            FROM
            (
                SELECT
                    Id
                    , Empreendimento
                    , no_apto
                    , Fornecedor
                    , Razao
                    , indicador
                    , qtd_registro
                    , perc_anterior
                    , perc_ate
                    , CASE
                        WHEN qtd_registro = 0 AND perc_ate < 0.20
                            THEN 'PARCIAL'
                        WHEN qtd_registro = 0 AND perc_ate >= 0.20
                            THEN 'TOTAL'
                        WHEN qtd_registro > 0 AND perc_ate >= 0.20 AND perc_anterior < 0.20
                            THEN 'TOTAL'
                        ELSE ''
                    END alerta
                FROM(
                    SELECT
                        Id
                        , Empreendimento
                        , no_apto
                        , Fornecedor
                        , Razao
                        , indicador
                        , qtd_registro
                        , (vl_anterior/base_comissao) perc_anterior
                        , (vl_ate/base_comissao) perc_ate
                    FROM(
                        SELECT
                            reservas.Id
                            ,ca.Ca AS Empreendimento
                            ,no_apto
                            ,year(DataPagto)
                            ,month(DataPagto)
                            ,Fornecedor
                            ,cli.Razao
                            ,reservas.vl_negociado
                            ,reservas.vl_negociado - coalesce(reservas.vlrPermuta,0) AS base_comissao
                            ,vlrPermuta
                            ,(SELECT reservas_movimentacao.indicador FROM reservas_movimentacao WHERE id_reserva = fluxo.id_reserva ORDER BY reservas_movimentacao.Id DESC LIMIT 1) indicador
                            ,(SELECT sum(valor) FROM fluxo AS ant WHERE ant.id_reserva = fluxo.id_reserva AND ant.DataPagto<= '$inicioMes' ) AS vl_anterior
                            ,(SELECT sum(valor) FROM fluxo AS ate WHERE ate.id_reserva = fluxo.id_reserva AND ate.DataPagto<= '$fimMes' ) AS vl_ate
                            ,(SELECT count(*) FROM fluxo AS qtd_registro WHERE qtd_registro.id_reserva = fluxo.id_reserva AND qtd_registro.DataPagto <= '$inicioMes' ) AS qtd_registro
                        FROM fluxo
                        LEFT JOIN reservas ON reservas.Id = fluxo.id_reserva
                        LEFT JOIN cli ON cli.Cod = Fornecedor
                        LEFT JOIN ca ON ca.Cod = reservas.centro_custo

                        WHERE ValorPagto>0
                        AND Tipo = 'CRÉDITO'
                        AND DataPagto = '$hoje'
                        AND reservas.Id IS NOT NULL

                        GROUP BY
                            reservas.Id
                            ,no_apto
                            ,year(DataPagto)
                            ,month(DataPagto)
                            ,Fornecedor
                            ,indicador
                            ,Razao
                            ,ca.Ca

                        ORDER BY Fornecedor,DataPagto
                    )resultadoFluxo
                )resultadoReserva
            )comissao

        ";
        // dd($sql);
        try{
            $comissao = DB::connection(session('base'))->select($sql);
            // dd($comissao);
            return  $comissao;
        }catch(\Exception $e)
        {

        }

    }

}
