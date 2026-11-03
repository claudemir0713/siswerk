(function iniciarDesfazerVenda(){
    'use strict';
    if(!window.jQuery){ window.setTimeout(iniciarDesfazerVenda,25); return; }
    var $ = window.jQuery;

    $(function(){
        var $overlay = $('#dvOverlay');
        if(!$overlay.length) return;
        var $texto = $('#dvTexto'), $confirmar = $('#dvConfirmar'), idAtual = null, ocupado = false;
        var rotaAnalisar = '/projetos/refazerFinanceiro/analisar', rotaConfirmar = '/projetos/refazerFinanceiro/confirmar';

        function esc(t){ return $('<div>').text(t == null ? '' : String(t)).html(); }
        function token(){ return $('meta[name="csrf-token"]').attr('content') || ''; }
        function post(rota, dados){
            return $.ajax({url: rota, type: 'POST', dataType: 'json', data: dados, headers: {'X-CSRF-TOKEN': token()}});
        }
        function msgErro(xhr){
            var j = xhr.responseJSON || {};
            return j.message || 'Falha de comunicação com o servidor. Tente novamente.';
        }
        function fechar(){ $overlay.removeClass('ativo').attr('aria-hidden','true'); idAtual = null; }
        function plural(n, s, p){ return n + ' ' + (n === 1 ? s : p); }
        function listaBloqueios(b){
            var li = b.slice(0, 25).map(function(x){ return '<li>'+esc(x)+'</li>'; }).join('');
            if(b.length > 25) li += '<li>... e mais '+(b.length-25)+' registro(s).</li>';
            return '<p style="text-align:left">Os registros abaixo impedem a operação. Nada foi excluído e a venda foi mantida.</p><ul class="dv-bloqueios">'+li+'</ul>';
        }

        function secao(titulo, linhas, vazio){
            var h = '<div class="dv-item dv-sec"><span><b>'+esc(titulo)+'</b></span><strong>'+linhas.length+'</strong></div>';
            if(!linhas.length) return h + '<div class="dv-item dv-sub"><span>'+esc(vazio)+'</span></div>';
            return h + linhas.map(function(l){ return '<div class="dv-item dv-sub"><span>'+esc(l[0])+'</span><strong>'+esc(l[1])+'</strong></div>'; }).join('');
        }
        function itens(p){
            var lanc = function(x){ return ['#'+x.n+' · NF '+x.nf+' · '+x.dpl+' · venc. '+x.venc, 'R$ '+x.valor]; };
            return secao('Entrada, reforços e parcelas (plano financeiro)', p.plano.map(lanc), 'Nenhum lançamento do plano.')
                 + secao('Lançamentos PMT-E e PMT-S', p.pmt.map(lanc), 'Nenhum lançamento de permuta.')
                 + secao('Permutas e bens recebidos', p.permutas.map(function(x){ return [x.codigo+' · '+x.bem, 'R$ '+x.valor]; }), 'Nenhuma permuta.');
        }
        // Consulta os vinculos reais (AJAX) antes de abrir o modal.
        $(document).on('click', '.unidades-refazer-financeiro', function(e){
            e.preventDefault();
            if(ocupado) return;
            var id = $(this).data('id');
            ocupado = true;
            Swal.fire({title: 'Verificando registros financeiros...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function(){ Swal.showLoading(); }});
            post(rotaAnalisar, {id: id}).done(function(r){
                if(r.bloqueado){
                    Swal.fire({type: 'error', title: 'Não é possível refazer o financeiro', width: 760, html: listaBloqueios(r.bloqueios)});
                    return;
                }
                Swal.close();
                idAtual = id;
                $('#dvUnidade').text(r.unidade.descricao);
                $('#dvCliente').text('Cliente: ' + r.unidade.cliente);
                $('#dvValor').text('R$ ' + r.unidade.valor);
                $('#dvItens').html(itens(r.previa));
                $texto.val(''); $confirmar.prop('disabled', true).text('Remover financeiro e permutas');
                $overlay.addClass('ativo').attr('aria-hidden','false');
                window.setTimeout(function(){ $texto.trigger('focus'); }, 50);
            }).fail(function(xhr){
                Swal.fire({type: 'error', title: 'Não foi possível consultar a venda', text: msgErro(xhr)});
            }).always(function(){ ocupado = false; });
        });

        $texto.on('input', function(){
            if(ocupado) return;
            $confirmar.prop('disabled', $.trim($texto.val()).toUpperCase() !== 'REFAZER');
        });
        $('#dvCancelar').on('click', function(){ if(!ocupado) fechar(); });
        $overlay.on('mousedown', function(e){ if(e.target === this && !ocupado) fechar(); });
        $(document).on('keydown', function(e){
            if(e.key === 'Escape' && $overlay.hasClass('ativo') && !ocupado && !$('.swal2-container').length) fechar();
        });

        $confirmar.on('click', function(){
            if(ocupado || !idAtual || $.trim($texto.val()).toUpperCase() !== 'REFAZER') return;
            ocupado = true;
            $confirmar.prop('disabled', true).text('Processando...');
            post(rotaConfirmar, {id: idAtual, confirmacao: 'REFAZER'}).done(function(r){
                fechar(); // modal e backdrop fechados antes do Swal de sucesso
                Swal.fire({type: 'success', title: 'Financeiro removido', text: r.message}).then(function(){ window.location.reload(); });
            }).fail(function(xhr){
                var j = xhr.responseJSON || {};
                fechar();
                if(j.bloqueado && j.bloqueios){
                    Swal.fire({type: 'error', title: 'Não é possível refazer o financeiro', width: 760, html: listaBloqueios(j.bloqueios)});
                } else {
                    Swal.fire({type: 'error', title: 'Não foi possível refazer o financeiro', text: msgErro(xhr)});
                }
            }).always(function(){ ocupado = false; });
        });
    });
})();
