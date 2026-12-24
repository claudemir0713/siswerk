{{-- Dados para a nota fiscal (NF-e ABI) na própria tela do empreendimento; grava no mesmo "Salvar". Espera $ca (ou null na inclusão). --}}
@php
    $ca = $ca ?? null;
    $temRegime = \Illuminate\Support\Facades\Route::has('nfeabi.regimes.salvar');
    $valor = fn ($campo) => old($campo, $ca->{$campo} ?? '');
@endphp
<div class="ca-nota" id="ca-dados-nota" @if (($ca->tipo_ca ?? 'D') !== 'D') style="display:none" @endif>
    <div class="ca-nota-titulo">
        <span class="ca-nota-icone"><i class="fas fa-file-invoice"></i></span>
        <div><b>Dados para a nota fiscal</b><small>Usados na NF-e ABI das unidades deste empreendimento.</small></div>
    </div>

    <div class="ca-nota-grupo">Endereço fiscal e registro de imóveis</div>
    <div class="ca-grid">
        <div class="ca-field ca-col-2"><label>Número do endereço</label><input class="form-control" name="end_numero" maxlength="20" value="{{ $valor('end_numero') }}"></div>
        <div class="ca-field ca-col-3"><label>Código IBGE do município</label><input class="form-control" name="cod_municipio_ibge" maxlength="7" inputmode="numeric" value="{{ $valor('cod_municipio_ibge') }}"></div>
        <div class="ca-field ca-col-4"><label>Cartório de registro de imóveis</label><input class="form-control" name="cartorio_ri" maxlength="150" value="{{ $valor('cartorio_ri') }}"></div>
        <div class="ca-field ca-col-3"><label>Matrícula mãe</label><input class="form-control" name="matricula_mae" maxlength="40" value="{{ $valor('matricula_mae') }}"></div>
    </div>

    <div class="ca-nota-grupo">Terreno e obra</div>
    <div class="ca-grid">
        <div class="ca-field ca-col-4"><label>Inscrição imobiliária do terreno</label><input class="form-control" name="inscricao_imobiliaria" maxlength="60" value="{{ $valor('inscricao_imobiliaria') }}"></div>
        <div class="ca-field ca-col-4"><label>CIB do terreno</label><input class="form-control" name="cib" maxlength="20" value="{{ $valor('cib') }}"></div>
        <div class="ca-field ca-col-4"><label>CNO (cadastro da obra)</label><input class="form-control" name="cno" maxlength="20" value="{{ $valor('cno') }}"></div>
    </div>

    <div class="ca-nota-grupo">Venda e tributação</div>
    <div class="ca-grid">
        <div class="ca-field ca-col-4"><label>Venda por incorporação</label>
            <select class="form-control sem-chosen ca-nota-busca" name="indicador_incorporacao">
                <option value="">Escolha</option>
                @foreach ([1 => 'Sim, incorporação (na planta)', 2 => 'Sim, loteamento', 0 => 'Não'] as $codigo => $nome)
                    <option value="{{ $codigo }}" {{ (string) $valor('indicador_incorporacao') === (string) $codigo ? 'selected' : '' }}>{{ $nome }}</option>
                @endforeach
            </select>
        </div>
        <div class="ca-field ca-col-3"><label>Data do habite-se</label><input class="form-control" type="date" name="habite_se_data" value="{{ $valor('habite_se_data') }}"></div>
        @if ($temRegime)
        <div class="ca-field ca-col-5">
            <label class="ca-nota-rotulo"><span title="Usado nos pagamentos das parcelas na NF-e ABI">Regime do IBS/CBS</span> <span><a href="#" class="nota-regime-editar mr-3" style="display:none"><i class="fas fa-pen"></i> Editar</a><a href="#" class="nota-regime-abrir"><i class="fas fa-plus"></i> Novo regime</a></span></label>
            <select class="form-control sem-chosen ca-nota-busca" name="nfeabi_regime" id="nota-regime">
                <option value="">Não informado</option>
                @foreach (\App\Services\Nfeabi\NfeAbiService::regimes() as $codigo => $r)
                    <option value="{{ $codigo }}" {{ $valor('nfeabi_regime') === $codigo ? 'selected' : '' }}>{{ $r['nome'] }}</option>
                @endforeach
            </select>
        </div>
        @endif
    </div>
    <small class="d-block text-muted mt-2">O número do registro da incorporação é o campo "Incorporação", nos dados principais.</small>

    @if ($temRegime)
    {{-- cadastro rápido de regime: os campos não têm "name" para não irem junto com o empreendimento --}}
    <div class="nota-regime-novo" style="display:none">
        <div class="nota-regime-novo-titulo"><span class="nota-regime-titulo">Novo regime do IBS/CBS</span> <small>confirme códigos e percentual com o contador</small></div>
        <div class="ca-grid">
            <div class="ca-field ca-col-4"><label>Nome</label><input class="form-control" data-campo="nome" maxlength="80" placeholder="Ex.: RET – 2,08% do recebido"></div>
            <div class="ca-field ca-col-1"><label>CST</label><input class="form-control" data-campo="cst" inputmode="numeric" maxlength="3"></div>
            <div class="ca-field ca-col-2"><label>cClassTrib</label><input class="form-control" data-campo="cclasstrib" inputmode="numeric" maxlength="6"></div>
            <div class="ca-field ca-col-3"><label>Cálculo</label>
                <select class="form-control sem-chosen" data-campo="calculo">
                    <option value="reducao">Alíquotas com redução</option>
                    <option value="fixa">Percentual sobre o recebido</option>
                </select>
            </div>
            <div class="ca-field ca-col-2"><label>Percentual (%)</label><input class="form-control text-right" data-campo="percentual" inputmode="decimal" maxlength="12"></div>
        </div>
        <div class="d-flex flex-wrap align-items-center justify-content-between mt-3">
            <label class="mb-0 nota-regime-check"><input type="checkbox" data-campo="redutores" value="1"> Descontar redutores de ajuste e social</label>
            <div>
                <button type="button" class="ca-btn ca-btn-light nota-regime-cancelar">Cancelar</button>
                <button type="button" class="ca-btn ca-btn-primary nota-regime-salvar" data-url="{{ route('nfeabi.regimes.salvar') }}"><i class="fas fa-save"></i> Salvar regime</button>
            </div>
        </div>
    </div>
    @endif
</div>
@push('styles')
<style>
    .ca-nota { margin-top: 22px; padding-top: 18px; border-top: 1px solid #e6edf3; }
    .ca-nota-titulo { display: flex; align-items: center; gap: 12px; margin-bottom: 6px; }
    .ca-nota-titulo b { display: block; font-size: 16px; color: #1b2b3d; }
    .ca-nota-titulo small { display: block; color: #6f7f90; }
    .ca-nota-icone { width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; border-radius: 10px; background: #e8f8f8; color: #0f8f8c; }
    .ca-nota-grupo { margin: 16px 0 8px; font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #6f7f90; }
    .ca-nota .ca-field label.ca-nota-rotulo { display: flex !important; justify-content: space-between; align-items: center; }
    .ca-nota-rotulo a { font-weight: 600; font-size: 12.5px; }
    .nota-regime-novo { margin-top: 14px; padding: 14px 16px; border: 1px dashed #9bc2e0; border-radius: 12px; background: #f5faff; }
    .nota-regime-novo-titulo { margin-bottom: 10px; font-weight: 700; color: #1b2b3d; }
    .nota-regime-novo-titulo small { margin-left: 6px; font-weight: 400; color: #6f7f90; }
    .nota-regime-check { font-weight: 600; }
</style>
@endpush
@push('scripts')
<script>
    $(function () {
        var $bloco = $('#ca-dados-nota'), $novo = $bloco.find('.nota-regime-novo');
        // regimes cadastrados (para o "Editar"); editando = código do regime aberto, ou null no cadastro novo
        var regimes = @json($temRegime ? (object) \App\Services\Nfeabi\NfeAbiService::regimes(true) : (object) []), editando = null;
        function preencher(r) {
            $novo.find('[data-campo="nome"]').val(r ? r.nome : '');
            $novo.find('[data-campo="cst"]').val(r ? r.cst : '');
            $novo.find('[data-campo="cclasstrib"]').val(r ? r.cclass : '');
            $novo.find('[data-campo="calculo"]').val(r ? r.calculo : 'reducao');
            $novo.find('[data-campo="percentual"]').val(r ? String(r.percentual).replace('.', ',') : '');
            $novo.find('[data-campo="redutores"]').prop('checked', !!(r && r.redutores));
            $novo.find('.nota-regime-titulo').text(r ? 'Alterar regime do IBS/CBS' : 'Novo regime do IBS/CBS');
        }
        function mostrarEditar() { $bloco.find('.nota-regime-editar').toggle(!!regimes[$('#nota-regime').val()]); }
        $('#nota-regime').on('change', function () {
            mostrarEditar();
            if (editando) { editando = null; $novo.slideUp(150); }
        });
        mostrarEditar();
        $bloco.on('click', '.nota-regime-editar', function (e) {
            e.preventDefault();
            editando = $('#nota-regime').val();
            preencher(regimes[editando]);
            $novo.slideDown(150).find('[data-campo="nome"]').trigger('focus');
        });
        $bloco.find('select.ca-nota-busca').chosen({ search_contains: true, width: '100%', no_results_text: 'Nada encontrado para' });
        // só empreendimento tem nota: centro de atividade comum não mostra o bloco
        $(document).on('change', '[name="tipo_ca"]', function () { $bloco.toggle(this.value === 'D'); });
        $bloco.on('click', '.nota-regime-abrir', function (e) {
            e.preventDefault();
            editando = null;
            preencher(null);
            $novo.slideDown(150).find('[data-campo="nome"]').trigger('focus');
        });
        $bloco.on('click', '.nota-regime-cancelar', function () { $novo.slideUp(150); });
        // Enter no cadastro rápido salva o regime, não o empreendimento
        $novo.on('keydown', 'input', function (e) { if (e.which === 13) { e.preventDefault(); e.stopPropagation(); $novo.find('.nota-regime-salvar').trigger('click'); } });
        $bloco.on('click', '.nota-regime-salvar', function () {
            var dados = { _token: '{{ csrf_token() }}', ativo: 1 }, atual = editando ? regimes[editando] : null, url = $(this).data('url');
            if (atual) { dados.id = atual.id; if (!atual.ativo) delete dados.ativo; }
            $novo.find('[data-campo]').each(function () {
                var $c = $(this);
                if ($c.is(':checkbox')) { if (this.checked) dados[$c.data('campo')] = 1; } else dados[$c.data('campo')] = $.trim($c.val());
            });
            Swal({ title: 'Salvando o regime...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
            Swal.showLoading();
            $.ajax({ url: url, type: 'POST', data: dados, dataType: 'json' })
                .done(function (r) {
                    regimes[r.codigo] = { id: r.id, nome: r.nome, cst: dados.cst, cclass: dados.cclasstrib, calculo: dados.calculo,
                        percentual: parseFloat(String(dados.percentual).replace(/\./g, '').replace(',', '.')), redutores: !!dados.redutores, ativo: !!dados.ativo };
                    if (atual) $('#nota-regime option[value="' + r.codigo + '"]').text(r.nome);
                    else $('#nota-regime').append(new Option(r.nome, r.codigo));
                    $('#nota-regime').val(r.codigo).trigger('chosen:updated');
                    editando = null;
                    mostrarEditar();
                    $novo.slideUp(150);
                    Swal(atual
                        ? { title: 'Regime alterado', text: 'Vale para todos os empreendimentos com este regime, nos próximos envios.', type: 'success' }
                        : { title: 'Regime cadastrado', text: 'Já ficou escolhido. Clique em "Salvar" para gravar no empreendimento.', type: 'success' });
                })
                .fail(function (x) { Swal({ title: 'Não salvou', text: (x.responseJSON && x.responseJSON.message) || 'Tente de novo.', type: 'warning' }); });
        });
    });
</script>
@endpush
