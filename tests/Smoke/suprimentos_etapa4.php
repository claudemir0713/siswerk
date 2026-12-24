<?php
// Suprimentos etapa 4: contratos (aprovacao por alcada, minuta, assinaturas, ativacao), controle orcamentario compartilhado e aditivos.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth; use Illuminate\Support\Facades\Storage; use Illuminate\Http\UploadedFile;
use App\Services\Suprimentos\SupPlanoService; use App\Services\Suprimentos\SupConsultaService; use App\Services\Suprimentos\SupPermissao; use App\Services\Suprimentos\SupAlcadaService; use App\Services\Suprimentos\SupPedidoService; use App\Services\Suprimentos\SupContratoService;
use App\Services\Terreno\TerrenoException;

config(['suprimentos.administradores' => [1], 'comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $central = DB::connection(config('database.default')); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
function arq($n, $c) { $p = sys_get_temp_dir() . '/' . uniqid('ctr_') . '_' . $n; file_put_contents($p, $c); return new UploadedFile($p, $n, 'application/pdf', null, true); }
$pl = new SupPlanoService(); $al = new SupAlcadaService(); $co = new SupConsultaService(); $pd = new SupPedidoService(); $ct = new SupContratoService();
$maxCod = (int) $db->table('cli')->max('Cod'); $disco = Storage::disk('local'); $antesR = $disco->exists('empreendimentos/financeiro') ? $disco->allFiles('empreendimentos/financeiro') : [];
$central->beginTransaction(); $db->beginTransaction();
$id = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-SUP', 'nome' => 'Empreendimento de teste de Suprimentos', 'ca_cod' => 2903, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);
try {
    $nomes = $central->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')->where('bases.base', 'financeiro')->where('users.id', '<>', 1)->orderBy('users.id')->pluck('users.name', 'users.id')->all();
    $ids = array_keys($nomes); $u2 = (int) $ids[0]; $u3 = (int) ($ids[1] ?? $ids[0]); $hoje = date('Y-m-d'); $conta = (int) $db->table('conta')->value('Cod');
    $forn = $db->table('cli')->where('Forn', -1)->orderBy('Cod')->limit(2)->pluck('Razao', 'Cod')->all(); $k = 0; while (count($forn) < 2) { $k++; $cod = $maxCod + $k; $db->table('cli')->insert(['Cod' => $cod, 'Razao' => 'Empreiteira Teste ' . $k, 'Forn' => -1, 'Cli' => 0]); $forn[$cod] = 'x'; } [$fA, $fB] = array_keys($forn); $cliNaoForn = (int) $db->table('cli')->where('Forn', '<>', -1)->value('Cod');
    $menu = $central->table('menu')->where('rota', 'sup.index')->value('id'); foreach (array_unique([$u2, $u3]) as $u) { $central->table('menu_usuario')->insert(['usuarioId' => $u, 'menuId' => $menu, 'created_at' => now(), 'updated_at' => now()]); }
    $perm = function ($u, $acoes) use ($db) { $db->table('sup_permissoes')->where('usuario_id', $u)->delete(); foreach ($acoes as $a) { $db->table('sup_permissoes')->insert(['usuario_id' => $u, 'acao' => $a, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]); } SupPermissao::limpar(); };
    $como = function ($u) { Auth::loginUsingId($u); SupPermissao::limpar(); };
    // orcamento e plano com 2 itens de contratacao e 1 material
    $oid = (int) $db->table('orc_orcamentos')->insertGetId(['emp_id' => $id, 'versao' => 1, 'pacote_id' => (int) $db->table('prj_pacotes')->insertGetId(['emp_id' => $id, 'versao' => 1, 'data_base' => date('Y-m-d'), 'situacao' => 'LIBERADO', 'created_at' => now(), 'updated_at' => now()]), 'situacao' => 'APROVADO', 'total' => 900000, 'compras_geradas_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $ins = function ($tipo, $prod, $desc, $und, $liq, $val) use ($db, $oid) { $db->table('orc_compras')->insert(['orc_id' => $oid, 'tipo' => $tipo, 'prod_id' => $prod, 'descricao' => $desc, 'unidade' => $und, 'mes' => '2027-02', 'qtd_bruta' => $liq, 'qtd_liquida' => $liq, 'valor_estimado' => $val, 'sem_produto' => 0]); };
    $ins('CONTRATACAO', null, 'Alvenaria — empreiteira', 'M2', 500, 30000); $ins('CONTRATACAO', null, 'Reboco interno', 'M2', 300, 12000); $ins('MATERIAL', 1, 'CIMENTO VOTORAN 50KG', 'UN', 100, 3500);
    $p1 = $pl->gerar($id); $pi = function ($d) use ($db, $p1) { return $db->table('sup_plano_itens')->where('plano_id', $p1)->where('descricao', 'like', $d . '%')->first(); };
    $alv = $pi('Alvenaria'); $reb = $pi('Reboco'); $cim = $pi('CIMENTO');
    $dados = function ($extra = []) use ($fA, $conta, $alv, $reb) { return $extra + ['tipo' => 'EMPREITADA', 'fornecedor_cli' => $fA, 'objeto' => 'Execução de alvenaria e reboco interno do bloco A', 'retencao_pct' => '5', 'garantia_pct' => '5', 'garantias' => 'Seguro garantia', 'prazo_inicio' => date('Y-m-d', strtotime('+10 days')), 'prazo_fim' => date('Y-m-d', strtotime('+120 days')), 'conta_id' => $conta,
        'itens' => [['plano_item_id' => $alv->id, 'quantidade' => '500', 'vlr_unit' => '58'], ['plano_item_id' => $reb->id, 'quantidade' => '100', 'vlr_unit' => '40']],
        'parcelas' => [['descricao' => 'Mobilização', 'percentual' => '30', 'vencimento' => date('Y-m-d', strtotime('+15 days')), 'condicao' => 'Início dos serviços'], ['descricao' => 'Medição intermediária', 'percentual' => '40', 'vencimento' => date('Y-m-d', strtotime('+60 days')), 'condicao' => '50% do avanço físico'], ['descricao' => 'Entrega final', 'percentual' => '30', 'vencimento' => date('Y-m-d', strtotime('+120 days')), 'condicao' => 'Termo de recebimento']]]; };

    echo "[criacao e validacoes]\n";
    $perm($u2, ['visualizar', 'contratar']); $perm($u3, ['visualizar', 'aprovar_contrato']);
    t('tipo invalido recusado', erro(function () use ($ct, $id, $dados) { $ct->criar($id, $dados(['tipo' => 'XX'])); }) !== null);
    t('cliente que nao e fornecedor recusado', $cliNaoForn ? erro(function () use ($ct, $id, $dados, $cliNaoForn) { $ct->criar($id, $dados(['fornecedor_cli' => $cliNaoForn])); }) !== null : true);
    t('objeto curto recusado', erro(function () use ($ct, $id, $dados) { $ct->criar($id, $dados(['objeto' => 'curto'])); }) !== null);
    t('retencao acima de 20% recusada', erro(function () use ($ct, $id, $dados) { $ct->criar($id, $dados(['retencao_pct' => '25'])); }) !== null);
    t('garantia acima de 10% recusada', erro(function () use ($ct, $id, $dados) { $ct->criar($id, $dados(['garantia_pct' => '11'])); }) !== null);
    t('prazo final antes do inicio recusado', erro(function () use ($ct, $id, $dados) { $ct->criar($id, $dados(['prazo_fim' => date('Y-m-d', strtotime('+1 day'))])); }) !== null);
    t('conta invalida recusada', erro(function () use ($ct, $id, $dados) { $ct->criar($id, $dados(['conta_id' => 99999999])); }) !== null);
    t('sem itens recusado', erro(function () use ($ct, $id, $dados) { $ct->criar($id, $dados(['itens' => []])); }) !== null);
    t('item repetido recusado', erro(function () use ($ct, $id, $dados, $alv) { $ct->criar($id, $dados(['itens' => [['plano_item_id' => $alv->id, 'quantidade' => '1', 'vlr_unit' => '1'], ['plano_item_id' => $alv->id, 'quantidade' => '2', 'vlr_unit' => '1']]])); }) !== null);
    t('quantidade ou valor zerado recusado', erro(function () use ($ct, $id, $dados, $alv) { $ct->criar($id, $dados(['itens' => [['plano_item_id' => $alv->id, 'quantidade' => '0', 'vlr_unit' => '10']]])); }) !== null);
    t('item que nao e do plano recusado', erro(function () use ($ct, $id, $dados) { $ct->criar($id, $dados(['itens' => [['plano_item_id' => 99999999, 'quantidade' => '1', 'vlr_unit' => '1']]])); }) !== null);
    t('cronograma que nao soma 100% recusado', strpos((string) erro(function () use ($ct, $id, $dados) { $x = $dados(); $x['parcelas'][2]['percentual'] = '20'; $ct->criar($id, $x); }), '100%') !== false);
    t('vencimento de parcela invalido recusado', erro(function () use ($ct, $id, $dados) { $x = $dados(); $x['parcelas'][0]['vencimento'] = '31/02/2027'; $ct->criar($id, $x); }) !== null);
    t('sem permissao contratar nada e criado', erro(function () use ($ct, $id, $dados, $como, $u3) { $como($u3); try { $ct->criar($id, $dados()); } finally { $como(1); } }) !== null);
    $como($u2); $cA = $ct->criar($id, $dados()); $como(1);
    $CA = $db->table('sup_contratos')->where('id', $cA)->first(); $PA = $db->table('sup_contrato_parcelas')->where('contrato_id', $cA)->orderBy('ordem')->get(); $IA = $db->table('sup_contrato_itens')->where('contrato_id', $cA)->orderBy('id')->get();
    t('contrato em rascunho, numerado, com valor 33.000 e orcado 34.000', $CA->situacao === 'RASCUNHO' && $CA->numero === 'SUPCT-' . $id . '-00001' && abs((float) $CA->valor - 33000) < 0.01 && abs((float) $CA->valor_orcado - 34000) < 0.01 && abs((float) $CA->valor_original - 33000) < 0.01);
    t('cronograma em centavos: 9.900 + 13.200 + 9.900 (ultima absorve o resto)', $PA->count() === 3 && abs((float) $PA[0]->valor - 9900) < 0.005 && abs((float) $PA[1]->valor - 13200) < 0.005 && abs((float) $PA[2]->valor - 9900) < 0.005 && abs($PA->sum('valor') - 33000) < 0.005);
    t('itens ligados ao plano com chave e orcado proporcional', $IA->count() === 2 && strlen($IA[0]->chave) === 40 && abs((float) $IA[0]->orcado_valor - 30000) < 0.01 && abs((float) $IA[0]->valor_total - 29000) < 0.01);
    t('rascunho nao compromete o orcado', abs($pd->controle($id)['totais']['comprometido']) < 0.01);
    t('edicao com versao antiga recusada', strpos((string) erro(function () use ($ct, $id, $cA, $dados) { $ct->salvar($id, $cA, $dados(['versao' => 99])); }), 'outra pessoa') !== false);
    $como($u2); $ct->salvar($id, $cA, $dados(['versao' => 1, 'garantias' => 'Seguro garantia e fianca bancaria'])); $como(1);
    t('edicao incrementa a versao', (int) $db->table('sup_contratos')->where('id', $cA)->value('versao') === 2 && strpos($db->table('sup_contratos')->where('id', $cA)->value('garantias'), 'fianca') !== false);

    echo "\n[aprovacao por alcada e segregacao]\n";
    t('minuta antes de aprovar recusada', erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'minuta'); }) !== null);
    t('aprovar antes de enviar recusado', erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'aprovar', ['parecer' => 'Aprovando sem enviar']); }) !== null);
    $como($u2); $r = $ct->acao($id, $cA, 'enviar_aprovacao'); $como(1);
    $CA = $db->table('sup_contratos')->where('id', $cA)->first(); $alc = json_decode($CA->alcadas, true);
    t('enviado a aprovacao com a alcada de valor (sem excesso sobre o orcado)', $CA->situacao === 'AGUARDA_APROVACAO' && count($alc) === 1 && $alc[0]['tipo'] === 'VALOR_CONTRATO' && abs($alc[0]['valor'] - 33000) < 0.01, $r['message']);
    t('contrato aguardando aprovacao ja compromete o orcado (alvenaria 29.000)', abs(collect($pd->controle($id)['itens'])->firstWhere('descricao', 'Alvenaria — empreiteira')['comprometido'] - 29000) < 0.01);
    t('alteracao depois do envio recusada', erro(function () use ($ct, $id, $cA, $dados) { $ct->salvar($id, $cA, $dados()); }) !== null);
    $como($u2); $perm($u2, ['visualizar', 'contratar', 'aprovar_contrato', 'ativar_contrato']);
    t('quem preparou nao aprova (segregacao)', strpos((string) erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'aprovar', ['parecer' => 'Aprovando o meu contrato']); }), 'segregação') !== false);
    $como($u3);
    t('aprovar sem parecer recusado', erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'aprovar', ['parecer' => 'ok']); }) !== null);
    t('aprovador sem alcada de valor recusado', strpos((string) erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'aprovar', ['parecer' => 'Aprovando sem ter alcada']); }), 'alçada') !== false);
    $como(1); $al->salvar($id, ['tipo_operacao' => 'VALOR_CONTRATO', 'usuario_id' => $u3, 'limite' => '10000']); $como($u3);
    t('alcada de R$ 10.000 nao cobre o contrato de R$ 33.000', erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'aprovar', ['parecer' => 'Alcada pequena demais']); }) !== null);
    $como(1); $db->table('sup_alcadas')->where('usuario_id', $u3)->update(['limite' => 50000]); $como($u3);
    $ct->acao($id, $cA, 'aprovar', ['parecer' => 'Preco abaixo do orcado, fornecedor com bom historico']); $como(1);
    $CA = $db->table('sup_contratos')->where('id', $cA)->first();
    t('aprovado com decisor, data e parecer', $CA->situacao === 'APROVADO' && (int) $CA->decidido_por_id === $u3 && $CA->decidido_em && $CA->parecer);
    // reprovacao em outro contrato
    $como($u2); $cB = $ct->criar($id, $dados(['fornecedor_cli' => $fB, 'itens' => [['plano_item_id' => $reb->id, 'quantidade' => '50', 'vlr_unit' => '40']]])); $ct->acao($id, $cB, 'enviar_aprovacao'); $como($u3);
    $ct->acao($id, $cB, 'reprovar', ['parecer' => 'Escopo incompleto, revisar o cronograma']); $como(1);
    t('reprovado volta a rascunho com parecer e pode ser editado', $db->table('sup_contratos')->where('id', $cB)->value('situacao') === 'RASCUNHO' && strpos($db->table('sup_contratos')->where('id', $cB)->value('parecer'), 'Escopo') !== false && is_null($ct->salvar($id, $cB, $dados(['fornecedor_cli' => $fB, 'versao' => 3, 'itens' => [['plano_item_id' => $reb->id, 'quantidade' => '50', 'vlr_unit' => '40']]]))));
    $ct->acao($id, $cB, 'cancelar', ['motivo' => 'Contrato B descartado no teste']);
    t('cancelado libera o compromisso e fica registrado', $db->table('sup_contratos')->where('id', $cB)->value('situacao') === 'CANCELADO');

    echo "\n[minuta, assinatura e ativacao]\n";
    t('enviar para assinatura sem minuta recusado', strpos((string) erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'enviar_assinatura'); }), 'minuta') !== false);
    $ct->acao($id, $cA, 'minuta'); $ct->acao($id, $cA, 'minuta');
    $V = $db->table('sup_contrato_versoes')->where('contrato_id', $cA)->where('tipo', 'MINUTA')->orderBy('versao')->get();
    t('minutas versionadas com hash e conteudo (objeto, itens, cronograma, retencao)', $V->count() === 2 && $V[1]->hash_sha256 === hash('sha256', $V[1]->conteudo) && strpos($V[1]->conteudo, 'alvenaria e reboco') !== false && strpos($V[1]->conteudo, 'CRONOGRAMA') !== false && strpos($V[1]->conteudo, 'RETENÇÃO CONTRATUAL: 5,00%') !== false && (int) $db->table('sup_contratos')->where('id', $cA)->value('minuta_versao') === 2);
    t('texto da minuta acessivel por versao', strpos($ct->minuta($id, $cA, 2), 'MINUTA V2') !== false && erro(function () use ($ct, $id, $cA) { $ct->minuta($id, $cA, 9); }) !== null);
    $db->table('sup_contrato_versoes')->where('contrato_id', $cA)->where('versao', 2)->update(['conteudo' => $V[1]->conteudo . ' ADULTERADO']);
    t('minuta adulterada barra o envio para assinatura', strpos((string) erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'enviar_assinatura'); }), 'não confere') !== false);
    $db->table('sup_contrato_versoes')->where('contrato_id', $cA)->where('versao', 2)->update(['conteudo' => $V[1]->conteudo]);
    $ct->acao($id, $cA, 'enviar_assinatura'); $CA = $db->table('sup_contratos')->where('id', $cA)->first(); $AS = $db->table('sup_contrato_assinaturas')->where('contrato_id', $cA)->orderBy('id')->get();
    t('conteudo congelado por hash e duas assinaturas pendentes', $CA->situacao === 'AGUARDANDO_ASSINATURA' && $CA->hash_conteudo === $V[1]->hash_sha256 && $AS->count() === 2 && $AS->every(function ($x) { return $x->situacao === 'PENDENTE'; }));
    t('nova minuta depois do envio recusada', erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'minuta'); }) !== null);
    t('ativar com assinaturas pendentes recusado', strpos((string) erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'ativar'); }), 'Faltam') !== false);
    t('assinatura com extensao invalida recusada', erro(function () use ($ct, $id, $AS, $hoje) { $ct->registrarAssinatura($id, $AS[0]->id, arq('a.exe', 'mz'), $hoje); }) !== null);
    t('assinatura com data futura recusada', erro(function () use ($ct, $id, $AS) { $ct->registrarAssinatura($id, $AS[0]->id, arq('a.pdf', 'x'), date('Y-m-d', strtotime('+2 days'))); }) !== null);
    $ct->registrarAssinatura($id, $AS[0]->id, arq('contratante.pdf', 'assinatura-contratante'), $hoje);
    t('assinatura registrada com SHA-256, data e usuario', $db->table('sup_contrato_assinaturas')->where('id', $AS[0]->id)->value('hash_sha256') === hash('sha256', 'assinatura-contratante') && $db->table('sup_contrato_assinaturas')->where('id', $AS[0]->id)->value('situacao') === 'ASSINADO');
    t('assinatura nao pode ser substituida', strpos((string) erro(function () use ($ct, $id, $AS, $hoje) { $ct->registrarAssinatura($id, $AS[0]->id, arq('outra.pdf', 'outra'), $hoje); }), 'não pode ser substituída') !== false);
    t('ainda falta a segunda assinatura', erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'ativar'); }) !== null);
    $ct->registrarAssinatura($id, $AS[1]->id, arq('contratada.pdf', 'assinatura-contratada'), $hoje);
    $como($u3);
    t('sem a permissao ativar_contrato nao ativa', erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'ativar'); }) !== null);
    $como(1); $ct->acao($id, $cA, 'ativar'); $CA = $db->table('sup_contratos')->where('id', $cA)->first();
    t('contrato ativo com data e usuario', $CA->situacao === 'ATIVO' && $CA->ativado_em && $CA->ativado_por);
    t('contrato ativo nao pode ser cancelado (so encerrado) nem alterado', erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'cancelar', ['motivo' => 'Tentando cancelar contrato ativo']); }) !== null && erro(function () use ($ct, $id, $cA, $dados) { $ct->salvar($id, $cA, $dados()); }) !== null);
    t('trilha do contrato completa com usuario', $db->table('sup_historicos')->where('entidade', 'CONTRATO')->where('entidade_id', $cA)->count() >= 8);

    echo "\n[controle orcamentario compartilhado com pedidos]\n";
    $ctl = $pd->controle($id); $ia = collect($ctl['itens'])->firstWhere('descricao', 'Alvenaria — empreiteira');
    t('contrato ativo comprometido no controle (alvenaria 29.000 de 30.000)', abs($ia['comprometido'] - 29000) < 0.01 && $ia['estourado'] === false);
    $como($u2); $cC = $ct->criar($id, $dados(['itens' => [['plano_item_id' => $alv->id, 'quantidade' => '100', 'vlr_unit' => '70']]])); $como(1);
    $como($u2); $r = $ct->acao($id, $cC, 'enviar_aprovacao'); $como(1); $alcC = json_decode($db->table('sup_contratos')->where('id', $cC)->value('alcadas'), true);
    t('preco 16,67% acima do orcado e estouro de R$ 6.000 viram alcadas exigidas', collect($alcC)->pluck('tipo')->sort()->values()->all() === ['ACIMA_ORCADO', 'ESTOURO_ORCAMENTO', 'VALOR_CONTRATO'] && abs(collect($alcC)->firstWhere('tipo', 'ESTOURO_ORCAMENTO')['valor'] - 6000) < 0.01 && abs(collect($alcC)->firstWhere('tipo', 'ACIMA_ORCADO')['valor'] - 16.6667) < 0.001, $r['message']);
    $como($u3);
    t('alcada de valor basta mas faltam as de preco acima do orcado e estouro', strpos((string) erro(function () use ($ct, $id, $cC) { $ct->acao($id, $cC, 'aprovar', ['parecer' => 'Faltam alcadas de preco e estouro']); }), 'Preço acima do orçado') !== false);
    $como(1); $al->salvar($id, ['tipo_operacao' => 'ACIMA_ORCADO', 'usuario_id' => $u3, 'limite' => '30']); $al->salvar($id, ['tipo_operacao' => 'ESTOURO_ORCAMENTO', 'usuario_id' => $u3, 'limite' => '10000']); $como($u3);
    t('com as tres alcadas o contrato com estouro e aprovado', strpos($ct->acao($id, $cC, 'aprovar', ['parecer' => 'Escopo adicional justificado pela diretoria'])['message'], 'aprovado') !== false);
    $como(1);
    t('estouro aprovado fica gravado no contrato', abs((float) $db->table('sup_contratos')->where('id', $cC)->value('estouro_aprovado') - 6000) < 0.01);
    // outro consumo do orcado depois da aprovacao bloqueia a ativacao
    $ct->acao($id, $cC, 'minuta'); $ct->acao($id, $cC, 'enviar_assinatura'); foreach ($db->table('sup_contrato_assinaturas')->where('contrato_id', $cC)->get() as $a) { $ct->registrarAssinatura($id, $a->id, arq('s' . $a->id . '.pdf', 's' . $a->id), $hoje); }
$db->statement('SET FOREIGN_KEY_CHECKS=0');     $db->table('sup_pedidos')->insert(['numero' => 'SUPP-FAKE', 'emp_id' => $id, 'cotacao_id' => 1, 'cotacao_fornecedor_id' => 1, 'fornecedor_cli' => $fA, 'fornecedor_nome' => 'x', 'sup_solicitacao_id' => 1, 'situacao' => 'EMITIDO', 'conta_id' => $conta, 'created_at' => now(), 'updated_at' => now()]); $fake = $db->table('sup_pedidos')->where('numero', 'SUPP-FAKE')->value('id'); $db->statement('SET FOREIGN_KEY_CHECKS=1');
$db->statement('SET FOREIGN_KEY_CHECKS=0');     $db->table('sup_pedido_itens')->insert(['pedido_id' => $fake, 'cotacao_item_id' => 0, 'sol_item_id' => 0, 'chave' => $alv->chave, 'descricao' => 'x', 'unidade' => 'M2', 'quantidade' => 1, 'vlr_unit' => 1500, 'valor_total' => 1500, 'orcado_valor' => 0]); $db->statement('SET FOREIGN_KEY_CHECKS=1');
    t('comprometimento mudou (outro pedido consumiu o orcado): ativacao bloqueada', strpos((string) erro(function () use ($ct, $id, $cC) { $ct->acao($id, $cC, 'ativar'); }), 'mudou') !== false);
    $db->table('sup_pedidos')->where('id', $fake)->update(['situacao' => 'CANCELADO']);
    t('liberado o orcado o mesmo contrato ativa', strpos($ct->acao($id, $cC, 'ativar')['message'], 'ativo') !== false);
    $ct->acao($id, $cC, 'encerrar', ['motivo' => 'Contrato C encerrado apos conclusao do teste']);
    t('encerrado mantem o compromisso do orcado e nao recebe aditivo', $db->table('sup_contratos')->where('id', $cC)->value('situacao') === 'ENCERRADO' && strpos((string) erro(function () use ($ct, $id, $cC, $db) { $ct->criarAditivo($id, $cC, ['tipo' => 'PRAZO', 'motivo' => 'Prorrogar contrato encerrado', 'novo_prazo_fim' => date('Y-m-d', strtotime('+400 days'))]); }), 'ativo') !== false);

    echo "\n[aditivos]\n";
    $fim0 = $db->table('sup_contratos')->where('id', $cA)->value('prazo_fim'); $IA = $db->table('sup_contrato_itens')->where('contrato_id', $cA)->orderBy('id')->get(); $itReb = $IA[1]; $itAlv = $IA[0];
    t('tipo de aditivo invalido recusado', erro(function () use ($ct, $id, $cA) { $ct->criarAditivo($id, $cA, ['tipo' => 'XX', 'motivo' => 'Motivo valido do aditivo']); }) !== null);
    t('motivo curto recusado', erro(function () use ($ct, $id, $cA) { $ct->criarAditivo($id, $cA, ['tipo' => 'PRAZO', 'motivo' => 'x', 'novo_prazo_fim' => date('Y-m-d', strtotime('+300 days'))]); }) !== null);
    t('aditivo de valor sem valor, sem item ou sem vencimento recusado', erro(function () use ($ct, $id, $cA) { $ct->criarAditivo($id, $cA, ['tipo' => 'VALOR', 'motivo' => 'Acrescimo de escopo', 'delta_valor' => '0']); }) !== null && erro(function () use ($ct, $id, $cA) { $ct->criarAditivo($id, $cA, ['tipo' => 'VALOR', 'motivo' => 'Acrescimo de escopo', 'delta_valor' => '100']); }) !== null && erro(function () use ($ct, $id, $cA, $itReb) { $ct->criarAditivo($id, $cA, ['tipo' => 'VALOR', 'motivo' => 'Acrescimo de escopo', 'delta_valor' => '100', 'contrato_item_id' => $itReb->id]); }) !== null);
    t('novo prazo nao posterior ao atual recusado', erro(function () use ($ct, $id, $cA, $fim0) { $ct->criarAditivo($id, $cA, ['tipo' => 'PRAZO', 'motivo' => 'Prorrogacao do prazo', 'novo_prazo_fim' => $fim0]); }) !== null);
    t('reducao maior que o valor do item recusada', erro(function () use ($ct, $id, $cA, $itReb) { $ct->criarAditivo($id, $cA, ['tipo' => 'VALOR', 'motivo' => 'Reducao de escopo', 'delta_valor' => '-9000', 'contrato_item_id' => $itReb->id]); }) !== null);
    $como($u2); $a1 = $ct->criarAditivo($id, $cA, ['tipo' => 'VALOR', 'motivo' => 'Area adicional de reboco no bloco B', 'delta_valor' => '1.000,00', 'contrato_item_id' => $itReb->id, 'vencimento_parcela' => date('Y-m-d', strtotime('+130 days'))]);
    $como(1); $A1 = $db->table('sup_aditivos')->where('id', $a1)->first();
    t('aditivo 1 em rascunho com numero sequencial', $A1->situacao === 'RASCUNHO' && (int) $A1->numero === 1 && abs((float) $A1->delta_valor - 1000) < 0.01);
    t('termo antes de aprovar recusado', erro(function () use ($ct, $id, $a1) { $ct->acaoAditivo($id, $a1, 'gerar_termo'); }) !== null);
    $como($u2); $ct->acaoAditivo($id, $a1, 'enviar_aprovacao'); $alcA = json_decode($db->table('sup_aditivos')->where('id', $a1)->value('alcadas'), true);
    t('alcada do aditivo: R$ 1.000 (sem estouro)', count($alcA) === 1 && $alcA[0]['tipo'] === 'ADITIVO' && abs($alcA[0]['valor'] - 1000) < 0.01);
    t('quem preparou o aditivo nao aprova (segregacao)', strpos((string) erro(function () use ($ct, $id, $a1) { $ct->acaoAditivo($id, $a1, 'aprovar', ['parecer' => 'Aprovando o meu aditivo']); }), 'segregação') !== false);
    $como($u3);
    t('aprovador sem alcada de aditivo recusado', strpos((string) erro(function () use ($ct, $id, $a1) { $ct->acaoAditivo($id, $a1, 'aprovar', ['parecer' => 'Aprovando sem ter alcada']); }), 'alçada') !== false);
    $como(1); $al->salvar($id, ['tipo_operacao' => 'ADITIVO', 'usuario_id' => $u3, 'limite' => '5000']); $como($u3);
    $ct->acaoAditivo($id, $a1, 'aprovar', ['parecer' => 'Acrescimo pequeno e necessario para o bloco B']); $como(1);
    t('aditivo aprovado com decisor e parecer', $db->table('sup_aditivos')->where('id', $a1)->value('situacao') === 'APROVADO' && (int) $db->table('sup_aditivos')->where('id', $a1)->value('decidido_por_id') === $u3);
    t('aplicar sem termo recusado', strpos((string) erro(function () use ($ct, $id, $a1) { $ct->acaoAditivo($id, $a1, 'aplicar'); }), 'termo') !== false);
    $ct->acaoAditivo($id, $a1, 'gerar_termo'); $A1 = $db->table('sup_aditivos')->where('id', $a1)->first(); $TV = $db->table('sup_contrato_versoes')->where('contrato_id', $cA)->where('tipo', 'ADITIVO')->first();
    t('termo imutavel com hash e conteudo; gerar de novo recusado', $TV && $TV->hash_sha256 === hash('sha256', $TV->conteudo) && $TV->hash_sha256 === $A1->termo_hash && strpos($TV->conteudo, 'TERMO ADITIVO Nº 1') !== false && erro(function () use ($ct, $id, $a1) { $ct->acaoAditivo($id, $a1, 'gerar_termo'); }) !== null);
    t('texto do termo acessivel', strpos($ct->minuta($id, $cA, (int) $A1->termo_versao, 'ADITIVO'), 'Reboco interno') !== false);
    t('aplicar com assinaturas pendentes recusado', strpos((string) erro(function () use ($ct, $id, $a1) { $ct->acaoAditivo($id, $a1, 'aplicar'); }), 'assinaturas') !== false);
    foreach ($db->table('sup_contrato_assinaturas')->where('aditivo_id', $a1)->get() as $s) { $ct->registrarAssinatura($id, $s->id, arq('ad' . $s->id . '.pdf', 'ad' . $s->id), $hoje); }
    $antes = (int) $db->table('sup_contratos')->where('id', $cA)->value('versao');
    $ct->acaoAditivo($id, $a1, 'aplicar'); $CA = $db->table('sup_contratos')->where('id', $cA)->first(); $PAn = $db->table('sup_contrato_parcelas')->where('contrato_id', $cA)->orderBy('ordem')->get(); $ItR = $db->table('sup_contrato_itens')->where('id', $itReb->id)->first();
    t('aditivo aplicado: valor 34.000, item reboco 5.000 (unitario 50), parcela nova de R$ 1.000', abs((float) $CA->valor - 34000) < 0.01 && abs((float) $ItR->valor_total - 5000) < 0.01 && abs((float) $ItR->vlr_unit - 50) < 0.0001 && $PAn->count() === 4 && abs((float) $PAn[3]->valor - 1000) < 0.01 && (int) $PAn[3]->aditivo_id === $a1 && abs($PAn->sum('valor') - 34000) < 0.01 && (int) $CA->versao === $antes + 1);
    t('percentuais recalculados e somam 100%', abs($PAn->sum('percentual') - 100) < 0.01);
    t('valor original do contrato preservado', abs((float) $CA->valor_original - 33000) < 0.01);
    t('aplicar de novo recusado (idempotencia)', erro(function () use ($ct, $id, $a1) { $ct->acaoAditivo($id, $a1, 'aplicar'); }) !== null && abs((float) $db->table('sup_contratos')->where('id', $cA)->value('valor') - 34000) < 0.01);
    $novoFim = date('Y-m-d', strtotime($fim0 . ' +30 days'));
    $a2 = $ct->criarAditivo($id, $cA, ['tipo' => 'PRAZO', 'motivo' => 'Chuvas prolongadas atrasaram a obra', 'novo_prazo_fim' => $novoFim]); $ct->acaoAditivo($id, $a2, 'enviar_aprovacao'); $ct->acaoAditivo($id, $a2, 'aprovar', ['parecer' => 'Atraso comprovado por boletim climatico']); $ct->acaoAditivo($id, $a2, 'gerar_termo');
    foreach ($db->table('sup_contrato_assinaturas')->where('aditivo_id', $a2)->get() as $s) { $ct->registrarAssinatura($id, $s->id, arq('p' . $s->id . '.pdf', 'p' . $s->id), $hoje); } $ct->acaoAditivo($id, $a2, 'aplicar');
    t('aditivo de prazo aplicado sem alterar o valor', $db->table('sup_contratos')->where('id', $cA)->value('prazo_fim') === $novoFim && abs((float) $db->table('sup_contratos')->where('id', $cA)->value('valor') - 34000) < 0.01);
    $a3 = $ct->criarAditivo($id, $cA, ['tipo' => 'VALOR', 'motivo' => 'Reducao de area de alvenaria no bloco A', 'delta_valor' => '-12000', 'contrato_item_id' => $itAlv->id]); $ct->acaoAditivo($id, $a3, 'enviar_aprovacao'); $ct->acaoAditivo($id, $a3, 'aprovar', ['parecer' => 'Reducao de escopo aprovada pela diretoria']); $ct->acaoAditivo($id, $a3, 'gerar_termo');
    foreach ($db->table('sup_contrato_assinaturas')->where('aditivo_id', $a3)->get() as $s) { $ct->registrarAssinatura($id, $s->id, arq('r' . $s->id . '.pdf', 'r' . $s->id), $hoje); } $ct->acaoAditivo($id, $a3, 'aplicar');
    $CA = $db->table('sup_contratos')->where('id', $cA)->first(); $PAr = $db->table('sup_contrato_parcelas')->where('contrato_id', $cA)->orderBy('ordem')->get();
    t('reducao de R$ 12.000 tira das parcelas finais e o cronograma continua fechando o valor (22.000)', abs((float) $CA->valor - 22000) < 0.01 && abs($PAr->sum('valor') - 22000) < 0.01 && abs($PAr->sum('percentual') - 100) < 0.01 && $PAr->every(function ($p) { return (float) $p->valor > 0; }), $PAr->count() . ' parcelas');
    t('reducao liberou o compromisso do orcado (alvenaria: 17.000 do contrato A + 7.000 do C = 24.000)', abs(collect($pd->controle($id)['itens'])->firstWhere('descricao', 'Alvenaria — empreiteira')['comprometido'] - 24000) < 0.01);
    $a4 = $ct->criarAditivo($id, $cA, ['tipo' => 'PRAZO', 'motivo' => 'Aditivo que sera recusado no teste', 'novo_prazo_fim' => date('Y-m-d', strtotime($novoFim . ' +10 days'))]); $ct->acaoAditivo($id, $a4, 'enviar_aprovacao');
    t('recusar sem parecer recusado', erro(function () use ($ct, $id, $a4) { $ct->acaoAditivo($id, $a4, 'reprovar', ['parecer' => 'x']); }) !== null);
    $ct->acaoAditivo($id, $a4, 'reprovar', ['parecer' => 'Prazo ja prorrogado uma vez, sem justificativa nova']);
    t('aditivo recusado nao e aplicado e o contrato nao muda', $db->table('sup_aditivos')->where('id', $a4)->value('situacao') === 'RECUSADO' && erro(function () use ($ct, $id, $a4) { $ct->acaoAditivo($id, $a4, 'aplicar'); }) !== null);
    $como($u3);
    t('sem a permissao ativar_contrato nao aplica aditivo', erro(function () use ($ct, $id, $a1) { $ct->acaoAditivo($id, $a1, 'aplicar'); }) !== null);
    $como(1);

    echo "\n[encerramento e consulta]\n";
    t('encerrar sem motivo recusado', erro(function () use ($ct, $id, $cA) { $ct->acao($id, $cA, 'encerrar', ['motivo' => 'x']); }) !== null);
    $dd = $co->detalhe($id);
    t('detalhe traz contratos com itens, parcelas, versoes, assinaturas e aditivos, KPIs e contas', count($dd['contratos']) >= 3 && count($dd['contratos'][2]->aditivos) === 4 && $dd['kpis']['contratos_ativos'] === 1 && abs($dd['kpis']['contratos_valor'] - 22000) < 0.01 && count($dd['contratos'][2]->assinaturas) === 2 && count($dd['contas']) > 10);
    $ct->acao($id, $cA, 'encerrar', ['motivo' => 'Obra concluida e recebida no teste']);
    t('contrato encerrado nao recebe mais aditivo e continua no compromisso orcamentario', $db->table('sup_contratos')->where('id', $cA)->value('situacao') === 'ENCERRADO' && erro(function () use ($ct, $id, $cA) { $ct->criarAditivo($id, $cA, ['tipo' => 'PRAZO', 'motivo' => 'Prorrogar contrato encerrado', 'novo_prazo_fim' => date('Y-m-d', strtotime('+500 days'))]); }) !== null);
    t('trilha de aditivos com justificativa e usuario', $db->table('sup_historicos')->where('entidade', 'ADITIVO')->count() >= 14 && $db->table('sup_historicos')->where('acao', 'ADITIVO: APROVADO')->whereNotNull('justificativa')->whereNotNull('usuario')->exists());
    @file_put_contents(__DIR__ . '/sup4_det.json', json_encode($co->detalhe($id), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
$ap = 0; foreach (array_diff($disco->exists('empreendimentos/financeiro') ? $disco->allFiles('empreendimentos/financeiro') : [], $antesR) as $n) { $disco->delete($n); $ap++; }
$db->table('cli')->where('Cod', '>', $maxCod)->where('Razao', 'like', 'Empreiteira Teste%')->delete();
echo "\nresultado: $ok ok, $f falha(s); arquivos limpos=$ap; sup_contratos=" . $db->table('sup_contratos')->count() . " sup_aditivos=" . $db->table('sup_aditivos')->count() . "\n";
