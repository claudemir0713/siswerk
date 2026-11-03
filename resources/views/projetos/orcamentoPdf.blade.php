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

    input{
        border: 0 none !important;
        outline: 0 !important;
        box-shadow:none !important;
    }
</style>
<div class="container">
    @foreach ($alteracao as $item)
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
        <table class="table table-bordered" width='100%'>
            <tr>
                <td align="center" bgcolor="#c3c3c3" colspan="4">
                    <h2><b><i>Orçamento Nr: {{$item->idAlteracao}}</i></b></h2>
                </td>
            </tr>
            <tr>
                <td>
                    <sup><b>Empreendimento:</b></sup><br> {{$item->Ca}}
                </td>
                <td>
                    <sup><b>Apto:</b></sup><br> {{$item->no_apto}}
                </td>
                <td>
                    <sup><b>Tipo:</b></sup><br> {{$item->tipo}}
                </td>
                <td>
                    <sup><b>Status:</b></sup><br> {{$item->status}}
                </td>
            </tr>
            <tr>
                <td  colspan="2">
                    <sup><b>Endereco:</b></sup><br> {{$item->caEndereco}}
                </td>
                <td colspan="2">
                    <sup><b>Bairro:</b></sup><br> {{$item->caBairro}}
                </td>
            </tr>
            <tr>
                <td  colspan="2">
                    <sup><b>Cidade:</b></sup><br> {{$item->caCidade}}
                </td>
                <td>
                    <sup><b>Uf:</b></sup><br> {{$item->caUf}}
                </td>
                <td>
                    <sup><b>Cep:</b></sup><br> {{$item->caCep}}
                </td>
            </tr>
            <tr>
                <td colspan="3">
                    <sup><b>Cliente:</b></sup><br>{{$item->Razao}}
                </td>
                <td>
                    <sup><b>CNP/CPF:</b></sup><br>{{$item->Cnpj}}
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <sup><b>Serviço:</b></sup><br> {{$item->servico}}
                </td>
                <td>
                    <sup><b>Solicitante:</b></sup><br> {{$item->solicitante}}
                </td>
                <td>
                    <sup><b>Data:</b></sup><br> {{date('d/m/Y',strtotime($item->dataAlteracao))}}
                </td>
            </tr>
            <tr>
                <td colspan="4">
                    <sup><b>OBS:</b></sup><br> <textarea rows="50" cols="150" class="textarea semLinha">{{$obs}}</textarea>
                </td>
            </tr>
            <tr bgcolor="#E3E3E3">
                <td colspan="4" align="center"><h2><i>Valor Total do Orçamento</i></h2></td>
            </tr>
            @foreach ($total as $itemTotal )
                <tr>
                    <td colspan="3"><b>Total R$</b></td>
                    <td align="right">{{number_format($itemTotal->vlr_cobrar,2,',','.')}}</td>
                </tr>
                <tr>
                    <td colspan="3"><b>Total Cub</b></td>
                    <td align="right">{{number_format($itemTotal->cub_cobrar,2,',','.')}}</td>
                </tr>
            @endforeach

        </table>
        {{-- {{dd($produto)}} --}}
        {{-- <table class="table table-bordered" width='100%'>
            <tr>
                <th width="5%" >Cod</th>
                <th width="50%">Produto</th>
                <th width="5%">Un</th>
                <th width="10%">Qtd</th>
                <th width="10%">Unt</th>
                <th width="10%">Total</th>
                <th width="5%">Cobrar?</th>
            </tr>
            @foreach ($produto as $itemProd )
                <tr>
                    <td>{{$itemProd->cod_prod}}</td>
                    <td>{{$itemProd->descricao}}</td>
                    <td align="center">{{$itemProd->und}}</td>
                    <td align="right">{{number_format($itemProd->qtd,2,',','.')}}</td>
                    <td align="right">{{number_format($itemProd->vlr_cobrar/$itemProd->qtd,2,',','.')}}</td>
                    <td align="right">{{number_format($itemProd->vlr_cobrar,2,',','.')}}</td>
                    <td align="center">{{$itemProd->gera_fatura}}</td>
                </tr>
            @endforeach
            {{-- {{DD($total)}}; --}}
            {{-- @foreach ($total as $itemTotal )
                <tr bgcolor="#F3F3F3">
                    <td colspan="5"><b>Total</b></td>
                    <td align="right">{{number_format($itemTotal->vlr_cobrar,2,',','.')}}</td>
                </tr>
            @endforeach --}}

        {{-- </table> --}}
    @endforeach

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

    Obs:
    <b><i>
        <br>"Este valor está sendo considerado para a inclusão do seu contrato de compra e venda.""
        <br>"Valor reajustável em CUB"
        <br> Validade da proposta:{{$item->validadeProposta}} dias.
    </i></b>

</div>
