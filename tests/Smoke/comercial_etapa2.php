<?php
// Comercial etapa 2: CRM, alcadas, simulacao, propostas. Tudo em transacao desfeita.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Comercial\ComUnidadeService; use App\Services\Comercial\ComTabelaService; use App\Services\Comercial\ComConsultaService; use App\Services\Comercial\ComPermissao;
use App\Services\Comercial\ComCrmService; use App\Services\Comercial\ComAlcadaService; use App\Services\Comercial\ComPropostaService;
use App\Services\Terreno\TerrenoException;

config(['comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $central = DB::connection(config('database.default')); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
$id = (int) $db->table('emp_empreendimentos')->value('id');
$un = new ComUnidadeService(); $tb = new ComTabelaService(); $co = new ComConsultaService(); $crm = new ComCrmService(); $al = new ComAlcadaService(); $pr = new ComPropostaService();
$db->beginTransaction(); $central->beginTransaction();
try {
    echo "[preparo: tabela publicada]\n";
    $db->table('emp_liberacoes')->where('emp_id', $id)->where('destino', 'COMERCIAL')->update(['situacao' => 'LIBERADA']);
    $db->table('emp_viabilidades')->insert(['emp_id' => $id, 'versao' => 9, 'custo_construcao' => 12000000, 'custo_total' => 14000000, 'congelada' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $un->sincronizar($id);
    $tid = $tb->criar($id, ['margem_minima' => '15', 'desconto_max_pct' => '5', 'entrada_min_pct' => '5', 'comissao_pct' => '3', 'tributos_pct' => '4', 'vigencia_ini' => date('Y-m-d'), 'condicoes' => ['entrada_pct' => 10, 'mensais' => 36, 'reforcos' => 6, 'chaves_pct' => 20], 'indices' => ['ate_chaves' => 'CUB-SC', 'apos_chaves' => 'IPCA', 'juros_apos_pct' => '0,8']]);
    $tb->submeter($id, $tid); $tb->decidir($id, $tid, 'aprovar', 'Aprovada com excecao de margem para o teste'); $tb->publicar($id, $tid);
    t('tabela vigente publicada', $tb->vigente($id) !== null);
    $u201 = $db->table('emp_unidades')->where('emp_id', $id)->where('numero', 'A-201')->first(); $u202 = $db->table('emp_unidades')->where('emp_id', $id)->where('numero', 'A-202')->first();
    $preco = (float) $db->table('com_tabela_itens')->where('tabela_id', $tid)->where('unidade_id', $u201->id)->value('preco_final');
    $nomes = $al->nomesUsuarios(); $u2 = (int) array_key_first(array_diff_key($nomes, [1 => 1]));
    t('ha outro usuario na empresa para testar alcadas', $u2 > 0, (string) $u2);

    echo "\n[CRM]\n";
    $base = ['tipo_pessoa' => 'PF', 'nome' => 'Maria Compradora', 'cpf_cnpj' => '529.982.247-25', 'telefone' => '(47) 99999-1234', 'email' => 'maria@exemplo.com.br', 'origem' => 'PORTAL', 'canal' => 'DIRETO', 'corretor' => 'Corretor 04', 'consentimento' => 1, 'criar_oportunidade' => 1, 'unidade_id' => $u201->id];
    t('lead sem consentimento recusado (LGPD)', erro(function () use ($crm, $id, $base) { $b = $base; $b['consentimento'] = 0; $crm->salvarLead($id, $b); }) !== null);
    t('CPF invalido recusado', erro(function () use ($crm, $id, $base) { $crm->salvarLead($id, ['cpf_cnpj' => '111.111.111-11'] + $base); }) !== null);
    t('sem telefone e e-mail recusado', erro(function () use ($crm, $id, $base) { $crm->salvarLead($id, ['telefone' => '', 'email' => ''] + $base); }) !== null);
    t('CNPJ valido aceito pelo validador', $crm->cnpjValido('11222333000181') && !$crm->cnpjValido('11222333000182'));
    $r = $crm->salvarLead($id, $base); $lid = $r['lead']; $oid = $r['oportunidade'];
    t('lead criado com oportunidade em NOVO e consentimento registrado', $oid && $db->table('com_oportunidades')->where('id', $oid)->value('etapa') === 'NOVO' && $db->table('com_leads')->where('id', $lid)->value('consentimento_em') !== null);
    t('mesmo CPF/CNPJ bloqueado (sem opcao de forcar)', strpos((string) erro(function () use ($crm, $id, $base) { $crm->salvarLead($id, ['nome' => 'Outro Nome', 'telefone' => '', 'email' => 'x@y.com', 'confirmar_duplicidade' => 1] + $base); }), 'Já existe lead') !== false);
    $outro = ['cpf_cnpj' => '', 'nome' => 'Joao Interessado', 'email' => 'joao@exemplo.com', 'criar_oportunidade' => 0] + $base;
    t('mesmo telefone avisa e exige confirmacao', strpos((string) erro(function () use ($crm, $id, $outro) { $crm->salvarLead($id, $outro); }), 'duplicidades') !== false);
    $lid2 = $crm->salvarLead($id, $outro + ['confirmar_duplicidade' => 1])['lead'];
    t('duplicidade confirmada cadastra', $db->table('com_leads')->where('id', $lid2)->exists());
    t('consulta de duplicidade lista correspondencias', count($crm->duplicidade(['telefone' => '47999991234'])) === 2);
    t('oportunidade em aberto duplicada recusada', erro(function () use ($crm, $id, $lid) { $crm->criarOportunidade($id, $lid, []); }) !== null);
    $crm->moverEtapa($id, $oid, 'QUALIFICACAO', ['observacao' => 'contato feito']); $crm->moverEtapa($id, $oid, 'VISITA');
    t('funil avanca manualmente e registra historico com origem', $db->table('com_oportunidades')->where('id', $oid)->value('etapa') === 'VISITA' && $db->table('com_historicos')->where('entidade', 'OPORTUNIDADE')->where('entidade_id', $oid)->where('origem', 'MANUAL')->count() >= 3);
    t('proposta/reserva/contrato nao sao manuais', erro(function () use ($crm, $id, $oid) { $crm->moverEtapa($id, $oid, 'PROPOSTA'); }) !== null);
    t('versao desatualizada do funil recusada (concorrencia)', strpos((string) erro(function () use ($crm, $id, $oid) { $crm->moverEtapa($id, $oid, 'ATENDIMENTO', ['versao' => 1]); }), 'outra pessoa') !== false);
    t('perda sem motivo recusada', erro(function () use ($crm, $id, $oid) { $crm->moverEtapa($id, $oid, 'PERDIDO'); }) !== null);
    $c1 = $crm->registrarContato($id, $oid, ['tipo' => 'TAREFA', 'data_hora' => date('Y-m-d') . 'T10:00', 'descricao' => 'Ligar para confirmar visita']);
    $crm->registrarContato($id, $oid, ['tipo' => 'VISITA', 'data_hora' => date('Y-m-d H:i'), 'descricao' => 'Visita ao decorado']);
    t('tarefa aberta e concluida', $db->table('com_contatos')->where('id', $c1)->value('concluida') == 0 && ($crm->concluirTarefa($id, $c1) || true) && $db->table('com_contatos')->where('id', $c1)->value('concluida') == 1);
    $op2 = $crm->criarOportunidade($id, $lid2, ['temperatura' => 'FRIA']);
    $crm->moverEtapa($id, $op2, 'PERDIDO', ['motivo_perda' => 'PRECO', 'concorrente' => 'Construtora X']);
    $o2 = $db->table('com_oportunidades')->where('id', $op2)->first();
    t('perdida com motivo, data e concorrente', $o2->etapa === 'PERDIDO' && $o2->perda_data === date('Y-m-d') && $o2->concorrente === 'Construtora X');
    t('reabrir perdida exige justificativa', erro(function () use ($crm, $id, $op2) { $crm->moverEtapa($id, $op2, 'NOVO'); }) !== null);
    $cv = $crm->conversao($id);
    t('conversao por canal e corretor', $cv['canal']['DIRETO']['total'] === 2 && $cv['canal']['DIRETO']['perdidas'] === 1 && isset($cv['corretor']['Corretor 04']));

    echo "\n[alcadas]\n";
    t('alcada com tipo invalido recusada', erro(function () use ($al, $id, $u2) { $al->salvar($id, ['tipo_operacao' => 'XYZ', 'usuario_id' => $u2, 'limite' => 5]); }) !== null);
    t('usuario fora da empresa recusado', erro(function () use ($al, $id) { $al->salvar($id, ['tipo_operacao' => 'DESCONTO', 'usuario_id' => 99999, 'limite' => 5]); }) !== null);
    $a1 = $al->salvar($id, ['tipo_operacao' => 'DESCONTO', 'usuario_id' => $u2, 'limite' => '4', 'perfil' => 'Gerência']);
    t('alcada duplicada no mesmo escopo recusada', erro(function () use ($al, $id, $u2) { $al->salvar($id, ['tipo_operacao' => 'DESCONTO', 'usuario_id' => $u2, 'limite' => 9]); }) !== null);
    t('aprovadores por excesso (limite 4 cobre excesso 3, nao 6)', count($al->aprovadores($id, 'DESCONTO', 3)) === 1 && count($al->aprovadores($id, 'DESCONTO', 6)) === 0);

    echo "\n[simulacao: fluxo em centavos]\n";
    $sim = ['unidade_id' => $u201->id, 'preco_proposto' => '1.234.567,89', 'entrada_pct' => '10', 'sinal_valor' => '5.000,00', 'mensais_qtd' => 7, 'reforcos_qtd' => 3, 'reforcos_pct' => '25', 'chaves_pct' => '20', 'carencia_meses' => 0, 'indice_ate' => 'CUB-SC', 'indice_apos' => 'IPCA', 'juros_apos_pct' => '0,8', 'data_chaves' => date('Y-m-d', strtotime('+18 months')), 'validade' => date('Y-m-d', strtotime('+3 days'))];
    $s = $pr->simular($id, $sim);
    $cent = array_sum(array_column($s['parcelas'], 'centavos'));
    t('soma das parcelas = preco proposto, sem diferenca de arredondamento', $s['ok'] && $cent === 123456789, (string) $cent);
    t('fluxo com sinal, entrada, mensais, reforcos e chaves', count(array_unique(array_column($s['parcelas'], 'tipo'))) === 5 && count($s['parcelas']) === 1 + 1 + 7 + 3 + 1);
    t('sinal e entrada: sinal faz parte da entrada', abs($s['parcelas'][0]['valor'] + $s['parcelas'][1]['valor'] - 123456.79) < 0.011, $s['parcelas'][0]['valor'] . ' + ' . $s['parcelas'][1]['valor']);
    t('desconto nominal e percentual contra a tabela', $s['desconto_valor'] >= 0 && $s['preco_tabela'] === $preco);
    $s2 = $pr->simular($id, ['preco_proposto' => (string) round($preco * 1.05, 2)] + $sim);
    t('preco acima da tabela: sem desconto e impacto no VGV', $s2['ok'] && $s2['desconto_valor'] == 0 && $s2['impacto_vgv'] > 0);
    $ps = round($preco * 0.92, 2);
    $s3 = $pr->simular($id, ['preco_proposto' => (string) $ps, 'mensais_qtd' => 36, 'reforcos_qtd' => 6, 'reforcos_pct' => '25'] + $sim);
    t('desconto de 8% gera necessidade de alcada DESCONTO com excesso 3', $s3['ok'] && collect($s3['necessidades'])->firstWhere('tipo', 'DESCONTO')['excesso'] > 2.9, json_encode(array_column($s3['necessidades'], 'tipo')));
    t('margem antes e depois calculadas', $s3['margem_antes'] !== null && $s3['margem_depois'] < $s3['margem_antes']);
    t('mensais sem saldo: fluxo nao fecha (bloqueio)', !$pr->simular($id, ['mensais_qtd' => 0] + $sim)['ok'] && strpos(implode(' ', $pr->simular($id, ['mensais_qtd' => 0] + $sim)['bloqueios']), '100%') !== false);
    t('parcelas acima do preco bloqueiam', !$pr->simular($id, ['chaves_pct' => '90'] + $sim)['ok']);
    t('indice nao cadastrado bloqueia', !$pr->simular($id, ['indice_ate' => 'XPTO'] + $sim)['ok']);
    t('validade vencida bloqueia', !$pr->simular($id, ['validade' => date('Y-m-d', strtotime('-1 day'))] + $sim)['ok']);
    t('sinal maior que a entrada bloqueia', !$pr->simular($id, ['sinal_valor' => '900.000'] + $sim)['ok']);
    $sp = $pr->simular($id, ['permuta_valor' => '300.000,00', 'mensais_qtd' => 36, 'reforcos_qtd' => 6, 'reforcos_pct' => '5', 'preco_proposto' => (string) $preco] + $sim);
    t('permuta separa o saldo financeiro e exige alcada', $sp['ok'] && abs($sp['saldo_financeiro'] - ($preco - 300000)) < 0.01 && collect($sp['necessidades'])->firstWhere('tipo', 'PERMUTA') !== null);
    t('juros e indice fora da tabela exigem alcada', collect($pr->simular($id, ['juros_apos_pct' => '1,5', 'indice_apos' => 'IGP-M', 'preco_proposto' => (string) $preco, 'mensais_qtd' => 36, 'reforcos_qtd' => 6] + $sim)['necessidades'])->pluck('tipo')->intersect(['JUROS', 'INDICE'])->count() === 2);

    echo "\n[proposta]\n";
    $base2 = ['unidade_id' => $u201->id, 'preco_proposto' => (string) $preco, 'mensais_qtd' => 36, 'reforcos_qtd' => 6, 'reforcos_pct' => '25', 'entrada_pct' => '10', 'chaves_pct' => '20', 'sinal_valor' => '5000', 'indice_ate' => 'CUB-SC', 'indice_apos' => 'IPCA', 'juros_apos_pct' => '0,8', 'data_chaves' => date('Y-m-d', strtotime('+18 months')), 'validade' => date('Y-m-d', strtotime('+3 days')), 'oportunidade_id' => $oid, 'participantes' => [['lead_id' => $lid, 'papel' => 'COMPRADOR']]];
    t('proposta sem comprador recusada', erro(function () use ($pr, $id, $base2) { $pr->salvar($id, ['participantes' => []] + $base2); }) !== null);
    $p1 = $pr->salvar($id, $base2);
    $P1 = $db->table('com_propostas')->where('id', $p1)->first();
    t('proposta calculada, numerada, presa a tabela vigente e sem alcada', $P1->situacao === 'CALCULADA' && $P1->numero === 'PROP-' . $id . '-00001' && (int) $P1->tabela_id === $tid && $db->table('com_proposta_parcelas')->where('proposta_id', $p1)->count() === 1 + 1 + 36 + 6 + 1);
    t('oportunidade foi para SIMULACAO', $db->table('com_oportunidades')->where('id', $oid)->value('etapa') === 'SIMULACAO');
    t('soma gravada das parcelas = preco proposto', abs((float) $db->table('com_proposta_parcelas')->where('proposta_id', $p1)->sum('valor') - (float) $P1->preco_proposto) < 0.005);
    $pr->enviar($id, $p1);
    $P1 = $db->table('com_propostas')->where('id', $p1)->first();
    t('sem alcadas exigidas: enviada ja fica aprovada', $P1->situacao === 'APROVADA' && $P1->hash_conteudo !== null && $db->table('com_aprovacoes')->where('entidade_id', $p1)->count() === 0);
    t('unidade em proposta e oportunidade em PROPOSTA', $db->table('com_unidades')->where('unidade_id', $u201->id)->value('situacao') === 'EM_PROPOSTA' && $db->table('com_oportunidades')->where('id', $oid)->value('etapa') === 'PROPOSTA');
    t('proposta enviada nao pode ser editada', erro(function () use ($pr, $id, $p1, $base2) { $pr->salvar($id, ['id' => $p1] + $base2); }) !== null);
    t('revalidacao para reserva sem pendencias', $pr->revalidar($id, $p1) === [], implode('; ', $pr->revalidar($id, $p1)));
    // proposta 2 com desconto: sem alcada configurada para o excesso -> nao envia
    $d2 = $base2; $d2['preco_proposto'] = (string) round($preco * 0.88, 2); $d2['participantes'] = [['lead_id' => $lid, 'papel' => 'COMPRADOR']]; unset($d2['oportunidade_id']);
    $p2 = $pr->salvar($id, $d2);
    t('envio sem aprovador com alcada suficiente e recusado', strpos((string) erro(function () use ($pr, $id, $p2) { $pr->enviar($id, $p2); }), 'alçada') !== false);
    $al->salvar($id, ['id' => $a1, 'tipo_operacao' => 'DESCONTO', 'usuario_id' => $u2, 'limite' => '10']);
    $lead3 = $crm->salvarLead($id, ['cpf_cnpj' => '', 'nome' => 'Sem Documento', 'telefone' => '', 'email' => 'sd@exemplo.com', 'criar_oportunidade' => 0] + $base)['lead'];
    $p3 = $pr->salvar($id, ['participantes' => [['lead_id' => $lead3, 'papel' => 'COMPRADOR']]] + $d2 + ['unidade_id' => $u201->id]);
    t('comprador sem CPF/CNPJ impede o envio (documentos minimos)', strpos((string) erro(function () use ($pr, $id, $p3) { $pr->enviar($id, $p3); }), 'Documentos') !== false);
    $pr->cancelar($id, $p3, 'Proposta de teste sem documentos');
    $pr->enviar($id, $p2);
    $P2 = $db->table('com_propostas')->where('id', $p2)->first(); $ap = $db->table('com_aprovacoes')->where('entidade_id', $p2)->get();
    t('proposta enviada vai para aprovacao com a alcada de desconto pendente', $P2->situacao === 'EM_APROVACAO' && $ap->count() === 1 && $ap[0]->tipo_operacao === 'DESCONTO' && $ap[0]->situacao === 'PENDENTE');
    t('duas propostas abertas na mesma unidade mantem em proposta', $db->table('com_unidades')->where('unidade_id', $u201->id)->value('situacao') === 'EM_PROPOSTA');
    // usuario 2: permissao + menu
    $mid = $central->table('menu')->where('rota', 'com.index')->value('id');
    $central->table('menu_usuario')->insert(['usuarioId' => $u2, 'menuId' => $mid, 'created_at' => now(), 'updated_at' => now()]);
    $db->table('com_permissoes')->insert([['usuario_id' => $u2, 'acao' => 'aprovar_proposta', 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()], ['usuario_id' => $u2, 'acao' => 'visualizar', 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()], ['usuario_id' => $u2, 'acao' => 'propor', 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]]);
    Auth::loginUsingId($u2); ComPermissao::limpar();
    t('justificativa curta recusada', erro(function () use ($pr, $id, $ap) { $pr->decidir($id, $ap[0]->id, 'aprovar', 'ok'); }) !== null);
    $db->table('com_alcadas')->where('id', $a1)->update(['limite' => 1]);
    t('sem alcada suficiente nao aprova', strpos((string) erro(function () use ($pr, $id, $ap) { $pr->decidir($id, $ap[0]->id, 'aprovar', 'Aprovado pela gerencia comercial'); }), 'alçada') !== false);
    $db->table('com_alcadas')->where('id', $a1)->update(['limite' => 10]);
    $pr->decidir($id, $ap[0]->id, 'aprovar', 'Desconto aprovado pela gerencia comercial');
    t('aprovada pela alcada: proposta APROVADA', $db->table('com_propostas')->where('id', $p2)->value('situacao') === 'APROVADA' && $db->table('com_aprovacoes')->where('id', $ap[0]->id)->value('aprovador_id') == $u2);
    t('decidir de novo recusado', erro(function () use ($pr, $id, $ap) { $pr->decidir($id, $ap[0]->id, 'aprovar', 'Aprovado novamente por engano'); }) !== null);
    // segregacao: u2 prepara e tenta aprovar
    $p4 = $pr->salvar($id, $d2); $pr->enviar($id, $p4); $ap4 = $db->table('com_aprovacoes')->where('entidade_id', $p4)->first();
    t('quem preparou a proposta nao a aprova (segregacao)', strpos((string) erro(function () use ($pr, $id, $ap4) { $pr->decidir($id, $ap4->id, 'aprovar', 'Aprovando a propria proposta'); }), 'segregação') !== false);
    Auth::loginUsingId(1); ComPermissao::limpar();
    $pr->decidir($id, $ap4->id, 'recusar', 'Desconto acima do praticado na semana');
    t('recusa devolve a proposta como RECUSADA e encerra pendencias', $db->table('com_propostas')->where('id', $p4)->value('situacao') === 'RECUSADA');
    t('unidade continua em proposta enquanto houver proposta aberta', $db->table('com_unidades')->where('unidade_id', $u201->id)->value('situacao') === 'EM_PROPOSTA');
    $pr->cancelar($id, $p1, 'Cliente optou por outra condicao de pagamento'); $pr->cancelar($id, $p2, 'Cliente optou por outra unidade do bloco');
    t('sem propostas abertas a unidade volta a DISPONIVEL', $db->table('com_unidades')->where('unidade_id', $u201->id)->value('situacao') === 'DISPONIVEL');
    t('cancelar de novo recusado', erro(function () use ($pr, $id, $p1) { $pr->cancelar($id, $p1, 'Cancelamento repetido pelo usuario'); }) !== null);

    echo "\n[tabela mudou, expiracao e duplicacao]\n";
    $pn = $pr->salvar($id, $d2 + ['id' => null]); $pr->enviar($id, $pn);
    t('revalidar acusa alcada pendente', in_array('Há alçadas pendentes ou recusadas.', $pr->revalidar($id, $pn)));
    $db->table('com_propostas')->where('id', $pn)->update(['validade' => date('Y-m-d', strtotime('-1 day'))]);
    t('job de expiracao expira a proposta vencida e libera a unidade', $pr->expirarVencidas($id) === 1 && $db->table('com_propostas')->where('id', $pn)->value('situacao') === 'EXPIRADA' && $db->table('com_unidades')->where('unidade_id', $u201->id)->value('situacao') === 'DISPONIVEL');
    t('historico da expiracao com origem JOB', $db->table('com_historicos')->where('entidade', 'PROPOSTA')->where('entidade_id', $pn)->where('origem', 'JOB')->exists());
    $dup = $pr->duplicar($id, $pn);
    t('duplicar cria nova proposta em rascunho com os mesmos participantes', $db->table('com_propostas')->where('id', $dup)->value('situacao') === 'CALCULADA' && $db->table('com_proposta_participantes')->where('proposta_id', $dup)->count() === 1);
    $pr->enviar($id, $dup);
    $dd = $db->table('com_propostas')->where('id', $dup)->first();
    // nova tabela publicada: revalidacao acusa
    $t2 = $tb->novaVersao($id, $tid, ['justificativa' => 'Reajuste de tabela para o proximo mes', 'vigencia_ini' => date('Y-m-d', strtotime('+1 day'))]);
    $tb->submeter($id, $t2); $tb->decidir($id, $t2, 'aprovar', 'Aprovada com excecao de margem para o teste'); $tb->publicar($id, $t2);
    $db->table('com_tabelas')->where('id', $tid)->update(['vigencia_fim' => date('Y-m-d', strtotime('-1 day'))]); $db->table('com_tabelas')->where('id', $t2)->update(['vigencia_ini' => date('Y-m-d')]);
    t('com nova tabela vigente, a proposta antiga precisa revalidar', in_array('A tabela vigente mudou (V2): a proposta precisa ser revalidada.', $pr->revalidar($id, $dup)), implode('; ', $pr->revalidar($id, $dup)));
    $pr->cancelar($id, $dup, 'Encerrando proposta antiga para o teste');

    echo "\n[consulta]\n";
    $d = $co->detalhe($id);
    t('detalhe traz CRM, propostas, alcadas e KPIs de propostas', count($d['crm']['leads']) === 3 && count($d['propostas']) >= 5 && count($d['alcadas']) === 1 && isset($d['kpis']['propostas_abertas']) && isset($d['config_tabela']));
    file_put_contents(__DIR__ . '/com2_det.json', json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
$central->rollBack(); $db->rollBack();
echo "\nresultado: $ok ok, $f falha(s); leads=" . $db->table('com_leads')->count() . " propostas=" . $db->table('com_propostas')->count() . " tabelas=" . $db->table('com_tabelas')->count() . "\n";
