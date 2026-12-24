<?php
// Financeiro Fase 3.1: espelho do Contas a Receber acompanha baixa em lote, renegociacao (e permuta, nos testes isolados). SO roda em COPIA ISOLADA (nome com "smoke"):
// DB_DATABASE_FINANCEIRO=werk_smoke_fin31_YYYYMMDD php tests/Smoke/financeiro_fase31.php
// Comercial etapa 7: contratos, assinaturas, ativacao, recebiveis idempotentes. Tabelas InnoDB em transacao desfeita; fluxo/cli (MyISAM) limpos manualmente.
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
    $fr = new FinReceberService(); $cart = new ComCarteiraService();
    $hd = $db->table('fin_receber')->where('contrato_id', $C)->first();
    $npar0 = (int) $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->count();
    t('a ativacao criou o espelho do contrato (1 parcela por recebivel financeiro)', $npar0 === (int) $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', '<>', 'NAO_FINANCEIRA')->count() && $fr->conferirContrato($id, $C)['ok'] === true, $npar0 . ' parcelas');
    $ckFin = function () use ($db, $hd) { return md5(json_encode($db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->orderBy('id')->get()->all())); };

    echo "\n[baixa em lote: total, parcial e falha isolada]\n";
    $ab = $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', 'ABERTA')->whereNotNull('fluxo_n')->orderBy('ordem')->limit(4)->get();
    $bt = $ab[0]; $bp = $ab[1]; $bf = $ab[2]; $bn = $ab[3];
    $hojeF = date('Y-m-d');
    // o que a tela legada do financeiro faz: baixa total (bt), baixa parcial com linha de saldo (bp), baixa total (bf)
    $vt = (float) $db->table('fluxo')->where('N', $bt->fluxo_n)->value('Valor'); $vp = (float) $db->table('fluxo')->where('N', $bp->fluxo_n)->value('Valor'); $vf = (float) $db->table('fluxo')->where('N', $bf->fluxo_n)->value('Valor');
    $pagoP = round($vp * 0.4, 2);
    $db->table('fluxo')->where('N', $bt->fluxo_n)->update(['DataPagto' => $hojeF, 'ValorPagto' => $vt]);
    $db->table('fluxo')->where('N', $bp->fluxo_n)->update(['DataPagto' => $hojeF, 'ValorPagto' => $pagoP]);
    $db->table('fluxo')->where('N', $bf->fluxo_n)->update(['DataPagto' => $hojeF, 'ValorPagto' => $vf]);
    $resid = (array) $db->table('fluxo')->where('N', $bp->fluxo_n)->first(); unset($resid['N']); $resid['Valor'] = round($vp - $pagoP, 2); $resid['DataPagto'] = null; $resid['ValorPagto'] = null; $resid['Obs'] = 'Receita venda Apto smoke - saldo da baixa parcial contrato CTR-SMOKE';
    $nResid = (int) $db->table('fluxo')->insertGetId($resid);
    // o espelho da parcela bf fica adulterado (valor original congelado diferente): so esse titulo deve falhar
    $db->table('fin_receber_parcelas')->where('recebivel_id', $bf->id)->update(['valor_original' => round($vf + 1, 2)]);
    $ckFin0 = $ckFin();
    $ckF0 = (string) $db->selectOne('checksum table fluxo')->Checksum; $nF0 = (int) $db->table('fluxo')->count();
    $r = $cart->sincronizar($id);
    $rt = $db->table('com_recebiveis')->where('id', $bt->id)->first(); $rp = $db->table('com_recebiveis')->where('id', $bp->id)->first(); $rf = $db->table('com_recebiveis')->where('id', $bf->id)->first();
    $pt = $db->table('fin_receber_parcelas')->where('recebivel_id', $bt->id)->first(); $pp = $db->table('fin_receber_parcelas')->where('recebivel_id', $bp->id)->first(); $pf = $db->table('fin_receber_parcelas')->where('recebivel_id', $bf->id)->first();
    t('lote: 1 baixado, 1 parcial e 1 falha', $r['baixados'] === 1 && count($r['parciais']) === 1 && count($r['falhas']) === 1, $r['message']);
    t('baixa total: recebivel RECEBIDA e parcela QUITADA com saldo zero', $rt->situacao === 'RECEBIDA' && abs((float) $rt->valor_recebido - $vt) < 0.005 && $pt->situacao === 'QUITADA' && abs((float) $pt->saldo) < 0.005 && abs((float) $pt->valor_quitado - $vt) < 0.005);
    t('baixa parcial NAO quita: recebivel segue ABERTA com o recebido, parcela PARCIAL com saldo', $rp->situacao === 'ABERTA' && abs((float) $rp->valor_recebido - $pagoP) < 0.005 && $pp->situacao === 'PARCIAL' && abs((float) $pp->saldo - ($vp - $pagoP)) < 0.005 && abs((float) $pp->valor_original - (float) $bp->valor_original) < 0.005);
    t('linha residual do fluxo NAO foi ligada a nenhum recebivel nem parcela', $db->table('com_recebiveis')->where('fluxo_n', $nResid)->count() === 0 && $db->table('fin_receber_parcelas')->where('fluxo_n', $nResid)->count() === 0 && (int) $pp->fluxo_n === (int) $bp->fluxo_n, 'residual N ' . $nResid);
    t('falha isolada: so o titulo adulterado falhou, com motivo claro, e voltou atras', $r['falhas'][0]['recebivel_id'] === (int) $bf->id && strpos($r['falhas'][0]['motivo'], 'congelado') !== false && $rf->situacao === 'ABERTA' && abs((float) $rf->valor_recebido) < 0.005 && abs((float) $pf->valor_original - round($vf + 1, 2)) < 0.005);
    t('titulo sem baixa no financeiro nao mudou', $db->table('com_recebiveis')->where('id', $bn->id)->value('situacao') === 'ABERTA');
    t('a baixa em lote nao escreveu nada no fluxo (checksum e linhas iguais)', (string) $db->selectOne('checksum table fluxo')->Checksum === $ckF0 && (int) $db->table('fluxo')->count() === $nF0);
    $hl = $db->table('com_historicos')->where('acao', 'CARTEIRA: BAIXAS SINCRONIZADAS DO FINANCEIRO')->where('emp_id', $id)->orderByDesc('id')->first();
    t('auditoria do lote com baixados, parciais e falhas', $hl && strpos((string) $hl->dados_novos, '"falhas"') !== false && strpos((string) $hl->dados_novos, '"parciais"') !== false);
    t('auditoria do espelho com origem FIN_RECEBER:baixa e usuario', $db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->where('origem', 'FIN_RECEBER:baixa')->where('usuario_id', 1)->count() >= 1);
    $ckFin1 = $ckFin();
    $r2 = $cart->sincronizar($id);
    t('idempotente: repetir nao baixa de novo, nao muda o espelho e repete parcial e falha', $r2['baixados'] === 0 && count($r2['parciais']) === 1 && count($r2['falhas']) === 1 && $ckFin() === $ckFin1);
    $db->table('fin_receber_parcelas')->where('recebivel_id', $bf->id)->update(['valor_original' => (float) $bf->valor_original]);
    $r3 = $cart->sincronizar($id);
    t('corrigida a divergencia, o titulo que falhou e baixado no proximo lote', $r3['baixados'] === 1 && count($r3['falhas']) === 0 && $db->table('com_recebiveis')->where('id', $bf->id)->value('situacao') === 'RECEBIDA' && $db->table('fin_receber_parcelas')->where('recebivel_id', $bf->id)->value('situacao') === 'QUITADA');
    t('conferencia do contrato sem divergencia de ERRO (so avisos)', $fr->conferirContrato($id, $C)['ok'] === true);

    echo "\n[renegociacao: falha do espelho DEPOIS de gravar no legado MyISAM]\n";
    $mens = array_values(array_filter($rg->elegiveis($C), function ($e) { return $e['tipo'] === 'MENSAL' && !$e['motivo']; }));
    $m3 = array_slice(array_column($mens, 'id'), 0, 3);
    $base = ['contrato_id' => $C, 'tipo' => 'REPARCELAMENTO', 'motivo' => 'Cliente com queda de renda, reparcelar o saldo', 'data_base' => $hoje, 'recebiveis' => $m3, 'n_parcelas' => 6, 'periodicidade' => 1, 'primeiro_vencimento' => date('Y-m-d', strtotime('+2 months')), 'juros_mensal_pct' => '0'];
    $g1 = $rg->criar($id, $base); $rg->acao($id, $g1, 'enviar_aprovacao');
    $mid = $central->table('menu')->where('rota', 'com.index')->value('id');
    $central->table('menu_usuario')->insert(['usuarioId' => $u2, 'menuId' => $mid, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['visualizar', 'renegociar', 'aprovar_renegociacao', 'aplicar_renegociacao'] as $ac) { $db->table('com_permissoes')->insert(['usuario_id' => $u2, 'acao' => $ac, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]); }
    $db->table('com_alcadas')->insert(['usuario_id' => $u2, 'tipo_operacao' => 'RENEGOCIACAO', 'limite' => 1000000, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    Auth::loginUsingId($u2); ComPermissao::limpar();
    $rg->acao($id, $g1, 'aprovar', ['justificativa' => 'Aprovada pela gerencia, cliente adimplente']);
    Auth::loginUsingId(1); ComPermissao::limpar();
    $rg->acao($id, $g1, 'gerar_termo'); $rg->anexarDocumento($id, $g1, 'TERMO_ASSINADO', arq('termo.pdf', 'termo-assinado'), $hoje);
    $recTot0 = (int) $db->table('com_recebiveis')->where('contrato_id', $C)->count(); $lanc1 = (int) $db->table('int_fluxo_lancamentos')->count(); $hist1 = (int) $db->table('com_historicos')->where('emp_id', $id)->count();
    $nF1 = (int) $db->table('fluxo')->count(); $antigos = $db->table('fluxo')->whereIn('N', $db->table('com_recebiveis')->whereIn('id', $m3)->pluck('fluxo_n')->all())->orderBy('N')->get(['N', 'Valor', 'Doc'])->all();
    $parc0 = $ckFin(); $nParc0 = (int) $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->count();
    // adultera o valor original congelado da 1a parcela antiga: o espelho recusa DEPOIS de aplicar() ter neutralizado os titulos antigos e criado os novos no fluxo
    $db->table('fin_receber_parcelas')->where('recebivel_id', $m3[0])->update(['valor_original' => 1.11]);
    $msg = (string) erro(function () use ($rg, $id, $g1) { $rg->acao($id, $g1, 'aplicar'); });
    t('falha do espelho recusa a aplicacao com mensagem clara', strpos($msg, 'congelado') !== false, mb_substr($msg, 0, 100));
    t('compensacao MyISAM: titulos antigos restaurados e titulos novos removidos do fluxo', (int) $db->table('fluxo')->count() === $nF1 && $db->table('fluxo')->whereIn('N', array_map(function ($a) { return $a->N; }, $antigos))->orderBy('N')->get(['N', 'Valor', 'Doc'])->all() == $antigos);
    t('rollback InnoDB: renegociacao segue APROVADA, recebiveis, razao e historico intactos', $db->table('com_renegociacoes')->where('id', $g1)->value('situacao') === 'APROVADA' && (int) $db->table('com_recebiveis')->where('contrato_id', $C)->count() === $recTot0 && $db->table('com_recebiveis')->whereIn('id', $m3)->where('situacao', 'ABERTA')->count() === 3 && (int) $db->table('int_fluxo_lancamentos')->count() === $lanc1 && (int) $db->table('com_historicos')->where('emp_id', $id)->count() === $hist1);
    t('o espelho tambem voltou atras (mesmas parcelas, so a adulteracao do teste)', (int) $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->count() === $nParc0);
    $db->table('fin_receber_parcelas')->where('recebivel_id', $m3[0])->update(['valor_original' => (float) $db->table('com_recebiveis')->where('id', $m3[0])->value('valor_original')]);
    t('estado restaurado: o espelho voltou ao retrato anterior a falha', $ckFin() === $parc0);

    echo "\n[renegociacao: aplicacao com espelho na mesma transacao]\n";
    $x = $rg->acao($id, $g1, 'aplicar');
    $G1 = $db->table('com_renegociacoes')->where('id', $g1)->first();
    t('aplicada normalmente depois de corrigido', $G1->situacao === 'APLICADA', $x['message']);
    $ant = $db->table('fin_receber_parcelas')->whereIn('recebivel_id', $m3)->get(); $novas = $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->where('reneg_id', $g1)->where('situacao', '<>', 'SUBSTITUIDA')->get();
    t('parcelas antigas SUBSTITUIDA com valor original preservado e ligadas a substituta', $ant->count() === 3 && $ant->every(function ($p) use ($db, $novas) { return $p->situacao === 'SUBSTITUIDA' && abs((float) $p->valor_original - (float) $db->table('com_recebiveis')->where('id', $p->recebivel_id)->value('valor_original')) < 0.005 && $p->substituida_por && $novas->contains('id', $p->substituida_por); }));
    t('6 parcelas novas com reneg_id, titulo e um unico vinculo ao recebivel', $novas->count() === 6 && $novas->every(function ($p) { return $p->fluxo_n && $p->recebivel_id; }) && $novas->pluck('recebivel_id')->unique()->count() === 6 && $novas->pluck('fluxo_n')->unique()->count() === 6);
    t('sem duplicidade: 1 parcela por recebivel financeiro', (int) $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->count() === (int) $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', '<>', 'NAO_FINANCEIRA')->count() && (int) $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->count() === $nParc0 + 6);
    t('conferencia do contrato sem divergencias de ERRO', $fr->conferirContrato($id, $C)['ok'] === true);
    t('auditoria do espelho com origem FIN_RECEBER:renegociacao', $db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->where('origem', 'FIN_RECEBER:renegociacao')->count() === 1);
    $ckX = $ckFin(); $y = $rg->acao($id, $g1, 'aplicar'); $sy = $fr->sincronizarContrato($id, $C);
    t('idempotente: aplicar de novo e sincronizar nao mudam o espelho', !empty($y['ja_aplicada']) && $sy['criadas'] === 0 && $sy['atualizadas'] === 0 && $ckFin() === $ckX);
    t('com_recebiveis dos antigos preservados (valor_original e SUBSTITUIDA)', $db->table('com_recebiveis')->whereIn('id', $m3)->where('situacao', 'SUBSTITUIDA')->count() === 3);
    echo "  (permuta: a liquidacao esta coberta pelos testes isolados; o smoke nao monta o fluxo completo de bens e documentos)\n";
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
