@php
    // uma folha por parcela: a nota com N parcelas gera N folhas, cada uma só com a sua parcela
    $exp = [];
    foreach ($folhas as $f0) {
        $ps = collect($f0['det']['parcelas'] ?? [])->values();
        if ($ps->count() < 2) { $exp[] = $f0; continue; }
        foreach ($ps as $k => $pc) { $f1 = $f0; $f1['det']['parcelas'] = [$pc]; $f1['parc'] = [$k + 1, $ps->count()]; $exp[] = $f1; }
    }
    $folhas = $exp;
    // cópias por página: 1 (folha inteira), 2 ou 4. Uma nota só sempre sai inteira (a folha não se repete); várias, sem escolha, saem 4 por página.
    $por = count($folhas) < 2 ? 1 : (in_array((int) ($por ?? 0), [1, 2, 4], true) ? (int) $por : 4);
    $lote = $por > 1;
@endphp
{!! '' !!}<style>
    body { font-family: arial; color: #000; font-size: 10pt; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 3.5mm; }
    td, th { border: .3mm solid #000; padding: 1.2mm 2mm; vertical-align: top; }
    td.sc { border: 0; padding: 0; }
    th { background-color: #eeeeee; font-size: 8pt; text-align: left; }
    h1 { font-size: 15pt; margin: 0; } .sub { font-size: 9pt; color: #333; }
    table.cab { border-bottom: .6mm solid #000; margin-bottom: 4mm; } table.cab td { border: 0; padding: 0 0 2mm 0; vertical-align: bottom; }
    td.num { text-align: right; font-size: 9pt; } td.num b { font-size: 12pt; }
    .r { display: block; font-size: 6.5pt; color: #333; } .v { display: block; font-size: 10pt; font-weight: bold; }
    td.d, th.d { text-align: right; white-space: nowrap; }
    .t { font-size: 8pt; font-weight: bold; margin: 3mm 0 1mm; }
    table.assina { margin-top: 16mm; } table.assina td.as { border: 0; border-top: .3mm solid #000; text-align: center; padding-top: 1.5mm; font-size: 9pt; } table.assina small { display: block; color: #444; font-size: 7.5pt; }
    table.dig { margin-top: 5mm; border-left: 2mm solid #15803d; } table.dig td.dg { border: .3mm solid #15803d; border-left: 0; background-color: #effbf3; padding: 2.5mm 4mm; font-size: 9pt; line-height: 1.45; }
    table.dig.pend { border-left-color: #b45309; } table.dig.pend td.dg { border-color: #b45309; background-color: #fff7ea; }
    table.dig.rec { border-left-color: #b91c1c; } table.dig.rec td.dg { border-color: #b91c1c; background-color: #fff1f1; }
    .dgt { font-weight: bold; font-size: 9.5pt; margin-bottom: 1mm; } .dgc { margin-top: 1mm; }
    .rodape { font-size: 7.5pt; color: #444; border-top: .2mm solid #999; padding-top: 1.5mm; margin-top: 4mm; }
    .q4 { font-size: 7.4pt; } .q4 h1 { font-size: 9.4pt; white-space: nowrap; } .q4 .sub { font-size: 7.4pt; } .q4 td.num { font-size: 7.4pt; white-space: nowrap; } .q4 td.num b { font-size: 9.4pt; }
    .q4 table { margin-bottom: 3mm; } .q4 td, .q4 th { padding: 1mm 1.5mm; font-size: 7.4pt; } .q4 th { font-size: 6.5pt; } .q4 table.cab td { padding: 0 0 1.2mm 0; } .q4 table.cab { margin-bottom: 4mm; }
    .q4 .r { font-size: 5.8pt; } .q4 .v { font-size: 8.4pt; } .q4 .t { font-size: 7pt; margin: 2mm 0 1mm; }
    .q4 table.dig { margin-top: 3mm; border-left-width: 1.4mm; } .q4 table.dig td.dg { padding: 1.8mm 2.5mm; font-size: 7pt; line-height: 1.35; } .q4 .dgt { font-size: 7.4pt; margin-bottom: .8mm; }
    .q4 table.assina { margin-top: 14mm; } .q4 table.assina td.as { font-size: 7.4pt; } .q4 table.assina small { font-size: 6.4pt; } .q4 .rodape { font-size: 5.8pt; margin-top: 3mm; }
    table.grade td.cel.um { width: 185mm; }
    table.grade td.cel { border: 0; padding: 5mm 0 6mm 5mm; width: 80mm; height: 138mm; vertical-align: top; }
    /* margem de 15 mm (10 da página + 5) à esquerda e no topo de cada via recortada; no meio, 15 mm depois da linha de corte */
    table.grade td.cel.c1 { padding-right: 10mm; } table.grade td.cel.c2 { padding-left: 15mm; } table.grade td.cel.l2 { padding-top: 15mm; } table.grade td.cel.dir { border-right: .3mm dashed #666; } table.grade td.cel.bx { border-bottom: .3mm dashed #666; }
</style>
@if (! $lote)
    @foreach ($folhas as $i => $f)
        @if ($i > 0)<pagebreak />@endif
        @include('suprimentos._autorizacao_folha_pdf', ['f' => $f, 'compacto' => false])
    @endforeach
@else
    {{-- cada via é um bloco posicionado na página (A4: 210 x 297 mm); fora de tabela, para o mPDF não encolher nada.
         Margem de 15 mm à esquerda e no topo de cada via recortada; linhas de corte no meio da folha (x = 105, y = 148,5). --}}
    @foreach (array_chunk($folhas, $por) as $i => $grupo)
        @if ($i > 0)<pagebreak />@endif
        @foreach ($grupo as $k => $f)
            @php
                $col = $por === 4 ? $k % 2 : 0; $lin = $por === 4 ? intdiv($k, 2) : $k;
                $x = $por === 4 ? ($col === 0 ? 15 : 120) : 15; $y = $lin === 0 ? 15 : 163.5; $w = $por === 4 ? 80 : 180;
            @endphp
            <div style="position:absolute; left:{{ $x }}mm; top:{{ $y }}mm; width:{{ $w }}mm; height:120mm">@include('suprimentos._autorizacao_folha_pdf', ['f' => $f, 'compacto' => true])</div>
        @endforeach
        @if ($por === 4 && count($grupo) > 1)<div style="position:absolute; left:105mm; top:8mm; width:.1mm; height:{{ count($grupo) > 2 ? 281 : 140 }}mm; border-left:.3mm dashed #666"></div>@endif
        @if (count($grupo) > ($por === 4 ? 2 : 1))<div style="position:absolute; left:8mm; top:148.5mm; width:194mm; height:.1mm; border-top:.3mm dashed #666"></div>@endif
    @endforeach
@endif
