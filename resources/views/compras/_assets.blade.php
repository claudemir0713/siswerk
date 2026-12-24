{{-- Visual comum das listagens de Compras. Selects com as classes "sem-chosen cmp-busca" ganham busca por trecho. --}}
@foreach (['css/nfc/nfc-moderno.css', 'css/compras/compras.css'] as $css)
<link href="{{ asset($css) }}?v={{ @filemtime(public_path($css)) }}" rel="stylesheet">
@endforeach
@push('scripts')
<script>
    jQuery(function ($) {
        $('.cmp select.cmp-busca').chosen({ width: '100%', search_contains: true, disable_search_threshold: 0, no_results_text: 'Nada encontrado para' });
    });
</script>
@endpush
