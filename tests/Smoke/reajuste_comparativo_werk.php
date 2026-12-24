<?php
// Comparativo Werk x SisWerk do reajuste (somente leitura + simulacao). SO roda em COPIA ISOLADA (nome com "smoke"):
// DB_DATABASE_FINANCEIRO=werk_smoke_fin32_YYYYMMDD php tests/Smoke/reajuste_comparativo_werk.php
// - Werk: carrega o proprio arquivo do motor (D:\web\werk\...\RecCobrancaService.php), sem reescrever a conta.
// - SisWerk: ComReajusteService::calcularParcela (a mesma funcao do calculo definitivo).
// - Indices de teste (IPCA em com_indice_valores) entram DENTRO de uma transacao InnoDB desfeita no fim. Nada e importado, nada grava no fluxo.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Comercial\ComReajusteService;

config(['comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro');
if (stripos($db->getDatabaseName(), 'smoke') === false) { fwrite(STDERR, "RECUSADO: a base '" . $db->getDatabaseName() . "' nao e uma copia de smoke.\n"); exit(2); }
DB::setDefaultConnection('financeiro');
echo 'base: ' . $db->getDatabaseName() . "\n";
$werkArq = 'D:/web/werk/app/Services/Recebiveis/RecCobrancaService.php';
if (!is_file($werkArq)) { fwrite(STDERR, "motor do Werk nao encontrado\n"); exit(2); }
require_once $werkArq;

class WerkMotor extends \App\Services\Recebiveis\RecCobrancaService
{
    public function rodar($l, $mes, $moedas) { $this->calcular($l, $mes, $moedas); }
    public function renegociadas($colecao) { $p = new ReflectionProperty(\App\Services\Recebiveis\RecCobrancaService::class, 'renegociadas'); $p->setValue($this, $colecao); }
}

$sis = new ComReajusteService(); $werk = new WerkMotor(); $moedas = $db->table('moedas')->pluck('moeda', 'id');
$cubDe = function ($m) use ($db) { return (float) $db->table('cub')->where('ano', (int) substr($m, 0, 4))->where('mes', (int) substr($m, 5, 2))->value('valor_cub'); };
function mm($k, $n) { return date('Y-m', strtotime($k . '-01 ' . ($n >= 0 ? '+' : '-') . abs($n) . ' month')); }

// ---------------------------------------------------------------- parametros do contrato de teste
$BASE = '2024-06'; $E = '2026-03'; $MI = '2026-12'; $REF = '2026-12-10'; $MULTA = 2.0; $MORA = 1.0; $cot = $cubDe($BASE);
echo "CUB base $BASE = $cot | CUB $E = " . $cubDe($E) . " | CUB $MI = " . $cubDe($MI) . "\n";

$db->beginTransaction();
$out = ['parametros' => compact('BASE', 'E', 'MI', 'REF', 'MULTA', 'MORA', 'cot'), 'casos' => []];
try {
    // variacoes do IPCA a partir do legado (so dentro da transacao)
    $ipcaId = (int) $db->table('com_indices')->where('codigo', 'IPCA')->value('id');
    $niv = []; foreach ($db->table('moeda_ptax')->where('moeda_id', 4)->orderBy('data')->get(['ano', 'mes', 'valor']) as $r) { $niv[sprintf('%04d-%02d', $r->ano, $r->mes)] = (float) $r->valor; }
    $carregar = function (string $modo) use ($db, $ipcaId, $niv) {
        $db->table('com_indice_valores')->where('indice_id', $ipcaId)->delete();
        foreach ($niv as $k => $v) {
            $a = mm($k, -1); if (!isset($niv[$a])) { continue; }
            $pct = ($v / $niv[$a] - 1) * 100;
            if ($modo === 'ref6' || $modo === 'apl6') { $pct = round($pct, 6); } elseif ($modo === 'apl0') { $pct = max(0, round($pct, 2)); } else { $pct = round($pct, 2); }
            $comp = ($modo === 'ref6') ? $k : mm($k, 2);   // apl*: chave = mes de aplicacao (referencia + defasagem 2 do legado)
            $db->table('com_indice_valores')->insert(['indice_id' => $ipcaId, 'competencia' => $comp, 'revisao' => 1, 'valor' => null, 'percentual' => $pct, 'publicacao' => null, 'fonte' => 'simulacao: legado moeda_ptax', 'situacao' => 'VIGENTE', 'created_at' => now()]);
        }
    };
    $regra = function (array $o = []) use ($BASE, $MULTA, $MORA) {
        return (object) ($o + ['indice_ate' => 'CUB-SC', 'competencia_base' => $BASE, 'periodicidade' => 'MENSAL', 'defasagem_meses' => 0, 'proporcionalidade' => 'NENHUMA', 'arredondamento' => 'CENTAVOS',
            'indice_apos' => 'IPCA', 'defasagem2_meses' => 2, 'juros_pct' => 0, 'juros_base' => 'MENSAL', 'juros_modalidade' => null, 'validada_juridico' => 1, 'multa_pct' => $MULTA, 'mora_pct_mes' => $MORA, 'versao' => 1, 'indice_pendente' => 'BLOQUEAR']);
    };
    $evento = (object) ['data_evento' => $E . '-15'];

    // ---- Werk: valor corrigido (cobranca) e devido (baixa: multa e juros compostos por dia sobre o corrigido)
    $werkCalc = function (array $p, string $mesIndice, ?string $pgto = null) use ($werk, $moedas, $BASE, $cot, $E, $MULTA, $MORA, $REF) {
        $l = (object) ['N' => $p['n'] ?? 1, 'Dpl' => 'T', 'DataVenc' => $p['venc'], 'Valor' => $p['valor'], 'valor_em_cub' => null, 'moeda_id' => 1, 'valor_cotacao' => $p['cot'] ?? $cot,
            'entrega_moeda_id' => !empty($p['entregue']) ? 4 : null, 'entrega_data' => !empty($p['entregue']) ? $E . '-15' : null, 'entrega_acrescimo' => $p['acr'] ?? 0];
        $werk->rodar($l, $mesIndice, $moedas);
        $pgto = $pgto ?: $REF; $dias = $pgto > $p['venc'] ? (int) round((strtotime($pgto) - strtotime($p['venc'])) / 86400) : 0;
        $l->dias = $dias; $l->multa_w = $dias ? round($l->valor_cobrar * $MULTA / 100, 2) : 0; $l->juros_w = $dias ? round($l->valor_cobrar * (pow(1 + $MORA / 100, $dias / 30) - 1), 2) : 0;
        $l->devido = round($l->valor_cobrar + $l->multa_w + $l->juros_w, 2);
        return $l;
    };
    // ---- SisWerk
    $sisCalc = function (array $p, $r, ?object $ev) use ($sis, $REF) {
        $rec = (object) ['ordem' => 1, 'tipo' => 'MENSAL', 'vencimento' => $p['venc'], 'valor_original' => $p['valor'], 'valor_recebido' => $p['pago'] ?? 0];
        return $sis->calcularParcela($r, (object) [], $rec, $ev, $REF, false);
    };
    $linha = function (string $caso, string $descr, $w, $s, array $extra = []) use (&$out) {
        $w_corr = (float) $w->valor_cobrar; $s_corr = round($s['valor_original'] + $s['correcao'] + $s['juros'], 2);
        $reg = ['caso' => $caso, 'descricao' => $descr,
            'werk' => ['original' => (float) $w->Valor, 'corrigido' => $w_corr, 'multa' => $w->multa_w, 'juros' => $w->juros_w, 'devido' => $w->devido, 'memoria' => $w->memoria, 'avisos' => $w->avisos],
            'sis' => ['original' => (float) $s['valor_original'], 'correcao' => $s['correcao'], 'juros_adicionais' => $s['juros'], 'multa' => $s['multa'], 'mora' => $s['mora'], 'abatimentos' => $s['abatimentos'], 'corrigido' => $s_corr,
                'valor_atualizado' => $s['valor_atualizado'], 'fase' => $s['fase'], 'fator' => $s['fator'], 'pendencias' => $s['pendencias']],
            'dif_corrigido' => round($s_corr - $w_corr, 2), 'dif_exigivel' => round($s['valor_atualizado'] - $w->devido, 2)] + $extra;
        $out['casos'][] = $reg;
        printf("%-8s %-58s Werk corr %10.2f devido %10.2f | Sis corr %10.2f exig %10.2f | dif corr %9.2f exig %9.2f\n", $caso, mb_substr($descr, 0, 58), $w_corr, $w->devido, $s_corr, $s['valor_atualizado'], $reg['dif_corrigido'], $reg['dif_exigivel']);
    };

    echo "\n=== variante A: IPCA do SisWerk por MES DE REFERENCIA (defasagem2 = 2), variacao com 6 casas ===\n";
    $carregar('ref6');
    $ra = $regra();
    $p = ['venc' => '2026-09-10', 'valor' => 10000.0];
    $linha('A1', 'antes das chaves, vencida 10/09/2026, sem pagamento', $werkCalc($p, $MI), $sisCalc($p, $ra, null));
    // pagamento parcial antes das chaves: Werk divide o titulo no pagamento (residual proporcional ao devido), SisWerk subtrai o recebido nominal
    $pPar = ['venc' => '2026-01-10', 'valor' => 10000.0]; $pagoDia = '2026-02-10'; $pago = 3000.0;
    $w1 = $werkCalc($pPar, '2026-02', $pagoDia);
    $residual = round(10000.0 * (1 - $pago / $w1->devido), 2);
    $wRes = $werkCalc(['venc' => '2026-01-10', 'valor' => $residual], $MI);
    $linha('A2', 'antes das chaves, pagamento parcial R$ 3.000 em 10/02/2026', $wRes, $sisCalc($pPar + ['pago' => $pago], $ra, null), ['werk_residual_nominal' => $residual, 'werk_devido_no_pagamento' => $w1->devido]);
    $pD = ['venc' => '2026-06-10', 'valor' => 10000.0, 'entregue' => true];
    $linha('A3', 'apos as chaves (entrega 03/2026), venc. 10/06/2026, sem juros adic.', $werkCalc($pD, $MI), $sisCalc($pD, $ra, $evento));
    $pAcr = $pD + ['acr' => 0.5];
    $rSim = $regra(['juros_pct' => 0.5, 'juros_modalidade' => 'SIMPLES']); $rCom = $regra(['juros_pct' => 0.5, 'juros_modalidade' => 'COMPOSTO']);
    $linha('A4s', 'apos as chaves, acrescimo 0,5% a.m. (SisWerk SIMPLES)', $werkCalc($pAcr, $MI), $sisCalc($pAcr, $rSim, $evento));
    $linha('A4c', 'apos as chaves, acrescimo 0,5% a.m. (SisWerk COMPOSTO)', $werkCalc($pAcr, $MI), $sisCalc($pAcr, $rCom, $evento));
    $pAt = ['venc' => '2026-01-10', 'valor' => 10000.0, 'entregue' => true];
    $linha('A5', 'parcela vencida ANTES da entrega e cobrada DEPOIS (venc. 10/01/2026)', $werkCalc($pAt, $MI), $sisCalc($pAt, $ra, $evento));
    $w6 = $werkCalc($pD, '2026-08', '2026-08-10'); $res6 = round(10000.0 * (1 - $pago / $w6->devido), 2);
    $w6b = $werkCalc(['venc' => '2026-06-10', 'valor' => $res6, 'entregue' => true], $MI);
    $linha('A6', 'apos as chaves, pagamento parcial R$ 3.000 em 10/08/2026', $w6b, $sisCalc($pD + ['pago' => $pago], $ra, $evento), ['werk_residual_nominal' => $res6, 'werk_devido_no_pagamento' => $w6->devido]);

    echo "\n=== variante B: IPCA do SisWerk por MES DE APLICACAO (chave = referencia + 2, defasagem2 = 0), 6 casas ===\n";
    $carregar('apl6'); $rb = $regra(['defasagem2_meses' => 0]);
    $linha('B3', 'apos as chaves, venc. 10/06/2026, sem juros adic.', $werkCalc($pD, $MI), $sisCalc($pD, $rb, $evento));
    $linha('B5', 'parcela vencida ANTES da entrega e cobrada DEPOIS', $werkCalc($pAt, $MI), $sisCalc($pAt, $rb, $evento));

    $rbS = $regra(['defasagem2_meses' => 0, 'juros_pct' => 0.5, 'juros_modalidade' => 'SIMPLES']); $rbC = $regra(['defasagem2_meses' => 0, 'juros_pct' => 0.5, 'juros_modalidade' => 'COMPOSTO']);
    $linha('B4s', 'apos as chaves, acrescimo 0,5% a.m. (SIMPLES, janela igual)', $werkCalc($pAcr, $MI), $sisCalc($pAcr, $rbS, $evento));
    $linha('B4c', 'apos as chaves, acrescimo 0,5% a.m. (COMPOSTO, janela igual)', $werkCalc($pAcr, $MI), $sisCalc($pAcr, $rbC, $evento));
    // parcela a vencer: o Werk corrige ate o mes do indice; o SisWerk so calcula parcela vencida (calcular filtra vencimento <= data de referencia) e, direto, pede o indice do mes do vencimento
    $pFut = ['venc' => '2027-01-10', 'valor' => 10000.0, 'entregue' => true]; $wF = $werkCalc($pFut, $MI); $sF = $sisCalc($pFut, $rb, $evento);
    echo 'A7 parcela a vencer (10/01/2027): Werk corrigido ' . $wF->valor_cobrar . ' | SisWerk pendencias: ' . implode('; ', $sF['pendencias']) . "\n";
    $out['a_vencer'] = ['werk_corrigido' => $wF->valor_cobrar, 'sis_pendencias' => $sF['pendencias']];
    echo "\n=== variante C: igual a B, mas variacao com 2 casas (como o Werk arredonda), sem piso em zero ===\n";
    $carregar('apl2');
    $linha('C3', 'apos as chaves, venc. 10/06/2026 (variacao 2 casas, sem piso)', $werkCalc($pD, $MI), $sisCalc($pD, $rb, $evento));
    $meses = []; for ($m = mm($E, 1); $m <= $MI; $m = mm($m, 1)) { $ref = mm($m, -2); $ant = mm($m, -3); $meses[$m] = round(($niv[$ref] / $niv[$ant] - 1) * 100, 2); }
    echo "\n=== variante D: igual a C, mas com o piso em zero e 2 casas (as duas regras do Werk) ===\n";
    $carregar('apl0');
    $linha('D3', 'apos as chaves, venc. 10/06/2026 (2 casas + piso zero)', $werkCalc($pD, $MI), $sisCalc($pD, $rb, $evento));
    $linha('D4c', 'apos as chaves, acrescimo 0,5% (COMPOSTO) com as duas regras', $werkCalc($pAcr, $MI), $sisCalc($pAcr, $rbC, $evento));
    $linha('D4s', 'apos as chaves, acrescimo 0,5% (SIMPLES) com as duas regras', $werkCalc($pAcr, $MI), $sisCalc($pAcr, $rbS, $evento));
    $w6d = $werkCalc($pD, '2026-08', '2026-08-10'); $res6d = round(10000.0 * (1 - $pago / $w6d->devido), 2);
    $linha('D6', 'apos as chaves, pgto parcial R$ 3.000 em 10/08/2026 (regras alinhadas)', $werkCalc(['venc' => '2026-06-10', 'valor' => $res6d, 'entregue' => true], $MI), $sisCalc($pD + ['pago' => $pago], $rb, $evento), ['werk_residual_nominal' => $res6d, 'werk_devido_no_pagamento' => $w6d->devido]);
    $out['ipca_por_mes_aplicado_werk'] = $meses; echo 'IPCA (Werk) por mes aplicado: ' . json_encode($meses) . "\n";

    echo "\n=== renegociacao: Werk (novo indice-base + acrescimo mensal) x SisWerk (valor negociado + regra do contrato) ===\n";
    $carregar('ref6');
    $baseReneg = '2026-05'; $cotReneg = $cubDe($baseReneg); $acrRen = 1.0;
    $pOrig = ['venc' => '2026-02-10', 'valor' => 10000.0];
    $wNeg = $werkCalc($pOrig, $baseReneg);                       // valor acordado na data-base da renegociacao (o Werk cria o novo titulo com este valor)
    $novoValor = round($wNeg->valor_cobrar, 2);
    $werk->renegociadas(collect([77 => (object) ['fluxo_n' => 77, 'moeda_id' => 1, 'valor_cotacao' => $cotReneg, 'base_mes' => $baseReneg, 'acrescimo' => $acrRen]]));
    $wRen = $werkCalc(['n' => 77, 'venc' => '2026-08-10', 'valor' => $novoValor], $MI);
    $werk->renegociadas(collect());
    $sRen = $sisCalc(['venc' => '2026-08-10', 'valor' => $novoValor], $ra, null);
    $linha('R1', 'renegociada em 05/2026 (CUB novo + 1% a.m.), cobrada em 12/2026', $wRen, $sRen, ['valor_negociado' => $novoValor, 'cub_base_reneg' => $cotReneg]);
    $sRenSem = $sisCalc(['venc' => '2026-08-10', 'valor' => $novoValor], $regra(['competencia_base' => $baseReneg]), null);
    $linha('R2', 'idem, SE a regra do SisWerk partisse da base 05/2026 (sem 1% a.m.)', $wRen, $sRenSem);
    echo "\nWerk R1 memoria: " . $wRen->memoria . "\n";
    $out['indices_cub'] = ['base' => $cot, 'reneg_base' => $cotReneg, 'dez' => $cubDe($MI)];
} catch (\Throwable $e) { echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; }
$db->rollBack();
echo "\ncom_indice_valores apos o rollback: " . $db->table('com_indice_valores')->count() . " linhas (esperado 0)\n";
file_put_contents($raiz . '/backups/fase0_dumps_20261219/comparativo_werk_sis_20261219.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "gravado: backups/fase0_dumps_20261219/comparativo_werk_sis_20261219.json\n";
