<style>
    table,td,th {
        padding: 5px;
        border: 1px solid #ddd;
        border-collapse: collapse;
        font-family: Verdana, Geneva, Tahoma, sans-serif;
        font-size: 10px;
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

</style>
@php($count=0)
<div class="container">
    @foreach ($dadosFluxo as $item)
        <table class="table-bordered" width='100%'>
            <tr>
                <td colspan="5" align="center" bgcolor="#c3c3c3"><b><i>AUTORIZAÇÃO DE PAGAMENTO </i></b></td>
            </tr>
            <tr>
                <td colspan="3"><b>Fornecedor:</b> <i>{{$item->Razao}}</i></td>
                <td colspan="2"><b>Empreendimento:</b> <i>{{$item->Ca}}</i></td>
            </tr>
            <tr>
                <th>Nota:</th>
                <th>Dpl:</th>
                <th>Emissão:</th>
                <th>Vencimento:</th>
                <th>Valor:</th>
            </tr>
            <tr>
                <td>{{$item->NF}}</td>
                <td>{{$item->Dpl}}</td>
                <td>{{date('d/m/Y',strtotime($item->DataCom))}}</td>
                <td>{{date('d/m/Y',strtotime($item->DataVenc))}}</td>
                <td>R$ {{number_format($item->Valor*-1,2,',','.')}}</td>
            </tr>
            <tr>
                <td colspan="5">
                                <b>Obs</b><br>
                                @php( $obs = explode('\n',$item->Obs)  )
                                @foreach ($obs as $key => $obs1)
                                    {{$obs1}}<br>
                                @endforeach



                            </td>
            </tr>
            <tr>
                <td colspan="3">
                        <br><br><br>
                        ___________________________________________________________<br>
                        Assinatura

                </td>
                <td colspan="2" align="center">
                    <barcode code="{{$item->N}}" type="EAN13" height="0.4" text="0" />
                </td>

            </tr>
        </table><br><hr><br>

        @php(++$count)
        @if ($count==4)
            <pagebreak />
            @php($count=0)
        @endif
    @endforeach
</div>
