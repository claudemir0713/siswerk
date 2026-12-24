<?php
// Comercial etapa 3: reservas. Tudo em transacao desfeita; arquivos de teste removidos.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth; use Illuminate\Support\Facades\Storage; use Illuminate\Http\UploadedFile;
use App\Services\Comercial\ComUnidadeService; use App\Services\Comercial\ComTabelaService; use App\Services\Comercial\ComConsultaService;
use App\Services\Comercial\ComCrmService; use App\Services\Comercial\ComPropostaService; use App\Services\Comercial\ComReservaService;
use App\Services\Terreno\TerrenoException;

config(['comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
function arq($n, $c) { $p = sys_get_temp_dir() . '/' . uniqid('rsv_') . '_' . $n; file_put_contents($p, $c); return new UploadedFile($p, $n, 'application/pdf', null, true); }
$id = (int) $db->table('emp_empreendimentos')->value('id');
$un = new ComUnidadeService(); $tb = new ComTabelaService(); $co = new ComConsultaService(); $crm = new ComCrmService(); $pr = new ComPropostaService(); $rs = new ComReservaService();
$disco = Storage::disk('local'); $pasta = 'empreendimentos/financeiro/' . $id . '/reservas'; $antes = $disco->exists($pasta) ? $disco->allFiles($pasta) : [];
$db->beginTransaction();
try {
    echo "[preparo]\n";
    $db->table('emp_liberacoes')->where('emp_id', $id)->where('destino', 'COMERCIAL')->update(['situacao' => 'LIBERADA']);
    $db->table('emp_viabilidades')->insert(['emp_id' => $id, 'versao' => 9, 'custo_construcao' => 12000000, 'custo_total' => 14000000, 'congelada' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $un->sincronizar($id);
    $tid = $tb->criar($id, ['margem_minima' => '15', 'desconto_max_pct' => '5', 'entrada_min_pct' => '5', 'comissao_pct' => '3', 'tributos_pct' => '4', 'vigencia_ini' => date('Y-m-d'), 'condicoes' => ['entrada_pct' => 10, 'mensais' => 36, 'reforcos' => 6, 'chaves_pct' => 20], 'indices' => ['ate_chaves' => 'CUB-SC', 'apos_chaves' => 'IPCA', 'juros_apos_pct' => '0,8']]);
    $tb->submeter($id, $tid); $tb->decidir($id, $tid, 'aprovar', 'Aprovada com excecao de margem para o teste'); $tb->publicar($id, $tid);
    $u = []; foreach (['A-201', 'A-202', 'A-301', 'A-302'] as $n) { $u[$n] = $db->table('emp_unidades')->where('emp_id', $id)->where('numero', $n)->first(); }
    $lead = $crm->salvarLead($id, ['tipo_pessoa' => 'PF', 'nome' => 'Maria Compradora', 'cpf_cnpj' => '529.982.247-25', 'telefone' => '(47) 99999-1234', 'email' => 'maria@exemplo.com.br', 'origem' => 'PORTAL', 'canal' => 'DIRETO', 'consentimento' => 1, 'criar_oportunidade' => 1, 'unidade_id' => $u['A-201']->id]);
    $mk = function ($un, $preco) use ($id, $lead, $db) { return ['unidade_id' => $un->id, 'preco_proposto' => (string) $preco, 'mensais_qtd' => 36, 'reforcos_qtd' => 6, 'reforcos_pct' => '25', 'entrada_pct' => '10', 'chaves_pct' => '20', 'sinal_valor' => '5000', 'indice_ate' => 'CUB-SC', 'indice_apos' => 'IPCA', 'juros_apos_pct' => '0,8', 'data_chaves' => date('Y-m-d', strtotime('+18 months')), 'validade' => date('Y-m-d', strtotime('+3 days')), 'participantes' => [['lead_id' => $lead['lead'], 'papel' => 'COMPRADOR']]]; };
    $preco = (float) $db->table('com_tabela_itens')->where('tabela_id', $tid)->where('unidade_id', $u['A-201']->id)->value('preco_final');
    $pA = $pr->salvar($id, $mk($u['A-201'], $preco) + ['oportunidade_id' => $lead['oportunidade']]); $pr->enviar($id, $pA);
    $pB = $pr->salvar($id, $mk($u['A-201'], $preco)); $pr->enviar($id, $pB);
    t('duas propostas aprovadas na mesma unidade', $db->table('com_propostas')->whereIn('id', [$pA, $pB])->where('situacao', 'APROVADA')->count() === 2);

    echo "\n[criar reserva]\n";
    t('vencimento no passado recusado', erro(function () use ($rs, $id, $pA) { $rs->criar($id, ['proposta_id' => $pA, 'vencimento' => date('Y-m-d H:i', strtotime('-1 hour'))]); }) !== null);
    t('proposta nao aprovada nao reserva', erro(function () use ($rs, $id, $pr, $mk, $u, $preco, $db) { $x = $pr->salvar($id, $mk($u['A-301'], $preco)); $rs->criar($id, ['proposta_id' => $x]); }) !== null);
    $v0 = (int) $db->table('com_unidades')->where('unidade_id', $u['A-201']->id)->value('versao');
    t('versao da unidade desatualizada (concorrencia) recusada', strpos((string) erro(function () use ($rs, $id, $pA, $v0) { $rs->criar($id, ['proposta_id' => $pA, 'unidade_versao' => $v0 - 1]); }), 'outra pessoa') !== false);
    $r1 = $rs->criar($id, ['proposta_id' => $pA, 'corretor' => 'Corretor 04', 'sinal_previsto' => '5.000,00']);
    $R = $db->table('com_reservas')->where('id', $r1)->first();
    t('reserva criada com numero, proposta, tabela e vencimento padrao', $R->numero === 'RSV-' . $id . '-00001' && (int) $R->proposta_id === $pA && (int) $R->tabela_id === $tid && $R->situacao === 'ATIVA' && strtotime($R->vencimento) > time() + 71 * 3600);
    t('unidade bloqueada como RESERVADA', $db->table('com_unidades')->where('unidade_id', $u['A-201']->id)->value('situacao') === 'RESERVADA');
    t('proposta convertida e oportunidade em RESERVA', $db->table('com_propostas')->where('id', $pA)->value('situacao') === 'CONVERTIDA' && $db->table('com_oportunidades')->where('id', $lead['oportunidade'])->value('etapa') === 'RESERVA');
    t('outra proposta aberta da unidade foi cancelada', $db->table('com_propostas')->where('id', $pB)->value('situacao') === 'CANCELADA');
    t('documentos obrigatorios criados como pendentes', $db->table('com_reserva_documentos')->where('reserva_id', $r1)->where('situacao', 'PENDENTE')->count() === 4);
    t('segunda reserva da mesma unidade impossivel', erro(function () use ($rs, $id, $pB) { $rs->criar($id, ['proposta_id' => $pB]); }) !== null && erro(function () use ($rs, $id, $u) { $rs->criar($id, ['unidade_id' => $u['A-201']->id, 'lead_id' => 1, 'autorizacao' => 'Tentativa de reserva dupla na mesma unidade']); }) !== null);
    t('uma unica reserva viva por unidade', $db->table('com_reservas')->where('unidade_id', $u['A-201']->id)->whereIn('situacao', ['ATIVA', 'EM_ANALISE', 'APROVADA'])->count() === 1);

    echo "\n[reserva por autorizacao]\n";
    t('sem justificativa recusada', erro(function () use ($rs, $id, $u, $lead) { $rs->criar($id, ['unidade_id' => $u['A-202']->id, 'lead_id' => $lead['lead']]); }) !== null);
    $r2 = $rs->criar($id, ['unidade_id' => $u['A-202']->id, 'lead_id' => $lead['lead'], 'autorizacao' => 'Cliente corporativo aguardando proposta formal da diretoria', 'vencimento' => date('Y-m-d H:i', strtotime('+2 days'))]);
    t('reserva autorizada registra origem e quem autorizou', $db->table('com_reservas')->where('id', $r2)->value('origem') === 'AUTORIZACAO' && $db->table('com_reservas')->where('id', $r2)->value('autorizada_por_id') == 1 && $db->table('com_unidades')->where('unidade_id', $u['A-202']->id)->value('situacao') === 'RESERVADA');

    echo "\n[sinal e documentos]\n";
    t('sinal zero recusado', erro(function () use ($rs, $id, $r1) { $rs->registrarSinal($id, $r1, ['valor' => '0', 'forma' => 'PIX']); }) !== null);
    t('sinal com data futura recusado', erro(function () use ($rs, $id, $r1) { $rs->registrarSinal($id, $r1, ['valor' => '1000', 'forma' => 'PIX', 'data_recebimento' => date('Y-m-d', strtotime('+1 day'))]); }) !== null);
    $rs->registrarSinal($id, $r1, ['valor' => '3.000,00', 'forma' => 'PIX', 'documento' => 'E2E123']); $rs->registrarSinal($id, $r1, ['valor' => '2.000,00', 'forma' => 'TRANSFERENCIA']);
    t('sinal recebido vinculado e somado na reserva', abs((float) $db->table('com_reservas')->where('id', $r1)->value('sinal_recebido') - 5000) < 0.001 && $db->table('com_reserva_sinais')->where('reserva_id', $r1)->count() === 2);
    t('extensao invalida recusada', erro(function () use ($rs, $id, $r1) { $rs->anexarDocumento($id, $r1, 'IDENTIFICACAO', arq('x.exe', 'mz')); }) !== null);
    $rs->anexarDocumento($id, $r1, 'IDENTIFICACAO', arq('rg.pdf', 'versao1'));
    $d1 = $db->table('com_reserva_documentos')->where('reserva_id', $r1)->where('tipo', 'IDENTIFICACAO')->first();
    t('documento anexado com SHA-256', $d1->situacao === 'RECEBIDO' && $d1->hash_sha256 === hash('sha256', 'versao1') && $disco->exists($d1->caminho));
    $rs->anexarDocumento($id, $r1, 'IDENTIFICACAO', arq('rg2.pdf', 'versao2'));
    t('substituir preserva o arquivo anterior e registra o hash antigo', $disco->exists($d1->caminho) && $db->table('com_historicos')->where('entidade', 'RESERVA')->where('entidade_id', $r1)->where('acao', 'DOCUMENTO DA RESERVA ANEXADO')->count() === 2);
    $doc = $rs->documento($id, $d1->id);
    t('download resolve o documento da empresa', $doc->caminho !== null);

    echo "\n[analise cadastral]\n";
    $rs->iniciarAnalise($id, $r1);
    t('aprovar sem todos os documentos recusado', strpos((string) erro(function () use ($rs, $id, $r1) { $rs->decidirAnalise($id, $r1, 'aprovar', 'Cadastro conferido pela area comercial'); }), 'pendentes') !== false);
    foreach (['COMPROVANTE_RESIDENCIA', 'COMPROVANTE_RENDA', 'ESTADO_CIVIL'] as $tp) { $rs->anexarDocumento($id, $r1, $tp, arq($tp . '.pdf', $tp)); }
    t('parecer curto recusado', erro(function () use ($rs, $id, $r1) { $rs->decidirAnalise($id, $r1, 'aprovar', 'ok'); }) !== null);
    $rs->decidirAnalise($id, $r1, 'aprovar', 'Cadastro conferido, renda compativel com o fluxo');
    t('reserva APROVADA apos analise', $db->table('com_reservas')->where('id', $r1)->value('situacao') === 'APROVADA' && $db->table('com_reservas')->where('id', $r1)->value('analise') === 'APROVADA');
    t('iniciar analise fora de ativa recusado', erro(function () use ($rs, $id, $r1) { $rs->iniciarAnalise($id, $r1); }) !== null);

    echo "\n[prorrogacao]\n";
    $venc = $db->table('com_reservas')->where('id', $r2)->value('vencimento');
    t('novo vencimento anterior ao atual recusado', erro(function () use ($rs, $id, $r2, $venc) { $rs->prorrogar($id, $r2, date('Y-m-d H:i', strtotime($venc) - 3600), 'Cliente pediu mais tempo para decidir'); }) !== null);
    t('prorrogacao sem justificativa recusada', erro(function () use ($rs, $id, $r2, $venc) { $rs->prorrogar($id, $r2, date('Y-m-d H:i', strtotime($venc) + 86400), 'curta'); }) !== null);
    $rs->prorrogar($id, $r2, date('Y-m-d H:i', strtotime($venc) + 86400), 'Cliente pediu mais um dia para decidir');
    t('prorrogada com historico e contador', $db->table('com_reservas')->where('id', $r2)->value('prorrogacoes') == 1 && $db->table('com_reserva_prorrogacoes')->where('reserva_id', $r2)->count() === 1 && strtotime($db->table('com_reservas')->where('id', $r2)->value('vencimento')) > strtotime($venc));

    echo "\n[liberacao por vencimento]\n";
    // r2 sem sinal, sem analise: vence e libera. r1 com sinal: so sinaliza.
    $db->table('com_reservas')->whereIn('id', [$r1, $r2])->update(['vencimento' => date('Y-m-d H:i:s', strtotime('-1 hour'))]);
    $rr = $rs->liberarVencidas($id, 'JOB');
    t('sem sinal/analise: vencida e liberada', $db->table('com_reservas')->where('id', $r2)->value('situacao') === 'VENCIDA' && $db->table('com_unidades')->where('unidade_id', $u['A-202']->id)->value('situacao') === 'DISPONIVEL', json_encode($rr));
    t('com sinal e analise aprovada: nao libera, fica pendente de decisao', $db->table('com_reservas')->where('id', $r1)->value('situacao') === 'APROVADA' && $db->table('com_reservas')->where('id', $r1)->value('vencida_pendente') == 1 && $db->table('com_unidades')->where('unidade_id', $u['A-201']->id)->value('situacao') === 'RESERVADA');
    $h = $db->table('com_historicos')->where('entidade', 'RESERVA')->where('entidade_id', $r1)->where('acao', 'like', 'RESERVA VENCIDA%')->count();
    $rs->liberarVencidas($id, 'JOB');
    t('job idempotente: nao duplica o aviso', $db->table('com_historicos')->where('entidade', 'RESERVA')->where('entidade_id', $r1)->where('acao', 'like', 'RESERVA VENCIDA%')->count() === $h && $h === 1);
    t('historico do job com origem JOB', $db->table('com_historicos')->where('entidade_id', $r2)->where('acao', 'RESERVA VENCIDA E LIBERADA')->where('origem', 'JOB')->exists());
    // excecao: reserva sem sinal mas com bloqueio de liberacao
    $r3 = $rs->criar($id, ['unidade_id' => $u['A-301']->id, 'lead_id' => $lead['lead'], 'autorizacao' => 'Reserva especial para cliente estrategico da diretoria', 'vencimento' => date('Y-m-d H:i', strtotime('+1 day'))]);
    t('bloqueio sem motivo recusado', erro(function () use ($rs, $id, $r3) { $rs->bloquearLiberacao($id, $r3, true, 'x'); }) !== null);
    $rs->bloquearLiberacao($id, $r3, true, 'Aguardando assinatura do cliente na proxima semana');
    $db->table('com_reservas')->where('id', $r3)->update(['vencimento' => date('Y-m-d H:i:s', strtotime('-1 hour'))]);
    $rs->liberarVencidas($id, 'JOB');
    t('excecao registrada impede a liberacao automatica', $db->table('com_reservas')->where('id', $r3)->value('situacao') === 'ATIVA' && $db->table('com_reservas')->where('id', $r3)->value('vencida_pendente') == 1);
    $rs->prorrogar($id, $r3, date('Y-m-d H:i', strtotime('+2 days')), 'Prorrogada apos contato com o cliente estrategico');
    t('prorrogar limpa a pendencia de decisao', $db->table('com_reservas')->where('id', $r3)->value('vencida_pendente') == 0);
    Auth::logout();
    $db->table('com_reservas')->where('id', $r3)->update(['bloqueia_liberacao' => 0, 'vencimento' => date('Y-m-d H:i:s', strtotime('-1 hour'))]);
    $rj = $rs->liberarVencidas(null, 'JOB');
    t('job roda sem usuario logado (console)', $db->table('com_reservas')->where('id', $r3)->value('situacao') === 'VENCIDA' && $rj['liberadas'] >= 1, json_encode($rj));
    Auth::loginUsingId(1);

    echo "\n[cancelamento]\n";
    t('cancelar sem motivo recusado', erro(function () use ($rs, $id, $r1) { $rs->cancelar($id, $r1, 'x', 'RETIDO'); }) !== null);
    t('sinal recebido exige destino', strpos((string) erro(function () use ($rs, $id, $r1) { $rs->cancelar($id, $r1, 'Cliente desistiu da compra da unidade', null); }), 'destino do sinal') !== false);
    $rs->cancelar($id, $r1, 'Cliente desistiu da compra da unidade', 'DEVOLVIDO');
    t('cancelada com destino do sinal, unidade liberada e historico preservado', $db->table('com_reservas')->where('id', $r1)->value('situacao') === 'CANCELADA' && $db->table('com_reservas')->where('id', $r1)->value('sinal_destino') === 'DEVOLVIDO' && $db->table('com_unidades')->where('unidade_id', $u['A-201']->id)->value('situacao') === 'DISPONIVEL' && $db->table('com_reservas')->where('id', $r1)->exists());
    t('reserva cancelada nao aceita mais operacoes', erro(function () use ($rs, $id, $r1) { $rs->registrarSinal($id, $r1, ['valor' => '100', 'forma' => 'PIX']); }) !== null);

    echo "\n[consulta]\n";
    $d = $co->detalhe($id);
    t('detalhe traz reservas com documentos e KPIs', count($d['reservas']) === 3 && isset($d['kpis']['reservas_ativas']) && count($d['reservas'][0]->documentos) === 4);
    file_put_contents(__DIR__ . '/com3_det.json', json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$db->rollBack();
$ap = 0; foreach (array_diff($disco->exists($pasta) ? $disco->allFiles($pasta) : [], $antes) as $n) { $disco->delete($n); $ap++; }
echo "\nresultado: $ok ok, $f falha(s); limpeza: $ap arquivo(s); reservas=" . $db->table('com_reservas')->count() . " propostas=" . $db->table('com_propostas')->count() . "\n";
