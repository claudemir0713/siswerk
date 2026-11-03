<p>A conta foi gravada com o mesmo código e as mesmas configurações nas três bases.</p>
<div class="conta-sync-result">
    <b>Conta:</b> {{ $conta['conta'] }}<br>
    <b>Código comum:</b> {{ $conta['codigo'] }}<br>
    <b>Bases gravadas:</b> {{ implode(', ', $conta['bases']) }}<br>
    <b>Permite débito:</b> {{ $conta['debito'] ? 'Sim' : 'Não' }}<br>
    <b>Permite crédito:</b> {{ $conta['credito'] ? 'Sim' : 'Não' }}<br>
    <b>Adiantamento:</b> {{ $conta['adiantamento'] ? 'Sim' : 'Não' }}
</div>
