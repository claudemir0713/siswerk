<?php
// Execucao etapa 3: equipes, equipamentos, indisponibilidades e alocacoes.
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
    $orc = function ($versao, $situacao = 'APROVADO', $fimEsc = '2027-02-10') use ($db, $id, $pac, $estB) {
        $oid = (int) $db->table('orc_orcamentos')->insertGetId(['emp_id' => $id, 'versao' => $versao, 'pacote_id' => $pac, 'situacao' => $situacao, 'total' => 110000, 'linha_base' => json_encode(['versao' => $versao]), 'created_at' => now(), 'updated_at' => now()]);
        $e = function ($pai, $tipo, $cod, $nome, $extra = []) use ($db, $oid) { return (int) $db->table('orc_eap')->insertGetId(['orc_id' => $oid, 'pai_id' => $pai, 'tipo' => $tipo, 'codigo' => $cod, 'nome' => $nome, 'ordem' => 1, 'created_at' => now(), 'updated_at' => now()] + $extra); };
        $r = $e(null, 'EMPREENDIMENTO', '1', 'Empreendimento'); $b = $e($r, 'BLOCO', '1.1', 'Bloco A', ['estrutura_id' => $estB]); $fu = $e($b, 'ETAPA', '1.1.1', 'Fundação'); $s1 = $e($fu, 'SERVICO', '1.1.1.1', 'Escavação', ['und' => 'M3']); $s2 = $e($fu, 'SERVICO', '1.1.1.2', 'Concretagem', ['und' => 'M3']); $sx = $e($fu, 'SERVICO', '1.1.1.3', 'Sem cronograma', ['und' => 'M3']);
        $it = function ($eap, $q, $tot) use ($db, $oid) { $db->table('orc_itens')->insert(['orc_id' => $oid, 'eap_id' => $eap, 'quantidade' => $q, 'total' => $tot, 'created_at' => now(), 'updated_at' => now()]); };
        $it($s1, 300, 30000); $it($s2, 200, 80000);
        $c = function ($eap, $i, $f) use ($db, $oid) { $db->table('orc_cron_fisico')->insert(['orc_id' => $oid, 'eap_id' => $eap, 'inicio' => $i, 'fim' => $f, 'created_at' => now(), 'updated_at' => now()]); };
        $c($b, '2027-01-10', '2027-03-20'); $c($fu, '2027-01-10', '2027-03-20'); $c($s1, '2027-01-10', $fimEsc); $c($s2, '2027-02-01', '2027-03-20');
        return $oid;
    };
    $rc = new \App\Services\Execucao\ExeRecursoService(); $al = new \App\Services\Execucao\ExeAlocacaoService();
    $TODAS = ['visualizar', 'planejar', 'liberar_atividade', 'cancelar_atividade', 'auditar', 'gerir_equipes', 'gerir_equipamentos', 'alocar_recursos'];
    $perm($u2, ['visualizar']); $perm($u3, $TODAS);
    $como($u3); config(['execucao.lookahead_semanas' => 40]);
    $oid1 = $orc(1); $lid = $lb->gerar($id);
    $A = $db->table('exe_atividades')->where('linha_base_id', $lid)->get()->keyBy('codigo'); $a1 = (int) $A['1.1.1.1']->id; $a2 = (int) $A['1.1.1.2']->id;
    $v = function ($aid) use ($db) { return (int) $db->table('exe_atividades')->where('id', $aid)->value('versao'); };
    $at->salvar($id, $a1, ['local_tipo' => 'BLOCO', 'estrutura_id' => $estB, 'responsavel_id' => $u3, 'projeto_id' => $pj, 'versao' => $v($a1)]);
    $db->table('emp_projeto_versoes')->insert(['emp_id' => $id, 'projeto_id' => $pj, 'versao' => 1, 'status' => 'Aprovada', 'usuario' => 'x', 'created_at' => now()]);
    $at->acao($id, $a1, 'liberar', ['versao' => $v($a1)]);
    $fA = (int) $db->table('cli')->where('Forn', -1)->orderBy('Cod')->value('Cod'); $func = $db->table('x_funcionario')->where('ativo', 'S')->orderBy('Cod')->limit(2)->pluck('nome', 'Cod')->all(); $fcods = array_keys($func);

    echo "[equipes]\n";
    $como($u2); t('sem gerir_equipes nao cadastra', erro(function () use ($rc, $id) { $rc->salvarEquipe($id, null, ['nome' => 'Armação 01', 'tipo' => 'PROPRIA', 'efetivo' => 10]); }) !== null); $como($u3);
    t('nome curto, tipo invalido e efetivo zero recusados', count(explode(' | ', (string) erro(function () use ($rc, $id) { $rc->salvarEquipe($id, null, ['nome' => 'x', 'tipo' => 'ZZ', 'efetivo' => 0]); }))) >= 3);
    t('terceirizada sem fornecedor recusada', strpos((string) erro(function () use ($rc, $id) { $rc->salvarEquipe($id, null, ['nome' => 'Empreiteira Alfa', 'tipo' => 'TERCEIRIZADA', 'efetivo' => 8]); }), 'exige o fornecedor') !== false);
    t('fornecedor inexistente recusado', erro(function () use ($rc, $id) { $rc->salvarEquipe($id, null, ['nome' => 'Empreiteira Alfa', 'tipo' => 'TERCEIRIZADA', 'efetivo' => 8, 'fornecedor_cli' => 99999999]); }) !== null);
    t('encarregado invalido recusado', erro(function () use ($rc, $id) { $rc->salvarEquipe($id, null, ['nome' => 'Armação 01', 'tipo' => 'PROPRIA', 'efetivo' => 10, 'encarregado_id' => 99999999]); }) !== null);
    $e1 = $rc->salvarEquipe($id, null, ['nome' => 'Armação 01', 'tipo' => 'PROPRIA', 'efetivo' => 10, 'especialidade' => 'Armação', 'encarregado_id' => $u3, 'funcionarios' => $fcods]);
    $E1 = $db->table('exe_equipes')->where('id', $e1)->first();
    t('equipe propria com encarregado e funcionarios do cadastro existente (nome snapshot)', $E1->tipo === 'PROPRIA' && $E1->encarregado === $nomes[$u3] && count(json_decode($E1->funcionarios, true)) === count($fcods) && ($fcods ? json_decode($E1->funcionarios, true)[0]['nome'] === $func[$fcods[0]] : true) && (int) $E1->efetivo >= count($fcods));
    t('nome duplicado recusado', strpos((string) erro(function () use ($rc, $id) { $rc->salvarEquipe($id, null, ['nome' => 'Armação 01', 'tipo' => 'PROPRIA', 'efetivo' => 3]); }), 'Já existe') !== false);
    $e2 = $rc->salvarEquipe($id, null, ['nome' => 'Empreiteira Alfa', 'tipo' => 'TERCEIRIZADA', 'efetivo' => 8, 'fornecedor_cli' => $fA]);
    t('equipe terceirizada guarda fornecedor e nome', $db->table('exe_equipes')->where('id', $e2)->value('fornecedor_nome') === mb_substr($db->table('cli')->where('Cod', $fA)->value('Razao'), 0, 150));
    $db->table('sup_fornecedores')->insert(['fornecedor_cli' => $fA, 'situacao' => 'BLOQUEADO', 'motivo' => 'Teste de bloqueio', 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
    t('fornecedor bloqueado nao pode ter equipe terceirizada', strpos((string) erro(function () use ($rc, $id, $fA) { $rc->salvarEquipe($id, null, ['nome' => 'Empreiteira Beta', 'tipo' => 'TERCEIRIZADA', 'efetivo' => 4, 'fornecedor_cli' => $fA]); }), 'bloqueado') !== false);
    $db->table('sup_fornecedores')->where('fornecedor_cli', $fA)->delete();
    t('contrato de outro empreendimento/inexistente recusado', erro(function () use ($rc, $id, $fA) { $rc->salvarEquipe($id, null, ['nome' => 'Empreiteira Gama', 'tipo' => 'TERCEIRIZADA', 'efetivo' => 4, 'fornecedor_cli' => $fA, 'contrato_id' => 99999999]); }) !== null);
    t('edicao com versao antiga recusada e correta incrementa', strpos((string) erro(function () use ($rc, $id, $e1) { $rc->salvarEquipe($id, $e1, ['nome' => 'Armação 01', 'tipo' => 'PROPRIA', 'efetivo' => 12, 'versao' => 7]); }), 'outra pessoa') !== false && $rc->salvarEquipe($id, $e1, ['nome' => 'Armação 01', 'tipo' => 'PROPRIA', 'efetivo' => 12, 'versao' => 1]) === $e1 && (int) $db->table('exe_equipes')->where('id', $e1)->value('versao') === 2);

    echo "\n[equipamentos e indisponibilidade]\n";
    $como($u2); t('sem gerir_equipamentos nao cadastra', erro(function () use ($rc, $id) { $rc->salvarEquipamento($id, null, ['nome' => 'Grua G01', 'posse' => 'PROPRIO']); }) !== null); $como($u3);
    t('locado sem fornecedor recusado', erro(function () use ($rc, $id) { $rc->salvarEquipamento($id, null, ['nome' => 'Grua G01', 'posse' => 'LOCADO']); }) !== null);
    t('custo negativo recusado', erro(function () use ($rc, $id) { $rc->salvarEquipamento($id, null, ['nome' => 'Grua G01', 'posse' => 'PROPRIO', 'custo_diario' => '-5']); }) !== null);
    $q1 = $rc->salvarEquipamento($id, null, ['nome' => 'Grua G01', 'codigo' => 'PAT-001', 'posse' => 'PROPRIO', 'custo_diario' => '850,00']);
    $q2 = $rc->salvarEquipamento($id, null, ['nome' => 'Bomba de concreto', 'posse' => 'LOCADO', 'fornecedor_cli' => $fA, 'custo_diario' => '1.200,00']);
    t('equipamento proprio e locado cadastrados com custo diario', abs((float) $db->table('exe_equipamentos')->where('id', $q1)->value('custo_diario') - 850) < 0.01 && $db->table('exe_equipamentos')->where('id', $q2)->value('posse') === 'LOCADO');
    t('indisponibilidade com motivo curto ou tipo invalido recusada', erro(function () use ($rc, $id, $q1) { $rc->indisponibilidade($id, $q1, ['tipo' => 'ZZ', 'inicio' => '2027-02-01', 'motivo' => 'x']); }) !== null);
    t('fim anterior ao inicio recusado', erro(function () use ($rc, $id, $q1) { $rc->indisponibilidade($id, $q1, ['tipo' => 'QUEBRA', 'inicio' => '2027-02-10', 'fim' => '2027-02-01', 'motivo' => 'Quebra do motor']); }) !== null);

    echo "\n[alocacao]\n";
    $como($u2); t('sem alocar_recursos nao aloca', erro(function () use ($al, $id, $a1, $e1) { $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPE', 'equipe_id' => $e1, 'quantidade' => 5, 'inicio' => '2027-01-11', 'fim' => '2027-01-20']); }) !== null); $como($u3);
    t('atividade nao liberada nao recebe recursos', strpos((string) erro(function () use ($al, $id, $a2, $e1) { $al->alocar($id, ['atividade_id' => $a2, 'recurso' => 'EQUIPE', 'equipe_id' => $e1, 'quantidade' => 5, 'inicio' => '2027-02-01', 'fim' => '2027-02-10']); }), 'Só atividade liberada') !== false);
    t('periodo invertido e recurso invalido recusados', erro(function () use ($al, $id, $a1, $e1) { $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPE', 'equipe_id' => $e1, 'quantidade' => 5, 'inicio' => '2027-01-20', 'fim' => '2027-01-11']); }) !== null && erro(function () use ($al, $id, $a1) { $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'XX', 'inicio' => '2027-01-11', 'fim' => '2027-01-20']); }) !== null);
    t('quantidade acima do efetivo (12) recusada', strpos((string) erro(function () use ($al, $id, $a1, $e1) { $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPE', 'equipe_id' => $e1, 'quantidade' => 13, 'inicio' => '2027-01-11', 'fim' => '2027-01-20']); }), 'efetivo') !== false);
    $al1 = $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPE', 'equipe_id' => $e1, 'quantidade' => 8, 'inicio' => '2027-01-11', 'fim' => '2027-01-20', 'horas_dia' => '8,5', 'jornada' => '07:30–17:30']);
    t('alocacao de equipe gravada (8 pessoas, 8,5 h/dia, jornada)', (int) $db->table('exe_alocacoes')->where('id', $al1)->value('quantidade') === 8 && abs((float) $db->table('exe_alocacoes')->where('id', $al1)->value('horas_dia') - 8.5) < 0.001);
    t('sobre-alocacao da equipe no periodo recusada (8 + 5 > 12)', strpos((string) erro(function () use ($al, $id, $a1, $e1) { $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPE', 'equipe_id' => $e1, 'quantidade' => 5, 'inicio' => '2027-01-15', 'fim' => '2027-01-25']); }), 'ficaria com 13') !== false);
    t('mesma equipe em periodo sem sobreposicao e aceita', erro(function () use ($al, $id, $a1, $e1) { $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPE', 'equipe_id' => $e1, 'quantidade' => 12, 'inicio' => '2027-01-21', 'fim' => '2027-01-25']); }) === null);
    $al2 = $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPAMENTO', 'equipamento_id' => $q1, 'inicio' => '2027-01-11', 'fim' => '2027-01-15']);
    t('equipamento alocado (quantidade 1)', (int) $db->table('exe_alocacoes')->where('id', $al2)->value('quantidade') === 1);
    t('equipamento nao pode ficar em dois lugares ao mesmo tempo', strpos((string) erro(function () use ($al, $id, $a1, $q1) { $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPAMENTO', 'equipamento_id' => $q1, 'inicio' => '2027-01-14', 'fim' => '2027-01-18']); }), 'já está alocado') !== false);
    $rc->indisponibilidade($id, $q1, ['tipo' => 'MANUTENCAO', 'inicio' => '2027-02-01', 'fim' => '2027-02-10', 'motivo' => 'Revisão geral dos cabos']);
    t('equipamento indisponivel no periodo nao e alocado', strpos((string) erro(function () use ($al, $id, $a1, $q1) { $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPAMENTO', 'equipamento_id' => $q1, 'inicio' => '2027-02-05', 'fim' => '2027-02-08']); }), 'indisponível') !== false);
    $al3 = $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPAMENTO', 'equipamento_id' => $q1, 'inicio' => '2027-01-26', 'fim' => '2027-01-29']); $rc->indisponibilidade($id, $q1, ['tipo' => 'QUEBRA', 'inicio' => '2027-01-28', 'motivo' => 'Quebra do motor de elevação']);
    $ii = (int) $db->table('exe_equip_indisponibilidades')->where('equipamento_id', $q1)->whereNull('fim')->value('id');
    t('indisponibilidade registrada depois de alocacao gera conflito sinalizado', collect($al->listar($id))->firstWhere('id', $al3)->conflito === true && collect($co->detalhe($id)['alocacoes'])->firstWhere('id', $al3)->conflito === true);
    t('encerrar indisponibilidade: data anterior ao inicio recusada e valida aceita', erro(function () use ($rc, $id, $ii) { $rc->encerrarIndisponibilidade($id, $ii, '2027-01-01'); }) !== null && erro(function () use ($rc, $id, $ii) { $rc->encerrarIndisponibilidade($id, $ii, '2027-02-02'); }) === null);
    t('indisponibilidade encerrada nao encerra de novo', erro(function () use ($rc, $id, $ii) { $rc->encerrarIndisponibilidade($id, $ii, '2027-02-03'); }) !== null);
    $db->table('sup_fornecedores')->insert(['fornecedor_cli' => $fA, 'situacao' => 'BLOQUEADO', 'motivo' => 'Teste', 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
    t('equipamento locado de fornecedor bloqueado nao e alocado', strpos((string) erro(function () use ($al, $id, $a1, $q2) { $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPAMENTO', 'equipamento_id' => $q2, 'inicio' => '2027-03-01', 'fim' => '2027-03-05']); }), 'bloqueado') !== false);
    t('equipe terceirizada de fornecedor bloqueado nao e alocada', strpos((string) erro(function () use ($al, $id, $a1, $e2) { $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPE', 'equipe_id' => $e2, 'quantidade' => 2, 'inicio' => '2027-03-01', 'fim' => '2027-03-05']); }), 'bloqueado') !== false);
    $db->table('sup_fornecedores')->where('fornecedor_cli', $fA)->delete();
    t('alocacao com versao antiga recusada', strpos((string) erro(function () use ($al, $id, $al1) { $al->acao($id, $al1, 'cancelar', ['versao' => 9, 'justificativa' => 'Equipe remanejada para outra frente']); }), 'outra pessoa') !== false);
    t('cancelar sem justificativa valida recusado', erro(function () use ($al, $id, $al1) { $al->acao($id, $al1, 'cancelar', ['versao' => 1, 'justificativa' => 'x']); }) !== null);
    $al->acao($id, $al1, 'cancelar', ['versao' => 1, 'justificativa' => 'Equipe remanejada para outra frente']);
    t('cancelada libera a capacidade: 5 pessoas agora cabem no periodo', erro(function () use ($al, $id, $a1, $e1) { $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPE', 'equipe_id' => $e1, 'quantidade' => 5, 'inicio' => '2027-01-15', 'fim' => '2027-01-18']); }) === null);
    $al->acao($id, $al2, 'encerrar', ['versao' => 1, 'fim' => '2027-01-13']);
    t('encerrar define o fim efetivo dentro do periodo', $db->table('exe_alocacoes')->where('id', $al2)->value('situacao') === 'ENCERRADA' && $db->table('exe_alocacoes')->where('id', $al2)->value('fim') === '2027-01-13' && erro(function () use ($al, $id, $al3) { $al->acao($id, $al3, 'encerrar', ['versao' => 1, 'fim' => '2030-01-01']); }) !== null);
    t('alocacao encerrada/cancelada nao muda mais', erro(function () use ($al, $id, $al1) { $al->acao($id, $al1, 'encerrar', ['versao' => 2]); }) !== null);

    echo "\n[desativacao e consulta]\n";
    t('desativar equipe com alocacao ativa recusado', strpos((string) erro(function () use ($rc, $id, $e1) { $rc->ativacao($id, 'equipe', $e1, 'desativar', ['justificativa' => 'Equipe encerrou o contrato']); }), 'alocações ativas') !== false);
    t('efetivo abaixo do alocado recusado (12 alocados)', strpos((string) erro(function () use ($rc, $id, $e1) { $rc->salvarEquipe($id, $e1, ['nome' => 'Armação 01', 'tipo' => 'PROPRIA', 'efetivo' => 4, 'versao' => 2]); }), 'abaixo do já alocado') !== false);
    $db->table('exe_alocacoes')->where('equipe_id', $e2)->delete();
    $rc->ativacao($id, 'equipe', $e2, 'desativar', ['justificativa' => 'Empreiteira dispensada da obra']);
    t('equipe desativada nao recebe alocacao', strpos((string) erro(function () use ($al, $id, $a1, $e2) { $al->alocar($id, ['atividade_id' => $a1, 'recurso' => 'EQUIPE', 'equipe_id' => $e2, 'quantidade' => 2, 'inicio' => '2027-03-01', 'fim' => '2027-03-05']); }), 'inativa') !== false);
    t('desativar sem justificativa recusado e reativar funciona', erro(function () use ($rc, $id, $e1) { $rc->ativacao($id, 'equipe', $e1, 'desativar', ['justificativa' => 'x']); }) !== null && erro(function () use ($rc, $id, $e2) { $rc->ativacao($id, 'equipe', $e2, 'reativar', []); }) === null);
    $d = $co->detalhe($id);
    t('detalhe: equipes, equipamentos, indisponibilidades, alocacoes e contratos/funcionarios para a tela', count($d['equipes']) === 2 && count($d['equipamentos']) === 2 && count($d['indisponibilidades']) === 2 && count($d['alocacoes']) === 5 && isset($d['contratos_ativos'], $d['funcionarios']));
    t('KPIs de recursos', $d['kpis']['equipes_ativas'] === 2 && $d['kpis']['equipamentos_ativos'] === 2 && $d['kpis']['alocacoes_ativas'] === 3 && $d['kpis']['indisponiveis_hoje'] === 0);
    t('busca de fornecedores por nome (minimo 2 letras) e por codigo', count($co->fornecedores($id, 'a')['itens']) === 0 && count($co->fornecedores($id, (string) $fA)['itens']) >= 1 && count($co->fornecedores($id, mb_substr($db->table('cli')->where('Cod', $fA)->value('Razao'), 0, 4))['itens']) >= 1);
    t('trilha de recursos com usuario', $db->table('exe_historicos')->where('emp_id', $id)->whereIn('acao', ['EQUIPE CADASTRADA', 'EQUIPAMENTO CADASTRADO', 'RECURSO ALOCADO', 'ALOCAÇÃO CANCELADA', 'ALOCAÇÃO ENCERRADA', 'EQUIPAMENTO: INDISPONIBILIDADE'])->whereNotNull('usuario')->count() >= 8);
    @file_put_contents(__DIR__ . '/exe3_det.json', json_encode($d + ['permissoes' => array_fill_keys(array_keys(config('execucao.acoes')), true)], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
echo "\nresultado: $ok ok, $f falha(s); exe_equipes=" . $db->table('exe_equipes')->count() . " exe_alocacoes=" . $db->table('exe_alocacoes')->count() . " exe_equipamentos=" . $db->table('exe_equipamentos')->count() . "\n";
