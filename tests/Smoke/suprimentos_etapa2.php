<?php
// Suprimentos etapa 2: cotacao, propostas, mapa comparativo e adjudicacao por alcada. Transacao desfeita; legado limpo manualmente.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth; use Illuminate\Support\Facades\Storage; use Illuminate\Http\UploadedFile;
use App\Services\Suprimentos\SupPlanoService; use App\Services\Suprimentos\SupSolicitacaoService; use App\Services\Suprimentos\SupConsultaService; use App\Services\Suprimentos\SupPermissao; use App\Services\Suprimentos\SupCotacaoService; use App\Services\Suprimentos\SupAlcadaService;
use App\Services\Terreno\TerrenoException;

config(['suprimentos.administradores' => [1], 'comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $central = DB::connection(config('database.default')); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
function arq($n, $c) { $p = sys_get_temp_dir() . '/' . uniqid('cot_') . '_' . $n; file_put_contents($p, $c); return new UploadedFile($p, $n, 'application/pdf', null, true); }
$id = 0; $emp = null;
$pl = new SupPlanoService(); $so = new SupSolicitacaoService(); $ct = new SupCotacaoService(); $al = new SupAlcadaService(); $co = new SupConsultaService();
$maxSol = (int) $db->table('solicitacao_compras')->max('id'); $maxIt = (int) $db->table('solicitacao_compra_items')->max('id'); $seqAntes = $db->table('solicitacao_compra_sequencias')->pluck('ultima_sequencia', 'codigo_centro')->all(); $maxCli = (int) $db->table('cli')->max('N'); $maxCod = (int) $db->table('cli')->max('Cod');
$disco = Storage::disk('local'); $antesR = $disco->exists('empreendimentos/financeiro/' . $id) ? $disco->allFiles('empreendimentos/financeiro/' . $id) : [];
$central->beginTransaction(); $db->beginTransaction();
$id = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-SUP', 'nome' => 'Empreendimento de teste de Suprimentos', 'ca_cod' => 2903, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]); $emp = $db->table('emp_empreendimentos')->where('id', $id)->first();
try {
    $nomes = $central->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')->where('bases.base', 'financeiro')->where('users.id', '<>', 1)->orderBy('users.id')->pluck('users.name', 'users.id')->all();
    $ids = array_keys($nomes); $u2 = (int) $ids[0]; $u3 = (int) ($ids[1] ?? $ids[0]); $hoje = date('Y-m-d'); $amanha = date('Y-m-d', strtotime('+1 day')); $semana = date('Y-m-d', strtotime('+7 days'));
    // fornecedores: 4 reais do cadastro (Forn = -1) ou criados no teste
    $forn = $db->table('cli')->where('Forn', -1)->orderBy('Cod')->limit(4)->pluck('Razao', 'Cod')->all();
    $k = 0; while (count($forn) < 4) { $k++; $cod = $maxCod + $k; $db->table('cli')->insert(['Cod' => $cod, 'Razao' => 'Fornecedor Teste ' . $k, 'Forn' => -1, 'Cli' => 0]); $forn[$cod] = 'Fornecedor Teste ' . $k; }
    [$fA, $fB, $fC, $fD] = array_keys($forn);
    // preparo: orcamento aprovado, plano e solicitacao
    $oid = (int) $db->table('orc_orcamentos')->insertGetId(['emp_id' => $id, 'versao' => 1, 'pacote_id' => (int) $db->table('prj_pacotes')->insertGetId(['emp_id' => $id, 'versao' => 1, 'data_base' => date('Y-m-d'), 'situacao' => 'LIBERADO', 'created_at' => now(), 'updated_at' => now()]), 'situacao' => 'APROVADO', 'total' => 1000000, 'compras_geradas_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $ins = function ($tipo, $prod, $desc, $und, $mes, $liq, $val) use ($db, $oid) { return $db->table('orc_compras')->insertGetId(['orc_id' => $oid, 'tipo' => $tipo, 'prod_id' => $prod, 'descricao' => $desc, 'unidade' => $und, 'mes' => $mes, 'qtd_bruta' => $liq, 'qtd_liquida' => $liq, 'valor_estimado' => $val, 'sem_produto' => 0]); };
    $ins('MATERIAL', 1, 'CIMENTO VOTORAN 50KG', 'UN', '2027-01', 100, 3500); $ins('MATERIAL', 4, 'SIKA GROUT 250 - 25KG', 'UN', '2027-02', 40, 2000); $ins('MATERIAL', 2, 'Terceiro material', 'UN', '2027-02', 20, 400);
    $p1 = $pl->gerar($id);
    $pi = function ($prod) use ($db, $p1) { return $db->table('sup_plano_itens')->where('plano_id', $p1)->where('prod_id', $prod)->first(); };
    $s1 = $so->criar($id, ['plano_id' => $p1, 'data_necessidade' => $amanha, 'itens' => [['plano_item_id' => $pi(1)->id, 'quantidade' => '30'], ['plano_item_id' => $pi(4)->id, 'quantidade' => '10'], ['plano_item_id' => $pi(2)->id, 'quantidade' => '5']]]);
    $si = $db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $s1)->orderBy('id')->pluck('id')->all(); [$siC, $siS, $siT] = $si;

    echo "[criacao e itens]\n";
    t('itens disponiveis: 3 itens da solicitacao ativa, sem cotacao', count($ct->itensDisponiveis($id)) === 3 && count(array_filter($ct->itensDisponiveis($id), function ($x) { return $x['cotacao']; })) === 0);
    t('sem descricao recusada', erro(function () use ($ct, $id, $siC) { $ct->criar($id, ['itens' => [$siC]]); }) !== null);
    t('sem itens recusado', erro(function () use ($ct, $id) { $ct->criar($id, ['descricao' => 'x', 'itens' => []]); }) !== null);
    t('prazo passado recusado', erro(function () use ($ct, $id, $siC) { $ct->criar($id, ['descricao' => 'x', 'prazo_resposta' => '2020-01-01', 'itens' => [$siC]]); }) !== null);
    t('item inexistente recusado', erro(function () use ($ct, $id) { $ct->criar($id, ['descricao' => 'x', 'itens' => [99999999]]); }) !== null);
    $c1 = $ct->criar($id, ['descricao' => 'Cimento e impermeabilizante', 'prazo_resposta' => $semana, 'itens' => [$siC, $siS]]);
    $C1 = $db->table('sup_cotacoes')->where('id', $c1)->first(); $CI = $db->table('sup_cotacao_itens')->where('cotacao_id', $c1)->orderBy('id')->get();
    t('cotacao em rascunho, numerada, com valor orcado do plano', $C1->situacao === 'RASCUNHO' && $C1->numero === 'SUPC-' . $id . '-00001' && abs((float) $C1->valor_orcado - 1550) < 0.01 && (int) $C1->min_propostas === 3);
    t('itens com orcado unitario e quantidade da solicitacao', $CI->count() === 2 && abs((float) $CI[0]->valor_orcado_unit - 35) < 0.0001 && abs((float) $CI[1]->valor_orcado_unit - 50) < 0.0001 && abs((float) $CI[0]->quantidade - 30) < 0.0001);
    t('item ja em cotacao viva recusado em outra cotacao', strpos((string) erro(function () use ($ct, $id, $siC) { $ct->criar($id, ['descricao' => 'dup', 'itens' => [$siC]]); }), 'já está na cotação') !== false);
    t('solicitacao com item em cotacao viva nao pode ser cancelada', strpos((string) erro(function () use ($so, $id, $s1) { $so->cancelar($id, $s1, 'Tentando cancelar com cotacao aberta'); }), 'cotação') !== false);

    echo "\n[fornecedores convidados]\n";
    t('cliente que nao e fornecedor recusado', erro(function () use ($ct, $id, $c1, $db) { $x = $db->table('cli')->where('Forn', '<>', -1)->value('Cod'); if (!$x) { throw new TerrenoException('sem cliente'); } $ct->convidar($id, $c1, (int) $x); }) !== null);
    t('codigo inexistente recusado', erro(function () use ($ct, $id, $c1) { $ct->convidar($id, $c1, 99999999); }) !== null);
    $ct->convidar($id, $c1, $fA); $ct->convidar($id, $c1, $fB);
    t('fornecedor duplicado recusado', strpos((string) erro(function () use ($ct, $id, $c1, $fA) { $ct->convidar($id, $c1, $fA); }), 'já foi convidado') !== false);
    t('busca de fornecedores por nome', count($ct->buscarFornecedores(mb_substr($forn[$fA], 0, 5))) >= 1 && $ct->buscarFornecedores('x') === []);
    t('abrir com 2 convidados (minimo 3) sem dispensa recusado mesmo para admin sem justificativa', strpos((string) erro(function () use ($ct, $id, $c1) { $ct->acao($id, $c1, 'abrir', ['prazo_resposta' => date('Y-m-d', strtotime('+7 days'))]); }), 'justificativa') !== false);
    $ct->convidar($id, $c1, $fC); $ct->convidar($id, $c1, $fD);
    $FA = $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c1)->where('fornecedor_cli', $fA)->value('id'); $FB = $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c1)->where('fornecedor_cli', $fB)->value('id'); $FC = $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c1)->where('fornecedor_cli', $fC)->value('id'); $FD = $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c1)->where('fornecedor_cli', $fD)->value('id');
    t('remover fornecedor em rascunho', is_null($ct->removerFornecedor($id, $c1, $FD)) && $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c1)->count() === 3);
    $ct->convidar($id, $c1, $fD); $FD = $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c1)->where('fornecedor_cli', $fD)->value('id');
    t('proposta antes de abrir recusada', strpos((string) erro(function () use ($ct, $id, $c1, $FA, $CI) { $ct->registrarProposta($id, $c1, $FA, ['prazo_entrega_dias' => 5, 'precos' => [$CI[0]->id => ['vlr_unit' => '10']]]); }), 'só recebe propostas quando aberta') !== false);
    t('abrir sem prazo de resposta recusado', erro(function () use ($ct, $id, $c1, $db) { $db->table('sup_cotacoes')->where('id', $c1)->update(['prazo_resposta' => null]); $ct->acao($id, $c1, 'abrir', []); }) !== null);
    $ct->acao($id, $c1, 'abrir', ['prazo_resposta' => $semana]);
    t('cotacao aberta aos fornecedores', $db->table('sup_cotacoes')->where('id', $c1)->value('situacao') === 'ABERTA');
    t('remover fornecedor depois de aberta recusado', erro(function () use ($ct, $id, $c1, $FD) { $ct->removerFornecedor($id, $c1, $FD); }) !== null);

    echo "\n[propostas]\n";
    $P = function ($u1, $u2, $d1 = 0, $i1 = 0) use ($CI) { return [$CI[0]->id => ['vlr_unit' => (string) $u1, 'desconto_pct' => (string) $d1, 'ipi_pct' => (string) $i1], $CI[1]->id => ['vlr_unit' => (string) $u2]]; };
    t('proposta sem precos recusada', erro(function () use ($ct, $id, $c1, $FA) { $ct->registrarProposta($id, $c1, $FA, ['prazo_entrega_dias' => 5, 'precos' => []]); }) !== null);
    t('proposta sem prazo de entrega recusada', erro(function () use ($ct, $id, $c1, $FA, $P) { $ct->registrarProposta($id, $c1, $FA, ['precos' => $P(34, 55)]); }) !== null);
    t('desconto de 100% recusado', erro(function () use ($ct, $id, $c1, $FA, $P) { $ct->registrarProposta($id, $c1, $FA, ['prazo_entrega_dias' => 5, 'precos' => $P(34, 55, 100)]); }) !== null);
    t('item de outra cotacao recusado', erro(function () use ($ct, $id, $c1, $FA) { $ct->registrarProposta($id, $c1, $FA, ['prazo_entrega_dias' => 5, 'precos' => [99999999 => ['vlr_unit' => '10']]]); }) !== null);
    t('fornecedor fora da cotacao recusado', erro(function () use ($ct, $id, $c1, $P) { $ct->registrarProposta($id, $c1, 99999999, ['prazo_entrega_dias' => 5, 'precos' => $P(34, 55)]); }) !== null);
    $ct->registrarProposta($id, $c1, $FA, ['prazo_entrega_dias' => 10, 'cond_pgto' => '30 dias', 'frete_valor' => '100,00', 'precos' => $P('34,00', '55,00')]);
    $ct->registrarProposta($id, $c1, $FB, ['prazo_entrega_dias' => 7, 'frete_valor' => '0', 'precos' => $P(36, 48)]);
    $ct->registrarProposta($id, $c1, $FC, ['prazo_entrega_dias' => 15, 'frete_valor' => '50', 'precos' => $P(33, 50, 5, 10)]);
    $pc = $db->table('sup_cotacao_precos')->where('cotacao_item_id', $CI[0]->id)->where('cotacao_fornecedor_id', $FC)->first();
    t('total do item em centavos exatos (30 x 33 x 0,95 x 1,10 = 1.034,55)', abs((float) $pc->total - 1034.55) < 0.005, (string) $pc->total);
    t('fornecedor passa a RESPONDEU com prazo e frete', $db->table('sup_cotacao_fornecedores')->where('id', $FA)->value('situacao') === 'RESPONDEU' && (int) $db->table('sup_cotacao_fornecedores')->where('id', $FA)->value('prazo_entrega_dias') === 10);
    t('declinio sem motivo recusado', erro(function () use ($ct, $id, $c1, $FD) { $ct->registrarProposta($id, $c1, $FD, ['declinar' => 1, 'motivo_declinio' => 'x']); }) !== null);
    $ct->registrarProposta($id, $c1, $FD, ['declinar' => 1, 'motivo_declinio' => 'Sem estoque para o prazo']);
    t('declinio registrado', $db->table('sup_cotacao_fornecedores')->where('id', $FD)->value('situacao') === 'DECLINOU');
    $rev = (int) $db->table('sup_cotacao_fornecedores')->where('id', $FA)->value('revisao');
    $ct->registrarProposta($id, $c1, $FA, ['prazo_entrega_dias' => 10, 'frete_valor' => '100', 'precos' => $P(34, 55)]);
    t('proposta revisada incrementa a revisao e a trilha guarda o antes e o depois', (int) $db->table('sup_cotacao_fornecedores')->where('id', $FA)->value('revisao') === $rev + 1 && $db->table('sup_historicos')->where('entidade_id', $c1)->where('acao', 'COTAÇÃO: PROPOSTA REVISADA')->whereNotNull('dados_anteriores')->exists());
    t('documento com extensao invalida recusado', erro(function () use ($ct, $id, $c1, $FA) { $ct->anexarProposta($id, $c1, $FA, arq('p.exe', 'mz')); }) !== null);
    $ct->anexarProposta($id, $c1, $FA, arq('proposta_A.pdf', 'proposta-A'));
    t('documento da proposta com SHA-256', $db->table('sup_cotacao_documentos')->where('cotacao_fornecedor_id', $FA)->value('hash_sha256') === hash('sha256', 'proposta-A'));

    echo "\n[mapa comparativo]\n";
    $m = $ct->mapa($c1); $mf = []; foreach ($m['fornecedores'] as $x) { $mf[$x['id']] = $x; }
    t('mapa: 3 propostas validas e completas, 1 declinio', $m['validas'] === 3 && $m['completas'] === 3 && $mf[$FD]['situacao'] === 'DECLINOU' && $mf[$FD]['score'] === null);
    t('totais por fornecedor incluem o frete (A 1.670, B 1.560, C 1.584,55)', abs($mf[$FA]['total'] - 1670) < 0.01 && abs($mf[$FB]['total'] - 1560) < 0.01 && abs($mf[$FC]['total'] - 1584.55) < 0.01);
    $i0 = $m['itens'][0]; $i1 = $m['itens'][1];
    t('menor preco por item (cimento: A; impermeabilizante: B)', $i0['propostas'][$FA]['menor'] === true && $i0['propostas'][$FB]['menor'] === false && $i1['propostas'][$FB]['menor'] === true && abs($i1['menor_total'] - 480) < 0.01);
    t('percentual acima do menor e acima do orcado por proposta', abs($i1['propostas'][$FA]['acima_menor_pct'] - 14.5833) < 0.001 && abs($i1['propostas'][$FA]['acima_orcado_pct'] - 10) < 0.001 && $i0['propostas'][$FA]['acima_orcado_pct'] < 0);
    t('score e posicao: o menor total com prazo melhor (B) lidera', $m['fornecedores'][0]['id'] === $FB && $m['fornecedores'][0]['posicao'] === 1 && $m['fornecedores'][0]['score'] > $mf[$FA]['score']);
    t('referencia do cadastro antigo de cotacoes quando existe (sem inventar)', $i0['ref_legado_unit'] === null || $i0['ref_legado_unit'] > 0);

    echo "\n[fechar e adjudicar]\n";
    $central->table('menu_usuario')->insert(['usuarioId' => $u2, 'menuId' => $central->table('menu')->where('rota', 'sup.index')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    if ($u3 !== $u2) { $central->table('menu_usuario')->insert(['usuarioId' => $u3, 'menuId' => $central->table('menu')->where('rota', 'sup.index')->value('id'), 'created_at' => now(), 'updated_at' => now()]); }
    $perm = function ($u, $acoes) use ($db) { $db->table('sup_permissoes')->where('usuario_id', $u)->delete(); foreach ($acoes as $a) { $db->table('sup_permissoes')->insert(['usuario_id' => $u, 'acao' => $a, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]); } SupPermissao::limpar(); };
    t('adjudicar antes de fechar recusado', erro(function () use ($ct, $id, $c1) { $ct->acao($id, $c1, 'adjudicar', ['itens' => []]); }) !== null);
    $ct->acao($id, $c1, 'fechar', []);
    t('cotacao fechada em analise', $db->table('sup_cotacoes')->where('id', $c1)->value('situacao') === 'EM_ANALISE');
    t('proposta depois de fechar recusada', erro(function () use ($ct, $id, $c1, $FB, $P) { $ct->registrarProposta($id, $c1, $FB, ['prazo_entrega_dias' => 7, 'precos' => $P(30, 30)]); }) !== null);
    $sel = function ($a, $b, $j = '') use ($CI) { return [$CI[0]->id => ['fornecedor_id' => $a], $CI[1]->id => ['fornecedor_id' => $b, 'justificativa' => $j]]; };
    t('sem escolher todos os itens recusado', strpos((string) erro(function () use ($ct, $id, $c1, $CI, $FA) { $ct->acao($id, $c1, 'adjudicar', ['itens' => [$CI[0]->id => ['fornecedor_id' => $FA]]]); }), 'escolha o fornecedor') !== false);
    t('fornecedor que declinou nao pode vencer', strpos((string) erro(function () use ($ct, $id, $c1, $sel, $FA, $FD) { $ct->acao($id, $c1, 'adjudicar', ['itens' => $sel($FA, $FD)]); }), 'proposta válida') !== false);
    t('vencedor acima do menor preco exige justificativa', strpos((string) erro(function () use ($ct, $id, $c1, $sel, $FA) { $ct->acao($id, $c1, 'adjudicar', ['itens' => $sel($FA, $FA)]); }), 'não é o menor preço') !== false);
    $r = $ct->acao($id, $c1, 'adjudicar', ['itens' => $sel($FA, $FA, 'Fornecedor A entrega as duas linhas juntas e tem frete unico')]);
    $C1 = $db->table('sup_cotacoes')->where('id', $c1)->first(); $adj = $db->table('sup_cotacao_adjudicacoes')->where('cotacao_id', $c1)->orderBy('cotacao_item_id')->get(); $alc = json_decode($C1->alcadas, true);
    t('adjudicacao proposta aguarda aprovacao com total, frete rateado e justificativa', $C1->situacao === 'AGUARDA_APROVACAO' && abs((float) $C1->valor_adjudicado - 1670) < 0.01 && $adj->count() === 2 && abs($adj->sum('frete_rateado') - 100) < 0.005 && abs($adj->sum('valor_total') - 1670) < 0.01 && $adj[1]->justificativa, $r['message']);
    t('alcadas exigidas: valor, acima do orcado (10%) e nao menor preco (14,58%)', count($alc) === 3 && $alc[0]['tipo'] === 'VALOR' && abs($alc[1]['valor'] - 10) < 0.01 && $alc[2]['tipo'] === 'NAO_MENOR_PRECO' && abs($alc[2]['valor'] - 14.5833) < 0.001);

    echo "\n[aprovacao por alcada e segregacao]\n";
    $perm($u2, ['visualizar', 'cotar', 'adjudicar', 'aprovar_cotacao']); if ($u3 !== $u2) { $perm($u3, ['visualizar', 'aprovar_cotacao']); }
    Auth::loginUsingId($u2); SupPermissao::limpar();
    t('aprovar sem parecer recusado', erro(function () use ($ct, $id, $c1) { $ct->acao($id, $c1, 'aprovar', ['parecer' => 'ok']); }) !== null);
    $c2 = null;
    Auth::loginUsingId(1); SupPermissao::limpar();
    // u2 propoe em outra cotacao para testar segregacao
    $c2 = $ct->criar($id, ['descricao' => 'Terceiro material', 'prazo_resposta' => $semana, 'itens' => [$siT]]);
    $CI2 = $db->table('sup_cotacao_itens')->where('cotacao_id', $c2)->first();
    foreach ([$fA, $fB, $fC] as $x) { $ct->convidar($id, $c2, $x); } $ct->acao($id, $c2, 'abrir', ['prazo_resposta' => $semana]);
    $F2 = $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c2)->orderBy('id')->pluck('id')->all();
    $ct->registrarProposta($id, $c2, $F2[0], ['prazo_entrega_dias' => 5, 'precos' => [$CI2->id => ['vlr_unit' => '25']]]); $ct->registrarProposta($id, $c2, $F2[1], ['prazo_entrega_dias' => 6, 'precos' => [$CI2->id => ['vlr_unit' => '26']]]); $ct->registrarProposta($id, $c2, $F2[2], ['prazo_entrega_dias' => 9, 'precos' => [$CI2->id => ['vlr_unit' => '27']]]);
    $ct->acao($id, $c2, 'fechar', []);
    Auth::loginUsingId($u2); SupPermissao::limpar();
    $ct->acao($id, $c2, 'adjudicar', ['itens' => [$CI2->id => ['fornecedor_id' => $F2[0]]]]);
    t('quem propos nao aprova a propria adjudicacao (segregacao)', strpos((string) erro(function () use ($ct, $id, $c2) { $ct->acao($id, $c2, 'aprovar', ['parecer' => 'Aprovando a minha proposta']); }), 'segregação') !== false);
    if ($u3 !== $u2) {
        Auth::loginUsingId($u3); SupPermissao::limpar();
        t('aprovador sem alcada cadastrada recusado', strpos((string) erro(function () use ($ct, $id, $c2) { $ct->acao($id, $c2, 'aprovar', ['parecer' => 'Aprovando sem alcada']); }), 'alçada') !== false);
        Auth::loginUsingId(1); SupPermissao::limpar();
        $al->salvar($id, ['tipo_operacao' => 'VALOR', 'usuario_id' => $u3, 'limite' => '100']);
        Auth::loginUsingId($u3); SupPermissao::limpar();
        t('alcada de valor menor que o adjudicado (R$ 125) nao basta', erro(function () use ($ct, $id, $c2) { $ct->acao($id, $c2, 'aprovar', ['parecer' => 'Alcada pequena demais']); }) !== null);
        Auth::loginUsingId(1); SupPermissao::limpar(); $db->table('sup_alcadas')->where('usuario_id', $u3)->update(['limite' => 1000]); Auth::loginUsingId($u3); SupPermissao::limpar();
        t('alcada de valor basta, mas falta a alcada de preco acima do orcado (25%)', strpos((string) erro(function () use ($ct, $id, $c2) { $ct->acao($id, $c2, 'aprovar', ['parecer' => 'Alcada de valor sem a de preco']); }), 'Preço acima do orçado') !== false);
        Auth::loginUsingId(1); SupPermissao::limpar(); $al->salvar($id, ['tipo_operacao' => 'ACIMA_ORCADO', 'usuario_id' => $u3, 'limite' => '30']); Auth::loginUsingId($u3); SupPermissao::limpar();
        t('com alcada suficiente o aprovador decide', $ct->acao($id, $c2, 'aprovar', ['parecer' => 'Menor preco e melhor prazo, dentro do orcado'])['message'] !== '');
        $C2 = $db->table('sup_cotacoes')->where('id', $c2)->first();
        t('adjudicada com decisor, data, parecer e hash congelado', $C2->situacao === 'ADJUDICADA' && (int) $C2->decidido_por_id === $u3 && strlen($C2->hash_adjudicacao) === 64 && $C2->parecer && $C2->decidido_em);
    } else { t('(sem segundo usuario no ambiente: etapas de alcada puladas)', true); }
    Auth::loginUsingId(1); SupPermissao::limpar();
    t('cotacao adjudicada e imutavel: reabrir, cancelar e nova proposta recusados', erro(function () use ($ct, $id, $c2) { $ct->acao($id, $c2, 'reabrir', ['motivo' => 'Tentando reabrir adjudicada']); }) !== null && erro(function () use ($ct, $id, $c2) { $ct->acao($id, $c2, 'cancelar', ['motivo' => 'Tentando cancelar adjudicada']); }) !== null);

    echo "\n[reprovar, reabrir, revalidar e cancelar]\n";
    t('admin aprova a cotacao 1 (isento de segregacao e alcada)', strpos($ct->acao($id, $c1, 'aprovar', ['parecer' => 'Frete unico compensa a diferenca na linha 2'])['message'], 'adjudicada') !== false && $db->table('sup_cotacoes')->where('id', $c1)->value('situacao') === 'ADJUDICADA');
    $c3 = $ct->criar($id, ['descricao' => 'Teste de reprovacao', 'prazo_resposta' => $semana, 'itens' => [$siC]]); $CI3 = $db->table('sup_cotacao_itens')->where('cotacao_id', $c3)->first();
    $t = $db->table('sup_solicitacao_itens')->where('id', $siC)->count();
    t('item ja adjudicado ainda ocupa a solicitacao? (adjudicada nao e viva: pode cotar de novo)', $c3 > 0 && $t === 1);
    foreach ([$fA, $fB, $fC] as $x) { $ct->convidar($id, $c3, $x); } $ct->acao($id, $c3, 'abrir', []);
    $F3 = $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c3)->orderBy('id')->pluck('id')->all();
    foreach ($F3 as $k => $fx) { $ct->registrarProposta($id, $c3, $fx, ['prazo_entrega_dias' => 5 + $k, 'precos' => [$CI3->id => ['vlr_unit' => (string) (30 + $k)]]]); }
    $ct->acao($id, $c3, 'fechar', []); $ct->acao($id, $c3, 'adjudicar', ['itens' => [$CI3->id => ['fornecedor_id' => $F3[0]]]]);
    t('reprovar sem parecer recusado', erro(function () use ($ct, $id, $c3) { $ct->acao($id, $c3, 'reprovar', ['parecer' => 'x']); }) !== null);
    $ct->acao($id, $c3, 'reprovar', ['parecer' => 'Preciso de uma terceira opiniao de preco']);
    t('reprovada volta a analise e limpa a adjudicacao proposta', $db->table('sup_cotacoes')->where('id', $c3)->value('situacao') === 'EM_ANALISE' && $db->table('sup_cotacao_adjudicacoes')->where('cotacao_id', $c3)->count() === 0 && abs((float) $db->table('sup_cotacoes')->where('id', $c3)->value('valor_adjudicado')) < 0.001);
    $ct->acao($id, $c3, 'reabrir', ['motivo' => 'Pedir nova rodada de precos aos fornecedores']);
    t('reaberta recebe propostas de novo', $db->table('sup_cotacoes')->where('id', $c3)->value('situacao') === 'ABERTA' && is_null($ct->registrarProposta($id, $c3, $F3[1], ['prazo_entrega_dias' => 4, 'precos' => [$CI3->id => ['vlr_unit' => '28']]])));
    $ct->acao($id, $c3, 'fechar', []); $ct->acao($id, $c3, 'adjudicar', ['itens' => [$CI3->id => ['fornecedor_id' => $F3[1]]]]);
    $db->table('sup_cotacao_precos')->where('cotacao_fornecedor_id', $F3[1])->update(['vlr_unit' => 99]);
    t('proposta alterada depois da adjudicacao proposta bloqueia a aprovacao', strpos((string) erro(function () use ($ct, $id, $c3) { $ct->acao($id, $c3, 'aprovar', ['parecer' => 'Aprovando apos mudanca de preco']); }), 'mudou') !== false);
    t('cancelar sem motivo recusado', erro(function () use ($ct, $id, $c3) { $ct->acao($id, $c3, 'cancelar', ['motivo' => 'x']); }) !== null);
    $ct->acao($id, $c3, 'cancelar', ['motivo' => 'Compra suspensa pela diretoria no teste']);
    t('cancelada libera o item para nova cotacao', $db->table('sup_cotacoes')->where('id', $c3)->value('situacao') === 'CANCELADA' && is_int($ct->criar($id, ['descricao' => 'Nova tentativa', 'itens' => [$siC]])));

    echo "\n[minimo de propostas e permissoes]\n";
    $c5 = $ct->criar($id, ['descricao' => 'Poucos fornecedores', 'prazo_resposta' => $semana, 'itens' => [$siS]]); $CI5 = $db->table('sup_cotacao_itens')->where('cotacao_id', $c5)->first();
    $ct->convidar($id, $c5, $fA); $ct->convidar($id, $c5, $fB);
    $perm($u2, ['visualizar', 'cotar']); Auth::loginUsingId($u2); SupPermissao::limpar();
    t('sem excecao_cotacao nao dispensa o minimo de convidados', strpos((string) erro(function () use ($ct, $id, $c5) { $ct->acao($id, $c5, 'abrir', ['prazo_resposta' => date('Y-m-d', strtotime('+3 days')), 'dispensa' => 'Fornecedor exclusivo na regiao']); }), 'não pode dispensar') !== false);
    t('sem a permissao adjudicar nao adjudica', erro(function () use ($ct, $id, $c5) { $ct->acao($id, $c5, 'adjudicar', ['itens' => []]); }) !== null);
    $perm($u2, ['visualizar', 'cotar', 'excecao_cotacao']); SupPermissao::limpar();
    $ct->acao($id, $c5, 'abrir', ['prazo_resposta' => date('Y-m-d', strtotime('+3 days')), 'dispensa' => 'Fornecedor exclusivo na regiao']);
    t('dispensa do minimo registrada com justificativa', strpos((string) $db->table('sup_cotacoes')->where('id', $c5)->value('dispensa_minimo'), 'exclusivo') !== false);
    $F5 = $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c5)->orderBy('id')->pluck('id')->all();
    $ct->registrarProposta($id, $c5, $F5[0], ['prazo_entrega_dias' => 3, 'precos' => [$CI5->id => ['vlr_unit' => '49']]]);
    t('fechar com 1 proposta valida (minimo 3) exige justificativa', strpos((string) erro(function () use ($ct, $id, $c5) { $ct->acao($id, $c5, 'fechar', []); }), 'justificativa') !== false);
    $ct->acao($id, $c5, 'fechar', ['dispensa' => 'Apenas um fornecedor respondeu a tempo']);
    t('fechar com dispensa justificada registra na cotacao', $db->table('sup_cotacoes')->where('id', $c5)->value('situacao') === 'EM_ANALISE' && strpos((string) $db->table('sup_cotacoes')->where('id', $c5)->value('dispensa_minimo'), 'a tempo') !== false);
    Auth::loginUsingId(1); SupPermissao::limpar();
    $perm($u2, ['visualizar']); Auth::loginUsingId($u2); SupPermissao::limpar();
    t('usuario sem cotar nao cria cotacao', erro(function () use ($ct, $id, $siT) { $ct->criar($id, ['descricao' => 'x', 'itens' => [$siT]]); }) !== null);
    Auth::loginUsingId(1); SupPermissao::limpar();

    echo "\n[consulta e auditoria]\n";
    $dd = $co->detalhe($id);
    t('detalhe traz cotacoes com mapa, itens disponiveis, alcadas e KPIs', count($dd['cotacoes']) >= 4 && isset($dd['cotacoes'][0]->mapa['fornecedores']) && is_array($dd['itens_disponiveis']) && count($dd['alcadas']) >= 1 && isset($dd['kpis']['cotacoes_abertas'], $dd['kpis']['cotacoes_adjudicadas']) && $dd['kpis']['cotacoes_adjudicadas'] === 2);
    t('trilha da cotacao completa com usuario e justificativa nas decisoes', $db->table('sup_historicos')->where('entidade', 'COTACAO')->where('entidade_id', $c1)->count() >= 9 && $db->table('sup_historicos')->where('entidade_id', $c1)->where('acao', 'COTAÇÃO: ADJUDICAÇÃO APROVADA')->whereNotNull('justificativa')->whereNotNull('usuario')->exists());
    @file_put_contents(__DIR__ . '/sup2_det.json', json_encode($dd, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
$ls = $db->table('solicitacao_compra_items')->where('id', '>', $maxIt)->delete(); $lc = $db->table('solicitacao_compras')->where('id', '>', $maxSol)->delete();
foreach ($db->table('solicitacao_compra_sequencias')->get() as $s) { if (!isset($seqAntes[$s->codigo_centro])) { $db->table('solicitacao_compra_sequencias')->where('codigo_centro', $s->codigo_centro)->delete(); } else { $db->table('solicitacao_compra_sequencias')->where('codigo_centro', $s->codigo_centro)->update(['ultima_sequencia' => $seqAntes[$s->codigo_centro]]); } }
$ap = 0; foreach (array_diff($disco->exists('empreendimentos/financeiro/' . $id) ? $disco->allFiles('empreendimentos/financeiro/' . $id) : [], $antesR) as $n) { $disco->delete($n); $ap++; }
$lcli = $db->table('cli')->where('N', '>', $maxCli)->where('Cod', '>', $maxCod)->where('Razao', 'like', 'Fornecedor Teste%')->delete();
echo "\nresultado: $ok ok, $f falha(s); limpeza: solicitacoes=$lc itens=$ls arquivos=$ap cli=$lcli; sup_cotacoes=" . $db->table('sup_cotacoes')->count() . " sup_alcadas=" . $db->table('sup_alcadas')->count() . "\n";
