<p>O produto foi gravado com o mesmo código e os mesmos dados nas três bases.</p>
<div class="prod-sync-result">
    <b>Produto:</b> {{ $produto['descricao'] }}<br>
    <b>Código comum:</b> {{ $produto['codigo'] }}<br>
    <b>Bases gravadas:</b> {{ implode(', ', $produto['bases']) }}<br>
    <b>Conversões replicadas:</b> {{ $produto['conversoes'] }}
</div>
