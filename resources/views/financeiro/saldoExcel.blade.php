<table class="table linha" width='100%'>
    <tr >
        <td align="center" class="fonte-18 linha">Extrato por Portador</td>
    </tr>
    <tr>
        <td align="" >
            Data da {{($dateForm['TipoData'] == 'DataPagto')? ' Baixa ': ' Conciliação ' }} de: {{date('d/m/Y',strtotime($dateForm['dtI']))}} até:  {{date('d/m/Y',strtotime($dateForm['dtF']))}}
        </td>
    </tr>
    <tr>
        <td class="fonte-12" >
            <i><b>Portador:</b> {{($fluxo[0]->CodBancoMov)}} - {{($fluxo[0]->Banco)}}</i>
        </td>
    </tr>
</table>
<table class="table linha" width='100%'>
    <thead>
        <tr>
            <th>Cod.</th>
            <th>Descrição Conta</th>
            <th>Valor Baixa</th>
            <th>Saldo</th>
            <th>Data Baixa</th>
            <th>Data Conciliação</th>
            <th>Identi.</th>
            <th>Pessoa</th>
            <th>Detalh.</th>
        </tr>
    </thead>
    <tbody>
        @php
            $saldo = $saldoInicial;
            $movC = 0;
            $movD = 0;
        @endphp
        @foreach ( $fluxo as $item )
            {{-- {{dd($item)}} --}}
            @php
                ($item->ValorVenc>0)? $fonte ='': $fonte ='fonte-vermelha';
                $saldo += $item->ValorVenc;
                ($saldo>0)? $fonteSaldo ='': $fonteSaldo ='fonte-vermelha';

                $movC += ($item->ValorVenc>0)? $item->ValorVenc :0 ;
                $movD += ($item->ValorVenc<0)? $item->ValorVenc :0 ;

            @endphp
            <tr class="linha">
                <td class="linha">{{$item->CodConta}}</td>
                <td class="linha">{{$item->Conta}}</td>
                <td class="linha {{$fonte}}" align="right">{{number_format($item->ValorVenc,2,',','.')}}</td>
                <td class="linha {{$fonteSaldo}}" align="right">{{number_format($saldo,2,',','.')}}</td>
                <td class="linha" align="center">{{date('d/m/Y',strtotime($item->DataPagto))}}</td>
                <td class="linha" align="center">{{date('d/m/Y',strtotime($item->DataConc))}}</td>
                <td class="linha">{{$item->Doc}}</td>
                <td class="linha">{{$item->Razao}}</td>
                <td class="linha">{{$item->Obs}}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<table class="table">
    <tr>
        <td class="linha"><b><i>Saldo Inicial</i></b></td>
        <td align="right" class={{($saldoInicial<0)? " fonte-vermelha":""}}><b>{{number_format($saldoInicial,2,',','.')}}</b></td>
        <td class="linha"><b><i>Saldo Inicial a Conciliar</i></b></td>
        <td align="right" class={{($saldoInicialAc<0)? "fonte-vermelha":""}}><b>{{number_format($saldoInicialAc,2,',','.')}}</b></td>
    </tr>
    <tr>
        <td class="linha">Total de Créditos</td>
        <td align="right">{{number_format($movC,2,',','.')}}</td>
        <td class="linha">Créditos a Conciliar no período</td>
        <td align="right">{{number_format($movAcC,2,',','.')}}</td>
    </tr>
    <tr>
        <td class="linha">Total de Débitos</td>
        <td align="right" class="fonte-vermelha">{{number_format($movD,2,',','.')}}</td>
        <td class="linha">Débitos a Conciliar no período</td>
        <td align="right" class="fonte-vermelha">{{number_format($movAcD,2,',','.')}}</td>
    </tr>
    <tr >
        <td class="linha">Total de Mov.</td>
        <td align="right" class={{($movC+$movD<0)? "fonte-vermelha":""}}>{{number_format($movC+$movD,2,',','.')}}</td>
        <td class="linha">Mov. a Conciliar no período</td>
        <td align="right" class={{(($movAcC+$movAcD)<0)? "fonte-vermelha":""}}>{{number_format($movAcC+$movAcD,2,',','.')}}</td>
    </tr>
    <tr >
        <td class="linha"><b><i>Saldo Final</i></b></td>
        <td align="right" class={{($saldo<0)? "fonte-vermelha":""}}><b>{{number_format($saldo,2,',','.')}}</b></td>
        <td class="linha"><b><i>Saldo Real</i></b></td>
        <td align="right" class={{($saldoRel<0)? "fonte-vermelha":""}}><b>{{number_format($saldoRel,2,',','.')}}</b></td>
    </tr>
</table>
