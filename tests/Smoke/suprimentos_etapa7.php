<?php
// Suprimentos etapa 7: relatorios, CSV e conferencia de integridade.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth; use Illuminate\Support\Facades\Storage; use Illuminate\Http\UploadedFile;
use App\Services\Suprimentos\SupPlanoService; use App\Services\Suprimentos\SupConsultaService; use App\Services\Suprimentos\SupPermissao; use App\Services\Suprimentos\SupAlcadaService; use App\Services\Suprimentos\SupContratoService; use App\Services\Suprimentos\SupFinanceiroService;
use App\Services\Terreno\TerrenoException;

config(['suprimentos.administradores' => [1], 'comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $central = DB::connection(config('database.default')); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
function arq($n, $c) { $p = sys_get_temp_dir() . '/' . uniqid('fin_') . '_' . $n; file_put_contents($p, $c); return new UploadedFile($p, $n, 'application/pdf', null, true); }
$pl = new SupPlanoService(); $al = new SupAlcadaService(); $co = new SupConsultaService(); $ct = new SupContratoService(); $fi = new SupFinanceiroService();
$maxCod = (int) $db->table('cli')->max('Cod'); $maxFluxo = (int) $db->table('fluxo')->max('N'); $maxPed = (int) $db->table('pedido')->max('id'); $maxPit = (int) $db->table('pedido_items')->max('id'); $maxRec = (int) $db->table('pedido_recebimentos')->max('id');
$disco = Storage::disk('local'); $antesR = $disco->exists('empreendimentos/financeiro') ? $disco->allFiles('empreendimentos/financeiro') : [];
$central->beginTransaction(); $db->beginTransaction();
$id = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-SUP', 'nome' => 'Empreendimento de teste de Suprimentos', 'ca_cod' => 2903, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);
try {
    $nomes = $central->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')->where('bases.base', 'financeiro')->where('users.id', '<>', 1)->orderBy('users.id')->pluck('users.name', 'users.id')->all();
    $ids = array_keys($nomes); $u2 = (int) $ids[0]; $u3 = (int) ($ids[1] ?? $ids[0]); $hoje = date('Y-m-d'); $conta = (int) $db->table('conta')->value('Cod');
    $fA = (int) $db->table('cli')->where('Forn', -1)->orderBy('Cod')->value('Cod'); if (!$fA) { $fA = $maxCod + 1; $db->table('cli')->insert(['Cod' => $fA, 'Razao' => 'Empreiteira Teste', 'Forn' => -1, 'Cli' => 0]); }
    $menu = $central->table('menu')->where('rota', 'sup.index')->value('id'); foreach (array_unique([$u2, $u3]) as $u) { $central->table('menu_usuario')->insert(['usuarioId' => $u, 'menuId' => $menu, 'created_at' => now(), 'updated_at' => now()]); }
    $perm = function ($u, $acoes) use ($db) { $db->table('sup_permissoes')->where('usuario_id', $u)->delete(); foreach ($acoes as $a) { $db->table('sup_permissoes')->insert(['usuario_id' => $u, 'acao' => $a, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]); } SupPermissao::limpar(); };
    $como = function ($u) { Auth::loginUsingId($u); SupPermissao::limpar(); };
    $oid = (int) $db->table('orc_orcamentos')->insertGetId(['emp_id' => $id, 'versao' => 1, 'pacote_id' => (int) $db->table('prj_pacotes')->insertGetId(['emp_id' => $id, 'versao' => 1, 'data_base' => date('Y-m-d'), 'situacao' => 'LIBERADO', 'created_at' => now(), 'updated_at' => now()]), 'situacao' => 'APROVADO', 'total' => 900000, 'compras_geradas_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $ins = function ($desc, $liq, $val) use ($db, $oid) { $db->table('orc_compras')->insert(['orc_id' => $oid, 'tipo' => 'CONTRATACAO', 'prod_id' => null, 'descricao' => $desc, 'unidade' => 'M2', 'mes' => '2027-02', 'qtd_bruta' => $liq, 'qtd_liquida' => $liq, 'valor_estimado' => $val, 'sem_produto' => 0]); };
    $ins('Alvenaria — empreiteira', 500, 30000); $ins('Reboco interno', 300, 12000);
    $p1 = $pl->gerar($id); $alv = $db->table('sup_plano_itens')->where('plano_id', $p1)->where('descricao', 'like', 'Alvenaria%')->first(); $reb = $db->table('sup_plano_itens')->where('plano_id', $p1)->where('descricao', 'like', 'Reboco%')->first();
    $dados = function ($extra = []) use ($fA, $conta, $alv, $reb) { return $extra + ['tipo' => 'EMPREITADA', 'fornecedor_cli' => $fA, 'objeto' => 'Execução de alvenaria e reboco interno do bloco A', 'retencao_pct' => '5', 'garantia_pct' => '5', 'prazo_inicio' => date('Y-m-d', strtotime('+10 days')), 'prazo_fim' => date('Y-m-d', strtotime('+120 days')), 'conta_id' => $conta,
        'itens' => [['plano_item_id' => $alv->id, 'quantidade' => '500', 'vlr_unit' => '58'], ['plano_item_id' => $reb->id, 'quantidade' => '100', 'vlr_unit' => '40']],
        'parcelas' => [['descricao' => 'Mobilização', 'percentual' => '30', 'vencimento' => date('Y-m-d', strtotime('+15 days'))], ['descricao' => 'Medição intermediária', 'percentual' => '40', 'vencimento' => date('Y-m-d', strtotime('+60 days'))], ['descricao' => 'Entrega final', 'percentual' => '30', 'vencimento' => date('Y-m-d', strtotime('+120 days'))]]]; };
    $ativa = function ($cid) use ($ct, $db, $id, $hoje) { $ct->acao($id, $cid, 'enviar_aprovacao'); $ct->acao($id, $cid, 'aprovar', ['parecer' => 'Aprovado para o teste financeiro']); $ct->acao($id, $cid, 'minuta'); $ct->acao($id, $cid, 'enviar_assinatura'); foreach ($db->table('sup_contrato_assinaturas')->where('contrato_id', $cid)->whereNull('aditivo_id')->get() as $a) { $ct->registrarAssinatura($id, $a->id, arq('s' . $a->id . '.pdf', 's' . $a->id), $hoje); } $ct->acao($id, $cid, 'ativar'); };
    $perm($u2, ['visualizar', 'contratar', 'liberar_pagamento', 'liberar_retencao']); $perm($u3, ['visualizar', 'liberar_pagamento', 'liberar_retencao', 'sincronizar_financeiro']);
    $como($u2); $cA = $ct->criar($id, $dados()); $cB = $ct->criar($id, $dados()); $como(1); $ativa($cA);
    $PA = function () use ($db, $cA) { return $db->table('sup_contrato_parcelas')->where('contrato_id', $cA)->orderBy('ordem')->get(); };
    $rel = new \App\Services\Suprimentos\SupRelatorioService(); $aud = new \App\Services\Suprimentos\SupAuditoriaService();
    $perm($u2, ['visualizar', 'contratar', 'relatorios']); $perm($u3, ['visualizar', 'liberar_pagamento', 'auditar']);
    $como(1); $al->salvar($id, ['tipo_operacao' => 'PAGAMENTO', 'usuario_id' => $u3, 'limite' => '50000']); $como($u3);
    foreach ([1 => 'Servicos iniciados no canteiro, OS assinada', 2 => 'Medicao de 50% do avanco fisico atestada', 3 => 'Termo de recebimento provisorio assinado'] as $o => $cond) { $fi->liberarParcela($id, $cA, $o, ['condicao_cumprida' => $cond]); }
    $como(1); $num = $db->table('sup_contratos')->where('id', $cA)->value('numero');

    echo "[relatorios]\n";
    $tipos = array_keys(config('suprimentos.relatorios')); $R = [];
    foreach ($tipos as $tp) { $R[$tp] = $rel->gerar($id, $tp, [], 'TELA'); }
    t('os 10 relatorios geram com colunas, linhas, titulo, hash e filtros', count($tipos) === 10 && count(array_filter($R, function ($r) { return isset($r['colunas'], $r['linhas'], $r['titulo'], $r['hash'], $r['filtros']) && strlen($r['hash']) === 64; })) === 10);
    $rc = collect($R['CONTRATOS']['linhas'])->firstWhere('numero', $num);
    t('carteira de contratos traz o contrato com valor 33.000', $rc && abs((float) $rc['valor'] - 33000) < 0.01);
    t('financeiro: 3 parcelas liberadas do contrato', collect($R['FINANCEIRO']['linhas'])->where('contrato', $num)->count() >= 3);
    t('plano: 2 itens do plano', count($R['PLANO']['linhas']) === 2);
    t('orcamentario com linhas', count($R['ORCAMENTARIO']['linhas']) >= 1);
    t('mesmo relatorio gera o mesmo hash (deterministico)', $rel->gerar($id, 'CONTRATOS', [], 'TELA')['hash'] === $R['CONTRATOS']['hash']);
    $n0 = (int) $db->table('sup_relatorio_execucoes')->where('emp_id', $id)->count();
    t('cada geracao registrada com usuario e formato', $n0 >= 11 && $db->table('sup_relatorio_execucoes')->where('emp_id', $id)->where('formato', 'TELA')->whereNotNull('usuario')->count() === $n0);
    $csv = $rel->csv($rel->gerar($id, 'CONTRATOS', [], 'CSV'));
    t('CSV com BOM UTF-8, separador ; e cabecalho', substr($csv, 0, 3) === "\xEF\xBB\xBF" && strpos($csv, '"Contrato";"Fornecedor"') !== false && strpos($csv, $num) !== false);
    t('exportacao registrada como CSV', $db->table('sup_relatorio_execucoes')->where('emp_id', $id)->where('formato', 'CSV')->count() === 1);
    t('neutraliza formula no CSV', strpos($rel->csv(['colunas' => [['a', 'A', 'txt']], 'linhas' => [['a' => '=1+1']]]), "\"'=1+1\"") !== false);
    t('relatorio invalido recusado', erro(function () use ($rel, $id) { $rel->gerar($id, 'XYZ', [], 'TELA'); }) !== null);
    t('data de filtro invalida recusada', erro(function () use ($rel, $id) { $rel->gerar($id, 'PEDIDOS', ['de' => '31/12/2027'], 'TELA'); }) !== null);
    t('periodo invertido recusado', erro(function () use ($rel, $id) { $rel->gerar($id, 'PEDIDOS', ['de' => '2027-12-31', 'ate' => '2027-01-01'], 'TELA'); }) !== null);
    $como($u3);
    t('sem a permissao relatorios nao exporta CSV', erro(function () use ($rel, $id) { $rel->gerar($id, 'CONTRATOS', [], 'CSV'); }) !== null);
    t('com visualizar gera na tela', erro(function () use ($rel, $id) { $rel->gerar($id, 'CONTRATOS', [], 'TELA'); }) === null);
    $como($u2);
    t('sem auditar nao consulta a trilha nem confere', erro(function () use ($aud, $id) { $aud->consultar($id, []); }) !== null && erro(function () use ($aud, $id) { $aud->conferir($id); }) !== null);
    t('relatorio de auditoria exige auditar', erro(function () use ($rel, $id) { $rel->gerar($id, 'AUDITORIA', [], 'TELA'); }) !== null);
    $como($u3);
    $au = $rel->gerar($id, 'AUDITORIA', ['acao' => 'PARCELA'], 'TELA');
    t('trilha filtrada por acao', count($au['linhas']) >= 3 && count(array_filter($au['linhas'], function ($l) { return stripos($l['acao'], 'PARCELA') === false; })) === 0);
    $q = $aud->consultar($id, ['entidade' => 'CONTRATO']);
    t('consulta de auditoria por entidade com lista de entidades', count($q['itens']) > 0 && in_array('CONTRATO', $q['entidades'], true));
    t('data invalida na auditoria recusada', erro(function () use ($aud, $id) { $aud->consultar($id, ['de' => 'ontem']); }) !== null);

    echo "\n[conferencia de integridade]\n";
    $cf = function () use ($aud, $id) { return $aud->conferir($id); };
    $base = $cf();
    t('fixture integra: sem problemas e com verificacoes', count($base['problemas']) === 0 && $base['verificacoes'] > 5, json_encode($base['problemas'], JSON_UNESCAPED_UNICODE));
    t('execucao registrada na trilha', $db->table('sup_historicos')->where('emp_id', $id)->where('acao', 'AUDITORIA: CONFERÊNCIA DE INTEGRIDADE')->count() === 1);
    $acha = function ($c, $area, $trecho) { foreach ($c['problemas'] as $p) { if ($p['area'] === $area && strpos($p['mensagem'], $trecho) !== false) { return true; } } return false; };
    $plano = $db->table('sup_planos')->where('emp_id', $id)->first();
    $db->table('sup_planos')->where('id', $plano->id)->update(['hash_conteudo' => str_repeat('a', 64)]); $c1 = $cf();
    t('plano adulterado detectado', $acha($c1, 'Plano de compras', 'hash')); $db->table('sup_planos')->where('id', $plano->id)->update(['hash_conteudo' => $plano->hash_conteudo]);
    $pi = $db->table('sup_plano_itens')->where('plano_id', $plano->id)->first(); $db->table('sup_plano_itens')->where('id', $pi->id)->update(['qtd_orcada' => $pi->qtd_orcada + 5]); $c1 = $cf();
    t('item do plano alterado detectado', $acha($c1, 'Plano de compras', 'hash')); $db->table('sup_plano_itens')->where('id', $pi->id)->update(['qtd_orcada' => $pi->qtd_orcada]);
    $ver = $db->table('sup_contrato_versoes')->where('contrato_id', $cA)->first();
    if ($ver) { $db->table('sup_contrato_versoes')->where('id', $ver->id)->update(['conteudo' => $ver->conteudo . ' alterado']); $c1 = $cf(); t('minuta adulterada detectada', $acha($c1, 'Contratos', 'hash')); $db->table('sup_contrato_versoes')->where('id', $ver->id)->update(['conteudo' => $ver->conteudo]); } else { t('minuta existente', false, 'sem versoes'); }
    $pa = $PA()[0]; $fx = $pa->fluxo_n;
    $db->table('sup_contrato_parcelas')->where('id', $pa->id)->update(['fluxo_n' => null]); $c1 = $cf();
    t('parcela liberada sem titulo detectada', $acha($c1, 'Financeiro', 'sem título')); $db->table('sup_contrato_parcelas')->where('id', $pa->id)->update(['fluxo_n' => $fx]);
    $vOrig = $db->table('fluxo')->where('N', $fx)->value('Valor'); $db->table('fluxo')->where('N', $fx)->update(['Valor' => -1]); $c1 = $cf();
    t('titulo com valor diferente do liquido detectado', $acha($c1, 'Financeiro', 'difere do líquido')); $db->table('fluxo')->where('N', $fx)->update(['Valor' => $vOrig]);
    $db->table('sup_contrato_parcelas')->where('id', $pa->id)->update(['valor' => 1]); $c1 = $cf();
    t('parcelas que nao fecham o contrato detectadas', $acha($c1, 'Contratos', 'não fecham')); $db->table('sup_contrato_parcelas')->where('id', $pa->id)->update(['valor' => $pa->valor]);
    $rt = $db->table('sup_retencoes')->where('contrato_id', $cA)->where('tipo', 'RETENCAO')->first(); $db->table('sup_retencoes')->where('id', $rt->id)->update(['valor' => $rt->valor + 50]); $c1 = $cf();
    t('livro de retencao divergente detectado', $acha($c1, 'Retenção', 'difere')); $db->table('sup_retencoes')->where('id', $rt->id)->update(['valor' => $rt->valor]);
    $db->table('sup_contratos')->where('id', $cA)->update(['decidido_por_id' => $db->table('sup_contratos')->where('id', $cA)->value('criado_por_id'), 'estouro_valor' => 100, 'estouro_aprovado' => 0]); $c1 = $cf();
    t('estouro sem aprovacao detectado', $acha($c1, 'Orçamento', 'estouro'));
    t('segregacao violada detectada (nao admin)', $acha($c1, 'Segregação', 'preparou'));
    $db->table('sup_historicos')->insert(['emp_id' => $id, 'acao' => 'PEDIDO: ESTOURO APROVADO', 'entidade' => 'PEDIDO', 'entidade_id' => 1, 'justificativa' => '', 'usuario_id' => 1, 'usuario' => 'x', 'ip' => '127.0.0.1']); $c1 = $cf();
    t('decisao sem justificativa detectada na trilha', $acha($c1, 'Trilha', 'sem justificativa'));
    $as = $db->table('sup_contrato_assinaturas')->where('contrato_id', $cA)->whereNotNull('caminho')->first();
    if ($as) { $cam = $as->caminho; $orig = $disco->get($cam); $disco->put($cam, 'adulterado'); $c1 = $cf(); t('arquivo assinado adulterado detectado (SHA-256)', $acha($c1, 'Contratos', 'SHA-256')); $disco->delete($cam); $c1 = $cf(); t('arquivo assinado ausente detectado', $acha($c1, 'Contratos', 'não encontrado')); $disco->put($cam, $orig); } else { t('assinatura com arquivo existente', false, 'sem arquivo'); }
$db->statement('SET FOREIGN_KEY_CHECKS=0');     $db->table('sup_pedidos')->insert(['numero' => 'SUPP-AUD', 'emp_id' => $id, 'cotacao_id' => 1, 'cotacao_fornecedor_id' => 1, 'fornecedor_cli' => $fA, 'fornecedor_nome' => 'Fornecedor X', 'sup_solicitacao_id' => 1, 'situacao' => 'EMITIDO', 'conta_id' => $conta, 'pedido_id' => 99999999, 'nr_pedido' => 'X', 'total' => 100, 'created_at' => now(), 'updated_at' => now()]); $c1 = $cf(); $db->statement('SET FOREIGN_KEY_CHECKS=1');
    t('pedido emitido sem registro no cadastro de compras detectado', $acha($c1, 'Pedidos', 'sem registro'));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
$lf = $db->table('fluxo')->where('N', '>', $maxFluxo)->count();
$ap = 0; foreach (array_diff($disco->exists('empreendimentos/financeiro') ? $disco->allFiles('empreendimentos/financeiro') : [], $antesR) as $n) { $disco->delete($n); $ap++; }
$db->table('cli')->where('Cod', '>', $maxCod)->where('Razao', 'like', 'Empreiteira Teste%')->delete();
echo "\nresultado: $ok ok, $f falha(s); fluxo restante=$lf arquivos limpos=$ap; execucoes=" . $db->table('sup_relatorio_execucoes')->count() . "\n";
