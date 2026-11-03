<style>
    body{
        font-family: Verdana, Geneva, Tahoma, sans-serif;
        font-size: 10px;
    }
    table,td,th {
        padding: 5px;
        border: 1px solid #ddd;
        border-collapse: collapse;
    }
    th {
        align:center;
        background: #f3f3f3;
    }

    .semLinha{
		box-shadow:none;
		border:none;
        outline:none;
        resize:none;
        overflow:none;
    }
    .centralizado {
        display: table-cell;
        text-align: center;
        vertical-align: middle;
    }
    .fonte-vermelha{
        color: red!important ;
    }
</style>
<div class="container">
    <table class="table" width='100%'>
        <tr>
            <td class="centralizado">
                <img src=" {{url('/img/logo_preto.png')}} " height="40"><br>
            </td>
            <td class="centralizado">
                <h2><b>{{$empresa->razao}}</b></h2>
                <b>CNPJ:</b>{{$empresa->cnpj}}  <b>Insc.Est:</b>{{$empresa->insc_est}}<br>
                <b>Endereço:</b>{{$empresa->endereco}}<br>
                <b>Bairo:</b>{{$empresa->bairro}}  <b>Cidade:</b>{{$empresa->cidade}}-{{$empresa->uf}} <b>CEP:</b>{{$empresa->cep}}<br>
                <b>Fone:</b>{{$empresa->telefone}}<br> <b>e-mail:</b>{{$empresa->email}}
            </td>
            {{-- <td class="centralizado">
                <barcode code="{{$item->idAlteracao}}" type="EAN13" height="0.4" text="0" />
            </td> --}}
        </tr>
    </table>
    {{-- {{dd($alteracao)}} --}}
    <table class="table table-bordered" width='100%'>
        <tr>
            <td colspan="3">
                <sup><b>Cliente:</b></sup><br>{{$alteracao[0]->Razao}}
            </td>
            <td colspan="3">
                <sup><b>CNP/CPF:</b></sup><br>{{$alteracao[0]->Cnpj}}
            </td>
        </tr>
        <thead>
            <tr>
                <th>Orçamento</th>
                <th>Tipo</th>
                <th>Empreendimento</th>
                <th>Apto</th>
                <th>R$</th>
                <th>Cubs</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($alteracao as $item)
                @if ($item->custo<0)
                    @php $font = 'style=color:red' @endphp
                @else
                    @php $font = '' @endphp
                @endif
                <tr>
                    <td {{$font}} align="center">{{$item->orcamento}}</td>
                    <td {{$font}} align="center">{{$item->Tipo}}</td>
                    <td {{$font}} align="">
                            <b><i><sup>{{$item->Ca}}</sup></i></b><br>
                            &nbsp;&nbsp;&nbsp;&nbsp;*{{$item->descricao}}<br>
                            &nbsp;&nbsp;&nbsp;&nbsp;*{{$item->obs}}
                    </td>
                    <td {{$font}} align="center">{{$item->no_apto}}</td>
                    <td {{$font}} align="right">{{number_format($item->custo,2,',','.')}}</td>
                    <td {{$font}} align="right">{{number_format($item->custos_cub,4,',','.')}}</td>
                </tr>
            @endforeach
            {{-- {{dd($font)}} --}}
        </tbody>
        @if (collect($alteracao)->sum('custo')<0)
            @php $font = 'style=color:red' @endphp
        @else
            @php $font = '' @endphp
        @endif
        <tfoot>
            <tr  bgcolor="#F3F3F3">
                <td colspan="4">Total</td>
                <td {{$font}} align="right">{{number_format(collect($alteracao)->sum('custo'),2,',','.')}}</td>
                <td {{$font}} align="right">{{number_format(collect($alteracao)->sum('custos_cub'),2,',','.')}}</td>
        </tr>
        </tfoot>
    </table>
    <br><br><br><br>
    {{$empresa->cidade}},{{date('d')}} de @switch (date('m'))
                                                @case ('01') Janeiro @break;
                                                @case ('02') Fevereiro @break;
                                                @case ('03') Março @break;
                                                @case ('04') Abril @break;
                                                @case ('05') Maio @break;
                                                @case ('06') Junho @break;
                                                @case ('07') Julho @break;
                                                @case ('08') Agosto @break;
                                                @case ('09') Setembro @break;
                                                @case ('10') Outubro @break;
                                                @case ('11') Novembro @break;
                                                @case ('12') Dezembro @break;
                                            @endswitch de {{date('Y')}}

    <br><br><br><br>

</div>
