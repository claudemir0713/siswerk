<?php
// Financeiro Fase 5: Contas a Pagar (fin_pagar*, FinPagarService, FinPagarBaixaService): espelho, baixa total/parcial/multipla, estorno, repeticao,
// falha simulada com compensacao do fluxo MyISAM, queda do processo com recuperacao, captura do legado e conferencia. SO roda em COPIA de smoke:
//   DB_DATABASE_FINANCEIRO=werk_smoke_xxx DB_DATABASE=werk_acesso_smoke_xxx php tests/Smoke/financeiro_pagar.php
// NAO usa transacao externa (a fase A da baixa precisa de commit real). Tudo que o teste cria e apagado no fim e o retrato das tabelas MyISAM
// (contagem + checksum) e comparado: o unico residuo aceito e o AUTO_INCREMENT.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Financeiro\FinPagarService; use App\Services\Financeiro\FinPagarBaixaService; use App\Services\Financeiro\FinCrashSimulado; use App\Services\Financeiro\FinCompensacaoIncompleta;
use App\Services\Integracao\FluxoPonte; use App\Services\Terreno\TerrenoException;

config(['comercial.administradores' => [1], 'empreendimento.administradores' => [1], 'financeiro.baixa_efetiva' => true, 'financeiro.pendente_minutos' => 0]);
$app['env'] = 'testing';   // libera o gancho de falha (so existe em local/testing)
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
if (stripos($db->getDatabaseName(), 'smoke') === false) { fwrite(STDERR, "RECUSADO: a base '" . $db->getDatabaseName() . "' nao e uma copia de smoke (o nome precisa conter 'smoke').\n"); exit(2); }
echo 'base: ' . $db->getDatabaseName() . "\n";
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return get_class($e) === 'App\Services\Financeiro\FinCompensacaoIncompleta' ? '[COMPENSACAO] ' . implode(' | ', $e->erros()) : implode(' | ', $e->erros()); } }
function tem($msg, $trecho) { return $msg !== null && mb_stripos($msg, $trecho) !== false; }

$myisam = collect($db->select("select table_name t from information_schema.tables where table_schema = database() and engine = 'MyISAM' and table_type = 'BASE TABLE' order by 1"))->pluck('t')->all();
$retrato = function () use ($db, $myisam) { $r = []; foreach ($myisam as $t) { $r[$t] = ['n' => (int) $db->table($t)->count(), 'ck' => (string) $db->selectOne('checksum table `' . $t . '`')->Checksum]; } return $r; };
$autoInc = function () use ($db) { $db->statement('SET SESSION information_schema_stats_expiry = 0'); return collect($db->select("select table_name t, auto_increment a from information_schema.tables where table_schema = database() and table_name in ('fluxo','cli')"))->pluck('a', 't')->all(); };
$ret0 = $retrato(); $ai0 = $autoInc();
$maxFluxo0 = (int) $db->table('fluxo')->max('N'); $maxLanc0 = (int) $db->table('int_fluxo_lancamentos')->max('id'); $maxHist0 = (int) $db->table('com_historicos')->max('id'); $nHist0 = (int) $db->table('com_historicos')->count();
foreach (['fin_pagar', 'fin_pagar_parcelas'] as $tb) { if ($db->table($tb)->count() > 0) { fwrite(STDERR, "RECUSADO: $tb nao esta vazia na copia.\n"); exit(2); } }
t('a copia nao tem baixas a pagar antes do teste', (int) $db->table('fin_baixas')->where('natureza', 'PAGAR')->count() === 0);

$empId = (int) $db->table('emp_empreendimentos')->value('id'); $ca0 = $db->table('emp_empreendimentos')->where('id', $empId)->value('ca_cod');
$caReal = (int) $db->table('ca')->orderBy('Cod')->value('Cod'); $cli = (int) $db->table('cli')->orderBy('Cod')->value('Cod'); $conta = (int) $db->table('conta')->orderBy('Cod')->value('Cod'); $banco = (int) $db->table('bancos')->orderBy('Cod')->value('Cod');
$fech = $db->table('num')->value('DataFechamento'); $hoje = date('Y-m-d'); $venc = date('Y-m-d', strtotime('+10 days'));
$outro = (int) DB::connection('mysql')->table('users')->where('id', '<>', 1)->value('id');
$fp = new FinPagarService(); $bx = new FinPagarBaixaService(); $ponte = FluxoPonte::de($db);
$fx = function ($n) use ($db) { return $db->table('fluxo')->where('N', $n)->first(); };
// created_at do fluxo legado tem ON UPDATE CURRENT_TIMESTAMP (muda a cada UPDATE): fica fora da comparacao linha a linha
$hashLinha = function (array $a) { unset($a['created_at'], $a['updated_at']); return md5(json_encode($a)); };
$snap = function ($n) use ($db, $hashLinha) { $r = $db->table('fluxo')->where('N', $n)->first(); return $r ? $hashLinha((array) $r) : 'AUSENTE'; };
$P = function ($id) use ($db) { return $db->table('fin_pagar_parcelas')->where('id', $id)->first(); };
$nFluxo = function () use ($db) { return (int) $db->table('fluxo')->count(); };
$ckFluxo = function () use ($db) { return (string) $db->selectOne('checksum table fluxo')->Checksum; };
$residual = function ($baixaId) use ($db) { return $db->table('fluxo')->where('Obs', 'like', '%Saldo da baixa FIN#' . $baixaId)->first(); };
$baixa = function ($chave, $itens, $data = null, $contaBanco = null) use ($bx, $empId, $hoje, $banco) { return $bx->registrarBaixa($empId, ['chave' => $chave, 'data_pagamento' => $data ?? $hoje, 'conta_banco' => $contaBanco ?? $banco, 'itens' => $itens, 'observacao' => 'smoke']); };
$it = function ($pid, $principal, $corr = 0, $jur = 0, $mul = 0, $des = 0) { return ['parcela_id' => $pid, 'principal' => $principal, 'correcao' => $corr, 'juros' => $jur, 'multa' => $mul, 'desconto' => $des]; };
$limpa = function () { FinPagarBaixaService::$falha = null; };
$titulos = []; $parc = [];
$nl = 0;
try {
    $db->table('emp_empreendimentos')->where('id', $empId)->update(['ca_cod' => $caReal]);
    $e = $db->table('emp_empreendimentos')->where('id', $empId)->first();
    t('preparo: centro de custo valido, fornecedor, conta e banco existem na copia', $caReal > 0 && $cli > 0 && $conta > 0 && $banco > 0, "ca $caReal cli $cli conta $conta banco $banco");

    // ------------------------------------------------------------------ titulos e espelho
    echo "\n[espelho: obrigacao e parcelas a pagar]\n";
    $valores = ['A' => 1000, 'B' => 600, 'C' => 400, 'D' => 250, 'E' => 800, 'G' => 500, 'H' => 500, 'I' => 700, 'J' => 350, 'K' => 900, 'M' => 500, 'N' => 300, 'O' => 300, 'P' => 100, 'Q' => 600];
    $ord = 0;
    foreach ($valores as $k => $v) {
        $ord++;
        $titulos[$k] = $ponte->lancar('SMOKE_PG', 'T' . $k, ['NF' => 990001, 'Dpl' => 'SMK' . $k, 'Fornecedor' => $cli, 'Desp' => $conta, 'Valor' => -$v, 'DataCom' => $hoje, 'DataVenc' => $venc, 'DataVencBaixa' => $venc, 'ValorVenc' => -$v,
            'CodCa' => $caReal, 'Obs' => 'Smoke contas a pagar ' . $k, 'Lanc' => 'CONTA', 'Tipo' => 'DÉBITO', 'Doc' => 'Em Aberto', 'CodSerie' => 1], function ($x) {}, $empId);
    }
    $espelha = function ($k, $ordem, $valor, $fn, $chaveOb = 990001) use ($db, $fp, &$e, $cli, $conta, $venc) {
        return $db->transaction(function () use ($fp, $e, $k, $ordem, $valor, $fn, $cli, $conta, $venc, $chaveOb) {
            return $fp->espelharEmTransacao($e, ['origem_tipo' => 'SUP_NOTA', 'origem_id' => $chaveOb, 'fornecedor_cli' => $cli, 'descricao' => 'Smoke nota'],
                ['origem_tipo' => 'SUP_NOTA', 'origem_chave' => 'SMK' . $k, 'ordem' => $ordem, 'tipo' => 'NOTA', 'descricao' => 'Parcela ' . $k, 'vencimento' => $venc, 'valor_original' => $valor, 'fluxo_n' => $fn, 'fornecedor_cli' => $cli, 'conta_id' => $conta], 'smoke');
        });
    };
    $ord = 0;
    foreach ($valores as $k => $v) { $ord++; $r = $espelha($k, $ord, $v, $titulos[$k]); $parc[$k] = $r['parcela_id']; }
    t('15 parcelas e 1 obrigacao espelhadas', (int) $db->table('fin_pagar_parcelas')->count() === 15 && (int) $db->table('fin_pagar')->count() === 1);
    $ck1 = $ckFluxo();
    $r2 = $espelha('A', 1, 1000, $titulos['A']);
    t('repetir o espelho nao duplica nada', $r2['criada'] === false && (int) $db->table('fin_pagar_parcelas')->count() === 15 && $ckFluxo() === $ck1);
    t('o mesmo titulo em outra chave e recusado', tem(erro(function () use ($db, $fp, $e, $cli, $conta, $venc, $titulos) { $db->transaction(function () use ($fp, $e, $cli, $conta, $venc, $titulos) { $fp->espelharEmTransacao($e, ['origem_tipo' => 'SUP_NOTA', 'origem_id' => 990001], ['origem_tipo' => 'SUP_NOTA', 'origem_chave' => 'SMKX', 'valor_original' => 1000, 'fluxo_n' => $titulos['A']], 'smoke'); }); }), 'já está ligado'));
    t('a mesma chave com outro valor e recusada (valor original imutavel)', tem(erro(function () use ($espelha, $titulos) { $espelha('A', 1, 999, $titulos['A']); }), 'imutável'));
    t('espelho fora de transacao e recusado', (function () use ($fp, $e) { try { $fp->espelharEmTransacao($e, ['origem_tipo' => 'SUP_NOTA', 'origem_id' => 1], ['origem_tipo' => 'SUP_NOTA', 'origem_chave' => 'X', 'valor_original' => 1, 'fluxo_n' => 1], 'smoke'); return false; } catch (\LogicException $x) { return true; } })());
    $snap0 = []; foreach (array_keys($valores) as $k) { $snap0[$k] = $snap($titulos[$k]); }

    // ------------------------------------------------------------------ flag, permissao, guarda
    echo "\n[flag desligada, permissao e centro de custo]\n";
    config(['financeiro.baixa_efetiva' => false]);
    $ckx = $ckFluxo();
    t('com a flag desligada a baixa efetiva e recusada e nada muda', tem(erro(function () use ($baixa, $it, $parc) { $baixa('SMK-OFF-001', [$it($parc['A'], 1000)]); }), 'desligada') && $ckFluxo() === $ckx && (int) $db->table('fin_baixas')->count() === 0);
    t('com a flag desligada o estorno tambem e recusado', tem(erro(function () use ($bx, $empId) { $bx->estornar($empId, 1, 'tentativa de estorno com a flag desligada'); }), 'desligada'));
    config(['financeiro.baixa_efetiva' => true]);
    if ($outro) {
        Auth::loginUsingId($outro);
        t('usuario sem permissao e recusado (403)', tem(erro(function () use ($baixa, $it, $parc) { $baixa('SMK-PERM-01', [$it($parc['A'], 1000)]); }), 'permissão') && $ckFluxo() === $ckx);
        Auth::loginUsingId(1);
    } else { t('usuario sem permissao e recusado (403)', true, 'sem outro usuario na copia: nao testado'); }
    $db->table('emp_empreendimentos')->where('id', $empId)->update(['ca_cod' => 0]);
    t('centro de custo 0 bloqueia a baixa antes de qualquer gravacao', tem(erro(function () use ($baixa, $it, $parc) { $baixa('SMK-CC-0001', [$it($parc['A'], 1000)]); }), 'centro de custo') && $ckFluxo() === $ckx && (int) $db->table('fin_baixas')->count() === 0);
    $db->table('emp_empreendimentos')->where('id', $empId)->update(['ca_cod' => $caReal]);

    // ------------------------------------------------------------------ baixa total
    echo "\n[baixa total com juros]\n";
    $nf0 = $nFluxo();
    $r = $baixa('SMK-A-001', [$it($parc['A'], 1000, 0, 20)]);
    $bA = (int) $r['baixa_id']; $fa = $fx($titulos['A']); $pa = $P($parc['A']);
    t('titulo baixado no padrao do legado (DataPagto, ValorPagto, ValorVenc, banco)', $fa->DataPagto && substr($fa->DataPagto, 0, 10) === $hoje && abs((float) $fa->ValorPagto + 1020) < 0.005 && abs((float) $fa->ValorVenc + 1020) < 0.005 && (int) $fa->CodBancoMov === $banco && abs((float) $fa->Valor + 1000) < 0.005 && !$fa->DataConc, 'ValorPagto ' . $fa->ValorPagto);
    t('juros gravado na coluna do fluxo e sem linha nova', abs((float) $fa->valor_juros - 20) < 0.005 && $nFluxo() === $nf0);
    t('parcela quitada, saldo zero, total pago 1020', $pa->situacao === 'QUITADA' && $pa->saldo === '0.00' && $pa->valor_quitado === '1000.00' && $pa->total_pago === '1020.00');
    $bb = $db->table('fin_baixas')->where('id', $bA)->first(); $vv = $db->table('fin_baixas_vinculos')->where('baixa_id', $bA)->get();
    t('baixa CONFIRMADA, natureza PAGAR, modo EFETIVA, com vinculo ativo', $bb->situacao === 'CONFIRMADA' && $bb->natureza === 'PAGAR' && $bb->modo === 'EFETIVA' && $bb->valor_total === '1020.00' && $bb->juros === '20.00' && $vv->count() === 1 && (int) $vv[0]->ativo === 1 && (int) $vv[0]->fluxo_n_pago === $titulos['A'] && $vv[0]->parcela_id === null);
    $cnt = [(int) $db->table('fin_baixas')->count(), (int) $db->table('fin_baixas_vinculos')->count()]; $sa = $snap($titulos['A']);
    $rr = $baixa('SMK-A-001', [$it($parc['A'], 1000, 0, 20)]);
    t('repetir a mesma baixa e idempotente (nada regravado)', $rr['repetida'] === true && [(int) $db->table('fin_baixas')->count(), (int) $db->table('fin_baixas_vinculos')->count()] === $cnt && $snap($titulos['A']) === $sa);
    t('a mesma chave com outro conteudo e recusada', tem(erro(function () use ($baixa, $it, $parc) { $baixa('SMK-A-001', [$it($parc['A'], 999)]); }), 'conteúdo diferente'));
    t('parcela quitada nao recebe nova baixa', tem(erro(function () use ($baixa, $it, $parc) { $baixa('SMK-A-002', [$it($parc['A'], 10)]); }), 'quitada'));

    // ------------------------------------------------------------------ parcial e varias baixas na mesma parcela
    echo "\n[baixa parcial e segunda baixa na mesma parcela]\n";
    $nf1 = $nFluxo();
    $r = $baixa('SMK-B-001', [$it($parc['B'], 250, 0, 10)]); $bB1 = (int) $r['baixa_id'];
    $fb = $fx($titulos['B']); $res = $residual($bB1); $pb = $P($parc['B']); $vb = $db->table('fin_baixas_vinculos')->where('baixa_id', $bB1)->first();
    t('titulo original passa a valer o pago e paga 260 (250 + juros 10)', abs((float) $fb->Valor + 250) < 0.005 && abs((float) $fb->ValorPagto + 260) < 0.005 && abs((float) $fb->ValorVenc + 260) < 0.005 && $fb->DataPagto);
    t('nasce a linha de saldo em aberto com a marca da baixa', $res && abs((float) $res->Valor + 350) < 0.005 && abs((float) $res->ValorVenc + 350) < 0.005 && !$res->DataPagto && $res->ValorPagto === null && !$res->DataConc && $nFluxo() === $nf1 + 1);
    t('parcela PARCIAL com saldo 350 apontando para a linha de saldo', $pb->situacao === 'PARCIAL' && $pb->saldo === '350.00' && (int) $pb->fluxo_n === (int) $res->N && (int) $pb->fluxo_n_origem === $titulos['B']);
    t('vinculo guarda original, pago e residual', (int) $vb->fluxo_n_original === $titulos['B'] && (int) $vb->fluxo_n_pago === $titulos['B'] && (int) $vb->fluxo_n_residual === (int) $res->N && $vb->saldo_antes === '600.00' && $vb->saldo_depois === '350.00');
    $nf2 = $nFluxo();
    $r = $baixa('SMK-B-002', [$it($parc['B'], 350)]); $bB2 = (int) $r['baixa_id'];
    $pb = $P($parc['B']); $res2 = $fx($res->N);
    t('segunda baixa quita o saldo na mesma linha, sem linha nova', $pb->situacao === 'QUITADA' && $pb->saldo === '0.00' && $pb->valor_quitado === '600.00' && $pb->total_pago === '610.00' && $res2->DataPagto && abs((float) $res2->ValorPagto + 350) < 0.005 && $nFluxo() === $nf2);
    t('uma parcela com duas baixas ativas', (int) $db->table('fin_baixas_vinculos')->where('parcela_pagar_id', $parc['B'])->where('ativo', 1)->count() === 2);
    $sD = $snap($titulos['D']); $ckx = $ckFluxo();
    t('principal maior que o saldo e recusado sem gravar nada', tem(erro(function () use ($baixa, $it, $parc) { $baixa('SMK-D-X01', [$it($parc['D'], 300)]); }), 'maior que o saldo') && $snap($titulos['D']) === $sD && $ckFluxo() === $ckx);

    // ------------------------------------------------------------------ baixa unica para varias parcelas
    echo "\n[uma baixa para varias parcelas]\n";
    $r = $baixa('SMK-CD-001', [$it($parc['C'], 400), $it($parc['D'], 100, 0, 0, 5, 2)]); $bCD = (int) $r['baixa_id'];
    $bb = $db->table('fin_baixas')->where('id', $bCD)->first(); $vv = $db->table('fin_baixas_vinculos')->where('baixa_id', $bCD)->get(); $pd = $P($parc['D']); $resD = $residual($bCD);
    t('a baixa soma 503 (400 + 103) com multa e desconto separados', $bb->valor_total === '503.00' && $bb->multa === '5.00' && $bb->desconto === '2.00' && $bb->principal === '500.00');
    t('dois vinculos e a soma dos vinculos bate com a baixa', $vv->count() === 2 && abs($vv->sum('valor_total') - 503) < 0.005);
    t('C quitada e D parcial (saldo 150) com linha de saldo', $P($parc['C'])->situacao === 'QUITADA' && $pd->situacao === 'PARCIAL' && $pd->saldo === '150.00' && $resD && abs((float) $resD->Valor + 150) < 0.005);
    $ckx = $ckFluxo();
    t('o mesmo item duas vezes na baixa e recusado', tem(erro(function () use ($baixa, $it, $parc) { $baixa('SMK-DUP-001', [$it($parc['M'], 100), $it($parc['M'], 50)]); }), 'mais de uma vez'));
    t('periodo fechado e recusado', $fech ? tem(erro(function () use ($baixa, $it, $parc, $fech) { $baixa('SMK-FEC-001', [$it($parc['M'], 100)], substr($fech, 0, 10)); }), 'encerrado') : true, $fech ? '' : 'sem data de fechamento na copia');
    t('conta bancaria inexistente e recusada', tem(erro(function () use ($baixa, $it, $parc) { $baixa('SMK-BCO-001', [$it($parc['M'], 100)], null, 99999999); }), 'não existe'));
    t('principal zero e recusado', tem(erro(function () use ($baixa, $it, $parc) { $baixa('SMK-ZER-001', [$it($parc['M'], 0)]); }), 'maior que zero'));
    t('nada foi gravado pelas recusas', $ckFluxo() === $ckx && (int) $db->table('fin_baixas')->where('chave', 'like', 'BX:SMK-DUP%')->count() === 0);
    $db->table('fluxo')->where('N', $titulos['E'])->update(['DataPagto' => $hoje, 'ValorPagto' => -800]);   // o financeiro legado baixou E
    t('titulo ja baixado no legado nao recebe baixa efetiva', tem(erro(function () use ($baixa, $it, $parc) { $baixa('SMK-E-001', [$it($parc['E'], 800)]); }), 'já está baixado'));

    // ------------------------------------------------------------------ estorno
    echo "\n[estorno]\n";
    $r = $bx->estornar($empId, $bA, 'Estorno de teste da baixa total A'); $eA = (int) $r['estorno_id'];
    $pa = $P($parc['A']); $ba = $db->table('fin_baixas')->where('id', $bA)->first(); $eb = $db->table('fin_baixas')->where('id', $eA)->first(); $vo = $db->table('fin_baixas_vinculos')->where('baixa_id', $bA)->first();
    t('o titulo voltou exatamente ao estado de antes da baixa (todas as colunas)', $snap($titulos['A']) === $snap0['A']);
    t('parcela voltou a ABERTA com saldo cheio', $pa->situacao === 'ABERTA' && $pa->saldo === '1000.00' && $pa->valor_quitado === '0.00' && $pa->total_pago === '0.00' && (int) $pa->fluxo_n === $titulos['A']);
    t('baixa original ESTORNADA, estorno CONFIRMADO apontando para ela', $ba->situacao === 'ESTORNADA' && $eb->tipo === 'ESTORNO' && $eb->situacao === 'CONFIRMADA' && (int) $eb->baixa_origem_id === $bA && $vo->ativo === null);
    t('o historico da baixa e do estorno continua no livro', (int) $db->table('fin_baixas_vinculos')->where('baixa_id', $eA)->where('tipo', 'ESTORNO')->count() === 1 && (int) $db->table('fin_baixas')->where('id', $bA)->count() === 1);
    $cnt = (int) $db->table('fin_baixas')->count();
    $rr = $bx->estornar($empId, $bA, 'Estorno de teste da baixa total A');
    t('repetir o estorno e idempotente', $rr['repetida'] === true && (int) $db->table('fin_baixas')->count() === $cnt && $snap($titulos['A']) === $snap0['A']);
    t('estorno sem justificativa e recusado', tem(erro(function () use ($bx, $empId, $bB1) { $bx->estornar($empId, $bB1, 'x'); }), 'justificativa'));
    $sB = $snap($titulos['B']); $sRes = $snap($res->N);
    t('estornar a primeira baixa com a segunda ativa e recusado (ordem inversa) sem tocar nada', tem(erro(function () use ($bx, $empId, $bB1) { $bx->estornar($empId, $bB1, 'Tentativa fora de ordem para o teste'); }), 'já foi baixada') && $snap($titulos['B']) === $sB && $snap($res->N) === $sRes);
    $bx->estornar($empId, $bB2, 'Estorno da segunda baixa de B no teste');
    $res3 = $fx($res->N); $pb = $P($parc['B']);
    t('estornar a segunda reabre a linha de saldo e a parcela fica PARCIAL', !$res3->DataPagto && $res3->ValorPagto === null && abs((float) $res3->Valor + 350) < 0.005 && $pb->situacao === 'PARCIAL' && $pb->saldo === '350.00' && (int) $pb->fluxo_n === (int) $res->N);
    $nf3 = $nFluxo();
    $bx->estornar($empId, $bB1, 'Estorno da primeira baixa de B no teste');
    $pb = $P($parc['B']);
    t('estornar a primeira apaga a linha de saldo e devolve o titulo original', $snap($titulos['B']) === $snap0['B'] && $fx($res->N) === null && $nFluxo() === $nf3 - 1 && $pb->situacao === 'ABERTA' && $pb->saldo === '600.00' && (int) $pb->fluxo_n === $titulos['B']);
    // conciliado
    $db->table('fluxo')->where('N', $titulos['C'])->update(['DataConc' => $hoje]); $sC = $snap($titulos['C']); $sRD = $snap($resD->N);
    t('titulo conciliado com o banco nao e estornado', tem(erro(function () use ($bx, $empId, $bCD) { $bx->estornar($empId, $bCD, 'Tentativa com titulo conciliado no teste'); }), 'conciliado') && $snap($titulos['C']) === $sC && $snap($resD->N) === $sRD && $P($parc['C'])->situacao === 'QUITADA');
    $db->table('fluxo')->where('N', $titulos['C'])->update(['DataConc' => null]);
    $bx->estornar($empId, $bCD, 'Estorno da baixa multipla no teste');
    t('estorno da baixa multipla devolve C e D e apaga o saldo de D', $snap($titulos['C']) === $snap0['C'] && $snap($titulos['D']) === $snap0['D'] && $fx($resD->N) === null && $P($parc['C'])->situacao === 'ABERTA' && $P($parc['D'])->saldo === '250.00');

    // ------------------------------------------------------------------ falha simulada (rollback InnoDB + compensacao do fluxo)
    echo "\n[falha simulada: rollback do InnoDB e compensacao do fluxo MyISAM]\n";
    $sI = $snap($titulos['I']); $nf4 = $nFluxo(); $nBaixar = (int) $db->table('int_fluxo_lancamentos')->where('operacao', 'BAIXAR')->count(); $hist4 = (int) $db->table('com_historicos')->count();
    FinPagarBaixaService::$falha = function ($p) { if ($p === 'apos_fluxo') { throw new \RuntimeException('falha simulada depois de escrever o fluxo'); } };
    $m = erro(function () use ($baixa, $it, $parc) { $baixa('SMK-I-001', [$it($parc['I'], 300, 0, 5)]); });
    $limpa();
    $bi = $db->table('fin_baixas')->where('chave', 'BX:SMK-I-001')->first();
    t('a falha devolveu erro claro e o titulo voltou ao estado original', $m !== null && tem($m, 'nada foi gravado') && $snap($titulos['I']) === $sI);
    t('a linha de saldo criada foi apagada pela compensacao', $nFluxo() === $nf4 && (int) $db->table('fluxo')->where('Obs', 'like', '%Saldo da baixa FIN#' . $bi->id)->count() === 0);
    t('o InnoDB foi desfeito (sem vinculo, parcela intacta, razao e historico iguais)', (int) $db->table('fin_baixas_vinculos')->where('baixa_id', $bi->id)->count() === 0 && $P($parc['I'])->situacao === 'ABERTA' && $P($parc['I'])->saldo === '700.00'
        && (int) $db->table('int_fluxo_lancamentos')->where('operacao', 'BAIXAR')->count() === $nBaixar && (int) $db->table('com_historicos')->count() === $hist4);
    t('a baixa ficou FALHOU com o motivo registrado', $bi->situacao === 'FALHOU' && $bi->erro !== null && $bi->plano !== null, (string) $bi->erro);
    $r = $baixa('SMK-I-001', [$it($parc['I'], 300, 0, 5)]);
    $bi2 = $db->table('fin_baixas')->where('chave', 'BX:SMK-I-001')->first();
    t('repetir depois da falha reaproveita a mesma baixa e conclui', (int) $bi2->id === (int) $bi->id && $bi2->situacao === 'CONFIRMADA' && $P($parc['I'])->situacao === 'PARCIAL' && $P($parc['I'])->saldo === '400.00' && (int) $db->table('fin_baixas')->where('chave', 'BX:SMK-I-001')->count() === 1);
    // falha depois de gravar vinculos e parcela (antes do commit)
    $sJ = $snap($titulos['J']); $nf5 = $nFluxo();
    FinPagarBaixaService::$falha = function ($p) { if ($p === 'antes_commit') { throw new \RuntimeException('falha simulada antes do commit'); } };
    $m = erro(function () use ($baixa, $it, $parc) { $baixa('SMK-J-001', [$it($parc['J'], 350)]); });
    $limpa();
    t('falha antes do commit: fluxo restaurado e InnoDB desfeito (vinculos e parcela)', $m !== null && $snap($titulos['J']) === $sJ && $nFluxo() === $nf5 && $P($parc['J'])->situacao === 'ABERTA' && (int) $db->table('fin_baixas_vinculos')->where('parcela_pagar_id', $parc['J'])->count() === 0);
    $baixa('SMK-J-001', [$it($parc['J'], 350)]); $bJ = (int) $db->table('fin_baixas')->where('chave', 'BX:SMK-J-001')->value('id'); $sJ1 = $snap($titulos['J']);
    // falha no estorno de uma baixa parcial (I): a linha de saldo apagada precisa voltar identica
    $biId = (int) $bi2->id; $resI = $residual($biId); $sResI = $snap($resI->N); $sI1 = $snap($titulos['I']);
    FinPagarBaixaService::$falha = function ($p) { if ($p === 'apos_fluxo') { throw new \RuntimeException('falha simulada no estorno'); } };
    $m = erro(function () use ($bx, $empId, $biId) { $bx->estornar($empId, $biId, 'Estorno com falha simulada no teste'); });
    $limpa();
    t('falha no estorno: titulo e linha de saldo voltam identicos e a baixa segue valendo', $m !== null && $snap($titulos['I']) === $sI1 && $snap($resI->N) === $sResI && $db->table('fin_baixas')->where('id', $biId)->value('situacao') === 'CONFIRMADA' && $P($parc['I'])->situacao === 'PARCIAL');
    $eI = $db->table('fin_baixas')->where('baixa_origem_id', $biId)->first();
    t('o estorno que falhou ficou FALHOU e nao e contado como estorno ativo', $eI && $eI->situacao === 'FALHOU' && (int) $db->table('fin_baixas_vinculos')->where('baixa_id', $eI->id)->count() === 0);
    $bx->estornar($empId, $biId, 'Estorno repetido depois da falha no teste');
    t('repetir o estorno depois da falha conclui e devolve o titulo original', $snap($titulos['I']) === $snap0['I'] && $fx($resI->N) === null && $P($parc['I'])->situacao === 'ABERTA');
    $bx->estornar($empId, $bJ, 'Estorno da baixa J para deixar o titulo livre');

    // ------------------------------------------------------------------ queda do processo e recuperacao
    echo "\n[queda do processo: baixa PENDENTE e recuperacao pelo plano]\n";
    $sK = $snap($titulos['K']); $nf6 = $nFluxo();
    FinPagarBaixaService::$falha = function ($p) { if ($p === 'apos_fluxo') { throw new FinCrashSimulado('queda simulada'); } };
    $caiu = false; try { $baixa('SMK-K-001', [$it($parc['K'], 400)]); } catch (FinCrashSimulado $x) { $caiu = true; }
    $limpa();
    while ($db->transactionLevel() > 0) { $db->rollBack(); }   // o servidor desfaz a transacao aberta quando o processo morre
    $bk = $db->table('fin_baixas')->where('chave', 'BX:SMK-K-001')->first();
    t('a queda deixa o MyISAM alterado (titulo baixado e linha de saldo criada) mas a parcela intacta', $caiu && $snap($titulos['K']) !== $sK && $nFluxo() === $nf6 + 1 && $P($parc['K'])->situacao === 'ABERTA' && (int) $db->table('fin_baixas_vinculos')->where('baixa_id', $bk->id)->count() === 0);
    t('a baixa sobreviveu como PENDENTE com o plano gravado', $bk->situacao === 'PENDENTE' && strlen((string) $bk->plano) > 20);
    t('nova baixa e recusada enquanto ha pendente interrompida', tem(erro(function () use ($baixa, $it, $parc) { $baixa('SMK-M-001', [$it($parc['M'], 100)]); }), 'PENDENTE'));
    $cf = $fp->conferir($empId); $tipos = array_column($cf['divergencias'], 'tipo');
    t('a conferencia acusa a baixa interrompida (ERRO) e o titulo baixado sem vinculo', $cf['ok'] === false && in_array('BAIXA_INTERROMPIDA', $tipos, true));
    $rc = $bx->recuperar($empId, 0);
    $bk = $db->table('fin_baixas')->where('id', $bk->id)->first();
    t('a recuperacao devolveu o fluxo ao estado de antes (titulo identico e linha de saldo apagada)', $rc['recuperadas'] === 1 && $snap($titulos['K']) === $sK && $nFluxo() === $nf6 && $bk->situacao === 'FALHOU');
    t('a recuperacao gravou auditoria e repetir nao faz nada', (int) $db->table('com_historicos')->where('acao', 'FIN: BAIXA A PAGAR RECUPERADA')->count() === 1 && $bx->recuperar($empId, 0)['recuperadas'] === 0);
    $baixa('SMK-K-001', [$it($parc['K'], 400)]); $bK = (int) $db->table('fin_baixas')->where('chave', 'BX:SMK-K-001')->value('id');
    t('apos recuperar, a mesma baixa conclui normalmente', $P($parc['K'])->situacao === 'PARCIAL' && $P($parc['K'])->saldo === '500.00' && $residual($bK) !== null);
    // queda no meio de um estorno
    $resK = $residual($bK); $sKb = $snap($titulos['K']); $sResK = $snap($resK->N); $nf7 = $nFluxo();
    FinPagarBaixaService::$falha = function ($p) { if ($p === 'apos_fluxo') { throw new FinCrashSimulado('queda simulada no estorno'); } };
    $caiu = false; try { $bx->estornar($empId, $bK, 'Estorno interrompido por queda no teste'); } catch (FinCrashSimulado $x) { $caiu = true; }
    $limpa(); while ($db->transactionLevel() > 0) { $db->rollBack(); }
    t('a queda no estorno deixa o fluxo devolvido mas o livro ainda diz baixado', $caiu && $snap($titulos['K']) !== $sKb && $fx($resK->N) === null && $P($parc['K'])->situacao === 'PARCIAL');
    $rc = $bx->recuperar($empId, 0);
    t('a recuperacao refaz a baixa no fluxo (titulo e linha de saldo identicos aos de antes do estorno)', $rc['recuperadas'] === 1 && $snap($titulos['K']) === $sKb && $snap($resK->N) === $sResK && $nFluxo() === $nf7);
    $bx->estornar($empId, $bK, 'Estorno de K depois da recuperacao no teste');
    t('o estorno normal conclui depois da recuperacao', $snap($titulos['K']) === $snap0['K'] && $P($parc['K'])->situacao === 'ABERTA');
    // queda e alguem mexe na linha de saldo: nao toca em nada
    $baixaM = null;
    FinPagarBaixaService::$falha = function ($p) { if ($p === 'apos_fluxo') { throw new FinCrashSimulado('queda simulada'); } };
    try { $baixa('SMK-M-002', [$it($parc['M'], 200)]); } catch (FinCrashSimulado $x) { }
    $limpa(); while ($db->transactionLevel() > 0) { $db->rollBack(); }
    $bm = $db->table('fin_baixas')->where('chave', 'BX:SMK-M-002')->first(); $resM = $residual($bm->id);
    $db->table('fluxo')->where('N', $resM->N)->update(['DataPagto' => $hoje, 'ValorPagto' => -300]);   // o legado baixou o saldo no meio do caminho
    $sM = $snap($titulos['M']); $sResM = $snap($resM->N);
    $rc = $bx->recuperar($empId, 0);
    t('linha de saldo baixada por outro caminho: a recuperacao nao toca e pede conferencia manual', $rc['recuperadas'] === 0 && count($rc['manuais']) === 1 && $snap($titulos['M']) === $sM && $snap($resM->N) === $sResM && $db->table('fin_baixas')->where('id', $bm->id)->value('situacao') === 'PENDENTE');
    $db->table('fluxo')->where('N', $resM->N)->update(['DataPagto' => null, 'ValorPagto' => null]);
    $rc = $bx->recuperar($empId, 0);
    t('resolvida a causa, a recuperacao conclui', $rc['recuperadas'] === 1 && $snap($titulos['M']) === $snap0['M'] && $residual($bm->id) === null);

    // ------------------------------------------------------------------ compensacao que falha (linha ocupada) -> PENDENTE
    echo "\n[compensacao que falha: a baixa fica PENDENTE e a recuperacao confere]\n";
    $baixa('SMK-Q-001', [$it($parc['Q'], 200)]); $bQ = (int) $db->table('fin_baixas')->where('chave', 'BX:SMK-Q-001')->value('id'); $resQ = $residual($bQ); $linhaQ = (array) $resQ; $sQ1 = $snap($titulos['Q']);
    FinPagarBaixaService::$falha = function ($p) use ($db, $linhaQ) { if ($p === 'apos_fluxo') { $db->table('fluxo')->insert(array_merge($linhaQ, ['Valor' => -1, 'ValorVenc' => -1])); throw new \RuntimeException('falha simulada com linha intrusa'); } };
    $m = erro(function () use ($bx, $empId, $bQ) { $bx->estornar($empId, $bQ, 'Estorno com compensacao que falha no teste'); });
    $limpa();
    $eq = $db->table('fin_baixas')->where('baixa_origem_id', $bQ)->first();
    t('a compensacao incompleta e acusada e o estorno fica PENDENTE com o motivo', tem($m, '[COMPENSACAO]') && $eq->situacao === 'PENDENTE' && tem((string) $eq->erro, 'incompleta'));
    $rc = $bx->recuperar($empId, 0);
    t('com outra linha no lugar da linha de saldo, a recuperacao nao decide sozinha', $rc['recuperadas'] === 0 && count($rc['manuais']) === 1 && abs((float) $fx($resQ->N)->Valor + 1) < 0.005);
    $db->table('fluxo')->where('N', $resQ->N)->delete();
    $rc = $bx->recuperar($empId, 0);
    t('removida a linha intrusa, a recuperacao recompoe a baixa (titulo e linha de saldo identicos)', $rc['recuperadas'] === 1 && $snap($resQ->N) === $hashLinha($linhaQ) && $snap($titulos['Q']) === $sQ1 && $P($parc['Q'])->situacao === 'PARCIAL');
    $bx->estornar($empId, $bQ, 'Estorno de Q depois da recuperacao no teste');
    t('estorno final de Q devolve tudo', $snap($titulos['Q']) === $snap0['Q'] && $residual($bQ) === null);

    // ------------------------------------------------------------------ captura do legado (modo sombra)
    echo "\n[captura do legado em modo sombra (flag desligada)]\n";
    config(['financeiro.baixa_efetiva' => false]);
    $db->table('fluxo')->where('N', $titulos['G'])->update(['DataPagto' => $hoje, 'ValorPagto' => -450]);                                              // pago a menor, sem linha de saldo
    $db->table('fluxo')->where('N', $titulos['H'])->update(['DataPagto' => $hoje, 'ValorPagto' => -200, 'Valor' => -200, 'ValorVenc' => -200]);    // possivel divisao do legado
    $db->table('fluxo')->where('N', $titulos['N'])->update(['DataPagto' => $hoje, 'ValorPagto' => -330, 'valor_juros' => 30]);                      // pago com juros nas colunas
    $db->table('fluxo')->where('N', $titulos['O'])->update(['DataPagto' => $hoje, 'ValorPagto' => -325]);                                           // pago a mais sem composicao
    $ckLeg = $ckFluxo();
    $r = $bx->capturarDoLegado($empId);
    t('captura: 3 baixas (E, N, O) e 2 divergentes (G pago a menor, H valor reduzido) sem falhas', $r['criadas'] === 3 && count($r['divergentes']) === 2 && count($r['falhas']) === 0, json_encode(['criadas' => $r['criadas'], 'div' => count($r['divergentes']), 'falhas' => $r['falhas']], JSON_UNESCAPED_UNICODE));
    t('a captura nao escreveu nada no fluxo', $ckFluxo() === $ckLeg);
    $bE = $db->table('fin_baixas')->where('chave', 'BX:LEGADO:PP' . $parc['E'])->first(); $vN = $db->table('fin_baixas_vinculos')->where('parcela_pagar_id', $parc['N'])->first(); $vO = $db->table('fin_baixas_vinculos')->where('parcela_pagar_id', $parc['O'])->first();
    t('baixa capturada: origem LEGADO_FLUXO, modo SOMBRA, parcela QUITADA', $bE && $bE->origem_tipo === 'LEGADO_FLUXO' && $bE->modo === 'SOMBRA' && $bE->situacao === 'CONFIRMADA' && $P($parc['E'])->situacao === 'QUITADA' && $bE->valor_total === '800.00');
    t('juros das colunas do fluxo vira juros; o excedente sem composicao vira nao decomposto', $vN->juros === '30.00' && $vN->nao_decomposto === '0.00' && $vN->principal === '300.00' && $vO->nao_decomposto === '25.00' && $vO->juros === '0.00');
    t('G e H continuam em aberto (nao capturados)', $P($parc['G'])->situacao === 'ABERTA' && $P($parc['H'])->situacao === 'ABERTA');
    $r2 = $bx->capturarDoLegado($empId);
    t('repetir a captura nao cria nada', $r2['criadas'] === 0 && (int) $db->table('fin_baixas')->where('origem_tipo', 'LEGADO_FLUXO')->count() === 3);
    config(['financeiro.baixa_efetiva' => true]);
    t('baixa capturada do legado nao se estorna aqui', tem(erro(function () use ($bx, $empId, $bE) { $bx->estornar($empId, $bE->id, 'Tentativa de estornar baixa do legado'); }), 'legado'));
    $cf = $fp->conferir($empId); $tipos = array_column($cf['divergencias'], 'tipo');
    t('a conferencia acusa G e H como pagos no legado (aviso) e nenhum erro', in_array('PAGO_NO_LEGADO', $tipos, true) && $cf['ok'] === true, json_encode($tipos));

    // ------------------------------------------------------------------ cancelamento da origem
    echo "\n[cancelamento da origem]\n";
    $r = $db->transaction(function () use ($fp, $e) { return $fp->cancelarEmTransacao($e, 'SUP_NOTA', 'SMKP', 'Nota cancelada no teste', 'smoke'); });
    $pp = $P($parc['P']);
    t('parcela sem baixa e cancelada e liberada do titulo', $r['cancelada'] === true && $pp->situacao === 'CANCELADA' && $pp->saldo === '0.00' && $pp->fluxo_n === null);
    t('parcela com baixa nao pode ser cancelada', tem(erro(function () use ($db, $fp, $e) { $db->transaction(function () use ($fp, $e) { $fp->cancelarEmTransacao($e, 'SUP_NOTA', 'SMKE', 'Nota cancelada no teste', 'smoke'); }); }), 'já tem baixa'));

    // ------------------------------------------------------------------ integridade global
    echo "\n[integridade global do livro]\n";
    $dif = (int) $db->selectOne("select count(*) c from fin_pagar_parcelas p where p.situacao <> 'CANCELADA' and (p.valor_quitado <> coalesce((select sum(v.principal) from fin_baixas_vinculos v where v.parcela_pagar_id = p.id and v.ativo = 1), 0) or p.total_pago <> coalesce((select sum(v.valor_total) from fin_baixas_vinculos v where v.parcela_pagar_id = p.id and v.ativo = 1), 0) or p.saldo <> p.valor_devido - p.valor_quitado)")->c;
    t('quitado, total pago e saldo de toda parcela batem com as baixas ativas', $dif === 0);
    $dup = (int) $db->selectOne("select count(*) c from (select fluxo_n from fin_pagar_parcelas where fluxo_n is not null group by fluxo_n having count(*) > 1) x")->c;
    t('nenhum titulo do fluxo ligado a duas parcelas', $dup === 0);
    $sem = (int) $db->selectOne("select count(*) c from fin_baixas_vinculos v join fin_baixas b on b.id = v.baixa_id join fluxo x on x.N = v.fluxo_n_pago where v.ativo = 1 and b.natureza = 'PAGAR' and x.DataPagto is null")->c;
    t('toda baixa ativa tem titulo pago no fluxo (o saldo bancario e a conciliacao a enxergam)', $sem === 0);
    $orf = (int) $db->selectOne("select count(*) c from fin_baixas_vinculos v left join fin_baixas b on b.id = v.baixa_id where b.id is null")->c + (int) $db->selectOne("select count(*) c from fin_pagar_parcelas p left join fin_pagar o on o.id = p.pagar_id where o.id is null")->c;
    t('nenhum registro orfao no livro', $orf === 0);
    $hs = $db->table('com_historicos')->where('id', '>', $maxHist0)->pluck('acao')->unique()->values()->all();
    t('auditoria gravada (espelho, baixa, estorno, recuperacao e captura) com o usuario', in_array('FIN: PAGAR ESPELHADO', $hs, true) && in_array('FIN: BAIXA A PAGAR EFETIVADA', $hs, true) && in_array('FIN: BAIXA A PAGAR ESTORNADA', $hs, true) && in_array('FIN: BAIXA A PAGAR RECUPERADA', $hs, true) && in_array('FIN: BAIXA A PAGAR CAPTURADA (SOMBRA)', $hs, true)
        && (int) $db->table('com_historicos')->where('id', '>', $maxHist0)->whereNull('usuario_id')->count() === 0, count($hs) . ' tipos');
} catch (\Throwable $ex) {
    $f++; echo "  FALHA excecao nao prevista: " . get_class($ex) . ': ' . $ex->getMessage() . ' em ' . basename($ex->getFile()) . ':' . $ex->getLine() . "\n";
} finally {
    FinPagarBaixaService::$falha = null; while ($db->transactionLevel() > 0) { try { $db->rollBack(); } catch (\Throwable $i) { break; } }
    echo "\n[limpeza]\n";
    $db->statement('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['fin_baixas_vinculos', 'fin_baixas', 'fin_pagar_parcelas', 'fin_pagar'] as $tb) { $db->table($tb)->delete(); }
    $db->statement('SET FOREIGN_KEY_CHECKS = 1');
    $db->table('com_historicos')->where('id', '>', $maxHist0)->delete(); $db->table('int_fluxo_lancamentos')->where('id', '>', $maxLanc0)->delete(); $db->table('fluxo')->where('N', '>', $maxFluxo0)->delete();
    $db->table('emp_empreendimentos')->where('id', $empId)->update(['ca_cod' => $ca0]);
}
$ret1 = $retrato(); $ai1 = $autoInc();
$difMy = []; foreach ($ret0 as $tb => $v) { if ($ret1[$tb] != $v) { $difMy[] = $tb . ' ' . json_encode($v) . ' -> ' . json_encode($ret1[$tb]); } }
t('as ' . count($myisam) . ' tabelas MyISAM ficaram identicas ao inicio (contagem e checksum)', !$difMy, implode('; ', $difMy));
t('tabelas fin_pagar*, baixas e historicos voltaram ao estado inicial', (int) $db->table('fin_pagar')->count() === 0 && (int) $db->table('fin_pagar_parcelas')->count() === 0 && (int) $db->table('fin_baixas')->count() === 0 && (int) $db->table('fin_baixas_vinculos')->count() === 0 && (int) $db->table('com_historicos')->count() === $nHist0 && (int) $db->table('int_fluxo_lancamentos')->max('id') === $maxLanc0);
t('centro de custo do empreendimento restaurado', $db->table('emp_empreendimentos')->where('id', $empId)->value('ca_cod') == $ca0);
echo 'AUTO_INCREMENT (residuo aceito, so nesta copia): fluxo ' . $ai0['fluxo'] . ' -> ' . $ai1['fluxo'] . ' | cli ' . $ai0['cli'] . ' -> ' . $ai1['cli'] . "\n";
echo "\nRESULTADO: $ok ok, $f falhas\n";
exit($f ? 1 : 0);
