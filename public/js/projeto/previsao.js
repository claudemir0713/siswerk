$(document).ready(function () {
    $(document).find('select').chosen();
    function colocaChosen(){
        $(document).find('select').chosen();
    }

    /**********************gravar ca com ajax **************************************************/
    $(document).on('submit', 'form#cadastro-previsao', function(event){
        event.preventDefault()
        var route           = $(this).find('input#route').val();
        var type            = $(this).find('input#type').val();
        var origem          = $(this).find('input#origem').val();

        var Tipo            = $(this).find('#Tipo').val();
        var CodCa           = $(this).find('#CodCa').val();
        var CodConta        = $(this).find('#CodConta').val();
        var parcelas        = $(this).find('#parcelas').val();
        var DataVencBaixa   = $(this).find('#DataVencBaixa').val();
        var ValorVenc       = $(this).find('#ValorVenc').val();
        var Obs             = $(this).find('#Obs').val();
        var html            =''

        if(!Tipo || !CodCa || !CodConta || !DataVencBaixa || !ValorVenc || ValorVenc==0){
            html+='<b>Os Campos:</b><br>'
            if(!Tipo){html+='Tipo, '}
            if(!CodCa){html+='Centro Atividade, '}
            if(!CodConta){html+='Conta, '}
            if(!DataVencBaixa){html+='Vencimento, s'}
            if(!ValorVenc || ValorVenc==0){html+='Valor <br>'}
            html+='Devem ser informados!!'
            Swal({
                title: 'Atenção',
                type: 'error',
                html: html,
                timer:3000
            })
        }else{
            var dados= {
                'CodCa'         : CodCa
                ,'CodConta' 	: CodConta
                ,'Tipo'         : Tipo
                ,'parcelas'     : parcelas
                ,'DataVencBaixa': DataVencBaixa
                ,'ValorVenc'    : ValorVenc
                ,'Obs'          : Obs
            }
            cadastrar(dados,route,type,origem);
        }
    })

    /************************deletar selecionados************************************/
        $(document).on('click','.deletarSelecionados',function(event){
            Swal({
                title: 'Deseja eliminar os registos selecionados?',
                type: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'green',
                cancelButtonColor: 'red',
                cancelButtonText: 'Não',
                confirmButtonText: 'Sim'
            }).then((result) => {
                if (result.value) {
                    var N=[];
                    $('.checkboxVlr:checked').each(function(){
                        N.push($(this).attr('n'));
                    });
                    let dados ={'N' : N}
                    let route = '/previsao/destroyVario'
                    let type = 'POST'
                    let origem = 'previsao'
                    cadastrar(dados,route,type,origem)
                }
            });
        })


    // Marcar/desmarcar tudo ao clicar no checkbox mestre
        $('#checkAll').on('change', function () {
            const marcado = this.checked;
            $('.checkboxVlr:enabled').prop('checked', marcado).trigger('change');
        })

})
