@extends('layouts.model')
@push('styles')
<style>
    .carimbo-drop { border: 2px dashed #9aa5b1; border-radius: 6px; padding: 28px; text-align: center; color: #52606d; cursor: pointer; background: #fafbfc; }
    .carimbo-drop.ativo { border-color: #2f80ed; background: #eef5ff; }
    .carimbo-assinatura { height: 48px; max-width: 160px; object-fit: contain; border: 1px solid #e4e7eb; background: #fff; }
    #notas td { vertical-align: middle; }
    #notas .item { min-width: 150px; }
    #notas .item .btn-group .btn { padding: 1px 10px; }
    #notas .item input { margin-top: 3px; }
    #notas tr.ok { background: #e9f7ef; }
    #notas tr.erro { background: #fdecea; }
</style>
@endpush
@section('content')
<div class="row">
    <div class="col-md-8"><h3><i class="fas fa-stamp"></i> Carimbar notas fiscais</h3></div>
    <div class="col-md-4 text-right"><a href="{{ route('carimbo.index') }}" class="btn btn-secondary btn-sm">Voltar</a></div>
</div>
<hr>

<div class="card card-body fonte-10 mb-3">
    <div class="row align-items-end">
        <div class="form-group col-md-4 mb-md-0">Obra (padrão do lote):
            <select id="obra-padrao" class="form-control fonte-10">
                <option value="">Selecione</option>
                @foreach ($obras as $obra)
                    <option value="{{ $obra->Cod }}">{{ $obra->Ca }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group col-md-2 mb-md-0">Data do carimbo:
            <input type="date" id="data-padrao" class="form-control fonte-10" value="{{ date('Y-m-d') }}">
        </div>
        <div class="form-group col-md-2 mb-md-0">
            <button type="button" id="aplicar-todas" class="btn btn-outline-primary btn-sm btn-block">Aplicar a todas</button>
        </div>
        <div class="col-md-4 text-md-right">
            <span class="mr-2">Assinatura (RESP):</span>
            <img id="assinatura-img" class="carimbo-assinatura align-middle {{ $temAssinatura ? '' : 'd-none' }}"
                 src="{{ $temAssinatura ? route('carimbo.assinatura') : '' }}" alt="Assinatura">
            <button type="button" id="trocar-assinatura" class="btn btn-outline-secondary btn-sm">{{ $temAssinatura ? 'Trocar' : 'Cadastrar' }}</button>
            <input type="file" id="assinatura-arquivo" accept="image/png,image/jpeg" class="d-none">
        </div>
    </div>
</div>

@unless ($temAssinatura)
    <div class="alert alert-warning fonte-10" id="aviso-assinatura">
        Você ainda não cadastrou sua assinatura: as notas sairão com o campo RESP em branco.
        Envie uma foto ou scan da assinatura em papel branco; o sistema recorta e remove o fundo.
    </div>
@endunless

<label class="carimbo-drop d-block mb-3" id="drop">
    <i class="fas fa-file-pdf fa-2x mb-2"></i><br>
    <strong>Arraste as notas em PDF aqui</strong> ou clique para escolher<br>
    <small>Até {{ $maxNotas }} notas por lote, {{ $maxKb / 1024 }} MB cada.</small>
    <input type="file" id="arquivos" accept="application/pdf,.pdf" multiple class="d-none">
</label>

<div class="table-responsive">
    <table class="table table-bordered table-sm fonte-10" id="notas">
        <thead class="thead-light">
            <tr>
                <th>Nota</th>
                <th style="min-width:160px">Obra</th>
                <th style="width:140px">Data</th>
                @foreach (\App\Models\carimbo_nota::ITENS as $rotulo)
                    <th class="item">{{ $rotulo }}</th>
                @endforeach
                <th style="width:40px"></th>
            </tr>
        </thead>
        <tbody>
            <tr class="vazio"><td colspan="7" class="text-center text-muted">Nenhuma nota adicionada.</td></tr>
        </tbody>
    </table>
</div>

<div class="text-right mb-4">
    <span id="progresso" class="mr-3 text-muted fonte-10"></span>
    <button type="button" id="gerar" class="btn btn-success" disabled><i class="fas fa-stamp"></i> Gerar notas carimbadas</button>
</div>

<template id="linha-modelo">
    <tr>
        <td><div class="nome font-weight-bold"></div><small class="status text-muted"></small></td>
        <td><select class="form-control form-control-sm fonte-10 obra sem-chosen">
            <option value="">Selecione</option>
            @foreach ($obras as $obra)
                <option value="{{ $obra->Cod }}">{{ $obra->Ca }}</option>
            @endforeach
        </select></td>
        <td><input type="date" class="form-control form-control-sm fonte-10 data"></td>
        @foreach (array_keys(\App\Models\carimbo_nota::ITENS) as $item)
            <td class="item" data-item="{{ $item }}">
                <div class="btn-group btn-group-toggle" data-toggle="buttons">
                    <label class="btn btn-sm btn-outline-success active"><input type="radio" value="C" checked> C</label>
                    <label class="btn btn-sm btn-outline-danger"><input type="radio" value="NC"> NC</label>
                </div>
                <input type="text" class="form-control form-control-sm fonte-10 obs" maxlength="120" placeholder="Observação">
            </td>
        @endforeach
        <td class="text-center"><button type="button" class="btn btn-sm btn-link text-danger remover" title="Remover"><i class="fas fa-times"></i></button></td>
    </tr>
</template>
@endsection

@push('scripts')
<script>
(function () {
    const MAX_NOTAS = {{ $maxNotas }};
    const MAX_BYTES = {{ $maxKb }} * 1024;
    const ITENS = @json(array_keys(\App\Models\carimbo_nota::ITENS));
    const URL_LOTE = @json(route('carimbo.storeLote'));
    const URL_NOTA = @json(route('carimbo.storeNota', ['lote' => '__LOTE__']));
    const URL_SHOW = @json(route('carimbo.show', ['lote' => '__LOTE__']));
    const URL_ASSINATURA = @json(route('carimbo.assinatura'));
    const URL_SALVAR_ASSINATURA = @json(route('carimbo.salvarAssinatura'));
    const TOKEN = document.querySelector('meta[name="csrf-token"]').content;

    const corpo = document.querySelector('#notas tbody');
    const modelo = document.getElementById('linha-modelo');
    const botaoGerar = document.getElementById('gerar');
    const progresso = document.getElementById('progresso');
    const notas = [];   // {arquivo, tr}
    let loteId = null;  // mantido entre tentativas: um reenvio cai no mesmo lote
    let enviando = false;
    let seq = 0;

    function post(url, dados) {
        return fetch(url, { method: 'POST', body: dados, headers: { 'X-CSRF-TOKEN': TOKEN, 'Accept': 'application/json' } })
            .then(r => r.json().catch(() => ({ success: false, message: 'Erro no servidor (' + r.status + ').' })));
    }

    function atualizar() {
        corpo.querySelector('.vazio').classList.toggle('d-none', notas.length > 0);
        botaoGerar.disabled = enviando || notas.length === 0;
        botaoGerar.innerHTML = '<i class="fas fa-stamp"></i> Gerar notas carimbadas' + (notas.length ? ' (' + notas.length + ')' : '');
    }

    function adicionar(arquivos) {
        const recusados = [];
        for (const arquivo of arquivos) {
            if (!/\.pdf$/i.test(arquivo.name)) { recusados.push(arquivo.name + ': não é PDF'); continue; }
            if (arquivo.size > MAX_BYTES) { recusados.push(arquivo.name + ': maior que ' + (MAX_BYTES / 1048576) + ' MB'); continue; }
            if (notas.length >= MAX_NOTAS) { recusados.push(arquivo.name + ': limite de ' + MAX_NOTAS + ' notas por lote'); continue; }
            const tr = modelo.content.firstElementChild.cloneNode(true);
            seq++;
            tr.querySelectorAll('.item').forEach(td => td.querySelectorAll('input[type=radio]').forEach(r => r.name = td.dataset.item + '-' + seq));
            tr.querySelector('.nome').textContent = arquivo.name;
            tr.querySelector('.status').textContent = (arquivo.size / 1024).toFixed(0) + ' KB';
            tr.querySelector('.obra').value = document.getElementById('obra-padrao').value;
            tr.querySelector('.data').value = document.getElementById('data-padrao').value;
            const nota = { arquivo, tr };
            tr.querySelector('.remover').addEventListener('click', () => {
                if (enviando) return;
                notas.splice(notas.indexOf(nota), 1);
                tr.remove();
                atualizar();
            });
            notas.push(nota);
            corpo.appendChild(tr);
        }
        atualizar();
        if (recusados.length) {
            Swal.fire({ type: 'warning', title: 'Alguns arquivos não entraram', html: recusados.map(escapar).join('<br>') });
        }
    }

    function escapar(texto) {
        const d = document.createElement('div');
        d.textContent = texto;
        return d.innerHTML;
    }

    // seleção e arrastar-e-soltar
    const drop = document.getElementById('drop');
    const entrada = document.getElementById('arquivos');
    entrada.addEventListener('change', () => { adicionar(entrada.files); entrada.value = ''; });
    ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('ativo'); }));
    ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('ativo'); }));
    drop.addEventListener('drop', e => adicionar(e.dataTransfer.files));

    document.getElementById('aplicar-todas').addEventListener('click', () => {
        const obra = document.getElementById('obra-padrao').value;
        const data = document.getElementById('data-padrao').value;
        notas.forEach(n => { n.tr.querySelector('.obra').value = obra; n.tr.querySelector('.data').value = data; });
    });

    botaoGerar.addEventListener('click', async () => {
        const semObra = notas.filter(n => !n.tr.querySelector('.obra').value || !n.tr.querySelector('.data').value);
        if (semObra.length) {
            semObra.forEach(n => n.tr.classList.add('erro'));
            Swal.fire({ type: 'warning', title: 'Falta obra ou data', text: 'Preencha a obra e a data das notas destacadas.' });
            return;
        }
        enviando = true;
        atualizar();
        try {
            if (!loteId) {
                const r = await post(URL_LOTE, new FormData());
                if (!r.success) throw new Error(r.message || 'Não foi possível abrir o lote.');
                loteId = r.id;
            }
            const total = notas.length;
            let feitas = 0;
            for (const nota of notas.slice()) {
                progresso.textContent = 'Carimbando ' + (feitas + 1) + ' de ' + total + '...';
                const tr = nota.tr;
                const dados = new FormData();
                dados.append('arquivo', nota.arquivo);
                dados.append('ca_cod', tr.querySelector('.obra').value);
                dados.append('data_carimbo', tr.querySelector('.data').value);
                tr.querySelectorAll('.item').forEach(td => {
                    dados.append(td.dataset.item, td.querySelector('input[type=radio]:checked').value);
                    dados.append(td.dataset.item + '_obs', td.querySelector('.obs').value);
                });
                tr.classList.remove('erro');
                tr.querySelector('.status').textContent = 'Enviando...';
                const r = await post(URL_NOTA.replace('__LOTE__', loteId), dados);
                if (r.success) {
                    tr.classList.add('ok');
                    tr.querySelector('.status').textContent = 'Carimbada';
                    tr.querySelector('.remover').remove();
                    notas.splice(notas.indexOf(nota), 1);
                } else {
                    tr.classList.add('erro');
                    tr.querySelector('.status').textContent = r.message || 'Erro';
                }
                feitas++;
            }
            progresso.textContent = '';
            const urlLote = URL_SHOW.replace('__LOTE__', loteId);
            if (!notas.length) {
                window.location = urlLote;
                return;
            }
            Swal.fire({
                type: 'warning',
                title: (total - notas.length) + ' de ' + total + ' notas carimbadas',
                html: 'As notas com erro continuam na lista (em vermelho). Corrija ou remova e clique em gerar de novo; '
                    + 'elas entram no mesmo lote.<br><br><a href="' + urlLote + '">Ver o lote mesmo assim</a>',
            });
        } catch (e) {
            progresso.textContent = '';
            Swal.fire({ type: 'error', title: 'Erro', text: e.message || 'Falha de conexão.' });
        } finally {
            enviando = false;
            atualizar();
        }
    });

    // assinatura
    const arquivoAssinatura = document.getElementById('assinatura-arquivo');
    document.getElementById('trocar-assinatura').addEventListener('click', () => arquivoAssinatura.click());
    arquivoAssinatura.addEventListener('change', async () => {
        if (!arquivoAssinatura.files.length) return;
        const dados = new FormData();
        dados.append('assinatura', arquivoAssinatura.files[0]);
        arquivoAssinatura.value = '';
        const r = await post(URL_SALVAR_ASSINATURA, dados);
        if (!r.success) {
            Swal.fire({ type: 'error', title: 'Assinatura', text: r.message || 'Não foi possível salvar.' });
            return;
        }
        const img = document.getElementById('assinatura-img');
        img.src = URL_ASSINATURA + '?t=' + Date.now();
        img.classList.remove('d-none');
        document.getElementById('trocar-assinatura').textContent = 'Trocar';
        const aviso = document.getElementById('aviso-assinatura');
        if (aviso) aviso.remove();
    });

    atualizar();
})();
</script>
@endpush
