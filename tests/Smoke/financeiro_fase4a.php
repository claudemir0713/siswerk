<?php
// Financeiro Fase 4A: baixas em MODO SOMBRA (fin_baixas e fin_baixas_vinculos): captura do legado, baixa parcial/multipla, residual comprovado, estorno, idempotencia e falha simulada. SO roda em COPIA ISOLADA (nome com "smoke"):
// DB_DATABASE_FINANCEIRO=werk_smoke_fin4a_YYYYMMDD php tests/Smoke/financeiro_fase4a.php
// Tabelas InnoDB em transacao desfeita; fluxo/cli (MyISAM) limpos manualmente. O servico de baixas NAO escreve no fluxo: o checksum prova.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth; use Illuminate\Support\Facades\Storage; use Illuminate\Http\UploadedFile;
use App\Services\Comercial\ComUnidadeService; use App\Services\Comercial\ComTabelaService; use App\Services\Comercial\ComConsultaService;
use App\Services\Comercial\ComCrmService; use App\Services\Comercial\ComPropostaService; use App\Services\Comercial\ComReservaService; use App\Services\Comercial\ComContratoService; use App\Services\Comercial\ComPermutaService; use App\Services\Comercial\ComAlcadaService; use App\Services\Comercial\ComPermissao; use App\Services\Comercial\ComRecebivelService;
use App\Services\Terreno\TerrenoException; use App\Services\Comercial\ComRenegociacaoService;

config(['comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
use App\Services\Financeiro\FinReceberService; use App\Services\Financeiro\FinBaixaService; use App\Services\Comercial\ComCarteiraService;
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
if (stripos($db->getDatabaseName(), 'smoke') === false) { fwrite(STDERR, "RECUSADO: a base '" . $db->getDatabaseName() . "' nao e uma copia de smoke (o nome precisa conter 'smoke').\n"); exit(2); }
echo 'base: ' . $db->getDatabaseName() . "\n";
// retrato de TODAS as tabelas MyISAM (legado, sem rollback) para provar que nao sobra residuo
$myisam = collect($db->select("select table_name t from information_schema.tables where table_schema = database() and engine = 'MyISAM' and table_type = 'BASE TABLE' order by 1"))->pluck('t')->all();
$retrato = function () use ($db, $myisam) { $r = []; foreach ($myisam as $t) { $r[$t] = ['n' => (int) $db->table($t)->count(), 'ck' => (string) $db->selectOne('checksum table `' . $t . '`')->Checksum]; } return $r; };
$autoInc = function () use ($db) { $db->statement('SET SESSION information_schema_stats_expiry = 0'); return collect($db->select("select table_name t, auto_increment a from information_schema.tables where table_schema = database() and table_name in ('fluxo','cli')"))->pluck('a', 't')->all(); };
$ret0 = $retrato(); $ai0 = $autoInc();
$finCont = function () use ($db) { return ['fin_receber' => (int) $db->table('fin_receber')->count(), 'fin_receber_parcelas' => (int) $db->table('fin_receber_parcelas')->count(), 'fin_baixas' => (int) $db->table('fin_baixas')->count(), 'fin_baixas_vinculos' => (int) $db->table('fin_baixas_vinculos')->count()]; };
$fin0 = $finCont();
$contratos0 = $db->table('com_contratos')->count(); $recebiveis0 = $db->table('com_recebiveis')->count(); $lanc0 = $db->table('int_fluxo_lancamentos')->count(); $hist0 = $db->table('com_historicos')->count();
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
function arq($n, $c) { $p = sys_get_temp_dir() . '/' . uniqid('ctr_') . '_' . $n; file_put_contents($p, $c); return new UploadedFile($p, $n, 'application/pdf', null, true); }
$id = (int) $db->table('emp_empreendimentos')->value('id'); $emp = $db->table('emp_empreendimentos')->where('id', $id)->first();
$un = new ComUnidadeService(); $tb = new ComTabelaService(); $co = new ComConsultaService(); $crm = new ComCrmService(); $pr = new ComPropostaService(); $rs = new ComReservaService(); $ct = new ComContratoService(); $rc = new ComRecebivelService(); $pm = new ComPermutaService(); $rg = new ComRenegociacaoService(); $al = new ComAlcadaService(); $central = DB::connection(config("database.default")); $maxLeg = (int) $db->table("permutas")->max("id"); $central->beginTransaction();
$disco = Storage::disk('local'); $antesR = $disco->exists('empreendimentos/financeiro/' . $id) ? $disco->allFiles('empreendimentos/financeiro/' . $id) : [];
$maxFluxo = (int) $db->table('fluxo')->max('N'); $maxCli = (int) $db->table('cli')->max('N'); $maxCod = (int) $db->table('cli')->max('Cod');
$db->beginTransaction();
try {
    echo "[preparo]\n";
    // O empreendimento do laboratorio aponta para um centro de custo inexistente em ca (2905) ou, apos a carga, 0: a guarda financeira
    // (CentroCustoGuarda) exige um real. Ajuste dentro da transacao: desfeito no rollback.
    $caReal = (int) $db->table('ca')->orderBy('Cod')->value('Cod'); $db->table('emp_empreendimentos')->where('id', $id)->update(['ca_cod' => $caReal]); $emp = $db->table('emp_empreendimentos')->where('id', $id)->first();
    t('centro de custo valido (existe em ca) para o teste', $caReal > 0 && $db->table('ca')->where('Cod', $caReal)->exists(), 'ca ' . $caReal);
    $db->table('emp_liberacoes')->where('emp_id', $id)->where('destino', 'COMERCIAL')->update(['situacao' => 'LIBERADA']);
    $db->table('emp_viabilidades')->insert(['emp_id' => $id, 'versao' => 9, 'custo_construcao' => 12000000, 'custo_total' => 14000000, 'congelada' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $un->sincronizar($id);
    $tid = $tb->criar($id, ['margem_minima' => '15', 'desconto_max_pct' => '5', 'entrada_min_pct' => '5', 'comissao_pct' => '3', 'tributos_pct' => '4', 'vigencia_ini' => date('Y-m-d'), 'condicoes' => ['entrada_pct' => 10, 'mensais' => 36, 'reforcos' => 6, 'chaves_pct' => 20], 'indices' => ['ate_chaves' => 'CUB-SC', 'apos_chaves' => 'IPCA', 'juros_apos_pct' => '0,8']]);
    $tb->submeter($id, $tid); $tb->decidir($id, $tid, 'aprovar', 'Aprovada com excecao de margem para o teste'); $tb->publicar($id, $tid);
    $u201 = $db->table('emp_unidades')->where('emp_id', $id)->where('numero', 'A-201')->first();
    $nomes = $al->nomesUsuarios(); $u2 = (int) array_key_first(array_diff_key($nomes, [1 => 1]));
    $al->salvar($id, ['tipo_operacao' => 'PERMUTA', 'usuario_id' => $u2, 'limite' => '100']);
    $L = $crm->salvarLead($id, ['tipo_pessoa' => 'PF', 'nome' => 'Maria Compradora Teste', 'cpf_cnpj' => '529.982.247-25', 'telefone' => '(47) 99999-1234', 'email' => 'maria@exemplo.com.br', 'origem' => 'PORTAL', 'canal' => 'DIRETO', 'corretor' => 'Corretor 04', 'consentimento' => 1, 'criar_oportunidade' => 1, 'unidade_id' => $u201->id]);
    $preco = (float) $db->table('com_tabela_itens')->where('tabela_id', $tid)->where('unidade_id', $u201->id)->value('preco_final');
    $mk = function ($perm) use ($u201, $preco, $L) { return ['unidade_id' => $u201->id, 'preco_proposto' => (string) $preco, 'mensais_qtd' => 36, 'reforcos_qtd' => 6, 'reforcos_pct' => '25', 'entrada_pct' => '10', 'chaves_pct' => '20', 'sinal_valor' => '5000', 'permuta_valor' => (string) $perm, 'indice_ate' => 'CUB-SC', 'indice_apos' => 'IPCA', 'juros_apos_pct' => '0,8', 'data_chaves' => date('Y-m-d', strtotime('+18 months')), 'validade' => date('Y-m-d', strtotime('+3 days')), 'oportunidade_id' => $L['oportunidade'], 'participantes' => [['lead_id' => $L['lead'], 'papel' => 'COMPRADOR']]]; };
    $p = $pr->salvar($id, $mk(0));

    $pr->enviar($id, $p);
    foreach ($db->table('com_aprovacoes')->where('entidade_id', $p)->where('situacao', 'PENDENTE')->get() as $ap) { $pr->decidir($id, $ap->id, 'aprovar', 'Aprovada para o teste de renegociacao'); }
    $r1 = $rs->criar($id, ['proposta_id' => $p, 'sinal_previsto' => '5000']); $rs->registrarSinal($id, $r1, ['valor' => '5000', 'forma' => 'PIX']); $rs->iniciarAnalise($id, $r1);
    foreach (['IDENTIFICACAO', 'COMPROVANTE_RESIDENCIA', 'COMPROVANTE_RENDA', 'ESTADO_CIVIL'] as $tp) { $rs->anexarDocumento($id, $r1, $tp, arq($tp . '.pdf', $tp)); }
    $rs->decidirAnalise($id, $r1, 'aprovar', 'Cadastro conferido, renda compativel com o fluxo');
    $C = $ct->criar($id, $r1, []); $ct->gerarMinuta($id, $C); $ct->enviarAssinatura($id, $C);
    foreach ($db->table('com_contrato_assinaturas')->where('contrato_id', $C)->get() as $as) { $ct->registrarAssinatura($id, $as->id, null, arq('ass' . $as->id . '.pdf', 'ass-' . $as->id)); }
    $ct->ativar($id, $C);
    $hoje = date('Y-m-d');
    $total0 = (int) $db->table('com_recebiveis')->where('contrato_id', $C)->count();

    echo "\n[espelho vindo da ativacao]\n";
    $fr = new FinReceberService(); $cart = new ComCarteiraService();
    $hd = $db->table('fin_receber')->where('contrato_id', $C)->first();
    $npar0 = (int) $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->count();
    t('a ativacao criou o espelho do contrato (1 parcela por recebivel financeiro)', $npar0 === (int) $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', '<>', 'NAO_FINANCEIRA')->count() && $fr->conferirContrato($id, $C)['ok'] === true, $npar0 . ' parcelas');
    $ckFin = function () use ($db, $hd) { return md5(json_encode($db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->orderBy('id')->get()->all())); };

    echo "\n[baixas que o legado ja fez (tela do financeiro) e trazidas para o Comercial]\n";
    $fb = new FinBaixaService();
    $ab = $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', 'ABERTA')->whereNotNull('fluxo_n')->orderBy('ordem')->limit(8)->get();
    [$bt, $bp, $bc, $m1, $m2, $m3, $bn] = [$ab[0], $ab[1], $ab[2], $ab[3], $ab[4], $ab[5], $ab[6]];
    $hojeF = date('Y-m-d');
    $vl = function ($r) use ($db) { return (float) $db->table('fluxo')->where('N', $r->fluxo_n)->value('Valor'); };
    $vt = $vl($bt); $vp = $vl($bp); $vc = $vl($bc); $pagoP = round($vp * 0.4, 2);
    $db->table('fluxo')->where('N', $bt->fluxo_n)->update(['DataPagto' => $hojeF, 'ValorPagto' => $vt]);
    $db->table('fluxo')->where('N', $bp->fluxo_n)->update(['DataPagto' => $hojeF, 'ValorPagto' => $pagoP]);
    $db->table('fluxo')->where('N', $bc->fluxo_n)->update(['DataPagto' => $hojeF, 'ValorPagto' => round($vc + 30, 2), 'valor_correcao' => 20, 'valor_juros' => 10]);
    $rs0 = (array) $db->table('fluxo')->where('N', $bp->fluxo_n)->first(); unset($rs0['N']); $rs0['Valor'] = round($vp - $pagoP, 2); $rs0['DataPagto'] = null; $rs0['ValorPagto'] = null; $rs0['Obs'] = 'saldo da baixa parcial (smoke)';
    $nResidLegado = (int) $db->table('fluxo')->insertGetId($rs0);
    $cart->sincronizar($id);
    $ckF0 = (string) $db->selectOne('checksum table fluxo')->Checksum; $nF0 = (int) $db->table('fluxo')->count();
    $ckRec0 = md5(json_encode($db->table('com_recebiveis')->where('contrato_id', $C)->orderBy('id')->get()->all())); $ckFin0 = $ckFin();
    $cnt = function () use ($db) { return [(int) $db->table('fin_baixas')->count(), (int) $db->table('fin_baixas_vinculos')->count(), (int) $db->table('com_historicos')->where('entidade', 'FIN_BAIXA')->count()]; };
    $pid = function ($r) use ($db) { return (int) $db->table('fin_receber_parcelas')->where('recebivel_id', $r->id)->value('id'); };
    $dd = function ($x) { return number_format((float) $x, 2, '.', ''); };
    t('antes da captura a sombra esta vazia e o conferir avisa as parcelas quitadas sem baixa', $cnt() === [0, 0, 0] && count(array_filter($fb->conferir($id, $C)['divergencias'], function ($d) { return $d['tipo'] === 'QUITADO_SEM_BAIXA_SOMBRA'; })) === 4, 'bt, bp, bc e o sinal recebido na reserva');

    echo "\n[captura do legado: so le o fluxo e grava nas tabelas novas]\n";
    $c1 = $fb->capturarDoLegado($id, $C);
    t('4 baixas capturadas (total, parcial, total com correcao e juros e o sinal da reserva), sem falha nem divergencia', $c1['criadas'] === 4 && !$c1['falhas'] && !$c1['divergentes'], $c1['message']);
    $vt1 = $db->table('fin_baixas_vinculos')->where('parcela_id', $pid($bt))->first(); $vp1 = $db->table('fin_baixas_vinculos')->where('parcela_id', $pid($bp))->first(); $vc1 = $db->table('fin_baixas_vinculos')->where('parcela_id', $pid($bc))->first();
    t('baixa total: principal igual ao titulo, saldo zero e linha paga do fluxo ligada', $dd($vt1->principal) === $dd($vt) && $dd($vt1->saldo_depois) === '0.00' && (int) $vt1->fluxo_n_pago === (int) $bt->fluxo_n && (int) $vt1->fluxo_n_original === (int) $bt->fluxo_n && (int) $vt1->ativo === 1);
    t('baixa parcial: principal pago, saldo residual na parcela e a linha de saldo do legado NAO ligada', $dd($vp1->principal) === $dd($pagoP) && $dd($vp1->saldo_depois) === $dd($vp - $pagoP) && $vp1->fluxo_n_residual === null && $db->table('fin_baixas_vinculos')->where('fluxo_n_residual', $nResidLegado)->count() === 0);
    t('correcao e juros do fluxo separados do principal; nada sem composicao', $dd($vc1->principal) === $dd($vc) && $dd($vc1->correcao) === '20.00' && $dd($vc1->juros) === '10.00' && $dd($vc1->nao_decomposto) === '0.00' && $dd($vc1->valor_total) === $dd($vc + 30));
    $sinal = $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->where('tipo', 'SINAL')->first(); $vs = $sinal ? $db->table('fin_baixas_vinculos')->where('parcela_id', $sinal->id)->first() : null;
    $dataSinal = $db->table('com_reserva_sinais')->where('reserva_id', $db->table('com_contratos')->where('id', $C)->value('reserva_id'))->max('data_recebimento');
    t('sinal recebido na reserva (sem titulo no fluxo): baixa datada pelo recebimento do sinal, sem linha de fluxo', $vs && $vs->fluxo_n_pago === null && $dd($vs->principal) === $dd($sinal->valor_quitado) && $db->table('fin_baixas')->where('id', $vs->baixa_id)->value('data_pagamento') === $dataSinal);
    t('captura nao escreveu no fluxo (checksum e linhas iguais)', (string) $db->selectOne('checksum table fluxo')->Checksum === $ckF0 && (int) $db->table('fluxo')->count() === $nF0);
    t('captura nao alterou com_recebiveis nem o espelho do Contas a Receber', md5(json_encode($db->table('com_recebiveis')->where('contrato_id', $C)->orderBy('id')->get()->all())) === $ckRec0 && $ckFin() === $ckFin0);
    t('auditoria com origem FIN_BAIXA:registro e usuario', $db->table('com_historicos')->where('entidade', 'FIN_BAIXA')->where('origem', 'FIN_BAIXA:registro')->where('usuario_id', 1)->count() === 4);
    $k1 = $cnt(); $c2 = $fb->capturarDoLegado($id, $C);
    t('idempotente: repetir a captura nao grava baixa, vinculo nem auditoria', $c2['criadas'] === 0 && $c2['ja_registradas'] === 4 && $cnt() === $k1);
    $cf = $fb->conferir($id, $C);
    t('conferir sem ERRO e sem quitado sem baixa depois da captura', $cf['ok'] === true && count(array_filter($cf['divergencias'], function ($d) { return $d['tipo'] === 'QUITADO_SEM_BAIXA_SOMBRA'; })) === 0);

    echo "\n[baixa manual em sombra: parcial, residual comprovado e acumulacao]\n";
    $pm1 = $pid($m1); $vm1 = $vl($m1); $pg1 = round($vm1 * 0.4, 2);
    $db->table('fluxo')->where('N', $m1->fluxo_n)->update(['DataPagto' => $hojeF, 'ValorPagto' => $pg1]); $rs1 = (array) $db->table('fluxo')->where('N', $m1->fluxo_n)->first(); unset($rs1['N']); $rs1['Valor'] = round($vm1 - $pg1, 2); $rs1['DataPagto'] = null; $rs1['ValorPagto'] = null; $nRes1 = (int) $db->table('fluxo')->insertGetId($rs1);
    $ckF1 = (string) $db->selectOne('checksum table fluxo')->Checksum; $nF1 = (int) $db->table('fluxo')->count();
    $k0 = $cnt();
    $msg = (string) erro(function () use ($fb, $id, $pm1, $pg1, $m1, $nResidLegado) { $fb->registrarBaixa($id, ['chave' => 'smoke-m1-errada', 'data_pagamento' => date('Y-m-d'), 'itens' => [['parcela_id' => $pm1, 'principal' => $pg1, 'fluxo_n_pago' => $m1->fluxo_n, 'fluxo_n_residual' => $nResidLegado]]]); });
    t('residual de OUTRA parcela, mesmo com o mesmo valor do saldo, e recusado por identidade diferente e nada e gravado', strpos($msg, 'sem origem comprovada') !== false && $cnt() === $k0, mb_substr($msg, 0, 110));
    $a1 = $fb->registrarBaixa($id, ['chave' => 'smoke-m1-parcial', 'data_pagamento' => $hojeF, 'itens' => [['parcela_id' => $pm1, 'principal' => $pg1, 'juros' => '5.00', 'fluxo_n_pago' => $m1->fluxo_n, 'fluxo_n_residual' => $nRes1]]]);
    $vm = $db->table('fin_baixas_vinculos')->where('baixa_id', $a1['baixa_id'])->first();
    t('baixa parcial manual com residual comprovado: saldo, linha paga e residual ligados', !$a1['repetida'] && $dd($vm->saldo_depois) === $dd($vm1 - $pg1) && (int) $vm->fluxo_n_pago === (int) $m1->fluxo_n && (int) $vm->fluxo_n_residual === $nRes1 && $dd($vm->valor_total) === $dd($pg1 + 5));
    $a1b = $fb->registrarBaixa($id, ['chave' => 'smoke-m1-parcial', 'data_pagamento' => $hojeF, 'itens' => [['parcela_id' => $pm1, 'principal' => $pg1, 'juros' => '5.00', 'fluxo_n_pago' => $m1->fluxo_n, 'fluxo_n_residual' => $nRes1]]]);
    t('repetir a operacao devolve a mesma baixa sem gravar nada', $a1b['repetida'] === true && $a1b['baixa_id'] === $a1['baixa_id'] && $cnt() === [$k0[0] + 1, $k0[1] + 1, $k0[2] + 1]);
    $msg = (string) erro(function () use ($fb, $id, $pm1, $pg1, $m1, $nRes1) { $fb->registrarBaixa($id, ['chave' => 'smoke-m1-parcial', 'data_pagamento' => date('Y-m-d'), 'itens' => [['parcela_id' => $pm1, 'principal' => $pg1 + 1, 'fluxo_n_pago' => $m1->fluxo_n, 'fluxo_n_residual' => $nRes1]]]); });
    t('mesma chave com conteudo diferente e recusada', strpos($msg, 'conteúdo diferente') !== false);
    $msg = (string) erro(function () use ($fb, $id, $pm1, $vm1) { $fb->registrarBaixa($id, ['chave' => 'smoke-m1-excesso', 'data_pagamento' => date('Y-m-d'), 'itens' => [['parcela_id' => $pm1, 'principal' => $vm1]]]); });
    t('principal acima do saldo em aberto e recusado', strpos($msg, 'maior que o saldo em aberto') !== false);
    $a2 = $fb->registrarBaixa($id, ['chave' => 'smoke-m1-resto', 'data_pagamento' => $hojeF, 'itens' => [['parcela_id' => $pm1, 'principal' => round($vm1 - $pg1, 2), 'multa' => '2.00', 'desconto' => '1.00']]]);
    $ex = $fb->extrato($id, $pm1);
    t('segunda baixa quita o principal: duas baixas na parcela, saldo zero e total recebido somado', $dd($ex['saldo_principal']) === '0.00' && count($ex['baixas']) === 2 && $dd($ex['total_recebido']) === $dd($vm1 + 5 + 2 - 1));
    t('a baixa manual nao escreveu no fluxo nem mudou o Comercial', (string) $db->selectOne('checksum table fluxo')->Checksum === $ckF1 && (int) $db->table('fluxo')->count() === $nF1 && md5(json_encode($db->table('com_recebiveis')->where('contrato_id', $C)->orderBy('id')->get()->all())) === $ckRec0 && $ckFin() === $ckFin0);

    echo "\n[baixa multipla, estorno e falha simulada]\n";
    $pm2 = $pid($m2); $pm3 = $pid($m3); $vm2 = $vl($m2); $vm3 = $vl($m3);
    $mu = $fb->registrarBaixa($id, ['chave' => 'smoke-multipla', 'data_pagamento' => $hojeF, 'itens' => [['parcela_id' => $pm2, 'principal' => $vm2, 'correcao' => '3.00'], ['parcela_id' => $pm3, 'principal' => round($vm3 / 2, 2), 'juros' => '1.50']]]);
    t('baixa multipla: 1 baixa ligada a 2 parcelas, total somado e parcial na segunda', $db->table('fin_baixas_vinculos')->where('baixa_id', $mu['baixa_id'])->count() === 2 && $dd($mu['valor_total']) === $dd($vm2 + 3 + round($vm3 / 2, 2) + 1.5) && $mu['parciais'] === [$pm3]);
    $es = $fb->estornar($id, $mu['baixa_id'], 'Baixa lancada por engano no smoke');
    $exm = $fb->extrato($id, $pm2); $exm3 = $fb->extrato($id, $pm3);
    t('estorno: nova baixa ESTORNO ligada a original, saldo devolvido e vinculos inativos', $db->table('fin_baixas')->where('id', $mu['baixa_id'])->value('situacao') === 'ESTORNADA' && $db->table('fin_baixas')->where('id', $es['estorno_id'])->value('tipo') === 'ESTORNO' && $dd($exm['saldo_principal']) === $dd($vm2) && $dd($exm3['saldo_principal']) === $dd($vm3) && $db->table('fin_baixas_vinculos')->where('baixa_id', $mu['baixa_id'])->whereNotNull('ativo')->count() === 0);
    $k2 = $cnt(); $es2 = $fb->estornar($id, $mu['baixa_id'], 'Repetindo o estorno');
    t('estorno repetido e idempotente', $es2['repetida'] === true && $cnt() === $k2);
    $es3 = $fb->estornar($id, $db->table('fin_baixas')->where('chave', 'BX:LEGADO:P' . $pid($bt))->value('id'), 'Estorno da captura do legado');
    $c3 = $fb->capturarDoLegado($id, $C);
    t('baixa capturada e estornada de proposito nao e recriada pela captura', $c3['criadas'] === 0 && $db->table('fin_baixas')->where('chave', 'BX:LEGADO:P' . $pid($bt))->count() === 1);
    // falha simulada DEPOIS de gravar: duas parcelas com a mesma linha paga; a chave unica do banco estoura no 2o vinculo, com o 1o ja gravado
    $db->table('fluxo')->where('N', $m2->fluxo_n)->update(['DataPagto' => $hojeF, 'ValorPagto' => $vm2]);
    $ckF2 = (string) $db->selectOne('checksum table fluxo')->Checksum; $k3 = $cnt(); $ckEsp = $ckFin();
    $lancou = null;
    try { $fb->registrarBaixa($id, ['chave' => 'smoke-falha-0001', 'data_pagamento' => $hojeF, 'itens' => [['parcela_id' => $pm2, 'principal' => '10.00', 'fluxo_n_pago' => $m2->fluxo_n], ['parcela_id' => $pm3, 'principal' => '10.00', 'fluxo_n_pago' => $m2->fluxo_n]]]); $lancou = 'nao falhou'; }
    catch (\Throwable $ex2) { $lancou = get_class($ex2); }
    t('falha simulada apos gravar: a operacao e recusada e a transacao InnoDB desfaz baixa, vinculos e auditoria', $lancou !== 'nao falhou' && $cnt() === $k3, $lancou);
    t('a falha nao deixou resido no fluxo (MyISAM) nem no espelho', (string) $db->selectOne('checksum table fluxo')->Checksum === $ckF2 && $ckFin() === $ckEsp);
    $ok2 = $fb->registrarBaixa($id, ['chave' => 'smoke-falha-0001', 'data_pagamento' => $hojeF, 'itens' => [['parcela_id' => $pm2, 'principal' => '10.00', 'fluxo_n_pago' => $m2->fluxo_n]]]);
    t('depois da falha a mesma chave grava normalmente: nada ficou preso', !$ok2['repetida'] && $db->table('fin_baixas')->where('chave', 'BX:smoke-falha-0001')->count() === 1);

    echo "\n[guarda de centro de custo, permissao e conferencia final]\n";
    $caOk = (int) $db->table('emp_empreendimentos')->where('id', $id)->value('ca_cod'); $k4 = $cnt();
    $db->table('emp_empreendimentos')->where('id', $id)->update(['ca_cod' => 0]);
    $msg = (string) erro(function () use ($fb, $id, $pm2) { $fb->registrarBaixa($id, ['chave' => 'smoke-ca-zero', 'data_pagamento' => date('Y-m-d'), 'itens' => [['parcela_id' => $pm2, 'principal' => '1.00']]]); });
    $msg2 = (string) erro(function () use ($fb, $id, $mu) { $fb->estornar($id, $mu['baixa_id'], 'Estorno com centro zero'); });
    $db->table('emp_empreendimentos')->where('id', $id)->update(['ca_cod' => $caOk]);
    t('ca_cod 0 bloqueia registrar e estornar antes de gravar', $msg !== '' && $msg2 !== '' && $cnt() === $k4, mb_substr($msg, 0, 90));
    $mid = $central->table('menu')->where('rota', 'com.index')->value('id'); $central->table('menu_usuario')->insert(['usuarioId' => $u2, 'menuId' => $mid, 'created_at' => now(), 'updated_at' => now()]);
    $db->table('com_permissoes')->insert(['usuario_id' => $u2, 'acao' => 'fin_baixa_ver', 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]);
    Auth::loginUsingId($u2); ComPermissao::limpar();
    $cod = null; try { $fb->registrarBaixa($id, ['chave' => 'smoke-sem-perm', 'data_pagamento' => date('Y-m-d'), 'itens' => [['parcela_id' => $pm2, 'principal' => '1.00']]]); } catch (TerrenoException $ex3) { $cod = $ex3->getCode(); }
    $lido = is_array($fb->conferir($id, $C));
    Auth::loginUsingId(1); ComPermissao::limpar();
    t('usuario so com fin_baixa_ver consulta mas nao registra (403)', $cod === 403 && $lido === true && $cnt() === $k4);
    $cfx = $fb->conferir($id, $C);
    t('conferencia final sem ERRO; so os avisos esperados enquanto o legado e o dono da baixa', $cfx['ok'] === true, count($cfx['divergencias']) . ' aviso(s)');
    t('o servico inteiro nao escreveu no fluxo nem no Comercial desde a captura (linhas iguais)', (int) $db->table('fluxo')->count() === $nF1 && md5(json_encode($db->table('com_recebiveis')->where('contrato_id', $C)->orderBy('id')->get()->all())) === $ckRec0 && $ckFin() === $ckFin0);
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
// limpeza do legado MyISAM (sem rollback)
$limpoF = $db->table('fluxo')->where('N', '>', $maxFluxo)->delete();
// cli: TODO cliente criado pela ativacao (comprador E conjuge), nao so os de nome "Teste". O filtro anterior deixava o conjuge no legado.
$limpoC = $db->table('cli')->where('N', '>', $maxCli)->where('Cod', '>', $maxCod)->delete();
$ap = 0; foreach (array_diff($disco->exists('empreendimentos/financeiro/' . $id) ? $disco->allFiles('empreendimentos/financeiro/' . $id) : [], $antesR) as $n) { $disco->delete($n); $ap++; }
// residuo no legado MyISAM e no espelho: compara o retrato de TODAS as tabelas MyISAM e as contagens fin_* com o inicio
$ret1 = $retrato(); $ai1 = $autoInc(); $resid = [];
foreach ($ret0 as $t => $v) { if ($ret1[$t] !== $v) { $resid[] = $t . ' (linhas ' . $v['n'] . '->' . $ret1[$t]['n'] . ', checksum ' . ($v['ck'] === $ret1[$t]['ck'] ? 'igual' : 'DIFERENTE') . ')'; } }
echo "\n[residuo apos rollback e limpeza]\n";
t('nenhuma tabela MyISAM (' . count($myisam) . ') ficou com linha ou checksum diferente (fluxo, cli e demais)', $resid === [], $resid ? implode('; ', $resid) : 'retrato identico');
t('o espelho e as baixas em sombra nao deixaram linha em fin_receber, fin_receber_parcelas, fin_baixas nem fin_baixas_vinculos', $finCont() === $fin0);
t('contratos, recebiveis, razao do fluxo e historicos desfeitos', (int) $db->table('com_contratos')->count() === (int) $contratos0 && (int) $db->table('com_recebiveis')->count() === (int) $recebiveis0 && (int) $db->table('int_fluxo_lancamentos')->count() === (int) $lanc0 && (int) $db->table('com_historicos')->count() === (int) $hist0);
echo '  AUTO_INCREMENT (so informativo: nao ha como desfazer num rollback): fluxo ' . $ai0['fluxo'] . ' -> ' . $ai1['fluxo'] . ', cli ' . $ai0['cli'] . ' -> ' . $ai1['cli'] . "\n";
echo "\nresultado: $ok ok, $f falha(s); limpeza: fluxo=$limpoF cli=$limpoC arquivos=$ap; fluxo max=" . $db->table('fluxo')->max('N') . " (antes $maxFluxo) cli max=" . $db->table('cli')->max('N') . " (antes $maxCli) contratos=" . $db->table('com_contratos')->count() . "\n";
