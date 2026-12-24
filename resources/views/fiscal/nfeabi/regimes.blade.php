@extends('layouts.model')

@section('content')
{{-- também abre dentro de janela (iframe): sem barra superior e sem menu --}}
<script>if (window.self !== window.top) document.documentElement.classList.add('nfe-janela');</script>
<div class="container-fluid py-3 nfe-page">
    <div class="nfe-topo">
        <div class="nfe-topo-icone"><span class="fas fa-percentage"></span></div>
        <div class="nfe-topo-texto">
            <small>NF-e ABI</small>
            <h4>Regimes do IBS/CBS</h4>
            <div class="nfe-topo-sub">Usados nos pagamentos das parcelas. Cada empreendimento escolhe o seu no cadastro (Centro de Atividade).</div>
        </div>
        <button type="button" class="btn nfe-btn-topo" id="regime-novo"><span class="fas fa-plus mr-1"></span> Novo regime</button>
    </div>

    <section class="nfe-card">
        <div id="regimes-lista" data-url="{{ route('nfeabi.regimes') }}">@include('fiscal.nfeabi._regimesLista')</div>
        <div class="nfe-aviso mt-3 mb-0"><span class="fas fa-info-circle"></span>
            <div><b>Alíquotas com redução</b>: usa as alíquotas de referência da Configuração com o percentual de redução (regime regular: 50%, CST 200 / 200046).<br>
                <b>Percentual sobre o recebido</b>: o percentual incide sobre o valor recebido e é dividido entre IBS estadual, IBS municipal e CBS na proporção das alíquotas de referência (RET: 2,08%, CST 221 / 221002).<br>
                Confirme códigos e percentuais com o contador. Regime em uso não é apagado: desmarque <b>Ativo</b> para tirá-lo da lista.</div>
        </div>
    </section>
</div>

<div class="modal fade" id="regime-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <form class="modal-content nfe-page" id="regime-form" autocomplete="off">
            @csrf
            <input type="hidden" name="id">
            <div class="modal-header"><h5 class="modal-title">Regime do IBS/CBS</h5><button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button></div>
            <div class="modal-body">
                <div class="row">
                    <div class="form-group col-12"><label for="regime-nome">Nome</label><input class="form-control" id="regime-nome" name="nome" maxlength="80" required placeholder="Ex.: RET – 2,08% do recebido"></div>
                    <div class="form-group col-md-3"><label for="regime-cst">CST</label><input class="form-control" id="regime-cst" name="cst" inputmode="numeric" maxlength="3" required placeholder="3 números"></div>
                    <div class="form-group col-md-3"><label for="regime-cclass">cClassTrib</label><input class="form-control" id="regime-cclass" name="cclasstrib" inputmode="numeric" maxlength="6" required placeholder="6 números"></div>
                    <div class="form-group col-md-6"><label for="regime-calculo">Cálculo</label>
                        <select class="form-control" id="regime-calculo" name="calculo">
                            <option value="reducao">Alíquotas com redução</option>
                            <option value="fixa">Percentual sobre o recebido</option>
                        </select>
                    </div>
                    <div class="form-group col-md-4"><label for="regime-percentual" id="regime-percentual-rotulo">Percentual</label>
                        <div class="input-group"><input class="form-control text-right" id="regime-percentual" name="percentual" inputmode="decimal" maxlength="12" required><div class="input-group-append"><span class="input-group-text">%</span></div></div>
                    </div>
                    <div class="form-group col-md-8 d-flex align-items-end">
                        <label class="mr-4 mb-2 nfe-check"><input type="checkbox" name="redutores" value="1"> Descontar redutores de ajuste e social</label>
                        <label class="mb-2 nfe-check"><input type="checkbox" name="ativo" value="1" checked> Ativo</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-dismiss="modal">Voltar</button><button type="submit" class="btn btn-success"><span class="fas fa-save mr-1"></span> Salvar regime</button></div>
        </form>
    </div>
</div>
@endsection

@include('fiscal.nfeabi._estilo')
@push('styles')
<style>
    #regime-modal.modal { z-index: 1310 !important; }
    body.regime-modal-aberto .modal-backdrop { z-index: 1300 !important; }
    #regime-modal .modal-content { background: #fff; border: 0; border-radius: 16px; }
</style>
@endpush

@push('scripts')
    <script>
        $(function () {
            // fora do conteúdo e acima da barra/menu do sistema: senão o fundo escuro cobre a janela
            var $modal = $('#regime-modal').appendTo('body'), $form = $('#regime-form'), $calc = $('#regime-calculo');
            $modal.on('show.bs.modal', function () { $('body').addClass('regime-modal-aberto'); }).on('hidden.bs.modal', function () { $('body').removeClass('regime-modal-aberto'); });
            $calc.chosen({ width: '100%', disable_search: true });
            function rotulo() { $('#regime-percentual-rotulo').text($calc.val() === 'fixa' ? 'Percentual sobre o recebido' : 'Redução das alíquotas'); }
            $calc.on('change', rotulo);
            function abrir(r) {
                $form[0].reset();
                $form.find('[name=id]').val(r ? r.id : '');
                $form.find('[name=nome]').val(r ? r.nome : '');
                $form.find('[name=cst]').val(r ? r.cst : '');
                $form.find('[name=cclasstrib]').val(r ? r.cclasstrib : '');
                $calc.val(r ? r.calculo : 'reducao').trigger('chosen:updated');
                $form.find('[name=percentual]').val(r ? String(parseFloat(r.percentual)).replace('.', ',') : '');
                $form.find('[name=redutores]').prop('checked', r ? !!+r.redutores : false);
                $form.find('[name=ativo]').prop('checked', r ? !!+r.ativo : true);
                rotulo();
                $modal.modal('show');
            }
            $('#regime-novo').on('click', function () { abrir(null); });
            $(document).on('click', '.nfeabi-regime-editar', function () { abrir($(this).data('regime')); });
            $modal.on('shown.bs.modal', function () { $('#regime-nome').trigger('focus'); });
            $form.on('submit', function (e) {
                e.preventDefault();
                Swal({ title: 'Salvando...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
                Swal.showLoading();
                $.ajax({ url: @json(route('nfeabi.regimes.salvar')), type: 'POST', data: $form.serialize(), dataType: 'json' })
                    .done(function (r) {
                        $.get($('#regimes-lista').data('url')).done(function (html) { $('#regimes-lista').html(html); });
                        $modal.modal('hide');
                        Swal({ toast: true, position: 'top-end', type: 'success', title: r.message, showConfirmButton: false, timer: 2500 });
                    })
                    .fail(function (x) { Swal({ title: 'Não salvou', text: (x.responseJSON && x.responseJSON.message) || 'Tente de novo.', type: 'warning' }); });
            });
        });
    </script>
@endpush
