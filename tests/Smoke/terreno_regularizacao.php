<?php
// Aquisicao de Terreno, modalidade "Terreno ja adquirido": vinculo ao centro de custo (Lugano, ca 2014), regularizacao e conclusao, sem tocar o fluxo.
// SO roda em COPIA ISOLADA (nome com "smoke"), com a migration 2026_12_31_100000 ja aplicada na copia:
// DB_DATABASE_FINANCEIRO=werk_smoke_terreno_YYYYMMDD php tests/Smoke/terreno_regularizacao.php
// Tudo grava so em terreno_* (e emp_* no ultimo passo); fluxo, cli, ca, reservas e rec_* (MyISAM, sem rollback) precisam ficar identicos.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Terreno\TerrenoException; use App\Services\Terreno\TerrenoRegularizacaoService; use App\Services\Terreno\TerrenoService; use App\Services\Terreno\TerrenoFechamentoService;
use App\Services\Empreendimento\EmpreendimentoService;

config(['terreno.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
if (stripos($db->getDatabaseName(), 'smoke') === false) { fwrite(STDERR, "RECUSADO: a base '" . $db->getDatabaseName() . "' nao e uma copia de smoke (o nome precisa conter 'smoke').\n"); exit(2); }
if (!$db->getSchemaBuilder()->hasColumn('terreno_oportunidades', 'modalidade')) { fwrite(STDERR, "RECUSADO: a migration 2026_12_31_100000 nao foi aplicada nesta copia.\n"); exit(2); }
echo 'base: ' . $db->getDatabaseName() . "\n";
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }

// retrato de TODAS as tabelas MyISAM (legado, sem rollback): conteudo, checksum e auto_increment
$myisam = collect($db->select("select table_name t from information_schema.tables where table_schema = database() and engine = 'MyISAM' and table_type = 'BASE TABLE' order by 1"))->pluck('t')->all();
$retrato = function () use ($db, $myisam) { $r = []; foreach ($myisam as $t) { $r[$t] = ['n' => (int) $db->table($t)->count(), 'ck' => (string) $db->selectOne('checksum table `' . $t . '`')->Checksum]; } return $r; };
$autoInc = function () use ($db) { $db->statement('SET SESSION information_schema_stats_expiry = 0'); return collect($db->select("select table_name t, auto_increment a from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE'"))->pluck('a', 't')->all(); };
$ret0 = $retrato(); $ai0 = $autoInc();
$ter = ['terreno_oportunidades', 'terreno_proprietarios', 'terreno_documentos', 'terreno_ativos', 'terreno_historicos', 'terreno_pagamentos', 'terreno_contratos', 'terreno_aprovacoes', 'terreno_propostas'];
$cont = function ($ts) use ($db) { $r = []; foreach ($ts as $t) { $r[$t] = (int) $db->table($t)->count(); } return $r; };
$ter0 = $cont($ter); $emp0 = $cont(['emp_empreendimentos']);
$reg = new TerrenoRegularizacaoService(); $ts = new TerrenoService();
$CA = 2014;
$db->beginTransaction();   // terreno_* e emp_* sao InnoDB: tudo o que o smoke grava e desfeito no fim; o legado MyISAM so e lido

echo "\n[o centro de custo e o legado (somente leitura)]\n";
$ca = $db->table('ca')->where('Cod', $CA)->first();
t('o centro de custo ' . $CA . ' existe e e de obra (tipo D)', $ca && $ca->tipo_ca === 'D', $ca->Ca ?? '');
$centros = collect($reg->centros())->keyBy('id');
t('centros(): o ' . $CA . ' aparece livre (sem terreno nem empreendimento)', isset($centros[$CA]) && $centros[$CA]['em_uso'] === null);
$contas = config('terreno.regularizacao.contas_aquisicao');
$esperado = $db->selectOne('select count(*) n, coalesce(sum(abs(Valor)),0) v from fluxo where CodCa = ? and Desp in (' . implode(',', array_map('intval', $contas)) . ')', [$CA]);
$leg = $reg->legado($CA);
t('legado(): mesma quantidade e mesmo total de uma consulta independente', count($leg['lancamentos']) === (int) $esperado->n && abs($leg['totais']['total'] - (float) $esperado->v) < 0.01, count($leg['lancamentos']) . ' lancamentos, R$ ' . number_format($leg['totais']['total'], 2, ',', '.'));
t('legado(): pago + aberto = total', abs($leg['totais']['pago'] + $leg['totais']['aberto'] - $leg['totais']['total']) < 0.01, 'pago ' . $leg['totais']['pago'] . ' / aberto ' . $leg['totais']['aberto']);
t('legado(): datas zeradas do fluxo viram vazio, nunca 0000-00-00', collect($leg['lancamentos'])->every(function ($l) { return $l['pagamento'] === null || strpos($l['pagamento'], '0000') !== 0; }));
t('legado(): sugere o(s) fornecedor(es) com cadastro em cli', count($leg['fornecedores']) >= 1, json_encode(array_map(function ($x) { return $x['cod']; }, $leg['fornecedores'])));
t('legado(): a leitura nao alterou o fluxo', $retrato() === $ret0);

echo "\n[vinculo]\n";
$id = 0;
try {
    $v = $reg->vincular(['ca_cod' => $CA]); $id = (int) $v['id'];
    $o = $db->table('terreno_oportunidades')->where('id', $id)->first();
    t('vincular(): oportunidade EXISTENTE, etapa Regularizacao, ativa, com o ca_cod', $o->modalidade === 'EXISTENTE' && $o->etapa === 'REGULARIZACAO' && $o->status === 'ATIVA' && (int) $o->ca_cod === $CA, $o->codigo);
    t('vincular(): nome, municipio e UF vieram do centro de custo', $o->nome === $ca->Ca && (string) $o->municipio === (string) $ca->cidade, $o->nome . ' / ' . $o->municipio . '/' . $o->uf);
    $docs = $db->table('terreno_documentos')->where('oportunidade_id', $id)->get();
    t('vincular(): dossie com os documentos padrao e so 3 bloqueadores', $docs->count() === count(config('terreno.documentos_padrao')) && $docs->where('bloqueador', 1)->count() === 3, $docs->count() . ' documentos');
    $h = $db->table('terreno_historicos')->where('oportunidade_id', $id)->get();
    t('vincular(): historico com usuario e IP', $h->count() === 1 && $h[0]->acao === 'VÍNCULO COM CENTRO DE CUSTO' && (int) $h[0]->usuario_id === 1, $h[0]->usuario ?? '');
    t('vincular(): nenhum lancamento, pagamento, contrato ou aprovacao', $db->table('terreno_pagamentos')->where('oportunidade_id', $id)->count() === 0 && $db->table('terreno_contratos')->where('oportunidade_id', $id)->count() === 0 && $db->table('terreno_aprovacoes')->where('oportunidade_id', $id)->count() === 0);
    t('vincular(): o fluxo e o legado ficaram identicos', $retrato() === $ret0);
    $e = erro(function () use ($reg, $CA) { $reg->vincular(['ca_cod' => $CA]); });
    t('vincular de novo o mesmo centro: bloqueado', $e !== null && strpos($e, 'já está vinculado') !== false, $e ?? '');
    t('...e nada foi duplicado', $db->table('terreno_oportunidades')->where('ca_cod', $CA)->count() === 1 && $db->table('terreno_documentos')->where('oportunidade_id', $id)->count() === $docs->count());
    $e = erro(function () use ($reg) { $reg->vincular(['ca_cod' => 0]); });
    t('centro 0: bloqueado pela CentroCustoGuarda', $e !== null && strpos($e, 'centro de custo') !== false, $e ?? '');
    $e = erro(function () use ($reg) { $reg->vincular(['ca_cod' => 987654]); });
    t('centro inexistente: bloqueado', $e !== null, $e ?? '');
    $centros = collect($reg->centros())->keyBy('id');
    t('centros(): o ' . $CA . ' passa a aparecer em uso', ($centros[$CA]['em_uso'] ?? null) !== null, $centros[$CA]['em_uso'] ?? '');

    echo "\n[regularizacao: cadastro, valores, proprietario, documentos]\n";
    $p0 = $reg->pendencias($db->table('terreno_oportunidades')->where('id', $id)->first());
    t('pendencias iniciais listam matricula, area, proprietario, valores e os 3 documentos', count($p0) >= 8, count($p0) . ' pendencias');
    $e = erro(function () use ($reg, $id) { $reg->concluir($id); });
    t('concluir com pendencias: bloqueado', $e !== null && strpos($e, 'Resolva as pendências') !== false);
    $dados = ['nome' => 'Lugano (smoke)', 'endereco' => 'Esquina Dom Bosco com Abrahan Lincoln', 'bairro' => 'Jardim America', 'municipio' => 'Rio do Sul', 'uf' => 'SC', 'matricula' => '63752', 'cartorio' => 'Registro de Imoveis',
        'area_total' => '1.769,25', 'reg_valor_aquisicao' => '8.150.000,00', 'reg_despesas' => '0,00', 'reg_data_aquisicao' => '2025-03-27', 'reg_valor_fonte' => 'smoke: lancamentos do financeiro'];
    $reg->salvar($id, $dados);
    $o = $db->table('terreno_oportunidades')->where('id', $id)->first();
    t('salvar(): decimais e data gravados em MySQL', abs((float) $o->reg_valor_aquisicao - 8150000) < 0.001 && abs((float) $o->area_total - 1769.25) < 0.001 && $o->reg_data_aquisicao === '2025-03-27', $o->reg_valor_aquisicao);
    $n = $db->table('terreno_historicos')->where('oportunidade_id', $id)->count();
    $reg->salvar($id, $dados);
    t('salvar() repetido: idempotente (sem novo historico, apesar de 8150000.00 x 8150000)', $db->table('terreno_historicos')->where('oportunidade_id', $id)->count() === $n);
    $e = erro(function () use ($reg, $id, $dados) { $reg->salvar($id, ['reg_data_aquisicao' => date('Y-m-d', strtotime('+3 days'))] + $dados); });
    t('salvar(): data futura recusada', $e !== null, $e ?? '');
    $oc = $db->table('terreno_oportunidades')->where('id', $id)->first();
    t('salvar() nao muda centro de custo, modalidade nem etapa', (int) $oc->ca_cod === $CA && $oc->modalidade === 'EXISTENTE' && $oc->etapa === 'REGULARIZACAO');

    $cod = (int) ($leg['fornecedores'][0]['cod'] ?? 0);
    $ts->salvarProprietario($id, ['cli_cod' => $cod, 'percentual' => '100,00', 'principal' => 1]);
    $pr = $db->table('terreno_proprietarios')->where('oportunidade_id', $id)->get();
    t('proprietario vinculado ao cadastro cli (reaproveita o servico existente)', $pr->count() === 1 && (int) $pr[0]->cli_cod === $cod && (int) $pr[0]->principal === 1, 'cli ' . $cod . ' (percentual de teste, nao e dado real)');
    $falt = array_filter($reg->pendencias($db->table('terreno_oportunidades')->where('id', $id)->first()), function ($x) { return strpos($x, 'Documento') !== false; });
    t('ainda faltam os 3 documentos bloqueadores', count($falt) === 3, count($falt) . '');
    $did = function ($tipo) use ($db, $id) { return (int) $db->table('terreno_documentos')->where('oportunidade_id', $id)->where('tipo', $tipo)->value('id'); };
    $ts->atualizarDocumento($id, $did('Matrícula atualizada'), ['situacao' => 'Recebido']);
    $ts->atualizarDocumento($id, $did('Certidão de ônus reais'), ['situacao' => 'Dispensado', 'observacao' => 'curto']);
    $falt = array_filter($reg->pendencias($db->table('terreno_oportunidades')->where('id', $id)->first()), function ($x) { return strpos($x, 'dispensa sem justificativa') !== false; });
    t('dispensa sem justificativa (menos de 10 caracteres) continua pendente', count($falt) === 1);
    $ts->atualizarDocumento($id, $did('Certidão de ônus reais'), ['situacao' => 'Dispensado', 'observacao' => 'Certidao anexada ao processo da escritura']);
    $ts->atualizarDocumento($id, $did('Certidões dos proprietários'), ['situacao' => 'Válido']);
    $pf = $reg->pendencias($db->table('terreno_oportunidades')->where('id', $id)->first());
    t('sem pendencias: pode concluir', $pf === [], implode(' | ', $pf));
    t('ate aqui o legado continua identico', $retrato() === $ret0);

    echo "\n[guardas: a aquisicao nova nao pode ser usada neste terreno]\n";
    $antes = $db->table('terreno_oportunidades')->where('id', $id)->first();
    foreach (['avancar' => function () use ($ts, $id) { $ts->avancar($id); }, 'retornar' => function () use ($ts, $id) { $ts->retornar($id, 'OPORTUNIDADE', 'justificativa suficientemente longa'); }, 'atualizar' => function () use ($ts, $id) { $ts->atualizar($id, ['nome' => 'Outro nome']); }] as $nome => $fn) {
        $e = erro($fn); t("$nome recusado em terreno ja adquirido", $e !== null && strpos($e, 'Terreno já adquirido não usa') !== false, $e ?? '');
    }
    t('...e a oportunidade nao mudou', json_encode($db->table('terreno_oportunidades')->where('id', $id)->first()) === json_encode($antes));

    echo "\n[conclusao]\n";
    $r = $reg->concluir($id);
    $o = $db->table('terreno_oportunidades')->where('id', $id)->first();
    $a = $db->table('terreno_ativos')->where('oportunidade_id', $id)->first();
    t('concluir(): Concluida, ca_cod preservado, modalidade mantida', $o->status === 'CONCLUIDA' && $o->etapa === 'CONCLUIDA' && (int) $o->ca_cod === $CA && $o->modalidade === 'EXISTENTE');
    t('concluir(): ativo com os valores declarados e o centro de custo', $a && abs((float) $a->valor_total - 8150000) < 0.001 && (int) $a->ca_cod === $CA && $a->status === 'ATIVO' && $a->data_aquisicao === '2025-03-27', 'ativo ' . ($a->id ?? '?'));
    $hc = $db->table('terreno_historicos')->where('oportunidade_id', $id)->orderByDesc('id')->first();
    t('concluir(): historico "REGULARIZACAO CONCLUIDA" com 0 lancamentos no financeiro', $hc->acao === 'REGULARIZAÇÃO CONCLUÍDA' && strpos($hc->dados_novos, '"lancamentos_no_financeiro":0') !== false);
    $e = erro(function () use ($reg, $id) { $reg->concluir($id); });
    t('concluir de novo: recusado', $e !== null, $e ?? '');
    t('...e nao duplicou o ativo', $db->table('terreno_ativos')->where('oportunidade_id', $id)->count() === 1);
    $e = erro(function () use ($reg, $id, $dados) { $reg->salvar($id, ['nome' => 'Depois de concluida'] + $dados); });
    t('apos concluida, a regularizacao nao aceita edicao', $e !== null, $e ?? '');
    $cas = $db->table('ca')->count();
    $e = erro(function () use ($id) { (new TerrenoFechamentoService())->converter($id, 'Outro'); });
    t('converter() recusado: nao cria outro centro de custo nem reaponta lancamentos', $e !== null && strpos($e, 'Constituir empreendimento') !== false && $db->table('ca')->count() === $cas, $e ?? '');
    t('o legado continua identico apos concluir', $retrato() === $ret0);
    $pagT = $db->table('terreno_pagamentos')->where('oportunidade_id', $id)->count();
    t('nenhum registro em terreno_pagamentos (nada de lancamento)', $pagT === 0);

    echo "\n[entrega para a Estruturacao do Empreendimento]\n";
    $cand = collect((new EmpreendimentoService())->candidatos())->pluck('id')->all();
    t('o terreno concluido aparece como candidato a empreendimento', in_array($id, $cand, true));
    $c = (new EmpreendimentoService())->constituir($id);
    $emp = $db->table('emp_empreendimentos')->where('id', $c['id'])->first();
    t('constituir(): empreendimento nasce com o mesmo centro de custo e a origem no terreno', (int) $emp->ca_cod === $CA && (int) $emp->oportunidade_id === $id, $emp->codigo);
    t('o legado continua identico apos constituir', $retrato() === $ret0);

    echo "\n[aquisicao nova continua igual]\n";
    $nid = (int) $ts->criar(['nome' => 'Terreno novo (smoke)', 'municipio' => 'Rio do Sul', 'uf' => 'SC', 'area_total' => '1.000,00', 'valor_pedido' => '500.000,00'])['id'];
    $no = $db->table('terreno_oportunidades')->where('id', $nid)->first();
    t('criar(): modalidade NOVA (padrao) na etapa Oportunidade', $no->modalidade === 'NOVA' && $no->etapa === 'OPORTUNIDADE' && $no->status === 'ATIVA');
    $ts->avancar($nid);
    t('avancar(): a aquisicao nova avanca para Triagem como antes', $db->table('terreno_oportunidades')->where('id', $nid)->value('etapa') === 'TRIAGEM');
    $e = erro(function () use ($reg, $nid) { $reg->concluir($nid); });
    t('a regularizacao recusa uma oportunidade de aquisicao nova', $e !== null, $e ?? '');
    $lst = $ts->listar(['todas' => 1])->items();
    t('listar(): traz as duas modalidades', collect($lst)->pluck('modalidade')->unique()->sort()->values()->all() === ['EXISTENTE', 'NOVA'], json_encode(collect($lst)->pluck('modalidade')->unique()->values()->all()));
    $d = $ts->detalhe($id);
    t('detalhe(): informa a modalidade e o bloco de regularizacao', $d['modalidade'] === 'EXISTENTE' && is_array($d['regularizacao']) && $d['pendencias'] === []);
    $dn = $ts->detalhe($nid);
    t('detalhe() da nova: modalidade NOVA, sem bloco de regularizacao', $dn['modalidade'] === 'NOVA' && $dn['regularizacao'] === null);
} catch (\Throwable $e) {
    $f++; echo '  FALHA excecao: ' . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
}

$dentro = $cont($ter);
$db->rollBack();
t('rollback: terreno_* e emp_* voltaram ao estado inicial', $cont($ter) === $ter0 && $cont(['emp_empreendimentos']) === $emp0 && $dentro !== $ter0, json_encode($cont($ter)));
echo "\n[residuo no legado]\n";
$ret1 = $retrato(); $ai1 = $autoInc();
foreach ($myisam as $tb) { if ($ret0[$tb] !== $ret1[$tb]) { $f++; echo "  FALHA $tb mudou: " . json_encode($ret0[$tb]) . ' -> ' . json_encode($ret1[$tb]) . "\n"; } }
t('as ' . count($myisam) . ' tabelas MyISAM (fluxo, cli, ca, reservas, rec_*...) ficaram identicas: linhas e checksum', $ret0 === $ret1);
$dif = []; foreach ($myisam as $tb) { if (($ai0[$tb] ?? null) != ($ai1[$tb] ?? null)) $dif[] = $tb; }
t('auto_increment do legado inalterado', $dif === [], implode(',', $dif));
$ter1 = $cont($ter);
echo '  terreno_* antes -> depois: ' . json_encode(array_map(function ($a, $b) { return "$a->$b"; }, $ter0, $ter1)) . "\n";
t('terreno_pagamentos, contratos, aprovacoes e propostas seguem como estavam', $ter0['terreno_pagamentos'] === $ter1['terreno_pagamentos'] && $ter0['terreno_contratos'] === $ter1['terreno_contratos'] && $ter0['terreno_aprovacoes'] === $ter1['terreno_aprovacoes'] && $ter0['terreno_propostas'] === $ter1['terreno_propostas']);
echo "\nRESULTADO: $ok ok, $f falhas\n";
exit($f ? 1 : 0);
