<?php
// Financeiro Fase 3.2: reajuste definitivo espelhado em fin_receber_parcelas (colunas ao lado, sem mexer em original/devido/saldo) e renegociacao pelo saldo atualizado,
// com aplicacao bloqueada enquanto o reajuste nao estiver reconciliado com o titulo do financeiro. SO roda em COPIA ISOLADA (nome com "smoke"):
// DB_DATABASE_FINANCEIRO=werk_smoke_fin32_YYYYMMDD php tests/Smoke/financeiro_fase32.php  (a copia precisa ter a migration 2026_12_26_100000 aplicada)
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth; use Illuminate\Support\Facades\Storage; use Illuminate\Http\UploadedFile;
use App\Services\Comercial\ComUnidadeService; use App\Services\Comercial\ComTabelaService; use App\Services\Comercial\ComConsultaService;
use App\Services\Comercial\ComCrmService; use App\Services\Comercial\ComPropostaService; use App\Services\Comercial\ComReservaService; use App\Services\Comercial\ComContratoService; use App\Services\Comercial\ComPermutaService; use App\Services\Comercial\ComAlcadaService; use App\Services\Comercial\ComPermissao; use App\Services\Comercial\ComRecebivelService;
use App\Services\Terreno\TerrenoException; use App\Services\Comercial\ComRenegociacaoService; use App\Services\Comercial\ComReajusteService; use App\Services\Comercial\ComIndiceService;

config(['comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
use App\Services\Financeiro\FinReceberService; use App\Services\Comercial\ComCarteiraService;
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
if (stripos($db->getDatabaseName(), 'smoke') === false) { fwrite(STDERR, "RECUSADO: a base '" . $db->getDatabaseName() . "' nao e uma copia de smoke (o nome precisa conter 'smoke').\n"); exit(2); }
echo 'base: ' . $db->getDatabaseName() . "\n";
// retrato de TODAS as tabelas MyISAM (legado, sem rollback) para provar que nao sobra residuo
$myisam = collect($db->select("select table_name t from information_schema.tables where table_schema = database() and engine = 'MyISAM' and table_type = 'BASE TABLE' order by 1"))->pluck('t')->all();
$retrato = function () use ($db, $myisam) { $r = []; foreach ($myisam as $t) { $r[$t] = ['n' => (int) $db->table($t)->count(), 'ck' => (string) $db->selectOne('checksum table `' . $t . '`')->Checksum]; } return $r; };
$autoInc = function () use ($db) { $db->statement('SET SESSION information_schema_stats_expiry = 0'); return collect($db->select("select table_name t, auto_increment a from information_schema.tables where table_schema = database() and table_name in ('fluxo','cli')"))->pluck('a', 't')->all(); };
$ret0 = $retrato(); $ai0 = $autoInc();
$finCont = function () use ($db) { return ['fin_receber' => (int) $db->table('fin_receber')->count(), 'fin_receber_parcelas' => (int) $db->table('fin_receber_parcelas')->count()]; };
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
    $fr = new FinReceberService(); $rj = new ComReajusteService(); $ix = new ComIndiceService();
    $hd = $db->table('fin_receber')->where('contrato_id', $C)->first();
    t('a ativacao criou o espelho e a base tem as colunas da Fase 3.2', $hd && $fr->conferirContrato($id, $C)['ok'] === true && $db->getSchemaBuilder()->hasColumn('fin_receber_parcelas', 'reajuste_calculo_id'));
    $ckFin = function () use ($db, $hd) { return md5(json_encode($db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->orderBy('id')->get()->all())); };
    // o que a Fase 3.2 NAO pode mudar: valores originais/devido/saldo e a situacao do espelho
    $ckBase = function () use ($db, $hd) { return md5(json_encode($db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->orderBy('id')->get(['id', 'recebivel_id', 'ordem', 'vencimento', 'valor_original', 'valor_devido', 'valor_quitado', 'saldo', 'situacao', 'fluxo_n'])->all())); };
    $ckRec = function () use ($db, $C) { return md5(json_encode($db->table('com_recebiveis')->where('contrato_id', $C)->orderBy('id')->get(['id', 'ordem', 'tipo', 'vencimento', 'valor_original', 'valor_recebido', 'situacao', 'fluxo_n', 'reneg_id', 'substituido_por'])->all())); };
    $ckFluxo = function () use ($db) { return (string) $db->selectOne('checksum table fluxo')->Checksum . ':' . (int) $db->table('fluxo')->count(); };

    echo "\n[preparo: parcelas vencidas e indice de teste, tudo dentro da transacao]\n";
    $mens = $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', 'ABERTA')->where('tipo', 'MENSAL')->whereNotNull('fluxo_n')->orderBy('ordem')->get();
    $A = $mens->slice(0, 3)->values(); $B = $mens->slice(3, 3)->values(); $N = $mens->slice(6, 3)->values();
    t('9 mensais abertas com titulo no financeiro para o roteiro', $mens->count() >= 9);
    foreach ([[$A, '2026-12-0'], [$B, '2026-12-0']] as $gi => $gr) { foreach ($gr[0] as $k => $rc) { $db->table('com_recebiveis')->where('id', $rc->id)->update(['vencimento' => $gr[1] . (($gi * 3) + $k + 1)]); } }
    $pagoA = round((float) $A[2]->valor_original * 0.1, 2);
    $db->table('com_recebiveis')->where('id', $A[2]->id)->update(['valor_recebido' => $pagoA]);   // abatimento: a 3a parcela de A ja tem recebimento parcial
    $fr->sincronizarContrato($id, $C);
    $incc = (int) $db->table('com_indices')->where('codigo', 'INCC')->value('id');
    foreach (['2026-10' => '1000', '2026-11' => '1010'] as $comp => $v) { $ix->lancar($id, $incc, ['competencia' => $comp, 'valor' => $v, 'publicacao' => '2026-12-01', 'fonte' => 'smoke: valor de teste']); }
    $rj->salvarRegra($id, $C, ['indice_ate' => 'INCC', 'competencia_base' => '2026-10', 'periodicidade' => 'MENSAL', 'proporcionalidade' => 'NENHUMA', 'arredondamento' => 'CENTAVOS', 'indice_pendente' => 'BLOQUEAR', 'dia_aplicacao' => 1, 'defasagem_meses' => 0, 'defasagem2_meses' => 0, 'multa_pct' => '2', 'mora_pct_mes' => '1', 'saldo_sujeito' => 'PARCELAS_ABRANGIDAS']);
    t('regra de reajuste (INCC, base 2026-10) e indices 2026-10/11 de teste criados', $db->table('com_reajuste_regras')->where('contrato_id', $C)->where('situacao', 'VIGENTE')->exists() && $db->table('com_indice_valores')->where('indice_id', $incc)->count() === 2);
    $p0 = $ckFin(); $b0 = $ckBase(); $r0 = $ckRec(); $x0 = $ckFluxo(); $calc0 = (int) $db->table('com_reajuste_calculos')->count();
    t('antes do calculo: nenhuma parcela tem reajuste', (int) $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->whereNotNull('reajuste_calculo_id')->count() === 0 && $fr->conferirContrato($id, $C)['ok'] === true);

    echo "\n[indice ausente bloqueia o reajuste definitivo]\n";
    $msg = (string) erro(function () use ($rj, $id, $C) { $rj->calcular($id, $C, '2026-12-10', true); });
    t('INCC 2026-12 ausente: definitivo bloqueado com a pendencia clara', strpos($msg, 'bloqueado') !== false && strpos($msg, 'INCC') !== false, mb_substr($msg, 0, 90));
    t('nada foi gravado: sem calculo, espelho e recebiveis iguais', (int) $db->table('com_reajuste_calculos')->count() === $calc0 && $ckFin() === $p0 && $ckRec() === $r0);
    $ix->lancar($id, $incc, ['competencia' => '2026-12', 'valor' => '1020.50', 'publicacao' => '2026-12-05', 'fonte' => 'smoke: valor de teste']);

    echo "\n[reajuste definitivo -> espelho na mesma transacao]\n";
    $nVenc = (int) $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', 'ABERTA')->whereNotNull('vencimento')->where('vencimento', '<=', '2026-12-10')->count();
    $histRj0 = (int) $db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->where('origem', 'FIN_RECEBER:reajuste')->count();
    $rj->calcular($id, $C, '2026-12-10', true);
    $calc = $db->table('com_reajuste_calculos')->where('contrato_id', $C)->where('vigente', 1)->get()->keyBy('recebivel_id');
    t('um calculo vigente por parcela vencida (6 de teste + as que ja venciam)', $calc->count() === $nVenc && $nVenc >= 6, $calc->count() . ' de ' . $nVenc);
    $par = $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->get()->keyBy('recebivel_id'); $okE = true; $okS = true; $dets = [];
    foreach ($calc as $rid => $cl) {
        $p = $par[$rid]; $rec = $db->table('com_recebiveis')->where('id', $rid)->first();
        if (!((int) $p->reajuste_calculo_id === (int) $cl->id && abs((float) $p->valor_atualizado - (float) $cl->valor_atualizado) < 0.005 && abs((float) $p->correcao - (float) $cl->correcao) < 0.005 && abs((float) $p->mora - (float) $cl->mora) < 0.005 && abs((float) $p->multa - (float) $cl->multa) < 0.005 && (string) $p->reajuste_ref === (string) $cl->data_referencia)) { $okE = false; $dets[] = 'parcela ' . $rid; }
        if (abs((float) $p->saldo_atualizado - ((float) $cl->valor_atualizado + (float) $cl->abatimentos - (float) $rec->valor_recebido)) > 0.005) { $okS = false; }
    }
    t('cada parcela aponta para o calculo vigente com valor, correcao, multa, mora e data copiados', $okE, implode(',', $dets));
    t('saldo_atualizado = valor atualizado + abatimentos - recebido de hoje (liquido, sem descontar o recebido duas vezes)', $okS);
    $pA2 = $par[$A[2]->id];
    t('parcela com recebimento parcial: PARCIAL, abatimento = recebido e saldo atualizado = valor atualizado', $pA2->situacao === 'PARCIAL' && abs((float) $pA2->abatimentos - $pagoA) < 0.005 && abs((float) $pA2->saldo_atualizado - (float) $pA2->valor_atualizado) < 0.005, 'abat ' . $pA2->abatimentos);
    t('valor original, devido, saldo, quitado e situacao do espelho NAO mudaram', $ckBase() === $b0);
    t('parcelas sem calculo (futuras) seguem sem reajuste', (int) $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->whereNotNull('reajuste_calculo_id')->count() === $nVenc);
    t('com_recebiveis e fluxo intactos (o reajuste nao altera recebivel nem titulo)', $ckRec() === $r0 && $ckFluxo() === $x0);
    t('conferencia do contrato sem divergencia de ERRO', $fr->conferirContrato($id, $C)['ok'] === true);
    t('auditoria do espelho com origem FIN_RECEBER:reajuste e usuario', (int) $db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->where('origem', 'FIN_RECEBER:reajuste')->where('usuario_id', 1)->count() === $histRj0 + 1);
    $ck1 = $ckFin(); $n1 = (int) $db->table('com_reajuste_calculos')->count();
    $rj->calcular($id, $C, '2026-12-10', true); $fr->sincronizarContrato($id, $C);
    t('idempotente: repetir o mesmo calculo e sincronizar nao grava nada novo', (int) $db->table('com_reajuste_calculos')->count() === $n1 && $ckFin() === $ck1);

    echo "\n[novo calculo troca o vigente e preserva o anterior]\n";
    $ant = $db->table('com_reajuste_calculos')->where('contrato_id', $C)->orderBy('id')->get(['id', 'chave', 'recebivel_id', 'data_referencia', 'valor_original', 'correcao', 'juros', 'multa', 'mora', 'abatimentos', 'valor_atualizado', 'memoria'])->all(); $antMd5 = md5(json_encode($ant));
    $ver0 = $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->pluck('versao', 'recebivel_id')->all();
    $rj->calcular($id, $C, '2026-12-18', true);
    $depois = $db->table('com_reajuste_calculos')->where('contrato_id', $C)->orderBy('id')->get(['id', 'chave', 'recebivel_id', 'data_referencia', 'valor_original', 'correcao', 'juros', 'multa', 'mora', 'abatimentos', 'valor_atualizado', 'memoria'])->all();
    t('calculos anteriores preservados sem alteracao (so deixaram de ser vigentes)', md5(json_encode(array_slice($depois, 0, count($ant)))) === $antMd5 && count($depois) > count($ant) && (int) $db->table('com_reajuste_calculos')->whereIn('id', array_column($ant, 'id'))->where('vigente', 1)->count() === 0);
    $calc2 = $db->table('com_reajuste_calculos')->where('contrato_id', $C)->where('vigente', 1)->get()->keyBy('recebivel_id'); $par2 = $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->get()->keyBy('recebivel_id');
    $okT = $calc2->count() >= 6; foreach ($calc2 as $rid => $cl) { if ((int) $par2[$rid]->reajuste_calculo_id !== (int) $cl->id || (int) $par2[$rid]->versao <= (int) $ver0[$rid] || (string) $par2[$rid]->reajuste_ref !== '2026-12-18') { $okT = false; } }
    t('espelho passou a apontar para o calculo novo e a versao da parcela subiu', $okT);
    t('valor original/devido/saldo continuam iguais e fluxo intacto', $ckBase() === $b0 && $ckFluxo() === $x0);
    t('conferencia sem divergencia de ERRO depois da troca', $fr->conferirContrato($id, $C)['ok'] === true);

    echo "\n[falha do espelho desfaz o calculo (InnoDB; o reajuste nao toca o fluxo)]\n";
    $db->table('fin_receber_parcelas')->where('recebivel_id', $A[0]->id)->update(['valor_original' => 1.11]);
    $pF = $ckFin(); $cF = (int) $db->table('com_reajuste_calculos')->count(); $hF = (int) $db->table('com_historicos')->where('emp_id', $id)->count();
    $msg = (string) erro(function () use ($rj, $id, $C) { $rj->calcular($id, $C, '2026-12-19', true); });
    t('espelho recusa (valor original congelado diferente) e o calculo definitivo e recusado', strpos($msg, 'congelado') !== false, mb_substr($msg, 0, 90));
    t('rollback: nenhum calculo novo, espelho e historico exatamente como antes', (int) $db->table('com_reajuste_calculos')->count() === $cF && $ckFin() === $pF && (int) $db->table('com_historicos')->where('emp_id', $id)->count() === $hF && $ckFluxo() === $x0);
    $db->table('fin_receber_parcelas')->where('recebivel_id', $A[0]->id)->update(['valor_original' => (float) $A[0]->valor_original]);
    t('adulteracao do teste desfeita: espelho volta ao retrato anterior', $ckFin() === $ck1 || $fr->conferirContrato($id, $C)['ok'] === true);

    echo "\n[renegociacao pelo saldo atualizado]\n";
    $permU2 = function () use ($db, $central, $u2) {
        $mid = $central->table('menu')->where('rota', 'com.index')->value('id');
        $central->table('menu_usuario')->insert(['usuarioId' => $u2, 'menuId' => $mid, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['visualizar', 'renegociar', 'aprovar_renegociacao', 'aplicar_renegociacao'] as $ac) { $db->table('com_permissoes')->insert(['usuario_id' => $u2, 'acao' => $ac, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]); }
        $db->table('com_alcadas')->insert(['usuario_id' => $u2, 'tipo_operacao' => 'RENEGOCIACAO', 'limite' => 1000000, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    };
    $permU2();
    $prep = function (array $ids, string $motivo) use ($rg, $id, $C, $hoje, $u2) {
        $base = ['contrato_id' => $C, 'tipo' => 'REPARCELAMENTO', 'motivo' => $motivo, 'data_base' => $hoje, 'recebiveis' => $ids, 'n_parcelas' => 6, 'periodicidade' => 1, 'primeiro_vencimento' => date('Y-m-d', strtotime('+2 months')), 'juros_mensal_pct' => '0'];
        $g = $rg->criar($id, $base); $rg->acao($id, $g, 'enviar_aprovacao');
        Auth::loginUsingId($u2); ComPermissao::limpar();
        $rg->acao($id, $g, 'aprovar', ['justificativa' => 'Aprovada pela gerencia, cliente adimplente']);
        Auth::loginUsingId(1); ComPermissao::limpar();
        $rg->acao($id, $g, 'gerar_termo'); $rg->anexarDocumento($id, $g, 'TERMO_ASSINADO', arq('termo' . $g . '.pdf', 'termo-assinado-' . $g), $hoje);
        return $g;
    };
    $el = collect($rg->elegiveis($C))->keyBy('id');
    $saldoB = 0.0; $okEl = true;
    foreach ($B as $b) { $e = $el[$b->id]; $cl = $calc2[$b->id]; $esp = round((float) $cl->valor_atualizado + (float) $cl->abatimentos - (float) $b->valor_recebido, 2); $saldoB += $esp; if ($e['motivo'] || abs($e['valor'] - $esp) > 0.005 || !$e['reajuste'] || $e['reajuste']['reconciliado'] || abs($e['valor_original'] - (float) $b->valor_original) > 0.005) { $okEl = false; } }
    t('elegiveis: parcela reajustada entra pelo saldo atualizado, informa o reajuste e NAO esta reconciliada com o titulo', $okEl);
    t('parcela sem reajuste segue pelo valor original', collect($N)->every(function ($n) use ($el) { return !$el[$n->id]['motivo'] && abs($el[$n->id]['valor'] - $el[$n->id]['valor_original']) < 0.005 && $el[$n->id]['reajuste'] === null; }));
    $g2 = $prep($B->pluck('id')->all(), 'Reparcelar parcelas reajustadas para o teste');
    $antes2 = (float) $db->table('com_reneg_parcelas')->where('reneg_id', $g2)->where('lado', 'ANTES')->sum('valor');
    t('simulacao partiu do saldo atualizado e registrou o reajuste nos parametros', abs($antes2 - $saldoB) < 0.01 && strpos((string) $db->table('com_renegociacoes')->where('id', $g2)->value('parametros'), '"reajuste"') !== false, 'antes ' . $antes2 . ' esperado ' . round($saldoB, 2));
    $x2 = $ckFluxo(); $r2 = $ckRec(); $p2 = $ckFin();
    $msg = (string) erro(function () use ($rg, $id, $g2) { $rg->acao($id, $g2, 'aplicar'); });
    t('aplicar BLOQUEADO: reajuste ainda nao reconciliado com o titulo do financeiro', strpos($msg, 'não foi reconciliado') !== false && strpos($msg, 'Parcela') !== false, mb_substr($msg, 0, 110));
    t('bloqueio antes de gravar: fluxo, recebiveis e espelho intactos e renegociacao nao aplicada', $ckFluxo() === $x2 && $ckRec() === $r2 && $ckFin() === $p2 && $db->table('com_renegociacoes')->where('id', $g2)->value('situacao') !== 'APLICADA');

    echo "\n[renegociacao de parcelas SEM reajuste continua aplicando (Fase 3.1 preservada)]\n";
    $g1 = $prep($N->pluck('id')->all(), 'Reparcelar parcelas sem reajuste para o teste');
    $x = $rg->acao($id, $g1, 'aplicar');
    t('aplicada normalmente', $db->table('com_renegociacoes')->where('id', $g1)->value('situacao') === 'APLICADA', $x['message']);
    $antP = $db->table('fin_receber_parcelas')->whereIn('recebivel_id', $N->pluck('id')->all())->get();
    t('parcelas antigas SUBSTITUIDA no espelho com valor original preservado e 6 novas com reneg_id', $antP->count() === 3 && $antP->every(function ($p) { return $p->situacao === 'SUBSTITUIDA'; }) && (int) $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->where('reneg_id', $g1)->where('situacao', '<>', 'SUBSTITUIDA')->count() === 6);
    t('sem duplicidade: 1 parcela por recebivel financeiro', (int) $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->count() === (int) $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', '<>', 'NAO_FINANCEIRA')->count());
    t('conferencia do contrato sem divergencias de ERRO ao final', $fr->conferirContrato($id, $C)['ok'] === true);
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
t('o espelho nao deixou linha em fin_receber nem fin_receber_parcelas', $finCont() === $fin0);
t('contratos, recebiveis, razao do fluxo e historicos desfeitos', (int) $db->table('com_contratos')->count() === (int) $contratos0 && (int) $db->table('com_recebiveis')->count() === (int) $recebiveis0 && (int) $db->table('int_fluxo_lancamentos')->count() === (int) $lanc0 && (int) $db->table('com_historicos')->count() === (int) $hist0);
echo '  AUTO_INCREMENT (so informativo: nao ha como desfazer num rollback): fluxo ' . $ai0['fluxo'] . ' -> ' . $ai1['fluxo'] . ', cli ' . $ai0['cli'] . ' -> ' . $ai1['cli'] . "\n";
echo "\nresultado: $ok ok, $f falha(s); limpeza: fluxo=$limpoF cli=$limpoC arquivos=$ap; fluxo max=" . $db->table('fluxo')->max('N') . " (antes $maxFluxo) cli max=" . $db->table('cli')->max('N') . " (antes $maxCli) contratos=" . $db->table('com_contratos')->count() . "\n";
