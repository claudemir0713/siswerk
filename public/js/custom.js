// Garante que dentro deste arquivo o $ sempre é o jQuery
jQuery(function($){

    $(document).find('select').not('.sem-chosen, #usuarioPermissao').chosen();

    /* Dropdown do Chosen dentro de modal: posição fixa (fora do overflow do modal), sempre na frente.
       Abre para cima quando não há espaço embaixo. */
    (function () {
        var aberto = null;
        function posiciona($c) {
            var $drop = $c.find('.chosen-drop');
            var r = $c[0].getBoundingClientRect();
            var h = $drop.outerHeight() || 260;
            var abaixo = window.innerHeight - r.bottom;
            var top = (abaixo < h + 8 && r.top > abaixo) ? Math.max(4, r.top - h) : r.bottom;
            $drop.css({position: 'fixed', top: top + 'px', bottom: 'auto', left: r.left + 'px', width: r.width + 'px', 'z-index': 200000, 'margin': 0});
        }
        $(document).on('chosen:showing_dropdown', 'select', function () {
            if (!$(this).closest('.modal').length) return;
            var $c = $(this).next('.chosen-container');
            $c.removeClass('abre-cima');
            aberto = $c;
            posiciona($c);
            setTimeout(function () { if (aberto) posiciona(aberto); }, 0);
        });
        $(document).on('chosen:hiding_dropdown', 'select', function () {
            var $c = $(this).next('.chosen-container');
            $c.find('.chosen-drop').css({position: '', top: '', bottom: '', left: '', width: '', 'z-index': '', margin: ''});
            if (aberto && aberto[0] === $c[0]) aberto = null;
        });
        document.addEventListener('scroll', function (e) {
            if (aberto && !$(e.target).closest('.chosen-drop').length) posiciona(aberto);
        }, true);
        $(window).on('resize', function () { if (aberto) posiciona(aberto); });
    })();

    somaTotalItens();   // soma total dos itens da nota de compra;
    somaTotalFin();     // soma total do financeiro da nota de entrada;
    atualizaSaldoCusto();//soma total do custo

    /**********sempre que tabalhar com Ajax no Laravel tem que incluir essa tag *************/
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });

/***********************colocando duas casas decimais************************************* */
    var decimal = $('.floatNumberField').attr('decimal');
    $('.floatNumberField').val(parseFloat($('.floatNumberField').val()).toFixed(decimal));

    $(".floatNumberField").on('change',function(){
        var decimal = $(this).attr('decimal');
        $(this).val(parseFloat($(this).val()).toFixed(decimal));
    });
/**********************formata numero **************************************************/
    const formCurrency = new Intl.NumberFormat('pt-BR', {
        style: 'currency',
        currency: 'BRL',
        minimumFractionDigits: 2
    })


    /**********************formata cub **************************************************/
    const formCub = new Intl.NumberFormat('pt-BR', {
        style: 'currency',
        currency: 'BRL',
        minimumFractionDigits: 4
    })

/*************************pegando a url do servidor**************************************/

    url = $('input#appurl').val();


// Inicializa todos que têm a classe, mas só eles ganharão o comportamento
    $('.chosen-abre-cima').chosen().each(function () {
        $(this).next('.chosen-container').addClass('abre-cima');
    });

    // Se houver re-render ou reabertura do dropdown:
    $('.chosen-abre-cima').on('chosen:showing_dropdown', function () {
        $(this).next('.chosen-container').addClass('abre-cima');
    });


/*************************ordernar tabela com click no cabecalho*************************/
    function parseValue(val) {

        val = val.trim();

        // moeda R$
        if (val.match(/^R?\$?\s*\d/)) {
            return parseFloat(val.replace(/[^0-9,-]/g, "").replace(",", "."));
        }

        // datas dd/mm/yyyy
        if (/^\d{2}\/\d{2}\/\d{4}/.test(val)) {
            let [d, m, y] = val.split("/");
            return new Date(`${y}-${m}-${d}`).getTime();
        }

        // datas yyyy-mm-dd
        if (/^\d{4}-\d{2}-\d{2}/.test(val)) {
            return new Date(val).getTime();
        }

        // números
        if (!isNaN(val.replace(",", "."))) {
            return parseFloat(val.replace(",", "."));
        }

        // texto
        return val.toLowerCase();
    }

    $(document).on("click", ".tabela-ordenavel th", function () {
        const th = $(this);
        const tabela = th.closest("table");
        const tbody = tabela.find("tbody");
        const colIndex = th.index();

        // direção asc/desc
        let asc = !th.data("asc");
        th.data("asc", asc);

        // remover destaque & reset ícones
        tabela.find("th").removeClass("col-ordenada")
            .find(".icone-ordem")
            .removeClass("fas fa-caret-down fas fa-caret-up")
            .addClass("fas fa-caret-down");

        // ícone atual
        const icon = th.find(".icone-ordem");
        icon.removeClass("fas fa-caret-down");
        icon.addClass(asc ? "fas fa-caret-down" : "fas fa-caret-up");

        th.addClass("col-ordenada");

        // ordenar linhas
        // agrupa cada linha principal com as linhas de observação que vêm logo depois
        const grupos = [];
        tbody.children("tr").each(function () {
            if ($(this).hasClass("linha-observacao-financeiro") && grupos.length) {
                grupos[grupos.length - 1].extras.push(this);
            } else {
                grupos.push({ main: this, extras: [] });
            }
        });

        grupos.sort(function (a, b) {
            const A = parseValue($(a.main).children().eq(colIndex).text());
            const B = parseValue($(b.main).children().eq(colIndex).text());

            if (A < B) return asc ? -1 : 1;
            if (A > B) return asc ? 1 : -1;
            return 0;
        });

        $.each(grupos, function (_, g) {
            tbody.append(g.main);
            $.each(g.extras, function (_, ex) { tbody.append(ex); });
        });
    });

// ================================
// MÁSCARA DE DINHEIRO (SEM PREFIXO R$)
// ================================

    (function ($) {
        // -------------------------------------------------------
        // Máscara monetária BR com casas decimais configuráveis
        // Ex.: attachMoneyMask($('.money-br'), { decimals: 2 });
        //      attachMoneyMask($('.money-br-4'), { decimals: 4 });
        // -------------------------------------------------------

        function makeFormatter(decimals) {
            return new Intl.NumberFormat('pt-BR', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals
            });
        }

        // Converte string -> inteiro de unidades mínimas (ex.: 2 casas => "centavos"; 4 casas => "deci-centavos")
        function toUnits(str, decimals) {
            const onlyDigits = (str || '').replace(/\D/g, ''); // mantém só 0-9
            return onlyDigits ? parseInt(onlyDigits, 10) : 0;
        }

        // Converte inteiro de unidades mínimas -> string formatada BR (ex.: "1.234,56" ou "1.234,5678")
        function unitsToBR(units, decimals, fmt) {
            const factor = Math.pow(10, decimals);
            return fmt.format((units || 0) / factor);
        }

        // Atualiza hidden com valor numérico (ponto como separador)
        function updateHidden($input, decimals) {
            const txt = $input.val() || '';

            // Remove qualquer coisa que não seja dígito, vírgula ou ponto
            const normalized = txt.replace(/[^\d,.-]/g, '')
                                .replace(/\./g, '')       // remove milhar
                                .replace(',', '.');       // vírgula -> ponto

            const val = Number(normalized);
            const $hidden = $('#' + $input.attr('id') + 'Raw');

            if ($hidden.length) {
            $hidden.val(isNaN(val) ? '' : val.toFixed(decimals));
            }
        }

        function attachMoneyMask($el, opts) {
            const decimals = Math.max(0, Number(opts?.decimals ?? 2)); // default 2
            const fmt = makeFormatter(decimals);

            $el.each(function () {
            const input = this;

            // Dica para mobile: teclado decimal
            input.setAttribute('inputmode', 'decimal');

            // formatação em tempo real
            $(input).on('input', function () {
                const before = input.value;
                const pos = input.selectionStart || 0;

                // 1) pega só dígitos
                const units = toUnits(before, decimals);

                // 2) formata
                const formatted = unitsToBR(units, decimals, fmt);

                // 3) aplica no campo
                input.value = formatted;

                // 4) tenta preservar o cursor
                const diff = formatted.length - before.length;
                const newPos = Math.max(0, pos + diff);
                // Nem todos os browsers permitem setSelectionRange em type="number"
                if (typeof input.setSelectionRange === 'function') {
                try { input.setSelectionRange(newPos, newPos); } catch (e) {}
                }

                updateHidden($(input), decimals);
            });

            // ao sair do campo, garante formato mínimo
            $(input).on('blur', function () {
                const $t = $(this);
                const raw = ($t.val() || '').trim();

                if (!raw) {
                const zero = (0).toFixed(decimals).replace('.', ','); // "0,00" | "0,0000"
                // usar Intl para milhar consistente
                $t.val(makeFormatter(decimals).format(Number((0).toFixed(decimals))));
                } else {
                // normaliza eventual entrada sem casas
                const onlyDigits = raw.replace(/\D/g, '');
                const units = onlyDigits ? parseInt(onlyDigits, 10) : 0;
                $t.val(unitsToBR(units, decimals, fmt));
                }
                updateHidden($t, decimals);
            });

            // inicializa valor se já houver algo
            $(input).trigger('input');
            });
        }

        // Inicialização automática por classes
        $(function () {
            // Padrão: 2 casas
            attachMoneyMask($('.money-br'), { decimals: 2 });
            // 3 casas
            attachMoneyMask($('.money-br-3'), { decimals: 3 });
            // 4 casas
            attachMoneyMask($('.money-br-4'), { decimals: 4 });
        });

        // Exponha a função se quiser usar manualmente em outro momento:
        window.attachMoneyMask = attachMoneyMask;

    })(jQuery);



/************************ buscaCep ******************************************************/
    $(document).on('blur', 'input#Cep', function(event){
        event.preventDefault() // não permite que o navegador faça o submit
        var cep = $(this).val();
        var endereco = $('input#Ender').val().trim();
        if(endereco==''){
            buscaCep(cep);
        };
    })

/************************ buscaCnpj ******************************************************/
    $(document).on('blur', 'input#cnpj', function(event){
        var cnpj=$(this).val().replace('.','').replace('/','').replace('-','');

        if(cnpj.length>=14){
            buscaCnpj(cnpj);
        };
    })

/********************calculaJuros******************************************************************************/
    function calculaJuros(capital,taxaJuros,tempoAplicacao){
        //Com as variáveis criadas e definidas, tá na hora da gente definer o montante, usando as variáveis acima
        let montante = capital * Math.pow((1 + (taxaJuros/100)), tempoAplicacao);
        let Fv = montante.toString(); //Converte o total para string
        return Fv

    }

    function taxaEqui(taxa,novoPeriodo,atualPeriodo){
        // taxa equivalente = (1 + taxa de juros)período da taxa equivalente/período da taxa atual
        let equivalente = ((Math.pow((1+(taxa/100)),(novoPeriodo/atualPeriodo))-1)*100);
        return equivalente
    }

/***********************mensagem confirma exclusão **************************************/
    $(document).on('click', '.delete', function(event){
        event.preventDefault()
        let id      = $(this).attr('id')
        let route   = $(this).attr('route')
        let origem  = $(this).attr('origem')
        let type    ='POST'
        let dados   ={
            'id'    : id
        }
        Swal({
            title: 'Deseja realmente excluir?',
            type: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            cancelButtonText: 'Cancelar',
            confirmButtonText: 'Remover'
        }).then((result) => {
            if (result.value) {
                cadastrar(dados,route,type,origem)
            }
        });
    })

/**********************time intervel ************************************************************/
    // setInterval(function(){
    //     atualizaCards();
    // }, 5000);

/********************pegando o nome do inputFile*************************************************/
    $(document).on('change', 'input.custom-file-input', function(event){
        var arquivo = $('input[type=file]').val().replace(/.*(\/|\\)/, '');
        $('label.custom-file-label').html(arquivo);
    })


    /****************************altera senha*************************************************/

    $('#ModalSenha').on('show.bs.modal', function (event) {
        $(document).find('.alert').hide();
    })

    $(document).on('change',"#confirmaSenha",function(event){
        var novaSenha       = $(document).find('#novaSenha').val();
        var confirmaSenha   = $(document).find('#confirmaSenha').val();
        if(novaSenha != confirmaSenha){
            $(document).find('#confirmaSenha').focus();
            $(document).find('#alteraSenha').prop('disabled', true);;
            $(document).find('.alert').show();

            return false;
        }else{
            $(document).find('#alteraSenha').prop('disabled', false);;
            $(document).find('.alert').hide();
            return true;
        }
    })

    $(document).on('click',"#alteraSenha",function(event){
        var novaSenha       = $(document).find('#novaSenha').val();
        var confirmaSenha   = $(document).find('#confirmaSenha').val();
        var route   = '/usuario/updateSenha';
        var type    = 'POST';
        var origem  = 'home';

        if(!novaSenha || !confirmaSenha ){
            Swal({
                title: 'Preencha todos os campos obrigatório',
                type: 'error',
                timer:3000
            })
        }else{
            var dados= {
                'novaSenha'     : novaSenha
            }
            // console.log(dados);
            cadastrar(dados,route,type,origem);
        }
    })


    /***********************liberaMenu *****************************/
    $('#usuario').on('change',function(){
        liberaMenuDisponivel();
        removeMenuLiberado();
    })

    $(document).on('click','input.disponivel',function(event){
        if($(this).is(":checked")){
            var disponivelId = $(this).val();
            var usuario = $(document).find('#usuario').val();
            addMenuUsuario(disponivelId,usuario)
        }else{
            var liberadoId = $(this).val();
            removeMenuUsuario(liberadoId)
        }
    })
    $(document).on('click','button.liberado',function(event){
        var liberadoId = $(this).val();
        removeMenuUsuario(liberadoId)
    })

    /**********************gravar cub com ajax **************************************************/
    $(document).on('submit', 'form#cadastro-cub', function(event){
        event.preventDefault()
        var route = $(this).find('input#route').val();
        var type = $(this).find('input#type').val();

        var ano         = $(this).find('input#ano').val();
        var mes         = $(this).find('input#mes').val();
        var valor_cub   = $(this).find('input#cub').val().replace(/[^0-9\,-]+/g,"").replace(',','.');;

        if(!ano || !mes || !valor_cub){
            Swal({
                title: 'Preencha todos os campos obrigatório',
                type: 'error',
                timer:3000
            })
        }else{
            var dados= {
                'ano'  	            :ano
                ,'mes' 	            :mes
                ,'valor_cub'        :valor_cub
            }
            cadastrarCub(dados,route,type);
        }
    })

    /**********************grupo-sub_grupo***************************************************************/
    $(document).on('change','#grupo',function(event){
        grupo_sub_grupo();
    })

    /**********************seta und padrão na conversão **************************************************/

    $('#und').on('change', function(event){
        var und = $(this).val();
        $(document).find('#und_conv').val(und).trigger("chosen:updated");
    })

    /**********************gravar prod tela de notas com ajax **************************************************/
    $('#btnSalvaProduto').on('click', function(event){
        event.preventDefault()
        var route ='/prod/store';
        var type ='POST';


        var descricao   = $(document).find('input#descricaoModalCadastro').val();
        var und         = $(document).find('#undModal').val();
        var tipo        = $(document).find('#tipoModal').val();
        var mov_estoque = $(document).find('#mov_estoqueModal').val();
        var grupo       = $(document).find('#grupo').val();
        var SubGrupo    = $(document).find('#SubGrupo').val();
        var Key         = $(document).find('#KeyModalCadastro').val();


        if(!descricao || !und || !tipo || !mov_estoque){
            Swal({
                title: 'Preencha todos os campos obrigatório',
                type: 'error',
                timer:3000
            })
        }else{
            var dados= {
                'descricao'  	:descricao
                ,'und' 	        :und
                ,'tipo'         :tipo
                ,'mov_estoque'  :mov_estoque
                ,'grupo'        :grupo
                ,'SubGrupo'     :SubGrupo
            }
            cadastrarProdNF(dados,route,type,Key);
        }
    })
    /**********************gravar servico com ajax **************************************************/
    $(document).on('submit', 'form#cadastro-servico', function(event){
        event.preventDefault()
        var route = $(this).find('input#route').val();
        var type = $(this).find('input#type').val();

        var servico     = $(this).find('input#servico').val();
        // console.log(route,type,servico)

        if(!servico){
            Swal({
                title: 'Preencha todos os campos obrigatório',
                type: 'error',
                timer:3000
            })
        }else{
            var dados= {
                'servico' :servico
            }
            cadastrarServico(dados,route,type);

        }
    })
    /**********************gravar alteracao com ajax **************************************************/
    $(document).on('submit', 'form#cadastro-alteracao', function(event){
        event.preventDefault()
        var route = $(this).find('input#route').val();
        var type = $(this).find('input#type').val();


        var servico         = $(this).find('select#servico').val();
        var descricao       = $(this).find('input#descricao').val();
        var Tipo            = $(this).find('select#Tipo').val();
        var status          = $(this).find('select#status').val();
        var solicitante     = $(this).find('select#solicitante').val();
        var observacao      = $(this).find('textarea#obs').val();
        var idProjeto       = $(this).find('input#idProjeto').val();
        var idAlteracao     = $(this).find('input#idAlteracao').val();
        var data            = $(this).find('input#data').val();
        var validadeProposta= $(this).find('input#validadeProposta').val();

        var cliente         = $(this).find('input#filtroCliente').val();
        var centroCusto     = $(this).find('input#filtroCentroCusto').val();
        var nr              = $(this).find('input#filtroNr').val();
        var Status          = $(this).find('input#filtroStatus').val();

        if(!servico || !descricao || !Tipo || !status || !solicitante ){
            Swal({
                title: 'Preencha todos os campos obrigatório',
                type: 'error',
                timer:3000
            })
        }else{
            var dados= {
                'servico' :servico,
                'descricao' : descricao,
                'Tipo': Tipo,
                'status':status,
                'solicitante':solicitante,
                'obs':observacao,
                'idProjeto':idProjeto,
                'data':data,
                'validadeProposta':validadeProposta,
                'cliente':cliente,
                'centroCusto':centroCusto,
                'nr':nr,
                'Status':Status
            }
            // console.log(dados,route,type,idProjeto,idAlteracao);
            cadastrarAlteracao(dados,route,type,idProjeto,idAlteracao);

        }
    })

    $('#mdAnexo').on('click',function(event){
        var idAlteracao = $(this).attr('idAlteracao')
        alert(idAlteracao);
    })

/**********************verifica se ja tem nota para o fornecedor ****************************************/
$(document).on('blur','input#nrNota',function(event){
    event.preventDefault()
    var fornecedor =$('select#fornecedor').val();
    var nota = $(this).val();
    consultaNfFornecedor(fornecedor,nota);
})

/**********************gravar notas de compra com ajax **************************************************/
$(document).on('submit', 'form#cadastro-nfc', function(event){
    event.preventDefault()
    var route = $(this).find('input#route').val();
    var type = $(this).find('input#type').val();

    var fornecedor    			= $(this).find('select#fornecedor').val();
    var nrNota         			= $(this).find('input#nrNota').val();
    var nr_serie         		= $(this).find('#nr_serie').val();
    var dtEmissao         		= $(this).find('input#dtEmissao').val();
    var dtChegada         		= $(this).find('input#dtChegada').val();
    var dtFechamento         	= $(this).find('input#dtFechamento').val();
    var Ca         				= $(this).find('select#Ca').val();
    var Conta      				= $(this).find('select#Conta').val();
	var	vlrTotalNf				= $(this).find('input#vlrTotalNf').val();
	var	vlrDesconto             = $(this).find('input#vlrDesconto').val();
	var	vlrDespesas             = $(this).find('input#vlrDespesas').val();
	var	obsDpl                  = $(this).find('#obsDpl').val();

    if(!vlrTotalNf){vlrTotalNf=0;};
    if(!vlrDesconto){vlrDesconto=0;};
    if(!vlrDespesas){vlrDespesas=0;};

    /**********************  itens ****************************************************/
        var erroProduto = '';
        var Produto=[];
        $(this).find('input[name="Produto[]"]').each(function(index){
            Produto.push($(this).val());
            if($(this).val()=='error' || $(this).val()==''){
                erroProduto = 'error';
            }
        })
        var und=[];
        $(this).find('input[name="und[]"]').each(function(index){
            und.push($(this).val());
        })
        var vl_unt=[];
        $(this).find('input[name="vl_unt[]"]').each(function(index){
            vl_unt.push($(this).val());
        })

        var qtd=[];
        $(this).find('input[name="qtd[]"]').each(function(index){
            qtd.push( parseFloat($(this).val())  );
        })
        var total=[];
        $(this).find('input[name="total[]"]').each(function(index){
            total.push($(this).val());
        })

        var UndNota=[];
        var conversor=[];
        var pedido_item_id=[];
        $(this).find('input[name="pedido_item_id[]"]').each(function(index){
            pedido_item_id.push($(this).val());
        })
        var justificativa_excesso=[];
        $(this).find('input[name="justificativa_excesso[]"]').each(function(index){
            justificativa_excesso.push($(this).val());
        })
        $(this).find('input[name="UndNota[]"]').each(function(index){
            UndNota.push($(this).attr('idundnota'));
            conversor.push($(this).attr('fatorund'));
        })
        var qtdXml=[];
        $(this).find('input[name="qtdXml[]"]').each(function(index){
            qtdXml.push( parseFloat($(this).val()) );
        })


    /**********************  financeiro ****************************************************/
        var vencimento=[];
        $(this).find('input[name="vencimento[]"]').each(function(index){
            vencimento.push($(this).val());
        })
        var dpl=[];
        $(this).find('input[name="dpl[]"]').each(function(index){
            dpl.push($(this).val());
        })
        var valorDpl=[];
        $(this).find('input[name="valorDpl[]"]').each(function(index){
            valorDpl.push($(this).val());
        })
        var obsDpl=[];
        $(this).find('textarea[name="obsDpl[]"]').each(function(index){
            obsDpl.push($(this).val());
        })



    /********************************************************************************************* */
    if(dtFechamento > dtChegada || dtFechamento > dtEmissao){
        Swal({
            title: 'Período Já encerrado!',
            type: 'error',
            timer:3000
        })
    }else if(!fornecedor || !nrNota || !dtEmissao || !dtChegada || !Ca || !Conta || !vlrTotalNf || !Produto	|| !qtd || !total || !vencimento || !dpl || !valorDpl || erroProduto=='error'){
        Swal({
            title: 'Preencha todos os campos obrigatório',
            type: 'error',
            timer:3000
        })
    }else{
        var dados= {
            'fornecedor'    : fornecedor
            ,'nrNota'       : nrNota
            ,'nr_serie'     : nr_serie
            ,'dtEmissao'    : dtEmissao
            ,'dtChegada'    : dtChegada
            ,'Ca'         	: Ca
            ,'Conta'        : Conta
            ,'vlrTotalNf'	: vlrTotalNf
            ,'vlrDesconto'  : vlrDesconto
            ,'vlrDespesas'  : vlrDespesas
            ,'Produto'		: Produto
            ,'qtd'			: qtd
            ,'und'          : und
            ,'vl_unt'       : vl_unt
            ,'total'        : total
            ,'vencimento'   : vencimento
            ,'dpl'          : dpl
            ,'valorDpl'     : valorDpl
            ,'obsDpl'       : obsDpl
            ,'UndNota'      : UndNota
            ,'qtdXml'       : qtdXml
            ,'conversor'    :conversor
            ,'pedido_item_id'        :pedido_item_id
            ,'justificativa_excesso' :justificativa_excesso
        }
        // console.log(dados);
        cadastrarNota(dados,route,type);
    }
})


   /************* consulta produto*********************** */
    $(document).on('blur', 'input.Produto', function(event){
        var ProdutoId = $(this).val();
        var Key = $(this).attr("id").replace(/\D/g, '');
        ConsultarProduto(ProdutoId,Key);
    })
    $(document).on('change', 'input.Produto', function(event){
        var ProdutoId = $(this).val();
        var codfor = $(this).attr("codfor");
        var pro_cod_xml = $(this).attr("pro_cod_xml");
        if(codfor){
            ConsultarProdutoFornecedor(ProdutoId,codfor,pro_cod_xml);
        };
    })


    /************* Calculo unt varios*********************** */
    $(document).on('keyup', 'input.total', function(event){
        var Key = $(this).attr("id").replace(/[^0-9\,-]+/g,"").replace(',','.');
        var Total = $('#total'+Key).val();
        var Qtd = $('#qtd'+Key).val();
        vl_unt = Total/Qtd;
        console.log(vl_unt);
        // vl_unt=formCurrency.format(vl_unt).replace('R$','');
        $('#vl_unt'+Key).val(vl_unt);

        somaTotalItens();
    })
    $(document).on('blur', 'input', function(event){
        somaTotalItens();
        somaTotalFin();
    })

   /************* Calculo unt*********************** */
    $('.calculaUnt').on('change', function(event){
        var Total = $('#total').val();
        var Qtd = $('#qtd').val();
        var cub = $('#cub').val();


        Total = Total.replace(/[^0-9\,-]+/g,"").replace(',','.');
        Qtd = Qtd.replace(/[^0-9\,-]+/g,"").replace(',','.');
        cub = cub.replace(/[^0-9\,-]+/g,"").replace(',','.');

        vl_unt = Total/Qtd;
        custos_cub = Total/cub;

        // console.log(Total,Qtd,vl_unt)

        vl_unt=formCurrency.format(vl_unt).replace('R$','');
        custos_cub=formCub.format(custos_cub).replace('R$','');

        $('#custos_cub').val(custos_cub);
        $('#vl_unt').val(vl_unt);
        $('#custos_cub').val(custos_cub);
    })
   /************* Calculo total*********************** */
    $('.calculaTotal').on('change', function(event){
        var vl_unt = $('#vl_unt').val()
        var Qtd = $('#qtd').val();
        var cub = $('#cub').val();

        vl_unt = vl_unt.replace(/[^0-9\,-]+/g,"").replace(',','.');
        Qtd = Qtd.replace(/[^0-9\,-]+/g,"").replace(',','.');
        cub = cub.replace(/[^0-9\,-]+/g,"").replace(',','.');

        Total = vl_unt*Qtd;
        custos_cub = Total/cub;

        Total=formCurrency.format(Total).replace('R$','');
        custos_cub=formCub.format(custos_cub).replace('R$','');
        $('#total').val(Total);
        $('#custos_cub').val(custos_cub);

    })


    /*****************preenchendo campo dpl *************/
    $(document).on('blur', 'input.vencimento', function(event){
        var Key = $(this).attr("id").replace(/\D/g,'');
        var dataVcto =  $(this).val();
        var dataEmissao =  $(document).find('#dtEmissao').val();
        if(dataEmissao){
            const dataEmissaoObj = new Date(dataEmissao);
            const dataVctoObj = new Date(dataVcto);
            console.log(dataEmissaoObj<dataVctoObj)
            if(dataEmissaoObj>dataVctoObj){
                Swal({
                    title: 'Atenção!',
                    type: 'warning',
                    html:'Data de vencimento não pode ser menor que a data de emissão!',
                    timer:1000
                })
                $(this).focus();
            }
        }

        // duplicata sugerida (nota/posicao da parcela) so quando o campo da MESMA linha esta vazio: nao sobrescreve a do XML
        var nrNota = $(document).find('#nrNota').val();
        var $linhaFin = $(this).closest('.sectionFin');
        var $dplFin = $linhaFin.find('input[name="dpl[]"]');
        if(!$.trim($dplFin.val())){
            $dplFin.val(nrNota+'/'+($('#sectionFin .sectionFin').index($linhaFin)+1));
        }

    })

    /***************gravando BDI ***********************/
    $(this).on('change','input.markup', function(even){
        var markup = $(this).val();
        var id_altercaco = $(this).attr('id_altercaco');
        var dados= {
            'id_altercaco' :id_altercaco,
            'markup':markup
        }
        var type = 'PATCH';
        var route = '/projetos/atualizaBDI/'+id_altercaco;
        atualizaBDI(dados,type,route);
    })

    /***************gravando imposto ***********************/
    $(this).on('change','input.imposto', function(even){
        var imposto = $(this).val();
        var markup =  $(this).attr('markup');

        var id_altercaco = $(this).attr('id_altercaco');
        var dados= {
            'id_altercaco' :id_altercaco,
            'imposto':imposto,
            'markup' :markup
        }
        var type = 'PATCH';
        var route = '/projetos/atualizaImposto/'+id_altercaco;
        atualizaImposto(dados,type,route);
    })


    /***************gravando cobraCliente ***********************/
    $(this).on('click','input.gera_fatura', function(even){
        var id_altercaco = $(this).attr('id_altercaco');
        var gera_fatura = 'N';
        var markup = $(this).parent().parent().find('.markup').val();
        var imposto = $(this).parent().parent().find('.imposto').val();

        if(markup==''){markup=0;};
        if(imposto==''){imposto=0;};
        if( $(this).is(':checked') ){gera_fatura = 'S';};
        var dados= {
            'id_altercaco' :id_altercaco,
            'gera_fatura':gera_fatura,
            'markup':markup,
            'imposto':imposto
        }
        var type = 'PATCH';
        var route = '/projetos/atualizaCobraCli/'+id_altercaco;
        atualizaBDI(dados,type,route);


    })

    /***************Altera o Status  ***********************/
    $(this).on('change','select.status', function(even){
        var id_altercaco = $(this).attr('id_altercaco');
        var status = $(this).val()
        var dados= {
            'id_altercaco' :id_altercaco,
            'status':status
        }


        var type = 'PATCH';
        var route = '/projetos/atualizaStatus/'+id_altercaco;
        atualizaStatus(dados,type,route);

    })


    /***************gravando geraFinanceiro ***********************/
    $(this).on('click','input.geraFinanceiro', function(even){
        var id_altercaco = $(this).val();
        var geraFinanceiro = 'N';
        if( $(this).is(':checked') ){geraFinanceiro = 'S';};
        var dados= {
            'id_altercaco' :id_altercaco,
            'geraFinanceiro':geraFinanceiro
        }

        var type = 'PATCH';
        var route = '/projetos/atualizaGeraFinanceiro/'+id_altercaco;
        atualizaBDI(dados,type,route);
        atualizaSaldoCusto();
    })


    /**********************gravar custo com ajax **************************************************/
    $(document).on('submit', 'form#cadastro-custo', function(event){
        event.preventDefault()
        var route = $(this).find('input#route').val();
        var type = $(this).find('input#type').val();


        var produto         = $(this).find('select#produto').val();
        var descricao       = $(this).find('select#produto  option:selected').text();
        var qtd             = $(this).find('input#qtd').val();
        var und             = $(this).find('input#und').val();
        var vl_unt          = $(this).find('input#vl_unt').val();
        var total           = $(this).find('input#total').val();
        var custos_cub      = $(this).find('input#custos_cub').val();
        var data            = $(this).find('input#data').val();

        vl_unt = vl_unt.replace(/[^0-9\,-]+/g,"").replace(',','.');
        total = total.replace(/[^0-9\,-]+/g,"").replace(',','.');
        qtd = qtd.replace(/[^0-9\,-]+/g,"").replace(',','.');
        custos_cub = custos_cub.replace(/[^0-9\,-]+/g,"").replace(',','.');


        var idProjeto       = $(this).find('input#idProjetos').val();
        var idAlteracao     = $(this).find('input#idAlteracao').val();
        var idCusto         = $(this).find('input#idCusto').val();

        var cliente         = $(this).find('input#filtroCliente').val();
        var centroCusto     = $(this).find('input#filtroCentroCusto').val();
        var nr              = $(this).find('input#filtroNr').val();

        if(!produto || !qtd || !vl_unt || !total){
            Swal({
                title: 'Preencha todos os campos obrigatório',
                type: 'error',
                timer:3000
            })
        }else{
            var dados= {
                'produto' :produto,
                'descricao' :descricao,
                'qtd':qtd,
                'und':und,
                'vl_unt':vl_unt,
                'total':total,
                'cliente':cliente,
                'centroCusto':centroCusto,
                'nr':nr,
                'idAlteracao':idAlteracao,
                'custos_cub':custos_cub,
                'data':data
            }
            cadastrarAlteracaoCusto(dados,route,type,idProjeto,idAlteracao,idCusto);

        }
    })

/**********************gravar financeiro alteracao com ajax **************************************************/
    $(document).on('submit', 'form#cadastro-financeiro-alteracao', function(event){
        event.preventDefault()
        var route = $(this).find('input#route').val();
        var type = $(this).find('input#type').val();

        var fornecedor    			= $(this).find('input#codCli').val();
        var nrNota         			= $(this).find('input#nrNota').val();
        var dtEmissao         		= $(this).find('input#dtEmissao').val();
        var dtChegada         		= $(this).find('input#dtEmissao').val();
        var Ca         				= $(this).find('input#Ca').val();
        var Conta      				= $(this).find('select#Conta').val();
        var	vlrTotalNf				= $(this).find('input#total_geral_fin').val();
        var vlrTotalFin             = $(this).find('div#total-geral-div-fin').html();
        var	obsDpl                  = $(this).find('#obsDpl').val();
        var	Status                  = $(this).find('#Status').val();

        if(!vlrTotalNf){vlrTotalNf=0;};
        if(!vlrTotalFin){vlrTotalFin=0;};

        vlrTotalNf = vlrTotalNf.replace(/[^0-9\,-]+/g,"").replace(',','.');
        vlrTotalFin = vlrTotalFin.replace(/[^0-9\,-]+/g,"").replace(',','.');


        /**********************  financeiro ****************************************************/
            var vencimento=[];
            $(this).find('input[name="vencimento[]"]').each(function(index){
                vencimento.push($(this).val());
            })
            var dpl=[];
            $(this).find('input[name="dpl[]"]').each(function(index){
                dpl.push($(this).val());
            })
            var valorDpl=[];
            $(this).find('input[name="valorDpl[]"]').each(function(index){
                valorDpl.push($(this).val());
            })
            var obsDpl=[];
            if(obsDpl){
                var obsDpl=[];
                $(this).find('textarea[name="obsDpl[]"]').each(function(index){
                    obsDpl.push($(this).val());
                })
            }

            vlrTotalFin = parseInt(vlrTotalFin);
            vlrTotalNf = parseInt(vlrTotalNf);

            if(vlrTotalFin!=vlrTotalNf){
                    Swal({
                        title: 'Valor das parcelas difere do valor a ser cobrado',
                        type: 'error',
                        timer:3000
                    })
            }else{
                if(!fornecedor || !nrNota || !dtEmissao || !dtChegada || !Ca || !Conta || !vlrTotalNf || !vencimento || !dpl || !valorDpl){
                    Swal({
                        title: 'Preencha todos os campos obrigatório',
                        type: 'error',
                        timer:3000
                    })
                }else{
                    var dados= {
                        'fornecedor'    : fornecedor
                        ,'nrNota'       : nrNota
                        ,'dtEmissao'    : dtEmissao
                        ,'dtChegada'    : dtChegada
                        ,'Ca'         	: Ca
                        ,'Conta'        : Conta
                        ,'vlrTotalNf'	: vlrTotalNf
                        ,'vencimento'   : vencimento
                        ,'dpl'          : dpl
                        ,'valorDpl'     : valorDpl
                        ,'obsDpl'       : obsDpl
                        ,'Status'       : Status
                    }
                    cadastrarFinanceiroAlteracao(dados,route,type,Status);
                }
            }
    })

/*******************copiar alteracao *********************************************/
    $(document).on('click','button#copiarAlteracao',function(event){
        var nrAlteracao=$('input#nrAlteracao').val();
        var idProjeto  =$('input#idProjeto').val();
        var route = '/projetos/copiar';
        var type = 'post';
        var dados= {
            'nrAlteracao'   : nrAlteracao
            ,'idProjeto'    : idProjeto
        }
        copiarAlteracao(dados,route,type);
    })

/*******************copiar custo alteracao *********************************************/
    $(document).on('click','button#copiarCustos',function(event){
        var nrAlteracao=$('input#nrAlteracao').val();
        var idProjeto  =$('input#idProjeto').val();
        var idAlteracao=$('input#idAlteracao').val();
        var route = '/projetos/copiarCusto';
        var type = 'post';
        var dados= {
            'nrAlteracao'   : nrAlteracao
            ,'idProjeto'    : idProjeto
            ,'idAlteracao'  : idAlteracao
        }
        copiarAlteracao(dados,route,type);
    })

/*******************imprimir autorizacao *********************************************/
    $(document).on('click','button#btn-autorizacao',function(event){
        var dataI=$('input#dataI').val();
        var dataF=$('input#dataF').val();
        var notas=$('input#notas').val();
        var route = url+'/nfc/autorizacaoPdfData/'+dataI+'/'+dataF+'/'+notas;
        window.open(route, '_blank');
        // imprimeAutorizacao(dados,route,type);
    })

/*******************localiza und************************************************* */
$(document).on('keyup','input.UndNota',function(event){
    var Key = $(this).attr("id").replace(/\D/g, '');
    var undId = $(this).val();
    var ProdutoId = $(document).find('#Produto'+Key).val();
    var qtdEstoque = $(document).find('#qtd'+Key).val();

    $(document).find('#UndorigemModal').val( $(this).attr("id") );
    $(document).find('#UndkeyModal').val(Key);
    $(document).find('#undIdmodal').val(undId);
    $(document).find('#UndProdutoId_modal').val(ProdutoId);

    var keyCode = event.keyCode || event.which;
    if (keyCode === 113)
    {
        $('#modalProcUndNota').modal('show');

        var dados = {
            'ProdutoId' : ProdutoId
        }
        BuscaUndNota(dados);
    }else if (keyCode === 45 && qtdEstoque <=0){
        $(document).find('#conversaoProdutoId').val(ProdutoId);
        $(document).find('#conversaoundId').val(undId);
        $('#modalConversao').modal('show');
        $(document).find('#conversaoundId').focus();
    }

    $(document).on('click', 'button.selecionaUnd', function(event){
        var und = $(this).val();
        var undIdNota = $(this).attr('undId');
        var fatorUnd = $(this).attr('fatorUnd');
        var operadorUnd = $(this).attr('operadorUnd');
        var origem = $(document).find('#UndorigemModal').val();
        $('#'+origem).attr('idUndNota',undIdNota);
        $('#'+origem).attr('fatorUnd',fatorUnd);
        $('#'+origem).attr('operadorUnd',operadorUnd);
        $('#'+origem).val(und)
        $('#modalProcUndNota').modal('hide');
        $(document).find('#qtdXml'+Key).focus();
    })

})

/*******************modal cadastro produto************************************************* */
$(document).on('keyup','input.Produto',function(event){
    var Key = $(this).attr("id").replace(/\D/g, '');
    var produto = $(document).find('#prodes'+Key).val()

    $(document).find('#descricaoModalCadastro').val(produto);
    $(document).find('#KeyModalCadastro').val(Key);

    var keyCode = event.keyCode || event.which;
    if(keyCode===45){// inert
        $('#modalProd').modal('toggle');
        $('#modalProd').modal('show');
    }

})
/*******************calcula conversao nota de entrada************************************************* */
$(document).on('click','#btnSalvaConversao',function(event){
    var Key = $(document).find('#UndkeyModal').val() || '';
    var id_prod = $(document).find('#conversaoProdutoId').val();
    var und = $(document).find('#conversaoundId').val();
    var fator = $(document).find('#fator').val();
    var operador = $(document).find('#operador').val();
    var route = '/nfc/conversaoPrdNf';
    var type = 'POST';
    var dados = {
        'id_prod'   : id_prod
        ,'und'      : und
        ,'fator'    : fator
        ,'operador' : operador
    }
    conversaoNfEntrada(dados,route,type,und,und,fator,operador,Key)
})


/*******************calcula qtd estoque nota de entrada************************************************* */
$(document).on('blur','input.qtdXml',function(event){
    var Key = $(this).attr("id").replace(/\D/g, '');
    // var qtdNf = parseFloat($(this).val().replaceAll('.','').replaceAll(',','.'));
    var qtdNf = ($(this).val());
    var fatorUnd = parseFloat($(document).find('#UndNota'+Key).attr('fatorund'));
    var operadorUnd = $(document).find('#UndNota'+Key).attr('operadorund');
    var qtd = 0;


    if(operadorUnd=='*'){
        qtd = parseFloat(qtdNf*fatorUnd)
    }else if(operadorUnd=='/'){
        qtd = parseFloat(qtdNf/fatorUnd)
    }else{
        return; // sem conversao definida: nao zera a quantidade de estoque digitada
    }
    // console.log(operadorUnd,qtdNf,fatorUnd,qtd)
    console.log(operadorUnd)


    return $(document).find('#qtd'+Key).val(qtd);

})

/*******************localiza produto************************************************* */
    $(document).on('keyup','input.Produto',function(event){
        var Key = $(this).attr("id").replace(/\D/g, '');

        var ProdutoId = $(this).val();
        var codfor = $(this).attr("codfor");
        var pro_cod_xml = $(this).attr("pro_cod_xml");

        $(document).find('#origemModal').val( $(this).attr("id") );
        $(document).find('#keyModal').val(Key);
        $(document).find('#ProdutoId_modal').val(ProdutoId);
        $(document).find('#codfor').val(codfor);
        $(document).find('#pro_cod_xml').val(pro_cod_xml);


        var keyCode = event.keyCode || event.which;
        if (keyCode === 113)
        {
            $(document).find('#ProDescModal').focus();
            $('#modalLocalizaProd').modal('toggle');
            $('#modalLocalizaProd').modal('show');
        }
    })

    $(document).on('keyup','input#ProDescModal',function(event){
        var produto = $(this).val();
        var dados = {
            'produto' : produto
        }
        var route = '/nfc/consultaProdutoModal'
        var type = 'POST'
        BuscaProduto(dados,route,type);
    })

    $(document).on('click', 'button.selecionaProduto', function(event){
        var codigo = $(this).val();
        var origem = $(document).find('#origemModal').val();
        var ProdutoId = codigo
        var Key = $(document).find('#keyModal').val();

        var ProdutoId_modal = $(document).find('#ProdutoId_modal').val();
        var codfor = $(document).find('#codfor').val();
        var pro_cod_xml = $(document).find('#pro_cod_xml').val();

        if(ProdutoId_modal=='error'){
            ConsultarProdutoFornecedor(ProdutoId,codfor,pro_cod_xml);
        }

        ConsultarProduto(ProdutoId,Key);


        $('#'+origem).val(codigo)
        $('#modalLocalizaProd').modal('hide');
        $(document).find('#UndNota'+Key).focus();

    })


    $('#apto').on('blur',function(event){
        var route = '/projetos/listaDiario';
        var type = 'POST'
        consultaDiario(route,type);
    })

    /**********************gravar Requisicao com ajax **************************************************/
    $(document).on('submit', 'form#cadastro-requisicao', function(event){
        event.preventDefault();
        var route = $(this).find('input#route').val();
        var type = $(this).find('input#type').val();

        var data            = $(this).find('input#data').val();
        var qtd             = $(this).find('input#qtd').val();
        var material        = $(this).find('select#material').val();
        var despesa         = $(this).find('select#despesa').val();
        var origem          = $(this).find('select#origem').val();
        var destino         = $(this).find('select#destino').val();


        if(!data || !qtd ){
            Swal({
                title: 'Preencha todos os campos obrigatório',
                type: 'error',
                timer:3000
            })
        }else{
            var dados= {
                'data'      : data
                ,'qtd'      : qtd
                ,'material' : material
                ,'despesa'  : despesa
                ,'origem'   : origem
                ,'destino'  : destino

            }
            cadastrarRequisicao(dados,route,type);

        }
    })

    /*********************verifica cnpj **************************/
    $(document).on('change','#fornecedor', function(){
        // (removido: alert(CodFor) referenciava variavel inexistente e lancava ReferenceError a cada troca de fornecedor)
        // verificaCnpj(CodFor);
    })


    /*********************serviçoObra **************************/
    $(document).on('click','#btnBuscaServicoObra', function(){
        origem = 'listar';
        servicoObra(origem);
    })
    /*********************serviçoObra **************************/
    $(document).on('click','#btnBuscaServiImprimir', function(){
        origem = 'imprimir';
        servicoObra(origem);
    })



        // /***********************gera qtd parcelas fiannceiro*******************************/
        // $(document).on('change','#qtd_parcelas', function(event){
        //     var nrNota = $(document).find('#nrNota').val();
        //     var qtd_parcelas = $(this).val();
        //     var valor_saldo = $(document).find('#valor_saldo').val();
        //     valor_saldo = parseFloat(valor_saldo.replaceAll('.','').replaceAll(',','.'));
        //     var vlr_parcela =valor_saldo/qtd_parcelas
        //     geraPercelasFinanceiro(qtd_parcelas,valor_saldo,vlr_parcela,nrNota)
        // })


        /*************************localizaNfDevolucao****************************************/
            $(document).on('click','.localizaNfDevolucao', function(event){
                let dtI = $(document).find('#dtI').val();
                let dtF = $(document).find('#dtF').val();
                let fornecedor = $(document).find('#forne').val();
                let Nota = $(document).find('#Nota').val();
                if(!Nota || !fornecedor){
                    Swal({
                        title: '"Fornecedor" e "Nota" são obrigatórios',
                        type: 'error',
                        timer:3000
                    })
                }else{
                    localizaNfDevolucao(dtI,dtF,fornecedor,Nota)
                }
            })

            $(document).on('change','.calcVlrDevItem', function(event){
                let somaValor = 0;
                let Key = $(this).attr("id").replace(/\D/g, '');
                let qtdDev = $(this).val();
                let untDev = $(this).attr('valUnt');
                let vlrDev = qtdDev*untDev;
                $(document).find('#vlrDev'+Key).val(vlrDev.toFixed(2));

                $('.soma-valor').each(function() {
                    if(!isNaN(parseFloat($(this).val()))){
                        somaValor += parseFloat($(this).val());
                    }
                })
                $(document).find('#somaValor').val(somaValor.toFixed(2));
            })
        /*************************devolverNfDevolucao****************************************/
            $(document).on('click','.devolverNfDevolucao', function(event){
                let qtdDev         =[];
                let nf_id          =[];
                let nfi_id         =[];
                let id             = '';
                let Nota_devolucao = $(document).find('#Nota_devolucao').val();
                let Data_devolucao =  $(document).find('#Data_devolucao').val();
                let somaValor      =  $(document).find('#somaValor').val();

                $(document).find('input[name="qtdDev[]"]').each(function(index){
                    qtdDev.push($(this).val());
                    id = $(this).attr('id');
                    id = parseInt(id.replace(/[^0-9]/g,''));
                    nfi_id.push(id);
                    nf_id.push($(this).attr('nf_id'));

                })

                let vlrDev=[];
                $(document).find('input[name="vlrDev[]"]').each(function(index){
                    vlrDev.push($(this).val());
                })
                let dados= {
                    'qtdDev'            : qtdDev
                    ,'nfi_id'           : nfi_id
                    ,'vlrDev'           : vlrDev
                    ,'nf_id'            : nf_id
                    ,'Nota_devolucao'   : Nota_devolucao
                    ,'Data_devolucao'   : Data_devolucao
                    ,'somaValor'        : somaValor
                }
                if(!Nota_devolucao || !Data_devolucao || !somaValor){
                    Swal({
                        title: '"Nr da nota","Data da Nota" e pelo ao menos um item tem que ter "Qtd Dev." são obrigatórios',
                        type: 'error',
                        timer:3000
                    })

                }else{
                    Swal({
                        title: 'Deseja Gerar Devolução?',
                        type: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: 'green',
                        cancelButtonColor: 'red',
                        cancelButtonText: 'Não',
                        confirmButtonText: 'Sim'
                    }).then((result) => {
                        if (result.value) {
                            devolverNfDevolucao(dados)
                        }
                    });
                }

            })

        /*************************localizaVeririfcaNfDevolucao****************************************/
            $(document).on('click','.localizaVeririfcaNfDevolucao', function(event){
                let forne = $(document).find('#forne').val();
                let Nota = $(document).find('#Nota').val();
                let dados= {
                    'forne'           : forne
                    ,'Nota'           : Nota
                }
                localizaVeririfcaNfDevolucao(dados)
            })

            $(document).on('click','.baixaDevolucao', function(event){
                let nf_id = $(this).attr('nf_id')
                let dados= {
                    'nf_id' : nf_id
                }
                Swal({
                    title: 'Deseja baixar o registro?',
                    type: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: 'green',
                    cancelButtonColor: 'red',
                    cancelButtonText: 'Não',
                    confirmButtonText: 'Sim'
                }).then((result) => {
                    if (result.value) {
                        $.ajax({
                            data : dados,
                            type : 'POST',
                            dataType : 'JSON',
                            url : url+'/nfc/baixarDevolucao',
                            success:function(){
                                let forne = $(document).find('#forne').val();
                                let Nota = $(document).find('#Nota').val();
                                let dados= {
                                    'forne'           : forne
                                    ,'Nota'           : Nota
                                }
                                localizaVeririfcaNfDevolucao(dados)
                            }
                        })
                    }
                });

            })




});
