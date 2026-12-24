<?php
// Comercial (etapa 5): carteira de vendas do cadastro antigo (reservas) em estrutura própria, idempotente, aditiva e conferível.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Comercial\ComLegadoService; use App\Services\Comercial\ComLegadoFonte; use App\Services\Comercial\ComPermissao; use App\Services\Terreno\TerrenoException;

config(['comercial.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $central = DB::connection(config('database.default')); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }

echo "[arquitetura: o cadastro antigo de vendas só é lido pela fonte]\n";
$viol = [];
foreach (glob($raiz . '/app/Services/Comercial/*.php') as $arq) {
    if (basename($arq) === 'ComLegadoFonte.php') { continue; }
    $src = preg_replace('#/\*.*?\*/#s', '', file_get_contents($arq)); $src = preg_replace('#^\s*//.*$#m', '', $src);
    if (preg_match('/table\(\s*[\'"]reservas(_[a-z_]+)?[\'"]/', $src, $m)) { $viol[] = basename($arq) . ' (' . $m[0] . ')'; }
}
t('nenhum serviço do Comercial (fora da fonte) toca em reservas*', !$viol, implode(', ', $viol));

$sv = new ComLegadoService();
$contagem = function () use ($db) { return [(int) $db->table('reservas')->count(), (int) $db->table('reservas_movimentacao')->count(), (int) $db->table('fluxo')->count(), (int) $db->table('cli')->count()]; };
$antes = $contagem();
$central->beginTransaction(); $db->beginTransaction();
try {
    $totLeg = (int) $db->table('reservas')->count(); $movLeg = (int) $db->table('reservas_movimentacao')->count();
    $orfaos = (int) $db->selectOne("select count(*) n from reservas_movimentacao m left join reservas r on r.Id = m.id_reserva where r.Id is null")->n;
    $titLeg = (int) $db->table('fluxo')->whereNotNull('id_reserva')->count(); $centros = (int) $db->table('reservas')->distinct()->count('centro_custo');

    echo "[dados reais do cadastro antigo]\n";
    $sim = $sv->simular();
    t('simulação conta tudo sem gravar', $sim['unidades_legado'] === $totLeg && $sim['criar'] === $totLeg && $sim['movimentos_novos'] === $movLeg - $orfaos && $sim['movimentos_orfaos'] === $orfaos && (int) $db->table('com_leg_unidades')->count() === 0, json_encode($sim));
    t('antes de importar a conferência acusa que não foi importado', (bool) array_filter($sv->conferir(), function ($i) { return $i['nivel'] === 'ERRO'; }));
    $r = $sv->importar();
    t('importou todas as unidades e os movimentos com origem válida', $r['criadas'] === $totLeg && $r['movimentos'] === $movLeg - $orfaos && $r['movimentos_orfaos'] === $orfaos && $r['centros'] === $centros, json_encode($r));
    t('um registro por reserva (reserva_id = id antigo) e nenhum duplicado', (int) $db->table('com_leg_unidades')->count() === $totLeg && (int) $db->table('com_leg_unidades')->distinct()->count('reserva_id') === $totLeg);
    t('situação normalizada confere com o status antigo', (int) $db->table('com_leg_unidades')->where('situacao', 'VENDIDA')->count() === (int) $db->table('reservas')->where('Status', 'Vendido')->count() && (int) $db->table('com_leg_unidades')->where('situacao', 'DISPONIVEL')->count() === (int) $db->table('reservas')->where('Status', 'Disponivel')->count());
    $somaLeg = round((float) $db->table('reservas')->sum('vl_negociado'), 2); $somaImp = round((float) $db->table('com_leg_unidades')->sum('valor_negociado'), 2);
    t('soma do valor negociado igual (centavos) entre origem e destino', abs($somaLeg - $somaImp) < 0.5, "$somaLeg x $somaImp");
    t('datas zeradas do cadastro antigo viram nulas', (int) $db->table('com_leg_unidades')->where('entrega_data', '0000-00-00')->count() === 0 && (int) $db->table('com_leg_unidades')->whereNotNull('hash_origem')->count() === $totLeg);
    $rr = $sv->importar();
    t('importar de novo não muda nada (idempotente)', $rr['criadas'] === 0 && $rr['atualizadas'] === 0 && $rr['inalteradas'] === $totLeg && $rr['movimentos'] === 0 && (int) $db->table('com_leg_unidades')->count() === $totLeg && (int) $db->table('com_leg_movimentos')->count() === $movLeg - $orfaos);
    $st = $sv->sincronizarTitulos();
    t('retrato dos títulos traz todos os títulos ligados a reservas', $st['criados'] === $titLeg && (int) $db->table('com_leg_titulos')->count() === $titLeg && $st['de_reserva_nao_importada'] === 0, json_encode($st));
    $so = abs((float) $db->table('fluxo')->whereNotNull('id_reserva')->where('Valor', '>', 0)->sum('Valor') - (float) $db->table('com_leg_titulos')->where('valor', '>', 0)->sum('valor'));
    t('soma dos títulos a receber igual ao financeiro', $so < 0.5, (string) $so);
    $st2 = $sv->sincronizarTitulos();
    t('sincronizar títulos de novo não muda nada', $st2['criados'] === 0 && $st2['atualizados'] === 0 && $st2['inalterados'] === $titLeg);
    $conf = $sv->conferir(); $erros = array_values(array_filter($conf, function ($i) { return $i['nivel'] === 'ERRO'; }));
    t('conferência sem nenhum ERRO após importar (só avisos de qualidade da origem)', !$erros, json_encode(array_slice($erros, 0, 3), JSON_UNESCAPED_UNICODE));
    t('conferência aponta os 14 movimentos órfãos da origem', (bool) array_filter($conf, function ($i) use ($orfaos) { return $i['area'] === 'Movimentos' && strpos($i['mensagem'], $orfaos . ' movimento') !== false; }) || $orfaos === 0);
    $p = $sv->painel();
    t('painel por empreendimento antigo com unidades, vendidas, VGV e a receber', count($p['empreendimentos']) === $centros && $p['totais']['unidades'] === $totLeg && $p['totais']['vendidas'] === (int) $db->table('reservas')->where('Status', 'Vendido')->count() && $p['totais']['a_receber'] > 0);
    $e1 = $p['empreendimentos'][0]; $us = $sv->unidades((int) $e1->id);
    t('lista de unidades do empreendimento', count($us) === (int) $e1->unidades);
    $um = $db->table('com_leg_movimentos')->first(); $d = $sv->detalheUnidade((int) $um->leg_unidade_id);
    t('detalhe da unidade traz movimentos, títulos e histórico', count($d['movimentos']) >= 1 && isset($d['titulos']) && count($d['historico']) === 1 && $d['historico'][0]->acao === 'CRIADA');
    t('o cadastro antigo e o financeiro não foram tocados (reservas, movimentação, fluxo, cli)', $contagem() === $antes);

    echo "[mudanças na origem: dados controlados]\n";
    $ca = 98765;
    $emp = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-LEG', 'nome' => 'Empreendimento de teste da carteira', 'ca_cod' => $ca, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);
    $db->table('ca')->insert(['Cod' => $ca, 'Ca' => 'EMPREENDIMENTO TESTE LEGADO', 'cidade' => 'Joinville', 'uf' => 'SC']);
    $cli = (int) $db->table('cli')->max('Cod') + 1; $db->table('cli')->insert(['Cod' => $cli, 'Razao' => 'CLIENTE DE TESTE DA CARTEIRA', 'Cli' => -1, 'Forn' => 0]);
    $mk = function ($no, $status, $valor, $extra = []) use ($db, $ca) { return (int) $db->table('reservas')->insertGetId(['centro_custo' => $ca, 'no_apto' => $no, 'Desc_apto' => 'Apto ' . $no, 'Status' => $status, 'vl_negociado' => $valor, 'dt_reserva' => '2026-01-10', 'entrega_data' => '0000-00-00', 'no_vagas_garagem' => 1, 'm2' => 80.5, 'created_at' => now(), 'updated_at' => now()] + $extra); };
    $rA = $mk('101', 'Vendido', 500000.55, ['cod_cli' => $cli, 'arquiteto' => 'Fulano Arquiteto']); $rB = $mk('102', 'Disponivel', 450000); $rC = $mk('103', 'Vendido', 0, ['cod_cli' => 0]); $rD = $mk('104', 'Cancelado', 100000);
    $mov = (int) $db->table('reservas_movimentacao')->insertGetId(['id_reserva' => $rA, 'indicador' => 'Corretor X', 'nome_cliente' => 'CLIENTE DE TESTE', 'obs' => 'Venda', 'dt_movimento' => '2026-01-10', 'status' => 'Vendido', 'usuario' => 'teste', 'created_at' => now(), 'updated_at' => now()]);
    $movOrf = (int) $db->table('reservas_movimentacao')->insertGetId(['id_reserva' => 987654321, 'obs' => 'órfão', 'status' => 'Vendido', 'created_at' => now(), 'updated_at' => now()]);
    $fl = (int) $db->table('fluxo')->insertGetId(['id_reserva' => $rA, 'Dpl' => 'TESTE/1', 'Tipo' => 'CRÉDITO', 'Valor' => 100000, 'DataVenc' => '2026-12-10', 'CodCa' => $ca, 'Lanc' => 'CONTA', 'CodSerie' => 1]);
    $r2 = $sv->importar(); $sv->sincronizarTitulos();
    $U = function ($rid) use ($db) { return $db->table('com_leg_unidades')->where('reserva_id', $rid)->first(); };
    $LE = $db->table('com_leg_empreendimentos')->where('ca_cod', $ca)->first();
    t('novo centro criado com nome, cidade, uf e ligado ao empreendimento da Estruturação (mesmo ca)', $LE && $LE->nome === 'EMPREENDIMENTO TESTE LEGADO' && $LE->cidade === 'Joinville' && $LE->uf === 'SC' && (int) $LE->emp_id === $emp);
    t('4 unidades novas, 1 movimento novo e o órfão ignorado', $r2['criadas'] === 4 && $r2['movimentos'] === 1 && (int) $db->table('com_leg_movimentos')->where('mov_id', $movOrf)->count() === 0 && (int) $db->table('com_leg_movimentos')->where('mov_id', $mov)->count() === 1);
    $uA = $U($rA);
    t('cliente: nome vem do cadastro de clientes, valor em centavos, extras guardados, data zerada nula', $uA->cliente_nome === 'CLIENTE DE TESTE DA CARTEIRA' && abs((float) $uA->valor_negociado - 500000.55) < 0.001 && strpos((string) $uA->extras, 'Fulano Arquiteto') !== false && $uA->entrega_data === null && $uA->situacao === 'VENDIDA' && (int) $uA->versao === 1);
    t('status desconhecido vira OUTRA e a conferência avisa', $U($rD)->situacao === 'OUTRA' && (bool) array_filter($sv->conferir(), function ($i) use ($rD) { return $i['ref'] === 'reserva ' . $rD && strpos($i['mensagem'], 'status desconhecido') !== false; }));
    t('vendida sem cliente e vendida com valor zero geram aviso de qualidade', count(array_filter($sv->conferir(), function ($i) use ($rC) { return $i['ref'] === 'reserva ' . $rC; })) === 2);
    t('título do financeiro no retrato, em aberto', $db->table('com_leg_titulos')->where('fluxo_n', $fl)->value('situacao') === 'ABERTA' && (int) $db->table('com_leg_titulos')->where('fluxo_n', $fl)->value('leg_unidade_id') === (int) $uA->id);

    $db->table('reservas')->where('Id', $rB)->update(['Status' => 'Vendido', 'vl_negociado' => 470000, 'cod_cli' => $cli]);
    t('conferência avisa que a unidade mudou na origem', (bool) array_filter($sv->conferir(), function ($i) use ($rB) { return $i['ref'] === 'reserva ' . $rB && strpos($i['mensagem'], 'mudou no cadastro antigo') !== false; }));
    $r3 = $sv->importar(); $uB = $U($rB); $h = $db->table('com_leg_historicos')->where('leg_unidade_id', $uB->id)->where('acao', 'ATUALIZADA')->first();
    $antesH = json_decode($h->antes, true); $depoisH = json_decode($h->depois, true);
    t('mudança aplicada: só a unidade alterada, versão 2, histórico com antes e depois dos campos que mudaram', $r3['atualizadas'] === 1 && $r3['criadas'] === 0 && (int) $uB->versao === 2 && $uB->situacao === 'VENDIDA' && $antesH['situacao'] === 'DISPONIVEL' && $depoisH['situacao'] === 'VENDIDA' && abs((float) $depoisH['valor_negociado'] - 470000) < 0.001 && !isset($depoisH['numero']));
    t('as outras unidades ficaram na versão 1', (int) $U($rA)->versao === 1 && (int) $U($rC)->versao === 1);

    $db->table('reservas')->where('Id', $rD)->delete();
    $r4 = $sv->importar();
    t('unidade que sumiu da origem é marcada AUSENTE e nunca apagada', $r4['ausentes'] === 1 && $U($rD)->ausente_em !== null && $db->table('com_leg_historicos')->where('leg_unidade_id', $U($rD)->id)->where('acao', 'AUSENTE')->exists());
    t('ausente sai do painel mas continua na tabela', (int) $sv->painel()['empreendimentos'][array_search($ca, array_map(function ($e) { return (int) $e->ca_cod; }, $sv->painel()['empreendimentos']))]->unidades === 3);
    $db->table('reservas')->insert(['Id' => $rD, 'centro_custo' => $ca, 'no_apto' => '104', 'Status' => 'Disponivel', 'vl_negociado' => 100000, 'created_at' => now(), 'updated_at' => now()]);
    $r5 = $sv->importar();
    t('unidade que volta é reativada (REAPARECEU)', $r5['atualizadas'] === 1 && $U($rD)->ausente_em === null && $db->table('com_leg_historicos')->where('leg_unidade_id', $U($rD)->id)->where('acao', 'REAPARECEU')->exists());

    $db->table('fluxo')->where('N', $fl)->update(['DataPagto' => '2026-12-10', 'ValorPagto' => 100000]);
    $t1 = $sv->sincronizarTitulos(); $tl = $db->table('com_leg_titulos')->where('fluxo_n', $fl)->first();
    t('título pago no financeiro vira PAGA no retrato', $t1['atualizados'] === 1 && $tl->situacao === 'PAGA' && $tl->data_pagto === '2026-12-10' && abs((float) $tl->valor_pago - 100000) < 0.01);
    $db->table('fluxo')->where('N', $fl)->delete();
    $t2 = $sv->sincronizarTitulos();
    t('título que sumiu do financeiro fica ausente no retrato (sem apagar)', $t2['ausentes'] === 1 && $db->table('com_leg_titulos')->where('fluxo_n', $fl)->value('ausente_em') !== null);

    echo "[integridade e permissões]\n";
    $e1 = null; try { $db->table('com_leg_unidades')->insert(['leg_emp_id' => 987654321, 'reserva_id' => 999999991, 'ca_cod' => 1, 'numero' => 'x', 'situacao' => 'VENDIDA', 'hash_origem' => str_repeat('a', 64), 'created_at' => now(), 'updated_at' => now()]); } catch (\Illuminate\Database\QueryException $q) { $e1 = (string) ($q->errorInfo[1] ?? ''); }
    t('o banco recusa unidade sem empreendimento (FK 1452)', $e1 === '1452', (string) $e1);
    $e2 = null; try { $db->table('com_leg_unidades')->insert(['leg_emp_id' => $LE->id, 'reserva_id' => $rA, 'ca_cod' => 1, 'numero' => 'x', 'situacao' => 'VENDIDA', 'hash_origem' => str_repeat('a', 64), 'created_at' => now(), 'updated_at' => now()]); } catch (\Illuminate\Database\QueryException $q) { $e2 = (string) ($q->errorInfo[1] ?? ''); }
    t('o banco recusa a mesma reserva duas vezes (1062)', $e2 === '1062', (string) $e2);
    $nomes = $central->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')->where('bases.base', 'financeiro')->where('users.id', '<>', 1)->orderBy('users.id')->pluck('users.name', 'users.id')->all(); $u2 = (int) array_keys($nomes)[0];
    $central->table('menu_usuario')->insert(['usuarioId' => $u2, 'menuId' => $central->table('menu')->where('rota', 'com.index')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    $perm = function ($acoes) use ($db, $u2) { $db->table('com_permissoes')->where('usuario_id', $u2)->delete(); foreach ($acoes as $a) { $db->table('com_permissoes')->insert(['usuario_id' => $u2, 'acao' => $a, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]); } ComPermissao::limpar(); };
    $perm(['visualizar']); Auth::loginUsingId($u2); ComPermissao::limpar();
    t('sem permissão nada é consultado nem importado', (bool) erro(function () use ($sv) { $sv->painel(); }) && (bool) erro(function () use ($sv) { $sv->importar(); }) && (bool) erro(function () use ($sv) { $sv->conferir(); }));
    $perm(['consultar_legado']);
    t('com consultar_legado vê o painel e a conferência mas não importa', is_array($sv->painel()) && is_array($sv->conferir()) && (bool) erro(function () use ($sv) { $sv->importar(); }) && (bool) erro(function () use ($sv) { $sv->sincronizarTitulos(); }));
    $perm(['consultar_legado', 'importar_legado']);
    t('com importar_legado importa e sincroniza', $sv->importar()['criadas'] === 0 && is_array($sv->sincronizarTitulos()));
    Auth::loginUsingId(1); ComPermissao::limpar();
    t('a execução de cada importação fica registrada com usuário', (int) $db->table('com_leg_execucoes')->where('tipo', 'IMPORTACAO')->count() >= 6 && (int) $db->table('com_leg_execucoes')->whereNull('usuario')->count() === 0);
} catch (\Throwable $e) {
    $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) { echo implode(' | ', $e->erros()) . "\n"; }
}
$db->rollBack(); $central->rollBack();
t('depois do rollback: nada gravado na carteira e o cadastro antigo igual ao do início', (int) $db->table('com_leg_unidades')->count() === 0 && $contagem() === $antes);
echo "\nresultado: $ok ok, $f falha(s)\n";
exit($f ? 1 : 0);
