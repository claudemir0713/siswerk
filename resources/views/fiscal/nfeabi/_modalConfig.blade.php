{{-- Configuração da NF-e ABI aberta em modal por cima da tela (link "Abrir configuração" do aviso amarelo) --}}
<div class="modal fade nfe-modal" id="nfeabi-modal-config" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static" data-keyboard="false">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">NF-e ABI — Configuração</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="nfe-modal-carregando"><span class="fas fa-circle-notch fa-spin"></span> Abrindo a configuração...</div>
                <iframe title="Configuração da NF-e ABI"></iframe>
            </div>
        </div>
    </div>
</div>
<script>
    $(function () {
        var $m = $('#nfeabi-modal-config').appendTo('body'), $q = $m.find('iframe');
        // Ctrl, Shift ou botão do meio continuam abrindo em outra aba
        $(document).on('click', 'a.nfeabi-config', function (e) {
            if (e.ctrlKey || e.metaKey || e.shiftKey) return;
            e.preventDefault();
            $m.find('.nfe-modal-carregando').removeClass('d-none');
            $q.attr('src', this.href);
            $('body').addClass('nfe-modal-aberto');
            $m.modal('show');
        });
        $q.on('load', function () { if ($q.attr('src')) $m.find('.nfe-modal-carregando').addClass('d-none'); });
        // ao fechar, a lista de pendências reflete o que foi preenchido na configuração
        $m.on('hidden.bs.modal', function () {
            $('body').removeClass('nfe-modal-aberto');
            $q.removeAttr('src');
            $.get(location.href).done(function (html) {
                $('#nfeabi-pendencias').html($('<div>').append($.parseHTML(html)).find('#nfeabi-pendencias').html());
            }).fail(function () { location.reload(); });
        });
    });
</script>
