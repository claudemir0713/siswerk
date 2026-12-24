<?php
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
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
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

    echo "\n[elegibilidade]\n";
    $el = $rg->elegiveis($C); $ok_el = array_values(array_filter($el, function ($e) { return !$e['motivo']; }));
    t('recebiveis abertos listados (sinal recebido na reserva fica de fora)', count($el) > 30 && count($el) === count($ok_el), count($el) . ' elegiveis');
    $mens = array_values(array_filter($el, function ($e) { return $e['tipo'] === 'MENSAL'; }));
    $m3 = array_slice(array_column($mens, 'id'), 0, 3); $soma3 = round(array_sum(array_column(array_slice($mens, 0, 3), 'valor')), 2);
    $base = ['contrato_id' => $C, 'tipo' => 'REPARCELAMENTO', 'motivo' => 'Cliente com queda de renda, reparcelar o saldo', 'data_base' => $hoje, 'recebiveis' => $m3, 'n_parcelas' => 6, 'periodicidade' => 1, 'primeiro_vencimento' => date('Y-m-d', strtotime('+2 months')), 'juros_mensal_pct' => '0'];

    echo "\n[validacoes da simulacao]\n";
    t('sem motivo recusado', erro(function () use ($rg, $id, $base) { $rg->criar($id, ['motivo' => 'x'] + $base); }) !== null);
    t('tipo invalido recusado', erro(function () use ($rg, $id, $base) { $rg->criar($id, ['tipo' => 'XYZ'] + $base); }) !== null);
    t('sem parcelas recusado', erro(function () use ($rg, $id, $base) { $rg->criar($id, ['recebiveis' => []] + $base); }) !== null);
    t('parcela inexistente recusada', erro(function () use ($rg, $id, $base) { $rg->criar($id, ['recebiveis' => [999999]] + $base); }) !== null);
    t('numero de parcelas zero recusado', erro(function () use ($rg, $id, $base) { $rg->criar($id, ['n_parcelas' => 0] + $base); }) !== null);
    t('primeiro vencimento anterior a data-base recusado', erro(function () use ($rg, $id, $base) { $rg->criar($id, ['primeiro_vencimento' => date('Y-m-d', strtotime('-5 days'))] + $base); }) !== null);
    t('juros absurdos recusados', erro(function () use ($rg, $id, $base) { $rg->criar($id, ['juros_mensal_pct' => '50'] + $base); }) !== null);

    echo "\n[reparcelamento: simulacao]\n";
    $g1 = $rg->criar($id, $base); $G1 = $db->table('com_renegociacoes')->where('id', $g1)->first(); $cp1 = json_decode($G1->comparativo, true);
    t('simulada, numerada, com hash e alcada RENEGOCIACAO', $G1->situacao === 'SIMULADA' && $G1->numero === 'RNG-' . $id . '-00001' && strlen($G1->hash_simulacao) === 64 && $G1->alcada_tipo === 'RENEGOCIACAO');
    t('sem juros o total depois = total antes', abs((float) $G1->saldo_antes - $soma3) < 0.005 && abs((float) $G1->saldo_depois - $soma3) < 0.005 && (int) $G1->qtd_antes === 3 && (int) $G1->qtd_depois === 6);
    t('comparativo antes x depois', $cp1['antes']['qtd'] === 3 && $cp1['depois']['qtd'] === 6 && abs($cp1['variacao_total']) < 0.005 && $cp1['depois']['prazo_meses'] >= 4);
    t('linhas ANTES e DEPOIS gravadas', $db->table('com_reneg_parcelas')->where('reneg_id', $g1)->where('lado', 'ANTES')->count() === 3 && $db->table('com_reneg_parcelas')->where('reneg_id', $g1)->where('lado', 'DEPOIS')->count() === 6);
    t('nada mudou nos recebiveis ainda', (int) $db->table('com_recebiveis')->where('contrato_id', $C)->count() === $total0 && $db->table('com_recebiveis')->whereIn('id', $m3)->where('situacao', 'ABERTA')->count() === 3);
    t('mesma parcela em outra renegociacao viva recusada', strpos((string) erro(function () use ($rg, $id, $base) { $rg->criar($id, $base); }), 'Já está na renegociação') !== false);
    $rg->salvar($id, $g1, $base + ['versao' => 1]);
    t('refazer simulacao incrementa versao', (int) $db->table('com_renegociacoes')->where('id', $g1)->value('versao') === 2);
    t('versao antiga recusada', strpos((string) erro(function () use ($rg, $id, $g1, $base) { $rg->salvar($id, $g1, $base + ['versao' => 1]); }), 'outra pessoa') !== false);
    $rg->salvar($id, $g1, ['juros_mensal_pct' => '1', 'versao' => 2] + $base); $G1 = $db->table('com_renegociacoes')->where('id', $g1)->first();
    $sd = round((float) $db->table('com_reneg_parcelas')->where('reneg_id', $g1)->where('lado', 'DEPOIS')->sum('valor'), 2);
    t('com juros o total depois bate com a soma das parcelas e supera o antes', abs($sd - (float) $G1->saldo_depois) < 0.005 && $sd > $soma3 && abs((float) $G1->acrescimos - ($sd - $soma3)) < 0.011, 'acrescimos ' . $G1->acrescimos);
    $rg->salvar($id, $g1, ['juros_mensal_pct' => '0', 'versao' => 3] + $base);

    echo "\n[aprovacao por alcada e segregacao]\n";
    t('aplicar sem aprovacao recusado', erro(function () use ($rg, $id, $g1) { $rg->acao($id, $g1, 'aplicar'); }) !== null);
    t('aprovar sem envio recusado', erro(function () use ($rg, $id, $g1) { $rg->acao($id, $g1, 'aprovar', ['justificativa' => 'Aprovando sem enviar']); }) !== null);
    $rg->acao($id, $g1, 'enviar_aprovacao');
    t('aguarda aprovacao e a simulacao nao pode mais ser editada', $db->table('com_renegociacoes')->where('id', $g1)->value('situacao') === 'AGUARDA_APROVACAO' && erro(function () use ($rg, $id, $g1, $base) { $rg->salvar($id, $g1, $base); }) !== null);
    $mid = $central->table('menu')->where('rota', 'com.index')->value('id');
    $central->table('menu_usuario')->insert(['usuarioId' => $u2, 'menuId' => $mid, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['visualizar', 'renegociar', 'aprovar_renegociacao', 'aplicar_renegociacao'] as $ac) { $db->table('com_permissoes')->insert(['usuario_id' => $u2, 'acao' => $ac, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]); }
    Auth::loginUsingId($u2); ComPermissao::limpar();
    t('sem alcada nao aprova', strpos((string) erro(function () use ($rg, $id, $g1) { $rg->acao($id, $g1, 'aprovar', ['justificativa' => 'Tentando aprovar sem alcada']); }), 'alçada') !== false);
    $db->table('com_alcadas')->insert(['usuario_id' => $u2, 'tipo_operacao' => 'RENEGOCIACAO', 'limite' => 1, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    t('alcada menor que o saldo nao basta', erro(function () use ($rg, $id, $g1) { $rg->acao($id, $g1, 'aprovar', ['justificativa' => 'Alcada de R$ 1 nao cobre']); }) !== null);
    $db->table('com_alcadas')->where('usuario_id', $u2)->where('tipo_operacao', 'RENEGOCIACAO')->update(['limite' => 1000000]);
    t('aprovar sem justificativa recusado', erro(function () use ($rg, $id, $g1) { $rg->acao($id, $g1, 'aprovar'); }) !== null);
    $rg->acao($id, $g1, 'aprovar', ['justificativa' => 'Aprovada pela gerencia, cliente adimplente']);
    $G1 = $db->table('com_renegociacoes')->where('id', $g1)->first();
    t('aprovada com decisor, data e justificativa', $G1->situacao === 'APROVADA' && (int) $G1->decidido_por_id === $u2 && $G1->decidido_em && strpos($G1->parecer, 'gerencia') !== false);
    $mens2 = array_slice(array_column(array_slice($mens, 3), 'id'), 0, 2);
    $gs = $rg->criar($id, ['recebiveis' => $mens2, 'n_parcelas' => 3] + $base); $rg->acao($id, $gs, 'enviar_aprovacao');
    t('quem preparou nao aprova a propria (segregacao)', strpos((string) erro(function () use ($rg, $id, $gs) { $rg->acao($id, $gs, 'aprovar', ['justificativa' => 'Aprovando a minha propria']); }), 'segregação') !== false);
    Auth::loginUsingId(1); ComPermissao::limpar();
    $rg->acao($id, $gs, 'recusar', ['motivo' => 'Recusada no teste de segregacao']);
    t('recusa registra motivo e libera as parcelas', $db->table('com_renegociacoes')->where('id', $gs)->value('situacao') === 'RECUSADA' && count(array_filter($rg->elegiveis($C), function ($e) use ($mens2) { return in_array($e['id'], $mens2) && !$e['motivo']; })) === 2);
    t('recusa sem motivo recusada', erro(function () use ($rg, $id, $g1) { $rg->acao($id, $g1, 'recusar', ['motivo' => 'x']); }) !== null);

    echo "\n[termo e aditivo]\n";
    t('anexar termo assinado antes de gerar o termo recusado', strpos((string) erro(function () use ($rg, $id, $g1, $hoje) { $rg->anexarDocumento($id, $g1, 'TERMO_ASSINADO', arq('t.pdf', 'x'), $hoje); }), 'Gere o termo') !== false);
    t('aplicar sem termo recusado', strpos((string) erro(function () use ($rg, $id, $g1) { $rg->acao($id, $g1, 'aplicar'); }), 'Gere o termo') !== false);
    $rg->acao($id, $g1, 'gerar_termo'); $G1 = $db->table('com_renegociacoes')->where('id', $g1)->first();
    $V = $db->table('com_contrato_versoes')->where('contrato_id', $C)->where('tipo', 'ADITIVO')->where('versao', $G1->termo_versao)->first();
    t('aditivo versionado com hash e conteudo das parcelas', $V && $V->hash_sha256 === hash('sha256', $V->conteudo) && $V->hash_sha256 === $G1->termo_hash && strpos($V->conteudo, 'PARCELAS SUBSTITUÍDAS') !== false && strpos($V->conteudo, 'NOVAS CONDIÇÕES') !== false);
    t('termo imutavel: gerar de novo recusado', erro(function () use ($rg, $id, $g1) { $rg->acao($id, $g1, 'gerar_termo'); }) !== null);
    t('aplicar sem termo assinado recusado', strpos((string) erro(function () use ($rg, $id, $g1) { $rg->acao($id, $g1, 'aplicar'); }), 'assinado') !== false);
    t('termo assinado sem data recusado', erro(function () use ($rg, $id, $g1) { $rg->anexarDocumento($id, $g1, 'TERMO_ASSINADO', arq('t.pdf', 'x'), null); }) !== null);
    t('extensao invalida recusada', erro(function () use ($rg, $id, $g1, $hoje) { $rg->anexarDocumento($id, $g1, 'TERMO_ASSINADO', arq('t.exe', 'x'), $hoje); }) !== null);
    $rg->anexarDocumento($id, $g1, 'TERMO_ASSINADO', arq('termo.pdf', 'termo-assinado'), $hoje);
    t('termo assinado com SHA-256', $db->table('com_reneg_documentos')->where('reneg_id', $g1)->where('tipo', 'TERMO_ASSINADO')->value('hash_sha256') === hash('sha256', 'termo-assinado'));

    echo "\n[aplicacao: substituicao controlada e idempotente]\n";
    $fluxoAntes = $db->table('fluxo')->whereIn('N', $db->table('com_recebiveis')->whereIn('id', $m3)->pluck('fluxo_n')->all())->get(['N', 'Valor'])->keyBy('N');
    $x = $rg->acao($id, $g1, 'aplicar');
    $G1 = $db->table('com_renegociacoes')->where('id', $g1)->first();
    t('aplicada com chave de idempotencia', $G1->situacao === 'APLICADA' && $G1->chave_aplicacao === 'RA' . $g1 && $G1->aplicada_em, $x['message']);
    $ant = $db->table('com_recebiveis')->whereIn('id', $m3)->get();
    t('recebiveis antigos preservados como SUBSTITUIDA e ligados a renegociacao', $ant->count() === 3 && $ant->every(function ($r) use ($g1) { return $r->situacao === 'SUBSTITUIDA' && (int) $r->substituido_por === $g1; }));
    t('nenhum recebivel apagado: 3 antigos + 6 novos', (int) $db->table('com_recebiveis')->where('contrato_id', $C)->count() === $total0 + 6);
    $novos = $db->table('com_recebiveis')->where('reneg_id', $g1)->orderBy('ordem')->get();
    t('novos recebiveis com chave R{reneg}-{n}, tipo RENEGOCIADA e titulo no financeiro', $novos->count() === 6 && $novos[0]->chave === 'R' . $g1 . '-1' && $novos[0]->tipo === 'RENEGOCIADA' && $novos->every(function ($r) use ($db) { $f = $db->table('fluxo')->where('N', $r->fluxo_n)->first(); return $f && $f->Doc === 'Em Aberto' && abs((float) $f->Valor - (float) $r->valor_original) < 0.005 && $f->Tipo === 'CRÉDITO'; }));
    t('titulos antigos neutralizados (Valor 0, Doc Renegociado), nao apagados', $fluxoAntes->every(function ($f, $n) use ($db) { $a = $db->table('fluxo')->where('N', $n)->first(); return $a && (float) $a->Valor === 0.0 && $a->Doc === 'Renegociado'; }));
    t('fotografia do titulo antigo guardada para restauracao', $db->table('com_reneg_parcelas')->where('reneg_id', $g1)->where('lado', 'ANTES')->whereNotNull('fluxo_anterior')->count() === 3);
    $somaAb = round((float) $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', 'ABERTA')->sum('valor_original'), 2);
    $y = $rg->acao($id, $g1, 'aplicar');
    t('aplicar de novo e idempotente (nada muda)', !empty($y['ja_aplicada']) && (int) $db->table('com_recebiveis')->where('contrato_id', $C)->count() === $total0 + 6 && round((float) $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', 'ABERTA')->sum('valor_original'), 2) === $somaAb);
    t('conferencia do contrato sem divergencias', app(ComRecebivelService::class)->conferir($C) === [], implode(' | ', app(ComRecebivelService::class)->conferir($C)));
    t('parcelas ja renegociadas nao entram em nova renegociacao', erro(function () use ($rg, $id, $base, $m3) { $rg->criar($id, ['recebiveis' => $m3] + $base); }) !== null);
    t('cancelar renegociacao aplicada recusado', erro(function () use ($rg, $id, $g1) { $rg->acao($id, $g1, 'cancelar', ['motivo' => 'Tentando cancelar aplicada']); }) !== null);

    echo "\n[antecipacao]\n";
    $mens3 = array_values(array_filter($rg->elegiveis($C), function ($e) { return $e['tipo'] === 'MENSAL' && !$e['motivo']; })); $a3 = array_slice(array_column($mens3, 'id'), 0, 3); $soma_a = round(array_sum(array_column(array_slice($mens3, 0, 3), 'valor')), 2);
    $ba = ['contrato_id' => $C, 'tipo' => 'ANTECIPACAO', 'motivo' => 'Cliente recebeu recurso e quer antecipar parcelas', 'data_base' => $hoje, 'recebiveis' => $a3, 'data_pagamento' => date('Y-m-d', strtotime('+1 day')), 'taxa_desconto_pct' => '1'];
    t('taxa de desconto zero recusada', erro(function () use ($rg, $id, $ba) { $rg->criar($id, ['taxa_desconto_pct' => '0'] + $ba); }) !== null);
    t('parcela vencida ate a data do pagamento nao antecipa', erro(function () use ($rg, $id, $ba) { $rg->criar($id, ['data_pagamento' => date('Y-m-d', strtotime('+20 years'))] + $ba); }) !== null);
    $ga = $rg->criar($id, $ba); $GA = $db->table('com_renegociacoes')->where('id', $ga)->first();
    t('antecipacao: uma parcela com valor presente menor e desconto = diferenca', (int) $GA->qtd_depois === 1 && (float) $GA->saldo_depois < $soma_a && abs((float) $GA->desconto - ($soma_a - (float) $GA->saldo_depois)) < 0.005 && $GA->alcada_tipo === 'ANTECIPACAO' && abs((float) $GA->alcada_valor - (float) $GA->desconto) < 0.005, 'desconto ' . $GA->desconto);
    $fn = $db->table('com_recebiveis')->where('id', $a3[0])->value('fluxo_n'); $db->table('fluxo')->where('N', $fn)->update(['DataPagto' => $hoje]);
    t('titulo baixado no financeiro invalida a simulacao', strpos((string) erro(function () use ($rg, $id, $ga) { $rg->acao($id, $ga, 'enviar_aprovacao'); }), 'desatualizada') !== false);
    t('titulo baixado deixa de ser elegivel', count(array_filter($rg->elegiveis($C), function ($e) use ($a3) { return $e['id'] === $a3[0] && $e['motivo']; })) === 1);
    $db->table('fluxo')->where('N', $fn)->update(['DataPagto' => null]);
    $rg->acao($id, $ga, 'cancelar', ['motivo' => 'Teste de cancelamento antes da aprovacao']);
    t('cancelada e parcelas liberadas', $db->table('com_renegociacoes')->where('id', $ga)->value('situacao') === 'CANCELADA' && count(array_filter($rg->elegiveis($C), function ($e) use ($a3) { return in_array($e['id'], $a3) && !$e['motivo']; })) === 3);
    $ga = $rg->criar($id, $ba); $rg->acao($id, $ga, 'enviar_aprovacao'); $rg->acao($id, $ga, 'aprovar', ['justificativa' => 'Antecipacao com desconto padrao aprovada']); $rg->acao($id, $ga, 'gerar_termo');
    $rg->anexarDocumento($id, $ga, 'TERMO_ASSINADO', arq('ta.pdf', 'ta'), $hoje); $rg->acao($id, $ga, 'aplicar'); $GA = $db->table('com_renegociacoes')->where('id', $ga)->first();
    $nv = $db->table('com_recebiveis')->where('reneg_id', $ga)->first();
    t('antecipacao aplicada: parcela unica ANTECIPACAO na data do pagamento', $GA->situacao === 'APLICADA' && $nv->tipo === 'ANTECIPACAO' && $nv->vencimento === $ba['data_pagamento'] && abs((float) $nv->valor_original - (float) $GA->saldo_depois) < 0.005);

    echo "\n[carencia]\n";
    $mens4 = array_values(array_filter($rg->elegiveis($C), function ($e) { return $e['tipo'] === 'MENSAL' && !$e['motivo']; })); $c2 = array_slice($mens4, 0, 2);
    $bc = ['contrato_id' => $C, 'tipo' => 'CARENCIA', 'motivo' => 'Carencia de 3 meses por obra no imovel do cliente', 'data_base' => $hoje, 'recebiveis' => array_column($c2, 'id'), 'meses' => 3, 'juros_carencia_pct' => '1'];
    t('carencia zero recusada', erro(function () use ($rg, $id, $bc) { $rg->criar($id, ['meses' => 0] + $bc); }) !== null);
    $gc = $rg->criar($id, $bc); $GC = $db->table('com_renegociacoes')->where('id', $gc)->first(); $dp = $db->table('com_reneg_parcelas')->where('reneg_id', $gc)->where('lado', 'DEPOIS')->orderBy('ordem')->get();
    $esp0 = date('Y-m-d', strtotime($c2[0]['vencimento'] . ' +3 months'));
    t('carencia adia 3 meses e cobra juros simples', (int) $GC->qtd_depois === 2 && substr($dp[0]->vencimento, 0, 7) === substr($esp0, 0, 7) && abs((float) $dp[0]->valor - round($c2[0]['valor'] * 1.03, 2)) < 0.011 && abs((float) $GC->acrescimos - ((float) $GC->saldo_depois - (float) $GC->saldo_antes)) < 0.011);
    $rg->acao($id, $gc, 'enviar_aprovacao'); $rg->acao($id, $gc, 'aprovar', ['justificativa' => 'Carencia aprovada com juros de 1% a.m.']); $rg->acao($id, $gc, 'gerar_termo');
    $rg->anexarDocumento($id, $gc, 'TERMO_ASSINADO', arq('tc.pdf', 'tc'), $hoje); $rg->acao($id, $gc, 'aplicar');
    $nc = $db->table('com_recebiveis')->where('reneg_id', $gc)->orderBy('ordem')->get();
    t('carencia aplicada: parcelas novas do mesmo tipo e indice', $nc->count() === 2 && $nc[0]->tipo === 'MENSAL' && $nc[0]->indice === $db->table('com_recebiveis')->where('id', $c2[0]['id'])->value('indice'));

    echo "\n[quitacao com desconto]\n";
    $bq = ['contrato_id' => $C, 'tipo' => 'QUITACAO', 'motivo' => 'Cliente quer quitar o saldo devedor com recurso proprio', 'data_base' => $hoje, 'data_pagamento' => date('Y-m-d', strtotime('+1 day')), 'desconto_pct' => '5'];
    t('desconto de 100% recusado', erro(function () use ($rg, $id, $bq) { $rg->criar($id, ['desconto_pct' => '100'] + $bq); }) !== null);
    $gq0 = $rg->criar($id, $bq); $GQ = $db->table('com_renegociacoes')->where('id', $gq0)->first();
    $abertas = $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', 'ABERTA')->where('tipo', '<>', 'PERMUTA')->count();
    t('quitacao abrange todo o saldo aberto e desconto de 5% com alcada em %', (int) $GQ->qtd_antes === $abertas && (float) $GQ->desconto > 0 && abs((float) $GQ->desconto - round((float) $GQ->saldo_antes * 0.05, 2)) < 0.011 && $GQ->alcada_tipo === 'QUITACAO' && abs((float) $GQ->alcada_valor - 5) < 0.001 && (int) $GQ->qtd_depois === 1, 'antes ' . $GQ->qtd_antes . ' desconto ' . $GQ->desconto);
    $um = array_column(array_values(array_filter($rg->elegiveis($C, $gq0), function ($e) { return !$e['motivo']; })), 'id')[0];
    $rg->acao($id, $gq0, 'cancelar', ['motivo' => 'Cancelando para testar bloqueio de quitacao parcial']);
    $gr = $rg->criar($id, ['tipo' => 'REPARCELAMENTO', 'recebiveis' => [$um], 'n_parcelas' => 2] + $base);
    t('quitacao com parcela retida em outra renegociacao recusada', strpos((string) erro(function () use ($rg, $id, $bq) { $rg->criar($id, $bq); }), 'não podem ser renegociadas') !== false);
    $rg->acao($id, $gr, 'cancelar', ['motivo' => 'Cancelando o reparcelamento de teste']);
    $gq = $rg->criar($id, $bq); $rg->acao($id, $gq, 'enviar_aprovacao'); $rg->acao($id, $gq, 'aprovar', ['justificativa' => 'Quitacao com 5% de desconto aprovada pela diretoria']); $rg->acao($id, $gq, 'gerar_termo');
    $rg->anexarDocumento($id, $gq, 'TERMO_ASSINADO', arq('tq.pdf', 'tq'), $hoje); $rg->acao($id, $gq, 'aplicar'); $GQ = $db->table('com_renegociacoes')->where('id', $gq)->first();
    $rest = $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', 'ABERTA')->where('tipo', '<>', 'PERMUTA')->get();
    t('quitacao aplicada: resta uma unica parcela QUITACAO com o valor com desconto', $GQ->situacao === 'APLICADA' && $rest->count() === 1 && $rest[0]->tipo === 'QUITACAO' && abs((float) $rest[0]->valor_original - (float) $GQ->saldo_depois) < 0.005);
    t('conferencia final do contrato sem divergencias', app(ComRecebivelService::class)->conferir($C) === [], implode(' | ', app(ComRecebivelService::class)->conferir($C)));
    t('contrato e preco intactos (so versao sobe)', (float) $db->table('com_contratos')->where('id', $C)->value('preco') > 0 && (int) $db->table('com_contratos')->where('id', $C)->value('versao') >= 4);

    echo "\n[auditoria e consulta]\n";
    t('historico completo da renegociacao aplicada', $db->table('com_historicos')->where('entidade', 'RENEGOCIACAO')->where('entidade_id', $g1)->count() >= 8, $db->table('com_historicos')->where('entidade', 'RENEGOCIACAO')->where('entidade_id', $g1)->count() . ' registros');
    t('historico guarda usuario e justificativa da decisao', $db->table('com_historicos')->where('entidade', 'RENEGOCIACAO')->where('entidade_id', $g1)->where('acao', 'RENEGOCIAÇÃO: APROVADA')->whereNotNull('justificativa')->whereNotNull('usuario')->exists());
    $dd = $co->detalhe($id);
    t('detalhe traz renegociacoes, elegiveis e KPI', count($dd['renegociacoes']) >= 5 && isset($dd['reneg_elegiveis'][$C]) && isset($dd['kpis']['renegociacoes_andamento']) && is_array($dd['renegociacoes'][0]->antes));
    file_put_contents(__DIR__ . '/com7_det.json', json_encode($dd, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    $db->table('com_contratos')->where('id', $C)->update(['situacao' => 'CANCELADO']);
    t('contrato nao ativo nao renegocia', strpos((string) erro(function () use ($rg, $id, $base) { $rg->criar($id, $base); }), 'ativos') !== false);
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
$limpoF = $db->table('fluxo')->where('N', '>', $maxFluxo)->where(function ($w) { $w->where('Obs', 'like', 'Receita venda Apto%contrato CTR-%')->orWhere('Obs', 'like', 'RENEGOCIADO RNG-%'); })->delete();
$limpoC = $db->table('cli')->where('N', '>', $maxCli)->where('Cod', '>', $maxCod)->where('Nome', 'like', '%Teste%')->delete();
$ap = 0; foreach (array_diff($disco->exists('empreendimentos/financeiro/' . $id) ? $disco->allFiles('empreendimentos/financeiro/' . $id) : [], $antesR) as $n) { $disco->delete($n); $ap++; }
echo "\nresultado: $ok ok, $f falha(s); limpeza: fluxo=$limpoF cli=$limpoC arquivos=$ap; com_renegociacoes=" . $db->table('com_renegociacoes')->count() . " fluxo>max=" . $db->table('fluxo')->where('N', '>', $maxFluxo)->count() . "\n";
