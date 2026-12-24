{{-- Espera $i, $c (ou null) e $clientesNota. --}}
<tr>
    <td>
        <select class="form-control nota-cliente sem-chosen" name="comprador[{{ $i }}][cod_cli]">
            <option value="">Escolha</option>
            @foreach ($clientesNota as $cod => $nome)
                <option value="{{ $cod }}" {{ $c && (int) $c->cod_cli === (int) $cod ? 'selected' : '' }}>{{ $nome }}</option>
            @endforeach
        </select>
    </td>
    <td><input class="form-control form-control-sm text-right nota-numero nota-percentual" data-casas="2" type="text" inputmode="decimal" name="comprador[{{ $i }}][percentual]" value="{{ isset($c->percentual) ? number_format($c->percentual, 2, ',', '.') : '' }}"></td>
    <td><button type="button" class="btn btn-sm btn-outline-danger nota-remover" title="Remover comprador"><span class="fas fa-trash"></span></button></td>
</tr>
