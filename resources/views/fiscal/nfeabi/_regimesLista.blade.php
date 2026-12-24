@php $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ','); @endphp
<div class="table-responsive">
    <table class="table nfe-tabela">
        <thead><tr><th>Regime</th><th>CST / cClassTrib</th><th>Cálculo</th><th>Redutores</th><th>Empreendimentos</th><th>Situação</th><th class="text-right">Ação</th></tr></thead>
        <tbody>
        @forelse ($regimes as $r)
            <tr>
                <td><b>{{ $r->nome }}</b><span class="nfe-sub">código {{ $r->codigo }}</span></td>
                <td class="text-nowrap">{{ $r->cst }} / {{ $r->cclasstrib }}</td>
                <td>{{ $r->calculo === 'fixa' ? $pct($r->percentual).'% sobre o recebido' : 'Alíquotas com redução de '.$pct($r->percentual).'%' }}</td>
                <td>{{ $r->redutores ? 'Descontam' : 'Não entram' }}</td>
                <td>{{ (int) ($uso[$r->codigo] ?? 0) }}</td>
                <td><span class="nfe-situacao {{ $r->ativo ? 'nfe-situacao-ok' : 'nfe-situacao-cancelada' }}">{{ $r->ativo ? 'Ativo' : 'Inativo' }}</span></td>
                <td><div class="nfe-acoes"><button type="button" class="btn nfe-btn-claro nfeabi-regime-editar" data-regime='@json($r)'><span class="fas fa-edit"></span> Editar</button></div></td>
            </tr>
        @empty
            <tr><td colspan="7" class="nfe-vazio"><span class="fas fa-inbox"></span> Nenhum regime cadastrado.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
