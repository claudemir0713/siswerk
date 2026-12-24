<?php
// Execucao etapa 7: reprogramacao (linha de base preservada), relatorios, CSV e conferencia de integridade.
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
    $dg = new \App\Services\Execucao\ExeDiarioService(); $sm = new \App\Services\Execucao\ExeSemanaService(); $av = new \App\Services\Execucao\ExeAvancoService(); $rp = new \App\Services\Execucao\ExeReprogramacaoService();
    $rel = new \App\Services\Execucao\ExeRelatorioService(); $aud = new \App\Services\Execucao\ExeAuditoriaService(); $ft = new \App\Services\Execucao\ExeFotoService(); $im = new \App\Services\Execucao\ExeImpedimentoService();
    $disco = Illuminate\Support\Facades\Storage::disk('local'); $antesE = $disco->exists('empreendimentos/financeiro/execucao') ? $disco->allFiles('empreendimentos/financeiro/execucao') : [];
    $perm($u2, ['visualizar', 'elaborar_diario', 'reprogramar', 'aprovar_reprogramacao', 'anexar_fotos', 'gerir_impedimentos']);
    $perm($u3, ['visualizar', 'conferir_diario', 'aprovar_diario', 'aprovar_reprogramacao', 'reprogramar', 'fechar_avanco', 'auditar', 'relatorios', 'planejar_semana', 'comprometer_semana', 'validar_impedimento']);
    $como(1);
    $oid1 = $orc(1); $lid = $lb->gerar($id);
    $A = $db->table('exe_atividades')->where('linha_base_id', $lid)->get()->keyBy('codigo'); $a1 = (int) $A['1.1.1.1']->id; $a2 = (int) $A['1.1.1.2']->id;
    $v = function ($aid) use ($db) { return (int) $db->table('exe_atividades')->where('id', $aid)->value('versao'); };
    $db->table('emp_projeto_versoes')->insert(['emp_id' => $id, 'projeto_id' => $pj, 'versao' => 1, 'status' => 'Aprovada', 'usuario' => 'x', 'created_at' => now()]);
    foreach ([$a1, $a2] as $x) { $at->salvar($id, $x, ['local_tipo' => 'BLOCO', 'estrutura_id' => $estB, 'responsavel_id' => $u3, 'projeto_id' => $pj, 'versao' => $v($x)]); $at->acao($id, $x, 'liberar', ['versao' => $v($x)]); }
    $dv = function ($did) use ($db) { return (int) $db->table('exe_diarios')->where('id', $did)->value('versao'); };
    $diario = function ($data, array $aps) use ($dg, $id, $dv, $como, $u2, $u3) {
        $como($u2); $g = $dg->criar($id, $data); foreach ($aps as $x) { $dg->salvarApontamento($id, $g, $x); }
        $dg->salvar($id, $g, ['clima_manha' => 'SOL', 'clima_tarde' => 'SOL', 'resumo' => 'Serviços do dia', 'versao' => $dv($g)]); $dg->acao($id, $g, 'enviar', ['versao' => $dv($g)]);
        $como($u3); $dg->acao($id, $g, 'conferir', ['versao' => $dv($g)]); $dg->acao($id, $g, 'aprovar', ['versao' => $dv($g)]); return $g;
    };
    $g1 = $diario('2026-10-20', [['atividade_id' => $a1, 'quantidade' => '150', 'horas' => '50']]);
    $como($u3); $f1 = $av->fechar($id, '2026-10');
    $lbRow0 = $db->table('exe_linhas_base')->where('id', $lid)->first(); $base0 = $db->table('exe_atividades')->where('linha_base_id', $lid)->get(['id', 'inicio_base', 'fim_base', 'qtd_prevista', 'valor_previsto'])->all(); $pv1 = $db->table('exe_plano_mensal')->where('linha_base_id', $lid)->where('versao', 1)->orderBy('id')->get(['atividade_id', 'competencia', 'qtd_prevista', 'perc_previsto'])->all();
    $c0 = $av->calcular($id, date('Y-m-d'));

    echo "[reprogramacao]\n";
    $como($u3);
    $itens = [['atividade_id' => $a1, 'inicio' => '2026-10-05', 'fim' => '2026-12-15'], ['atividade_id' => $a2, 'inicio' => '2026-11-02', 'fim' => '2027-01-31']];
    $como(1); $perm($u3, ['visualizar', 'conferir_diario', 'aprovar_diario', 'aprovar_reprogramacao', 'fechar_avanco', 'auditar', 'relatorios', 'planejar_semana', 'comprometer_semana', 'validar_impedimento']); $como($u3);
    t('sem reprogramar nao solicita', erro(function () use ($rp, $id, $itens) { $rp->salvar($id, ['causa' => 'CHUVA', 'motivo' => 'Chuvas acima da média na fundação', 'itens' => $itens]); }) !== null);
    $como($u2);
    t('causa, motivo curto e lista vazia recusados', count(explode(' | ', (string) erro(function () use ($rp, $id) { $rp->salvar($id, ['causa' => 'ZZ', 'motivo' => 'x', 'itens' => []]); }))) >= 3);
    t('datas invalidas, fim anterior ao inicio e sem mudanca recusados', erro(function () use ($rp, $id, $a1) { $rp->salvar($id, ['causa' => 'CHUVA', 'motivo' => 'Chuvas acima da média na fundação', 'itens' => [['atividade_id' => $a1, 'inicio' => '2026-10-05', 'fim' => '2026-09-01']]]); }) !== null && strpos((string) erro(function () use ($rp, $id, $a1) { $rp->salvar($id, ['causa' => 'CHUVA', 'motivo' => 'Chuvas acima da média na fundação', 'itens' => [['atividade_id' => $a1, 'inicio' => '2026-10-05', 'fim' => '2026-11-30']]]); }), 'não teve mudança') !== false);
    t('atividade repetida e de outro empreendimento recusadas', erro(function () use ($rp, $id, $a1) { $rp->salvar($id, ['causa' => 'CHUVA', 'motivo' => 'Chuvas acima da média na fundação', 'itens' => [['atividade_id' => $a1, 'inicio' => '2026-10-06', 'fim' => '2026-12-01'], ['atividade_id' => $a1, 'inicio' => '2026-10-07', 'fim' => '2026-12-02']]]); }) !== null && erro(function () use ($rp, $id) { $rp->salvar($id, ['causa' => 'CHUVA', 'motivo' => 'Chuvas acima da média na fundação', 'itens' => [['atividade_id' => 99999999, 'inicio' => '2026-10-06', 'fim' => '2026-12-01']]]); }) !== null);
    $r1 = $rp->salvar($id, ['causa' => 'CHUVA', 'motivo' => 'Chuvas acima da média na fundação', 'itens' => $itens]); $R1 = $db->table('exe_reprogramacoes')->where('id', $r1)->first();
    t('rascunho V1->plano V2, com 2 atividades e atraso do termino de 42 dias (20/12 -> 31/01)', $R1->situacao === 'RASCUNHO' && (int) $R1->versao === 1 && (int) $R1->itens_qtd === 2 && abs((float) $R1->atraso_termino_dias - 42) < 0.01 && $db->table('exe_reprogramacao_itens')->where('reprogramacao_id', $r1)->count() === 2);
    t('so um rascunho por vez', strpos((string) erro(function () use ($rp, $id, $itens) { $rp->salvar($id, ['causa' => 'CHUVA', 'motivo' => 'Outra reprogramação em paralelo', 'itens' => $itens]); }), 'em elaboração') !== false);
    $rp->salvar($id, ['reprogramacao_id' => $r1, 'v' => 1, 'causa' => 'PROJETO', 'motivo' => 'Chuvas e atraso na liberação do projeto', 'itens' => $itens]);
    t('edicao do rascunho com versao; versao antiga recusada', (int) $db->table('exe_reprogramacoes')->where('id', $r1)->value('v') === 2 && strpos((string) erro(function () use ($rp, $id, $r1, $itens) { $rp->salvar($id, ['reprogramacao_id' => $r1, 'v' => 1, 'causa' => 'PROJETO', 'motivo' => 'Chuvas e atraso na liberação do projeto', 'itens' => $itens]); }), 'outra pessoa') !== false);
    t('quem solicitou nao aprova (segregacao), mesmo com permissao', strpos((string) erro(function () use ($rp, $id, $r1) { $rp->acao($id, $r1, 'aprovar', ['v' => 2]); }), 'segregação') !== false);
    $como($u3);
    t('rejeitar/cancelar exigem justificativa', erro(function () use ($rp, $id, $r1) { $rp->acao($id, $r1, 'rejeitar', ['v' => 2, 'justificativa' => 'x']); }) !== null);
    $rp->acao($id, $r1, 'aprovar', ['v' => 2, 'parecer' => 'Aprovada com o replanejamento da fundação']);
    $lbRow1 = $db->table('exe_linhas_base')->where('id', $lid)->first(); $R1 = $db->table('exe_reprogramacoes')->where('id', $r1)->first();
    t('reprogramacao APROVADA: hash, quem decidiu e plano mensal vigente V2', $R1->situacao === 'APROVADA' && strlen($R1->hash_conteudo) === 64 && (int) $R1->decidida_por_id === $u3 && (int) $lbRow1->plano_versao === 2);
    $base1 = $db->table('exe_atividades')->where('linha_base_id', $lid)->get(['id', 'inicio_base', 'fim_base', 'qtd_prevista', 'valor_previsto'])->all();
    t('LINHA DE BASE ORIGINAL PRESERVADA: datas base, quantidades, valores e hash intactos', json_encode($base0) === json_encode($base1) && $lbRow0->hash_conteudo === $lbRow1->hash_conteudo);
    t('plano mensal V1 intacto (mesmas linhas e valores)', json_encode($pv1) === json_encode($db->table('exe_plano_mensal')->where('linha_base_id', $lid)->where('versao', 1)->orderBy('id')->get(['atividade_id', 'competencia', 'qtd_prevista', 'perc_previsto'])->all()));
    $X1 = $db->table('exe_atividades')->where('id', $a1)->first(); $X2 = $db->table('exe_atividades')->where('id', $a2)->first();
    t('programacao vigente gravada em colunas proprias', $X1->inicio_prog === '2026-10-05' && $X1->fim_prog === '2026-12-15' && $X2->fim_prog === '2027-01-31' && $X1->fim_base === '2026-11-30');
    $v2a1 = $db->table('exe_plano_mensal')->where('atividade_id', $a1)->where('versao', 2)->orderBy('competencia')->get(); $v2a2 = $db->table('exe_plano_mensal')->where('atividade_id', $a2)->where('versao', 2)->orderBy('competencia')->get();
    t('plano V2 de a1: mantem o executado em outubro (50%) e redistribui o saldo ate 15/12, fechando 100%', $v2a1[0]->competencia === '2026-10' && abs((float) $v2a1[0]->perc_previsto - 50) < 0.01 && $v2a1->last()->competencia === '2026-12' && abs($v2a1->sum('perc_previsto') - 100) < 0.01 && abs($v2a1->sum('qtd_prevista') - 300) < 0.01);
    t('plano V2 de a2: saldo todo de 14/11 a 31/01 (nov, dez, jan) fechando 100%', $v2a2->count() === 3 && $v2a2[0]->competencia === '2026-11' && $v2a2[2]->competencia === '2027-01' && abs($v2a2->sum('perc_previsto') - 100) < 0.01);
    $nA = $db->table('exe_atividades')->where('linha_base_id', $lid)->count(); $pv2 = $db->table('exe_plano_mensal')->where('linha_base_id', $lid)->where('versao', 2)->distinct()->count('atividade_id');
    t('plano V2 e completo: atividades nao alteradas foram copiadas', $pv2 === $nA);
    $c1 = $av->calcular($id, date('Y-m-d'));
    t('avanco: planejado original inalterado; reprogramado e termino vigente (31/01), atraso do termino 42 dias', abs($c1['planejado_pct'] - $c0['planejado_pct']) < 0.001 && $c1['termino_base'] === '2026-12-20' && $c1['termino_vigente'] === '2027-01-31' && $c1['atraso_termino_dias'] === 42 && $c1['plano_versao'] === 2 && $c1['reprogramado_pct'] < $c1['planejado_pct']);
    $mm = $av->mensal($id);
    t('curva mensal traz o planejado original e o reprogramado (jan so existe no reprogramado)', count($mm) === 3 && isset($mm[0]['reprogramado_acum']) && abs(end($mm)['planejado_acum'] - 100) < 0.05);
    t('rascunho nao pode ser reaprovado e aprovada nao pode ser cancelada', erro(function () use ($rp, $id, $r1) { $rp->acao($id, $r1, 'aprovar', ['v' => 3]); }) !== null && erro(function () use ($rp, $id, $r1) { $rp->acao($id, $r1, 'cancelar', ['v' => 3, 'justificativa' => 'Tentando cancelar uma aprovada']); }) !== null);
    $como($u2);
    t('mesmas datas vigentes ja nao sao mudanca; fim anterior a hoje com saldo a executar recusado na aprovacao', strpos((string) erro(function () use ($rp, $id, $a1) { $rp->salvar($id, ['causa' => 'CHUVA', 'motivo' => 'Tentando repetir as mesmas datas', 'itens' => [['atividade_id' => $a1, 'inicio' => '2026-10-05', 'fim' => '2026-12-15']]]); }), 'não teve mudança') !== false);
    $r2 = $rp->salvar($id, ['causa' => 'MATERIAL', 'motivo' => 'Falta de material atrasou a conclusão', 'itens' => [['atividade_id' => $a1, 'inicio' => '2026-10-05', 'fim' => '2026-11-01']]]);
    $como($u3); t('aprovar com fim anterior a hoje e saldo a executar e recusado e mantem tudo (rollback)', strpos((string) erro(function () use ($rp, $id, $r2) { $rp->acao($id, $r2, 'aprovar', ['v' => 1]); }), 'anterior a hoje') !== false && (int) $db->table('exe_linhas_base')->where('id', $lid)->value('plano_versao') === 2 && $db->table('exe_reprogramacoes')->where('id', $r2)->value('situacao') === 'RASCUNHO');
    $como(1); $rp->acao($id, $r2, 'cancelar', ['v' => 1, 'justificativa' => 'Datas inviáveis, será refeita com o saldo']);
    $db->table('exe_atividades')->where('id', $a2)->update(['situacao' => 'CONCLUIDA']); $como($u2);
    t('atividade concluida nao e reprogramada', strpos((string) erro(function () use ($rp, $id, $a2) { $rp->salvar($id, ['causa' => 'CHUVA', 'motivo' => 'Tentando reprogramar concluída', 'itens' => [['atividade_id' => $a2, 'inicio' => '2026-11-03', 'fim' => '2027-02-10']]]); }), 'concluída') !== false);
    $db->table('exe_atividades')->where('id', $a2)->update(['situacao' => 'LIBERADA']);

    echo "\n[relatorios]\n";
    $como($u3); $tipos = array_keys(config('execucao.relatorios')); $R = [];
    foreach ($tipos as $tp) { $R[$tp] = $rel->gerar($id, $tp, [], 'TELA'); }
    t('os 14 relatorios geram com colunas, linhas, hash e filtros', count($tipos) === 14 && count(array_filter($R, function ($r) { return isset($r['colunas'], $r['linhas'], $r['titulo'], $r['hash'], $r['filtros']) && strlen($r['hash']) === 64; })) === 14);
    $lbr = collect($R['LINHA_BASE']['linhas'])->firstWhere('codigo', '1.1.1.2');
    t('relatorio da linha de base mostra original x vigente e o desvio do fim (+42 dias)', $lbr && $lbr['fim_orig'] === '2026-12-20' && $lbr['fim_vig'] === '2027-01-31' && $lbr['desvio_dias'] === 42);
    t('reprogramacoes, avanco, atividades e diarios com dados', count($R['REPROGRAMACOES']['linhas']) === 3 && count($R['AVANCO']['linhas']) === 1 && count($R['ATIVIDADES']['linhas']) === 4 && count($R['DIARIOS']['linhas']) === 1 && count($R['APONTAMENTOS']['linhas']) === 1);
    t('mesmo relatorio gera o mesmo hash', $rel->gerar($id, 'ATIVIDADES', [], 'TELA')['hash'] === $R['ATIVIDADES']['hash']);
    $csv = $rel->csv($rel->gerar($id, 'LINHA_BASE', [], 'CSV'));
    t('CSV com BOM UTF-8, separador ; e formula neutralizada', substr($csv, 0, 3) === "\xEF\xBB\xBF" && strpos($csv, '"EAP";"Atividade"') !== false && strpos($rel->csv(['colunas' => [['a', 'A', 'txt']], 'linhas' => [['a' => '=1+1']]]), "\"'=1+1\"") !== false);
    t('geracoes registradas (tela e CSV) com usuario', $db->table('exe_relatorio_execucoes')->where('emp_id', $id)->where('formato', 'CSV')->count() === 1 && $db->table('exe_relatorio_execucoes')->where('emp_id', $id)->whereNotNull('usuario')->count() >= 15);
    t('periodo filtra por data (diarios fora de novembro somem)', count($rel->gerar($id, 'DIARIOS', ['de' => '2026-11-01', 'ate' => '2026-11-30'], 'TELA')['linhas']) === 0);
    t('relatorio invalido, data invalida e periodo invertido recusados', erro(function () use ($rel, $id) { $rel->gerar($id, 'XYZ', [], 'TELA'); }) !== null && erro(function () use ($rel, $id) { $rel->gerar($id, 'DIARIOS', ['de' => '31/12/2026'], 'TELA'); }) !== null && erro(function () use ($rel, $id) { $rel->gerar($id, 'DIARIOS', ['de' => '2026-12-31', 'ate' => '2026-01-01'], 'TELA'); }) !== null);
    $como($u2); t('sem relatorios nao exporta CSV; trilha exige auditar', erro(function () use ($rel, $id) { $rel->gerar($id, 'ATIVIDADES', [], 'CSV'); }) !== null && erro(function () use ($rel, $id) { $rel->gerar($id, 'AUDITORIA', [], 'TELA'); }) !== null && erro(function () use ($aud, $id) { $aud->conferir($id); }) !== null);
    $como($u3);
    $au = $aud->consultar($id, ['entidade' => 'REPROGRAMACAO']); t('consulta da trilha por entidade', count($au['itens']) >= 3 && in_array('REPROGRAMACAO', $au['entidades'], true) && erro(function () use ($aud, $id) { $aud->consultar($id, ['de' => 'ontem']); }) !== null);

    echo "\n[conferencia de integridade]\n";
    $cf = function () use ($aud, $id) { return $aud->conferir($id); }; $acha = function ($c, $area, $trecho) { foreach ($c['problemas'] as $p) { if ($p['area'] === $area && strpos($p['mensagem'], $trecho) !== false) { return true; } } return false; };
    $b0 = $cf();
    t('fixture integra: sem problemas e com verificacoes', count($b0['problemas']) === 0 && $b0['verificacoes'] > 10, json_encode($b0['problemas'], JSON_UNESCAPED_UNICODE));
    t('execucao registrada na trilha', $db->table('exe_historicos')->where('emp_id', $id)->where('acao', 'AUDITORIA: CONFERÊNCIA DE INTEGRIDADE')->count() === 1);
    $db->table('exe_atividades')->where('id', $a1)->update(['qtd_prevista' => 301]); t('linha de base adulterada (quantidade) detectada', $acha($cf(), 'Linha de base', 'hash')); $db->table('exe_atividades')->where('id', $a1)->update(['qtd_prevista' => 300]);
    $db->table('exe_atividades')->where('id', $a1)->update(['inicio_base' => '2026-10-06']); t('data base alterada detectada', $acha($cf(), 'Linha de base', 'hash')); $db->table('exe_atividades')->where('id', $a1)->update(['inicio_base' => '2026-10-05']);
    $pm1 = $db->table('exe_plano_mensal')->where('linha_base_id', $lid)->where('versao', 1)->first(); $db->table('exe_plano_mensal')->where('id', $pm1->id)->update(['perc_previsto' => $pm1->perc_previsto + 7]); t('plano mensal original que nao fecha 100% detectado', $acha($cf(), 'Plano mensal', 'soma')); $db->table('exe_plano_mensal')->where('id', $pm1->id)->update(['perc_previsto' => $pm1->perc_previsto]);
    $db->table('exe_diarios')->where('id', $g1)->update(['resumo' => 'Resumo alterado depois de aprovado']); t('diario aprovado adulterado detectado', $acha($cf(), 'Diário', 'hash')); $db->table('exe_diarios')->where('id', $g1)->update(['resumo' => 'Serviços do dia']);
    $G = $db->table('exe_diarios')->where('id', $g1)->first(); $db->table('exe_diarios')->where('id', $g1)->update(['aprovado_por_id' => $G->elaborado_por_id]); t('segregacao violada no diario detectada', $acha($cf(), 'Segregação', 'elaborou')); $db->table('exe_diarios')->where('id', $g1)->update(['aprovado_por_id' => $G->aprovado_por_id]);
    $db->table('exe_apontamentos')->where('diario_id', $g1)->update(['quantidade' => 151]); t('apontamento alterado depois da aprovacao detectado (hash do diario)', $acha($cf(), 'Diário', 'hash')); $db->table('exe_apontamentos')->where('diario_id', $g1)->update(['quantidade' => 150]);
    $db->table('exe_apontamentos')->where('diario_id', $g1)->update(['excedente_qtd' => 5]); t('excedente sem autorizador detectado', $acha($cf(), 'Excedente', 'sem autorizador')); $db->table('exe_apontamentos')->where('diario_id', $g1)->update(['excedente_qtd' => 0]);
    $db->table('exe_atividades')->where('id', $a1)->update(['situacao' => 'CONCLUIDA']); t('atividade concluida sem o executado detectada', $acha($cf(), 'Atividades', 'Concluída com')); $db->table('exe_atividades')->where('id', $a1)->update(['situacao' => 'LIBERADA']);
    $db->table('emp_projeto_versoes')->where('projeto_id', $pj)->update(['status' => 'Superada']); t('versao de projeto superada em atividade liberada detectada', $acha($cf(), 'Projeto', 'superada')); $db->table('emp_projeto_versoes')->where('projeto_id', $pj)->update(['status' => 'Aprovada']);
    $fx = $db->table('exe_avancos')->where('id', $f1)->first(); $db->table('exe_avancos')->where('id', $f1)->update(['hash_conteudo' => str_repeat('c', 64)]); t('fechamento de avanco adulterado detectado', $acha($cf(), 'Avanço', 'hash')); $db->table('exe_avancos')->where('id', $f1)->update(['hash_conteudo' => $fx->hash_conteudo]);
    $db->table('exe_avanco_itens')->where('avanco_id', $f1)->where('atividade_id', $a1)->update(['qtd_acumulada' => 1]); t('item do fechamento alterado detectado', $acha($cf(), 'Avanço', 'hash')); $db->table('exe_avanco_itens')->where('avanco_id', $f1)->where('atividade_id', $a1)->update(['qtd_acumulada' => 150]);
    $db->table('exe_reprogramacoes')->where('id', $r1)->update(['hash_conteudo' => str_repeat('d', 64)]); t('reprogramacao aprovada adulterada detectada', $acha($cf(), 'Reprogramação', 'hash')); $db->table('exe_reprogramacoes')->where('id', $r1)->update(['hash_conteudo' => $R1->hash_conteudo]);
    $db->table('exe_atividades')->where('id', $a1)->update(['fim_prog' => '2026-12-01']); t('programacao vigente divergente da ultima reprogramacao detectada', $acha($cf(), 'Reprogramação', 'diverge')); $db->table('exe_atividades')->where('id', $a1)->update(['fim_prog' => '2026-12-15']);
    $s1 = $sm->criar($id, '2026-10-19'); $sv = function ($x) use ($db) { return (int) $db->table('exe_semanas')->where('id', $x)->value('versao'); }; $como(1); $sm->salvarItem($id, $s1, ['atividade_id' => $a1, 'd0' => '50', 'versao' => $sv($s1)]); $sm->acao($id, $s1, 'comprometer', ['versao' => $sv($s1)]); $como($u3);
    t('semana comprometida integra', count($cf()['problemas']) === 0);
    $db->table('exe_semana_itens')->where('semana_id', $s1)->update(['qtd_planejada' => 60]); t('semana comprometida adulterada detectada', $acha($cf(), 'Plano semanal', 'hash')); $db->table('exe_semana_itens')->where('semana_id', $s1)->update(['qtd_planejada' => 50]);
    $como($u2); $img = function () { $p = sys_get_temp_dir() . '/' . uniqid('exe_') . '_f.png'; file_put_contents($p, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')); return new Illuminate\Http\UploadedFile($p, 'f.png', 'image/png', null, true); };
    $fo = $ft->enviar($id, $img(), ['legenda' => 'Fundação do bloco A', 'atividade_id' => $a1]); $como($u3); $cam = $db->table('exe_fotos')->where('id', $fo)->value('caminho'); $orig = $disco->get($cam);
    t('foto integra nao gera problema', count($cf()['problemas']) === 0);
    $disco->put($cam, 'adulterado'); t('foto adulterada detectada (SHA-256)', $acha($cf(), 'Fotos', 'SHA-256')); $disco->delete($cam); t('foto ausente detectada', $acha($cf(), 'Fotos', 'não encontrado')); $disco->put($cam, $orig);
    $como($u2); $i1 = $im->criar($id, ['tipo' => 'EQUIPE', 'descricao' => 'Equipe reduzida na fundação do bloco A', 'causa' => 'Ausência']); $db->table('exe_impedimentos')->where('id', $i1)->update(['situacao' => 'ENCERRADO', 'responsavel_id' => $u3, 'encerrado_por_id' => $u3]); $como($u3);
    t('impedimento validado por quem tratou detectado', $acha($cf(), 'Segregação', 'tratou'));
    $db->table('exe_alteracoes')->insert(['emp_id' => $id, 'codigo' => 'ALT-0001', 'titulo' => 'Troca de revestimento', 'descricao' => 'Alteração de teste da auditoria', 'origem' => 'CLIENTE', 'impacto_prazo_dias' => 1, 'impacto_custo' => 100, 'situacao' => 'LIBERADA', 'projeto_versao_base_id' => (int) $db->table('emp_projeto_versoes')->where('emp_id', $id)->value('id'), 'projeto_versao_nova_id' => (int) $db->table('emp_projeto_versoes')->where('emp_id', $id)->value('id'), 'solicitada_por_id' => $u2, 'decidida_por_id' => $u2, 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $c = $cf(); t('alteracao liberada sem nova versao e decidida pelo solicitante detectadas', $acha($c, 'Alterações', 'nova versão') && $acha($c, 'Segregação', 'solicitou'));
    $db->table('exe_historicos')->insert(['emp_id' => $id, 'acao' => 'ATIVIDADE CANCELADA', 'entidade' => 'ATIVIDADE', 'entidade_id' => 1, 'justificativa' => '', 'usuario_id' => 1, 'usuario' => 'x', 'ip' => '127.0.0.1']); t('cancelamento sem justificativa na trilha detectado', $acha($cf(), 'Trilha', 'sem justificativa'));
    @file_put_contents(__DIR__ . '/exe7_det.json', json_encode(app(\App\Services\Execucao\ExeConsultaService::class)->detalhe($id) + ['permissoes' => array_fill_keys(array_keys(config('execucao.acoes')), true), 'conferencia_exemplo' => $cf()], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
$ap = 0; foreach (array_diff($disco->exists('empreendimentos/financeiro/execucao') ? $disco->allFiles('empreendimentos/financeiro/execucao') : [], $antesE) as $n) { $disco->delete($n); $ap++; }
echo "\nresultado: $ok ok, $f falha(s); arquivos limpos=$ap; exe_reprogramacoes=" . $db->table('exe_reprogramacoes')->count() . " exe_relatorio_execucoes=" . $db->table('exe_relatorio_execucoes')->count() . "\n";
