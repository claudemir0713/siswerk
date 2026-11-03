@component('mail::subcopy')
    <h1>Lista para verificação de comissão</h1>
    <h3>Prezado(a)!</h3>
    <h4>Segue lista de contratos que atingiram a regra de comissão</h4>
@endcomponent
<br>
@component('mail::table')
    <table >
        <thead>
            <tr>
                <th>ID</th>
                <th>Empreendimento</th>
                <th>Unidade</th>
                <th>Indicador</th>
            </tr>
        </thead>
        <tbody>
            @foreach ( $data['comissao'] as $item )
                <tr>
                    <td>{{$item->Id}}</td>
                    <td>{{$item->Empreendimento}}</td>
                    <td>{{ $item->no_apto }} - {{ $item->Razao }}</td>
                    <td>{{$item->indicador}}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endcomponent
@component('mail::subcopy')
    {{ config('app.name') }}
@endcomponent
Thanks,
