@php
    use App\Helpers\Helper;
    // Se quiser formatar, usa o doc já limpo e aplica máscara aqui
    $cpf_cnpj = $doc; // 11 dígitos
@endphp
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

<table class="bordaSimples font10" width="100%" border="0" cellspacing="0" cellpadding="2">
    <tr>
        <th colspan="4" align="left">PROMITENTE(s) COMPRADOR(es):</th>
    </tr>

    <tr>
        <td width="18%">Nome</td>
        <td width="52%"><b>{{ $cliente->Nome ?? $cliente->Razao ?? '' }}</b></td>
        <td width="15%">Data Nascimento</td>
            <td>
                {{ !empty($representantes[0]['data_nascimento'])
                    ? Helper::formataData($representantes[0]['data_nascimento'])
                    : ''
                }}
            </td>
    </tr>

    <tr>
        <td>Nacionalidade</td>
        <td>{{ $representantes[0]['naturalidade'] ?? '' }}</td>
        <td>Profissão</td>
        <td>{{ $representantes[0]['profissao'] ?? '' }}</td>
    </tr>

    <tr>
        <td>CPF</td>
        <td>{{ Helper::formataCpfCnpj($cpf_cnpj) }}</td>
        <td>CNH n°</td>
        <td>{{ $representantes[0]['cnh'] ?? '' }}</td>
    </tr>

    <tr>
        <td>Estado Civil</td>
        <td>{{ $representantes[0]['estado_civil'] ?? '' }}</td>
        <td>Telefone</td>
        <td>{{ $cliente->Fone ?? '' }}</td>
    </tr>

    <tr>
        <td>Endereço</td>
        <td colspan="3">
            {{ $cliente->Ender ?? '' }}
            @if(!empty(trim($cliente->Ender ?? '')) && !empty(trim($cliente->Bairro ?? '')))
                ,
            @endif
            {{ $cliente->Bairro ?? '' }}
        </td>
    </tr>

    <tr>
        <td>Cidade / Estado</td>
        <td>{{ $cliente->Mun ?? '' }} / {{ $cliente->Uf ?? '' }}</td>
        <td>CEP</td>
        <td>{{ $cliente->Cep ?? '' }}</td>
    </tr>

    <tr>
        <td>E-mail</td>
        <td colspan="3">{{ $cliente->Email ?? '' }}</td>
    </tr>
</table>

