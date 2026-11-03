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
use App\Http\Controllers\financeiro\visaoFinanceiraController;
use App\Http\Controllers\financeiro\fluxoPrevistoController;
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
        Route::get('financeiro/imprimeRecibo/{N}', [financeiroController::class, 'imprimeRecibo'])->name('financeiro.imprimeRecibo');

        Route::post('financeiro/baixaVarios', [financeiroController::class, 'baixaVarios'])->name('financeiro.baixaVarios');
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
        Route::get('solicitacao-compra/pesquisar-produtos', [solicitacaoCompraController::class, 'pesquisarProdutos'])->name('solicitacaoCompra.pesquisarProdutos');
        Route::get('solicitacao-compra/opcoes-produto-automatico', [solicitacaoCompraController::class, 'opcoesProdutoAutomatico'])->name('solicitacaoCompra.opcoesProdutoAutomatico');
        Route::get('solicitacao-compra/subgrupos-produto-automatico', [solicitacaoCompraController::class, 'subgruposProdutoAutomatico'])->name('solicitacaoCompra.subgruposProdutoAutomatico');
        Route::post('solicitacao-compra/store', [solicitacaoCompraController::class, 'store'])->name('solicitacaoCompra.store');
        Route::get('solicitacao-compra/editar/{id}', [solicitacaoCompraController::class, 'edit'])->whereNumber('id')->name('solicitacaoCompra.edit');
        Route::post('solicitacao-compra/atualizar/{id}', [solicitacaoCompraController::class, 'update'])->whereNumber('id')->name('solicitacaoCompra.update');
        Route::delete('solicitacao-compra/excluir/{id}', [solicitacaoCompraController::class, 'destroy'])->whereNumber('id')->name('solicitacaoCompra.destroy');
        Route::get('solicitacao-compra/analise/{id}', [solicitacaoCompraController::class, 'analise'])->name('solicitacaoCompra.analise');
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
// Webhook dos bancos: publico (sem sessao). Token {base}.{id}.{segredo} na URL; so manda CONSULTAR o boleto, nunca baixa sozinho.
Route::post('webhooks/cobranca/{provedor}/{token}', \App\Http\Controllers\cobranca\CobrancaWebhookController::class)->middleware('throttle:120,1')->name('cobranca.webhook');
