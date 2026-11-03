{{-- Lista de notas carimbadas, com corrigir/excluir. Usada no lote e na consulta geral. --}}
<div class="table-responsive">
    <table class="table table-bordered table-sm table-striped fonte-10">
        <thead class="thead-light">
            <tr>
                <th>Data</th>
                <th>Obra</th>
                <th>Nota</th>
                @foreach (\App\Models\carimbo_nota::ITENS as $rotulo)
                    <th class="text-center">{{ $rotulo }}</th>
                @endforeach
                @if ($mostrarLote)<th>Lote</th>@endif
                <th>Ação</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($notas as $nota)
                <tr>
                    <td>{{ $nota->data_carimbo->format('d/m/Y') }}</td>
                    <td>{{ $nota->obra }}</td>
                    <td>{{ $nota->nome_original }}</td>
                    @foreach (array_keys(\App\Models\carimbo_nota::ITENS) as $item)
                        <td class="text-center">
                            <strong class="{{ $nota->$item === 'NC' ? 'text-danger' : 'text-success' }}">{{ $nota->$item }}</strong>
                            @if ($nota->{$item . '_obs'})<div class="text-muted small text-left">{{ $nota->{$item . '_obs'} }}</div>@endif
                        </td>
                    @endforeach
                    @if ($mostrarLote)<td><a href="{{ route('carimbo.show', $nota->lote_id) }}">{{ $nota->lote_id }}</a></td>@endif
                    <td class="text-nowrap">
                        <a href="{{ route('carimbo.arquivo', [$nota->id, 'carimbada']) }}" target="_blank" class="btn btn-primary btn-sm">Carimbada</a>
                        <a href="{{ route('carimbo.arquivo', [$nota->id, 'original']) }}" target="_blank" class="btn btn-outline-secondary btn-sm">Original</a>
                        <button type="button" class="btn btn-outline-warning btn-sm carimbo-editar"
                            data-url="{{ route('carimbo.update', $nota->id) }}"
                            data-nota="{{ json_encode([
                                'nome' => $nota->nome_original, 'ca_cod' => $nota->ca_cod, 'data_carimbo' => $nota->data_carimbo->format('Y-m-d'),
                                'quantidade' => $nota->quantidade, 'quantidade_obs' => $nota->quantidade_obs,
                                'nota' => $nota->nota, 'nota_obs' => $nota->nota_obs,
                                'qualidade' => $nota->qualidade, 'qualidade_obs' => $nota->qualidade_obs,
                            ]) }}">Corrigir</button>
                        <button type="button" class="btn btn-outline-danger btn-sm carimbo-excluir"
                            data-url="{{ route('carimbo.destroy', $nota->id) }}" data-nome="{{ $nota->nome_original }}"><i class="fas fa-trash"></i></button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $mostrarLote ? 8 : 7 }}" class="text-center text-muted">Nenhuma nota encontrada.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

{{-- schmitt-managed-modal: o layout so empilha acima do fundo escuro os modais com esta classe --}}
<div class="modal fade schmitt-managed-modal" id="modal-corrigir" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content fonte-10" id="form-corrigir">
            <div class="modal-header">
                <h5 class="modal-title">Corrigir carimbo</h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <p class="font-weight-bold" id="corrigir-nome"></p>
                <div class="row">
                    <div class="form-group col-7">Obra:
                        <select name="ca_cod" class="form-control fonte-10" required>
                            @foreach ($obras as $obra)
                                <option value="{{ $obra->Cod }}">{{ $obra->Ca }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-5">Data:<input type="date" name="data_carimbo" class="form-control fonte-10" required></div>
                </div>
                @foreach (\App\Models\carimbo_nota::ITENS as $item => $rotulo)
                    <div class="form-group">{{ $rotulo }}:
                        <div class="input-group input-group-sm">
                            <div class="input-group-prepend">
                                <select name="{{ $item }}" class="form-control form-control-sm fonte-10 sem-chosen">
                                    <option value="C">C</option>
                                    <option value="NC">NC</option>
                                </select>
                            </div>
                            <input type="text" name="{{ $item }}_obs" class="form-control fonte-10" maxlength="120" placeholder="Observação">
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success btn-sm">Salvar e carimbar de novo</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const TOKEN = document.querySelector('meta[name="csrf-token"]').content;
    const form = document.getElementById('form-corrigir');
    let urlAtual = null;

    function post(url, dados) {
        return fetch(url, { method: 'POST', body: dados, headers: { 'X-CSRF-TOKEN': TOKEN, 'Accept': 'application/json' } })
            .then(r => r.json().catch(() => ({ success: false, message: 'Erro no servidor (' + r.status + ').' })));
    }

    document.querySelectorAll('.carimbo-editar').forEach(botao => botao.addEventListener('click', () => {
        const nota = JSON.parse(botao.dataset.nota);
        urlAtual = botao.dataset.url;
        document.getElementById('corrigir-nome').textContent = nota.nome;
        Object.keys(nota).forEach(campo => { if (form.elements[campo]) form.elements[campo].value = nota[campo] || ''; });
        $(form.elements['ca_cod']).trigger('chosen:updated');
        $('#modal-corrigir').modal('show');
    }));

    form.addEventListener('submit', async e => {
        e.preventDefault();
        const botao = form.querySelector('[type=submit]');
        botao.disabled = true;
        const r = await post(urlAtual, new FormData(form));
        botao.disabled = false;
        if (!r.success) {
            Swal.fire({ type: 'error', title: 'Erro', text: r.message || 'Não foi possível salvar.' });
            return;
        }
        window.location.reload();
    });

    document.querySelectorAll('.carimbo-excluir').forEach(botao => botao.addEventListener('click', async () => {
        const confirma = await Swal.fire({
            type: 'warning', title: 'Excluir nota?', text: botao.dataset.nome + ' (original e carimbada) será apagada do sistema.',
            showCancelButton: true, confirmButtonText: 'Excluir', cancelButtonText: 'Cancelar', confirmButtonColor: '#d33',
        });
        if (!confirma.value) return; // SweetAlert2 v7
        const r = await post(botao.dataset.url, new FormData());
        if (!r.success) {
            Swal.fire({ type: 'error', title: 'Erro', text: r.message || 'Não foi possível excluir.' });
            return;
        }
        window.location.reload();
    }));
})();
</script>
@endpush
