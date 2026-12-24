<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

class MenuSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        menu::truncate();

        $menus = [
            [
                'ordem' => '01.000',
                'descricao' => 'Cadastros',
                'tipo' => 'Título',
                'rota' => '',
                'icone' => '',
            ],
            [
                'ordem' => '01.001',
                'descricao' => 'Menu',
                'tipo' => 'Link',
                'rota' => 'menu.listAll',
                'icone' => 'fa fa-list',
            ],
            [
                'ordem' => '01.002',
                'descricao' => 'Menu Usuário',
                'tipo' => 'Link',
                'rota' => 'menu.menuUsuario',
                'icone' => 'fas fa-user-cog',
            ],
            [
                'ordem' => '01.003',
                'descricao' => 'Produto',
                'tipo' => 'Link',
                'rota' => 'prod.listAll',
                'icone' => 'fa fa-bars',
            ],
            [
                'ordem' => '01.004',
                'descricao' => 'Clientes',
                'tipo' => 'Link',
                'rota' => 'clientes.listAll',
                'icone' => 'fa fa-user',
            ],
            [
                'ordem' => '01.005',
                'descricao' => 'Série',
                'tipo' => 'Link',
                'rota' => 'serie.listAll',
                'icone' => 'far fa-bookmark',
            ],
            [
                'ordem' => '01.006',
                'descricao' => 'Contas',
                'tipo' => 'Link',
                'rota' => 'conta.listAll',
                'icone' => 'far fa-bookmark',
            ],
            [
                'ordem' => '01.007',
                'descricao' => 'Bancos',
                'tipo' => 'Link',
                'rota' => 'banco.listAll',
                'icone' => 'fas fa-landmark',
            ],
            [
                'ordem' => '01.008',
                'descricao' => 'Centro de Atividade',
                'tipo' => 'Link',
                'rota' => 'ca.listAll',
                'icone' => 'fa fa-hotel',
            ],
            [
                'ordem' => '01.009',
                'descricao' => 'Moeda',
                'tipo' => 'Link',
                'rota' => 'moeda.listAll',
                'icone' => 'fas fa-donate',
            ],
            [
                'ordem' => '01.010',
                'descricao' => 'Cub',
                'tipo' => 'Link',
                'rota' => 'cub.listAll',
                'icone' => 'fa fa-dollar-sign',
            ],
            [
                'ordem' => '01.011',
                'descricao' => 'Serviço',
                'tipo' => 'Link',
                'rota' => 'servico.listAll',
                'icone' => 'fa fa-hard-hat',
            ],
            [
                'ordem' => '01.012',
                'descricao' => 'Documentos',
                'tipo' => 'Link',
                'rota' => 'modelo.listAll',
                'icone' => 'fa fa-cubes',
            ],
            [
                'ordem' => '01.013',
                'descricao' => 'Tipo Pgto',
                'tipo' => 'Link',
                'rota' => 'tipo_pagamento.listAll',
                'icone' => 'fas fa-credit-card',
            ],
            [
                'ordem' => '01.014',
                'descricao' => 'Criar Nova Base',
                'tipo' => 'Link',
                'rota' => 'baseNova.index',
                'icone' => 'fas fa-database',
            ],
            [
                'ordem' => '01.015',
                'descricao' => 'Dados da empresa',
                'tipo' => 'Link',
                'rota' => 'empresa.edit',
                'icone' => 'fas fa-building',
            ],

            [
                'ordem' => '02.000',
                'descricao' => 'Comercial',
                'tipo' => 'Título',
                'rota' => '',
                'icone' => '',
            ],
            [
                'ordem' => '02.001',
                'descricao' => 'Unidades',
                'tipo' => 'Link',
                'rota' => 'projetos.listAll',
                'icone' => 'fa fa-pencil-ruler',
            ],
            [
                'ordem' => '02.002',
                'descricao' => 'Serviços Obras',
                'tipo' => 'Link',
                'rota' => 'projetos.listServicosObras',
                'icone' => 'fa fa-edit',
            ],
            [
                'ordem' => '02.003',
                'descricao' => 'Diário',
                'tipo' => 'Link',
                'rota' => 'projetos.diario',
                'icone' => 'fa fa-edit',
            ],
            [
                'ordem' => '02.004',
                'descricao' => 'Lista receb.',
                'tipo' => 'Link',
                'rota' => 'financeiro.listaRecebimento',
                'icone' => 'fas fa-hand-holding-usd',
            ],

            [
                'ordem' => '03.000',
                'descricao' => 'Compras',
                'tipo' => 'Título',
                'rota' => '',
                'icone' => '',
            ],
            [
                'ordem' => '03.001',
                'descricao' => 'Solicitações',
                'tipo' => 'Link',
                'rota' => 'solicitacaoCompra.index',
                'icone' => 'fas fa-clipboard-list',
            ],
            [
                'ordem' => '03.002',
                'descricao' => 'Pedido de Compra',
                'tipo' => 'Link',
                'rota' => 'pedido.listAll',
                'icone' => 'fas fa-dolly',
            ],
            [
                'ordem' => '03.003',
                'descricao' => 'Pedido Receb.',
                'tipo' => 'Link',
                'rota' => 'pedidoEntradaNota.index',
                'icone' => 'fas fa-file-invoice',
            ],
            [
                'ordem' => '03.004',
                'descricao' => 'Notas de Compra',
                'tipo' => 'Link',
                'rota' => 'nfc.listAll',
                'icone' => 'fa fa-shopping-cart',
            ],
            [
                'ordem' => '03.005',
                'descricao' => 'Consulta Compras',
                'tipo' => 'Link',
                'rota' => 'nfc.listAllNfcItem',
                'icone' => 'fa fa-search',
            ],
            [
                'ordem' => '03.006',
                'descricao' => 'Requisição',
                'tipo' => 'Link',
                'rota' => 'requisicao.listAll',
                'icone' => 'fa fa-cogs',
            ],
            [
                'ordem' => '03.007',
                'descricao' => 'Lista NF Contab.',
                'tipo' => 'Link',
                'rota' => 'nfc.listaNfContabilidade',
                'icone' => 'fa fa-shopping-cart',
            ],
            [
                'ordem' => '03.008',
                'descricao' => 'Devoluções',
                'tipo' => 'Link',
                'rota' => 'nfc.nfcDevolucao',
                'icone' => 'fa fa-undo',
            ],
            [
                'ordem' => '09.012',
                'descricao' => 'Auditoria',
                'tipo' => 'Link',
                'rota' => 'auditoriaSincronizacao.index',
                'icone' => 'fas fa-clipboard-check',
            ],

            [
                'ordem' => '04.000',
                'descricao' => 'Financeiro',
                'tipo' => 'Título',
                'rota' => '',
                'icone' => '',
            ],
            [
                'ordem' => '04.001',
                'descricao' => 'Financeiro',
                'tipo' => 'Link',
                'rota' => 'financeiro.listAll',
                'icone' => 'fas fa-hand-holding-usd',
            ],
            [
                'ordem' => '04.002',
                'descricao' => 'Saldo Bancos',
                'tipo' => 'Link',
                'rota' => 'financeiro.listAllsaldoBancario',
                'icone' => 'fas fa-donate',
            ],
            [
                'ordem' => '04.003',
                'descricao' => 'Previsao',
                'tipo' => 'Link',
                'rota' => 'previsao.listAll',
                'icone' => 'fas fa-ruble-sign',
            ],
            [
                'ordem' => '04.004',
                'descricao' => 'Baixas Contabilidade',
                'tipo' => 'Link',
                'rota' => 'financeiro.listBaixaContabilidade',
                'icone' => 'fa fa-dollar-sign',
            ],
            [
                'ordem' => '04.005',
                'descricao' => 'Devolução',
                'tipo' => 'Link',
                'rota' => 'nfc.baixarDevolucao',
                'icone' => 'fa fa-shopping-cart',
            ],
            [
                'ordem' => '04.006',
                'descricao' => 'Baixas Ca/Conta',
                'tipo' => 'Link',
                'rota' => 'financeiro.baixaCaConta',
                'icone' => 'fa fa-dollar-sign',
            ],
            [
                'ordem' => '04.007',
                'descricao' => 'Visão Financeira',
                'tipo' => 'Link',
                'rota' => 'visaoFinanceira.index',
                'icone' => 'fas fa-chart-pie',
            ],
            [
                'ordem' => '04.008',
                'descricao' => 'Fluxo Previsto',
                'tipo' => 'Link',
                'rota' => 'fluxoPrevisto.index',
                'icone' => 'fas fa-chart-line',
            ],
            [
                'ordem' => '04.009',
                'descricao' => 'Conferência Financeira',
                'tipo' => 'Link',
                'rota' => 'conferenciaFinanceira.index',
                'icone' => 'fas fa-clipboard-check',
            ],
            [
                'ordem' => '04.010',
                'descricao' => 'Contas a Pagar',
                'tipo' => 'Link',
                'rota' => 'pagarFinanceiro.index',
                'icone' => 'fas fa-file-invoice-dollar',
            ],
        ];

        menu::insert($menus);
    }
}
