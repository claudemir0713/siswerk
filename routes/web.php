<?php

use App\Http\Controllers\Auth\usuarioController;
use App\Http\Controllers\banco\bancoController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Clientes\ClientesController;
use App\Http\Controllers\Reservas\ReservasProjetosController;
use App\Http\Controllers\ca\CaController;
use App\Http\Controllers\conta\contaController;
use App\Http\Controllers\cub\CubController;
use App\Http\Controllers\serie\serieController;
use App\Http\Controllers\Reservas\ReservervasServicosController;
use App\Http\Controllers\nfc\NfcController;
use App\Http\Controllers\nfc\NfcXmlController;
use App\Http\Controllers\pedido\PedidoRecebimentoController;
use App\Http\Controllers\nfc\SefazController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\prod\prodController;
use App\Http\Controllers\financeiro\financeiroController;
use App\Http\Controllers\financeiro\ExtratoBancarioController;
use App\Http\Controllers\financeiro\visaoFinanceiraController;
use App\Http\Controllers\financeiro\fluxoPrevistoController;
use App\Http\Controllers\financeiro\conferenciaFinanceiraController;
use App\Http\Controllers\financeiro\pagarFinanceiroController;
use App\Http\Controllers\menu\menuController;
use App\Http\Controllers\base\novaBaseController;
use App\Http\Controllers\modelo\modeloController;
use App\Http\Controllers\moeda\moedaController;
use App\Http\Controllers\pdf\PdfController;
use App\Http\Controllers\previsao\previsaoController;
use App\Http\Controllers\pedido\pedidoController;
use App\Http\Controllers\pedido\PedidoEntradaNotaController;
use App\Models\ReservasServicos;
use GuzzleHttp\Middleware;
use App\Http\Controllers\requisicao\requsicaoController;
use App\Http\Controllers\solicitacao_compra\solicitacaoCompraController;
use App\Http\Controllers\tipo_pagamento\tipo_pagamentoController;
use App\Http\Controllers\carimbo\CarimboController;
use App\Http\Controllers\bot_compras\AcessosController;
use App\Models\base;
use Illuminate\Support\Facades\Auth;

// Auth::routes();

// /register desligado: com o sistema exposto na internet, qualquer pessoa
// criava conta valida. Usuario novo se cria em Usuarios, ja com base e
// menu vinculados.
//
// `reset` e `confirm` desligados em 12/09/2026. Motivo duplo:
//
// 1. Nao funcionavam. O envio de e-mail esta em `log` (a conta do .env era de
//    outro projeto), entao o link de recuperacao ia para o arquivo de log e
//    ninguem recebia.
// 2. `/password/reset` respondia 200 **sem login** e era o unico lugar nao
//    autenticado que usava a regra `email` do validador ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â justamente onde vive
//    a CVE de CRLF injection que o Laravel 8 nao vai corrigir. O `/login` nao
//    usa essa regra (le `$request->email` direto).
//
// Com isto a superficie exposta sem login fica so no `/login`. Se um dia o
// envio de e-mail voltar a funcionar, da para religar aqui.
Auth::routes(['register' => false, 'reset' => false, 'confirm' => false]);

Route::get('/', function () {
    return view('auth/login');
});

Route::group(['middleware' => ['auth']], function () {

    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::get('/home', [HomeController::class, 'index'])->name('inicio');

    /********************************** menu ***************************************************************/
    Route::group(['namespace' => 'menu'], function () {
        Route::get('menu', [menuController::class, 'listAllmenu'])->name('menu.listAll');
        Route::get('menu/novo', [menuController::class, 'formAddmenu'])->name('menu.formAddmenu');
        Route::get('menu/editar/{menu}', [menuController::class, 'formEditmenu'])->name('menu.formEditmenu');
        Route::post('menu/store', [menuController::class, 'stroremenu'])->name('menu.store');
        Route::patch('menu/edit/{menu}', [menuController::class, 'edit'])->name('menu.edit');
        Route::delete('menu/destroy/{menu}', [menuController::class, 'destroy'])->name('menu.destroy');

        Route::get('menu/menuUsuario', [MenuController::class, 'menuUsuario'])->name('menu.menuUsuario');
        Route::post('menu/permissoes/consultar', [menuController::class, 'consultarPermissoes'])->name('menu.permissoes.consultar');
        Route::post('menu/permissoes/salvar', [menuController::class, 'salvarPermissoes'])->middleware('throttle:30,1')->name('menu.permissoes.salvar');

        /* Criar nova base (clona somente a estrutura de uma base modelo) */
        Route::get('base/nova', [novaBaseController::class, 'index'])->name('baseNova.index');
        Route::post('base/nova/validar', [novaBaseController::class, 'validar'])->middleware('throttle:30,1')->name('baseNova.validar');
        Route::post('base/nova/preparar', [novaBaseController::class, 'preparar'])->middleware('throttle:20,1')->name('baseNova.preparar');
        Route::post('base/nova/executar', [novaBaseController::class, 'executar'])->middleware('throttle:3,1')->name('baseNova.executar');
        Route::get('base/nova/andamento', [novaBaseController::class, 'andamento'])->name('baseNova.andamento');

    });
    /********************************** usuario ***************************************************************/
    Route::group(['namespace' => 'usuario'], function () {
        Route::get('usuario', [usuarioController::class, 'listAll'])->name('usuario.listAll')->middleware('nivel');
        Route::get('usuario/novo', [usuarioController::class, 'formAdd'])->name('usuario.formAdd');
        Route::post('usuario/store', [usuarioController::class, 'store'])->middleware('throttle:10,1')->name('usuario.store');
        Route::get('alterar-senha-inicial', [usuarioController::class, 'formSenhaInicial'])->name('senha.inicial.form');
        Route::post('alterar-senha-inicial', [usuarioController::class, 'updateSenhaInicial'])->middleware('throttle:10,1')->name('senha.inicial.update');
        Route::get('usuario/edit/{usuario}', [usuarioController::class, 'formEdit'])->name('usuario.formEdit');
        Route::post('usuario/ativaUsuario', [usuarioController::class, 'ativaUsuario'])->name('usuario.ativaUsuario');
        Route::post('usuario/nivelUsuario', [usuarioController::class, 'nivelUsuario'])->name('usuario.nivelUsuario');
        Route::post('usuario/etapalUsuario', [usuarioController::class, 'etapalUsuario'])->name('usuario.etapalUsuario');
        Route::post('usuario/updateSenha', [usuarioController::class, 'updateSenha'])->name('usuario.updateSenha');
    });


    /********************************** clientes ***************************************************************/
    Route::group(['namespace' => 'clientes'], function () {
        Route::get('clientes', [ClientesController::class, 'listAllClientes'])->name('clientes.listAll');
        Route::get('clientes/novo', [ClientesController::class, 'formAddClientes'])->name('clientes.formAddClientes');
        Route::get('clientes/editar/{cliente}', [ClientesController::class, 'formEditClientes'])->name('clientes.formEditClientes');
        Route::post('clientes/store', [ClientesController::class, 'stroreClientes'])->name('clientes.store');
        Route::patch('clientes/edit/{cliente}', [ClientesController::class, 'edit'])->name('clientes.edit');
        Route::post('clientes/destroy', [ClientesController::class, 'destroy'])->name('clientes.destroy');

        Route::post('clientes/buscaCep', [ClientesController::class, 'buscaCep'])->name('clientes.buscaCep');
        Route::post('clientes/buscaCnpj', [ClientesController::class, 'buscaCnpj'])->name('clientes.buscaCnpj');
        Route::post('cliente/verificaNaBase', [ClientesController::class, 'verificaNaBase'])->name('cliente.verificaNaBase');

        Route::get('clientes/complemento/{cliente}', [ClientesController::class, 'listAllComplemento'])->name('clientes.complemento');
        Route::get('clientes/complemento/novo/{cliente}', [ClientesController::class, 'formAddComplemento'])->name('clientes.formAddComplemento');
        Route::post('clientes/complemento/store', [ClientesController::class, 'stroreComplemento'])->name('clientes.stroreComplemento');
        Route::get('clientes/complemento/editar/{cliente}', [ClientesController::class, 'formEditComplemento'])->name('clientes.formEditComplemento');
        Route::patch('clientes/complemento/edit/{cliente}', [ClientesController::class, 'editComplemento'])->name('clientes.editComplemento');
        Route::post('clientes/complemento/destroy', [ClientesController::class, 'destroyComplemento'])->name('clientes.destroyComplemento');
    });

    /********************************** PDF ***************************************************************/
    Route::group(['namespace' => 'pdf'], function () {
        Route::get('pdf/{modelo}/{id}', [PdfController::class, 'generate'])->name('pdf.generate');
    });
    /********************************** projetos ***************************************************************/
    Route::group(['namespace' => 'projetos'], function () {
        Route::get('projetos', [ReservasProjetosController::class, 'listAllProjetos'])->name('projetos.listAll');
        Route::get('projetos/novo', [ReservasProjetosController::class, 'formAddProjetos'])->name('projetos.formAddProjetos');
        Route::get('projetos/editar/{projeto}', [ReservasProjetosController::class, 'formEditProjetos'])->name('projetos.formEditProjetos');
        Route::post('projetos/cotacaoCompetencia', [ReservasProjetosController::class, 'cotacaoCompetencia'])->name('projetos.cotacaoCompetencia');
        Route::get('projetos/resumoFinanceiro/{projeto}', [ReservasProjetosController::class, 'resumoFinanceiro'])->where('projeto', '[0-9]+')->name('projetos.resumoFinanceiro');
        Route::post('projetos/vincularMoeda/{projeto}/previa', [ReservasProjetosController::class, 'previaVincularMoeda'])->where('projeto', '[0-9]+')->middleware('throttle:30,1')->name('projetos.vincularMoeda.previa');
        Route::post('projetos/vincularMoeda/{projeto}', [ReservasProjetosController::class, 'vincularMoedaFinanceiro'])->where('projeto', '[0-9]+')->middleware('throttle:10,1')->name('projetos.vincularMoeda');
        Route::post('projetos/store', [ReservasProjetosController::class, 'storeProjetos'])->name('projetos.store');

        Route::patch('projetos/edit/{projeto}', [ReservasProjetosController::class, 'edit'])->name('projetos.edit');
        Route::post('projetos/destroy', [ReservasProjetosController::class, 'destroy'])->name('projetos.destroy');
        Route::post('projetos/refazerFinanceiro/analisar', [ReservasProjetosController::class, 'refazerFinanceiroAnalisar'])->name('projetos.refazerFinanceiroAnalisar');
        Route::post('projetos/refazerFinanceiro/confirmar', [ReservasProjetosController::class, 'refazerFinanceiroConfirmar'])->name('projetos.refazerFinanceiroConfirmar');

        Route::get('projetos/alteracaoApto/{idProjeto}', [ReservasProjetosController::class, 'formListAlteracaoApto'])->name('projetos.formListAlteracaoApto');
        Route::delete('projetos/destroyAlteraco/{idAlteracao}', [ReservasProjetosController::class, 'destroyAlteraco'])->name('projetos.destroyAlteraco');

        Route::get('projetos/alteracao', [ReservasProjetosController::class, 'formListAlteracao'])->name('projetos.formListAlteracao');
        Route::get('projetos/alteracaoFinanceiro', [ReservasProjetosController::class, 'formListAlteracaoFinanceiro'])->name('projetos.formListAlteracaoFinanceiro');
        Route::get('projetos/listaFinanceiro/{codCli}', [ReservasProjetosController::class, 'formListaFinanceiro'])->name('projetos.formListaFinanceiro');
        Route::get('projetos/geraFinanceiroAlteracao/{codCli}', [ReservasProjetosController::class, 'formGeraFinanceiroAlteracao'])->name('projetos.formGeraFinanceiroAlteracao');
        Route::get('projetos/editarAlteracao/{idProjeto}/{idAlteracao}', [ReservasProjetosController::class, 'formEditAlteracao'])->name('projetos.formEditAlteracao');
        Route::patch('projetos/editAlteracao1/{idAlteracao}', [ReservasProjetosController::class, 'editAlteracao1'])->name('projetos.editAlteracao1');

        Route::get('projetos/novaAlteracao/{idProjeto}', [ReservasProjetosController::class, 'formAddAlteracao'])->name('projetos.formAddAlteracao');
        Route::post('projetos/storeAlteracao', [ReservasProjetosController::class, 'storeAlteracao'])->name('projetos.storeAlteracao');

        Route::get('projetos/custo/{idAlteracao}/{idReserva}', [ReservasProjetosController::class, 'formListAllCusto'])->name('projetos.formListAllCusto');
        Route::get('projetos/novoCusto/{idProjetos}/{idAlteracao}', [ReservasProjetosController::class, 'novoCusto'])->name('projetos.formAddCusto');
        Route::get('projetos/editarCusto/{idProjeto}/{idAlteracao}/{idReserva}', [ReservasProjetosController::class, 'formEditCusto'])->name('projetos.formEditCusto');
        Route::post('projetos/incluirCusto', [ReservasProjetosController::class, 'incluirCusto'])->name('projetos.incluirCusto');
        Route::patch('projetos/alteraCusto/{idcusto}', [ReservasProjetosController::class, 'alteraCusto'])->name('projetos.alteraCusto');
        Route::post('projetos/gravaFinanceiroAlteracao', [ReservasProjetosController::class, 'gravaFinanceiroAlteracao'])->name('projetos.gravaFinanceiroAlteracao');
        Route::delete('projetos/custoDestroy/{reservas_alteracao_custo}', [ReservasProjetosController::class, 'custoDestroy'])->name('projetos.custoDestroy');

        Route::patch('projetos/atualizaBDI/{id_altercaco}', [ReservasProjetosController::class, 'atualizaBDI'])->name('projetos.atualizaBDI');
        Route::patch('projetos/atualizaImposto/{id_altercaco}', [ReservasProjetosController::class, 'atualizaImposto'])->name('projetos.atualizaImposto');
        Route::patch('projetos/atualizaCobraCli/{id_altercaco}', [ReservasProjetosController::class, 'atualizaCobraCli'])->name('projetos.atualizaCobraCli');
        Route::patch('projetos/atualizaStatus/{id_altercaco}', [ReservasProjetosController::class, 'atualizaStatus'])->name('projetos.atualizaStatus');
        Route::post('projetos/email', [ReservasProjetosController::class, 'email'])->name('projetos.email');

        Route::patch('projetos/atualizaGeraFinanceiro/{id_altercaco}', [ReservasProjetosController::class, 'atualizaGeraFinanceiro'])->name('projetos.atualizaGeraFinanceiro');

        Route::get('projetos/orcamentoPdf/{id_altercaco}', [ReservasProjetosController::class, 'orcamentoPdf'])->name('projetos.orcamentoPdf');
        Route::get('projetos/cobrancaPdf/{id_altercaco}', [ReservasProjetosController::class, 'cobrancaPdf'])->name('projetos.cobrancaPdf');

        Route::get('projetos/orcamentoAnexo/{id_altercaco}/{codCa}', [ReservasProjetosController::class, 'orcamentoAnexo'])->name('projetos.orcamentoAnexo');
        Route::post('projetos/upload', [ReservasProjetosController::class, 'upload'])->name('upload');
        Route::delete('projetos/destroyAnexo/{idAnexo}', [ReservasProjetosController::class, 'destroyAnexo'])->name('projetos.destroyAnexo');

        Route::post('projetos/atualizaCard', [ReservasProjetosController::class, 'atualizaCard'])->name('atualizaCard');
        Route::post('projetos/copiar', [ReservasProjetosController::class, 'copiar'])->name('copiar');
        Route::post('projetos/copiarCusto', [ReservasProjetosController::class, 'copiarCusto'])->name('copiarCusto');

        Route::get('projetos/diario', [ReservasProjetosController::class, 'diario'])->name('projetos.diario');
        Route::post('projetos/listaDiario', [ReservasProjetosController::class, 'listaDiario'])->name('projetos.listaDiario');

        Route::get('projetos/listServicosObras', [ReservasProjetosController::class, 'listServicosObras'])->name('projetos.listServicosObras');
        Route::post('projetos/listServicosObrasPdf', [ReservasProjetosController::class, 'listServicosObrasPdf'])->name('projetos.listServicosObrasPdf');
        Route::post('projetos/servicosObra', [ReservasProjetosController::class, 'servicosObra'])->name('projetos.servicosObra');

        Route::get('projetos/formListFinanceiroApto/projeto/empreendimento/cliente_id', [ReservasProjetosController::class, 'formListFinanceiroApto'])->name('projetos.formListFinanceiroApto');
        Route::post('projetos/gravaGrupo', [ReservasProjetosController::class, 'gravaGrupo'])->name('projetos.gravaGrupo');
        Route::get('projetos/formFinanceiroApto/{cod_cli}/{centro_custo}/{grupo_id}/{reserva_id}', [ReservasProjetosController::class, 'formFinanceiroApto'])->name('projetos.formFinanceiroApto');
        Route::post('projetos/gravaFinanceiroApto', [ReservasProjetosController::class, 'gravaFinanceiroApto'])->name('projetos.gravaFinanceiroApto');

        Route::get('projetos/formListComissao/projeto/empreendimento/cliente_id', [ReservasProjetosController::class, 'formListComissao'])->name('projetos.formListComissao');

        Route::post('projetos/buscaValorCub', [ReservasProjetosController::class, 'buscaValorCub'])->name('projetos.buscaValorCub');
        Route::post('projetos/buscaValorMoeda', [ReservasProjetosController::class, 'buscaValorMoeda'])->name('projetos.buscaValorMoeda');

        //salva Imagem
        Route::get('projetos/projetoAnexo/{reserva_id}', [ReservasProjetosController::class, 'projetoAnexo'])->name('projetos.projetoAnexo');
        Route::post('projetos/uploadReserva', [ReservasProjetosController::class, 'uploadReserva'])->name('uploadReserva');

        Route::post('projetos/destroyAnexoReserva', [ReservasProjetosController::class, 'destroyAnexoReserva'])->name('projetos.destroyAnexoReserva');
    });

    /********************************** ca ***************************************************************/
    Route::group(['namespace' => 'ca'], function () {
        Route::get('ca', [CaController::class, 'listAllCa'])->name('ca.listAll');
        Route::get('ca/novo', [CaController::class, 'formAddCa'])->name('ca.formAddCa');
        Route::get('ca/editar/{ca}', [CaController::class, 'formEditCa'])->name('ca.formEditCa');
        Route::post('ca/store', [CaController::class, 'strore'])->name('ca.store');
        Route::patch('ca/edit/{ca}', [CaController::class, 'edit'])->name('ca.edit');
        Route::post('dadosNota/empreendimento/{n}', [\App\Http\Controllers\fiscal\DadosNotaController::class, 'empreendimento'])->name('dadosNota.empreendimento');
        Route::post('dadosNota/unidade/{id}', [\App\Http\Controllers\fiscal\DadosNotaController::class, 'unidade'])->name('dadosNota.unidade');
        Route::post('ca/destroy', [CaController::class, 'destroy'])->name('ca.destroy');
        Route::post('ca/buscaCep', [CaController::class, 'buscaCep'])->name('ca.buscaCep');
    });
    /********************************** conta ***************************************************************/
    Route::group(['namespace' => 'conta'], function () {
        Route::get('conta', [contaController::class, 'listAll'])->name('conta.listAll');
        Route::get('conta/novo', [contaController::class, 'formAdd'])->name('conta.formAdd');
        Route::get('conta/editar/{id}', [contaController::class, 'formEdit'])->name('conta.formEdit');
        Route::post('conta/store', [contaController::class, 'strore'])->name('conta.store');
        Route::post('conta/validar-bases', [contaController::class, 'validarBases'])->name('conta.validarBases');
        /* Auditoria de sincronizacao de produtos e contas entre as tres bases */
        Route::get('auditoria-sincronizacao', [\App\Http\Controllers\auditoria\auditoriaSincronizacaoController::class, 'index'])->name('auditoriaSincronizacao.index');
        Route::get('auditoria-sincronizacao/checar', [\App\Http\Controllers\auditoria\auditoriaSincronizacaoController::class, 'checar'])->name('auditoriaSincronizacao.checar');
        Route::get('auditoria-sincronizacao/detalhe', [\App\Http\Controllers\auditoria\auditoriaSincronizacaoController::class, 'detalhe'])->name('auditoriaSincronizacao.detalhe');
        Route::post('auditoria-sincronizacao/gerar', [\App\Http\Controllers\auditoria\auditoriaSincronizacaoController::class, 'gerar'])->middleware('throttle:30,1')->name('auditoriaSincronizacao.gerar');
        Route::get('auditoria-sincronizacao/lote/previa', [\App\Http\Controllers\auditoria\auditoriaSincronizacaoController::class, 'previaLote'])->name('auditoriaSincronizacao.lote.previa');
        Route::post('auditoria-sincronizacao/lote/gerar', [\App\Http\Controllers\auditoria\auditoriaSincronizacaoController::class, 'gerarLote'])->middleware('throttle:10,1')->name('auditoriaSincronizacao.lote.gerar');
        Route::patch('conta/edit/{id}', [contaController::class, 'edit'])->name('conta.edit');
        Route::post('conta/alternar', [contaController::class, 'alternar'])->middleware('throttle:120,1')->name('conta.alternar');
        Route::post('conta/destroy', [contaController::class, 'destroy'])->name('conta.destroy');
    });
    /********************************** serie ***************************************************************/
    Route::group(['namespace' => 'serie'], function () {
        Route::get('serie', [serieController::class, 'listAll'])->name('serie.listAll');
        Route::get('serie/novo', [serieController::class, 'formAdd'])->name('serie.formAdd');
        Route::get('serie/editar/{id}', [serieController::class, 'formEdit'])->name('serie.formEdit');
        Route::post('serie/store', [serieController::class, 'strore'])->name('serie.store');
        Route::patch('serie/edit/{id}', [serieController::class, 'edit'])->name('serie.edit');
        Route::post('serie/destroy', [serieController::class, 'destroy'])->name('serie.destroy');
    });

    /********************************** banco ***************************************************************/
    Route::group(['namespace' => 'banco'], function () {
        Route::get('banco', [bancoController::class, 'listAll'])->name('banco.listAll');
        Route::get('banco/novo', [bancoController::class, 'formAdd'])->name('banco.formAdd');
        Route::get('banco/editar/{N}', [bancoController::class, 'formEdit'])->name('banco.formEdit');
        Route::post('banco/store', [bancoController::class, 'strore'])->name('banco.store');
        Route::patch('banco/edit/{N}', [bancoController::class, 'edit'])->name('banco.edit');
        Route::post('banco/destroy', [bancoController::class, 'destroy'])->name('banco.destroy');
    });

    /********************************** tipo pagamento ***************************************************************/
    // Dados da empresa (registro unico da base ativa)
    Route::get('empresa', [\App\Http\Controllers\empresa\empresaController::class, 'edit'])->name('empresa.edit');
    Route::patch('empresa', [\App\Http\Controllers\empresa\empresaController::class, 'update'])->middleware('throttle:30,1')->name('empresa.update');
    Route::get('empresa/logo', [\App\Http\Controllers\empresa\empresaController::class, 'logo'])->name('empresa.logo');

    Route::group(['namespace' => 'tipo_pagamento'], function () {
        Route::get('tipo_pagamento', [tipo_pagamentoController::class, 'listAll'])->name('tipo_pagamento.listAll');
        Route::get('tipo_pagamento/novo', [tipo_pagamentoController::class, 'formAdd'])->name('tipo_pagamento.formAdd');
        Route::get('tipo_pagamento/editar/{N}', [tipo_pagamentoController::class, 'formEdit'])->name('tipo_pagamento.formEdit');
        Route::post('tipo_pagamento/store', [tipo_pagamentoController::class, 'strore'])->name('tipo_pagamento.store');
        Route::patch('tipo_pagamento/edit/{N}', [tipo_pagamentoController::class, 'edit'])->name('tipo_pagamento.edit');
        Route::post('tipo_pagamento/destroy', [tipo_pagamentoController::class, 'destroy'])->name('tipo_pagamento.destroy');
    });


    /********************************** prod ***************************************************************/
    Route::group(['namespace' => 'prod'], function () {
        Route::get('prod', [prodController::class, 'listAllProd'])->name('prod.listAll');
        Route::get('prod/novo', [prodController::class, 'formAddProd'])->name('prod.formAddProd');
        Route::get('prod/editar/{prod}', [prodController::class, 'formEditProd'])->name('prod.formEditprod');
        Route::post('prod/store', [prodController::class, 'stroreProd'])->name('prod.store');
        Route::post('prod/validar-bases', [prodController::class, 'validarBases'])->name('prod.validarBases');
        Route::patch('prod/edit/{prod}', [prodController::class, 'edit'])->name('prod.edit');
        Route::delete('prod/destroy/{prod}', [prodController::class, 'destroy'])->name('prod.destroy');

        Route::post('prod/grupo_subGrupo', [prodController::class, 'grupo_subGrupo'])->name('prod.grupo_subGrupo');
        Route::get('prod/conta-por-grupo', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'index'])->name('prod.grupoConta');
        Route::post('prod/conta-por-grupo', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'salvar'])->name('prod.grupoContaSalvar');
        Route::post('prod/grupos/grupo-criar', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'grupoCriar'])->name('prod.grupoCriar');
        Route::post('prod/grupos/grupo-renomear', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'grupoRenomear'])->name('prod.grupoRenomear');
        Route::post('prod/grupos/grupo-excluir', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'grupoExcluir'])->name('prod.grupoExcluir');
        Route::post('prod/grupos/sub-criar', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'subCriar'])->name('prod.subCriar');
        Route::post('prod/grupos/sub-renomear', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'subRenomear'])->name('prod.subRenomear');
        Route::post('prod/grupos/sub-excluir', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'subExcluir'])->name('prod.subExcluir');
        Route::get('prod/grupos/produtos', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'produtos'])->name('prod.grupoProdutos');
        Route::get('prod/classificar', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'classificar'])->name('prod.classificar');
        Route::get('prod/classificar/lista', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'classificarLista'])->name('prod.classificarLista');
        Route::post('prod/classificar/aplicar', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'classificarAplicar'])->name('prod.classificarAplicar');
        Route::post('prod/grupos/mover', [\App\Http\Controllers\prod\ProdGrupoContaController::class, 'mover'])->name('prod.grupoMover');
    });

    /********************************** cub ***************************************************************/
    Route::group(['namespace' => 'cub'], function () {
        Route::get('cub', [CubController::class, 'listAllCub'])->name('cub.listAll');
        Route::get('cub/novo', [CubController::class, 'formAddCub'])->name('cub.formAddCub');
        Route::get('cub/editar/{cub}', [CubController::class, 'formEditCub'])->name('cub.formEditCub');
        Route::post('cub/store', [CubController::class, 'stroreCub'])->name('cub.store');
        Route::patch('cub/edit/{cub}', [CubController::class, 'edit'])->name('cub.edit');
        Route::post('cub/destroy', [CubController::class, 'destroy'])->name('cub.destroy');
    });

    /********************************** servicos ***************************************************************/
    Route::group(['namespace' => 'servico'], function () {
        Route::get('servico', [ReservervasServicosController::class, 'listAllServico'])->name('servico.listAll');
        Route::get('servico/novo', [ReservervasServicosController::class, 'formAddServico'])->name('servico.formAddServico');
        Route::get('servico/editar/{servico}', [ReservervasServicosController::class, 'formEditServico'])->name('servico.formEditServico');
        Route::post('servico/store', [ReservervasServicosController::class, 'stroreServico'])->name('servico.store');
        Route::patch('servico/edit/{servico}', [ReservervasServicosController::class, 'edit'])->name('servico.edit');
        Route::delete('servico/destroy/{servico}', [ReservervasServicosController::class, 'destroy'])->name('servico.destroy');
    });

    /********************************** nfc ***************************************************************/
    Route::group(['namespace' => 'nfc'], function () {
        Route::any('nfc', [NfcController::class, 'listAllNfc'])->name('nfc.listAll');
        Route::get('nfc/novo', [NfcController::class, 'formAddNfc'])->name('nfc.formAddNfc');
        Route::get('nfc/editar/{nfc}', [NfcController::class, 'formEditNfc'])->name('nfc.formEditNfc');

        Route::post('nfc/store', [NfcController::class, 'stroreNfc'])->name('nfc.store');

        Route::patch('nfc/edit/{nfc}', [NfcController::class, 'edit'])->name('nfc.edit');

        Route::post('nfc/destroy', [NfcController::class, 'destroy'])->name('nfc.destroy');

        Route::post('nfc/ConsultaProduto', [NfcController::class, 'ConsultaProduto'])->name('nfc.ConsultaProduto');
        Route::post('nfc/ConsultaTodosProduto', [NfcController::class, 'ConsultaTodosProduto'])->name('nfc.ConsultaTodosProduto');

        Route::get('nfc/autorizacaoPdf/{nfc}/{codFor}', [NfcController::class, 'autorizacaoPdf'])->name('nfc.autorizacaoPdf');
        Route::get('nfc/autorizacaoPdfData/{dataI}/{dataF}/{notas}', [NfcController::class, 'autorizacaoPdfData'])->name('nfc.autorizacaoPdfData');

        Route::post("nfc/consultaNotaCompra", [NfcController::class, 'consultaNotaCompra'])->name('nfc.consultaNotaCompra');

        Route::get("nfc/importaXml/{xml}", [NfcController::class, 'importaXml'])->name('nfc.importaXml');

        Route::post('nfc/consultaProdutoModal', [NfcController::class, 'consultaProdutoModal'])->name('nfc.consultaProdutoModal');

        Route::any('nfc/consultaItem', [NfcController::class, 'listAllNfcItem'])->name('nfc.listAllNfcItem');

        Route::post('nfc/verificaCnpj', [NfcController::class, 'verificaCnpj'])->name('nfc.verificaCnpj');

        Route::post('nfc/ConsultaProdutoFornecedor', [NfcController::class, 'ConsultaProdutoFornecedor'])->name('nfc.ConsultaProdutoFornecedor');
        Route::get('nfc/uploadXml', [NfcController::class, 'uploadXml'])->name('nfc.uploadXml');
        Route::post('nfc/uploadDoc', [NfcController::class, 'uploadDoc'])->name('uploadDoc');
        Route::post('nfc/consultaUndModal', [NfcController::class, 'consultaUndModal'])->name('nfc.consultaUndModal');

        Route::post('nfc/conversaoPrdNf', [NfcController::class, 'conversaoPrdNf'])->name('nfc.conversaoPrdNf');

        Route::get('nfc/listaNfContabilidade', [NfcController::class, 'listaNfContabilidade'])->name('nfc.listaNfContabilidade');
        Route::get('nfc/gerarNfContabilidade', [NfcController::class, 'gerarNfContabilidade'])->name('nfc.gerarNfContabilidade');


        Route::get('nfc/nfcDevolucao', [NfcController::class, 'nfcDevolucao'])->name('nfc.nfcDevolucao');
        Route::post('nfc/localizaNfDevolucao', [NfcController::class, 'localizaNfDevolucao'])->name('nfc.localizaNfDevolucao');
        Route::post('nfc/devolucaoStore', [NfcController::class, 'devolucaoStore'])->name('nfc.devolucaoStore');

        Route::get('nfc/nfcVerificaDevolucao', [NfcController::class, 'nfcVerificaDevolucao'])->name('nfc.nfcVerificaDevolucao');
        // Route::post('nfc/devolucaoStore',[NfcController::class,'devolucaoStore'])->name('nfc.devolucaoStore');

        Route::post('nfc/veririfcaNfDevolucao', [NfcController::class, 'veririfcaNfDevolucao'])->name('nfc.veririfcaNfDevolucao');
        Route::post('nfc/baixarDevolucao', [NfcController::class, 'baixarDevolucao'])->name('nfc.baixarDevolucao');

        /* importacao de XML da NF-e em 4 etapas */
        Route::post('nfc/xml/validar', [NfcXmlController::class, 'validar'])->middleware('throttle:30,1')->name('nfc.xml.validar');
        Route::post('nfc/xml/resumo', [NfcXmlController::class, 'resumoToken'])->name('nfc.xml.resumo');
        Route::post('nfc/xml/fornecedor', [NfcXmlController::class, 'fornecedor'])->name('nfc.xml.fornecedor');
        Route::post('nfc/xml/produtos', [NfcXmlController::class, 'produtos'])->name('nfc.xml.produtos');
        Route::post('nfc/xml/conversao', [NfcXmlController::class, 'conversao'])->name('nfc.xml.conversao');
        Route::post('nfc/xml/concluir', [NfcXmlController::class, 'concluir'])->name('nfc.xml.concluir');
        Route::get('nfc/xml/payload/{token}', [NfcXmlController::class, 'payload'])->name('nfc.xml.payload');
        Route::post('nfc/xml/vincularNota', [NfcXmlController::class, 'vincularNota'])->name('nfc.xml.vincularNota');

        /* varias notas por pedido: vinculo por item, anexos PDF/DANFE */
        Route::post('nfc/pedido/candidatos', [PedidoRecebimentoController::class, 'candidatos'])->name('nfc.pedido.candidatos');
        Route::post('nfc/pedido/validar', [PedidoRecebimentoController::class, 'validar'])->name('nfc.pedido.validar');
        Route::get('nfc/anexos/{nfc}', [PedidoRecebimentoController::class, 'anexoLista'])->name('nfc.anexos.lista');
        Route::post('nfc/anexos/{nfc}', [PedidoRecebimentoController::class, 'anexoUpload'])->middleware('throttle:30,1')->name('nfc.anexos.upload');
        Route::get('nfc/anexo/baixar/{id}', [PedidoRecebimentoController::class, 'anexoBaixar'])->name('nfc.anexos.baixar');
        Route::post('nfc/anexo/excluir', [PedidoRecebimentoController::class, 'anexoExcluir'])->name('nfc.anexos.excluir');

        /* certificado A1 e distribuicao de documentos da SEFAZ */
        Route::get('nfc/sefaz/status', [SefazController::class, 'status'])->name('nfc.sefaz.status');
        Route::post('nfc/sefaz/certificado', [SefazController::class, 'salvarCertificado'])->middleware('throttle:10,1')->name('nfc.sefaz.certificado');
        Route::post('nfc/sefaz/certificado/remover', [SefazController::class, 'removerCertificado'])->name('nfc.sefaz.certificado.remover');
        Route::post('nfc/sefaz/consultar', [SefazController::class, 'consultar'])->middleware('throttle:10,1')->name('nfc.sefaz.consultar');
        Route::get('nfc/sefaz/documentos', [SefazController::class, 'documentos'])->name('nfc.sefaz.documentos');
        Route::post('nfc/sefaz/manifestar', [SefazController::class, 'manifestar'])->middleware('throttle:20,1')->name('nfc.sefaz.manifestar');
        Route::post('nfc/sefaz/manifestar-lote', [SefazController::class, 'manifestarLote'])->middleware('throttle:30,1')->name('nfc.sefaz.manifestarLote');
        Route::post('nfc/sefaz/buscar-chave', [SefazController::class, 'buscarChave'])->middleware('throttle:10,1')->name('nfc.sefaz.buscarChave');
        Route::post('nfc/sefaz/importar', [SefazController::class, 'importar'])->name('nfc.sefaz.importar');
    });

    /********************************** financeiro ***************************************************************/
    Route::group(['namespace' => 'financeiro'], function () {

        Route::get('financeiro', [financeiroController::class, 'listAll'])->name('financeiro.listAll');
        Route::post('financeiro/destroy', [financeiroController::class, 'destroy'])->name('financeiro.destroy');
        Route::post('financeiro/destroyVario', [financeiroController::class, 'destroyVario'])->name('financeiro.destroyVario');

        Route::post('financeiro/consultaTitulo', [financeiroController::class, 'consultaTitulo'])->name('financeiro.consultaTitulo');
        Route::post('financeiro/estorna', [financeiroController::class, 'estorna'])->name('financeiro.estorna');
        Route::post('financeiro/baixa', [financeiroController::class, 'baixa'])->name('financeiro.baixa');
        Route::post('financeiro/cotacaoCub', [financeiroController::class, 'cotacaoCub'])->name('financeiro.cotacaoCub');

        Route::post('financeiro/baixaComCheque', [financeiroController::class, 'baixaComCheque'])->name('financeiro.baixaComCheque');
        Route::post('financeiro/pagtoComCheque', [financeiroController::class, 'pagtoComCheque'])->name('financeiro.pagtoComCheque');

        Route::post('financeiro/transferencia', [financeiroController::class, 'transferencia'])->name('financeiro.transferencia');
        Route::post('financeiro/destroyTransf', [financeiroController::class, 'destroyTransf'])->name('financeiro.destroyTransf');

        Route::post('financeiro/geraNrNotaFin', [financeiroController::class, 'geraNrNotaFin'])->name('financeiro.geraNrNotaFin');
        Route::post('financeiro/fluxoNovo', [financeiroController::class, 'fluxoNovo'])->name('financeiro.fluxoNovo');

        Route::get('financeiro/saldoBancario', [financeiroController::class, 'listAllsaldoBancario'])->name('financeiro.listAllsaldoBancario');
        Route::post('financeiro/conciliar', [financeiroController::class, 'conciliar'])->name('financeiro.conciliar');
        Route::post('financeiro/conciliarVarios', [financeiroController::class, 'conciliarVarios'])->name('financeiro.conciliarVarios');
        Route::post('financeiro/extrato/analisar', [ExtratoBancarioController::class, 'analisar'])->middleware('throttle:20,1')->name('extrato.analisar');
        Route::post('financeiro/extrato/conciliar', [ExtratoBancarioController::class, 'conciliar'])->middleware('throttle:30,1')->name('extrato.conciliar');
        Route::post('financeiro/extrato/lancar', [ExtratoBancarioController::class, 'lancar'])->middleware('throttle:60,1')->name('extrato.lancar');
        Route::get('financeiro/imprimeRecibo/{N}', [financeiroController::class, 'imprimeRecibo'])->name('financeiro.imprimeRecibo');

        Route::post('financeiro/baixaVarios', [financeiroController::class, 'baixaVarios'])->name('financeiro.baixaVarios');
        Route::post('financeiro/baixaBloqueios', [financeiroController::class, 'baixaBloqueios'])->name('financeiro.baixaBloqueios');
        Route::post('financeiro/buscaDespesa', [financeiroController::class, 'buscaDespesa'])->name('financeiro.buscaDespesa');
        Route::post('financeiro/geraFatura', [financeiroController::class, 'geraFatura'])->name('financeiro.geraFatura');
        Route::post('financeiro/consultaChp', [financeiroController::class, 'consultaChp'])->name('financeiro.consultaChp');


        Route::any('financeiro/baixaCaConta', [financeiroController::class, 'baixaCaConta'])->name('financeiro.baixaCaConta');
        Route::get('financeiro/ImprimirbaixaCaConta', [financeiroController::class, 'ImprimirbaixaCaConta'])->name('financeiro.ImprimirbaixaCaConta');
        Route::get('financeiro/listBaixaContabilidade', [financeiroController::class, 'listBaixaContabilidade'])->name('financeiro.listBaixaContabilidade');
        Route::get('financeiro/baixaContabildiade', [financeiroController::class, 'baixaContabildiade'])->name('financeiro.baixaContabildiade');
        Route::get('financeiro/vinculaFinanceiro', [financeiroController::class, 'vinculaFinanceiro'])->name('financeiro.vinculaFinanceiro');

        /***********************controle de recebimentos**********************************************************/
        Route::get('financeiro/controleRecebimento', [financeiroController::class, 'controleRecebimento'])->name('financeiro.controleRecebimento');
        Route::post('financeiro/controleRecebimentoDados', [financeiroController::class, 'controleRecebimentoDados'])->name('financeiro.controleRecebimentoDados');

        Route::get('financeiro/listaRecebimento', [financeiroController::class, 'listaRecebimento'])->name('financeiro.listaRecebimento');
        Route::post('financeiro/listaRecebimentoDados', [financeiroController::class, 'listaRecebimentoDados'])->name('financeiro.listaRecebimentoDados');
        Route::get('financeiro/listaRecebimentoUnidades', [financeiroController::class, 'listaRecebimentoUnidades'])->name('financeiro.listaRecebimentoUnidades');
        Route::get('financeiro/listaRecebimentoUnidadeExcel/{reserva}', [financeiroController::class, 'listaRecebimentoUnidadeExcel'])->where('reserva', '[0-9]+')->name('financeiro.listaRecebimentoUnidadeExcel');
        Route::get('financeiro/listaRecebimentoUnidadePdf/{reserva}', [financeiroController::class, 'listaRecebimentoUnidadePdf'])->where('reserva', '[0-9]+')->name('financeiro.listaRecebimentoUnidadePdf');
        Route::post('financeiro/listaRecebimentoUnidadeDados', [financeiroController::class, 'listaRecebimentoUnidadeDados'])->name('financeiro.listaRecebimentoUnidadeDados');

        /*********************** visao financeira e fluxo de caixa previsto (somente leitura) ***********************/
        Route::get('financeiro/visao', [visaoFinanceiraController::class, 'index'])->name('visaoFinanceira.index');
        Route::post('financeiro/visao/opcoes', [visaoFinanceiraController::class, 'opcoes'])->name('visaoFinanceira.opcoes');
        Route::post('financeiro/visao/dados', [visaoFinanceiraController::class, 'dados'])->name('visaoFinanceira.dados');
        Route::post('financeiro/visao/detalhe', [visaoFinanceiraController::class, 'detalhe'])->name('visaoFinanceira.detalhe');
        Route::get('financeiro/visao/exportar', [visaoFinanceiraController::class, 'exportar'])->middleware('throttle:20,1')->name('visaoFinanceira.exportar');

        Route::get('financeiro/fluxoPrevisto', [fluxoPrevistoController::class, 'index'])->name('fluxoPrevisto.index');
        Route::post('financeiro/fluxoPrevisto/opcoes', [fluxoPrevistoController::class, 'opcoes'])->name('fluxoPrevisto.opcoes');
        Route::post('financeiro/fluxoPrevisto/dados', [fluxoPrevistoController::class, 'dados'])->name('fluxoPrevisto.dados');
        Route::post('financeiro/fluxoPrevisto/detalhe', [fluxoPrevistoController::class, 'detalhe'])->name('fluxoPrevisto.detalhe');
        Route::get('financeiro/fluxoPrevisto/exportar', [fluxoPrevistoController::class, 'exportar'])->middleware('throttle:20,1')->name('fluxoPrevisto.exportar');

        /*********************** conferencia financeira (registra e aprova decisoes; nao altera o legado) ***********************/
        Route::get('financeiro/conferencia', [conferenciaFinanceiraController::class, 'index'])->name('conferenciaFinanceira.index');
        Route::post('financeiro/conferencia/lista', [conferenciaFinanceiraController::class, 'lista'])->middleware('throttle:120,1')->name('conferenciaFinanceira.lista');
        Route::post('financeiro/conferencia/detalhe', [conferenciaFinanceiraController::class, 'detalhe'])->middleware('throttle:120,1')->name('conferenciaFinanceira.detalhe');
        Route::post('financeiro/conferencia/acao', [conferenciaFinanceiraController::class, 'acao'])->middleware('throttle:60,1')->name('conferenciaFinanceira.acao');
        Route::post('financeiro/conferencia/documento', [conferenciaFinanceiraController::class, 'documento'])->middleware('throttle:60,1')->name('conferenciaFinanceira.documento');

        /*********************** contas a pagar (espelho das obrigacoes, baixas e estornos; a baixa efetiva depende de FIN_BAIXA_EFETIVA) ***********************/
        Route::get('financeiro/pagar', [pagarFinanceiroController::class, 'index'])->name('pagarFinanceiro.index');
        Route::post('financeiro/pagar/dados', [pagarFinanceiroController::class, 'dados'])->middleware('throttle:60,1')->name('pagarFinanceiro.dados');
        Route::post('financeiro/pagar/lista', [pagarFinanceiroController::class, 'lista'])->middleware('throttle:120,1')->name('pagarFinanceiro.lista');
        Route::post('financeiro/pagar/detalhe', [pagarFinanceiroController::class, 'detalhe'])->middleware('throttle:120,1')->name('pagarFinanceiro.detalhe');
        Route::post('financeiro/pagar/conferir', [pagarFinanceiroController::class, 'conferir'])->middleware('throttle:30,1')->name('pagarFinanceiro.conferir');
        Route::post('financeiro/pagar/sincronizar', [pagarFinanceiroController::class, 'sincronizar'])->middleware('throttle:20,1')->name('pagarFinanceiro.sincronizar');
        Route::post('financeiro/pagar/capturar', [pagarFinanceiroController::class, 'capturar'])->middleware('throttle:20,1')->name('pagarFinanceiro.capturar');
        Route::post('financeiro/pagar/recuperar', [pagarFinanceiroController::class, 'recuperar'])->middleware('throttle:20,1')->name('pagarFinanceiro.recuperar');
        Route::post('financeiro/pagar/baixar', [pagarFinanceiroController::class, 'baixar'])->middleware('throttle:30,1')->name('pagarFinanceiro.baixar');
        Route::post('financeiro/pagar/estornar', [pagarFinanceiroController::class, 'estornar'])->middleware('throttle:30,1')->name('pagarFinanceiro.estornar');
    });

    /********************************** ProvisÃƒÆ’Ã‚Â£o ***************************************************************/
    Route::group(['namespace' => 'previsap'], function () {
        route::get('previsao', [previsaoController::class, 'listAll'])->name('previsao.listAll');
        Route::get('previsao/novo', [previsaoController::class, 'formAdd'])->name('previsao.formAdd');
        Route::get('previsao/editar/{N}', [previsaoController::class, 'formEdit'])->name('previsao.formEdit');
        Route::post('previsao/destroy', [previsaoController::class, 'destroy'])->name('previsao.destroy');
        Route::post('previsao/store', [previsaoController::class, 'store'])->name('previsao.store');
        Route::patch('previsao/edit/{N}', [previsaoController::class, 'edit'])->name('previsao.edit');
        Route::post('previsao/destroyVario', [previsaoController::class, 'destroyVario'])->name('previsao.destroyVario');
    });


    /********************************** Requisicao ***************************************************************/
    Route::group(['namespace' => 'requisicao'], function () {
        route::get('requisicao', [requsicaoController::class, 'listAll'])->name('requisicao.listAll');
        Route::get('requisicao/novo', [requsicaoController::class, 'formAddRequisicao'])->name('requisicao.formAddRequisicao');
        Route::get('requisicao/editar/{requisicao}', [requsicaoController::class, 'formEditRequisicao'])->name('requisicao.formEditRequisicao');
        Route::delete('requisicao/destroy/{requisicao}', [requsicaoController::class, 'destroy'])->name('requisicao.destroy');
        Route::post('requisicao/store', [requsicaoController::class, 'store'])->name('requisicao.store');
    });

    /********************************** Moeda ***************************************************************/
    Route::group(['namespace' => 'moeda'], function () {
        Route::get('moeda', [moedaController::class, 'listAll'])->name('moeda.listAll');
        Route::get('moeda/moedaPetax/{moeda_id}', [moedaController::class, 'listAllPtax'])->name('moeda.listAllPtax');
        Route::get('moeda/novo', [moedaController::class, 'formAdd'])->name('moeda.formAdd');
        Route::get('moeda/novoPtax/{moeda_id}', [moedaController::class, 'formAddPtax'])->name('moeda.formAddPtax');
        Route::get('moeda/editar/{id}', [moedaController::class, 'formEdit'])->name('moeda.formEdit');
        Route::post('moeda/store', [moedaController::class, 'store'])->name('moeda.store');
        Route::post('moeda/storePtax', [moedaController::class, 'storePtax'])->name('moeda.storePtax');
        Route::patch('moeda/edit/{id}', [moedaController::class, 'edit'])->name('moeda.edit');
        Route::delete('moeda/destroy/{id}', [moedaController::class, 'destroy'])->name('moeda.destroy');
        Route::post('moeda/destroyPtax', [moedaController::class, 'destroyPtax'])->name('moeda.destroyPtax');

        Route::post('moeda/buscaPtax', [moedaController::class, 'buscaPtax'])->name('moeda.buscaPtax');
    });

    /********************************** modelo ***************************************************************/
    Route::group(['namespace' => 'modelo'], function () {
        Route::get('modelo', [modeloController::class, 'listAllModelo'])->name('modelo.listAll');
        Route::get('modelo/novo', [modeloController::class, 'addModelo'])->name('modelo.formAddModelo');
        Route::post('modelo/store', [modeloController::class, 'stroreModelo'])->name('modelo.store');
        Route::get('modelo/editar/{modelo}', [modeloController::class, 'formEditModelo'])->name('modelo.formEditModelo');
        Route::patch('modelo/edit/{modelo}', [modeloController::class, 'edit'])->name('modelo.edit');
        Route::delete('modelo/destroy/{modelo}', [modeloController::class, 'destroy'])->name('modelo.destroy');
    });

    /********************************** pedido ***************************************************************/
    Route::group(['namespace' => 'pedido'], function () {
        Route::get('pedido', [pedidoController::class, 'listAll'])->name('pedido.listAll');
        Route::get('pedido/editar', [PedidoRecebimentoController::class, 'detalhe'])->name('pedido.formEdit');
        Route::get('pedido/recebimentos/{id}', [PedidoRecebimentoController::class, 'dados'])->name('pedido.recebimentos');
        Route::post('pedido/recebimentos/{id}/encerrar', [PedidoRecebimentoController::class, 'encerrar'])->name('pedido.encerrar');
        Route::post('pedido/recebimentos/{id}/reabrir', [PedidoRecebimentoController::class, 'reabrir'])->name('pedido.reabrir');
        Route::post('pedido/destroy', [pedidoController::class, 'destroy'])->name('pedido.destroy');

        Route::get('pedido/importar', [pedidoController::class, 'formImportarExcel'])->name('pedido.importar');
        Route::post('pedido/importar-excel/ler', [pedidoController::class, 'lerExcel'])->name('pedido.importar.ler');
        Route::post('pedido/importar-excel/salva', [pedidoController::class, 'salvarImportacaoExcel'])->name('pedido.salvarImportacaoExcel');
        Route::get('pedido/relatorio-fornecedor/{id}', [pedidoController::class, 'relatorioFornecedor'])->name('pedido.relatorioFornecedor');

        /******************************** pedido entrada manual ********************************/
        Route::get('pedido/create', [pedidoController::class, 'create'])->name('pedido.create');
        Route::post('pedido/store', [pedidoController::class, 'store'])->name('pedido.store');

        /******************************** pedido entrada nota ********************************/
        Route::get('pedido/entrada-nota', [PedidoEntradaNotaController::class, 'index'])->name('pedidoEntradaNota.index');
        Route::get('pedido/entrada-nota/buscar-pedidos-com-saldo', [pedidoEntradaNotaController::class, 'buscarPedidosComSaldo'])->name('pedidoEntradaNota.buscarPedidosComSaldo');
        Route::post('pedido/entrada-nota/montar', [pedidoEntradaNotaController::class, 'montarEntrada'])->name('pedidoEntradaNota.montarEntrada');
        Route::post('pedido/entrada-nota/salvar', [pedidoEntradaNotaController::class, 'salvar'])->name('pedidoEntradaNota.salvar');
        Route::get('pedido/entrada-nota/dados-manual', [PedidoEntradaNotaController::class, 'dadosManual'])->name('pedidoEntradaNota.dadosManual');
        Route::post('pedido/entrada-nota/salvar-manual', [PedidoEntradaNotaController::class, 'salvarManual'])->name('pedidoEntradaNota.salvarManual');

        /****************************** solicitacao compra ******************************/
        Route::get('solicitacao-compra', [solicitacaoCompraController::class, 'index'])->name('solicitacaoCompra.index');
        Route::get('solicitacao-compra/create', [solicitacaoCompraController::class, 'create'])->name('solicitacaoCompra.create');
        Route::get('solicitacao-compra/almoxarifado', [solicitacaoCompraController::class, 'almoxarifado'])->name('solicitacaoCompra.almoxarifado');
        Route::get('solicitacao-compra/almoxarifado/produtos', [solicitacaoCompraController::class, 'produtosAlmoxarifado'])->name('solicitacaoCompra.produtosAlmoxarifado');
        Route::get('solicitacao-compra/pesquisar-produtos', [solicitacaoCompraController::class, 'pesquisarProdutos'])->name('solicitacaoCompra.pesquisarProdutos');
        Route::get('solicitacao-compra/opcoes-produto-automatico', [solicitacaoCompraController::class, 'opcoesProdutoAutomatico'])->name('solicitacaoCompra.opcoesProdutoAutomatico');
        Route::get('solicitacao-compra/subgrupos-produto-automatico', [solicitacaoCompraController::class, 'subgruposProdutoAutomatico'])->name('solicitacaoCompra.subgruposProdutoAutomatico');
        Route::post('solicitacao-compra/store', [solicitacaoCompraController::class, 'store'])->name('solicitacaoCompra.store');
        Route::get('solicitacao-compra/editar/{id}', [solicitacaoCompraController::class, 'edit'])->whereNumber('id')->name('solicitacaoCompra.edit');
        Route::post('solicitacao-compra/atualizar/{id}', [solicitacaoCompraController::class, 'update'])->whereNumber('id')->name('solicitacaoCompra.update');
        Route::delete('solicitacao-compra/excluir/{id}', [solicitacaoCompraController::class, 'destroy'])->whereNumber('id')->name('solicitacaoCompra.destroy');
        Route::get('solicitacao-compra/analise/{id}', [solicitacaoCompraController::class, 'analise'])->name('solicitacaoCompra.analise');
        Route::get('solicitacao-compra/cotacao/{id}', [solicitacaoCompraController::class, 'cotacao'])->whereNumber('id')->name('solicitacaoCompra.cotacao');
        Route::get('solicitacao-compra/cotacao/{id}/pdf', [\App\Http\Controllers\solicitacao_compra\CotacaoFornecedorController::class, 'pdf'])->whereNumber('id')->name('solicitacaoCompra.cotacaoPdf');
        Route::get('solicitacao-compra/cotacao/{id}/excel', [\App\Http\Controllers\solicitacao_compra\CotacaoFornecedorController::class, 'excel'])->whereNumber('id')->name('solicitacaoCompra.cotacaoExcel');
        Route::post('solicitacao-compra/cotacao/{id}/link', [\App\Http\Controllers\solicitacao_compra\CotacaoFornecedorController::class, 'criarLink'])->whereNumber('id')->middleware('throttle:30,1')->name('solicitacaoCompra.cotacaoLink');
        Route::post('solicitacao-compra/cotacao/{id}/link-email', [\App\Http\Controllers\solicitacao_compra\CotacaoFornecedorController::class, 'enviarLinkEmail'])->whereNumber('id')->middleware('throttle:20,1')->name('solicitacaoCompra.cotacaoLinkEmail');
        Route::post('solicitacao-compra/cotacao/{id}/links/limpar', [\App\Http\Controllers\solicitacao_compra\CotacaoFornecedorController::class, 'limparDuplicados'])->whereNumber('id')->name('solicitacaoCompra.cotacaoLinksLimpar');
        Route::get('solicitacao-compra/cotacao/{id}/regime', [\App\Http\Controllers\solicitacao_compra\CotacaoFornecedorController::class, 'regime'])->whereNumber('id')->middleware('throttle:60,1')->name('solicitacaoCompra.cotacaoRegime');
        Route::get('solicitacao-compra/cotacao/{id}/links', [\App\Http\Controllers\solicitacao_compra\CotacaoFornecedorController::class, 'links'])->whereNumber('id')->name('solicitacaoCompra.cotacaoLinks');
        Route::get('solicitacao-compra/cotacao/{id}/respostas', [\App\Http\Controllers\solicitacao_compra\CotacaoFornecedorController::class, 'respostas'])->whereNumber('id')->name('solicitacaoCompra.cotacaoRespostas');
        Route::post('solicitacao-compra/analise/{id}/salvar', [solicitacaoCompraController::class, 'salvarAnalise'])->name('solicitacaoCompra.salvarAnalise');
        Route::post('solicitacao-compra/analise/{id}/gerar-pedidos', [solicitacaoCompraController::class, 'gerarPedidos'])->name('solicitacaoCompra.gerarPedidos');
        Route::post('solicitacao-compra/analise/{id}/gerar-pedido-receber-nota', [solicitacaoCompraController::class, 'gerarPedidoReceberNota'])->name('solicitacaoCompra.gerarPedidoReceberNota');
        Route::post('solicitacao-compra/analise/{id}/item/{item}/produto', [solicitacaoCompraController::class, 'definirProduto'])->whereNumber('id')->whereNumber('item')->name('solicitacaoCompra.definirProduto');
Route::post('/solicitacao-compra/analise/{id}/gerar-nota-financeiro', [solicitacaoCompraController::class, 'gerarNotaFinanceiro'])->name('solicitacaoCompra.gerarNotaFinanceiro');

        Route::get('solicitacao-compra/item-imagem/{id}', [solicitacaoCompraController::class, 'imagemItem'])->whereNumber('id')->name('solicitacaoCompra.imagemItem');
        Route::get('solicitacao-compra/relatorio/{id}', [solicitacaoCompraController::class, 'relatorio'])->name('solicitacaoCompra.relatorio');
    });

    /********************************** carimbo de notas fiscais ***************************************************************/
    Route::get('carimbo', [CarimboController::class, 'index'])->name('carimbo.index');
    Route::get('carimbo/novo', [CarimboController::class, 'create'])->name('carimbo.create');
    Route::post('carimbo/lote', [CarimboController::class, 'storeLote'])->name('carimbo.storeLote');
    Route::post('carimbo/lote/{lote}/nota', [CarimboController::class, 'storeNota'])->name('carimbo.storeNota');
    Route::get('carimbo/lote/{lote}', [CarimboController::class, 'show'])->name('carimbo.show');
    Route::get('carimbo/lote/{lote}/pdf', [CarimboController::class, 'pdfUnico'])->name('carimbo.pdfUnico');
    Route::get('carimbo/lote/{lote}/zip', [CarimboController::class, 'zip'])->name('carimbo.zip');
    Route::post('carimbo/nota/{id}/atualizar', [CarimboController::class, 'update'])->name('carimbo.update');
    Route::post('carimbo/nota/{id}/excluir', [CarimboController::class, 'destroy'])->name('carimbo.destroy');
    Route::get('carimbo/nota/{id}/{tipo}', [CarimboController::class, 'arquivo'])->where('tipo', 'carimbada|original')->name('carimbo.arquivo');
    Route::get('carimbo/assinatura', [CarimboController::class, 'assinatura'])->name('carimbo.assinatura');
    Route::post('carimbo/assinatura', [CarimboController::class, 'salvarAssinatura'])->name('carimbo.salvarAssinatura');

    /********************************** bot de compras (telegram) ***************************************************************/
    // O webhook do Telegram fica em routes/api.php (sem sessao nem CSRF).
    Route::get('bot-compras', [AcessosController::class, 'index'])->name('botCompras.acessos');
    Route::post('bot-compras/usuario/{id}', [AcessosController::class, 'salvar'])->name('botCompras.salvarAcesso');
});


// A rota publica `/limpar-sessao` foi removida em 12/09/2026. Era scaffolding de
// desenvolvimento: respondia sem login e fazia session()->flush(). Nao chegava a
// ser brecha (so derrubava a sessao de quem a chamava), mas nao tem uso em
// producao e atrapalhava a varredura de rotas. Quem precisa sair usa /logout.

Route::get('solicitacao-compra/nova', function () { return redirect()->route('solicitacaoCompra.create'); })->name('solicitacaoCompra.nova');

Route::get('solicitacao-compra/minhas', [solicitacaoCompraController::class, 'minhas'])->name('solicitacaoCompra.minhas');

use App\Http\Controllers\Auth\EmpresaController;

/* SCHMITT_EMPRESA_ROUTES_V3 */
Route::get('/empresa/opcoes', [\App\Http\Controllers\Auth\EmpresaController::class, 'opcoes'])->name('empresa.opcoes')->middleware('auth');
Route::post('/empresa/trocar', [\App\Http\Controllers\Auth\EmpresaController::class, 'trocar'])->name('empresa.trocar')->middleware(['auth','throttle:30,1']);
// Link dos avisos do bot de compras: troca para a empresa da solicitacao e abre a analise.
Route::get('/empresa/abrir-solicitacao-compra/{base}/{id}', [\App\Http\Controllers\Auth\EmpresaController::class, 'abrirSolicitacaoCompra'])->whereNumber('id')->name('empresa.abrirSolicitacaoCompra')->middleware('auth');

/********************************** permutas ***************************************************************/
Route::group(['middleware' => ['auth']], function () {
    Route::get('permutas', [\App\Http\Controllers\Permutas\PermutaController::class, 'index'])->name('permutas.index');
    Route::post('permutas', [\App\Http\Controllers\Permutas\PermutaController::class, 'store'])->name('permutas.store');
    Route::get('permutas/{id}/dados', [\App\Http\Controllers\Permutas\PermutaController::class, 'dados'])->whereNumber('id')->name('permutas.dados');
    Route::patch('permutas/{id}', [\App\Http\Controllers\Permutas\PermutaController::class, 'update'])->whereNumber('id')->name('permutas.update');
    Route::put('permutas/{id}/titulacao', [\App\Http\Controllers\Permutas\PermutaController::class, 'titulacao'])->whereNumber('id')->name('permutas.titulacao');
    Route::post('permutas/{id}/documentos', [\App\Http\Controllers\Permutas\PermutaController::class, 'anexar'])->whereNumber('id')->name('permutas.anexar');
    Route::get('permutas/{id}/documentos/{doc}', [\App\Http\Controllers\Permutas\PermutaController::class, 'documento'])->whereNumber(['id', 'doc'])->name('permutas.documento');
    Route::delete('permutas/{id}/documentos/{doc}', [\App\Http\Controllers\Permutas\PermutaController::class, 'removerDocumento'])->whereNumber(['id', 'doc'])->name('permutas.removerDocumento');
    Route::post('permutas/{id}/venda/conferir', [\App\Http\Controllers\Permutas\PermutaController::class, 'conferirVenda'])->whereNumber('id')->name('permutas.conferirVenda');
    Route::post('permutas/{id}/venda', [\App\Http\Controllers\Permutas\PermutaController::class, 'gerarVenda'])->whereNumber('id')->middleware('throttle:10,1')->name('permutas.gerarVenda');
    Route::post('permutas/{id}/venda/cancelar', [\App\Http\Controllers\Permutas\PermutaController::class, 'cancelarVenda'])->whereNumber('id')->middleware('throttle:10,1')->name('permutas.cancelarVenda');
});
Route::get('/solicitacao-compra/autocomplete-produtos', [\App\Http\Controllers\solicitacao_compra\solicitacaoCompraController::class, 'pesquisarProdutos'])->middleware('auth')->name('solicitacaoCompra.autocompleteProdutos');

/********************************** cobranca bancaria (boletos por API) ***************************************************************/
Route::group(['middleware' => ['auth'], 'prefix' => 'cobranca'], function () {
    $c = \App\Http\Controllers\cobranca\CobrancaController::class;
    Route::get('/', [$c, 'index'])->name('cobranca.index');
    Route::get('/dados/{aba}', [$c, 'dados'])->middleware('throttle:120,1')->name('cobranca.dados');
    Route::get('/boletos/{id}', [$c, 'detalhe'])->whereNumber('id')->middleware('throttle:120,1')->name('cobranca.detalhe');
    Route::get('/elegiveis', [$c, 'elegiveis'])->middleware('throttle:120,1')->name('cobranca.elegiveis');
    Route::post('/previa', [$c, 'previa'])->middleware('throttle:60,1')->name('cobranca.previa');
    Route::post('/boletos', [$c, 'registrar'])->middleware('throttle:20,1')->name('cobranca.registrar');
    Route::post('/boletos/{id}/reenviar', [$c, 'reenviar'])->whereNumber('id')->middleware('throttle:20,1')->name('cobranca.reenviar');
    Route::post('/boletos/{id}/consultar', [$c, 'consultar'])->whereNumber('id')->middleware('throttle:30,1')->name('cobranca.consultar');
    Route::post('/boletos/excluir-lote', [$c, 'excluirLote'])->middleware('throttle:10,1')->name('cobranca.excluirLote');
    Route::delete('/boletos/{id}', [$c, 'excluir'])->whereNumber('id')->middleware('throttle:20,1')->name('cobranca.excluir');
    Route::post('/boletos/{id}/cancelar', [$c, 'cancelar'])->whereNumber('id')->middleware('throttle:20,1')->name('cobranca.cancelar');
    Route::get('/boletos/{id}/imprimir', [$c, 'imprimir'])->whereNumber('id')->middleware('throttle:30,1')->name('cobranca.imprimir');
    Route::post('/pendencias/{id}/tratar', [$c, 'tratar'])->whereNumber('id')->middleware('throttle:30,1')->name('cobranca.tratar');
    Route::post('/sincronizar', [$c, 'sincronizar'])->middleware('throttle:6,1')->name('cobranca.sincronizar');
    Route::get('/eventos/{id}', [$c, 'evento'])->whereNumber('id')->middleware('throttle:120,1')->name('cobranca.evento');
    Route::get('/ajuda', [$c, 'ajuda'])->name('cobranca.ajuda');
    Route::get('/configuracao', [$c, 'configuracao'])->name('cobranca.configuracao');
    Route::post('/configuracao', [$c, 'salvarConfiguracao'])->middleware('throttle:20,1')->name('cobranca.configuracao.salvar');
    Route::post('/configuracao/{id}/testar', [$c, 'testarConfiguracao'])->whereNumber('id')->middleware('throttle:10,1')->name('cobranca.configuracao.testar');
    Route::post('/configuracao/{id}/webhook', [$c, 'gerarWebhook'])->whereNumber('id')->middleware('throttle:10,1')->name('cobranca.configuracao.webhook');
});
// Cotacao preenchida pelo fornecedor: publico (sem login). Token {base}.{id}.{segredo}; so o hash fica guardado.
Route::get('cotacao-fornecedor/{token}', [\App\Http\Controllers\solicitacao_compra\CotacaoFornecedorController::class, 'form'])->middleware('throttle:60,1')->name('cotacaoFornecedor.form');
Route::post('cotacao-fornecedor/{token}', [\App\Http\Controllers\solicitacao_compra\CotacaoFornecedorController::class, 'enviar'])->middleware('throttle:20,1')->name('cotacaoFornecedor.enviar');

// Webhook dos bancos: publico (sem sessao). Token {base}.{id}.{segredo} na URL; so manda CONSULTAR o boleto, nunca baixa sozinho.
Route::post('webhooks/cobranca/{provedor}/{token}', \App\Http\Controllers\cobranca\CobrancaWebhookController::class)->middleware('throttle:120,1')->name('cobranca.webhook');

/********************************** NFS-e (padrao nacional: notas, servicos e configuracao do prestador) *****************************/
Route::group(['middleware' => ['auth'], 'prefix' => 'nfse'], function () {
    $c = \App\Http\Controllers\nfse\NfseController::class;
    Route::get('/', [$c, 'index'])->name('nfse.index');
    $rec = \App\Http\Controllers\nfse\NfseRecebidaController::class;
    Route::get('/recebidas', [$rec, 'index'])->name('nfse.recebidas');
    Route::get('/recebidas/dados', [$rec, 'dados'])->middleware('throttle:120,1')->name('nfse.recebidas.dados');
    Route::post('/recebidas/buscar', [$rec, 'buscar'])->middleware('throttle:60,1')->name('nfse.recebidas.buscar');
    Route::get('/recebidas/{id}/entrada', [$rec, 'preparar'])->whereNumber('id')->middleware('throttle:60,1')->name('nfse.recebidas.preparar');
    Route::post('/recebidas/{id}/entrada', [$rec, 'montar'])->whereNumber('id')->middleware('throttle:30,1')->name('nfse.recebidas.montar');
    Route::get('/recebidas/{id}/xml', [$rec, 'xml'])->whereNumber('id')->middleware('throttle:60,1')->name('nfse.recebidas.xml');
    Route::get('/dados/{aba}', [$c, 'dados'])->middleware('throttle:120,1')->name('nfse.dados');
    Route::get('/clientes', [$c, 'clientes'])->middleware('throttle:120,1')->name('nfse.clientes');
    Route::get('/auditoria/clientes', [$c, 'auditoria'])->middleware('throttle:30,1')->name('nfse.auditoria');
    Route::get('/auditoria/clientes/{cod}', [$c, 'clienteAuditoria'])->whereNumber('cod')->middleware('throttle:120,1')->name('nfse.auditoria.cliente');
    Route::post('/auditoria/clientes/{cod}', [$c, 'corrigirCliente'])->whereNumber('cod')->middleware('throttle:30,1')->name('nfse.auditoria.corrigir');
    Route::get('/municipios', [$c, 'municipios'])->middleware('throttle:120,1')->name('nfse.municipios');
    Route::get('/notas/{id}', [$c, 'nota'])->whereNumber('id')->middleware('throttle:120,1')->name('nfse.nota');
    Route::post('/notas', [$c, 'criarNota'])->middleware('throttle:30,1')->name('nfse.notas.criar');
    Route::delete('/notas/{id}', [$c, 'excluirNota'])->whereNumber('id')->middleware('throttle:20,1')->name('nfse.notas.excluir');
    Route::get('/notas/{id}/previa', [$c, 'previa'])->whereNumber('id')->middleware('throttle:60,1')->name('nfse.notas.previa');
    Route::post('/notas/{id}/emitir', [$c, 'emitir'])->whereNumber('id')->middleware('throttle:20,1')->name('nfse.notas.emitir');
    Route::post('/notas/{id}/reconciliar', [$c, 'reconciliar'])->whereNumber('id')->middleware('throttle:20,1')->name('nfse.notas.reconciliar');
    Route::post('/notas/{id}/cancelar', [$c, 'cancelar'])->whereNumber('id')->middleware('throttle:10,1')->name('nfse.notas.cancelar');
    Route::get('/notas/{id}/xml/{tipo}', [$c, 'xml'])->whereNumber('id')->middleware('throttle:60,1')->name('nfse.notas.xml');
    Route::post('/configuracao', [$c, 'salvarConfiguracao'])->middleware('throttle:20,1')->name('nfse.configuracao.salvar');
    Route::post('/configuracao/{id}/testar', [$c, 'testarConexao'])->whereNumber('id')->name('nfse.configuracao.testar');
    Route::post('/servicos', [$c, 'salvarServico'])->middleware('throttle:30,1')->name('nfse.servicos.salvar');
    Route::delete('/servicos/{id}', [$c, 'inativarServico'])->whereNumber('id')->middleware('throttle:20,1')->name('nfse.servicos.inativar');
});

/********************************** apuracao CBS (debitos e creditos) ***************************************************************/
Route::group(['middleware' => ['auth'], 'prefix' => 'cbs'], function () {
    $c = \App\Http\Controllers\Cbs\CbsController::class;
    Route::get('/', [$c, 'index'])->name('cbs.index');
    Route::get('/dados/{aba}', [$c, 'dados'])->middleware('throttle:120,1')->name('cbs.dados');
    Route::post('/credencial', [$c, 'salvarCredencial'])->middleware('throttle:10,1')->name('cbs.credencial.salvar');
    Route::post('/credencial/testar', [$c, 'testarCredencial'])->middleware('throttle:10,1')->name('cbs.credencial.testar');
    Route::post('/consultar', [$c, 'consultar'])->middleware('throttle:10,1')->name('cbs.consultar');
    Route::post('/atualizar', [$c, 'atualizar'])->middleware('throttle:20,1')->name('cbs.atualizar');
    Route::get('/documentos/{id}', [$c, 'documento'])->whereNumber('id')->middleware('throttle:120,1')->name('cbs.documento');
    Route::post('/documentos/{id}/xml', [$c, 'anexarXml'])->whereNumber('id')->middleware('throttle:20,1')->name('cbs.documento.xml');
    Route::post('/documentos/{id}/sefaz', [$c, 'sefaz'])->whereNumber('id')->middleware('throttle:10,1')->name('cbs.documento.sefaz');
    Route::post('/solicitacoes/{id}/rebaixar', [$c, 'rebaixar'])->whereNumber('id')->middleware('throttle:10,1')->name('cbs.rebaixar');
    Route::get('/solicitacoes/{id}/arquivo', [$c, 'arquivo'])->whereNumber('id')->middleware('throttle:30,1')->name('cbs.arquivo');
});

/********************************** aquisicao de terreno ***************************************************************/
Route::group(['middleware' => ['auth'], 'prefix' => 'terrenos'], function () {
    $c = \App\Http\Controllers\Terrenos\TerrenoController::class;
    Route::get('/', [$c, 'index'])->name('terrenos.index');
    Route::get('/permissoes', [$c, 'permissoes'])->name('terrenos.permissoes');
    Route::get('/permissoes/dados', [$c, 'permissoesDados'])->middleware('throttle:60,1')->name('terrenos.permissoes.dados');
    Route::post('/permissoes', [$c, 'permissoesSalvar'])->middleware('throttle:30,1')->name('terrenos.permissoes.salvar');
    Route::get('/cadastros', [$c, 'cadastros'])->middleware('throttle:120,1')->name('terrenos.cadastros');
    Route::post('/', [$c, 'store'])->middleware('throttle:30,1')->name('terrenos.store');
    Route::get('/{id}/dados', [$c, 'dados'])->whereNumber('id')->middleware('throttle:120,1')->name('terrenos.dados');
    Route::patch('/{id}', [$c, 'update'])->whereNumber('id')->middleware('throttle:60,1')->name('terrenos.update');
    Route::delete('/{id}', [$c, 'destroy'])->whereNumber('id')->middleware('throttle:10,1')->name('terrenos.destroy');
    Route::post('/{id}/proprietarios', [$c, 'proprietario'])->whereNumber('id')->middleware('throttle:60,1')->name('terrenos.proprietario');
    Route::post('/{id}/proprietarios/{pid}/cadastro', [$c, 'cadastrarProprietario'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('terrenos.proprietario.cadastro');
    Route::delete('/{id}/proprietarios/{pid}', [$c, 'removerProprietario'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('terrenos.proprietario.remover');
    Route::post('/{id}/avancar', [$c, 'avancar'])->whereNumber('id')->middleware('throttle:30,1')->name('terrenos.avancar');
    Route::post('/{id}/retornar', [$c, 'retornar'])->whereNumber('id')->middleware('throttle:20,1')->name('terrenos.retornar');
    Route::post('/{id}/encerrar', [$c, 'encerrar'])->whereNumber('id')->middleware('throttle:10,1')->name('terrenos.encerrar');
    Route::post('/{id}/analises', [$c, 'analiseNova'])->whereNumber('id')->middleware('throttle:60,1')->name('terrenos.analise.nova');
    Route::patch('/{id}/analises/{aid}', [$c, 'analiseSalvar'])->whereNumber(['id', 'aid'])->middleware('throttle:90,1')->name('terrenos.analise.salvar');
    Route::post('/{id}/documentos', [$c, 'documentoNovo'])->whereNumber('id')->middleware('throttle:60,1')->name('terrenos.documento.novo');
    Route::patch('/{id}/documentos/{doc}', [$c, 'documentoSalvar'])->whereNumber(['id', 'doc'])->middleware('throttle:90,1')->name('terrenos.documento.salvar');
    Route::post('/{id}/documentos/{doc}/arquivo', [$c, 'documentoAnexar'])->whereNumber(['id', 'doc'])->middleware('throttle:30,1')->name('terrenos.documento.anexar');
    Route::get('/{id}/documentos/{doc}', [$c, 'documento'])->whereNumber(['id', 'doc'])->middleware('throttle:60,1')->name('terrenos.documento');
    Route::delete('/{id}/documentos/{doc}', [$c, 'documentoRemover'])->whereNumber(['id', 'doc'])->middleware('throttle:30,1')->name('terrenos.documento.remover');
    Route::post('/{id}/viabilidade', [$c, 'viabilidade'])->whereNumber('id')->middleware('throttle:60,1')->name('terrenos.viabilidade');
    Route::post('/{id}/viabilidade/{vid}/congelar', [$c, 'viabilidadeCongelar'])->whereNumber(['id', 'vid'])->middleware('throttle:20,1')->name('terrenos.viabilidade.congelar');
    Route::post('/{id}/pareceres', [$c, 'parecer'])->whereNumber('id')->middleware('throttle:30,1')->name('terrenos.parecer');
    Route::post('/pareceres/areas', [$c, 'parecerAreaSalvar'])->middleware('throttle:30,1')->name('terrenos.parecer.area.nova');
    Route::patch('/pareceres/areas/{aid}', [$c, 'parecerAreaSalvar'])->whereNumber('aid')->middleware('throttle:30,1')->name('terrenos.parecer.area.salvar');
    Route::post('/{id}/pareceres/itens',[$c, 'parecerItemNovo'])->whereNumber('id')->middleware('throttle:60,1')->name('terrenos.parecer.item.novo');
    Route::patch('/{id}/pareceres/itens/{iid}', [$c, 'parecerItemSalvar'])->whereNumber(['id', 'iid'])->middleware('throttle:90,1')->name('terrenos.parecer.item.salvar');
    Route::post('/{id}/pareceres/itens/{iid}/arquivo', [$c, 'parecerItemAnexar'])->whereNumber(['id', 'iid'])->middleware('throttle:30,1')->name('terrenos.parecer.item.anexar');
    Route::get('/{id}/pareceres/itens/{iid}', [$c, 'parecerItemArquivo'])->whereNumber(['id', 'iid'])->middleware('throttle:60,1')->name('terrenos.parecer.item.arquivo');
    Route::delete('/{id}/pareceres/itens/{iid}', [$c, 'parecerItemRemover'])->whereNumber(['id', 'iid'])->middleware('throttle:30,1')->name('terrenos.parecer.item.remover');
    Route::post('/{id}/aprovacao/preparar', [$c, 'prepararAprovacao'])->whereNumber('id')->middleware('throttle:20,1')->name('terrenos.aprovacao.preparar');
    Route::post('/{id}/aprovacao/decidir', [$c, 'decidir'])->whereNumber('id')->middleware('throttle:20,1')->name('terrenos.aprovacao.decidir');
    Route::post('/{id}/condicoes/{cid}', [$c, 'condicao'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('terrenos.condicao');
    Route::post('/{id}/propostas', [$c, 'proposta'])->whereNumber('id')->middleware('throttle:30,1')->name('terrenos.proposta');
    Route::post('/{id}/propostas/{pid}/decidir', [$c, 'propostaDecidir'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('terrenos.proposta.decidir');
    Route::post('/{id}/contrato', [$c, 'contrato'])->whereNumber('id')->middleware('throttle:30,1')->name('terrenos.contrato');
    Route::post('/{id}/contrato/enviar', [$c, 'contratoEnviar'])->whereNumber('id')->middleware('throttle:20,1')->name('terrenos.contrato.enviar');
    Route::post('/{id}/contrato/assinar', [$c, 'contratoAssinar'])->whereNumber('id')->middleware('throttle:20,1')->name('terrenos.contrato.assinar');
    Route::post('/{id}/pagamentos', [$c, 'pagamento'])->whereNumber('id')->middleware('throttle:60,1')->name('terrenos.pagamento');
    Route::delete('/{id}/pagamentos/{pid}', [$c, 'pagamentoRemover'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('terrenos.pagamento.remover');
    Route::post('/{id}/cronograma', [$c, 'cronograma'])->whereNumber('id')->middleware('throttle:10,1')->name('terrenos.cronograma');
    Route::post('/{id}/fechamento', [$c, 'fechamento'])->whereNumber('id')->middleware('throttle:30,1')->name('terrenos.fechamento');
    Route::post('/{id}/concluir', [$c, 'concluir'])->whereNumber('id')->middleware('throttle:5,1')->name('terrenos.concluir');
    Route::post('/{id}/converter', [$c, 'converter'])->whereNumber('id')->middleware('throttle:5,1')->name('terrenos.converter');
    // Terreno já adquirido (regularização): não gera lançamento no fluxo.
    Route::get('/regularizacao/centros', [$c, 'regCentros'])->middleware('throttle:60,1')->name('terrenos.regularizacao.centros');
    Route::get('/regularizacao/legado/{ca}', [$c, 'regLegado'])->whereNumber('ca')->middleware('throttle:60,1')->name('terrenos.regularizacao.legado');
    Route::post('/regularizacao', [$c, 'regVincular'])->middleware('throttle:20,1')->name('terrenos.regularizacao.vincular');
    Route::patch('/{id}/regularizacao', [$c, 'regSalvar'])->whereNumber('id')->middleware('throttle:60,1')->name('terrenos.regularizacao.salvar');
    Route::post('/{id}/regularizacao/concluir', [$c, 'regConcluir'])->whereNumber('id')->middleware('throttle:5,1')->name('terrenos.regularizacao.concluir');
});

/********************************** estruturacao do empreendimento ***************************************************************/
Route::group(['middleware' => ['auth'], 'prefix' => 'empreendimentos'], function () {
    $c = \App\Http\Controllers\Empreendimentos\EmpreendimentoController::class;
    Route::get('/', [$c, 'index'])->name('emp.index');
    Route::get('/permissoes', [$c, 'permissoes'])->name('emp.permissoes');
    Route::get('/permissoes/dados', [$c, 'permissoesDados'])->middleware('throttle:60,1')->name('emp.permissoes.dados');
    Route::post('/permissoes', [$c, 'permissoesSalvar'])->middleware('throttle:30,1')->name('emp.permissoes.salvar');
    Route::post('/constituir', [$c, 'constituir'])->middleware('throttle:20,1')->name('emp.constituir');
    Route::get('/{id}/dados', [$c, 'dados'])->whereNumber('id')->middleware('throttle:120,1')->name('emp.dados');
    Route::get('/{id}/arquivo/{tipo}/{aid}', [$c, 'arquivo'])->whereNumber(['id', 'aid'])->where('tipo', 'versao|planta|licenca|origem')->name('emp.arquivo');
    Route::patch('/{id}', [$c, 'salvarDados'])->whereNumber('id')->middleware('throttle:60,1')->name('emp.salvar');
    Route::post('/{id}/etapa', [$c, 'etapa'])->whereNumber('id')->middleware('throttle:30,1')->name('emp.etapa');
    Route::post('/{id}/cancelar', [$c, 'cancelar'])->whereNumber('id')->middleware('throttle:10,1')->name('emp.cancelar');
    Route::post('/{id}/itens/{ent}', [$c, 'itemSalvar'])->whereNumber('id')->where('ent', '[a-z]+')->middleware('throttle:120,1')->name('emp.item');
    Route::delete('/{id}/itens/{ent}/{iid}', [$c, 'itemExcluir'])->whereNumber(['id', 'iid'])->where('ent', '[a-z]+')->middleware('throttle:30,1')->name('emp.item.excluir');
    Route::post('/{id}/estrutura-fisica/previa', [$c, 'fisicaPrevia'])->whereNumber('id')->middleware('throttle:240,1')->name('emp.fisica.previa');
    Route::post('/{id}/estrutura-fisica/gerar', [$c, 'fisicaGerar'])->whereNumber('id')->middleware('throttle:10,1')->name('emp.fisica.gerar');
    Route::post('/{id}/estrutura-fisica/{lote}/desfazer', [$c, 'fisicaDesfazer'])->whereNumber(['id', 'lote'])->middleware('throttle:10,1')->name('emp.fisica.desfazer');
    Route::post('/{id}/estrutura-validacao/areas', [$c, 'estruturaAreas'])->whereNumber('id')->middleware('throttle:30,1')->name('emp.estrutura.areas');
    Route::post('/{id}/estrutura-validacao/concluir', [$c, 'estruturaConcluir'])->whereNumber('id')->middleware('throttle:10,1')->name('emp.estrutura.concluir');
    Route::post('/{id}/unidades/fracoes', [$c, 'calcularFracoes'])->whereNumber('id')->middleware('throttle:10,1')->name('emp.unidades.fracoes');
    Route::post('/{id}/unidades/ratear', [$c, 'ratearAreas'])->whereNumber('id')->middleware('throttle:10,1')->name('emp.unidades.ratear');
    Route::post('/{id}/estrutura/excluir', [$c, 'estruturaExcluir'])->whereNumber('id')->middleware('throttle:10,1')->name('emp.estrutura.excluir');
    Route::post('/{id}/unidades/{uid}/planta', [$c, 'planta'])->whereNumber(['id', 'uid'])->middleware('throttle:30,1')->name('emp.unidades.planta');
    Route::post('/{id}/projetos/{pid}/versoes', [$c, 'versaoProjeto'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('emp.projetos.versao');
    Route::post('/{id}/licencas/{lid}/documentos', [$c, 'documentoLicenca'])->whereNumber(['id', 'lid'])->middleware('throttle:30,1')->name('emp.licencas.documento');
    Route::post('/{id}/bloqueadores', [$c, 'bloqueadores'])->whereNumber('id')->middleware('throttle:20,1')->name('emp.bloqueadores');
    Route::post('/{id}/viabilidade', [$c, 'viabilidadeNova'])->whereNumber('id')->middleware('throttle:20,1')->name('emp.viabilidade.nova');
    Route::post('/{id}/viabilidade/{vid}', [$c, 'viabilidadeSalvar'])->whereNumber(['id', 'vid'])->middleware('throttle:60,1')->name('emp.viabilidade.salvar');
    Route::post('/{id}/viabilidade/{vid}/congelar', [$c, 'viabilidadeCongelar'])->whereNumber(['id', 'vid'])->middleware('throttle:20,1')->name('emp.viabilidade.congelar');
    Route::post('/{id}/viabilidade-compra/retificar', [$c, 'viabilidadeCompraRetificar'])->whereNumber('id')->middleware('throttle:20,1')->name('emp.viabilidade.compra.retificar');
    Route::post('/{id}/viabilidade/{vid}/reabrir', [$c, 'viabilidadeReabrir'])->whereNumber(['id', 'vid'])->middleware('throttle:20,1')->name('emp.viabilidade.reabrir');
    Route::post('/{id}/aprovacao', [$c, 'aprovacaoSolicitar'])->whereNumber('id')->middleware('throttle:20,1')->name('emp.aprovacao.solicitar');
    Route::post('/{id}/aprovacao/decidir', [$c, 'aprovacaoDecidir'])->whereNumber('id')->middleware('throttle:20,1')->name('emp.aprovacao.decidir');
    Route::post('/{id}/aprovacao/condicao/{cid}', [$c, 'condicao'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('emp.condicao');
    Route::post('/{id}/liberar', [$c, 'liberar'])->whereNumber('id')->middleware('throttle:10,1')->name('emp.liberar');
});

/********************************** projetos, compatibilizacao e licencas ***************************************************************/
Route::group(['middleware' => ['auth'], 'prefix' => 'projetos-licencas'], function () {
    $c = \App\Http\Controllers\Projetos\ProjetosController::class;
    Route::get('/', [$c, 'index'])->name('prj.index');
    Route::get('/permissoes', [$c, 'permissoes'])->name('prj.permissoes');
    Route::get('/permissoes/dados', [$c, 'permissoesDados'])->middleware('throttle:60,1')->name('prj.permissoes.dados');
    Route::post('/permissoes', [$c, 'permissoesSalvar'])->middleware('throttle:30,1')->name('prj.permissoes.salvar');
    Route::get('/{id}/dados', [$c, 'dados'])->whereNumber('id')->middleware('throttle:120,1')->name('prj.dados');
    Route::get('/{id}/arquivo/{tipo}/{aid}', [$c, 'arquivo'])->whereNumber(['id', 'aid'])->where('tipo', 'versao|evidencia|art|licenca')->name('prj.arquivo');
    Route::post('/{id}/itens/{ent}', [$c, 'itemSalvar'])->whereNumber('id')->where('ent', '[a-z]+')->middleware('throttle:120,1')->name('prj.item');
    Route::delete('/{id}/itens/{ent}/{iid}', [$c, 'itemExcluir'])->whereNumber(['id', 'iid'])->where('ent', '[a-z]+')->middleware('throttle:30,1')->name('prj.item.excluir');
    Route::post('/{id}/projetos/reordenar', [$c, 'reordenar'])->whereNumber('id')->middleware('throttle:60,1')->name('prj.reordenar');
    Route::post('/{id}/projetos/{pid}/dependencias', [$c, 'dependencias'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('prj.dependencias');
    Route::post('/{id}/projetos/{pid}/reprogramar', [$c, 'reprogramar'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('prj.reprogramar');
    Route::post('/{id}/projetos/{pid}/versoes', [$c, 'versaoNova'])->whereNumber(['id', 'pid'])->middleware('throttle:20,1')->name('prj.versao.nova');
    Route::post('/{id}/versoes/{vid}/decidir', [$c, 'versaoDecidir'])->whereNumber(['id', 'vid'])->middleware('throttle:30,1')->name('prj.versao.decidir');
    Route::post('/{id}/ciencias/{cid}/ciente', [$c, 'ciente'])->whereNumber(['id', 'cid'])->middleware('throttle:60,1')->name('prj.ciente');
    Route::post('/{id}/arquivos/{aid}/memorial', [$c, 'memorial'])->whereNumber(['id', 'aid'])->middleware('throttle:30,1')->name('prj.memorial');
    Route::post('/{id}/compat/{cid}/mover', [$c, 'compatMover'])->whereNumber(['id', 'cid'])->middleware('throttle:90,1')->name('prj.compat.mover');
    Route::post('/{id}/compat/{cid}/evidencia', [$c, 'compatEvidencia'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('prj.compat.evidencia');
    Route::post('/{id}/propostas/{pid}/escolher', [$c, 'propostaEscolher'])->whereNumber(['id', 'pid'])->middleware('throttle:20,1')->name('prj.proposta.escolher');
    Route::post('/{id}/contratos/{cid}/acao', [$c, 'contratoAcao'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('prj.contrato.acao');
    Route::post('/{id}/aditivos/{aid}/decidir', [$c, 'aditivoDecidir'])->whereNumber(['id', 'aid'])->middleware('throttle:30,1')->name('prj.aditivo.decidir');
    Route::post('/{id}/etapas/{eid}/acao', [$c, 'etapaAcao'])->whereNumber(['id', 'eid'])->middleware('throttle:30,1')->name('prj.etapa.acao');
    Route::post('/{id}/exigencias/{xid}/responder', [$c, 'exigenciaResponder'])->whereNumber(['id', 'xid'])->middleware('throttle:30,1')->name('prj.exigencia.responder');
    Route::post('/{id}/licencas/aplicar-modelos', [$c, 'licencasAplicar'])->whereNumber('id')->middleware('throttle:10,1')->name('prj.licencas.aplicar');
    Route::get('/{id}/fornecedores', [$c, 'fornecedores'])->whereNumber('id')->middleware('throttle:120,1')->name('prj.fornecedores');
    Route::post('/{id}/licencas/{lid}/documentos', [$c, 'licencaDocumento'])->whereNumber(['id', 'lid'])->middleware('throttle:30,1')->name('prj.licenca.documento');
    Route::post('/{id}/art/{aid}/arquivo', [$c, 'artArquivo'])->whereNumber(['id', 'aid'])->middleware('throttle:30,1')->name('prj.art.arquivo');
    Route::post('/{id}/pacotes', [$c, 'pacoteGerar'])->whereNumber('id')->middleware('throttle:10,1')->name('prj.pacote.gerar');
    Route::post('/{id}/pacotes/{pid}/reabrir', [$c, 'pacoteReabrir'])->whereNumber(['id', 'pid'])->middleware('throttle:10,1')->name('prj.pacote.reabrir');
    Route::post('/{id}/pacotes/{pid}/liberar', [$c, 'pacoteLiberar'])->whereNumber(['id', 'pid'])->middleware('throttle:10,1')->name('prj.pacote.liberar');
});

/********************************** orcamento executivo e planejamento ***************************************************************/
Route::group(['middleware' => ['auth'], 'prefix' => 'orcamento'], function () {
    $c = \App\Http\Controllers\Orcamento\OrcamentoController::class;
    Route::get('/', [$c, 'index'])->name('orc.index');
    Route::get('/permissoes', [$c, 'permissoes'])->name('orc.permissoes');
    Route::get('/permissoes/dados', [$c, 'permissoesDados'])->middleware('throttle:60,1')->name('orc.permissoes.dados');
    Route::post('/permissoes', [$c, 'permissoesSalvar'])->middleware('throttle:30,1')->name('orc.permissoes.salvar');
    Route::get('/{id}/dados', [$c, 'dados'])->whereNumber('id')->middleware('throttle:120,1')->name('orc.dados');
    Route::get('/{id}/comparar', [$c, 'comparar'])->whereNumber('id')->middleware('throttle:60,1')->name('orc.comparar');
    Route::post('/{id}/orcamentos', [$c, 'criar'])->whereNumber('id')->middleware('throttle:10,1')->name('orc.criar');
    Route::post('/{id}/orcamentos/{oid}/revisao', [$c, 'revisar'])->whereNumber(['id', 'oid'])->middleware('throttle:10,1')->name('orc.revisar');
    Route::post('/{id}/orcamentos/{oid}/parametros', [$c, 'parametros'])->whereNumber(['id', 'oid'])->middleware('throttle:30,1')->name('orc.parametros');
    Route::post('/{id}/orcamentos/{oid}/submeter', [$c, 'submeter'])->whereNumber(['id', 'oid'])->middleware('throttle:10,1')->name('orc.submeter');
    Route::post('/{id}/orcamentos/{oid}/decidir', [$c, 'decidir'])->whereNumber(['id', 'oid'])->middleware('throttle:10,1')->name('orc.decidir');
    Route::post('/{id}/orcamentos/{oid}/eap', [$c, 'noSalvar'])->whereNumber(['id', 'oid'])->middleware('throttle:120,1')->name('orc.eap');
    Route::delete('/{id}/orcamentos/{oid}/eap/{nid}', [$c, 'noExcluir'])->whereNumber(['id', 'oid', 'nid'])->middleware('throttle:60,1')->name('orc.eap.excluir');
    Route::post('/{id}/orcamentos/{oid}/eap-limpar', [$c, 'noLimpar'])->whereNumber(['id', 'oid'])->middleware('throttle:10,1')->name('orc.eap.limpar');
    Route::post('/{id}/orcamentos/{oid}/eap/{nid}/mover', [$c, 'noMover'])->whereNumber(['id', 'oid', 'nid'])->middleware('throttle:60,1')->name('orc.eap.mover');
    Route::post('/{id}/orcamentos/{oid}/eap/{nid}/ordenar', [$c, 'noOrdenar'])->whereNumber(['id', 'oid', 'nid'])->middleware('throttle:120,1')->name('orc.eap.ordenar');
    Route::post('/{id}/orcamentos/{oid}/eap/{nid}/inativar', [$c, 'noInativar'])->whereNumber(['id', 'oid', 'nid'])->middleware('throttle:60,1')->name('orc.eap.inativar');
    Route::post('/{id}/orcamentos/{oid}/modelos/previa', [$c, 'modeloPrevia'])->whereNumber(['id', 'oid'])->middleware('throttle:60,1')->name('orc.modelo.previa');
    Route::post('/{id}/orcamentos/{oid}/modelos/aplicar', [$c, 'modeloAplicar'])->whereNumber(['id', 'oid'])->middleware('throttle:10,1')->name('orc.modelo.aplicar');
    Route::post('/{id}/orcamentos/{oid}/modelos/lotes/{lid}/desfazer', [$c, 'modeloDesfazer'])->whereNumber(['id', 'oid', 'lid'])->middleware('throttle:10,1')->name('orc.modelo.desfazer');
    Route::post('/{id}/orcamentos/{oid}/quantitativos/lote', [$c, 'quantLote'])->whereNumber(['id', 'oid'])->middleware('throttle:30,1')->name('orc.quant.lote');
    Route::post('/{id}/orcamentos/{oid}/quantitativos/regra', [$c, 'regraAplicar'])->whereNumber(['id', 'oid'])->middleware('throttle:60,1')->name('orc.quant.regra');
    Route::post('/{id}/quantitativos/regra-previa', [$c, 'regraPrevia'])->whereNumber('id')->middleware('throttle:120,1')->name('orc.quant.regra.previa');
    Route::post('/{id}/orcamentos/{oid}/quantitativos/importar-previa', [$c, 'importarPrevia'])->whereNumber(['id', 'oid'])->middleware('throttle:10,1')->name('orc.quant.importar.previa');
    Route::post('/{id}/orcamentos/{oid}/quantitativos/importar', [$c, 'importarAplicar'])->whereNumber(['id', 'oid'])->middleware('throttle:10,1')->name('orc.quant.importar');
    Route::post('/{id}/orcamentos/{oid}/locais', [$c, 'localSalvar'])->whereNumber(['id', 'oid'])->middleware('throttle:120,1')->name('orc.local');
    Route::delete('/{id}/orcamentos/{oid}/locais/{lid}', [$c, 'localExcluir'])->whereNumber(['id', 'oid', 'lid'])->middleware('throttle:60,1')->name('orc.local.excluir');
    Route::post('/{id}/orcamentos/{oid}/sinapi-sugestao', [$c, 'sinapiSugerir'])->whereNumber(['id', 'oid'])->middleware('throttle:60,1')->name('orc.sinapi.sugerir');
    Route::post('/{id}/sinapi-familias', [$c, 'familiaSalvar'])->whereNumber('id')->middleware('throttle:60,1')->name('orc.familia');
    Route::delete('/{id}/sinapi-familias/{fid}', [$c, 'familiaExcluir'])->whereNumber(['id', 'fid'])->middleware('throttle:30,1')->name('orc.familia.excluir');
    Route::get('/{id}/orcamentos/{oid}/exportar/excel', [$c, 'exportarExcel'])->whereNumber(['id', 'oid'])->middleware('throttle:10,1')->name('orc.exportar.excel');
    Route::get('/{id}/orcamentos/{oid}/exportar/pdf', [$c, 'exportarPdf'])->whereNumber(['id', 'oid'])->middleware('throttle:10,1')->name('orc.exportar.pdf');
    Route::post('/{id}/orcamentos/{oid}/eap-estrutura', [$c, 'estruturaGerar'])->whereNumber(['id', 'oid'])->middleware('throttle:10,1')->name('orc.eap.estrutura');
    Route::post('/{id}/orcamentos/{oid}/quantitativos', [$c, 'quantSalvar'])->whereNumber(['id', 'oid'])->middleware('throttle:120,1')->name('orc.quant');
    Route::delete('/{id}/orcamentos/{oid}/quantitativos/{qid}', [$c, 'quantExcluir'])->whereNumber(['id', 'oid', 'qid'])->middleware('throttle:60,1')->name('orc.quant.excluir');
    Route::post('/{id}/orcamentos/{oid}/itens', [$c, 'itemSalvar'])->whereNumber(['id', 'oid'])->middleware('throttle:120,1')->name('orc.item');
    Route::post('/{id}/orcamentos/{oid}/recalcular', [$c, 'recalcular'])->whereNumber(['id', 'oid'])->middleware('throttle:20,1')->name('orc.recalcular');
    Route::get('/{id}/orcamentos/{oid}/analitico/{eid}', [$c, 'analitico'])->whereNumber(['id', 'oid', 'eid'])->middleware('throttle:120,1')->name('orc.analitico');
    Route::post('/{id}/orcamentos/{oid}/cronograma-fisico', [$c, 'fisicoSalvar'])->whereNumber(['id', 'oid'])->middleware('throttle:120,1')->name('orc.fisico');
    Route::delete('/{id}/orcamentos/{oid}/cronograma-fisico/{fid}', [$c, 'fisicoExcluir'])->whereNumber(['id', 'oid', 'fid'])->middleware('throttle:60,1')->name('orc.fisico.excluir');
    Route::post('/{id}/orcamentos/{oid}/cronograma', [$c, 'cronAcao'])->whereNumber(['id', 'oid'])->middleware('throttle:30,1')->name('orc.cronograma');
    Route::post('/{id}/orcamentos/{oid}/compras/{cid}/ajuste', [$c, 'compraAjustar'])->whereNumber(['id', 'oid', 'cid'])->middleware('throttle:60,1')->name('orc.compra.ajuste');
    Route::post('/{id}/sinapi/importar', [$c, 'sinapiImportar'])->whereNumber('id')->middleware('throttle:10,1')->name('orc.sinapi.importar');
    Route::get('/{id}/sinapi/buscar', [$c, 'sinapiBuscar'])->whereNumber('id')->middleware('throttle:120,1')->name('orc.sinapi.buscar');
    Route::get('/{id}/produtos/buscar', [$c, 'produtosBuscar'])->whereNumber('id')->middleware('throttle:120,1')->name('orc.produtos.buscar');
    Route::post('/{id}/vinculos', [$c, 'vinculoSalvar'])->whereNumber('id')->middleware('throttle:60,1')->name('orc.vinculo');
    Route::delete('/{id}/vinculos/{vid}', [$c, 'vinculoExcluir'])->whereNumber(['id', 'vid'])->middleware('throttle:30,1')->name('orc.vinculo.excluir');
    Route::post('/{id}/composicoes', [$c, 'compSalvar'])->whereNumber('id')->middleware('throttle:60,1')->name('orc.comp');
    Route::post('/{id}/composicoes/copiar-sinapi', [$c, 'compCopiar'])->whereNumber('id')->middleware('throttle:20,1')->name('orc.comp.copiar');
    Route::post('/{id}/composicoes/{cid}/itens', [$c, 'compItemSalvar'])->whereNumber(['id', 'cid'])->middleware('throttle:120,1')->name('orc.comp.item');
    Route::delete('/{id}/composicoes/{cid}/itens/{iid}', [$c, 'compItemExcluir'])->whereNumber(['id', 'cid', 'iid'])->middleware('throttle:60,1')->name('orc.comp.item.excluir');
    Route::post('/{id}/composicoes/{cid}/publicar', [$c, 'compPublicar'])->whereNumber(['id', 'cid'])->middleware('throttle:20,1')->name('orc.comp.publicar');
    Route::post('/{id}/composicoes/{cid}/versao', [$c, 'compVersao'])->whereNumber(['id', 'cid'])->middleware('throttle:20,1')->name('orc.comp.versao');
    Route::delete('/{id}/composicoes/{cid}', [$c, 'compExcluir'])->whereNumber(['id', 'cid'])->middleware('throttle:20,1')->name('orc.comp.excluir');
});

/********************************** automacao mensal do SINAPI (Orcamento Executivo) ***************************************************************/
Route::group(['middleware' => ['auth'], 'prefix' => 'orcamento/sinapi'], function () {
    $c = \App\Http\Controllers\Orcamento\SinapiAutomacaoController::class;
    Route::get('/', [$c, 'index'])->name('orc.sinapi.index');
    Route::get('/dados', [$c, 'dados'])->middleware('throttle:120,1')->name('orc.sinapi.dados');
    Route::get('/itens', [$c, 'itens'])->middleware('throttle:120,1')->name('orc.sinapi.itens');
    Route::get('/{pid}/detalhe', [$c, 'detalhe'])->whereNumber('pid')->middleware('throttle:120,1')->name('orc.sinapi.detalhe');
    Route::get('/{pid}/diferencas', [$c, 'diferencas'])->whereNumber('pid')->middleware('throttle:120,1')->name('orc.sinapi.diferencas');
    Route::post('/verificar', [$c, 'verificar'])->middleware('throttle:60,1')->name('orc.sinapi.verificar');
    Route::post('/manual', [$c, 'importarManual'])->middleware('throttle:60,1')->name('orc.sinapi.manual');
    Route::post('/link', [$c, 'importarLink'])->middleware('throttle:60,1')->name('orc.sinapi.link');
    Route::post('/{pid}/aprovar', [$c, 'aprovar'])->whereNumber('pid')->middleware('throttle:10,1')->name('orc.sinapi.aprovar');
    Route::post('/{pid}/cancelar', [$c, 'cancelar'])->whereNumber('pid')->middleware('throttle:10,1')->name('orc.sinapi.cancelar');
    Route::post('/{pid}/excluir', [$c, 'excluir'])->whereNumber('pid')->middleware('throttle:30,1')->name('orc.sinapi.excluir');
    Route::post('/{pid}/reprocessar', [$c, 'reprocessar'])->whereNumber('pid')->middleware('throttle:10,1')->name('orc.sinapi.reprocessar');
    Route::post('/config', [$c, 'configurar'])->middleware('throttle:20,1')->name('orc.sinapi.config');
});

/********************************** comercial e vendas ***************************************************************/
Route::group(['middleware' => ['auth'], 'prefix' => 'comercial'], function () {
    $c = \App\Http\Controllers\Comercial\ComercialController::class;
    Route::get('/', [$c, 'index'])->name('com.index');
    Route::get('/legado/dados', [$c, 'legadoDados'])->middleware('throttle:60,1')->name('com.legado.dados');
    Route::get('/legado/simular', [$c, 'legadoSimular'])->middleware('throttle:20,1')->name('com.legado.simular');
    Route::get('/legado/conferir', [$c, 'legadoConferir'])->middleware('throttle:10,1')->name('com.legado.conferir');
    Route::get('/legado/empreendimentos/{lid}/unidades', [$c, 'legadoUnidades'])->whereNumber('lid')->middleware('throttle:60,1')->name('com.legado.unidades');
    Route::get('/legado/unidades/{uid}', [$c, 'legadoUnidade'])->whereNumber('uid')->middleware('throttle:60,1')->name('com.legado.unidade');
    Route::post('/legado/importar', [$c, 'legadoImportar'])->middleware('throttle:6,1')->name('com.legado.importar');
    Route::post('/legado/titulos', [$c, 'legadoTitulos'])->middleware('throttle:6,1')->name('com.legado.titulos');
    Route::get('/{id}/legado/contratos', [$c, 'legadoContratosAnalisar'])->whereNumber('id')->middleware('throttle:20,1')->name('com.legado.contratos');
    Route::get('/{id}/legado/contratos/conferir', [$c, 'legadoContratosConferir'])->whereNumber('id')->middleware('throttle:10,1')->name('com.legado.contratos.conferir');
    Route::post('/{id}/legado/contratos/gerar', [$c, 'legadoContratosGerar'])->whereNumber('id')->middleware('throttle:6,1')->name('com.legado.contratos.gerar');
    Route::post('/{id}/legado/contratos/{cid}/desfazer', [$c, 'legadoContratoDesfazer'])->whereNumber(['id', 'cid'])->middleware('throttle:20,1')->name('com.legado.contratos.desfazer');
    Route::get('/permissoes', [$c, 'permissoes'])->name('com.permissoes');
    Route::get('/permissoes/dados', [$c, 'permissoesDados'])->middleware('throttle:60,1')->name('com.permissoes.dados');
    Route::post('/permissoes', [$c, 'permissoesSalvar'])->middleware('throttle:30,1')->name('com.permissoes.salvar');
    Route::get('/{id}/dados', [$c, 'dados'])->whereNumber('id')->middleware('throttle:120,1')->name('com.dados');
    Route::get('/{id}/unidades/{uid}', [$c, 'unidade'])->whereNumber(['id', 'uid'])->middleware('throttle:120,1')->name('com.unidade');
    Route::post('/{id}/unidades/{uid}/situacao', [$c, 'unidadeSituacao'])->whereNumber(['id', 'uid'])->middleware('throttle:60,1')->name('com.unidade.situacao');
    Route::post('/{id}/unidades/{uid}/dados', [$c, 'unidadeDados'])->whereNumber(['id', 'uid'])->middleware('throttle:60,1')->name('com.unidade.dados');
    Route::post('/{id}/complementos', [$c, 'complementoSalvar'])->whereNumber('id')->middleware('throttle:60,1')->name('com.complemento');
    Route::delete('/{id}/complementos/{cid}', [$c, 'complementoExcluir'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('com.complemento.excluir');
    Route::post('/{id}/tabelas', [$c, 'tabelaCriar'])->whereNumber('id')->middleware('throttle:10,1')->name('com.tabela.criar');
    Route::post('/{id}/tabelas/{tid}/versao', [$c, 'tabelaVersao'])->whereNumber(['id', 'tid'])->middleware('throttle:10,1')->name('com.tabela.versao');
    Route::post('/{id}/tabelas/{tid}/parametros', [$c, 'tabelaParametros'])->whereNumber(['id', 'tid'])->middleware('throttle:30,1')->name('com.tabela.parametros');
    Route::post('/{id}/tabelas/{tid}/recalcular', [$c, 'tabelaRecalcular'])->whereNumber(['id', 'tid'])->middleware('throttle:20,1')->name('com.tabela.recalcular');
    Route::post('/{id}/tabelas/{tid}/regras', [$c, 'regraSalvar'])->whereNumber(['id', 'tid'])->middleware('throttle:60,1')->name('com.regra');
    Route::delete('/{id}/tabelas/{tid}/regras/{rid}', [$c, 'regraExcluir'])->whereNumber(['id', 'tid', 'rid'])->middleware('throttle:30,1')->name('com.regra.excluir');
    Route::post('/{id}/tabelas/{tid}/unidades/{uid}/preco', [$c, 'precoManual'])->whereNumber(['id', 'tid', 'uid'])->middleware('throttle:60,1')->name('com.preco');
    Route::post('/{id}/tabelas/{tid}/acao', [$c, 'tabelaAcao'])->whereNumber(['id', 'tid'])->middleware('throttle:30,1')->name('com.tabela.acao');
    Route::get('/{id}/leads/duplicidade', [$c, 'leadDuplicidade'])->whereNumber('id')->middleware('throttle:120,1')->name('com.lead.duplicidade');
    Route::post('/{id}/leads', [$c, 'leadSalvar'])->whereNumber('id')->middleware('throttle:60,1')->name('com.lead');
    Route::post('/{id}/leads/{lid}/oportunidade', [$c, 'oportunidadeCriar'])->whereNumber(['id', 'lid'])->middleware('throttle:60,1')->name('com.oportunidade.criar');
    Route::post('/{id}/oportunidades/{oid}', [$c, 'oportunidadeSalvar'])->whereNumber(['id', 'oid'])->middleware('throttle:60,1')->name('com.oportunidade');
    Route::post('/{id}/oportunidades/{oid}/etapa', [$c, 'oportunidadeEtapa'])->whereNumber(['id', 'oid'])->middleware('throttle:120,1')->name('com.oportunidade.etapa');
    Route::post('/{id}/oportunidades/{oid}/contatos', [$c, 'contatoSalvar'])->whereNumber(['id', 'oid'])->middleware('throttle:60,1')->name('com.contato');
    Route::post('/{id}/contatos/{cid}/concluir', [$c, 'tarefaConcluir'])->whereNumber(['id', 'cid'])->middleware('throttle:60,1')->name('com.contato.concluir');
    Route::post('/{id}/simular', [$c, 'simular'])->whereNumber('id')->middleware('throttle:120,1')->name('com.simular');
    Route::post('/{id}/propostas', [$c, 'propostaSalvar'])->whereNumber('id')->middleware('throttle:30,1')->name('com.proposta');
    Route::post('/{id}/propostas/{pid}/acao', [$c, 'propostaAcao'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('com.proposta.acao');
    Route::get('/{id}/propostas/{pid}/documento', [$c, 'propostaDocumento'])->whereNumber(['id', 'pid'])->middleware('throttle:60,1')->name('com.proposta.documento');
    Route::get('/{id}/proposta-modelo', [$c, 'propostaModelo'])->whereNumber('id')->middleware('throttle:60,1')->name('com.proposta.modelo');
    Route::post('/{id}/proposta-modelo', [$c, 'propostaModeloSalvar'])->whereNumber('id')->middleware('throttle:20,1')->name('com.proposta.modelo.salvar');
    Route::post('/{id}/proposta-modelo/restaurar', [$c, 'propostaModeloRestaurar'])->whereNumber('id')->middleware('throttle:20,1')->name('com.proposta.modelo.restaurar');
    Route::post('/{id}/proposta-modelo/previa', [$c, 'propostaModeloPrevia'])->whereNumber('id')->middleware('throttle:60,1')->name('com.proposta.modelo.previa');
    Route::post('/{id}/aprovacoes/{aid}/decidir', [$c, 'propostaDecidir'])->whereNumber(['id', 'aid'])->middleware('throttle:30,1')->name('com.aprovacao.decidir');
    Route::post('/{id}/alcadas', [$c, 'alcadaSalvar'])->whereNumber('id')->middleware('throttle:30,1')->name('com.alcada');
    Route::delete('/{id}/alcadas/{aid}', [$c, 'alcadaExcluir'])->whereNumber(['id', 'aid'])->middleware('throttle:30,1')->name('com.alcada.excluir');
    Route::post('/{id}/reservas', [$c, 'reservaCriar'])->whereNumber('id')->middleware('throttle:30,1')->name('com.reserva');
    Route::post('/{id}/reservas/{rid}/acao', [$c, 'reservaAcao'])->whereNumber(['id', 'rid'])->middleware('throttle:60,1')->name('com.reserva.acao');
    Route::post('/{id}/reservas/{rid}/documentos', [$c, 'reservaDocumento'])->whereNumber(['id', 'rid'])->middleware('throttle:30,1')->name('com.reserva.documento');
    Route::get('/{id}/reservas/documentos/{did}', [$c, 'reservaArquivo'])->whereNumber(['id', 'did'])->middleware('throttle:60,1')->name('com.reserva.arquivo');
    Route::post('/{id}/contratos', [$c, 'contratoCriar'])->whereNumber('id')->middleware('throttle:30,1')->name('com.contrato');
    Route::post('/{id}/contratos/{cid}/acao', [$c, 'contratoAcao'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('com.contrato.acao');
    Route::get('/{id}/contratos/{cid}/minuta/{v}', [$c, 'contratoMinuta'])->whereNumber(['id', 'cid', 'v'])->middleware('throttle:60,1')->name('com.contrato.minuta');
    Route::get('/{id}/indice-valor', [$c, 'indiceConsulta'])->whereNumber('id')->middleware('throttle:120,1')->name('com.indice.consulta');
    Route::get('/{id}/contratos/{cid}/minuta-texto', [$c, 'contratoMinutaTexto'])->whereNumber(['id', 'cid'])->middleware('throttle:60,1')->name('com.contrato.minuta.texto');
    Route::get('/{id}/contrato-modelo', [$c, 'contratoModelo'])->whereNumber('id')->middleware('throttle:60,1')->name('com.contrato.modelo');
    Route::post('/{id}/contrato-modelo', [$c, 'contratoModeloSalvar'])->whereNumber('id')->middleware('throttle:20,1')->name('com.contrato.modelo.salvar');
    Route::post('/{id}/contrato-modelo/restaurar', [$c, 'contratoModeloRestaurar'])->whereNumber('id')->middleware('throttle:20,1')->name('com.contrato.modelo.restaurar');
    Route::post('/{id}/contrato-modelo/previa', [$c, 'contratoModeloPrevia'])->whereNumber('id')->middleware('throttle:60,1')->name('com.contrato.modelo.previa');
    Route::post('/{id}/contrato-modelo/previa-pdf', [$c, 'contratoModeloPreviaPdf'])->whereNumber('id')->middleware('throttle:30,1')->name('com.contrato.modelo.previa.pdf');
    Route::post('/{id}/contratos/{cid}/minuta-previa', [$c, 'contratoMinutaPreviaPdf'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('com.contrato.minuta.previa');
    Route::post('/{id}/contrato-modelo/importar', [$c, 'contratoModeloImportar'])->whereNumber('id')->middleware('throttle:10,1')->name('com.contrato.modelo.importar');
    Route::post('/{id}/contratos/{cid}/assinaturas-todas', [$c, 'assinaturaTodas'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('com.assinatura.todas');
    Route::post('/{id}/assinaturas/{aid}', [$c, 'assinaturaRegistrar'])->whereNumber(['id', 'aid'])->middleware('throttle:30,1')->name('com.assinatura');
    Route::get('/{id}/assinaturas/{aid}/arquivo', [$c, 'assinaturaArquivo'])->whereNumber(['id', 'aid'])->middleware('throttle:60,1')->name('com.assinatura.arquivo');
    Route::post('/{id}/indices', [$c, 'indiceSalvar'])->whereNumber('id')->middleware('throttle:30,1')->name('com.indice');
    Route::post('/{id}/indices/{iid}/valores', [$c, 'indiceValor'])->whereNumber(['id', 'iid'])->middleware('throttle:60,1')->name('com.indice.valor');
    Route::post('/{id}/indices/{iid}/importar', [$c, 'indiceImportar'])->whereNumber(['id', 'iid'])->middleware('throttle:10,1')->name('com.indice.importar');
    Route::post('/{id}/contratos/{cid}/reajuste/regra', [$c, 'reajusteRegra'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('com.reajuste.regra');
    Route::post('/{id}/contratos/{cid}/reajuste/validar', [$c, 'reajusteValidar'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('com.reajuste.validar');
    Route::post('/{id}/contratos/{cid}/entrega-chaves', [$c, 'entregaChaves'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('com.entrega.chaves');
    Route::post('/{id}/contratos/{cid}/reajuste/evento', [$c, 'reajusteEvento'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('com.reajuste.evento');
    Route::post('/{id}/contratos/{cid}/reajuste/calcular', [$c, 'reajusteCalcular'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('com.reajuste.calcular');
    Route::get('/{id}/reajuste/memoria/{mid}', [$c, 'reajusteMemoria'])->whereNumber(['id', 'mid'])->middleware('throttle:60,1')->name('com.reajuste.memoria');
    Route::post('/{id}/permutas', [$c, 'permutaCriar'])->whereNumber('id')->middleware('throttle:30,1')->name('com.permuta');
    Route::post('/{id}/permutas/{pid}', [$c, 'permutaSalvar'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('com.permuta.salvar');
    Route::post('/{id}/permutas/{pid}/acao', [$c, 'permutaAcao'])->whereNumber(['id', 'pid'])->middleware('throttle:60,1')->name('com.permuta.acao');
    Route::post('/{id}/permutas/{pid}/documentos', [$c, 'permutaDocumento'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('com.permuta.documento');
    Route::get('/{id}/permutas/documentos/{did}', [$c, 'permutaArquivo'])->whereNumber(['id', 'did'])->middleware('throttle:60,1')->name('com.permuta.arquivo');
    Route::post('/{id}/renegociacoes', [$c, 'renegCriar'])->whereNumber('id')->middleware('throttle:30,1')->name('com.reneg');
    Route::post('/{id}/renegociacoes/{rid}', [$c, 'renegSalvar'])->whereNumber(['id', 'rid'])->middleware('throttle:30,1')->name('com.reneg.salvar');
    Route::post('/{id}/renegociacoes/{rid}/acao', [$c, 'renegAcao'])->whereNumber(['id', 'rid'])->middleware('throttle:30,1')->name('com.reneg.acao');
    Route::post('/{id}/renegociacoes/{rid}/documentos', [$c, 'renegDocumento'])->whereNumber(['id', 'rid'])->middleware('throttle:30,1')->name('com.reneg.documento');
    Route::get('/{id}/renegociacoes/documentos/{did}', [$c, 'renegArquivo'])->whereNumber(['id', 'did'])->middleware('throttle:60,1')->name('com.reneg.arquivo');
    Route::post('/{id}/comissoes/{cid}/beneficiarios', [$c, 'comissaoBeneficiarios'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('com.comissao.benef');
    Route::post('/{id}/comissoes/{cid}/recalcular', [$c, 'comissaoRecalcular'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('com.comissao.recalcular');
    Route::post('/{id}/comissoes/{cid}/pagamentos', [$c, 'comissaoPagamento'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('com.comissao.pagamento');
    Route::post('/{id}/comissoes/pagamentos/{pid}/acao', [$c, 'comissaoPagamentoAcao'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('com.comissao.pagamento.acao');
    Route::post('/{id}/carteira/sincronizar', [$c, 'carteiraSincronizar'])->whereNumber('id')->middleware('throttle:10,1')->name('com.carteira.sincronizar');
    Route::get('/{id}/relatorios/{tipo}', [$c, 'relatorio'])->whereNumber('id')->where('tipo', '[A-Z_]+')->middleware('throttle:30,1')->name('com.relatorio');
    Route::get('/{id}/relatorios/{tipo}/csv', [$c, 'relatorioCsv'])->whereNumber('id')->where('tipo', '[A-Z_]+')->middleware('throttle:10,1')->name('com.relatorio.csv');
    Route::get('/{id}/auditoria', [$c, 'auditoriaConsultar'])->whereNumber('id')->middleware('throttle:30,1')->name('com.auditoria');
    Route::post('/{id}/auditoria/conferir', [$c, 'auditoriaConferir'])->whereNumber('id')->middleware('throttle:6,1')->name('com.auditoria.conferir');
});
/********************************** suprimentos e contratos *********************************************************/
// Autorização de pagamento pelo link enviado ao diretor: abre SEM login. O acesso vem do segredo do link (só o SHA-256 fica gravado), com prazo.
Route::get('/autorizar/{token}', [\App\Http\Controllers\Suprimentos\SupAutorizacaoController::class, 'publico'])->where('token', '[A-Za-z0-9_.-]+')->middleware('throttle:60,1')->name('autorizar.link');
Route::post('/autorizar/{token}/decidir-lote', [\App\Http\Controllers\Suprimentos\SupAutorizacaoController::class, 'publicoDecidirLote'])->where('token', '[A-Za-z0-9_.-]+')->middleware('throttle:10,1')->name('autorizar.lote');
Route::post('/autorizar/{token}/{aid}/decidir', [\App\Http\Controllers\Suprimentos\SupAutorizacaoController::class, 'publicoDecidir'])->where('token', '[A-Za-z0-9_.-]+')->whereNumber('aid')->middleware('throttle:20,1')->name('autorizar.decidir');
Route::get('/autorizar/{token}/{aid}/danfe', [\App\Http\Controllers\Suprimentos\SupAutorizacaoController::class, 'publicoDanfe'])->where('token', '[A-Za-z0-9_.-]+')->whereNumber('aid')->middleware('throttle:30,1')->name('autorizar.danfe');
// Cupom fiscal pelo celular (funcionário da obra): abre SEM login; o acesso vem do segredo do link (só o SHA-256 fica gravado), com prazo.
Route::get('/cupom/{token}', [\App\Http\Controllers\Suprimentos\SupCupomController::class, 'publico'])->where('token', '[A-Za-z0-9_.-]+')->middleware('throttle:60,1')->name('cupom.link');
Route::post('/cupom/{token}/chave', [\App\Http\Controllers\Suprimentos\SupCupomController::class, 'publicoChave'])->where('token', '[A-Za-z0-9_.-]+')->middleware('throttle:60,1')->name('cupom.chave');
Route::post('/cupom/{token}/cnpj', [\App\Http\Controllers\Suprimentos\SupCupomController::class, 'publicoCnpj'])->where('token', '[A-Za-z0-9_.-]+')->middleware('throttle:30,1')->name('cupom.cnpj');
Route::post('/cupom/{token}/enviar', [\App\Http\Controllers\Suprimentos\SupCupomController::class, 'publicoEnviar'])->where('token', '[A-Za-z0-9_.-]+')->middleware('throttle:15,1')->name('cupom.enviar');

Route::group(['middleware' => ['auth'], 'prefix' => 'suprimentos'], function () {
    $aut = \App\Http\Controllers\Suprimentos\SupAutorizacaoController::class;
    Route::get('/autorizacoes', [$aut, 'index'])->name('sup.autorizacoes');
    Route::get('/autorizacoes/dados', [$aut, 'dados'])->middleware('throttle:120,1')->name('sup.autorizacoes.dados');
    Route::get('/autorizacoes/{aid}/detalhe', [$aut, 'detalhe'])->whereNumber('aid')->middleware('throttle:120,1')->name('sup.autorizacoes.detalhe');
    Route::post('/autorizacoes/parametro', [$aut, 'parametro'])->middleware('throttle:20,1')->name('sup.autorizacoes.parametro');
    Route::post('/autorizacoes/imprimir-lote', [$aut, 'imprimirLote'])->middleware('throttle:20,1')->name('sup.autorizacoes.imprimir.lote');
    Route::post('/autorizacoes/titulos', [$aut, 'solicitarTitulos'])->middleware('throttle:20,1')->name('sup.autorizacoes.titulos');
    Route::post('/autorizacoes/decidir-lote', [$aut, 'decidirLote'])->middleware('throttle:10,1')->name('sup.autorizacoes.lote');
    Route::post('/autorizacoes/{aid}/decidir', [$aut, 'decidir'])->whereNumber('aid')->middleware('throttle:30,1')->name('sup.autorizacoes.decidir');
    Route::post('/autorizacoes/{aid}/reenviar', [$aut, 'reenviar'])->whereNumber('aid')->middleware('throttle:20,1')->name('sup.autorizacoes.reenviar');
    Route::post('/autorizacoes/{aid}/cancelar', [$aut, 'cancelar'])->whereNumber('aid')->middleware('throttle:30,1')->name('sup.autorizacoes.cancelar');
    Route::get('/{id}/autorizacoes/diretores', [$aut, 'diretores'])->whereNumber('id')->middleware('throttle:60,1')->name('sup.autorizacoes.diretores');
    Route::post('/{id}/autorizacoes/impressa', [$aut, 'imprimirAssinar'])->whereNumber('id')->middleware('throttle:20,1')->name('sup.autorizacoes.impressa');
    Route::post('/autorizacoes/{aid}/assinada', [$aut, 'assinada'])->whereNumber('aid')->middleware('throttle:30,1')->name('sup.autorizacoes.assinada');
    $cup = \App\Http\Controllers\Suprimentos\SupCupomController::class;
    Route::post('/{id}/cupons/link', [$cup, 'gerarLink'])->whereNumber('id')->middleware('throttle:20,1')->name('sup.cupons.link');
    Route::post('/{id}/cupons/link/cancelar', [$cup, 'cancelarLinks'])->whereNumber('id')->middleware('throttle:20,1')->name('sup.cupons.link.cancelar');
    Route::get('/{id}/cupons', [$cup, 'listar'])->whereNumber('id')->middleware('throttle:120,1')->name('sup.cupons');
    Route::get('/{id}/cupons/fornecedores', [$cup, 'fornecedores'])->whereNumber('id')->middleware('throttle:120,1')->name('sup.cupons.fornecedores');
    Route::post('/{id}/cupons/eliminar', [$cup, 'eliminar'])->whereNumber('id')->middleware('throttle:30,1')->name('sup.cupons.eliminar');
    Route::get('/{id}/cupons/{cid}/cadastro', [$cup, 'cadastro'])->whereNumber(['id', 'cid'])->middleware('throttle:60,1')->name('sup.cupons.cadastro');
    Route::post('/{id}/cupons/{cid}/fornecedor', [$cup, 'cadastrarFornecedor'])->whereNumber(['id', 'cid'])->middleware('throttle:20,1')->name('sup.cupons.fornecedor');
    Route::get('/{id}/cupons/{cid}/foto', [$cup, 'foto'])->whereNumber(['id', 'cid'])->middleware('throttle:120,1')->name('sup.cupons.foto');
    Route::post('/{id}/cupons/{cid}/lancar', [$cup, 'lancar'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('sup.cupons.lancar');
    Route::post('/{id}/cupons/{cid}/recusar', [$cup, 'recusar'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('sup.cupons.recusar');
    Route::get('/{id}/autorizacoes/folhas', [$aut, 'folhas'])->whereNumber('id')->middleware('throttle:30,1')->name('sup.autorizacoes.folhas');
    Route::post('/{id}/autorizacoes', [$aut, 'solicitar'])->whereNumber('id')->middleware('throttle:20,1')->name('sup.autorizacoes.solicitar');
    Route::get('/{id}/notas/{nid}/autorizacao', [$aut, 'imprimir'])->whereNumber(['id', 'nid'])->middleware('throttle:60,1')->name('sup.nota.autorizacao');
    $c = \App\Http\Controllers\Suprimentos\SuprimentosController::class;
    Route::get('/', [$c, 'index'])->name('sup.index');
    Route::get('/permissoes', [$c, 'permissoes'])->name('sup.permissoes');
    Route::get('/permissoes/dados', [$c, 'permissoesDados'])->middleware('throttle:60,1')->name('sup.permissoes.dados');
    Route::post('/permissoes', [$c, 'permissoesSalvar'])->middleware('throttle:30,1')->name('sup.permissoes.salvar');
    Route::get('/{id}/dados', [$c, 'dados'])->whereNumber('id')->middleware('throttle:120,1')->name('sup.dados');
    Route::post('/{id}/plano', [$c, 'planoGerar'])->whereNumber('id')->middleware('throttle:10,1')->name('sup.plano.gerar');
    Route::post('/{id}/plano/sem-orcamento', [$c, 'planoSemOrcamento'])->whereNumber('id')->middleware('throttle:10,1')->name('sup.plano.manual');
    Route::post('/{id}/plano/itens', [$c, 'planoItemIncluir'])->whereNumber('id')->middleware('throttle:60,1')->name('sup.plano.item');
    Route::delete('/{id}/plano/itens/{iid}', [$c, 'planoItemExcluir'])->whereNumber(['id', 'iid'])->middleware('throttle:60,1')->name('sup.plano.item.excluir');
    Route::get('/{id}/produtos', [$c, 'produtos'])->whereNumber('id')->middleware('throttle:120,1')->name('sup.produtos');
    Route::post('/{id}/solicitacoes', [$c, 'solicitacaoCriar'])->whereNumber('id')->middleware('throttle:20,1')->name('sup.solicitacao');
    Route::post('/{id}/solicitacoes/{sid}/cancelar', [$c, 'solicitacaoCancelar'])->whereNumber(['id', 'sid'])->middleware('throttle:20,1')->name('sup.solicitacao.cancelar');
    Route::post('/{id}/cotacoes', [$c, 'cotacaoCriar'])->whereNumber('id')->middleware('throttle:20,1')->name('sup.cotacao');
    Route::post('/{id}/cotacoes/{cid}/acao', [$c, 'cotacaoAcao'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('sup.cotacao.acao');
    Route::post('/{id}/cotacoes/{cid}/fornecedores', [$c, 'cotacaoConvidar'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('sup.cotacao.convidar');
    Route::delete('/{id}/cotacoes/{cid}/fornecedores/{fid}', [$c, 'cotacaoRemoverFornecedor'])->whereNumber(['id', 'cid', 'fid'])->middleware('throttle:30,1')->name('sup.cotacao.remover');
    Route::post('/{id}/cotacoes/{cid}/fornecedores/{fid}/proposta', [$c, 'cotacaoProposta'])->whereNumber(['id', 'cid', 'fid'])->middleware('throttle:60,1')->name('sup.cotacao.proposta');
    Route::post('/{id}/cotacoes/{cid}/fornecedores/{fid}/documentos', [$c, 'cotacaoDocumento'])->whereNumber(['id', 'cid', 'fid'])->middleware('throttle:30,1')->name('sup.cotacao.documento');
    Route::get('/{id}/cotacoes/documentos/{did}', [$c, 'cotacaoArquivo'])->whereNumber(['id', 'did'])->middleware('throttle:60,1')->name('sup.cotacao.arquivo');
    Route::get('/{id}/fornecedores', [$c, 'fornecedores'])->whereNumber('id')->middleware('throttle:120,1')->name('sup.fornecedores');
    Route::post('/{id}/alcadas', [$c, 'alcadaSalvar'])->whereNumber('id')->middleware('throttle:30,1')->name('sup.alcada');
    Route::delete('/{id}/alcadas/{aid}', [$c, 'alcadaExcluir'])->whereNumber(['id', 'aid'])->middleware('throttle:30,1')->name('sup.alcada.excluir');
    Route::post('/{id}/cotacoes/{cid}/pedidos', [$c, 'pedidoGerar'])->whereNumber(['id', 'cid'])->middleware('throttle:20,1')->name('sup.pedido.gerar');
    Route::post('/{id}/pedidos/{pid}/acao', [$c, 'pedidoAcao'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('sup.pedido.acao');
    Route::post('/{id}/contratos', [$c, 'contratoCriar'])->whereNumber('id')->middleware('throttle:20,1')->name('sup.contrato');
    Route::post('/{id}/contratos/{cid}', [$c, 'contratoSalvar'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('sup.contrato.salvar');
    Route::post('/{id}/contratos/{cid}/acao', [$c, 'contratoAcao'])->whereNumber(['id', 'cid'])->middleware('throttle:30,1')->name('sup.contrato.acao');
    Route::get('/{id}/contratos/{cid}/minuta/{v}', [$c, 'contratoMinuta'])->whereNumber(['id', 'cid', 'v'])->middleware('throttle:60,1')->name('sup.contrato.minuta');
    Route::get('/{id}/contratos/modelo', [$c, 'modeloContrato'])->whereNumber('id')->middleware('throttle:60,1')->name('sup.contrato.modelo');
    Route::post('/{id}/contratos/modelo', [$c, 'modeloContratoSalvar'])->whereNumber('id')->middleware('throttle:20,1')->name('sup.contrato.modelo.salvar');
    Route::post('/{id}/contratos/modelo/restaurar', [$c, 'modeloContratoRestaurar'])->whereNumber('id')->middleware('throttle:20,1')->name('sup.contrato.modelo.restaurar');
    Route::post('/{id}/contratos/modelo/previa', [$c, 'modeloContratoPrevia'])->whereNumber('id')->middleware('throttle:60,1')->name('sup.contrato.modelo.previa');
    Route::get('/{id}/contratos/{cid}/previa', [$c, 'contratoPrevia'])->whereNumber(['id', 'cid'])->middleware('throttle:60,1')->name('sup.contrato.previa');
    Route::post('/{id}/contratos/assinaturas/{aid}/anexar', [$c, 'contratoAnexar'])->whereNumber(['id', 'aid'])->middleware('throttle:30,1')->name('sup.contrato.anexar');
    Route::post('/{id}/contratos/assinaturas/{aid}', [$c, 'contratoAssinatura'])->whereNumber(['id', 'aid'])->middleware('throttle:30,1')->name('sup.contrato.assinatura');
    Route::get('/{id}/contratos/assinaturas/{aid}/arquivo', [$c, 'contratoArquivo'])->whereNumber(['id', 'aid'])->middleware('throttle:60,1')->name('sup.contrato.arquivo');
    Route::post('/{id}/contratos/{cid}/aditivos', [$c, 'aditivoCriar'])->whereNumber(['id', 'cid'])->middleware('throttle:20,1')->name('sup.aditivo');
    Route::post('/{id}/aditivos/{aid}/acao', [$c, 'aditivoAcao'])->whereNumber(['id', 'aid'])->middleware('throttle:30,1')->name('sup.aditivo.acao');
    Route::post('/{id}/contratos/{cid}/medicoes/eliminar', [$c, 'medicaoEliminar'])->whereNumber(['id', 'cid'])->middleware('throttle:20,1')->name('sup.medicao.eliminar');
    Route::post('/{id}/contratos/{cid}/medicoes', [$c, 'medicaoRegistrar'])->whereNumber(['id', 'cid'])->middleware('throttle:20,1')->name('sup.medicao.registrar');
    Route::post('/{id}/contratos/{cid}/parcelas/{ordem}/liberar', [$c, 'parcelaLiberar'])->whereNumber(['id', 'cid', 'ordem'])->middleware('throttle:20,1')->name('sup.parcela.liberar');
    Route::post('/{id}/contratos/{cid}/retencao', [$c, 'retencaoLiberar'])->whereNumber(['id', 'cid'])->middleware('throttle:10,1')->name('sup.retencao.liberar');
    Route::post('/{id}/financeiro/sincronizar', [$c, 'financeiroSincronizar'])->whereNumber('id')->middleware('throttle:10,1')->name('sup.financeiro.sincronizar');
    Route::post('/{id}/recebimentos', [$c, 'recebimentoSalvar'])->whereNumber('id')->middleware('throttle:30,1')->name('sup.recebimento');
    Route::post('/{id}/recebimentos/sincronizar', [$c, 'recebimentoSincronizar'])->whereNumber('id')->middleware('throttle:10,1')->name('sup.recebimento.sincronizar');
    Route::post('/{id}/recebimentos/{rid}/cancelar', [$c, 'recebimentoCancelar'])->whereNumber(['id', 'rid'])->middleware('throttle:30,1')->name('sup.recebimento.cancelar');
    Route::post('/{id}/pedidos/{pid}/encerrar', [$c, 'pedidoEncerrar'])->whereNumber(['id', 'pid'])->middleware('throttle:30,1')->name('sup.pedido.encerrar');
    Route::post('/{id}/notas/xml', [$c, 'notaXml'])->whereNumber('id')->middleware('throttle:20,1')->name('sup.nota.xml');
    Route::post('/{id}/notas/produtos-similares', [$c, 'notaProdutosSimilares'])->whereNumber('id')->middleware('throttle:60,1')->name('sup.nota.prod.similares');
    Route::post('/{id}/notas/produtos', [$c, 'notaProdutosBuscar'])->whereNumber('id')->middleware('throttle:120,1')->name('sup.nota.prod.buscar');
    Route::get('/{id}/notas/xml/{token}/danfe', [$c, 'notaDanfe'])->whereNumber('id')->where('token', '[a-f0-9]{32}')->middleware('throttle:60,1')->name('sup.nota.danfe');
    Route::post('/{id}/notas/produto-sugestao', [$c, 'notaProdutoSugestao'])->whereNumber('id')->middleware('throttle:60,1')->name('sup.nota.prod.sugestao');
    Route::get('/{id}/notas/produtos-opcoes', [$c, 'notaProdutosOpcoes'])->whereNumber('id')->middleware('throttle:30,1')->name('sup.nota.prod.opcoes');
    Route::post('/{id}/notas/sefaz', [$c, 'notaSefaz'])->whereNumber('id')->middleware('throttle:20,1')->name('sup.nota.sefaz');
    Route::post('/{id}/notas', [$c, 'notaLancar'])->whereNumber('id')->middleware('throttle:20,1')->name('sup.nota');
    Route::post('/{id}/notas/sincronizar', [$c, 'notaSincronizar'])->whereNumber('id')->middleware('throttle:10,1')->name('sup.nota.sincronizar');
    Route::post('/{id}/notas/{nid}/cancelar', [$c, 'notaCancelar'])->whereNumber(['id', 'nid'])->middleware('throttle:20,1')->name('sup.nota.cancelar');
    Route::get('/{id}/notas/legado/{nfc}/danfe', [$c, 'notaDanfeLegado'])->whereNumber(['id', 'nfc'])->middleware('throttle:60,1')->name('sup.nota.danfe.legado');
    Route::get('/{id}/notas/{nid}/danfe', [$c, 'notaDanfeLancada'])->whereNumber(['id', 'nid'])->middleware('throttle:60,1')->name('sup.nota.danfe.lancada');
    Route::get('/{id}/notas/{nid}/xml', [$c, 'notaXmlArquivo'])->whereNumber(['id', 'nid'])->middleware('throttle:30,1')->name('sup.nota.arquivo');
    Route::post('/{id}/forn', [$c, 'fornSalvar'])->whereNumber('id')->middleware('throttle:30,1')->name('sup.forn');
    Route::post('/{id}/forn/{cli}/documentos', [$c, 'fornDocumento'])->whereNumber(['id', 'cli'])->middleware('throttle:30,1')->name('sup.forn.documento');
    Route::get('/{id}/forn/documentos/{did}', [$c, 'fornArquivo'])->whereNumber(['id', 'did'])->middleware('throttle:60,1')->name('sup.forn.arquivo');
    Route::post('/{id}/forn/{cli}/acao', [$c, 'fornAcao'])->whereNumber(['id', 'cli'])->middleware('throttle:30,1')->name('sup.forn.acao');
    Route::post('/{id}/forn/{cli}/avaliacoes', [$c, 'fornAvaliar'])->whereNumber(['id', 'cli'])->middleware('throttle:30,1')->name('sup.forn.avaliar');
    Route::get('/{id}/relatorios/{tipo}', [$c, 'relatorio'])->whereNumber('id')->where('tipo', '[A-Z_]+')->middleware('throttle:30,1')->name('sup.relatorio');
    Route::get('/{id}/relatorios/{tipo}/csv', [$c, 'relatorioCsv'])->whereNumber('id')->where('tipo', '[A-Z_]+')->middleware('throttle:10,1')->name('sup.relatorio.csv');
    Route::get('/{id}/auditoria', [$c, 'auditoriaConsultar'])->whereNumber('id')->middleware('throttle:30,1')->name('sup.auditoria');
    Route::post('/{id}/auditoria/conferir', [$c, 'auditoriaConferir'])->whereNumber('id')->middleware('throttle:6,1')->name('sup.auditoria.conferir');
});/********************************** execucao e diario de obra *********************************************************/
Route::group(['middleware' => ['auth'], 'prefix' => 'execucao'], function () {
    $c = \App\Http\Controllers\Execucao\ExecucaoController::class;
    Route::get('/', [$c, 'index'])->name('exe.index');
    Route::get('/permissoes', [$c, 'permissoes'])->name('exe.permissoes');
    Route::get('/permissoes/dados', [$c, 'permissoesDados'])->middleware('throttle:60,1')->name('exe.permissoes.dados');
    Route::post('/permissoes', [$c, 'permissoesSalvar'])->middleware('throttle:30,1')->name('exe.permissoes.salvar');
    Route::get('/{id}/dados', [$c, 'dados'])->whereNumber('id')->middleware('throttle:120,1')->name('exe.dados');
    Route::post('/{id}/linha-base', [$c, 'linhaBaseGerar'])->whereNumber('id')->middleware('throttle:10,1')->name('exe.linha_base.gerar');
    Route::put('/{id}/atividades/{aid}', [$c, 'atividadeSalvar'])->whereNumber(['id', 'aid'])->middleware('throttle:60,1')->name('exe.atividade.salvar');
    Route::post('/{id}/atividades/{aid}/acao', [$c, 'atividadeAcao'])->whereNumber(['id', 'aid'])->middleware('throttle:60,1')->name('exe.atividade.acao');
    Route::post('/{id}/restricoes', [$c, 'restricaoCriar'])->whereNumber('id')->middleware('throttle:60,1')->name('exe.restricao');
    Route::post('/{id}/restricoes/{rid}/acao', [$c, 'restricaoAcao'])->whereNumber(['id', 'rid'])->middleware('throttle:60,1')->name('exe.restricao.acao');
    Route::post('/{id}/semanas', [$c, 'semanaCriar'])->whereNumber('id')->middleware('throttle:30,1')->name('exe.semana');
    Route::post('/{id}/semanas/{sid}/itens', [$c, 'semanaItem'])->whereNumber(['id', 'sid'])->middleware('throttle:120,1')->name('exe.semana.item');
    Route::post('/{id}/semanas/{sid}/acao', [$c, 'semanaAcao'])->whereNumber(['id', 'sid'])->middleware('throttle:30,1')->name('exe.semana.acao');
    Route::get('/{id}/fornecedores', [$c, 'fornecedores'])->whereNumber('id')->middleware('throttle:120,1')->name('exe.fornecedores');
    Route::post('/{id}/equipes', [$c, 'equipeSalvar'])->whereNumber('id')->middleware('throttle:60,1')->name('exe.equipe');
    Route::post('/{id}/equipes/{eid}', [$c, 'equipeSalvar'])->whereNumber(['id', 'eid'])->middleware('throttle:60,1')->name('exe.equipe.salvar');
    Route::post('/{id}/equipamentos', [$c, 'equipamentoSalvar'])->whereNumber('id')->middleware('throttle:60,1')->name('exe.equipamento');
    Route::post('/{id}/equipamentos/{eid}', [$c, 'equipamentoSalvar'])->whereNumber(['id', 'eid'])->middleware('throttle:60,1')->name('exe.equipamento.salvar');
    Route::post('/{id}/recursos/{tipo}/{rid}/ativacao', [$c, 'recursoAtivacao'])->whereNumber(['id', 'rid'])->where('tipo', 'equipe|equipamento')->middleware('throttle:60,1')->name('exe.recurso.ativacao');
    Route::post('/{id}/equipamentos/{eid}/indisponibilidades', [$c, 'indisponibilidade'])->whereNumber(['id', 'eid'])->middleware('throttle:60,1')->name('exe.indisponibilidade');
    Route::post('/{id}/indisponibilidades/{iid}/encerrar', [$c, 'indisponibilidadeEncerrar'])->whereNumber(['id', 'iid'])->middleware('throttle:60,1')->name('exe.indisponibilidade.encerrar');
    Route::post('/{id}/alocacoes', [$c, 'alocar'])->whereNumber('id')->middleware('throttle:60,1')->name('exe.alocacao');
    Route::post('/{id}/alocacoes/{aid}/acao', [$c, 'alocacaoAcao'])->whereNumber(['id', 'aid'])->middleware('throttle:60,1')->name('exe.alocacao.acao');
    Route::post('/{id}/diarios', [$c, 'diarioCriar'])->whereNumber('id')->middleware('throttle:30,1')->name('exe.diario');
    Route::post('/{id}/diarios/{did}', [$c, 'diarioSalvar'])->whereNumber(['id', 'did'])->middleware('throttle:120,1')->name('exe.diario.salvar');
    Route::post('/{id}/diarios/{did}/apontamentos', [$c, 'apontamentoSalvar'])->whereNumber(['id', 'did'])->middleware('throttle:240,1')->name('exe.apontamento');
    Route::post('/{id}/diarios/{did}/visitas', [$c, 'diarioVisita'])->whereNumber(['id', 'did'])->middleware('throttle:60,1')->name('exe.diario.visita');
    Route::post('/{id}/diarios/{did}/ocorrencias', [$c, 'diarioOcorrencia'])->whereNumber(['id', 'did'])->middleware('throttle:60,1')->name('exe.diario.ocorrencia');
    Route::delete('/{id}/diarios/{did}/{tipo}/{iid}', [$c, 'diarioRemover'])->whereNumber(['id', 'did', 'iid'])->where('tipo', 'apontamento|visita|ocorrencia')->middleware('throttle:120,1')->name('exe.diario.remover');
    Route::post('/{id}/diarios/{did}/acao', [$c, 'diarioAcao'])->whereNumber(['id', 'did'])->middleware('throttle:30,1')->name('exe.diario.acao');
    Route::post('/{id}/avancos', [$c, 'avancoFechar'])->whereNumber('id')->middleware('throttle:20,1')->name('exe.avanco');
    Route::get('/{id}/avancos/{aid}', [$c, 'avancoItens'])->whereNumber(['id', 'aid'])->middleware('throttle:60,1')->name('exe.avanco.itens');
    Route::post('/{id}/atividades/{aid}/meta', [$c, 'metaProdutividade'])->whereNumber(['id', 'aid'])->middleware('throttle:120,1')->name('exe.atividade.meta');
    Route::post('/{id}/impedimentos', [$c, 'impedimentoCriar'])->whereNumber('id')->middleware('throttle:60,1')->name('exe.impedimento');
    Route::post('/{id}/impedimentos/{iid}/acao', [$c, 'impedimentoAcao'])->whereNumber(['id', 'iid'])->middleware('throttle:60,1')->name('exe.impedimento.acao');
    Route::post('/{id}/fotos', [$c, 'fotoEnviar'])->whereNumber('id')->middleware('throttle:60,1')->name('exe.foto');
    Route::get('/{id}/fotos/{fid}/arquivo', [$c, 'fotoArquivo'])->whereNumber(['id', 'fid'])->middleware('throttle:600,1')->name('exe.foto.arquivo');
    Route::delete('/{id}/fotos/{fid}', [$c, 'fotoRemover'])->whereNumber(['id', 'fid'])->middleware('throttle:60,1')->name('exe.foto.remover');
    Route::post('/{id}/alteracoes', [$c, 'alteracaoCriar'])->whereNumber('id')->middleware('throttle:30,1')->name('exe.alteracao');
    Route::post('/{id}/alteracoes/{aid}/acao', [$c, 'alteracaoAcao'])->whereNumber(['id', 'aid'])->middleware('throttle:60,1')->name('exe.alteracao.acao');
    Route::post('/{id}/reprogramacoes', [$c, 'reprogramacaoSalvar'])->whereNumber('id')->middleware('throttle:30,1')->name('exe.reprogramacao');
    Route::post('/{id}/reprogramacoes/{rid}/acao', [$c, 'reprogramacaoAcao'])->whereNumber(['id', 'rid'])->middleware('throttle:30,1')->name('exe.reprogramacao.acao');
    Route::get('/{id}/relatorios/{tipo}', [$c, 'relatorio'])->whereNumber('id')->where('tipo', '[A-Z_]+')->middleware('throttle:30,1')->name('exe.relatorio');
    Route::get('/{id}/relatorios/{tipo}/csv', [$c, 'relatorioCsv'])->whereNumber('id')->where('tipo', '[A-Z_]+')->middleware('throttle:10,1')->name('exe.relatorio.csv');
    Route::get('/{id}/auditoria', [$c, 'auditoriaConsultar'])->whereNumber('id')->middleware('throttle:30,1')->name('exe.auditoria');
    Route::post('/{id}/auditoria/conferir', [$c, 'auditoriaConferir'])->whereNumber('id')->middleware('throttle:6,1')->name('exe.auditoria.conferir');
});

// NF-e ABI (venda de imóveis)
Route::group(['middleware' => ['auth'], 'prefix' => 'nfeabi'], function () {
    $c = \App\Http\Controllers\fiscal\NfeAbiController::class;
    Route::get('/', [$c, 'index'])->name('nfeabi.index');
    Route::get('/unidades', [$c, 'unidades'])->name('nfeabi.unidades');
    Route::get('/notas', [$c, 'notas'])->name('nfeabi.notas');
    Route::get('/configuracao', [$c, 'configuracao'])->name('nfeabi.config');
    Route::post('/configuracao', [$c, 'salvarConfiguracao'])->middleware('throttle:20,1')->name('nfeabi.configuracao');
    Route::post('/testar', [$c, 'testarConexao'])->middleware('throttle:6,1')->name('nfeabi.testar');
    Route::get('/unidade/{id}', [$c, 'unidade'])->whereNumber('id')->name('nfeabi.unidade');
    Route::post('/unidade/{id}', [$c, 'gerar'])->whereNumber('id')->middleware('throttle:30,1')->name('nfeabi.gerar');
    Route::post('/unidade/{id}/pendencia', [$c, 'pendencia'])->whereNumber('id')->name('nfeabi.pendencia');
    Route::get('/contrato/{id}', [$c, 'contrato'])->whereNumber('id')->name('nfeabi.contrato');
    Route::post('/contrato/{id}', [$c, 'gerarContrato'])->whereNumber('id')->middleware('throttle:30,1')->name('nfeabi.contrato.gerar');
    Route::post('/contrato/{id}/pendencia', [$c, 'pendenciaContrato'])->whereNumber('id')->name('nfeabi.contrato.pendencia');
    Route::post('/notas/{id}/enviar', [$c, 'enviar'])->whereNumber('id')->middleware('throttle:60,1,nfeabi-enviar')->name('nfeabi.enviar');
    Route::get('/recebimentos', [$c, 'pendentesPagamento'])->name('nfeabi.pendentesPagamento');
    Route::get('/notas/{id}/recebimentos', [$c, 'recebimentos'])->whereNumber('id')->name('nfeabi.recebimentos');
    Route::post('/notas/{id}/recebimentos/{titulo}', [$c, 'informarPagamento'])->whereNumber('id')->whereNumber('titulo')->middleware('throttle:30,1')->name('nfeabi.pagamento');
    Route::get('/eventos/{evento}/xml', [$c, 'xmlEvento'])->whereNumber('evento')->name('nfeabi.eventoXml');
    Route::get('/eventos/{evento}/pdf', [$c, 'eventoPdf'])->whereNumber('evento')->name('nfeabi.eventoPdf');
    Route::get('/regimes', [$c, 'regimes'])->name('nfeabi.regimes');
    Route::post('/regimes', [$c, 'salvarRegimeCadastro'])->middleware('throttle:30,1')->name('nfeabi.regimes.salvar');
    Route::get('/notas/{id}/envios', [$c, 'envios'])->whereNumber('id')->name('nfeabi.envios');
    Route::get('/notas/{id}/recebimentos/pdf', [$c, 'recebimentosPdf'])->whereNumber('id')->name('nfeabi.recebimentosPdf');
    Route::post('/notas/{id}/cancelar', [$c, 'cancelar'])->whereNumber('id')->middleware('throttle:10,1')->name('nfeabi.cancelar');
    Route::post('/notas/{id}/consultar', [$c, 'consultar'])->whereNumber('id')->middleware('throttle:10,1')->name('nfeabi.consultar');
    Route::get('/notas/{id}/danfe', [$c, 'danfe'])->whereNumber('id')->name('nfeabi.danfe');
    Route::get('/notas/{id}/xml', [$c, 'xml'])->whereNumber('id')->name('nfeabi.xml');
    Route::delete('/notas/{id}', [$c, 'excluir'])->whereNumber('id')->middleware('throttle:20,1')->name('nfeabi.excluir');
});
