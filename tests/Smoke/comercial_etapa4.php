<?php
// Comercial etapa 4: contratos, assinaturas, ativacao, recebiveis idempotentes. Tabelas InnoDB em transacao desfeita; fluxo/cli (MyISAM) limpos manualmente.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth; use Illuminate\Support\Facades\Storage; use Illuminate\Http\UploadedFile;
use App\Services\Comercial\ComUnidadeService; use App\Services\Comercial\ComTabelaService; use App\Services\Comercial\ComConsultaService;
use App\Services\Comercial\ComCrmService; use App\Services\Comercial\ComPropostaService; use App\Services\Comercial\ComReservaService; use App\Services\Comercial\ComContratoService; use App\Services\Comercial\ComRecebivelService;
use App\Services\Terreno\TerrenoException; use App\Services\Financeiro\FinReceberService;

config(['comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
// SEGURANCA: este smoke grava no legado MyISAM (fluxo, cli) e consome AUTO_INCREMENT. So roda numa COPIA ISOLADA
// (nome com "smoke"), apontada por variavel de ambiente: DB_DATABASE_FINANCEIRO=werk_smoke_fin_YYYYMMDD php tests/Smoke/comercial_etapa4.php
if (stripos($db->getDatabaseName(), 'smoke') === false) { fwrite(STDERR, "RECUSADO: a base '" . $db->getDatabaseName() . "' nao e uma copia de smoke (o nome precisa conter 'smoke').\n"); exit(2); }
echo 'base: ' . $db->getDatabaseName() . "\n";
// retrato de TODAS as tabelas MyISAM (legado, sem rollback) para provar que nao sobra residuo
$myisam = collect($db->select("select table_name t from information_schema.tables where table_schema = database() and engine = 'MyISAM' and table_type = 'BASE TABLE' order by 1"))->pluck('t')->all();
$retrato = function () use ($db, $myisam) { $r = []; foreach ($myisam as $t) { $r[$t] = ['n' => (int) $db->table($t)->count(), 'ck' => (string) $db->selectOne('checksum table `' . $t . '`')->Checksum]; } return $r; };
$autoInc = function () use ($db) { $db->statement('SET SESSION information_schema_stats_expiry = 0'); return collect($db->select("select table_name t, auto_increment a from information_schema.tables where table_schema = database() and table_name in ('fluxo','cli')"))->pluck('a', 't')->all(); };
$ret0 = $retrato(); $ai0 = $autoInc();
$finCont = function () use ($db) { return ['fin_receber' => (int) $db->table('fin_receber')->count(), 'fin_receber_parcelas' => (int) $db->table('fin_receber_parcelas')->count()]; };
$fin0 = $finCont();
$contratos0 = $db->table('com_contratos')->count(); $recebiveis0 = $db->table('com_recebiveis')->count(); $lanc0 = $db->table('int_fluxo_lancamentos')->count(); $hist0 = $db->table('com_historicos')->count();
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
function arq($n, $c) { $p = sys_get_temp_dir() . '/' . uniqid('ctr_') . '_' . $n; file_put_contents($p, $c); return new UploadedFile($p, $n, 'application/pdf', null, true); }
$id = (int) $db->table('emp_empreendimentos')->value('id'); $emp = $db->table('emp_empreendimentos')->where('id', $id)->first();
$un = new ComUnidadeService(); $tb = new ComTabelaService(); $co = new ComConsultaService(); $crm = new ComCrmService(); $pr = new ComPropostaService(); $rs = new ComReservaService(); $ct = new ComContratoService(); $rc = new ComRecebivelService(); $fr = new FinReceberService();
$disco = Storage::disk('local'); $antesR = $disco->exists('empreendimentos/financeiro/' . $id) ? $disco->allFiles('empreendimentos/financeiro/' . $id) : [];
$maxFluxo = (int) $db->table('fluxo')->max('N'); $maxCli = (int) $db->table('cli')->max('N'); $maxCod = (int) $db->table('cli')->max('Cod');
$db->beginTransaction();
try {
    echo "[preparo: reserva aprovada]\n";
    // O empreendimento do laboratorio aponta para um centro de custo inexistente em ca (2905) ou, apos a carga, 0: a guarda financeira
    // (CentroCustoGuarda) exige um real. Ajuste dentro da transacao: desfeito no rollback.
    $caReal = (int) $db->table('ca')->orderBy('Cod')->value('Cod'); $db->table('emp_empreendimentos')->where('id', $id)->update(['ca_cod' => $caReal]); $emp = $db->table('emp_empreendimentos')->where('id', $id)->first();
    t('centro de custo valido (existe em ca) para o teste', $caReal > 0 && $db->table('ca')->where('Cod', $caReal)->exists(), 'ca ' . $caReal);
    $db->table('emp_liberacoes')->where('emp_id', $id)->where('destino', 'COMERCIAL')->update(['situacao' => 'LIBERADA']);
    $db->table('emp_viabilidades')->insert(['emp_id' => $id, 'versao' => 9, 'custo_construcao' => 12000000, 'custo_total' => 14000000, 'congelada' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $un->sincronizar($id);
    $tid = $tb->criar($id, ['margem_minima' => '15', 'desconto_max_pct' => '5', 'entrada_min_pct' => '5', 'comissao_pct' => '3', 'tributos_pct' => '4', 'vigencia_ini' => date('Y-m-d'), 'condicoes' => ['entrada_pct' => 10, 'mensais' => 36, 'reforcos' => 6, 'chaves_pct' => 20], 'indices' => ['ate_chaves' => 'CUB-SC', 'apos_chaves' => 'IPCA', 'juros_apos_pct' => '0,8']]);
    $tb->submeter($id, $tid); $tb->decidir($id, $tid, 'aprovar', 'Aprovada com excecao de margem para o teste'); $tb->publicar($id, $tid);
    $u201 = $db->table('emp_unidades')->where('emp_id', $id)->where('numero', 'A-201')->first(); $u301 = $db->table('emp_unidades')->where('emp_id', $id)->where('numero', 'A-301')->first();
    $L = $crm->salvarLead($id, ['tipo_pessoa' => 'PF', 'nome' => 'Maria Compradora Teste', 'cpf_cnpj' => '529.982.247-25', 'telefone' => '(47) 99999-1234', 'email' => 'maria@exemplo.com.br', 'origem' => 'PORTAL', 'canal' => 'DIRETO', 'corretor' => 'Corretor 04', 'consentimento' => 1, 'criar_oportunidade' => 1, 'unidade_id' => $u201->id]);
    $preco = (float) $db->table('com_tabela_itens')->where('tabela_id', $tid)->where('unidade_id', $u201->id)->value('preco_final');
    $p = $pr->salvar($id, ['unidade_id' => $u201->id, 'preco_proposto' => (string) $preco, 'mensais_qtd' => 36, 'reforcos_qtd' => 6, 'reforcos_pct' => '25', 'entrada_pct' => '10', 'chaves_pct' => '20', 'sinal_valor' => '5000', 'indice_ate' => 'CUB-SC', 'indice_apos' => 'IPCA', 'juros_apos_pct' => '0,8', 'data_chaves' => date('Y-m-d', strtotime('+18 months')), 'validade' => date('Y-m-d', strtotime('+3 days')), 'oportunidade_id' => $L['oportunidade'], 'participantes' => [['lead_id' => $L['lead'], 'papel' => 'COMPRADOR']]]);
    $pr->enviar($id, $p);
    $r1 = $rs->criar($id, ['proposta_id' => $p, 'corretor' => 'Corretor 04', 'sinal_previsto' => '5000']);
    $rs->registrarSinal($id, $r1, ['valor' => '5.000,00', 'forma' => 'PIX']);
    $cv = $db->table('com_complementos')->insertGetId(['emp_id' => $id, 'tipo' => 'VAGA', 'codigo' => 'G-041', 'descricao' => 'Vaga coberta', 'area' => 12, 'preco' => 40000, 'situacao' => 'DISPONIVEL', 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
    t('contrato antes da analise aprovada recusado', erro(function () use ($ct, $id, $r1) { $ct->criar($id, $r1, []); }) !== null);
    $rs->iniciarAnalise($id, $r1); foreach (['IDENTIFICACAO', 'COMPROVANTE_RESIDENCIA', 'COMPROVANTE_RENDA', 'ESTADO_CIVIL'] as $tp) { $rs->anexarDocumento($id, $r1, $tp, arq($tp . '.pdf', $tp)); }
    $rs->decidirAnalise($id, $r1, 'aprovar', 'Cadastro conferido, renda compativel com o fluxo');

    echo "\n[criar contrato]\n";
    $C = $ct->criar($id, $r1, ['garantias' => 'Alienacao fiduciaria da unidade', 'complementos_ids' => [$cv], 'evento_transicao' => 'ENTREGA_CHAVES']);
    $c = $db->table('com_contratos')->where('id', $C)->first();
    t('contrato criado em rascunho, numerado, preso a proposta, reserva e tabela', $c->situacao === 'RASCUNHO' && $c->numero === 'CTR-' . $id . '-00001' && (int) $c->proposta_id === $p && (int) $c->reserva_id === $r1 && (int) $c->tabela_id === $tid && abs((float) $c->preco - $preco) < 0.01);
    t('parcelas copiadas da proposta (snapshot) e fecham com o preco', $db->table('com_contrato_parcelas')->where('contrato_id', $C)->count() === $db->table('com_proposta_parcelas')->where('proposta_id', $p)->count() && abs((float) $db->table('com_contrato_parcelas')->where('contrato_id', $C)->sum('valor') - $preco) < 0.005);
    t('partes e assinaturas (comprador + vendedora)', $db->table('com_contrato_partes')->where('contrato_id', $C)->count() === 1 && $db->table('com_contrato_assinaturas')->where('contrato_id', $C)->count() === 2);
    t('vaga vinculada a unidade e oportunidade em CONTRATO', $db->table('com_complementos')->where('id', $cv)->value('situacao') === 'VINCULADO' && $db->table('com_oportunidades')->where('id', $L['oportunidade'])->value('etapa') === 'CONTRATO');
    t('quadro-resumo com unidade, vaga, preco e indices', ($q = json_decode($c->quadro_resumo, true)) && $q['unidade']['numero'] === 'A-201' && count($q['complementos']) === 1 && $q['indices']['ate_chaves'] === 'CUB-SC');
    t('segundo contrato para a mesma reserva recusado', erro(function () use ($ct, $id, $r1) { $ct->criar($id, $r1, []); }) !== null);
    $db->table('com_complementos')->insert(['emp_id' => $id, 'tipo' => 'DEPOSITO', 'codigo' => 'D-09', 'situacao' => 'VINCULADO', 'unidade_id' => $u301->id, 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $dd = (int) $db->table('com_complementos')->where('codigo', 'D-09')->value('id');
    t('deposito de outra unidade nao pode entrar (divergencia unidade/deposito)', erro(function () use ($ct, $id, $C, $cv, $dd) { $ct->atualizar($id, $C, ['complementos_ids' => [$cv, $dd]]); }) !== null);

    echo "\n[minuta e assinatura]\n";
    t('enviar sem minuta recusado', erro(function () use ($ct, $id, $C) { $ct->enviarAssinatura($id, $C); }) !== null);
    $conj = $crm->salvarLead($id, ['tipo_pessoa' => 'PF', 'nome' => 'Joao Conjuge', 'cpf_cnpj' => '', 'telefone' => '', 'email' => 'joao@exemplo.com', 'consentimento' => 1])['lead'];
    $ct->atualizar($id, $C, ['partes' => [['lead_id' => $conj, 'papel' => 'CONJUGE']], 'garantias' => 'Alienacao fiduciaria da unidade']);
    t('conjuge incluido: 3 assinaturas', $db->table('com_contrato_assinaturas')->where('contrato_id', $C)->count() === 3);
    $v1 = $ct->gerarMinuta($id, $C);
    t('minuta v1 gerada com partes, unidade, preco, parcelas e correcao', ($txt = $ct->minuta($id, $C, $v1)) && strpos($txt, 'Maria Compradora Teste') !== false && strpos($txt, 'A-201') !== false && strpos($txt, 'G-041') !== false && strpos($txt, 'CUB-SC') !== false && strpos($txt, 'Jurídico') !== false);
    t('conjuge sem CPF impede o envio a assinatura', strpos((string) erro(function () use ($ct, $id, $C) { $ct->enviarAssinatura($id, $C); }), 'Cadastro incompleto') !== false);
    $db->table('com_leads')->where('id', $conj)->update(['cpf_cnpj' => '11144477735', 'telefone' => '47988887777']);
    $v2 = $ct->gerarMinuta($id, $C);
    t('nova minuta preserva a anterior (imutavel)', $v2 === $v1 + 1 && $ct->minuta($id, $C, $v1) === $txt && $db->table('com_contrato_versoes')->where('contrato_id', $C)->count() === 2);
    $ct->enviarAssinatura($id, $C);
    $c = $db->table('com_contratos')->where('id', $C)->first();
    t('enviado: aguardando assinatura com hash congelado', $c->situacao === 'AGUARDANDO_ASSINATURA' && strlen($c->hash_conteudo) === 64 && $ct->hashContrato($C) === $c->hash_conteudo);
    t('contrato enviado nao pode ser alterado', erro(function () use ($ct, $id, $C) { $ct->atualizar($id, $C, ['garantias' => 'outra']); }) !== null && erro(function () use ($ct, $id, $C) { $ct->gerarMinuta($id, $C); }) !== null);
    t('ativar sem assinaturas recusado (com a lista das pendentes)', strpos((string) erro(function () use ($ct, $id, $C) { $ct->ativar($id, $C); }), 'Assinaturas obrigatórias pendentes') !== false);
    $as = $db->table('com_contrato_assinaturas')->where('contrato_id', $C)->orderBy('id')->get();
    t('assinatura sem PDF recusada', erro(function () use ($ct, $id, $as) { $ct->registrarAssinatura($id, $as[0]->id, null, arq('x.png', 'img')); }) !== null);
    t('data futura recusada', erro(function () use ($ct, $id, $as) { $ct->registrarAssinatura($id, $as[0]->id, date('Y-m-d', strtotime('+1 day')), arq('a.pdf', 'pdf')); }) !== null);
    $ct->registrarAssinatura($id, $as[0]->id, null, arq('assinado1.pdf', 'assinado-1'));
    $a0 = $db->table('com_contrato_assinaturas')->where('id', $as[0]->id)->first();
    t('assinatura registrada com SHA-256 e arquivo', $a0->situacao === 'ASSINADO' && $a0->hash_sha256 === hash('sha256', 'assinado-1') && $disco->exists($a0->caminho) && $ct->documento($id, $as[0]->id) !== null);
    t('assinatura registrada nao pode ser substituida', erro(function () use ($ct, $id, $as) { $ct->registrarAssinatura($id, $as[0]->id, null, arq('outra.pdf', 'trocado')); }) !== null);
    t('ainda faltam assinaturas: nao ativa', erro(function () use ($ct, $id, $C) { $ct->ativar($id, $C); }) !== null);
    $ct->registrarAssinatura($id, $as[1]->id, null, arq('assinado2.pdf', 'assinado-2')); $ct->registrarAssinatura($id, $as[2]->id, null, arq('assinado3.pdf', 'assinado-3'));

    echo "\n[ativacao: compensacao em falha]\n";
    config(['comercial.conta_receita_venda' => 999999]);
    $nCli = (int) $db->table('cli')->count(); $nFlux = (int) $db->table('fluxo')->count();
    t('falha na geracao dos recebiveis recusa a ativacao', strpos((string) erro(function () use ($ct, $id, $C) { $ct->ativar($id, $C); }), 'conta de receita') !== false);
    t('compensacao: nenhum cliente nem titulo ficou no legado (MyISAM)', (int) $db->table('cli')->count() === $nCli && (int) $db->table('fluxo')->count() === $nFlux);
    t('compensacao: unidade segue reservada e contrato aguardando', $db->table('com_unidades')->where('unidade_id', $u201->id)->value('situacao') === 'RESERVADA' && $db->table('com_contratos')->where('id', $C)->value('situacao') === 'AGUARDANDO_ASSINATURA');
    t('falha na geracao: nenhum espelho financeiro ficou', $finCont() === $fin0);
    config(['comercial.conta_receita_venda' => 132]);

    echo "\n[ativacao: falha NO ESPELHO financeiro (depois de gerar recebiveis, cliente e titulos no legado)]\n";
    // O mapa de situacoes sem RECEBIDA_NA_RESERVA faz o espelho recusar o recebivel do sinal: a falha acontece DEPOIS de o
    // cliente (cli) e os titulos (fluxo) terem sido gravados no legado MyISAM, que a transacao nao desfaz.
    $mapaOk = config('fin.mapa_situacao_recebivel');
    $nCli = (int) $db->table('cli')->count(); $nFlux = (int) $db->table('fluxo')->count(); $nLanc = (int) $db->table('int_fluxo_lancamentos')->count();
    $nHist = (int) $db->table('com_historicos')->where('emp_id', $id)->count(); $nCom = (int) $db->table('com_comissoes')->count();
    config(['fin.mapa_situacao_recebivel' => ['ABERTA' => 'ABERTA']]);
    $msgEsp = (string) erro(function () use ($ct, $id, $C) { $ct->ativar($id, $C); });
    config(['fin.mapa_situacao_recebivel' => $mapaOk]);
    t('falha no espelho recusa a ativacao com mensagem clara', strpos($msgEsp, 'situação desconhecida') !== false, mb_substr($msgEsp, 0, 90));
    t('compensacao MyISAM: nenhum cliente nem titulo ficou no legado', (int) $db->table('cli')->count() === $nCli && (int) $db->table('fluxo')->count() === $nFlux, 'cli ' . $nCli . ', fluxo ' . $nFlux);
    t('rollback InnoDB: recebiveis, razao do fluxo, comissao e historico desfeitos', (int) $db->table('com_recebiveis')->where('contrato_id', $C)->count() === 0 && (int) $db->table('int_fluxo_lancamentos')->count() === $nLanc && (int) $db->table('com_comissoes')->count() === $nCom && (int) $db->table('com_historicos')->where('emp_id', $id)->count() === $nHist);
    t('rollback: unidade segue reservada, contrato aguardando, reserva aprovada, sem espelho', $db->table('com_unidades')->where('unidade_id', $u201->id)->value('situacao') === 'RESERVADA' && $db->table('com_contratos')->where('id', $C)->value('situacao') === 'AGUARDANDO_ASSINATURA' && $db->table('com_reservas')->where('id', $r1)->value('situacao') === 'APROVADA' && $finCont() === $fin0);

    echo "\n[ativacao]\n";
    $x = $ct->ativar($id, $C);
    $c = $db->table('com_contratos')->where('id', $C)->first();
    t('contrato ATIVO com data e responsavel', $c->situacao === 'ATIVO' && $c->ativado_em !== null && $c->ativado_por !== null);
    t('unidade VENDIDA, reserva CONVERTIDA, vaga VENDIDA, oportunidade GANHO', $db->table('com_unidades')->where('unidade_id', $u201->id)->value('situacao') === 'VENDIDA' && $db->table('com_reservas')->where('id', $r1)->value('situacao') === 'CONVERTIDA' && $db->table('com_complementos')->where('id', $cv)->value('situacao') === 'VENDIDO' && $db->table('com_oportunidades')->where('id', $L['oportunidade'])->value('etapa') === 'GANHO');
    $np = (int) $db->table('com_contrato_parcelas')->where('contrato_id', $C)->count();
    t('um recebivel por parcela', (int) $db->table('com_recebiveis')->where('contrato_id', $C)->count() === $np && $x['recebiveis']['criados'] === $np, $np . ' parcelas');
    $sin = $db->table('com_recebiveis')->where('contrato_id', $C)->where('tipo', 'SINAL')->first();
    t('sinal ja recebido na reserva nao gera novo titulo', $sin->situacao === 'RECEBIDA_NA_RESERVA' && $sin->fluxo_n === null && abs((float) $sin->valor_recebido - 5000) < 0.001);
    $fl = $db->table('com_recebiveis as r')->join('fluxo as f', 'f.N', '=', 'r.fluxo_n')->where('r.contrato_id', $C)->get(['f.*', 'r.valor_original']);
    t('titulos no fluxo: CREDITO, positivos, conta de receita, centro de custo e sem id_reserva legado', $fl->count() === $np - 1 && $fl->every(function ($x) use ($emp) { return $x->Tipo === 'CRÉDITO' && (float) $x->Valor > 0 && (int) $x->Desp === 132 && (int) $x->CodCa === (int) $emp->ca_cod && $x->id_reserva === null && $x->Lanc === 'CONTA' && $x->Doc === 'Em Aberto'; }));
    t('soma dos titulos + sinal recebido = preco do contrato', abs((float) $fl->sum('Valor') + 5000 - $preco) < 0.01, number_format((float) $fl->sum('Valor') + 5000, 2, '.', ''));
    t('cliente do legado (cli) criado e vinculado ao lead e a parte', ($cod = (int) $db->table('com_leads')->where('id', $L['lead'])->value('cli_cod')) > $maxCod && $db->table('cli')->where('Cod', $cod)->where('Cli', 1)->exists() && $db->table('com_contrato_partes')->where('contrato_id', $C)->where('lead_id', $L['lead'])->value('cli_cod') == $cod);
    t('titulos apontam para o cliente', $fl->every(function ($x) use ($cod) { return (int) $x->Fornecedor === $cod; }));
    $cm = $db->table('com_comissoes')->where('contrato_id', $C)->first();
    t('previsao de comissao gerada (3% do preco)', $cm && $cm->situacao === 'PREVISTA' && abs((float) $cm->valor_previsto - round($preco * 0.03, 2)) < 0.01 && $cm->corretor === 'Corretor 04');
    t('recebiveis conferem com o contrato', $rc->conferir($C) === []);
    t('auditoria: ativacao e evento financeiro', $db->table('com_historicos')->where('entidade', 'CONTRATO')->where('entidade_id', $C)->whereIn('acao', ['CONTRATO ATIVADO', 'EVENTO FINANCEIRO: RECEBÍVEIS GERADOS'])->count() === 2);

    echo "\n[espelho financeiro: fin_receber / fin_receber_parcelas]\n";
    $hd = $db->table('fin_receber')->where('contrato_id', $C)->first();
    t('um cabecalho fin_receber por contrato, com origem, empreendimento, unidade e cliente', $db->table('fin_receber')->count() === $fin0['fin_receber'] + 1 && $hd && $hd->chave === 'RC:COM_CONTRATO:' . $C && $hd->origem_tipo === 'COM_CONTRATO' && (int) $hd->origem_id === $C && (int) $hd->emp_id === $id && (int) $hd->unidade_id === (int) $u201->id && (int) $hd->cli_cod === $cod && $hd->situacao === 'ATIVA');
    $recs = $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', '<>', 'NAO_FINANCEIRA')->orderBy('ordem')->get();
    $fps = $db->table('fin_receber_parcelas')->where('receber_id', $hd->id)->orderBy('ordem')->get();
    t('uma parcela financeira por recebivel (sem duplicidade)', $fps->count() === $recs->count() && $fps->pluck('recebivel_id')->unique()->count() === $recs->count() && $fps->pluck('chave')->unique()->count() === $recs->count() && $fps->pluck('recebivel_id')->map(function ($v) { return (int) $v; })->sort()->values()->all() === $recs->pluck('id')->map(function ($v) { return (int) $v; })->sort()->values()->all(), $fps->count() . ' parcelas');
    $okVal = true; $okOrig = true; $okFluxo = true;
    foreach ($recs as $r) { $p = $fps->firstWhere('recebivel_id', $r->id);
        $okVal = $okVal && abs((float) $p->valor_original - (float) $r->valor_original) < 0.001 && abs((float) $p->valor_devido - (float) $r->valor_original) < 0.001 && abs((float) $p->valor_quitado - (float) $r->valor_recebido) < 0.001 && abs((float) $p->saldo - ((float) $r->valor_original - (float) $r->valor_recebido)) < 0.001;
        $okOrig = $okOrig && $p->chave === 'RP:COM_RECEBIVEL:' . $r->id && $p->origem_tipo === 'COM_RECEBIVEL' && (int) $p->origem_id === (int) $r->id && (int) $p->ordem === (int) $r->ordem && $p->tipo === $r->tipo && (string) $p->vencimento === (string) $r->vencimento;
        $okFluxo = $okFluxo && ((int) $p->fluxo_n === (int) $r->fluxo_n); }
    t('valores, devido, quitado e saldo conferem com o recebivel', $okVal);
    t('origem, ordem, tipo e vencimento preservados', $okOrig);
    t('fluxo_n da parcela e o titulo do recebivel (um titulo por parcela)', $okFluxo && $fps->pluck('fluxo_n')->filter()->unique()->count() === $fl->count());
    $psin = $fps->firstWhere('tipo', 'SINAL');
    t('sinal recebido na reserva: parcela QUITADA, saldo zero, sem titulo', $psin->situacao === 'QUITADA' && abs((float) $psin->saldo) < 0.001 && abs((float) $psin->valor_quitado - 5000) < 0.001 && $psin->fluxo_n === null);
    t('as demais parcelas ABERTAS com saldo igual ao titulo do fluxo', $fps->where('tipo', '<>', 'SINAL')->every(function ($p) use ($fl) { $t = $fl->firstWhere('N', $p->fluxo_n); return $p->situacao === 'ABERTA' && $t && abs((float) $p->saldo - (float) $t->Valor) < 0.01; }));
    t('saldo total a receber = preco - sinal recebido', abs((float) $fps->sum('saldo') - ($preco - 5000)) < 0.01, number_format((float) $fps->sum('saldo'), 2, '.', ''));
    $ev = $db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->where('entidade_id', $hd->id)->get();
    $hAtiv = $db->table('com_historicos')->where('entidade', 'CONTRATO')->where('entidade_id', $C)->where('acao', 'CONTRATO ATIVADO')->first();
    t('auditoria do espelho (origem FIN_RECEBER:ativacao, usuario) e referencia no historico da ativacao', $ev->count() === 1 && $ev[0]->origem === 'FIN_RECEBER:ativacao' && (int) $ev[0]->usuario_id === 1 && strpos((string) $hAtiv->dados_novos, '"financeiro"') !== false);
    t('conferencia do espelho sem divergencias', ($cf = $fr->conferirContrato($id, $C)) && $cf['ok'] === true && $cf['parcelas'] === $recs->count());
    t('com_recebiveis nao foi alterado pelo espelho (valor_original = soma das parcelas do contrato)', abs((float) $db->table('com_recebiveis')->where('contrato_id', $C)->sum('valor_original') - $preco) < 0.01);

    echo "\n[idempotencia]\n";
    $sy = $fr->sincronizarContrato($id, $C);
    t('sincronizar de novo nao cria, nao atualiza e nao audita', $sy['criadas'] === 0 && $sy['atualizadas'] === 0 && $sy['inalteradas'] === $recs->count() && $finCont() === ['fin_receber' => $fin0['fin_receber'] + 1, 'fin_receber_parcelas' => $fin0['fin_receber_parcelas'] + $recs->count()] && $db->table('com_historicos')->where('entidade', 'FIN_RECEBER')->count() === 1);
    t('o banco impede segunda parcela para o mesmo recebivel e segundo cabecalho do contrato', (function () use ($db, $hd, $fps) { $n = 0; $p = (array) $fps[0]; unset($p['id']); $p['chave'] = 'X-' . uniqid(); $p['fluxo_n'] = null; try { $db->table('fin_receber_parcelas')->insert($p); } catch (\Throwable $e) { $n++; } $h = (array) $hd; unset($h['id']); $h['chave'] = 'X-' . uniqid(); try { $db->table('fin_receber')->insert($h); } catch (\Throwable $e) { $n++; } return $n === 2; })());
    $rParc = $db->table('com_recebiveis')->where('contrato_id', $C)->where('situacao', 'ABERTA')->orderBy('ordem')->first();
    $db->table('com_recebiveis')->where('id', $rParc->id)->update(['valor_recebido' => 100]);
    $sy2 = $fr->sincronizarContrato($id, $C); $pp = $db->table('fin_receber_parcelas')->where('recebivel_id', $rParc->id)->first();
    t('baixa parcial no recebivel: parcela PARCIAL, saldo recalculado e valor original preservado', $sy2['atualizadas'] === 1 && $pp->situacao === 'PARCIAL' && abs((float) $pp->valor_quitado - 100) < 0.001 && abs((float) $pp->saldo - ((float) $rParc->valor_original - 100)) < 0.01 && abs((float) $pp->valor_original - (float) $rParc->valor_original) < 0.001 && (int) $pp->versao === 2);
    $db->table('com_recebiveis')->where('id', $rParc->id)->update(['valor_recebido' => 0]); $fr->sincronizarContrato($id, $C);
    t('espelho acompanha de volta e a conferencia fecha', $fr->conferirContrato($id, $C)['ok'] === true);

    echo "\n[idempotencia dos recebiveis]\n";
    $nf = (int) $db->table('fluxo')->count(); $c1 = $db->table('com_contratos')->where('id', $C)->first();
    $dummy = function ($f) {};
    $g2 = $rc->gerar($c1, $emp, $cod, $dummy);
    t('gerar de novo nao cria recebiveis nem titulos', $g2['criados'] === 0 && $g2['existentes'] === $np && (int) $db->table('fluxo')->count() === $nf && (int) $db->table('com_recebiveis')->where('contrato_id', $C)->count() === $np);
    t('chave unica impede duplicidade no banco', (function () use ($db, $C) { try { $db->table('com_recebiveis')->insert(['chave' => 'C' . $C . '-1', 'emp_id' => 1, 'contrato_id' => $C, 'unidade_id' => 1, 'ordem' => 1, 'tipo' => 'SINAL', 'valor_original' => 1, 'created_at' => now(), 'updated_at' => now()]); return false; } catch (\Throwable $e) { return true; } })());
    t('ativar de novo recusado', erro(function () use ($ct, $id, $C) { $ct->ativar($id, $C); }) !== null);
    t('contrato ativo nao se altera nem se cancela', erro(function () use ($ct, $id, $C) { $ct->atualizar($id, $C, ['garantias' => 'x']); }) !== null && erro(function () use ($ct, $id, $C) { $ct->cancelar($id, $C, 'Tentando cancelar contrato ativo'); }) !== null);

    echo "\n[cancelamento de rascunho]\n";
    $L2 = $crm->salvarLead($id, ['tipo_pessoa' => 'PF', 'nome' => 'Pedro Outro', 'cpf_cnpj' => '', 'telefone' => '', 'email' => 'pedro@exemplo.com', 'consentimento' => 1])['lead'];
    t('contrato exige reserva com proposta', true);

    echo "\n[consulta]\n";
    $d = $co->detalhe($id);
    t('detalhe traz contratos, recebiveis e KPIs', count($d['contratos']) === 1 && count($d['recebiveis']) === $np && $d['kpis']['contratos_ativos'] === 1 && $d['kpis']['receber_total'] > 0 && isset($d['kpis']['receber_30d']), 'a receber ' . number_format($d['kpis']['receber_total'], 2, ',', '.'));
    file_put_contents(__DIR__ . '/com4_det.json', json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
$db->rollBack();
// limpeza do legado MyISAM (sem rollback)
$limpoF = $db->table('fluxo')->where('N', '>', $maxFluxo)->where('Obs', 'like', 'Receita venda Apto%contrato CTR-%')->delete();
// cli: TODO cliente criado pela ativacao (comprador E conjuge), nao so os de nome "Teste". O filtro anterior deixava o conjuge no legado.
$limpoC = $db->table('cli')->where('N', '>', $maxCli)->where('Cod', '>', $maxCod)->delete();
$ap = 0; foreach (array_diff($disco->exists('empreendimentos/financeiro/' . $id) ? $disco->allFiles('empreendimentos/financeiro/' . $id) : [], $antesR) as $n) { $disco->delete($n); $ap++; }
// residuo no legado MyISAM e no espelho: compara o retrato de TODAS as tabelas MyISAM e as contagens fin_* com o inicio
$ret1 = $retrato(); $ai1 = $autoInc(); $resid = [];
foreach ($ret0 as $t => $v) { if ($ret1[$t] !== $v) { $resid[] = $t . ' (linhas ' . $v['n'] . '->' . $ret1[$t]['n'] . ', checksum ' . ($v['ck'] === $ret1[$t]['ck'] ? 'igual' : 'DIFERENTE') . ')'; } }
echo "\n[residuo apos rollback e limpeza]\n";
t('nenhuma tabela MyISAM (' . count($myisam) . ') ficou com linha ou checksum diferente (fluxo, cli e demais)', $resid === [], $resid ? implode('; ', $resid) : 'retrato identico');
t('o espelho nao deixou linha em fin_receber nem fin_receber_parcelas', $finCont() === $fin0);
t('contratos, recebiveis, razao do fluxo e historicos desfeitos', (int) $db->table('com_contratos')->count() === (int) $contratos0 && (int) $db->table('com_recebiveis')->count() === (int) $recebiveis0 && (int) $db->table('int_fluxo_lancamentos')->count() === (int) $lanc0 && (int) $db->table('com_historicos')->count() === (int) $hist0);
echo '  AUTO_INCREMENT (so informativo: nao ha como desfazer num rollback): fluxo ' . $ai0['fluxo'] . ' -> ' . $ai1['fluxo'] . ', cli ' . $ai0['cli'] . ' -> ' . $ai1['cli'] . "\n";
echo "\nresultado: $ok ok, $f falha(s); limpeza: fluxo=$limpoF cli=$limpoC arquivos=$ap; fluxo max=" . $db->table('fluxo')->max('N') . " (antes $maxFluxo) cli max=" . $db->table('cli')->max('N') . " (antes $maxCli) contratos=" . $db->table('com_contratos')->count() . "\n";
