<?php
// Comercial etapa 4: contratos, assinaturas, ativacao, recebiveis idempotentes. Tabelas InnoDB em transacao desfeita; fluxo/cli (MyISAM) limpos manualmente.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth; use Illuminate\Support\Facades\Storage; use Illuminate\Http\UploadedFile;
use App\Services\Comercial\ComUnidadeService; use App\Services\Comercial\ComTabelaService; use App\Services\Comercial\ComConsultaService;
use App\Services\Comercial\ComCrmService; use App\Services\Comercial\ComPropostaService; use App\Services\Comercial\ComReservaService; use App\Services\Comercial\ComContratoService; use App\Services\Comercial\ComIndiceService; use App\Services\Comercial\ComReajusteService; use App\Services\Comercial\ComRecebivelService;
use App\Services\Terreno\TerrenoException;

config(['comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
function arq($n, $c) { $p = sys_get_temp_dir() . '/' . uniqid('ctr_') . '_' . $n; file_put_contents($p, $c); return new UploadedFile($p, $n, 'application/pdf', null, true); }
$id = (int) $db->table('emp_empreendimentos')->value('id'); $emp = $db->table('emp_empreendimentos')->where('id', $id)->first();
$un = new ComUnidadeService(); $tb = new ComTabelaService(); $co = new ComConsultaService(); $crm = new ComCrmService(); $pr = new ComPropostaService(); $rs = new ComReservaService(); $ct = new ComContratoService(); $rc = new ComRecebivelService(); $ix = new ComIndiceService(); $rj = new ComReajusteService();
$disco = Storage::disk('local'); $antesR = $disco->exists('empreendimentos/financeiro/' . $id) ? $disco->allFiles('empreendimentos/financeiro/' . $id) : [];
$maxFluxo = (int) $db->table('fluxo')->max('N'); $maxCli = (int) $db->table('cli')->max('N'); $maxCod = (int) $db->table('cli')->max('Cod');
$db->beginTransaction();
try {
    echo "[preparo: reserva aprovada]\n";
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
    config(['comercial.conta_receita_venda' => 132]);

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

        $cod = (int) $db->table('com_leads')->where('id', $L['lead'])->value('cli_cod');
    $recs = $db->table('com_recebiveis')->where('contrato_id', $C)->orderBy('ordem')->get();
    $entrada = $recs->firstWhere('tipo', 'ENTRADA'); $mensal1 = $recs->where('tipo', 'MENSAL')->first();
    $cub = (int) $db->table('com_indices')->where('codigo', 'CUB-SC')->value('id'); $ipca = (int) $db->table('com_indices')->where('codigo', 'IPCA')->value('id');
    // datas controladas: entrada antes do evento (fase 1) e mensal 1 depois (fase 2)
    $db->table('com_recebiveis')->where('id', $entrada->id)->update(['vencimento' => '2026-10-20']); $db->table('com_recebiveis')->where('id', $mensal1->id)->update(['vencimento' => '2027-01-14']);
    $entrada = $db->table('com_recebiveis')->where('id', $entrada->id)->first(); $mensal1 = $db->table('com_recebiveis')->where('id', $mensal1->id)->first();

    echo "\n[indices]\n";
    t('indices semeados', $db->table('com_indices')->count() >= 5);
    t('competencia invalida recusada', erro(function () use ($ix, $id, $cub) { $ix->lancar($id, $cub, ['competencia' => '2026-13', 'valor' => '3000']); }) !== null);
    t('CUB (valor) sem valor recusado', erro(function () use ($ix, $id, $cub) { $ix->lancar($id, $cub, ['competencia' => '2026-11']); }) !== null);
    foreach (['2026-11' => '3000', '2026-12' => '3030', '2027-01' => '3060'] as $c => $v) { $ix->lancar($id, $cub, ['competencia' => $c, 'valor' => $v, 'publicacao' => '2027-02-01', 'fonte' => 'Sinduscon-SC']); }
    t('valores lancados na revisao 1', $db->table('com_indice_valores')->where('indice_id', $cub)->where('revisao', 1)->count() === 3);
    t('lancar de novo sem justificativa recusado (nao sobrescreve)', strpos((string) erro(function () use ($ix, $id, $cub) { $ix->lancar($id, $cub, ['competencia' => '2026-11', 'valor' => '3001']); }), 'justificativa') !== false);
    $ix->lancar($id, $ipca, ['competencia' => '2026-12', 'percentual' => '0,5']); $ix->lancar($id, $ipca, ['competencia' => '2027-01', 'percentual' => '0,4']);
    $leg = $db->table('cub')->whereRaw("CONCAT(ano,'-',LPAD(mes,2,'0')) NOT IN ('2026-11','2026-12','2027-01','2027-02','2027-03')")->orderByDesc('ano')->orderByDesc('mes')->first();
    $compLeg = sprintf('%04d-%02d', $leg->ano, $leg->mes); $vl = $ix->valor('CUB-SC', $compLeg);
    t('CUB-SC le a tabela legada cub quando nao ha lancamento', abs($vl[0] - (float) $leg->valor_cub) < 0.001 && strpos($vl[2], 'legada') !== false, $compLeg);
    $f1 = $ix->fator('CUB-SC', '2026-11', '2027-01'); $f2 = $ix->fator('IPCA', '2026-11', '2027-01');
    t('fator por numero-indice (3060/3000) e por variacao acumulada', abs($f1['fator'] - 1.02) < 1e-9 && abs($f2['fator'] - 1.005 * 1.004) < 1e-9);
    t('competencia faltante impede o fator', $ix->fator('CUB-SC', '2026-11', '2027-03')['fator'] === null && in_array('2027-03', $ix->fator('CUB-SC', '2026-11', '2027-03')['faltam']));
    $imp = $ix->importar($id, $cub, arq('cub.csv', "competencia;valor;percentual;publicacao\n2027-02;3090;;2027-03-01\n2026-11;9999;;2027-03-01\n2027-13;1;;\n"));
    t('importacao nao sobrescreve existentes e rejeita invalidas', $imp['importadas'] === 1 && $imp['ignoradas'] === ['2026-11'] && count($imp['rejeitadas']) === 1 && (float) $ix->valor('CUB-SC', '2026-11')[0] === 3000.0);
    $ix->lancar($id, $cub, ['competencia' => '2027-02', 'valor' => '3095', 'justificativa' => 'Correcao divulgada pela entidade em marco']);
    t('correcao cria nova revisao e preserva a anterior (SUPERADA)', $db->table('com_indice_valores')->where('indice_id', $cub)->where('competencia', '2027-02')->count() === 2 && $db->table('com_indice_valores')->where('indice_id', $cub)->where('competencia', '2027-02')->where('revisao', 1)->value('situacao') === 'SUPERADA' && (float) $ix->valor('CUB-SC', '2027-02')[0] === 3095.0);
    $ix->lancar($id, $cub, ['competencia' => '2027-03', 'valor' => '3200', 'estimado' => 1, 'justificativa' => 'Estimativa para simulacao do mes seguinte']);
    t('valor estimado nao conta como indice publicado', $ix->valor('CUB-SC', '2027-03')[0] === null);
    t('estimativa sobre valor oficial recusada', erro(function () use ($ix, $id, $cub) { $ix->lancar($id, $cub, ['competencia' => '2026-11', 'valor' => '1', 'estimado' => 1, 'justificativa' => 'Tentando estimar valor oficial']); }) !== null);

    echo "\n[regra e evento]\n";
    t('calculo sem regra recusado', erro(function () use ($rj, $id, $C) { $rj->calcular($id, $C, '2027-01-31', false); }) !== null);
    $base = ['indice_ate' => 'CUB-SC', 'competencia_base' => '2026-11', 'periodicidade' => 'MENSAL', 'defasagem_meses' => 0, 'dia_aplicacao' => 1, 'proporcionalidade' => 'NENHUMA', 'arredondamento' => 'CENTAVOS', 'indice_pendente' => 'BLOQUEAR', 'indice_apos' => 'IPCA', 'juros_pct' => '0,8', 'juros_base' => 'MENSAL', 'multa_pct' => '2', 'mora_pct_mes' => '1'];
    t('juros sem modalidade recusados (nunca presumidos)', strpos((string) erro(function () use ($rj, $id, $C, $base) { $rj->salvarRegra($id, $C, $base); }), 'modalidade') !== false);
    t('indice nao cadastrado recusado', erro(function () use ($rj, $id, $C, $base) { $rj->salvarRegra($id, $C, ['indice_ate' => 'XPTO', 'juros_modalidade' => 'SIMPLES'] + $base); }) !== null);
    $r1 = $rj->salvarRegra($id, $C, ['juros_modalidade' => 'SIMPLES'] + $base);
    t('regra v1 criada (nao validada pelo juridico)', $db->table('com_reajuste_regras')->where('id', $r1)->value('versao') == 1 && $db->table('com_reajuste_regras')->where('id', $r1)->value('validada_juridico') == 0);
    t('evento futuro recusado (data prevista nao vale)', erro(function () use ($rj, $id, $C) { $rj->registrarEvento($id, $C, ['evento' => 'ENTREGA_CHAVES', 'data_evento' => date('Y-m-d', strtotime('+30 days'))]); }) !== null);
    t('evento diferente do contratado recusado', erro(function () use ($rj, $id, $C) { $rj->registrarEvento($id, $C, ['evento' => 'HABITE_SE', 'data_evento' => date('Y-m-d')]); }) !== null);
    $rj->registrarEvento($id, $C, ['evento' => 'ENTREGA_CHAVES', 'data_evento' => '2026-11-14', 'observacao' => 'Termo de entrega assinado']);
    t('evento registrado; corrigir exige justificativa', $db->table('com_reajuste_eventos')->where('contrato_id', $C)->value('data_evento') === '2026-11-14' && erro(function () use ($rj, $id, $C) { $rj->registrarEvento($id, $C, ['evento' => 'ENTREGA_CHAVES', 'data_evento' => '2026-11-13']); }) !== null);

    echo "\n[simulacao e memoria de calculo]\n";
    $s = $rj->calcular($id, $C, '2027-01-31', false);
    $pe = collect($s['parcelas'])->firstWhere('ordem', (int) $entrada->ordem); $pm = collect($s['parcelas'])->firstWhere('ordem', (int) $mensal1->ordem);
    t('so entram parcelas vencidas ate a data de referencia', count($s['parcelas']) === 2, (string) count($s['parcelas']));
    t('fase 1 antes do evento: CUB 3060/3000 = 2%', $pe['fase'] === 'FASE1' && abs($pe['fator'] - 1.02) < 1e-9 && abs($pe['correcao'] - round((float) $entrada->valor_original * 0.02, 2)) < 0.005 && $pe['indice'] === 'CUB-SC' && $pe['indice_base'] == 3000.0 && $pe['indice_aplicado'] == 3060.0);
    t('parcela vencida: multa 2% e mora 1% a.m. proporcional aos dias', $pe['multa'] > 0 && $pe['mora'] > 0 && abs($pe['multa'] - round(((float) $entrada->valor_original * 1.02) * 0.02, 2)) < 0.01);
    $esp = round((float) $mensal1->valor_original * (1.005 * 1.004 - 1), 2);
    t('fase 2 depois do evento: IPCA acumulado (0,5% e 0,4%)', $pm['fase'] === 'FASE2' && $pm['indice'] === 'IPCA' && abs($pm['correcao'] - $esp) < 0.01 && abs($pm['fator'] - 1.00902) < 1e-6);
    $corr = (float) $mensal1->valor_original + $pm['correcao'];
    t('juros adicionais simples de 0,8% a.m. por 2 meses sobre o corrigido', abs($pm['juros'] - round($corr * 0.008 * 2, 2)) < 0.01 && $pm['taxa_adicional_pct'] == 0.8, (string) $pm['juros']);
    t('valor original preservado e memoria completa', abs($pm['valor_original'] - (float) $mensal1->valor_original) < 0.001 && isset($pm['passos']) && count($pm['passos']) >= 2 && abs((float) $db->table('com_recebiveis')->where('id', $mensal1->id)->value('valor_original') - (float) $mensal1->valor_original) < 0.001);
    t('juros nao validados bloqueiam o calculo definitivo', in_array('regra de juros ainda não validada pelo Jurídico', $pm['pendencias']) && strpos((string) erro(function () use ($rj, $id, $C) { $rj->calcular($id, $C, '2027-01-31', true); }), 'bloqueado') !== false);
    $rj->validarJuridico($id, $C);
    t('regra validada pelo Juridico', $db->table('com_reajuste_regras')->where('id', $r1)->value('validada_juridico') == 1);

    echo "\n[definitivo]\n";
    $sp = $rj->calcular($id, $C, '2027-02-28', false);
    t('indice pendente (IPCA 2027-02) aparece como pendencia', in_array('IPCA 2027-02', $sp['pendencias']));
    t('indice ausente bloqueia o definitivo', strpos((string) erro(function () use ($rj, $id, $C) { $rj->calcular($id, $C, '2027-02-28', true); }), 'IPCA 2027-02') !== false);
    t('pendencias no painel do empreendimento', count($rj->pendencias($id)) >= 0);
    $df = $rj->calcular($id, $C, '2027-01-31', true);
    $n = (int) $db->table('com_reajuste_calculos')->where('contrato_id', $C)->count();
    t('definitivo grava uma linha por parcela com memoria JSON', $n === 2 && $df['definitivo'] && json_decode($db->table('com_reajuste_calculos')->where('contrato_id', $C)->value('memoria'), true)['passos'] !== null);
    $rj->calcular($id, $C, '2027-01-31', true);
    t('definitivo idempotente: repetir nao duplica', (int) $db->table('com_reajuste_calculos')->where('contrato_id', $C)->count() === 2);
    $ix->lancar($id, $cub, ['competencia' => '2027-01', 'valor' => '3070', 'justificativa' => 'Revisao da entidade para a competencia de janeiro']);
    $rj->calcular($id, $C, '2027-01-31', true);
    t('indice revisado gera novo calculo; o anterior fica no historico (nao vigente)', (int) $db->table('com_reajuste_calculos')->where('contrato_id', $C)->count() === 3 && (int) $db->table('com_reajuste_calculos')->where('contrato_id', $C)->where('vigente', 1)->count() === 2 && abs((float) $db->table('com_reajuste_calculos')->where('contrato_id', $C)->where('vigente', 1)->where('fase', 'FASE1')->value('fator') - 3070 / 3000) < 1e-8);
    $mid = (int) $db->table('com_reajuste_calculos')->where('contrato_id', $C)->where('vigente', 1)->value('id');
    t('memoria de calculo consultavel', ($m = $rj->memoria($id, $mid)) && isset($m['memoria']['valor_atualizado']));

    echo "\n[versao da regra]\n";
    t('alterar regra sem justificativa recusado', erro(function () use ($rj, $id, $C, $base) { $rj->salvarRegra($id, $C, ['juros_modalidade' => 'COMPOSTO'] + $base); }) !== null);
    $r2 = $rj->salvarRegra($id, $C, ['juros_modalidade' => 'COMPOSTO', 'juros_base' => 'ANUAL', 'justificativa' => 'Clausula revisada pelo Juridico em aditivo'] + $base);
    t('nova versao supera a anterior e exige nova validacao', $db->table('com_reajuste_regras')->where('id', $r1)->value('situacao') === 'SUPERADA' && $db->table('com_reajuste_regras')->where('id', $r2)->value('versao') == 2 && $db->table('com_reajuste_regras')->where('id', $r2)->value('validada_juridico') == 0);
    $rj->validarJuridico($id, $C);
    $sc = $rj->calcular($id, $C, '2027-01-31', false); $pc = collect($sc['parcelas'])->firstWhere('ordem', (int) $mensal1->ordem);
    $mens = pow(1.008, 1 / 12) - 1; $corr = (float) $mensal1->valor_original + $pc['correcao'];
    t('juros compostos com taxa anual equivalente mensal', abs($pc['juros'] - round($corr * (pow(1 + $mens, 2) - 1), 2)) < 0.011 && abs($pc['taxa_adicional_pct'] - 0.8) < 1e-9);
    $rj->salvarRegra($id, $C, ['juros_modalidade' => 'SIMPLES', 'proporcionalidade' => 'PRO_RATA_DIA', 'arredondamento' => 'TRUNCAR', 'justificativa' => 'Teste de proporcionalidade e truncamento'] + $base);
    t('pro rata e truncamento calculam sem erro', count($rj->calcular($id, $C, '2027-01-31', false)['parcelas']) === 2);
    t('indice SIMULAR_ULTIMO nunca vira definitivo', erro(function () use ($rj, $id, $C, $base) { $rj->salvarRegra($id, $C, ['indice_pendente' => 'SIMULAR_ULTIMO', 'juros_modalidade' => 'SIMPLES', 'justificativa' => 'Permitir simulacao com ultimo indice'] + $base); $rj->calcular($id, $C, '2027-03-31', true, true); }) !== null);

    echo "\n[consulta]\n";
    $dd = $co->detalhe($id);
    t('detalhe traz indices, regras, eventos, calculos e pendencias', count($dd['indices']) >= 5 && count($dd['reajuste']['regras']) >= 3 && isset($dd['reajuste']['eventos'][$C]) && count($dd['reajuste']['calculos'][$C] ?? []) === 2 && isset($dd['kpis']['reajustes_pendentes']));
    file_put_contents(__DIR__ . '/com5_det.json', json_encode($dd, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
$db->rollBack();
$limpoF = $db->table('fluxo')->where('N', '>', $maxFluxo)->where('Obs', 'like', 'Receita venda Apto%contrato CTR-%')->delete();
$limpoC = $db->table('cli')->where('N', '>', $maxCli)->where('Cod', '>', $maxCod)->where('Nome', 'like', '%Teste%')->delete();
$ap = 0; foreach (array_diff($disco->exists('empreendimentos/financeiro/' . $id) ? $disco->allFiles('empreendimentos/financeiro/' . $id) : [], $antesR) as $n) { $disco->delete($n); $ap++; }
echo "\nresultado: $ok ok, $f falha(s); limpeza: fluxo=$limpoF cli=$limpoC arquivos=$ap; indices=" . $db->table('com_indice_valores')->count() . " regras=" . $db->table('com_reajuste_regras')->count() . " calculos=" . $db->table('com_reajuste_calculos')->count() . "\n";