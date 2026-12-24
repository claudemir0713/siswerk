@extends('layouts.model')
@section('content')
<div class="nfm cmp">
    <div class="nfm-head">
        <span class="cmp-ico"><i class="fas fa-undo"></i></span>
        <div class="cmp-txt">
            <h1>Devoluções de Notas</h1>
            <p>Localize a nota de compra, informe as quantidades devolvidas e gere a nota de devolução.</p>
        </div>
    </div>

    <div class="nfm-card nfm-filters">
        <div class="nfm-field"><label>Dados da nota de compra</label></div>
        <div class="cmp-grade">
            <div class="nfm-field cmp-2"><label for="forne">Fornecedor</label><input type="text" name="forne" id="forne" value=""></div>
            <div class="nfm-field"><label for="Nota">Nota</label><input type="text" name="Nota" id="Nota" value=""></div>
            <button class="nfm-btn primary localizaNfDevolucao" type="button"><i class="fas fa-search"></i> Localizar</button>
        </div>
    </div>

    <div class="nfm-card nfm-filters">
        <div class="nfm-field"><label>Dados da nota de devolução</label></div>
        <div class="cmp-grade">
            <div class="nfm-field"><label for="Nota_devolucao">Nr. da nota</label><input type="text" name="Nota_devolucao" id="Nota_devolucao" value=""></div>
            <div class="nfm-field"><label for="Data_devolucao">Data da nota</label><input type="date" name="Data_devolucao" id="Data_devolucao" value="{{ date('Y-m-d') }}"></div>
            <button class="nfm-btn teal devolverNfDevolucao" type="button"><i class="fas fa-undo"></i> Devolver</button>
        </div>
    </div>

    <div class="nfm-card">
        <div class="nfm-table-title"><h3>Itens da nota</h3></div>
        <div class="nfm-table-wrap">
            <table class="nfm-table curta" id="tbNfDevolucao">
                <thead>
                    <tr><th width="40%">Produto</th><th class="r">Qtd</th><th class="r">R$ Unt</th><th class="r">Qtd Dev.</th><th class="r">R$ Dev.</th></tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
@include('compras._assets')
@endsection
