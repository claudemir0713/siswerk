{{-- Linha de item de /nfc/novo. $k = sufixo dos ids ('' na linha-modelo); $d = valores. names/ids preservados. --}}
@php
    $d = $d ?? [];
    $qtdEst = $d['qtd'] ?? '';
@endphp
<div class="sectionItem">
    <div class="row nfn-item-grid">
        <div class="nfn-c nfn-c-cod">
            <input type="text" class="form-control Produto fonte-10 right" id="Produto{{ $k }}" name="Produto[]" @if (isset($d['codfor'])) codFor="{{ $d['codfor'] }}" pro_cod_xml="{{ $d['xml'] ?? '' }}" @endif value="{{ $d['pro'] ?? '' }}" title="F2: localizar produto · Insert: cadastrar produto" autocomplete="off">
        </div>
        <div class="nfn-c nfn-c-desc">
            <input class="form-control prodes fonte-10" id="prodes{{ $k }}" name="prodes[]" readonly disabled value="{{ $d['desc'] ?? '' }}" placeholder="Descrição do produto">
            <small class="nfn-ped-tag" @if (!empty($d['pedido_tag'])) data-ped='{{ $d['pedido_tag'] }}' @endif></small>
        </div>
        <div class="nfn-c nfn-c-und">
            <div class="nfn-inline">
                <input type="text" class="form-control UndNota fonte-10 right" id="UndNota{{ $k }}" name="UndNota[]" idUndNota="{{ $d['undId'] ?? '' }}" fatorUnd="{{ $d['fator'] ?? '' }}" operadorUnd="{{ $d['op'] ?? '' }}" value="{{ $d['undXml'] ?? '' }}" readonly title="F2: unidades convertidas · Insert: nova conversão">
                <button type="button" class="nfn-mini nfn-und-lista" title="Unidades e conversões do produto (F2)"><i class="fas fa-exchange-alt"></i></button>
            </div>
        </div>
        <div class="nfn-c nfn-c-qx">
            <input type="number" step="any" class="form-control fonte-10 qtdXml right" name="qtdXml[]" id="qtdXml{{ $k }}" value="{{ $d['qtdXml'] ?? '' }}">
        </div>
        <div class="nfn-c nfn-c-fat">
            <input type="text" class="form-control fonte-10 right nfn-fator" id="nfnFator{{ $k }}" readonly tabindex="-1" placeholder="—" title="Fator de conversão (nota → estoque)">
        </div>
        <div class="nfn-c nfn-c-ue">
            <input class="form-control und fonte-10 right" id="und{{ $k }}" name="und[]" readonly disabled value="{{ $d['und'] ?? '' }}">
        </div>
        <div class="nfn-c nfn-c-qe">
            <input type="number" step="any" class="form-control fonte-10 right {{ ($qtdEst !== '' && $qtdEst <= 0) ? 'fundoVermelho' : '' }}" name="qtd[]" id="qtd{{ $k }}" autocomplete="off" value="{{ $qtdEst }}">
        </div>
        <div class="nfn-c nfn-c-vu">
            <input type="number" step="any" class="form-control vl_unt fonte-10 right" id="vl_unt{{ $k }}" name="vl_unt[]" readonly disabled value="{{ $d['unt'] ?? '' }}">
        </div>
        <div class="nfn-c nfn-c-vt">
            <input type="number" step="any" class="form-control total fonte-10 right" name="total[]" id="total{{ $k }}" autocomplete="off" value="{{ $d['total'] ?? '' }}">
        </div>
        <div class="nfn-c nfn-c-ul">
            <input class="form-control fonte-10 right" id="ultimo{{ $k }}" readonly disabled>
        </div>
        <div class="nfn-c nfn-c-ac">
            <input type="hidden" name="pedido_item_id[]" class="nfn-pi" value="{{ $d['pedido_item_id'] ?? '' }}">
            <input type="hidden" name="justificativa_excesso[]" class="nfn-pj" value="">
            <button type="button" class="nfn-mini nfn-ped" title="Vincular a item de pedido de compra"><i class="fas fa-link"></i></button>
            <button type="button" name="add-Servico[]" id="addItem{{ $k }}" value="" class="nfn-mini add addsectionItem" title="Adicionar item"><span class="fas fa-plus"></span></button>
            <button type="button" name="delServico" id="minusItem{{ $k }}" value="" class="nfn-mini del removeItem" title="Excluir item"><span class="fas fa-minus"></span></button>
        </div>
    </div>
</div>
