$(document).ready(function () {
    $(document).find('select').chosen();
    function colocaChosen(){
        $(document).find('select').chosen();
    }

    /**********************gravar ca com ajax **************************************************/

    $(document).on('submit', 'form#cadastro-pedido', function (event) {
        event.preventDefault();
        let form = $(this);

        let route = form.find('input#route').val();
        let type = form.find('input#type').val();
        let origem = 'pedido';

        let fornecedor_id = form.find('#fornecedor_id').val();
        let id_centro_custo = form.find('#id_centro_custo').val();
        let id_conta = form.find('#id_conta').val();

        let nr_pedido = form.find('#nr_pedido').val();
        let obra = form.find('#obra').val();
        let etapa = form.find('#etapa').val();

        let data_pedido = form.find('#data_pedido').val();
        let data_entrega = form.find('#data_entrega').val();
        let status = form.find('#status').val();
        let cond_pgto = form.find('#cond_pgto').val();
        let obs = form.find('#obs').val();

        let total = (form.find('#total').val());

        let itens = [];

        $('#tabela-itens-pedido tbody tr').each(function () {
            let linha = $(this);

            let descricao = linha.find('input[name*="[descricao]"]').val();

            if (!descricao) {
                return;
            }

            let und = linha.find('input[name*="[und]"]').val();

            let quantidade = (
                linha.find('input[name*="[quantidade]"]').val()
            );

            let valor_unitario = (
                linha.find('input[name*="[valor_unitario]"]').val()
            );

            let valor_total = (
                linha.find('input[name*="[valor_total]"]').val()
            );

            itens.push({
                descricao: descricao,
                und: und,
                quantidade: quantidade,
                valor_unitario: valor_unitario,
                valor_total: valor_total
            });
        });

        if (!nr_pedido) {
            Swal({
                title: 'Número do pedido obrigatório',
                text: 'Informe ou carregue o número do pedido pela planilha.',
                type: 'error',
                timer: 3000
            });

            return false;
        }

        if (itens.length === 0) {
            Swal({
                title: 'Nenhum item carregado',
                text: 'Selecione uma planilha válida antes de salvar o pedido.',
                type: 'error',
                timer: 3000
            });

            return false;
        }

        let dados = {
            fornecedor_id: fornecedor_id,
            id_centro_custo: id_centro_custo,
            id_conta: id_conta,

            nr_pedido: nr_pedido,
            obra: obra,
            etapa: etapa,

            data_pedido: data_pedido,
            data_entrega: data_entrega,
            status: status,
            cond_pgto: cond_pgto,
            total: total,
            obs: obs,

            itens: itens
        };

        Swal({
            title: 'Salvar pedido?',
            text: 'Confirma salvar o pedido importado com ' + itens.length + ' item(ns)?',
            type: 'question',
            showCancelButton: true,
            confirmButtonText: 'Sim, salvar',
            cancelButtonText: 'Cancelar'
        }).then(function (result) {
            if (result.value) {
                cadastrar(dados, route, type, origem);
            }
        });
    });

    function converterNumeroBR(valor) {
        if (valor === null || valor === undefined || valor === '') {
            return 0;
        }

        valor = String(valor).trim();

        valor = valor.replace(/\./g, '');
        valor = valor.replace(',', '.');

        let numero = parseFloat(valor);

        if (isNaN(numero)) {
            return 0;
        }

        return numero;
    }

})
