{{-- O tipo do imóvel da linha é gravado na coluna "descricao". Espera $i, $r (ou null) e $tiposRegistro. --}}
@php $tipoAtual = $r->descricao ?? ''; @endphp
<tr>
    <td>
        <input type="hidden" name="registro[{{ $i }}][id]" value="{{ $r->id ?? '' }}">
        <select class="form-control form-control-sm nota-busca sem-chosen" name="registro[{{ $i }}][descricao]">
            <option value="">Escolha</option>
            @if ($tipoAtual !== '' && !in_array($tipoAtual, $tiposRegistro))
                <option value="{{ $tipoAtual }}" selected>{{ $tipoAtual }}</option>
            @endif
            @foreach ($tiposRegistro as $tipo)
                <option value="{{ $tipo }}" {{ $tipoAtual === $tipo ? 'selected' : '' }}>{{ $tipo }}</option>
            @endforeach
        </select>
    </td>
    <td><input class="form-control form-control-sm" type="text" name="registro[{{ $i }}][matricula]" maxlength="40" value="{{ $r->matricula ?? '' }}"></td>
    <td><input class="form-control form-control-sm" type="text" name="registro[{{ $i }}][inscricao_imobiliaria]" maxlength="60" value="{{ $r->inscricao_imobiliaria ?? '' }}"></td>
    <td><input class="form-control form-control-sm" type="text" name="registro[{{ $i }}][cib]" maxlength="20" value="{{ $r->cib ?? '' }}"></td>
    <td><input class="form-control form-control-sm text-right nota-numero" data-casas="4" type="text" inputmode="decimal" name="registro[{{ $i }}][area]" value="{{ isset($r->area) ? number_format($r->area, 4, ',', '.') : '' }}"></td>
    <td><input class="form-control form-control-sm text-right nota-numero nota-valor" data-casas="2" type="text" inputmode="decimal" name="registro[{{ $i }}][valor]" value="{{ isset($r->valor) ? number_format($r->valor, 2, ',', '.') : '' }}"></td>
    <td><button type="button" class="btn btn-sm btn-outline-danger nota-remover" title="Remover linha"><span class="fas fa-trash"></span></button></td>
</tr>
