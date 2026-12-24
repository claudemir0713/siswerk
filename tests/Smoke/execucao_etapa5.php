<?php
// Execucao etapa 5: avanco fisico, PPC, produtividade e fechamento por competencia.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Execucao\ExeLinhaBaseService; use App\Services\Execucao\ExeAtividadeService; use App\Services\Execucao\ExeConsultaService; use App\Services\Execucao\ExePermissao;
use App\Services\Terreno\TerrenoException;

config(['execucao.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $central = DB::connection(config('database.default')); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
$lb = new ExeLinhaBaseService(); $at = new ExeAtividadeService(); $co = new ExeConsultaService();
$central->beginTransaction(); $db->beginTransaction();
$id = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-EXE', 'nome' => 'Empreendimento de teste de Execucao', 'ca_cod' => 2903, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);
$id2 = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-EXE2', 'nome' => 'Outro empreendimento', 'ca_cod' => 99990001, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);
try {
    $nomes = $central->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')->where('bases.base', 'financeiro')->where('users.id', '<>', 1)->orderBy('users.id')->pluck('users.name', 'users.id')->all();
    $ids = array_keys($nomes); $u2 = (int) $ids[0]; $u3 = (int) ($ids[1] ?? $ids[0]);
    $menu = $central->table('menu')->where('rota', 'exe.index')->value('id'); foreach (array_unique([$u2, $u3]) as $u) { $central->table('menu_usuario')->insert(['usuarioId' => $u, 'menuId' => $menu, 'created_at' => now(), 'updated_at' => now()]); }
    $perm = function ($u, $acoes) use ($db) { $db->table('exe_permissoes')->where('usuario_id', $u)->delete(); foreach ($acoes as $a) { $db->table('exe_permissoes')->insert(['usuario_id' => $u, 'acao' => $a, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]); } ExePermissao::limpar(); };
    $como = function ($u) { Auth::loginUsingId($u); ExePermissao::limpar(); };
    $estB = (int) $db->table('emp_estrutura')->insertGetId(['emp_id' => $id, 'tipo' => 'BLOCO', 'nome' => 'Bloco A', 'ordem' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $unA = (int) $db->table('emp_unidades')->insertGetId(['emp_id' => $id, 'estrutura_id' => $estB, 'numero' => '101', 'situacao' => 'DISPONIVEL', 'created_at' => now(), 'updated_at' => now()]);
    $pj = (int) $db->table('emp_projetos')->insertGetId(['emp_id' => $id, 'disciplina' => 'Estrutural', 'situacao' => 'Aprovado', 'created_at' => now(), 'updated_at' => now()]);
    $pj2 = (int) $db->table('emp_projetos')->insertGetId(['emp_id' => $id, 'disciplina' => 'Hidrossanitario', 'situacao' => 'Em análise', 'created_at' => now(), 'updated_at' => now()]);
    $pjOutro = (int) $db->table('emp_projetos')->insertGetId(['emp_id' => $id2, 'disciplina' => 'Estrutural', 'situacao' => 'Aprovado', 'created_at' => now(), 'updated_at' => now()]);
    $pac = (int) $db->table('prj_pacotes')->insertGetId(['emp_id' => $id, 'versao' => 1, 'data_base' => date('Y-m-d'), 'situacao' => 'LIBERADO', 'created_at' => now(), 'updated_at' => now()]);
    $orc = function ($versao, $situacao = 'APROVADO', $fimEsc = '2026-11-30') use ($db, $id, $pac, $estB) {
        $oid = (int) $db->table('orc_orcamentos')->insertGetId(['emp_id' => $id, 'versao' => $versao, 'pacote_id' => $pac, 'situacao' => $situacao, 'total' => 110000, 'linha_base' => json_encode(['versao' => $versao]), 'created_at' => now(), 'updated_at' => now()]);
        $e = function ($pai, $tipo, $cod, $nome, $extra = []) use ($db, $oid) { return (int) $db->table('orc_eap')->insertGetId(['orc_id' => $oid, 'pai_id' => $pai, 'tipo' => $tipo, 'codigo' => $cod, 'nome' => $nome, 'ordem' => 1, 'created_at' => now(), 'updated_at' => now()] + $extra); };
        $r = $e(null, 'EMPREENDIMENTO', '1', 'Empreendimento'); $b = $e($r, 'BLOCO', '1.1', 'Bloco A', ['estrutura_id' => $estB]); $fu = $e($b, 'ETAPA', '1.1.1', 'Fundação'); $s1 = $e($fu, 'SERVICO', '1.1.1.1', 'Escavação', ['und' => 'M3']); $s2 = $e($fu, 'SERVICO', '1.1.1.2', 'Concretagem', ['und' => 'M3']); $sx = $e($fu, 'SERVICO', '1.1.1.3', 'Sem cronograma', ['und' => 'M3']);
        $it = function ($eap, $q, $tot) use ($db, $oid) { $db->table('orc_itens')->insert(['orc_id' => $oid, 'eap_id' => $eap, 'quantidade' => $q, 'total' => $tot, 'created_at' => now(), 'updated_at' => now()]); };
        $it($s1, 300, 30000); $it($s2, 200, 80000);
        $c = function ($eap, $i, $f) use ($db, $oid) { $db->table('orc_cron_fisico')->insert(['orc_id' => $oid, 'eap_id' => $eap, 'inicio' => $i, 'fim' => $f, 'created_at' => now(), 'updated_at' => now()]); };
        $c($b, '2026-10-05', '2026-12-20'); $c($fu, '2026-10-05', '2026-12-20'); $c($s1, '2026-10-05', $fimEsc); $c($s2, '2026-11-02', '2026-12-20');
        return $oid;
    };
    $dg = new \App\Services\Execucao\ExeDiarioService(); $sm = new \App\Services\Execucao\ExeSemanaService(); $av = new \App\Services\Execucao\ExeAvancoService(); $rc = new \App\Services\Execucao\ExeRecursoService();
    $perm($u2, ['visualizar', 'elaborar_diario']); $perm($u3, ['visualizar', 'conferir_diario', 'aprovar_diario', 'fechar_avanco', 'planejar']);
    $como(1);
    $oid1 = $orc(1); $lid = $lb->gerar($id);
    $A = $db->table('exe_atividades')->where('linha_base_id', $lid)->get()->keyBy('codigo'); $a1 = (int) $A['1.1.1.1']->id; $a2 = (int) $A['1.1.1.2']->id;
    $v = function ($aid) use ($db) { return (int) $db->table('exe_atividades')->where('id', $aid)->value('versao'); };
    $db->table('emp_projeto_versoes')->insert(['emp_id' => $id, 'projeto_id' => $pj, 'versao' => 1, 'status' => 'Aprovada', 'usuario' => 'x', 'created_at' => now()]);
    foreach ([$a1, $a2] as $x) { $at->salvar($id, $x, ['local_tipo' => 'BLOCO', 'estrutura_id' => $estB, 'responsavel_id' => $u3, 'projeto_id' => $pj, 'versao' => $v($x)]); $at->acao($id, $x, 'liberar', ['versao' => $v($x)]); }
    $dv = function ($did) use ($db) { return (int) $db->table('exe_diarios')->where('id', $did)->value('versao'); };
    // cria, envia, confere e (opcionalmente) aprova um diario
    $diario = function ($data, array $aps, $aprovar = true, array $oc = []) use ($dg, $id, $dv, $como, $u2, $u3) {
        $como($u2); $g = $dg->criar($id, $data);
        foreach ($aps as $x) { $dg->salvarApontamento($id, $g, $x); }
        foreach ($oc as $o) { $dg->ocorrencia($id, $g, $o); }
        $dg->salvar($id, $g, ['clima_manha' => 'SOL', 'clima_tarde' => 'SOL', 'resumo' => 'Serviços do dia', 'versao' => $dv($g)]); $dg->acao($id, $g, 'enviar', ['versao' => $dv($g)]);
        $como($u3); if ($aprovar) { $dg->acao($id, $g, 'conferir', ['versao' => $dv($g)]); $dg->acao($id, $g, 'aprovar', ['versao' => $dv($g)]); }
        return $g;
    };

    echo "[avanco fisico: planejado x realizado]\n";
    $como($u3); $c0 = $av->calcular($id, '2026-11-14');
    t('sem apontamentos: realizado 0% e planejado pelo cronograma (a1 71,93%)', $c0['realizado_pct'] === 0.0 && $c0['planejado_pct'] > 0 && abs(collect($c0['atividades'])->firstWhere('codigo', '1.1.1.1')['perc_planejado'] - 71.93) < 0.01);
    $diario('2026-10-20', [['atividade_id' => $a1, 'quantidade' => '150', 'horas' => '50']]);
    $c1 = $av->calcular($id, '2026-10-31');
    t('apos 1 diario aprovado: a1 em 50% e avanco ponderado 13,64% (15.000 de 110.000)', abs(collect($c1['atividades'])->firstWhere('codigo', '1.1.1.1')['perc_realizado'] - 50) < 0.01 && abs($c1['realizado_pct'] - 13.64) < 0.01);
    t('corte anterior ao apontamento nao o considera', $av->calcular($id, '2026-10-19')['realizado_pct'] === 0.0);
    $dRasc = $diario('2026-11-12', [['atividade_id' => $a2, 'quantidade' => '10', 'horas' => '5']], false);
    t('diario apenas enviado nao entra no avanco', abs($av->calcular($id, '2026-11-14')['realizado_pct'] - 13.64) < 0.01);
    $g2 = $diario('2026-11-10', [['atividade_id' => $a1, 'quantidade' => '100', 'horas' => '25'], ['atividade_id' => $a2, 'quantidade' => '100', 'horas' => '40']], true, [['tipo' => 'FORNECEDOR', 'descricao' => 'Atraso de 2h no concreto', 'horas_improdutivas' => '8']]);
    $c2 = $av->calcular($id, '2026-11-14');
    t('avanco ponderado 59,09% = (a1 83,33% x 30.000 + a2 50% x 80.000) / 110.000', abs($c2['realizado_pct'] - 59.09) < 0.01 && abs($c2['valor_executado'] - 65000) < 0.01);
    t('hoje: adiantado em relacao ao cronograma (sem atraso)', $c2['desvio_pp'] > 0 && $c2['atraso_dias'] == 0 && abs($c2['desvio_pp'] - ($c2['realizado_pct'] - $c2['planejado_pct'])) < 0.011);
    $c3 = $av->calcular($id, '2026-12-10');
    t('em 10/12 com o mesmo realizado: atrasado, com desvio negativo e atraso estimado em dias', $c3['desvio_pp'] < 0 && $c3['atraso_dias'] > 0 && $c3['realizado_pct'] === $c2['realizado_pct']);
    t('macroetapa unica (Bloco A) com planejado, realizado e desvio', count($c2['macroetapas']) === 1 && $c2['macroetapas'][0]['codigo'] === '1.1' && abs($c2['macroetapas'][0]['realizado'] - 59.09) < 0.01 && abs($c2['macroetapas'][0]['desvio'] - ($c2['macroetapas'][0]['realizado'] - $c2['macroetapas'][0]['planejado'])) < 0.011);
    t('data de corte invalida recusada', erro(function () use ($av, $id) { $av->calcular($id, '14/11/2026'); }) !== null);
    $mm = $av->mensal($id);
    t('curva mensal out a dez: realizado acumulado ate o mes corrente e vazio no futuro', count($mm) === 3 && $mm[0]['competencia'] === '2026-10' && $mm[0]['realizado_acum'] > 0 && $mm[1]['realizado_acum'] > $mm[0]['realizado_acum'] && $mm[2]['realizado_acum'] === null && abs($mm[2]['planejado_acum'] - 100) < 0.05);

    echo "\n[fechamento do avanco]\n";
    $como($u2); t('sem fechar_avanco nao fecha', erro(function () use ($av, $id) { $av->fechar($id, '2026-10'); }) !== null); $como($u3);
    t('competencia invalida, futura recusadas', erro(function () use ($av, $id) { $av->fechar($id, '10/2026'); }) !== null && strpos((string) erro(function () use ($av, $id) { $av->fechar($id, '2027-01'); }), 'futura') !== false);
    $f1 = $av->fechar($id, '2026-10'); $F1 = $db->table('exe_avancos')->where('id', $f1)->first();
    t('outubro fechado: V1, corte 31/10, realizado 13,64%, hash e quem fechou', $F1->versao == 1 && $F1->data_corte === '2026-10-31' && abs((float) $F1->realizado_pct - 13.64) < 0.01 && strlen($F1->hash_conteudo) === 64 && (int) $F1->fechado_por_id === $u3);
    t('fotografia por atividade gravada (4 atividades) com % e valores', $db->table('exe_avanco_itens')->where('avanco_id', $f1)->count() === 4 && abs((float) $db->table('exe_avanco_itens')->where('avanco_id', $f1)->where('codigo', '1.1.1.1')->value('perc_realizado') - 50) < 0.01);
    t('refazer sem justificativa recusado', strpos((string) erro(function () use ($av, $id) { $av->fechar($id, '2026-10'); }), 'justificativa') !== false);
    t('novembro nao fecha com diario ainda nao aprovado (12/11 enviado)', strpos((string) erro(function () use ($av, $id) { $av->fechar($id, '2026-11'); }), '12/11/2026') !== false);
    $como($u3); $dg->acao($id, $dRasc, 'conferir', ['versao' => $dv($dRasc)]); $dg->acao($id, $dRasc, 'aprovar', ['versao' => $dv($dRasc)]);
    $f2 = $av->fechar($id, '2026-11'); $F2 = $db->table('exe_avancos')->where('id', $f2)->first();
    t('novembro fechado com corte em hoje e realizado maior que outubro', $F2->data_corte === date('Y-m-d') && (float) $F2->realizado_pct > (float) $F1->realizado_pct);
    t('refazer outubro com competencia posterior fechada recusado', strpos((string) erro(function () use ($av, $id) { $av->fechar($id, '2026-10', 'Correção de apontamento aprovado por engano'); }), 'posterior') !== false);
    $db->table('exe_avancos')->where('id', $f2)->update(['situacao' => 'SUPERADO']);
    $f3 = $av->fechar($id, '2026-10', 'Reprocessamento depois de ajuste no cadastro');
    t('refeito: nova versao V2, anterior SUPERADA e preservada com os mesmos numeros', $db->table('exe_avancos')->where('id', $f3)->value('versao') == 2 && $db->table('exe_avancos')->where('id', $f1)->value('situacao') === 'SUPERADO' && abs((float) $db->table('exe_avancos')->where('id', $f1)->value('realizado_pct') - 13.64) < 0.01 && $db->table('exe_avanco_itens')->where('avanco_id', $f1)->count() === 4);
    t('trilha do fechamento', $db->table('exe_historicos')->where('emp_id', $id)->whereIn('acao', ['AVANÇO FECHADO', 'AVANÇO REFEITO'])->whereNotNull('usuario')->count() === 3);

    echo "\n[PPC semanal]\n";
    $como(1); $sa = $sm->criar($id, '2026-11-09'); $sb = $sm->criar($id, '2026-11-02');
    $sv = function ($sid) use ($db) { return (int) $db->table('exe_semanas')->where('id', $sid)->value('versao'); };
    $sm->salvarItem($id, $sa, ['atividade_id' => $a1, 'd0' => '150', 'versao' => $sv($sa)]); $sm->salvarItem($id, $sa, ['atividade_id' => $a2, 'd1' => '100', 'versao' => $sv($sa)]); $sm->acao($id, $sa, 'comprometer', ['versao' => $sv($sa)]);
    $sm->salvarItem($id, $sb, ['atividade_id' => $a2, 'd0' => '50', 'versao' => $sv($sb)]); $sm->acao($id, $sb, 'comprometer', ['versao' => $sv($sb)]);
    $como($u3); $pp = collect($av->ppc($id));
    $pa = $pp->firstWhere('semana_id', $sa); $pb = $pp->firstWhere('semana_id', $sb);
    t('semana 09/11: 2 compromissos, 1 cumprido (a2 100/100; a1 100/150) = PPC 50% e 80% em quantidade', $pa['atividades'] === 2 && $pa['cumpridas'] === 1 && abs($pa['ppc'] - 50) < 0.01 && abs($pa['ppc_qtd'] - 80) < 0.1 && $pa['nao_cumpridas'] === [$a1] && $pa['em_andamento'] === true);
    t('causa da nao conclusao vem das ocorrencias aprovadas do periodo (fornecedor, 8h)', count($pa['causas']) === 1 && $pa['causas'][0]['tipo'] === 'FORNECEDOR' && abs($pa['causas'][0]['horas'] - 8) < 0.01);
    t('semana 02/11: nada executado = PPC 0%, encerrada no tempo', abs($pb['ppc']) < 0.01 && $pb['cumpridas'] === 0 && $pb['em_andamento'] === false);
    t('semana rascunho nao entra no PPC', (function () use ($sm, $id, $db, $av, $como) { $como(1); $sm->criar($id, '2026-11-16'); return !collect($av->ppc($id))->contains('inicio', '2026-11-16'); })());

    echo "\n[produtividade]\n";
    $como($u2); t('sem planejar nao define meta', erro(function () use ($av, $id, $a1) { $av->definirMeta($id, $a1, '4'); }) !== null); $como($u3);
    t('meta zero ou negativa recusada', erro(function () use ($av, $id, $a1) { $av->definirMeta($id, $a1, '0'); }) !== null && erro(function () use ($av, $id, $a1) { $av->definirMeta($id, $a1, '-2'); }) !== null);
    $av->definirMeta($id, $a1, '4,0');
    $pr = collect($av->produtividade($id)); $x1 = $pr->firstWhere('codigo', '1.1.1.1'); $x2 = $pr->firstWhere('codigo', '1.1.1.2');
    t('produtividade a1: 250 m3 em 75 hh = 3,3333; meta 4; variacao -16,7%; hh previsto 62,5; desvio +12,5', abs($x1['realizado'] - 3.3333) < 0.001 && abs($x1['meta'] - 4) < 0.0001 && abs($x1['variacao_pct'] + 16.7) < 0.1 && abs($x1['hh_previsto'] - 62.5) < 0.01 && abs($x1['desvio_hh'] - 12.5) < 0.01);
    t('atividade sem meta: realizado calculado e sem variacao', $x2 && $x2['meta'] === null && $x2['variacao_pct'] === null && $x2['realizado'] > 0);
    $av->definirMeta($id, $a1, '');
    t('meta removida com vazio', collect($av->produtividade($id))->firstWhere('codigo', '1.1.1.1')['meta'] === null);

    echo "\n[consulta]\n";
    $av->definirMeta($id, $a1, '4'); $como(1); $d = $co->detalhe($id);
    t('detalhe traz avanco, curva mensal, PPC, produtividade e fechamentos', $d['avanco']['realizado_pct'] > 0 && count($d['avanco_mensal']) === 3 && count($d['ppc']) === 2 && count($d['produtividade']) === 2 && count($d['fechamentos']) === 3);
    t('KPI do ultimo PPC encerrado (semana 02/11 = 0%)', $d['kpis']['ppc_ultimo'] === 0.0);
    @file_put_contents(__DIR__ . '/exe5_det.json', json_encode($d + ['permissoes' => array_fill_keys(array_keys(config('execucao.acoes')), true)], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
echo "\nresultado: $ok ok, $f falha(s); exe_avancos=" . $db->table('exe_avancos')->count() . " exe_diarios=" . $db->table('exe_diarios')->count() . "\n";
