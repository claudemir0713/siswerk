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
    .riscado{
    text-decoration: line-through !important;
    color: red !important;
    }

    .vermelho{
        color: red !important;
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
    <table class="table table-bordered" width='100%'>
        <thead>
            <tr>
                <th align="center"  width="5%">#</th>
                <th align="center"  width="10%">Empreendimento</th>
                <th align="center"  width="5%">Unidade</th>
                <th align="center"  width="20%">Cliente</th>
                <th align="center"  width="10%">tipo</th>
                <th align="center"  width="10%">Serviço</th>
                <th align="center"  width="30%">Desc</th>
                <th align="center"  width="10%">Situação</th>
                <th align="center"  width="10%">R$</th>
                <th align="center"  width="5%">Cob.Gerada</th>
            </tr>
        </thead>
        <tbody>
        @php
            $valorD = 0;
            $valorC = 0;
        @endphp
        @foreach ($alteracao as $item )
            @php
                if($item->status != 'Cancelado'){
                    ($item->Tipo == 'Crédito') ? $valorC = $valorC + $item->vlr_alteracao : $valorD = $valorD + $item->vlr_alteracao;
                }

                if($item->status == 'Cancelado'){
                    $class="class='riscado'";
                }elseif($item->status == 'Crédito'){
                    $class="class='riscado'";
                }
            @endphp
            <tr>
                <td   align="center">{{$item->Id}}</td>
                <td   >{{$item->Ca}}</td>
                <td   align="center">{{$item->no_apto}}</td>
                <td   >{{$item->cliente}}</td>
                <td   align="center">{{$item->Tipo}}</td>
                <td   align="center">{{$item->servico}}</td>
                <td   align=""><b><i>{{$item->descricao}}</i></b><br>{{($item->obs)}}</td>
                <td   align="center">{{$item->status}}</td>
                <td   align="right">{{number_format($item->vlr_alteracao,2,',','.')}}</td>
                <td   align="center">{{$item->cobranca_gerada}}</td>
            </tr>
        </tbody>
        @endforeach
        <tr bgcolor="#c3c3c3">
            <td colspan="8">Total Débitos</td>
            <td colspan="2" align="right">{{number_format($valorD,2,',','.')}}</td>
        </tr>
        <tr bgcolor="#c3c3c3">
            <td colspan="8">Total Créditos</td>
            <td colspan="2" align="right">{{number_format($valorC,2,',','.')}}</td>
        </tr>
        <tr bgcolor="#c3c3c3">
            <td colspan="8">Saldo</td>
            <td colspan="2" align="right">{{number_format($valorD - $valorC,2,',','.')}}</td>
        </tr>
    </table>

</div>
