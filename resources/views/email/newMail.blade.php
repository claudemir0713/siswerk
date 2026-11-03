@component('mail::message')
    <h1>Movimentação de processo</h1>
    <h3>Prezado(a): {!! $data['name'] !!}</h3>

    @if($data['orcamento']=='Orçamento')
        Foi criado o Orçamento nr: {!! $data['orcamento'] !!}
    @else
    Orçamento nr: {!! $data['orcamento'] !!}
        Status: {!! $data['status'] !!}
        Empreendimento: {{$data['empreendimento']}}
        Unidade: {{$data['no_apto']}}
        Cliente: {{$data['cliente']}}
        Serviço: {{$data['servico']}}
        Usuário: {{$data['usuario']}}
    @endif

@endcomponent
