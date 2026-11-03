<style>
    table.borda {
        border-collapse: collapse;
        background: #FFF;
        width: 100%;
    }

    table.borda td {
        border-bottom: 1px solid black;
        /* border-left: 1px solid black; */
        padding: 0.20em;
    }

    table.borda th {
        border: 1px solid black;
        background: #F0FFF0;
        padding: 0.20em;
    }
    table tr td:first-child,
    table tr th:first-child {
        border-left: 0;
    }

    /* ******************bordaSimples**************************** */
    table.bordaSimples {
            border-collapse: collapse;
            background: #FFF;
            width: 100%;
        }
        table.bordaSimples td {
            border: 1px solid black;
            padding: 0.20em;
        }

    /* ******************bordaSimples**************************** */
    table.semBordas {
            border-collapse: collapse;
            background: #FFF;
            width: 100%;
        }
        table.semBordas td {
            border: 0px solid black;
            padding: 0.20em;
        }

    /* ******************fonte**************************** */
        .fontArial{
            font-family: Arial, Helvetica, sans-serif;
        }
        .font7{
            font-size: 7px;
        }
        .font10{
            font-size: 10px;
        }
        .font12{
            font-size: 12px;
        }
</style>

@php
    use App\Helpers\Helper;
@endphp

<table class="bordaSimples font10" width="100%" border="0" cellspacing="0" cellpadding="2">
    <tr>
        <th colspan="4" align="left">PROMITENTE(s) COMPRADOR(es):</th>
    </tr>

    <tr>
        <td width="18%">Razão Social</td>
        <td width="52%"><b>{{ $comprador['razao_social'] }}</b></td>
        <td width="15%">Constituição</td>
        <td width="15%">{{ Helper::formataData($comprador['constituicao']) }}</td>
    </tr>

    <tr>
        <td>CNPJ</td>
        <td>{{ Helper::formataCpfCnpj($comprador['cnpj']) }}</td>
        <td>JUCESC</td>
        <td>{{ $comprador['jucesc'] }}</td>
    </tr>

    <tr>
        <td>Atividade</td>
        <td>{{ $comprador['atividade'] }}</td>
        <td>Telefone</td>
        <td>{{ $comprador['telefone'] }}</td>
    </tr>

    <tr>
        <td>Sede</td>
        <td colspan="3">{{ $comprador['sede'] }}</td>
    </tr>

    <tr>
        <td>Cidade / Estado</td>
        <td>{{ $comprador['cidade'] }} / {{ $comprador['uf'] }}</td>
        <td>Bairro</td>
        <td>{{ $comprador['bairro'] }}</td>
    </tr>

    <tr>
        <td>E-mail</td>
        <td>{{ $comprador['email'] }}</td>
        <td>CEP</td>
        <td>{{ $comprador['cep'] }}</td>
    </tr>

    {{-- Representantes (repete o bloco) --}}
    @foreach ($comprador['representante'] as $item )
        <tr>
            <td>Representante</td>
            <td>{{ $item['nome'] }}</td>
            <td>Data Nascimento</td>
            <td>
                {{ !empty($representantes[0]['data_nascimento'])
                    ? Helper::formataData($representantes[0]['data_nascimento'])
                    : ''
                }}
            </td>
        </tr>

        <tr>
            <td>Naturalidade</td>
            <td>{{ $item['naturalidade'] }}</td>
            <td>Profissão</td>
            <td>{{ $item['profissao'] }}</td>
        </tr>

        <tr>
            <td>CPF</td>
            <td>
                {{ !empty($representantes[0]['cpf'])
                    ? Helper::formataData($representantes[0]['cpf'])
                    : ''
                }}
            </td>
            <td>C.I.</td>
            <td>{{ $item['ci'] }}</td>
        </tr>
    @endforeach

</table>

