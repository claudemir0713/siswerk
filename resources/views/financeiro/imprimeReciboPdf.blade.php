<style>
    table,td,th {
        padding: 5px;
        border-collapse: collapse;
        font-family: 'Courier New', Courier, monospace;
        font-size: 8px
    }
    th {
        align:center;
        background: #f3f3f3;
    }
    .middle{
        vertical-align: middle !important;
    }
    .linha {
        border-bottom: 1px solid #ddd !important;
    }
    .topo {
        border-top: 1px solid #ddd !important;
    }
    .fonte-10{
        font-size: 10px !important;
    }
    .fonte-12{
        font-size: 12px !important;
    }

    .fonte-18{
        font-size: 18px !important;
    }
    .fonte-22{
        font-size: 22px !important;
    }
    .fonte-vermelha{
        color: red !important;
    }
</style>

<div class="container">
    <table class="table linha" width='100%'>
        <tr>
            <th width="80%" class="fonte-22 topo linha" align="center">RECIBO</th>
            <th width="20%" class="fonte-18 topo linha" align="center"><sup>NR.</sup> <i>{{number_format($N,0,'','.')}}</i></th>
        </tr>
    </table><br>
    <table class="table " width='100%'>
        <tr>
            <td width="100%" class="fonte-18" colspan="3" ><i>{{$empresa->EmpresaRazao}}</i></td>
        </tr>
        <tr>
            <td width="35%" class="fonte-12" colspan="2">{{$empresa->EmpresaEnder}}</td>
            <td width="35%" class="fonte-12">Bairro: {{$empresa->EmpresaBairro}}</td>
            <th width="30%" class="fonte-18" rowspan="3" align="right">
                <sup><b>R$</b></sup> <i>{{number_format(($recibo->Valor<0)?$recibo->Valor*-1:$recibo->Valor,2,',','.')}}</i>
            </th>

        </tr>
        <tr>
            <td width="35%" class="fonte-12">Cep: {{$empresa->EmpresaCep}}</td>
            <td width="35%" class="fonte-12">Cidade: {{$empresa->EmpresaMun}}</td>
            <td width="30%" class="fonte-12">UF: {{$empresa->EmpresaUf}}</td>
        </tr>
        <tr>
            <td width="70%" class="fonte-12" colspan="3">Fone: {{$empresa->EmpresaFone}}</td>
        </tr>
        <tr>
            <td width="100%" class="fonte-12 linha" colspan="4">CNPJ: {{$empresa->EmpresaCnpj}}</td>
        </tr>
    </table><br>
    <table class="table linha" width='100%'>
        <tr>
            <td class="fonte-10" colspan="3">
                <b>Recebi(emos) de:</b> {{$cliente->EmpresaRazao}}
            </td>
        </tr>
        <tr>
            <td class="fonte-10" colspan="3">
                <b>Endereço:</b> {{$cliente->EmpresaEnder}}
            </td>
        </tr>
        <tr>
            <td class="fonte-10">
                <b>Cep:</b> {{$cliente->EmpresaCep}}
            </td>
            <td class="fonte-10">
                <b>Cidade:</b> {{$cliente->EmpresaMun}}
            </td>
            <td class="fonte-10">
                <b>Uf:</b> {{$cliente->EmpresaUf}}
            </td>
        </tr>
        <tr>
            <td class="fonte-10" colspan="3">
                <b>O valor de:</b> {{$ValorExtenso}}
            </td>
        </tr>
        <tr>
            <td class="fonte-10" colspan="3">
                <b>Referente a:</b> Docto.{{$recibo->Dpl}} {{$recibo->Obs}}
            </td>
        </tr>
    </table><br><br>
    <table class="table" width="100%">
        <tr>
            <td width="30%" class="fonte-12 linha" align="center">{{date('d/m/Y',strtotime($recibo->DataPagto))}}</td>
            <td width="10%"></td>
            <td width="60%" class="fonte-12 linha" align="center"></td>
        </tr>
        <tr>
            <td width="30%" class="fonte-12" align="center">Data</td>
            <td width="10%"></td>
            <td width="60%" class="fonte-12" align="center">{{$empresa->EmpresaRazao}}</td>
        </tr>

    </table>
</div>
