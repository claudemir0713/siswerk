{{-- Linha de parcela de /nfc/novo. $k = sufixo dos ids; $d = valores. names/ids preservados. --}}
@php $d = $d ?? []; @endphp
<div class="sectionFin">
    <div class="row nfn-parc-grid">
        <div class="nfn-c">
            <input type="date" class="form-control fonte-10 vencimento" id="vencimento{{ $k }}" name="vencimento[]" value="{{ $d['venc'] ?? '' }}">
        </div>
        <div class="nfn-c">
            <input type="text" class="form-control fonte-10" id="dpl{{ $k }}" name="dpl[]" autocomplete="off" value="{{ $d['dpl'] ?? '' }}" placeholder="Duplicata">
        </div>
        <div class="nfn-c">
            <input type="number" step="any" class="form-control fonte-10 valorDpl right" id="valorDpl{{ $k }}" name="valorDpl[]" autocomplete="off" value="{{ $d['valor'] ?? '' }}">
        </div>
        <div class="nfn-c">
            <textarea type="text" class="form-control fonte-10" id="obsDpl{{ $k }}" name="obsDpl[]" rows="1" maxlength="199" autocomplete="off" placeholder="Observação">{{ $d['obs'] ?? '' }}</textarea>
        </div>
        <div class="nfn-c nfn-c-ac">
            <button type="button" name="add-Servico[]" id="addFin{{ $k }}" value="" class="nfn-mini add addsectionFin" title="Adicionar parcela"><span class="fas fa-plus"></span></button>
            <button type="button" name="delServico" id="minusFin{{ $k }}" value="" class="nfn-mini del removeFin" title="Excluir parcela"><span class="fas fa-minus"></span></button>
        </div>
    </div>
</div>
