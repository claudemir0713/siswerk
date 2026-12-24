<?php
// Suprimentos etapa 6: qualificacao, certidoes com validade, bloqueio, excecao, ganchos (cotacao, pedido, contrato, pagamento) e avaliacao.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth; use Illuminate\Support\Facades\Storage; use Illuminate\Http\UploadedFile;
use App\Services\Suprimentos\SupPlanoService; use App\Services\Suprimentos\SupSolicitacaoService; use App\Services\Suprimentos\SupConsultaService; use App\Services\Suprimentos\SupPermissao; use App\Services\Suprimentos\SupCotacaoService; use App\Services\Suprimentos\SupAlcadaService; use App\Services\Suprimentos\SupPedidoService; use App\Services\Suprimentos\SupContratoService; use App\Services\Suprimentos\SupFinanceiroService; use App\Services\Suprimentos\SupFornecedorService;
use App\Services\Terreno\TerrenoException;

config(['suprimentos.administradores' => [1], 'comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $central = DB::connection(config('database.default')); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
function arq($n, $c) { $p = sys_get_temp_dir() . '/' . uniqid('frn_') . '_' . $n; file_put_contents($p, $c); return new UploadedFile($p, $n, 'application/pdf', null, true); }
$pl = new SupPlanoService(); $so = new SupSolicitacaoService(); $ct = new SupCotacaoService(); $al = new SupAlcadaService(); $co = new SupConsultaService(); $pd = new SupPedidoService(); $ctr = new SupContratoService(); $fi = new SupFinanceiroService(); $fo = new SupFornecedorService();
$maxSol = (int) $db->table('solicitacao_compras')->max('id'); $maxIt = (int) $db->table('solicitacao_compra_items')->max('id'); $maxPed = (int) $db->table('pedido')->max('id'); $maxPit = (int) $db->table('pedido_items')->max('id'); $maxPh = (int) $db->table('pedido_historico')->max('id');
$seqAntes = $db->table('solicitacao_compra_sequencias')->pluck('ultima_sequencia', 'codigo_centro')->all(); $maxCod = (int) $db->table('cli')->max('Cod'); $maxFluxo = (int) $db->table('fluxo')->max('N');
$disco = Storage::disk('local'); $antesR = $disco->exists('empreendimentos/financeiro') ? $disco->allFiles('empreendimentos/financeiro') : [];
$central->beginTransaction(); $db->beginTransaction();
$id = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-SUP', 'nome' => 'Empreendimento de teste de Suprimentos', 'ca_cod' => 2903, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);
try {
    $nomes = $central->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')->where('bases.base', 'financeiro')->where('users.id', '<>', 1)->orderBy('users.id')->pluck('users.name', 'users.id')->all();
    $ids = array_keys($nomes); $u2 = (int) $ids[0]; $u3 = (int) ($ids[1] ?? $ids[0]); $hoje = date('Y-m-d'); $amanha = date('Y-m-d', strtotime('+1 day')); $semana = date('Y-m-d', strtotime('+7 days')); $conta = (int) $db->table('conta')->value('Cod');
    $forn = $db->table('cli')->where('Forn', -1)->orderBy('Cod')->limit(3)->pluck('Razao', 'Cod')->all(); $k = 0; while (count($forn) < 3) { $k++; $cod = $maxCod + $k; $db->table('cli')->insert(['Cod' => $cod, 'Razao' => 'Fornecedor Teste ' . $k, 'Forn' => -1, 'Cli' => 0]); $forn[$cod] = 'x'; } [$fA, $fB, $fC] = array_keys($forn);
    $cliNao = (int) $db->table('cli')->where('Forn', '<>', -1)->value('Cod');
    $menu = $central->table('menu')->where('rota', 'sup.index')->value('id'); foreach (array_unique([$u2, $u3]) as $u) { $central->table('menu_usuario')->insert(['usuarioId' => $u, 'menuId' => $menu, 'created_at' => now(), 'updated_at' => now()]); }
    $perm = function ($u, $acoes) use ($db) { $db->table('sup_permissoes')->where('usuario_id', $u)->delete(); foreach ($acoes as $a) { $db->table('sup_permissoes')->insert(['usuario_id' => $u, 'acao' => $a, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]); } SupPermissao::limpar(); };
    $como = function ($u) { Auth::loginUsingId($u); SupPermissao::limpar(); };
    $doc3 = function ($cli, $val = null) use ($fo, $id, $hoje) { foreach (['CND_FEDERAL', 'FGTS', 'CND_TRABALHISTA'] as $tp) { $fo->anexarDocumento($id, $cli, $tp, ['numero' => $tp . '-1', 'emissao' => $hoje, 'validade' => $val ?: date('Y-m-d', strtotime('+90 days'))], arq($tp . '.pdf', $tp . $cli)); } };

    echo "[cadastro e certidoes]\n";
    $perm($u2, ['visualizar']); $como($u2);
    t('sem permissao qualificar_fornecedor nao cadastra', erro(function () use ($fo, $id, $fA) { $fo->salvar($id, $fA, ['categorias' => 'Concreto']); }) !== null);
    $como(1);
    t('cliente que nao e fornecedor recusado', $cliNao ? erro(function () use ($fo, $id, $cliNao) { $fo->salvar($id, $cliNao, ['categorias' => 'x']); }) !== null : true);
    t('documento sem cadastro de qualificacao recusado', strpos((string) erro(function () use ($fo, $id, $fA, $hoje) { $fo->anexarDocumento($id, $fA, 'FGTS', ['validade' => date('Y-m-d', strtotime('+30 days'))], arq('x.pdf', 'x')); }), 'Cadastre a qualificação') !== false);
    $sa = $fo->salvar($id, $fA, ['categorias' => 'Concreto, alvenaria', 'observacoes' => 'Indicado pela engenharia']);
    $FA = $db->table('sup_fornecedores')->where('fornecedor_cli', $fA)->first();
    t('qualificacao iniciada EM_ANALISE', $FA->situacao === 'EM_ANALISE' && (int) $FA->versao === 1 && $FA->criado_por);
    t('edicao com versao antiga recusada e nova incrementa', strpos((string) erro(function () use ($fo, $id, $fA) { $fo->salvar($id, $fA, ['categorias' => 'x', 'versao' => 9]); }), 'outra pessoa') !== false && $fo->salvar($id, $fA, ['categorias' => 'Concreto, alvenaria e reboco', 'versao' => 1]) === (int) $FA->id && (int) $db->table('sup_fornecedores')->where('id', $FA->id)->value('versao') === 2);
    t('tipo de documento invalido recusado', erro(function () use ($fo, $id, $fA) { $fo->anexarDocumento($id, $fA, 'XX', ['validade' => '2030-01-01'], arq('x.pdf', 'x')); }) !== null);
    t('extensao invalida recusada', erro(function () use ($fo, $id, $fA) { $fo->anexarDocumento($id, $fA, 'FGTS', ['validade' => date('Y-m-d', strtotime('+30 days'))], arq('x.exe', 'mz')); }) !== null);
    t('certidao sem validade recusada', erro(function () use ($fo, $id, $fA) { $fo->anexarDocumento($id, $fA, 'FGTS', ['numero' => '1'], arq('x.pdf', 'x')); }) !== null);
    t('validade anterior a emissao recusada', erro(function () use ($fo, $id, $fA, $hoje) { $fo->anexarDocumento($id, $fA, 'FGTS', ['emissao' => $hoje, 'validade' => '2020-01-01'], arq('x.pdf', 'x')); }) !== null);
    t('emissao futura recusada', erro(function () use ($fo, $id, $fA) { $fo->anexarDocumento($id, $fA, 'FGTS', ['emissao' => date('Y-m-d', strtotime('+3 days')), 'validade' => date('Y-m-d', strtotime('+90 days'))], arq('x.pdf', 'x')); }) !== null);
    $fo->anexarDocumento($id, $fA, 'CND_FEDERAL', ['numero' => 'RFB-1', 'emissao' => $hoje, 'validade' => date('Y-m-d', strtotime('+10 days'))], arq('cnd.pdf', 'cnd-v1'));
    $d1 = collect($fo->documentos($fA))->firstWhere('tipo', 'CND_FEDERAL');
    t('certidao com SHA-256 e situacao A_VENCER (vence em 10 dias)', $d1['hash_sha256'] === hash('sha256', 'cnd-v1') && $d1['situacao'] === 'A_VENCER');
    $fo->anexarDocumento($id, $fA, 'CND_FEDERAL', ['numero' => 'RFB-2', 'emissao' => $hoje, 'validade' => date('Y-m-d', strtotime('+90 days'))], arq('cnd2.pdf', 'cnd-v2'));
    $dd = collect($fo->documentos($fA))->where('tipo', 'CND_FEDERAL')->values();
    t('nova versao substitui a anterior sem apaga-la (historico preservado)', $dd->count() === 2 && $dd[0]['situacao'] === 'VIGENTE' && $dd[1]['situacao'] === 'SUBSTITUIDO' && $db->table('sup_forn_documentos')->where('fornecedor_cli', $fA)->where('tipo', 'CND_FEDERAL')->count() === 2);
    t('qualificar com certidoes obrigatorias faltando recusado', strpos((string) erro(function () use ($fo, $id, $fA) { $fo->acao($id, $fA, 'qualificar'); }), 'pendentes') !== false);
    $fo->anexarDocumento($id, $fA, 'FGTS', ['numero' => 'F1', 'emissao' => $hoje, 'validade' => date('Y-m-d', strtotime('+90 days'))], arq('fgts.pdf', 'fgts')); $fo->anexarDocumento($id, $fA, 'CND_TRABALHISTA', ['numero' => 'T1', 'emissao' => $hoje, 'validade' => date('Y-m-d', strtotime('+90 days'))], arq('trab.pdf', 'trab'));
    $r = $fo->acao($id, $fA, 'qualificar'); $FA = $db->table('sup_fornecedores')->where('id', $FA->id)->first();
    t('qualificado com validade de 12 meses', $FA->situacao === 'QUALIFICADO' && $FA->validade_qualificacao === date('Y-m-d', strtotime('+12 months')) && $FA->qualificado_por, $r['message']);
    t('fornecedor qualificado e regular: sem pendencias', $fo->pendencias($fA) === []);

    echo "\n[regularidade, bloqueio e reprovacao]\n";
    $db->table('sup_forn_documentos')->where('fornecedor_cli', $fA)->where('tipo', 'FGTS')->where('substituido', 0)->update(['validade' => date('Y-m-d', strtotime('-2 days'))]);
    t('certidao obrigatoria vencida torna o qualificado irregular', count($fo->pendencias($fA)) === 1 && strpos($fo->pendencias($fA)[0], 'vencida') !== false && collect($fo->documentos($fA))->firstWhere('tipo', 'FGTS')['situacao'] === 'VENCIDO');
    $fo->anexarDocumento($id, $fA, 'FGTS', ['numero' => 'F2', 'emissao' => $hoje, 'validade' => date('Y-m-d', strtotime('+90 days'))], arq('fgts2.pdf', 'fgts2'));
    t('renovar a certidao regulariza', $fo->pendencias($fA) === []);
    $db->table('sup_fornecedores')->where('id', $FA->id)->update(['validade_qualificacao' => date('Y-m-d', strtotime('-1 day'))]);
    t('qualificacao vencida torna irregular ate requalificar', strpos($fo->pendencias($fA)[0], 'qualificação venceu') !== false);
    $fo->acao($id, $fA, 'qualificar'); t('requalificado volta a regular', $fo->pendencias($fA) === [] && $db->table('sup_historicos')->where('acao', 'FORNECEDOR: REQUALIFICADO')->exists());
    t('bloquear sem motivo recusado', erro(function () use ($fo, $id, $fA) { $fo->acao($id, $fA, 'bloquear', ['motivo' => 'x']); }) !== null);
    $como($u2);
    t('sem a permissao bloquear_fornecedor nao bloqueia', erro(function () use ($fo, $id, $fA) { $fo->acao($id, $fA, 'bloquear', ['motivo' => 'Tentando bloquear sem permissao']); }) !== null);
    $como(1); $fo->acao($id, $fA, 'bloquear', ['motivo' => 'Inadimplencia trabalhista comprovada na obra X']);
    t('bloqueado: pendencia com o motivo e historico', strpos($fo->pendencias($fA)[0], 'Inadimplencia') !== false && $db->table('sup_historicos')->where('acao', 'FORNECEDOR: BLOQUEADO')->whereNotNull('justificativa')->exists());
    t('bloquear de novo recusado; qualificar bloqueado recusado', erro(function () use ($fo, $id, $fA) { $fo->acao($id, $fA, 'bloquear', ['motivo' => 'Bloqueando novamente o mesmo']); }) !== null && strpos((string) erro(function () use ($fo, $id, $fA) { $fo->acao($id, $fA, 'qualificar'); }), 'desbloqueie') !== false);
    $fo->acao($id, $fA, 'desbloquear', ['motivo' => 'Regularizou a situacao trabalhista']);
    t('desbloqueado volta a analise (nao opera sem requalificar quando a empresa exige)', $db->table('sup_fornecedores')->where('id', $FA->id)->value('situacao') === 'EM_ANALISE');
    $fo->acao($id, $fA, 'qualificar');
    t('reprovar sem motivo recusado', erro(function () use ($fo, $id, $fA) { $fo->acao($id, $fA, 'reprovar', ['motivo' => 'x']); }) !== null);
    $fo->salvar($id, $fB, ['categorias' => 'Hidraulica']); $fo->acao($id, $fB, 'reprovar', ['motivo' => 'Sem certidoes e sem estrutura minima']);
    t('reprovado e irregular', strpos($fo->pendencias($fB)[0], 'reprovado') !== false);
    t('sem ficha: apto quando a empresa nao exige qualificacao e barrado quando exige', $fo->pendencias($fC) === [] && (function () use ($fo, $fC) { config(['suprimentos.exigir_qualificacao' => true]); $p = $fo->pendencias($fC); config(['suprimentos.exigir_qualificacao' => false]); return count($p) === 1 && strpos($p[0], 'sem qualificação') !== false; })());
    t('em analise so barra quando a empresa exige qualificacao', (function () use ($fo, $id, $fC) { $fo->salvar($id, $fC, ['categorias' => 'Eletrica']); $a = $fo->pendencias($fC); config(['suprimentos.exigir_qualificacao' => true]); $b = $fo->pendencias($fC); config(['suprimentos.exigir_qualificacao' => false]); return $a === [] && count($b) === 1; })());

    // preparo do fluxo de compras: orcamento, plano, solicitacao e cotacao com A e C (B reprovado)
    $oid = (int) $db->table('orc_orcamentos')->insertGetId(['emp_id' => $id, 'versao' => 1, 'pacote_id' => (int) $db->table('prj_pacotes')->insertGetId(['emp_id' => $id, 'versao' => 1, 'data_base' => date('Y-m-d'), 'situacao' => 'LIBERADO', 'created_at' => now(), 'updated_at' => now()]), 'situacao' => 'APROVADO', 'total' => 900000, 'compras_geradas_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $ins = function ($tipo, $prod, $desc, $und, $liq, $val) use ($db, $oid) { $db->table('orc_compras')->insert(['orc_id' => $oid, 'tipo' => $tipo, 'prod_id' => $prod, 'descricao' => $desc, 'unidade' => $und, 'mes' => '2027-01', 'qtd_bruta' => $liq, 'qtd_liquida' => $liq, 'valor_estimado' => $val, 'sem_produto' => 0]); };
    $ins('MATERIAL', 1, 'CIMENTO VOTORAN 50KG', 'UN', 100, 5000); $ins('CONTRATACAO', null, 'Alvenaria — empreiteira', 'M2', 500, 30000);
    $p1 = $pl->gerar($id); $pi = function ($d) use ($db, $p1) { return $db->table('sup_plano_itens')->where('plano_id', $p1)->where('descricao', 'like', $d . '%')->first(); };
    $s1 = $so->criar($id, ['plano_id' => $p1, 'data_necessidade' => $amanha, 'itens' => [['plano_item_id' => $pi('CIMENTO')->id, 'quantidade' => '30']]]); $siC = $db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $s1)->value('id');

    echo "\n[ganchos: cotacao]\n";
    $c1 = $ct->criar($id, ['descricao' => 'Cimento', 'prazo_resposta' => $semana, 'itens' => [$siC]]); $CI = $db->table('sup_cotacao_itens')->where('cotacao_id', $c1)->first();
    t('convite de fornecedor reprovado barrado', strpos((string) erro(function () use ($ct, $id, $c1, $fB) { $ct->convidar($id, $c1, $fB); }), 'reprovado') !== false);
    $ct->convidar($id, $c1, $fA); $ct->convidar($id, $c1, $fC);
    $perm($u2, ['visualizar', 'cotar']); $perm($u3, ['visualizar', 'cotar', 'excecao_fornecedor']);
    $como($u2);
    t('sem excecao_fornecedor nem a justificativa libera o irregular', erro(function () use ($ct, $id, $c1, $fB) { $ct->convidar($id, $c1, $fB, 'Fornecedor unico da regiao para o item'); }) !== null);
    $como($u3);
    t('com a permissao, justificativa curta continua barrada', erro(function () use ($ct, $id, $c1, $fB) { $ct->convidar($id, $c1, $fB, 'curta'); }) !== null);
    $ct->convidar($id, $c1, $fB, 'Fornecedor unico da regiao para o item e autorizado pela diretoria'); $como(1);
    t('excecao registrada na trilha com pendencias, operacao e justificativa', $db->table('sup_historicos')->where('acao', 'FORNECEDOR: IRREGULAR LIBERADO POR EXCEÇÃO')->where('usuario_id', $u3)->whereNotNull('justificativa')->exists() && $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c1)->count() === 3);
    $ct->acao($id, $c1, 'abrir', ['prazo_resposta' => $semana]); [$FAx, $FBx, $FCx] = [$db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c1)->where('fornecedor_cli', $fA)->value('id'), $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c1)->where('fornecedor_cli', $fB)->value('id'), $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c1)->where('fornecedor_cli', $fC)->value('id')];
    foreach ([[$FAx, 34, 10], [$FBx, 36, 7], [$FCx, 33, 15]] as $x) { $ct->registrarProposta($id, $c1, $x[0], ['prazo_entrega_dias' => $x[2], 'precos' => [$CI->id => ['vlr_unit' => (string) $x[1]]]]); }
    $ct->acao($id, $c1, 'fechar', []); $mp = collect($ct->mapa($c1)['fornecedores'])->keyBy('fornecedor_cli');
    t('mapa mostra qualificacao e irregularidade por fornecedor', $mp[$fA]['qualificacao'] === 'QUALIFICADO' && $mp[$fA]['irregular'] === false && $mp[$fB]['qualificacao'] === 'REPROVADO' && $mp[$fB]['irregular'] === true && $mp[$fC]['qualificacao'] === 'EM_ANALISE');

    echo "\n[ganchos: adjudicacao, pedido, contrato e pagamento]\n";
    t('adjudicar fornecedor irregular recusado', strpos((string) erro(function () use ($ct, $id, $c1, $CI, $FBx) { $ct->acao($id, $c1, 'adjudicar', ['itens' => [$CI->id => ['fornecedor_id' => $FBx, 'justificativa' => 'Escolhido apesar do preco maior']]]); }), 'adjudicação') !== false);
    $ct->acao($id, $c1, 'adjudicar', ['itens' => [$CI->id => ['fornecedor_id' => $FAx, 'justificativa' => 'Melhor historico de entrega e fornecedor qualificado']]]);
    $db->table('sup_forn_documentos')->where('fornecedor_cli', $fA)->where('tipo', 'CND_TRABALHISTA')->where('substituido', 0)->update(['validade' => date('Y-m-d', strtotime('-1 day'))]);
    t('certidao vencida entre a proposta e a aprovacao barra a aprovacao da adjudicacao', strpos((string) erro(function () use ($ct, $id, $c1) { $ct->acao($id, $c1, 'aprovar', ['parecer' => 'Aprovando com certidao vencida']); }), 'aprovação da adjudicação') !== false);
    $fo->anexarDocumento($id, $fA, 'CND_TRABALHISTA', ['numero' => 'T2', 'emissao' => $hoje, 'validade' => date('Y-m-d', strtotime('+90 days'))], arq('trab2.pdf', 'trab2'));
    $ct->acao($id, $c1, 'aprovar', ['parecer' => 'Certidao renovada, adjudicacao aprovada no teste']);
    $fo->acao($id, $fA, 'bloquear', ['motivo' => 'Bloqueio temporario para o teste de pedido']);
    t('gerar pedido para fornecedor bloqueado recusado', strpos((string) erro(function () use ($pd, $id, $c1, $conta, $semana) { $pd->gerar($id, $c1, ['conta_id' => $conta, 'data_entrega' => $semana]); }), 'bloqueado') !== false);
    $fo->acao($id, $fA, 'desbloquear', ['motivo' => 'Bloqueio temporario encerrado no teste']); $fo->acao($id, $fA, 'qualificar');
    $g = $pd->gerar($id, $c1, ['conta_id' => $conta, 'data_entrega' => $semana]); $pedId = $g['ids'][0];
    $fo->acao($id, $fA, 'bloquear', ['motivo' => 'Novo bloqueio antes da emissao do pedido']);
    t('emitir pedido de fornecedor bloqueado entre a geracao e a emissao recusado', strpos((string) erro(function () use ($pd, $id, $pedId) { $pd->acao($id, $pedId, 'emitir'); }), 'emissão do pedido') !== false);
    $fo->acao($id, $fA, 'desbloquear', ['motivo' => 'Novo bloqueio encerrado no teste']); $fo->acao($id, $fA, 'qualificar');
    $pd->acao($id, $pedId, 'emitir'); t('regularizado, o pedido emite', $db->table('sup_pedidos')->where('id', $pedId)->value('situacao') === 'EMITIDO');
    // contrato
    $dadosC = function ($cli) use ($conta, $pi, $db, $p1) { $al = $db->table('sup_plano_itens')->where('plano_id', $p1)->where('descricao', 'like', 'Alvenaria%')->first(); return ['tipo' => 'EMPREITADA', 'fornecedor_cli' => $cli, 'objeto' => 'Execucao de alvenaria do bloco A do empreendimento', 'retencao_pct' => '5', 'garantia_pct' => '0', 'prazo_inicio' => date('Y-m-d', strtotime('+10 days')), 'prazo_fim' => date('Y-m-d', strtotime('+120 days')), 'conta_id' => $conta, 'itens' => [['plano_item_id' => $al->id, 'quantidade' => '500', 'vlr_unit' => '58']], 'parcelas' => [['descricao' => 'Mobilizacao', 'percentual' => '50', 'vencimento' => date('Y-m-d', strtotime('+15 days'))], ['descricao' => 'Entrega', 'percentual' => '50', 'vencimento' => date('Y-m-d', strtotime('+100 days'))]]]; };
    t('contrato com fornecedor reprovado recusado na criacao', strpos((string) erro(function () use ($ctr, $id, $dadosC, $fB) { $ctr->criar($id, $dadosC($fB)); }), 'contrato') !== false);
    $cA = $ctr->criar($id, $dadosC($fA)); $ctr->acao($id, $cA, 'enviar_aprovacao'); $ctr->acao($id, $cA, 'aprovar', ['parecer' => 'Aprovado para o teste de fornecedores']); $ctr->acao($id, $cA, 'minuta'); $ctr->acao($id, $cA, 'enviar_assinatura');
    foreach ($db->table('sup_contrato_assinaturas')->where('contrato_id', $cA)->get() as $a) { $ctr->registrarAssinatura($id, $a->id, arq('s' . $a->id . '.pdf', 's' . $a->id), $hoje); }
    $fo->acao($id, $fA, 'bloquear', ['motivo' => 'Bloqueio no meio da assinatura do contrato']);
    t('ativar contrato de fornecedor bloqueado recusado', strpos((string) erro(function () use ($ctr, $id, $cA) { $ctr->acao($id, $cA, 'ativar'); }), 'ativação do contrato') !== false);
    $fo->acao($id, $fA, 'desbloquear', ['motivo' => 'Bloqueio no contrato encerrado no teste']); $fo->acao($id, $fA, 'qualificar'); $ctr->acao($id, $cA, 'ativar');
    t('contrato ativa com fornecedor regular', $db->table('sup_contratos')->where('id', $cA)->value('situacao') === 'ATIVO');
    $db->table('sup_forn_documentos')->where('fornecedor_cli', $fA)->where('tipo', 'CND_FEDERAL')->where('substituido', 0)->update(['validade' => date('Y-m-d', strtotime('-3 days'))]);
    t('liberar pagamento com certidao vencida barrado (configuracao padrao)', strpos((string) erro(function () use ($fi, $id, $cA) { $fi->liberarParcela($id, $cA, 1, ['condicao_cumprida' => 'Mobilizacao concluida e atestada pela fiscalizacao']); }), 'liberação de pagamento') !== false);
    config(['suprimentos.bloquear_pagamento_irregular' => false]);
    t('com a configuracao desligada o pagamento nao e barrado', strpos($fi->liberarParcela($id, $cA, 1, ['condicao_cumprida' => 'Mobilizacao concluida e atestada pela fiscalizacao'])['message'], 'liberada') !== false);
    config(['suprimentos.bloquear_pagamento_irregular' => true]);
    t('com a configuracao ligada e excecao justificada o pagamento segue e fica na trilha', strpos($fi->liberarParcela($id, $cA, 2, ['condicao_cumprida' => 'Entrega concluida e termo de recebimento assinado', 'justificativa_irregular' => 'Certidao em renovacao, pagamento autorizado pela diretoria'])['message'], 'liberada') !== false && $db->table('sup_historicos')->where('acao', 'FORNECEDOR: IRREGULAR LIBERADO POR EXCEÇÃO')->where('dados_novos', 'like', '%liberação de pagamento%')->exists());
    $fo->anexarDocumento($id, $fA, 'CND_FEDERAL', ['numero' => 'RFB-3', 'emissao' => $hoje, 'validade' => date('Y-m-d', strtotime('+90 days'))], arq('cnd3.pdf', 'cnd-v3'));

    echo "\n[avaliacao de desempenho]\n";
    $perm($u2, ['visualizar']); $como($u2);
    t('sem a permissao avaliar_fornecedor nao avalia', erro(function () use ($fo, $id, $fA, $cA) { $fo->avaliar($id, $fA, ['ref_tipo' => 'CONTRATO', 'ref_id' => $cA, 'nota_prazo' => 8, 'nota_qualidade' => 8, 'nota_preco' => 8, 'nota_atendimento' => 8]); }) !== null);
    $como(1);
    $av = function ($ref, $tipo, $n, $com = null, $cli = null) use ($fo, $id, $fA) { return $fo->avaliar($id, $cli ?: $fA, ['ref_tipo' => $tipo, 'ref_id' => $ref, 'nota_prazo' => $n[0], 'nota_qualidade' => $n[1], 'nota_preco' => $n[2], 'nota_atendimento' => $n[3], 'comentario' => $com]); };
    t('tipo de referencia invalido recusado', erro(function () use ($fo, $id, $fA) { $fo->avaliar($id, $fA, ['ref_tipo' => 'XX', 'ref_id' => 1, 'nota_prazo' => 8, 'nota_qualidade' => 8, 'nota_preco' => 8, 'nota_atendimento' => 8]); }) !== null);
    t('contrato de outro fornecedor nao pode ser avaliado por este', erro(function () use ($av, $cA, $fC) { $av($cA, 'CONTRATO', [8, 8, 8, 8], null, $fC); }) !== null);
    t('notas fora de 0 a 10 recusadas', erro(function () use ($av, $cA) { $av($cA, 'CONTRATO', [11, 8, 8, 8]); }) !== null && erro(function () use ($av, $cA) { $av($cA, 'CONTRATO', [-1, 8, 8, 8]); }) !== null);
    t('nota 3 ou menos exige comentario', strpos((string) erro(function () use ($av, $cA) { $av($cA, 'CONTRATO', [3, 8, 8, 8]); }), 'comentário') !== false);
    $r1 = $av($cA, 'CONTRATO', [8, 9, 7, 10]);
    t('nota ponderada 30/40/15/15: 8,9,7,10 = 8,55 e media inicial igual', abs($r1['nota'] - 8.55) < 0.006 && abs($r1['media'] - 8.55) < 0.006 && $r1['atencao'] === false, $r1['message']);
    t('a mesma referencia nao e avaliada duas vezes (imutavel)', strpos((string) erro(function () use ($av, $cA) { $av($cA, 'CONTRATO', [9, 9, 9, 9]); }), 'já foi avaliado') !== false);
    $r2 = $av($pedId, 'PEDIDO', [6, 6, 6, 6]);
    t('segunda avaliacao (pedido emitido): media 7,28 em 2', abs($r2['media'] - 7.275) < 0.006 && (int) $db->table('sup_fornecedores')->where('fornecedor_cli', $fA)->value('avaliacoes_qtd') === 2);
    $mk = function ($n) use ($db, $id, $fA, $conta, $s1) { $db->statement('SET FOREIGN_KEY_CHECKS=0'); $r = $db->table('sup_pedidos')->insertGetId(['numero' => 'SUPP-AV' . $n, 'emp_id' => $id, 'cotacao_id' => 1, 'cotacao_fornecedor_id' => 1, 'fornecedor_cli' => $fA, 'fornecedor_nome' => 'x', 'sup_solicitacao_id' => $s1, 'situacao' => 'EMITIDO', 'conta_id' => $conta, 'created_at' => now(), 'updated_at' => now()]); $db->statement('SET FOREIGN_KEY_CHECKS=1'); return $r; };
    $pf1 = $mk(1); $pf2 = $mk(2);
    $av($pf1, 'PEDIDO', [2, 2, 2, 2], 'Atrasou 30 dias e entregou material fora da especificacao'); $r4 = $av($pf2, 'PEDIDO', [2, 2, 2, 2], 'Repetiu o atraso e a entrega fora da especificacao');
    t('media abaixo de 6 com 3+ avaliacoes sinaliza atencao (nao bloqueia sozinho)', $r4['atencao'] === true && strpos($r4['message'], 'Atenção') !== false && $db->table('sup_fornecedores')->where('fornecedor_cli', $fA)->value('situacao') === 'QUALIFICADO');
    $mkB = $mk(3); $db->table('sup_pedidos')->where('id', $mkB)->update(['situacao' => 'GERADO']);
    t('pedido que nao foi emitido nao e avaliado', erro(function () use ($av, $mkB) { $av($mkB, 'PEDIDO', [8, 8, 8, 8]); }) !== null);
    $lst = collect($fo->listar($id))->keyBy('fornecedor_cli'); $LA = $lst[$fA];
    t('listagem: 4 avaliacoes, atencao, documentos e avaliaveis (so o que falta avaliar)', count($LA->avaliacoes) === 4 && $LA->atencao === true && count($LA->documentos) >= 5 && $LA->regular === true && count($LA->avaliaveis) === 0);
    t('listagem: reprovado aparece irregular com a pendencia', $lst[$fB]->regular === false && strpos($lst[$fB]->pendencias[0], 'reprovado') !== false);

    echo "\n[consulta e auditoria]\n";
    $dt = $co->detalhe($id);
    t('detalhe traz qualificacoes, tipos de documento e KPI de irregulares', count($dt['fornecedores_qualif']) === 3 && isset($dt['doc_tipos']['FGTS']) && $dt['kpis']['fornecedores_irregulares'] === 1);
    t('download de certidao: documento existente e inexistente', $fo->arquivo($id, (int) $db->table('sup_forn_documentos')->where('fornecedor_cli', $fA)->value('id'))->hash_sha256 !== '' && erro(function () use ($fo, $id) { $fo->arquivo($id, 99999999); }) !== null);
    t('trilha de fornecedores: qualificado, bloqueado, desbloqueado, excecao, avaliado e documentos, com usuario', $db->table('sup_historicos')->where('entidade', 'FORNECEDOR')->count() >= 25 && $db->table('sup_historicos')->where('acao', 'FORNECEDOR: AVALIADO')->whereNotNull('usuario')->exists() && $db->table('sup_historicos')->where('acao', 'FORNECEDOR: DESBLOQUEADO (VOLTA À ANÁLISE)')->whereNotNull('justificativa')->exists());
    @file_put_contents(__DIR__ . '/sup6_det.json', json_encode($dt, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
$db->table('pedido_items')->where('id', '>', $maxPit)->delete(); $db->table('pedido_historico')->where('id', '>', $maxPh)->delete(); $db->table('pedido')->where('id', '>', $maxPed)->delete();
$db->table('solicitacao_compra_items')->where('id', '>', $maxIt)->delete(); $db->table('solicitacao_compras')->where('id', '>', $maxSol)->delete();
foreach ($db->table('solicitacao_compra_sequencias')->get() as $s) { if (!isset($seqAntes[$s->codigo_centro])) { $db->table('solicitacao_compra_sequencias')->where('codigo_centro', $s->codigo_centro)->delete(); } else { $db->table('solicitacao_compra_sequencias')->where('codigo_centro', $s->codigo_centro)->update(['ultima_sequencia' => $seqAntes[$s->codigo_centro]]); } }
$ap = 0; foreach (array_diff($disco->exists('empreendimentos/financeiro') ? $disco->allFiles('empreendimentos/financeiro') : [], $antesR) as $n) { $disco->delete($n); $ap++; }
$db->table('cli')->where('Cod', '>', $maxCod)->where('Razao', 'like', 'Fornecedor Teste%')->delete();
echo "\nresultado: $ok ok, $f falha(s); fluxo restante=" . $db->table('fluxo')->where('N', '>', $maxFluxo)->count() . " arquivos limpos=$ap; sup_fornecedores=" . $db->table('sup_fornecedores')->count() . "\n";
