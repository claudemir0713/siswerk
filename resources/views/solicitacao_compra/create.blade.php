@extends('layouts.model')
@section('content')
    @php
        $edicao = isset($solicitacao);
        $origemTela = $edicao ? (request('origem') === 'geral' ? 'geral' : 'minhas') : request('origem');
        $urlVoltar = in_array($origemTela, ['minhas'], true) ? route('solicitacaoCompra.minhas') : route('solicitacaoCompra.index');
        // Volta para a listagem com os mesmos filtros/pagina: return_url validado (so a propria listagem, mesmo host).
        $urlVoltar = \App\Support\RetornoListagem::url(request('return_url'), $urlVoltar);
    @endphp
    <form id="form-solicitacao" action="{{ $edicao ? route('solicitacaoCompra.update', ['id' => $solicitacao->id]) : route('solicitacaoCompra.store') }}" method="POST" class="fonte-10">
        @csrf
        <input type="hidden" name="origem" value="{{ $origemTela }}">
        <div class="row">
            <div class="col-md-8">
                <h3>@if ($edicao)<i class="fas fa-edit"></i> Editar Solicitacao de Compra @else<i class="fas fa-plus-circle"></i> Nova Solicitacao de Compra @endif</h3>
            </div>
            <div class="col-md-2"><a href="{{ $urlVoltar }}"
                    class="btn btn-secondary btn-sm btn-block">Voltar</a></div>
            <div class="col-md-2"><button type="submit" id="btn-salvar" class="btn btn-success btn-sm btn-block">{{ $edicao ? 'Salvar Alteracoes' : 'Salvar Solicitacao' }}</button></div>
        </div>
        <hr>
        <div class="alert alert-warning">Pre-cadastro da Engenharia. Fornecedor e valores serao definidos posteriormente por
            Compras.</div>
        <div class="card card-body">
            <div class="row">
                <div class="form-group col-md-3">Centro de Custo:*<select name="id_centro_custo" id="id_centro_custo"
                        class="form-control" required>
                        <option value="">Selecione</option>
                        @foreach ($centros_custo as $centro)
                            <option value="{{ $centro->Cod }}" {{ $edicao && (string) $solicitacao->id_centro_custo === (string) $centro->Cod ? 'selected' : '' }}>{{ $centro->Cod }} - {{ $centro->Ca }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-3">Conta:<select name="id_conta" id="id_conta" class="form-control">
                        <option value="">A definir na compra</option>
                        @foreach ($contas as $conta)
                            <option value="{{ $conta->Cod }}" {{ $edicao && (string) $solicitacao->id_conta === (string) $conta->Cod ? 'selected' : '' }}>{{ $conta->Cod }} - {{ $conta->Conta }}</option>
                        @endforeach
                    </select></div>
                <div class="form-group col-md-2">N. Solicitacao:<input class="form-control" readonly
                        value="{{ $edicao ? $solicitacao->nr_solicitacao : '' }}" placeholder="Gerado ao salvar"></div>
                <div class="form-group col-md-2">Data:*<input type="date" name="data_solicitacao" class="form-control"
                        value="{{ $edicao ? substr((string) $solicitacao->data_solicitacao, 0, 10) : date('Y-m-d') }}" required></div>
                <div class="form-group col-md-2">Necessidade:*<input type="date" name="data_necessidade"
                        id="data_necessidade" class="form-control" value="{{ $edicao ? substr((string) $solicitacao->data_necessidade, 0, 10) : '' }}" required></div>
                <div class="form-group col-md-12">Observacao:<input name="obs" class="form-control" value="{{ $edicao ? $solicitacao->obs : '' }}"></div>
            </div>
        </div><br>
        <div class="card">
            <div class="card-header">
                <div class="row">
                    <div class="col-md-8"><strong>Itens da Solicitacao</strong></div>
                    <div class="col-md-4 text-right"><button type="button" id="adicionar" class="btn btn-primary btn-sm"><i
                                class="fas fa-plus"></i> Adicionar Item</button></div>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered" id="itens">
                        <thead>
                            <tr>
                                <th style="width:50px">Item</th>
                                <th>Descricao / Material</th>
                                <th style="width:90px">Und</th>
                                <th style="width:120px">Quantidade</th>
                                <th style="width:150px">Data Necessaria</th>
                                <th style="width:170px">Imagem / PDF</th>
                                <th style="width:60px">Acao</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="vazio">
                                <td colspan="7" class="text-center">Nenhum item informado.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="text-right"><button type="button" id="adicionar-rodape" class="btn btn-primary btn-sm"><i
                            class="fas fa-plus"></i> Adicionar Item</button></div>
            </div>
        </div>
    </form>
    <style>
        #itens .celula-imagem { vertical-align: middle; }
        #itens .imagem-miniatura { display: none; width: 54px; height: 48px; object-fit: cover; border-radius: 6px; border: 1px solid #c9d2dc; cursor: pointer; }
        #imagem-ampliada { width: 100%; max-height: 70vh; object-fit: contain; }
        #pdf-ampliado { display: none; width: 100%; height: 70vh; border: 0; }
    </style>
    <div class="modal fade" id="modalImagem" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Anexo do item</h5><button type="button" class="close"
                        data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body text-center"><img id="imagem-ampliada" alt="Imagem ampliada do item"><iframe id="pdf-ampliado" title="PDF do item"></iframe></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" id="imagem-remover">Remover anexo</button>
                    <button type="button" class="btn btn-info" id="imagem-substituir">Substituir anexo</button>
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="modalProdutos" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Pesquisar Material</h5><button type="button" class="close"
                        data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="input-group mb-3"><input id="termo" class="form-control"
                            placeholder="Codigo ou descricao">
                        <div class="input-group-append"><button id="pesquisar" class="btn btn-primary">Pesquisar</button>
                        </div>
                    </div>
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>Codigo</th>
                                <th>Descricao</th>
                                <th>Und</th>
                                <th>Acao</th>
                            </tr>
                        </thead>
                        <tbody id="resultado"></tbody>
                    </table>
                </div>
                <div class="modal-footer"><button id="livre" class="btn btn-info">Usar descricao
                        digitada</button><button class="btn btn-secondary" data-dismiss="modal">Fechar</button></div>
            </div>
        </div>
    </div>

    {{-- Cadastro rapido de produto (visual: previa_cadastro_produto_solicitacao.html) --}}
    <div class="modal" id="modalCadastroRapidoProduto" tabindex="-1" data-backdrop="static" data-keyboard="false"
        data-validar="{{ route('prod.validarBases') }}" data-store="{{ route('prod.store') }}"
        data-subgrupo="{{ route('prod.grupo_subGrupo') }}" data-pesquisa="{{ route('solicitacaoCompra.pesquisarProdutos') }}">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="crp-head">
                    <div><h2>Cadastro rápido de produto</h2><div class="crp-sub">Cadastre sem sair da nova solicitação</div></div>
                    <button type="button" class="crp-close" id="crp-fechar" aria-label="Fechar">&times;</button>
                </div>
                <div class="crp-sync">
                    <div><b>Sincronização entre empresas ativada</b><div class="crp-sync-sub">O produto receberá o mesmo código nas três bases.</div></div>
                    <div class="crp-badges">@foreach ($basesSincronizadas as $nomeBase)<span>✓ {{ $nomeBase }}</span>@endforeach</div>
                </div>
                <div class="crp-body">
                    <div class="crp-grid">
                        <div class="crp-field"><label for="crp-grupo">Grupo *</label><select id="crp-grupo"><option value="">Selecione</option>@foreach ($proGrupo as $item)<option value="{{ $item->gru_cod }}">{{ $item->gru_des }}</option>@endforeach</select></div>
                        <div class="crp-field"><label for="crp-subgrupo">Subgrupo *</label><select id="crp-subgrupo"><option value="">Selecione</option></select></div>
                    </div>
                    <div class="crp-grid three">
                        <div class="crp-field"><label for="crp-descricao">Descrição *</label><input id="crp-descricao" type="text" maxlength="100" autocomplete="off"></div>
                        <div class="crp-field"><label for="crp-und">Unidade *</label><select id="crp-und"><option value="">Selecione</option>@foreach ($und_medida as $item)<option value="{{ $item->und }}">{{ $item->descricao }}</option>@endforeach</select></div>
                        <div class="crp-field"><label for="crp-tipo">Tipo *</label><select id="crp-tipo"><option value="Consumo">Consumo</option><option value="Epi">EPI</option><option value="Servico">Serviço</option><option value="Imobilizado">Imobilizado</option></select></div>
                    </div>
                    <div class="crp-grid two-top">
                        <div class="crp-field"><label for="crp-mov">Movimenta estoque *</label><select id="crp-mov"><option value="Sim">Sim</option><option value="Nao">Não</option></select></div>
                        <div class="crp-field"><label>Código</label><input value="Gerado automaticamente e sincronizado" disabled></div>
                    </div>
                    <div class="crp-status is-pendente" id="crp-status">Informe grupo, subgrupo, descrição, unidade e tipo para validar nas três bases.</div>
                </div>
                <div class="crp-foot">
                    <button type="button" class="crp-btn gray" id="crp-cancelar">Cancelar</button>
                    <button type="button" class="crp-btn green" id="crp-salvar">✓ Salvar e selecionar produto</button>
                </div>
            </div>
        </div>
    </div>

<script src="{{ asset('js/solicitacao_compra/modal-pesquisa-fix.js?v=20261014_fechar') }}?v=20261014_cr3"></script>
@endsection

@push('styles')
<link href="{{ asset('css/solicitacao_compra/cadastro-rapido-produto.css') }}?v=20261014_cr3" rel="stylesheet">
@endpush

@push('scripts')
<script src="{{ asset('js/solicitacao_compra/cadastro-rapido-produto.js') }}?v=20261026_timer"></script>
@endpush

@push('scripts')
<script>
        $(function() {
            const IMAGEM_URL = {!! json_encode(url('solicitacao-compra/item-imagem') . '/') !!};
            let idx = 0,
                linha = null;
            if ($.fn.chosen) $('#id_centro_custo,#id_conta').chosen({
                width: '100%',
                search_contains: true
            });

            // ---- Imagem do item (opcional; uma por item) ----
            const IMAGEM_TIPOS = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
            const ICONE_PDF = 'data:image/svg+xml;utf8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="54" height="48" viewBox="0 0 54 48"><rect width="54" height="48" rx="6" fill="#fdecee"/><text x="27" y="29" font-family="Arial" font-size="15" font-weight="bold" text-anchor="middle" fill="#e7354a">PDF</text></svg>');
            const IMAGEM_MAX = 5 * 1024 * 1024;
            let linhaImagem = null;

            function definirMiniatura($linha, url, tipo) {
                let pdf = tipo === 'pdf';
                $linha.find('.imagem-miniatura').attr({ src: pdf ? ICONE_PDF : url, 'data-url': url, 'data-tipo': pdf ? 'pdf' : 'imagem' }).css('display', 'block');
                $linha.find('.anexar-texto').text('Trocar');
            }

            function limparMiniatura($linha) {
                $linha.find('.imagem-miniatura').removeAttr('src').removeAttr('data-url').removeAttr('data-tipo').css('display', 'none');
                $linha.find('.anexar-texto').text('Anexar');
            }

            function avisoImagem(texto) {
                Swal.fire({ type: 'warning', title: 'Anexo inválido', text: texto });
            }

            $(document).on('change', '.imagem-arquivo', function() {
                let $linha = $(this).closest('tr'),
                    arquivo = this.files && this.files[0];
                if (!arquivo) return;
                if (IMAGEM_TIPOS.indexOf(arquivo.type) === -1) {
                    this.value = '';
                    return avisoImagem('Envie uma imagem JPG, PNG, WEBP ou um PDF.');
                }
                if (arquivo.size > IMAGEM_MAX) {
                    this.value = '';
                    return avisoImagem('O anexo deve ter no máximo 5 MB.');
                }
                $linha.find('.imagem-remover').val('');
                definirMiniatura($linha, URL.createObjectURL(arquivo), arquivo.type === 'application/pdf' ? 'pdf' : 'imagem');
            });

            $(document).on('click', '.imagem-miniatura', function() {
                linhaImagem = $(this).closest('tr');
                let pdf = $(this).attr('data-tipo') === 'pdf',
                    url = $(this).attr('data-url') || $(this).attr('src');
                $('#imagem-ampliada').toggle(!pdf).attr('src', pdf ? '' : url);
                $('#pdf-ampliado').toggle(pdf).attr('src', pdf ? url : 'about:blank');
                $('#modalImagem').modal('show');
            });

            $('#imagem-substituir').click(function() {
                let $linha = linhaImagem;
                $('#modalImagem').one('hidden.bs.modal', function() {
                    if ($linha) $linha.find('.imagem-arquivo').click();
                }).modal('hide');
            });

            $('#imagem-remover').click(function() {
                let $linha = linhaImagem;
                if ($linha) {
                    $linha.find('.imagem-arquivo').val('');
                    $linha.find('.imagem-remover').val('1');
                    limparMiniatura($linha);
                }
                $('#modalImagem').modal('hide');
            });

            // Na edicao, itens ja gravados chegam em `dados` (id, obs e valores atuais).
            function adicionar(dados) {
                dados = (dados && dados.descricao !== undefined) ? dados : null;
                $('.vazio').remove();
                let d = dados ? (dados.data_necessidade || '') : $('#data_necessidade').val();
                let qtd = dados ? String(dados.quantidade).replace('.', ',') : '1,000';
                let linhaNova = $('<tr class="linha"></tr>').html('<td class="numero">' + (idx + 1) +
                    '</td><td><div class="input-group"><input name="itens[' + idx +
                    '][descricao]" class="form-control descricao" required><input type="hidden" name="itens[' +
                    idx +
                    '][produto_id]" class="produto"><input type="hidden" name="itens[' + idx +
                    '][id]" class="item-id"><input type="hidden" name="itens[' + idx +
                    '][obs]" class="item-obs"><div class="input-group-append"><button type="button" class="btn btn-info buscar"><i class="fas fa-search"></i></button></div></div></td><td><input name="itens[' +
                    idx + '][und]" class="form-control und" required></td><td><input name="itens[' + idx +
                    '][quantidade]" class="form-control qtd" value="' + qtd + '" required></td><td><input type="date" name="itens[' +
                    idx + '][data_necessidade]" class="form-control" value="' + d +
                    '"></td><td class="celula-imagem"><div class="d-flex align-items-center"><label class="btn btn-sm btn-outline-info mb-0 mr-2 anexar"><i class="fas fa-paperclip"></i> <span class="anexar-texto">Anexar</span><input type="file" name="itens[' +
                    idx + '][imagem]" class="d-none imagem-arquivo" accept="image/jpeg,image/png,image/webp,application/pdf"></label><input type="hidden" name="itens[' +
                    idx + '][remover_imagem]" class="imagem-remover" value=""><img class="imagem-miniatura" alt="Miniatura do anexo do item"></div></td><td><button type="button" class="btn btn-danger remover"><i class="fas fa-trash"></i></button></td>');
                if (dados) {
                    linhaNova.find('.descricao').val(dados.descricao);
                    linhaNova.find('.produto').val(dados.produto_id || '');
                    linhaNova.find('.item-id').val(dados.id || '');
                    linhaNova.find('.item-obs').val(dados.obs || '');
                    linhaNova.find('.und').val(dados.und);
                    if (dados.imagem_url) definirMiniatura(linhaNova, dados.imagem_url, dados.imagem_tipo);
                }
                $('#itens tbody').append(linhaNova);
                idx++;
            }
            // Botao do topo e do rodape: o novo item entra na tela e o foco ja vai para a descricao.
            $('#adicionar, #adicionar-rodape').click(function() {
                adicionar();
                let $nova = $('#itens tbody tr.linha').last();
                $nova[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
                $nova.find('.descricao').trigger('focus');
            });
            // A data de entrega dos itens acompanha sempre a data do cabecalho.
            $('#data_necessidade').on('change input', function() {
                $('.linha input[name$="[data_necessidade]"]').val($(this).val());
            });
            $(document).on('click', '.remover', function() {
                $(this).closest('tr').remove();
                $('.linha').each(function(i) {
                    $(this).find('.numero').text(i + 1);
                    $(this).find('input').each(function() {
                        let n = $(this).attr('name');
                        if (n) $(this).attr('name', n.replace(/itens\[\d+\]/, 'itens[' + i +
                            ']'));
                    });
                });
                idx = $('.linha').length;
                if (!idx) $('#itens tbody').html(
                    '<tr class="vazio"><td colspan="7" class="text-center">Nenhum item informado.</td></tr>'
                );
            });
            $(document).on('click', '.buscar', function() {
                linha = $(this).closest('tr');
                $('#termo').val(linha.find('.descricao').val());
                $('#modalProdutos').modal('show');
                $('#pesquisar').click();
            });
            $('#pesquisar').click(function() {
                $.get("{{ route('solicitacaoCompra.pesquisarProdutos') }}", {
                    termo: $('#termo').val()
                }, function(r) {
                    let h = '';
                    r.produtos.forEach(function(p) {
                        h += '<tr><td>' + p.Id + '</td><td>' + p.Descricao + '</td><td>' + (
                                (p.und) || '') +
                            '</td><td><button type="button" class="btn btn-primary selecionar" data-id="' +
                            p.Id + '" data-desc="' + String(p.Descricao).replace(/"/g,
                                '&quot;') + '" data-und="' + (p.und || '') +
                            '">Selecionar</button></td></tr>';
                    });
                    $('#resultado').html(h ||
                        '<tr><td colspan="4" class="text-center">Nenhum produto encontrado.</td></tr>'
                    );
                });
            });
            $(document).on('click', '.selecionar', function() {
                linha.find('.produto').val($(this).data('id'));
                linha.find('.descricao').val($(this).data('desc'));
                linha.find('.und').val($(this).data('und'));

                $('#modalProdutos').modal('hide');

                setTimeout(function() {
                    $('body').removeClass('modal-open');
                    $('.modal-backdrop').remove();

                    $('html, body').css({
                        'overflow-y': 'auto',
                        'height': 'auto'
                    });
                }, 300);
            });
            $('#livre').click(function() {
                linha.find('.produto').val('');
                linha.find('.descricao').val($('#termo').val());
                $('#modalProdutos').modal('hide');
            });
            let salvando = false;
            $('#form-solicitacao').submit(function(e) {
                e.preventDefault();
                let f = this;
                if (!$('.linha').length) {
                    Swal.fire({
                        type: 'warning',
                        title: 'Nenhum item',
                        text: 'Adicione ao menos um item.'
                    });
                    return;
                }
                // Clique unico: bloqueia o botao e avisa que esta salvando.
                if (salvando) return;
                salvando = true;
                let $btn = $('#btn-salvar'),
                    textoBtn = $btn.html();
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando...');
                Swal.fire({
                    title: 'Salvando...',
                    text: 'Aguarde enquanto a solicitação é gravada.',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    onOpen: function() { Swal.showLoading(); }
                });
                let voltando = false;
                $.ajax({
                    url: f.action,
                    type: 'POST',
                    data: new FormData(f),
                    processData: false,
                    contentType: false,
                    complete: function() {
                        salvando = false;
                        // Ao voltar para a listagem o botao segue bloqueado ate a troca de pagina.
                        if (!voltando) $btn.prop('disabled', false).html(textoBtn);
                    },
                    success: function(r) {
                        voltando = (r.type === 'success' && r.acao === 'voltar');
                        Swal.fire({
                            type: r.type,
                            title: r.title,
                            html: r.html,
                            timer: r.timer,
                            showConfirmButton: !r.timer
                        }).then(function() {
                            if (r.acao === 'voltar') location.href = {!! json_encode($urlVoltar, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
                        });
                        // Edicao: itens novos passam a ter id, para o proximo salvamento nao duplicar.
                        if (r.type === 'success' && r.itens) {
                            $('.linha .item-id').each(function(i) { $(this).val(r.itens[i] || ''); });
                            // A imagem ja esta gravada: limpa o arquivo pendente para nao reenviar no proximo salvamento.
                            $('.linha').each(function(i) {
                                let anexo = r.imagens ? r.imagens[r.itens[i]] : null;
                                $(this).find('.imagem-arquivo').val('');
                                $(this).find('.imagem-remover').val('');
                                if (anexo) definirMiniatura($(this), IMAGEM_URL + anexo, $(this).find('.imagem-miniatura').attr('data-tipo'));
                                else limparMiniatura($(this));
                            });
                        }
                    },
                    error: function(xhr) {
                        let r = xhr.responseJSON || {};
                        Swal.fire({
                            type: 'error',
                            title: r.title || 'Erro',
                            html: r.html || r.message || 'Erro ao salvar solicitacao.'
                        });
                    }
                });
            });
            @if ($edicao)
                @foreach ($itens as $it)
                    adicionar({!! json_encode(['id' => $it->id, 'produto_id' => $it->produto_id, 'descricao' => $it->descricao, 'und' => $it->und, 'quantidade' => (float) $it->quantidade, 'data_necessidade' => $it->data_necessidade ? substr((string) $it->data_necessidade, 0, 10) : '', 'obs' => $it->obs, 'imagem_url' => isset($imagens[$it->id]) ? route('solicitacaoCompra.imagemItem', $imagens[$it->id]->id) : null, 'imagem_tipo' => isset($imagens[$it->id]) && $imagens[$it->id]->mime === 'application/pdf' ? 'pdf' : 'imagem'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!});
                @endforeach
            @endif
            if (!$('.linha').length) adicionar();
        });
    </script>
@endpush
