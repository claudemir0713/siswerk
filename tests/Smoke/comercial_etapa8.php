<?php
// Comercial etapa 8: contratos, assinaturas, ativacao, recebiveis idempotentes. Tabelas InnoDB em transacao desfeita; fluxo/cli (MyISAM) limpos manualmente.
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
    foreach ($db->table('com_aprovacoes')->where('entidade_id', $p)->where('situacao', 'PENDENTE')->get() as $ap) { $pr->decidir($id, $ap->id, 'aprovar', 'Aprovada para o teste da etapa 8'); }
    $r1 = $rs->criar($id, ['proposta_id' => $p, 'sinal_previsto' => '5000']); $rs->registrarSinal($id, $r1, ['valor' => '5000', 'forma' => 'PIX']); $rs->iniciarAnalise($id, $r1);
    foreach (['IDENTIFICACAO', 'COMPROVANTE_RESIDENCIA', 'COMPROVANTE_RENDA', 'ESTADO_CIVIL'] as $tp) { $rs->anexarDocumento($id, $r1, $tp, arq($tp . '.pdf', $tp)); }
    $rs->decidirAnalise($id, $r1, 'aprovar', 'Cadastro conferido, renda compativel com o fluxo');
    $C = $ct->criar($id, $r1, []); $ct->gerarMinuta($id, $C); $ct->enviarAssinatura($id, $C);
    foreach ($db->table('com_contrato_assinaturas')->where('contrato_id', $C)->get() as $as) { $ct->registrarAssinatura($id, $as->id, null, arq('ass' . $as->id . '.pdf', 'ass-' . $as->id)); }
    $ct->ativar($id, $C);
    $hoje = date('Y-m-d');
    $cart = new App\Services\Comercial\ComCarteiraService(); $cms = new App\Services\Comercial\ComComissaoService(); $rel = new App\Services\Comercial\ComRelatorioService(); $aud = new App\Services\Comercial\ComAuditoriaService();

    echo "\n[carteira]\n";
    $c0 = $cart->carteira($id); $L0 = $c0['contratos'][0];
    t('carteira lista o contrato ativo com saldo, recebido (sinal) e nada vencido', count($c0['contratos']) === 1 && $L0['contrato_numero'] && $L0['saldo'] > 0 && abs($L0['recebido'] - 5000) < 0.01 && $L0['vencido'] == 0 && $L0['cliente'] === 'Maria Compradora Teste', 'saldo ' . $L0['saldo']);
    t('total financeiro = recebido + saldo', abs($L0['total'] - $L0['recebido'] - $L0['saldo']) < 0.02 && abs($L0['total'] - (float) $db->table('com_contratos')->where('id', $C)->value('preco')) < 0.02);
    $m = $db->table('com_recebiveis')->where('contrato_id', $C)->where('tipo', 'MENSAL')->orderBy('ordem')->limit(3)->get();
    $db->table('com_recebiveis')->where('id', $m[0]->id)->update(['vencimento' => date('Y-m-d', strtotime('-40 days'))]);
    $db->table('com_recebiveis')->where('id', $m[1]->id)->update(['vencimento' => date('Y-m-d', strtotime('-100 days'))]);
    $c1 = $cart->carteira($id); $L1 = $c1['contratos'][0];
    t('aging: 40 dias cai na faixa 31-60 e 100 dias na faixa acima de 90', abs($L1['aging'][1] - (float) $m[0]->valor_original) < 0.01 && abs($L1['aging'][3] - (float) $m[1]->valor_original) < 0.01 && abs($L1['vencido'] - ($m[0]->valor_original + $m[1]->valor_original)) < 0.01 && $L1['inadimplencia_pct'] > 0);
    t('totais da carteira batem com a soma dos contratos', abs($c1['totais']['vencido'] - $L1['vencido']) < 0.01 && abs(array_sum($c1['aging']) - $c1['totais']['vencido']) < 0.01);
    // baixa no financeiro
    foreach ([$m[0], $m[1]] as $x) { $db->table('fluxo')->where('N', $x->fluxo_n)->update(['DataPagto' => $hoje, 'ValorPagto' => (float) $x->valor_original]); }
    $s1 = $cart->sincronizar($id);
    $mm = $db->table('com_recebiveis')->whereIn('id', [$m[0]->id, $m[1]->id])->get();
    t('sincronizacao traz a baixa do financeiro (RECEBIDA, valor e data)', $s1['baixados'] === 2 && $mm->every(function ($r) use ($hoje) { return $r->situacao === 'RECEBIDA' && abs((float) $r->valor_recebido - (float) $r->valor_original) < 0.005 && $r->data_baixa === $hoje; }), $s1['message']);
    $s2 = $cart->sincronizar($id);
    t('sincronizar de novo e idempotente', $s2['baixados'] === 0);
    $c2 = $cart->carteira($id); $L2 = $c2['contratos'][0];
    t('depois da baixa nao ha vencido e o recebido subiu', $L2['vencido'] == 0 && abs($L2['recebido'] - (5000 + $m[0]->valor_original + $m[1]->valor_original)) < 0.01);
    t('recebivel baixado deixa de ser elegivel a renegociacao', count(array_filter((new App\Services\Comercial\ComRenegociacaoService())->elegiveis($C), function ($e) use ($m) { return $e['id'] === (int) $m[0]->id; })) === 0);
    t('trilha registra a sincronizacao', $db->table('com_historicos')->where('entidade', 'CARTEIRA')->where('acao', 'like', '%SINCRONIZADAS%')->exists());

    echo "\n[comissao: rateio e liberacao]\n";
    $cm = $db->table('com_comissoes')->where('contrato_id', $C)->first(); $pos = $cms->posicao($cm);
    t('previsao = preco x percentual e liberacao proporcional ao recebido', abs($pos['previsto'] - round((float) $cm->base_valor * (float) $cm->percentual / 100, 2)) < 0.01 && abs($pos['liberado'] - round($pos['previsto'] * $pos['recebido'] / $pos['total_financeiro'], 2)) < 0.02 && $pos['liberado'] > 0 && $pos['liberado'] < $pos['previsto'], 'previsto ' . $pos['previsto'] . ' liberado ' . $pos['liberado']);
    t('sem beneficiarios nao ha o que pagar', strpos((string) erro(function () use ($cms, $id, $C) { $cms->solicitar($id, $C, ['beneficiario_id' => 1, 'valor' => '10']); }), 'beneficiário') !== false);
    t('rateio que nao soma 100% recusado', strpos((string) erro(function () use ($cms, $id, $C) { $cms->beneficiarios($id, $C, [['tipo' => 'CORRETOR', 'nome' => 'Joao', 'percentual' => '60'], ['tipo' => 'IMOBILIARIA', 'nome' => 'Imob', 'percentual' => '30']]); }), '100%') !== false);
    t('tipo de beneficiario invalido recusado', erro(function () use ($cms, $id, $C) { $cms->beneficiarios($id, $C, [['tipo' => 'XX', 'nome' => 'Joao', 'percentual' => '100']]); }) !== null);
    $cms->beneficiarios($id, $C, [['tipo' => 'CORRETOR', 'nome' => 'Joao Corretor', 'documento' => '123', 'percentual' => '60'], ['tipo' => 'IMOBILIARIA', 'nome' => 'Imobiliaria Teste', 'percentual' => '40']]);
    $pos = $cms->posicao($cm); $bj = $pos['beneficiarios'][0]; $bi = $pos['beneficiarios'][1];
    t('rateio 60/40 reparte exatamente o liberado', abs($bj['liberado'] + $bi['liberado'] - $pos['liberado']) < 0.005 && abs($bj['liberado'] - round($pos['liberado'] * 0.6, 2)) < 0.011 && $bj['disponivel'] == $bj['liberado']);

    echo "\n[comissao: pagamento com aprovacao e estorno]\n";
    t('valor acima do liberado recusado', strpos((string) erro(function () use ($cms, $id, $C, $bj) { $cms->solicitar($id, $C, ['beneficiario_id' => $bj['id'], 'valor' => (string) ($bj['disponivel'] + 1)]); }), 'excede') !== false);
    t('valor zero recusado', erro(function () use ($cms, $id, $C, $bj) { $cms->solicitar($id, $C, ['beneficiario_id' => $bj['id'], 'valor' => '0']); }) !== null);
    $v1 = round($bj['disponivel'] / 2, 2);
    $pg1 = $cms->solicitar($id, $C, ['beneficiario_id' => $bj['id'], 'valor' => (string) $v1]);
    $pos = $cms->posicao($cm); $bj2 = $pos['beneficiarios'][0];
    t('pagamento solicitado reserva o valor (disponivel cai)', abs($bj2['reservado'] - $v1) < 0.005 && abs($bj2['disponivel'] - ($bj['disponivel'] - $v1)) < 0.011);
    t('segunda solicitacao acima do que sobrou recusada', erro(function () use ($cms, $id, $C, $bj, $v1) { $cms->solicitar($id, $C, ['beneficiario_id' => $bj['id'], 'valor' => (string) ($bj['disponivel'] - $v1 + 1)]); }) !== null);
    t('pagar sem aprovar recusado', erro(function () use ($cms, $id, $pg1, $hoje) { $cms->acaoPagamento($id, $pg1, 'pagar', ['pago_em' => $hoje, 'forma' => 'PIX', 'referencia' => 'E2E123']); }) !== null);
    // usuario sem alcada/aprovacao e segregacao
    $mid = $central->table('menu')->where('rota', 'com.index')->value('id');
    $central->table('menu_usuario')->insert(['usuarioId' => $u2, 'menuId' => $mid, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['visualizar', 'comissionar', 'aprovar_comissao'] as $ac) { $db->table('com_permissoes')->insert(['usuario_id' => $u2, 'acao' => $ac, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]); }
    Auth::loginUsingId($u2); ComPermissao::limpar();
    $pg2 = $cms->solicitar($id, $C, ['beneficiario_id' => $bi['id'], 'valor' => (string) round($bi['disponivel'] / 2, 2)]);
    t('quem solicitou nao aprova o proprio pagamento (segregacao)', strpos((string) erro(function () use ($cms, $id, $pg2) { $cms->acaoPagamento($id, $pg2, 'aprovar'); }), 'segregação') !== false);
    t('sem permissao de pagar recusado', erro(function () use ($cms, $id, $pg1, $hoje) { $cms->acaoPagamento($id, $pg1, 'pagar', ['pago_em' => $hoje, 'forma' => 'PIX', 'referencia' => 'E2E123']); }) !== null);
    t('relatorio CSV sem permissao recusado', erro(function () use ($rel, $id) { $rel->gerar($id, 'VENDAS', [], 'CSV'); }) !== null);
    t('auditoria sem permissao recusada', erro(function () use ($aud, $id) { $aud->conferir($id); }) !== null);
    Auth::loginUsingId(1); ComPermissao::limpar();
    $cms->acaoPagamento($id, $pg1, 'aprovar'); $cms->acaoPagamento($id, $pg2, 'aprovar');
    t('aprovado por quem tem a funcao', $db->table('com_comissao_pagamentos')->where('id', $pg1)->value('situacao') === 'APROVADO' && $db->table('com_comissao_pagamentos')->where('id', $pg1)->value('aprovado_por_id') == 1);
    t('pagar sem referencia recusado', erro(function () use ($cms, $id, $pg1, $hoje) { $cms->acaoPagamento($id, $pg1, 'pagar', ['pago_em' => $hoje, 'forma' => 'PIX', 'referencia' => '']); }) !== null);
    t('pagar com data futura recusado', erro(function () use ($cms, $id, $pg1) { $cms->acaoPagamento($id, $pg1, 'pagar', ['pago_em' => date('Y-m-d', strtotime('+2 days')), 'forma' => 'PIX', 'referencia' => 'E2E123']); }) !== null);
    $cms->acaoPagamento($id, $pg1, 'pagar', ['pago_em' => $hoje, 'forma' => 'PIX', 'referencia' => 'E2E123']);
    $P1 = $db->table('com_comissao_pagamentos')->where('id', $pg1)->first(); $pos = $cms->posicao($cm);
    t('pago com data, forma, referencia e quem pagou', $P1->situacao === 'PAGO' && $P1->pago_em === $hoje && $P1->forma === 'PIX' && $P1->referencia === 'E2E123' && $P1->pago_por && abs($pos['beneficiarios'][0]['pago'] - $v1) < 0.005);
    t('pagar de novo recusado', erro(function () use ($cms, $id, $pg1, $hoje) { $cms->acaoPagamento($id, $pg1, 'pagar', ['pago_em' => $hoje, 'forma' => 'PIX', 'referencia' => 'E2E123']); }) !== null);
    t('rateio nao pode mais mudar com pagamento existente', strpos((string) erro(function () use ($cms, $id, $C) { $cms->beneficiarios($id, $C, [['tipo' => 'CORRETOR', 'nome' => 'Outro', 'percentual' => '100']]); }), 'pagamento') !== false);
    t('cancelar sem motivo recusado', erro(function () use ($cms, $id, $pg2) { $cms->acaoPagamento($id, $pg2, 'cancelar', ['motivo' => 'x']); }) !== null);
    $cms->acaoPagamento($id, $pg2, 'cancelar', ['motivo' => 'Cancelado no teste de comissao da imobiliaria']);
    t('cancelado libera o valor reservado', abs($cms->posicao($cm)['beneficiarios'][1]['reservado']) < 0.005);
    t('estorno sem motivo recusado', erro(function () use ($cms, $id, $pg1) { $cms->acaoPagamento($id, $pg1, 'estornar', ['motivo' => 'x']); }) !== null);
    $cms->acaoPagamento($id, $pg1, 'estornar', ['motivo' => 'Pagamento feito em duplicidade ao corretor']);
    $pos = $cms->posicao($cm);
    t('estorno devolve o valor (pago liquido zero) e o original permanece', abs($pos['beneficiarios'][0]['pago']) < 0.005 && $db->table('com_comissao_pagamentos')->where('id', $pg1)->value('situacao') === 'PAGO' && $db->table('com_comissao_pagamentos')->where('estorno_de', $pg1)->where('tipo', 'ESTORNO')->exists());
    t('estornar duas vezes recusado', erro(function () use ($cms, $id, $pg1) { $cms->acaoPagamento($id, $pg1, 'estornar', ['motivo' => 'Segundo estorno do mesmo pagamento']); }) !== null);
    t('depois do estorno pode pagar de novo o valor disponivel', is_int($cms->solicitar($id, $C, ['beneficiario_id' => $bj['id'], 'valor' => (string) $bj['disponivel']])));

    echo "\n[comissao: recalculo por renegociacao]\n";
    t('recalcular sem justificativa recusado', erro(function () use ($cms, $id, $C) { $cms->recalcular($id, $C, 'x'); }) !== null);
    $cm = $db->table('com_comissoes')->where('contrato_id', $C)->first(); $prevAnt = (float) $cm->valor_previsto;
    $db->table('com_renegociacoes')->insert(['numero' => 'RNG-TESTE-8', 'emp_id' => $id, 'contrato_id' => $C, 'tipo' => 'QUITACAO', 'situacao' => 'APLICADA', 'data_base' => $hoje, 'parametros' => '{}', 'saldo_antes' => 100000, 'saldo_depois' => 90000, 'desconto' => 10000, 'created_at' => now(), 'updated_at' => now()]);
    $rc = $cms->recalcular($id, $C, 'Desconto de quitacao concedido na renegociacao');
    $cm = $db->table('com_comissoes')->where('contrato_id', $C)->first();
    t('recalculo desconta o abatimento da renegociacao aplicada', abs((float) $cm->base_valor - ((float) $cm->base_original - 10000)) < 0.01 && abs((float) $cm->valor_previsto - round((float) $cm->base_valor * (float) $cm->percentual / 100, 2)) < 0.01 && (float) $cm->valor_previsto < $prevAnt && (int) $cm->versao > 1, $rc['message']);
    t('recalcular de novo nao muda nada', strpos($cms->recalcular($id, $C, 'Conferindo novamente o recalculo')['message'], 'Nada a recalcular') !== false);
    $db->table('com_renegociacoes')->where('numero', 'RNG-TESTE-8')->update(['desconto' => 9999999]);
    t('previsao abaixo do ja pago bloqueia o recalculo', strpos((string) erro(function () use ($cms, $id, $C) { $db = DB::connection('financeiro'); $x = $db->table('com_comissao_pagamentos')->where('tipo', 'PAGAMENTO')->first(); $db->table('com_comissao_pagamentos')->where('id', $x->id)->update(['situacao' => 'PAGO', 'pago_em' => date('Y-m-d'), 'forma' => 'PIX', 'referencia' => 'FORCADO']); $cms->recalcular($id, $C, 'Teste com desconto absurdo de renegociacao'); }), 'abaixo do que já foi pago') !== false);
    $db->table('com_renegociacoes')->where('numero', 'RNG-TESTE-8')->update(['desconto' => 10000]);
    $db->table('com_comissao_pagamentos')->where('referencia', 'FORCADO')->update(['situacao' => 'CANCELADO']);

    echo "\n[relatorios]\n";
    foreach (array_keys(config('comercial.relatorios')) as $tp) { $r = $rel->gerar($id, $tp, []); t("relatorio $tp gera colunas e hash", count($r['colunas']) >= 3 && is_array($r['linhas']) && strlen($r['hash']) === 64 && $r['titulo'], count($r['linhas']) . ' linha(s)'); }
    $rv = $rel->gerar($id, 'VENDAS', []);
    t('vendas traz o contrato ativo com cliente, preco e totais', count($rv['linhas']) === 1 && $rv['linhas'][0]['cliente'] === 'Maria Compradora Teste' && abs($rv['totais']['preco'] - $rv['linhas'][0]['preco']) < 0.005);
    $rcm = $rel->gerar($id, 'COMISSOES', []);
    t('relatorio de comissoes confere com a posicao', abs($rcm['linhas'][0]['previsto'] - (float) $cm->valor_previsto) < 0.01 && $rcm['linhas'][0]['liberado'] >= 0);
    t('periodo invertido recusado', erro(function () use ($rel, $id) { $rel->gerar($id, 'VENDAS', ['de' => '2026-12-31', 'ate' => '2026-01-01']); }) !== null);
    t('tipo de relatorio invalido recusado', erro(function () use ($rel, $id) { $rel->gerar($id, 'XYZ', []); }) !== null);
    t('filtro de periodo sem vendas devolve vazio', count($rel->gerar($id, 'VENDAS', ['de' => '2000-01-01', 'ate' => '2000-01-31'])['linhas']) === 0);
    $csv = $rel->csv($rv);
    t('CSV com BOM, separador ; e valores em formato brasileiro', substr($csv, 0, 3) === "\xEF\xBB\xBF" && strpos($csv, '"Contrato";"Unidade"') !== false && strpos($csv, 'TOTAL') !== false && preg_match('/\d+,\d{2}/', $csv));
    $rvx = ['colunas' => [['a', 'Campo', 'txt']], 'linhas' => [['a' => '=1+1'], ['a' => 'diz "oi"']], 'totais' => []];
    $cx = $rel->csv($rvx);
    t('CSV neutraliza formula e escapa aspas', strpos($cx, "\"'=1+1\"") !== false && strpos($cx, '"diz ""oi"""') !== false);
    $rel->gerar($id, 'ESTOQUE', [], 'CSV');
    t('execucoes de relatorio ficam registradas (tela e CSV, com usuario e hash)', $db->table('com_relatorio_execucoes')->where('emp_id', $id)->count() >= 12 && $db->table('com_relatorio_execucoes')->where('formato', 'CSV')->whereNotNull('usuario')->whereNotNull('hash_sha256')->exists());
    $ra = $rel->gerar($id, 'AUDITORIA', ['entidade' => 'COMISSAO']);
    t('relatorio de auditoria respeita o filtro de entidade', count($ra['linhas']) > 5 && count(array_filter($ra['linhas'], function ($l) { return $l['entidade'] !== 'COMISSAO'; })) === 0);

    echo "\n[auditoria: trilha e conferencia de integridade]\n";
    $cs = $aud->consultar($id, ['entidade' => 'COMISSAO']);
    t('consulta da trilha filtra por entidade e devolve a lista de entidades', count($cs['itens']) > 5 && in_array('CARTEIRA', $cs['entidades'], true) && in_array('COMISSAO', $cs['entidades'], true));
    t('filtro de usuario e acao', count($aud->consultar($id, ['acao' => 'ESTORNADO'])['itens']) === 1);
    t('data de filtro invalida recusada', erro(function () use ($aud, $id) { $aud->consultar($id, ['de' => '31/12/2026']); }) !== null);
    $cf = $aud->conferir($id);
    $semAprov = array_filter($cf['problemas'], function ($x) { return $x['area'] !== 'Comissões' && $x['area'] !== 'Renegociações'; });
    t('conferencia: contrato, minuta, arquivos e recebiveis integros', $cf['verificacoes'] > 10 && $cf['arquivos'] >= 5 && count($semAprov) === 0, json_encode(array_values($cf['problemas']), JSON_UNESCAPED_UNICODE));
    t('conferencia aponta a renegociacao fabricada (aplicada sem termo e sem recebiveis)', count(array_filter($cf['problemas'], function ($x) { return $x['area'] === 'Renegociações'; })) >= 1);
    $db->table('com_renegociacoes')->where('numero', 'RNG-TESTE-8')->delete();
    $v = $db->table('com_contrato_versoes')->where('contrato_id', $C)->first();
    $db->table('com_contrato_versoes')->where('contrato_id', $C)->where('versao', $v->versao)->where('tipo', $v->tipo)->update(['conteudo' => $v->conteudo . ' ADULTERADO']);
    $as = $db->table('com_contrato_assinaturas')->where('contrato_id', $C)->whereNotNull('caminho')->first(); Storage::disk('local')->put($as->caminho, 'conteudo trocado');
    $as2 = $db->table('com_contrato_assinaturas')->where('contrato_id', $C)->whereNotNull('caminho')->where('id', '<>', $as->id)->first(); $bkp = Storage::disk('local')->get($as2->caminho); Storage::disk('local')->delete($as2->caminho);
    $cf2 = $aud->conferir($id); $msgs = implode(' | ', array_column($cf2['problemas'], 'mensagem'));
    t('conferencia detecta minuta adulterada', strpos($msgs, 'não confere com o hash') !== false);
    t('conferencia detecta arquivo alterado (SHA-256) e arquivo ausente', strpos($msgs, 'SHA-256 não confere') !== false && strpos($msgs, 'não encontrado no armazenamento') !== false);
    $db->table('com_comissao_pagamentos')->insert(['comissao_id' => $cm->id, 'emp_id' => $id, 'beneficiario_id' => $bj['id'], 'tipo' => 'PAGAMENTO', 'valor' => 999999, 'situacao' => 'PAGO', 'pago_em' => $hoje, 'solicitado_por_id' => 1, 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $cf3 = $aud->conferir($id); $m3 = implode(' | ', array_column($cf3['problemas'], 'mensagem'));
    t('conferencia detecta comissao paga acima do liberado e pagamento sem aprovador', strpos($m3, 'acima do liberado') !== false && strpos($m3, 'sem aprovador') !== false);
    t('cada conferencia fica registrada na trilha com o resultado', $db->table('com_historicos')->where('entidade', 'AUDITORIA')->count() === 3 && $db->table('com_historicos')->where('entidade', 'AUDITORIA')->where('justificativa', 'like', '%problema%')->exists());

    echo "\n[consulta]\n";
    $dd = $co->detalhe($id);
    t('detalhe traz carteira, comissoes e KPIs', isset($dd['carteira']['totais']['saldo']) && count($dd['comissoes']) === 1 && isset($dd['comissoes'][0]->posicao['beneficiarios']) && isset($dd['kpis']['carteira_vencida'], $dd['kpis']['comissao_a_pagar']));
    $dd['conferencia_exemplo'] = $cf3;
    file_put_contents(__DIR__ . '/com8_det.json', json_encode($dd, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    $rl = $rel->gerar($id, 'CARTEIRA', []); file_put_contents(__DIR__ . '/com8_rel.json', json_encode($rl, JSON_UNESCAPED_UNICODE));
    file_put_contents(__DIR__ . '/com8_aud.json', json_encode($aud->consultar($id, []), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
$limpoF = $db->table('fluxo')->where('N', '>', $maxFluxo)->where(function ($w) { $w->where('Obs', 'like', 'Receita venda Apto%contrato CTR-%'); })->delete();
$limpoC = $db->table('cli')->where('N', '>', $maxCli)->where('Cod', '>', $maxCod)->where('Nome', 'like', '%Teste%')->delete();
$ap = 0; foreach (array_diff($disco->exists('empreendimentos/financeiro/' . $id) ? $disco->allFiles('empreendimentos/financeiro/' . $id) : [], $antesR) as $n) { $disco->delete($n); $ap++; }
echo "\nresultado: $ok ok, $f falha(s); limpeza: fluxo=$limpoF cli=$limpoC arquivos=$ap; comissoes=" . $db->table('com_comissoes')->count() . " pagamentos=" . $db->table('com_comissao_pagamentos')->count() . " fluxo>max=" . $db->table('fluxo')->where('N', '>', $maxFluxo)->count() . "\n";
