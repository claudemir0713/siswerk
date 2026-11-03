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
    .vermelha{
        color: red!important ;
    }
    .branca{
        color: white!important ;
    }
    .Courier{
        font-family: 'Courier New', Courier, monospace
    }
    .fonte-10{
        font-size: 10px !important;
    }
    .fonte-8{
        font-size: 8px !important;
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
        </tr>
    </table><hr>
    <table class="table table-bordered fonte-10 Courier" width='100%'>
        <tr>
            <td align="center" bgcolor="#e3e3e3">
                <b>Raltórios de notas emitidas entre {{date('d/m/Y',strtotime($dtI))}} e {{date('d/m/Y',strtotime($dtF))}}</b>
                <br><sub><b><i>( {{$Lanc}} )</i></b></sub>
            </td>
        </tr>
    </table>
    <table class="table table-bordered fonte-8 Courier" width='100%'>
        <thead>
            <tr>
                <th width='10%'>Nf</th>
                <th width='10%'>Data</th>
                <th width='30%'>Cliente</th>
                <th width='20%'>Empreendimento</th>
                <th width='20%'>Despesa</th>
                <th width='10%'>R$ Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($DadosNf as $item )
                <tr>
                    <td align="center">{{$item->NF}}</td>
                    <td align="center">{{date('d/m/Y',strtotime($item->DataCom))}}</td>
                    <td>{{$item->Razao}}</td>
                    <td>{{$item->Ca}}</td>
                    <td>{{$item->Conta}}</td>
                    <td align="right">{{number_format( ($item->Valor<0) ? $item->Valor*-1 : $item->Valor ,2,',','.')}}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

</div>
