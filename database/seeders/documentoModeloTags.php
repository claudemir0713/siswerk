<?php

namespace Database\Seeders;

use App\Models\documento_modelo_tags;
use Illuminate\Database\Seeder;
use Ramsey\Uuid\Uuid;

class documentoModeloTags extends Seeder
{

    public function run()
    {
        documento_modelo_tags::truncate();
        $tag =[
            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#nr_contrato#'
                ,'descricao'    => 'Número do contrato'
            ],

            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#vendedora#'
                ,'descricao'    => 'Dados do Vendedor'
            ],
            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#comprador#'
                ,'descricao'    => 'Dados do Comprador'
            ],
            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#imovel#'
                ,'descricao'    => 'Dados do imóvel'
            ],
            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#unidade#'
                ,'descricao'    => 'Dados da unidade'
            ],
            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#valor_venda#'
                ,'descricao'    => 'Valor total da venda'
            ],
            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#valor_venda_extenso#'
                ,'descricao'    => 'Valor total da venda por extenso'
            ],
            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#valor_moeda#'
                ,'descricao'    => 'Valor total da venda em outra moeda'
            ],
            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#mes_ano_moeda#'
                ,'descricao'    => 'Mês e ano da cotação da moeda'
            ],
            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#tabela_forma_pagamento#'
                ,'descricao'    => 'Tabela com as formas de pagamento'
            ],
            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#vendedora_assinatura#'
                ,'descricao'    => 'Dados assinatura do vendedor'
            ],
            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#comprador_assinatura#'
                ,'descricao'    => 'Dados assinatura do comprador'
            ],
            [
                'uuid'          => Uuid::uuid1()->toString()
                ,'tag'          => '#local_data#'
                ,'descricao'    => 'Local e data da Assinatura'
            ],


        ];
        documento_modelo_tags::insert($tag);
    }
}
