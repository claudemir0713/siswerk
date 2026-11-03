@extends('layouts.model')
@section('content')
<div class="row">
    <div class="col-md-12"><h3><i class="fab fa-telegram-plane"></i> Bot de Compras</h3></div>
</div>
<hr>
<div class="row fonte-10">
    <div class="col-md-6">
        <div class="card card-body mb-3">
            <strong>Situação</strong>
            <div class="mt-2">
                @if ($situacao['telegram'] && $situacao['nome_bot'])
                    <i class="fas fa-check-circle text-success"></i> Bot no Telegram:
                    <a href="https://t.me/{{ $situacao['nome_bot'] }}" target="_blank" rel="noopener">t.me/{{ $situacao['nome_bot'] }}</a>
                @elseif ($situacao['telegram'])
                    <i class="fas fa-exclamation-circle text-warning"></i> Token do Telegram configurado, mas o Telegram não respondeu.
                @else
                    <i class="fas fa-times-circle text-danger"></i> Bot desligado: falta o token do Telegram (TELEGRAM_BOT_TOKEN).
                @endif
            </div>
            @if ($situacao['telegram'] && !$situacao['webhook'])
                <div><i class="fas fa-times-circle text-danger"></i> Falta o segredo do webhook (TELEGRAM_WEBHOOK_SECRET).</div>
            @endif
            <div>
                @if ($situacao['ia'])
                    <i class="fas fa-check-circle text-success"></i> Leitura dos pedidos: {{ $situacao['ia_descricao'] }}
                @else
                    <i class="fas fa-times-circle text-danger"></i> Leitura dos pedidos desligada: falta a chave da IA ({{ $situacao['ia_descricao'] }}).
                    Enquanto isso o bot só liga os números e mostra /minhas.
                @endif
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card card-body mb-3">
            <strong>Como liberar alguém</strong>
            <ol class="mb-0 mt-2 pl-3">
                <li>Cadastre o celular da pessoa abaixo e salve.</li>
                <li>A pessoa abre o bot no Telegram e toca em <b>Compartilhar meu número</b>.</li>
                <li>Pronto: os pedidos dela viram solicitações de compra no nome dela.</li>
            </ol>
            <small class="text-muted mt-2">Marque <b>Avisos</b> para quem compra: recebe no Telegram cada solicitação nova das empresas a que tem acesso.</small>
        </div>
    </div>
</div>
<div class="card">
    <div class="card-body">
        <table class="table table-bordered table-striped table-sm fonte-10 mb-0">
            <thead>
                <tr><th>Usuário</th><th>E-mail</th><th style="width:18%">Celular</th><th class="text-center" style="width:12%">Telegram</th><th class="text-center" style="width:8%">Avisos</th><th style="width:1%"></th></tr>
            </thead>
            <tbody>
                @foreach ($usuarios as $usuario)
                    <tr data-url="{{ route('botCompras.salvarAcesso', ['id' => $usuario->id]) }}">
                        <td>{{ $usuario->name }}</td>
                        <td>{{ $usuario->email }}</td>
                        <td><input type="text" class="form-control form-control-sm fonte-10 campo-telefone" value="{{ \App\Services\BotCompras\Telefone::formatar($usuario->telefone) }}" placeholder="(54) 99999-1234"></td>
                        <td class="text-center">
                            @if ($usuario->telegram_id)
                                <span class="badge badge-success">Ligado</span>
                            @elseif ($usuario->telefone)
                                <span class="badge badge-warning">Aguardando</span>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="text-center"><input type="checkbox" class="campo-avisos" {{ $usuario->avisos_compra ? 'checked' : '' }}></td>
                        <td class="text-nowrap"><button type="button" class="btn btn-primary btn-sm salvar-acesso"><i class="fas fa-save"></i> Salvar</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
@push('scripts')
<script>
$(function () {
    $(document).on('click', '.salvar-acesso', function () {
        let linha = $(this).closest('tr'), botao = $(this);
        $.ajax({
            url: linha.data('url'), type: 'POST', dataType: 'json',
            data: {_token: $('meta[name="csrf-token"]').attr('content'), telefone: linha.find('.campo-telefone').val(), avisos_compra: linha.find('.campo-avisos').is(':checked') ? 1 : 0},
            beforeSend: function () { botao.prop('disabled', true); },
            success: function (r) {
                Swal.fire({type: r.type, title: r.title, html: r.html, timer: r.timer, showConfirmButton: !r.timer}).then(function () { if (r.type === 'success') location.reload(); });
            },
            error: function () { Swal.fire({type: 'error', title: 'Erro', text: 'Não foi possível salvar.'}); },
            complete: function () { botao.prop('disabled', false); }
        });
    });
});
</script>
@endpush
