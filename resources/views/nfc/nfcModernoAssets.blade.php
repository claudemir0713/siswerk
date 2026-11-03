@php $nfmCss = 'css/nfc/nfc-moderno.css'; @endphp
<link href="{{ asset($nfmCss) }}?v={{ @filemtime(public_path($nfmCss)) }}" rel="stylesheet">
@push('scripts')
<script>
    /* os modais ficavam dentro da coluna de conteudo (cortados pelo cabecalho e abaixo do backdrop): sobem para o body */
    jQuery(function ($) {
        $('#modalAutorizacao, #modalNfcXml, #modalProcProduto, #modalLocalizaProd, #modalProcUndNota, #modalConversao, #modalProd, #modalNfcCert, #modalNfcSefaz').appendTo('body');
    });
</script>
@endpush
