<?php
// Compras (etapa 4): recebimento de mercadoria e nota fiscal próprios (manual e XML), títulos pela ponte, espelho do cadastro antigo.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth; use Illuminate\Support\Facades\Storage; use Illuminate\Http\UploadedFile;
use App\Services\Suprimentos\SupRecebimentoService; use App\Services\Suprimentos\SupNotaService; use App\Services\Suprimentos\SupPermissao; use App\Services\Suprimentos\SupNfeXml; use App\Services\Suprimentos\SupLegadoEspelho; use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;

config(['suprimentos.administradores' => [1], 'comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $central = DB::connection(config('database.default')); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
function chaveValida(string $base43): string { $soma = 0; $peso = 2; for ($i = 42; $i >= 0; $i--) { $soma += ((int) $base43[$i]) * $peso; $peso = $peso >= 9 ? 2 : $peso + 1; } $r = $soma % 11; return $base43 . ($r < 2 ? 0 : 11 - $r); }

$rc = new SupRecebimentoService(); $nt = new SupNotaService(); $maxCod = (int) $db->table('cli')->max('Cod'); $hoje = date('Y-m-d');
$arquivos = [];
$central->beginTransaction(); $db->beginTransaction();
try {
    $id = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-REC', 'nome' => 'Empreendimento de teste de recebimento', 'ca_cod' => 2903, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);
    $nomes = $central->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')->where('bases.base', 'financeiro')->where('users.id', '<>', 1)->orderBy('users.id')->pluck('users.name', 'users.id')->all();
    $u2 = (int) array_keys($nomes)[0];
    $central->table('menu_usuario')->insert(['usuarioId' => $u2, 'menuId' => $central->table('menu')->where('rota', 'sup.index')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    $perm = function ($acoes, $lim = null) use ($db, $u2) { $db->table('sup_permissoes')->where('usuario_id', $u2)->delete(); foreach ($acoes as $a) { $db->table('sup_permissoes')->insert(['usuario_id' => $u2, 'acao' => $a, 'valor_limite' => $a === 'autorizar_excesso_recebimento' ? $lim : null, 'created_at' => now(), 'updated_at' => now()]); } SupPermissao::limpar(); };
    $como = function ($u) { Auth::loginUsingId($u); SupPermissao::limpar(); };
    $conta = (int) $db->table('conta')->value('Cod');
    $fA = $maxCod + 1; $fB = $maxCod + 2;
    $db->table('cli')->insert(['Cod' => $fA, 'Razao' => 'FORNECEDOR FICTICIO DE TESTE LTDA', 'Cnpj' => '11.222.333/0001-81', 'Forn' => -1, 'Cli' => 0]);
    $db->table('cli')->insert(['Cod' => $fB, 'Razao' => 'Outro Fornecedor Teste', 'Cnpj' => '99.888.777/0001-00', 'Forn' => -1, 'Cli' => 0]);
    $seqPed = 0;
    // pedido emitido (fabricado) com cópia no cadastro antigo: itens [descricao, und, qtd, unit]
    $mk = function ($forn, array $itens, $situacao = 'EMITIDO', $espelho = true) use ($db, $id, $conta, &$seqPed) {
        $seqPed++; $nr = 'TESTE-REC-' . $seqPed . '-' . mt_rand(100, 999); $total = round(array_sum(array_map(function ($i) { return $i[2] * $i[3]; }, $itens)), 2);
        $legId = null;
        if ($espelho) { $legId = (int) $db->table('pedido')->insertGetId(['fornecedor_id' => $forn, 'id_centro_custo' => 2903, 'id_conta' => $conta, 'nr_pedido' => $nr, 'data_pedido' => date('Y-m-d'), 'status' => 'ABERTO', 'total' => $total, 'created_at' => now(), 'updated_at' => now()]); }
        $db->statement('SET FOREIGN_KEY_CHECKS=0');
        $pid = (int) $db->table('sup_pedidos')->insertGetId(['numero' => 'SUPP-' . $id . '-R' . $seqPed, 'emp_id' => $id, 'cotacao_id' => 1, 'cotacao_fornecedor_id' => 1, 'fornecedor_cli' => $forn, 'fornecedor_nome' => 'Fornecedor ' . $forn, 'sup_solicitacao_id' => 1, 'situacao' => $situacao, 'conta_id' => $conta,
            'pedido_id' => $legId, 'nr_pedido' => $nr, 'valor_itens' => $total, 'total' => $total, 'recebimento' => 'NENHUM', 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $ids = [];
        foreach ($itens as $k => $i) {
            $li = $legId ? (int) $db->table('pedido_items')->insertGetId(['pedido_id' => $legId, 'descricao' => $i[0], 'und' => $i[1], 'quantidade' => $i[2], 'valor_unitario' => $i[3], 'valor_total' => round($i[2] * $i[3], 2), 'quantidade_recebida' => 0, 'quantidade_saldo' => $i[2], 'created_at' => now(), 'updated_at' => now()]) : null;
            $ids[] = (int) $db->table('sup_pedido_itens')->insertGetId(['pedido_id' => $pid, 'cotacao_item_id' => 0, 'sol_item_id' => 0, 'chave' => 'k' . $seqPed . $k, 'descricao' => $i[0], 'unidade' => $i[1], 'quantidade' => $i[2], 'vlr_unit' => $i[3], 'valor_total' => round($i[2] * $i[3], 2), 'orcado_valor' => 0, 'pedido_item_id' => $li]);
        }
        $db->statement('SET FOREIGN_KEY_CHECKS=1');
        return [$pid, $ids, $legId];
    };
    $ped = function ($pid) use ($db) { return $db->table('sup_pedidos')->where('id', $pid)->first(); };
    $item = function ($iid) use ($db) { return $db->table('sup_pedido_itens')->where('id', $iid)->first(); };

    echo "[recebimento sem nota]\n";
    [$P1, $I1] = $mk($fA, [['Cimento CP-II', 'SC', 100, 30.00], ['Areia média', 'M3', 20, 100.00]]);
    $r1 = $rc->receber($id, ['pedido_id' => $P1, 'data_recebimento' => $hoje, 'itens' => [['pedido_item_id' => $I1[0], 'quantidade' => '40']]]);
    $R1 = $db->table('sup_recebimentos')->where('id', $r1)->first();
    t('recebimento registrado com numero proprio e sem nota', $R1->situacao === 'REGISTRADO' && $R1->origem === 'MODULO' && $R1->nota_id === null && strpos($R1->numero, 'RC2903/') === 0, $R1->numero);
    t('saldo do item recalculado e pedido PARCIAL', abs((float) $item($I1[0])->quantidade_recebida - 40) < 0.0001 && $ped($P1)->recebimento === 'PARCIAL');
    $RI = $db->table('sup_recebimento_itens')->where('recebimento_id', $r1)->first();
    t('linha guarda saldo anterior e posterior', abs((float) $RI->saldo_anterior - 100) < 0.0001 && abs((float) $RI->saldo_posterior - 60) < 0.0001 && (float) $RI->excesso == 0.0);
    t('data futura recusada', (bool) erro(function () use ($rc, $id, $P1, $I1) { $rc->receber($id, ['pedido_id' => $P1, 'data_recebimento' => date('Y-m-d', strtotime('+2 days')), 'itens' => [['pedido_item_id' => $I1[0], 'quantidade' => '1']]]); }));
    t('item de outro pedido recusado', (bool) erro(function () use ($rc, $id, $P1, $mk, $fA) { [, $x] = $mk($fA, [['Outro', 'UN', 5, 1]]); $rc->receber($id, ['pedido_id' => $P1, 'itens' => [['pedido_item_id' => $x[0], 'quantidade' => '1']]]); }));
    t('quantidade zero recusada', (bool) erro(function () use ($rc, $id, $P1, $I1) { $rc->receber($id, ['pedido_id' => $P1, 'itens' => [['pedido_item_id' => $I1[0], 'quantidade' => '0']]]); }));
    [$PG] = $mk($fA, [['Item de pedido nao emitido', 'UN', 5, 1]], 'GERADO');
    t('pedido que nao foi emitido nao recebe', strpos((string) erro(function () use ($rc, $id, $PG, $db) { $rc->receber($id, ['pedido_id' => $PG, 'itens' => [['pedido_item_id' => $db->table('sup_pedido_itens')->where('pedido_id', $PG)->value('id'), 'quantidade' => '1']]]); }), 'emitido') !== false);

    echo "[excesso e alcada]\n";
    t('acima do saldo sem justificativa recusado', strpos((string) erro(function () use ($rc, $id, $P1, $I1) { $rc->receber($id, ['pedido_id' => $P1, 'itens' => [['pedido_item_id' => $I1[0], 'quantidade' => '70']]]); }), 'justificativa') !== false);
    $perm(['visualizar', 'receber']); $como($u2);
    t('sem a permissao de excesso nao recebe a mais', strpos((string) erro(function () use ($rc, $id, $P1, $I1) { $rc->receber($id, ['pedido_id' => $P1, 'itens' => [['pedido_item_id' => $I1[0], 'quantidade' => '70', 'justificativa' => 'A fabrica mandou a mais']]]); }), 'permissão') !== false);
    $perm(['visualizar', 'receber', 'autorizar_excesso_recebimento'], 5);
    t('excesso acima do limite de 5% recusado (70 de 60 = 10%)', strpos((string) erro(function () use ($rc, $id, $P1, $I1) { $rc->receber($id, ['pedido_id' => $P1, 'itens' => [['pedido_item_id' => $I1[0], 'quantidade' => '70', 'justificativa' => 'A fabrica mandou a mais']]]); }), 'limite') !== false);
    $r2 = $rc->receber($id, ['pedido_id' => $P1, 'itens' => [['pedido_item_id' => $I1[0], 'quantidade' => '62', 'justificativa' => 'A fabrica mandou a mais']]]); $como(1);
    t('excesso dentro do limite entra e o pedido fica DIVERGENTE', $ped($P1)->recebimento === 'DIVERGENTE' && abs((float) $item($I1[0])->quantidade_recebida - 102) < 0.0001 && abs((float) $db->table('sup_recebimento_itens')->where('recebimento_id', $r2)->value('excesso') - 2) < 0.0001);
    $perm(['visualizar']); $como($u2);
    t('sem a permissao receber nada e registrado', (bool) erro(function () use ($rc, $id, $P1, $I1) { $rc->receber($id, ['pedido_id' => $P1, 'itens' => [['pedido_item_id' => $I1[0], 'quantidade' => '1']]]); }));
    $como(1);

    echo "[cancelar recebimento]\n";
    t('cancelar sem motivo recusado', (bool) erro(function () use ($rc, $id, $r2) { $rc->cancelar($id, $r2, 'x'); }));
    $rc->cancelar($id, $r2, 'Mercadoria devolvida ao fornecedor');
    t('cancelado: situacao, saldo recalculado e pedido volta a PARCIAL', $db->table('sup_recebimentos')->where('id', $r2)->value('situacao') === 'CANCELADO' && abs((float) $item($I1[0])->quantidade_recebida - 40) < 0.0001 && $ped($P1)->recebimento === 'PARCIAL');
    t('cancelar de novo recusado', (bool) erro(function () use ($rc, $id, $r2) { $rc->cancelar($id, $r2, 'Cancelando outra vez'); }));
    t('historico do recebimento com usuario', $db->table('sup_historicos')->where('acao', 'RECEBIMENTO CANCELADO')->where('entidade_id', $r2)->whereNotNull('justificativa')->exists() && $db->table('sup_historicos')->where('acao', 'RECEBIMENTO REGISTRADO COM EXCESSO')->where('entidade_id', $r2)->exists());

    echo "[encerrar pedido]\n";
    t('encerrar sem justificativa recusado', (bool) erro(function () use ($rc, $id, $P1) { $rc->encerrarPedido($id, $P1, 'curto'); }));
    $rc->encerrarPedido($id, $P1, 'Fornecedor nao entregara o restante');
    t('encerrado: situacao e copia antiga ENCERRADO', $ped($P1)->recebimento === 'ENCERRADO' && $db->table('pedido')->where('id', $ped($P1)->pedido_id)->value('status') === 'ENCERRADO');
    t('pedido encerrado nao recebe mais', strpos((string) erro(function () use ($rc, $id, $P1, $I1) { $rc->receber($id, ['pedido_id' => $P1, 'itens' => [['pedido_item_id' => $I1[1], 'quantidade' => '1']]]); }), 'encerrado') !== false);
    t('o recalculo nao reabre o pedido encerrado', $rc->recalcularPedido($P1) === 'ENCERRADO');

    echo "[nota fiscal por XML]\n";
    [$P3, $I3, $L3] = $mk($fA, [['TIJOLO DE TESTE 6 FUROS', 'UN', 1000, 0.85], ['AREIA FICTICIA MEDIA', 'M3', 3, 116.6667]]);
    $xmlPath = $raiz . '/tests/regressao/fixtures/nfe-ficticia.xml'; $conteudo = file_get_contents($xmlPath);
    $tmp = sys_get_temp_dir() . '/nfe_teste_' . uniqid() . '.xml'; file_put_contents($tmp, $conteudo); $arquivos[] = $tmp;
    $prev = $nt->prepararXml($id, new UploadedFile($tmp, 'nfe.xml', 'text/xml', null, true));
    t('pre-visualizacao: emitente reconhecido, chave valida e candidatos do fornecedor', $prev['fornecedor']['cod'] === $fA && $prev['dados']['numero'] === '990001' && abs($prev['dados']['totais']['nf'] - 1200) < 0.01 && count($prev['duplicatas'] ?? $prev['dados']['duplicatas']) === 2 && count(array_filter($prev['candidatos'], function ($c) use ($I3) { return in_array($c['pedido_item_id'], $I3, true); })) === 2);
    $pares = [['xml_n' => 1, 'pedido_item_id' => $I3[0]], ['xml_n' => 2, 'pedido_item_id' => $I3[1]]];
    t('sem parear um item da nota nada e lancado', strpos((string) erro(function () use ($nt, $id, $prev, $conta, $pares) { $nt->lancar($id, ['xml_token' => $prev['token'], 'conta_id' => $conta, 'itens' => [$pares[0]]]); }), 'não foi ligado') !== false);
    t('sem conta valida recusado', (bool) erro(function () use ($nt, $id, $prev, $pares) { $nt->lancar($id, ['xml_token' => $prev['token'], 'conta_id' => 999999999, 'itens' => $pares]); }));
    t('emitente diferente do fornecedor do pedido recusado', strpos((string) erro(function () use ($nt, $id, $prev, $conta, $mk, $fB) { [, $x] = $mk($fB, [['Outro', 'UN', 1000, 1]]); [, $y] = $mk($fB, [['Outro2', 'M3', 3, 1]]); $nt->lancar($id, ['xml_token' => $prev['token'], 'conta_id' => $conta, 'itens' => [['xml_n' => 1, 'pedido_item_id' => $x[0]], ['xml_n' => 2, 'pedido_item_id' => $y[0]]]]); }), 'outro fornecedor') !== false);
    $prov = (int) $db->table('fluxo')->insertGetId(['Desp' => $conta, 'CodCa' => 2903, 'Valor' => -5000, 'ValorVenc' => -5000, 'DataVenc' => '2026-09-10', 'DataVencBaixa' => '2026-09-10', 'Fornecedor' => null, 'Tipo' => 'DÉBITO', 'Lanc' => 'CONTA', 'CodSerie' => 1]);
    $fluxoAntes = (int) $db->table('fluxo')->count();
    $n1 = $nt->lancar($id, ['xml_token' => $prev['token'], 'conta_id' => $conta, 'entrada' => $hoje, 'itens' => $pares]);
    $N1 = $db->table('sup_notas')->where('id', $n1)->first(); $it1 = $db->table('sup_nota_itens')->where('nota_id', $n1)->orderBy('id')->get(); $pa1 = $db->table('sup_nota_parcelas')->where('nota_id', $n1)->orderBy('ordem')->get();
    t('nota lancada com chave, total, origem XML e hash do arquivo', $N1->situacao === 'LANCADA' && $N1->origem === 'XML' && $N1->chave_acesso === '00000000000000000000000000000000000000000000' && abs((float) $N1->valor_total - 1200) < 0.01 && strlen($N1->xml_hash) === 64 && (int) $N1->fornecedor_cli === $fA);
    t('itens ligados ao pedido, na unidade do pedido, com desconto e unitario efetivo', $it1->count() === 2 && abs((float) $it1[0]->quantidade - 1000) < 0.0001 && abs((float) $it1[1]->desconto - 10) < 0.01 && abs((float) $it1[1]->vlr_unit - 116.6667) < 0.001);
    t('duas parcelas das duplicatas do XML', $pa1->count() === 2 && abs((float) $pa1[0]->valor - 600) < 0.01 && $pa1[0]->vencimento === '2026-09-20' && $pa1[1]->vencimento === '2026-10-20');
    $tit = $db->table('fluxo')->whereIn('N', $pa1->pluck('fluxo_n')->all())->orderBy('N')->get();
    t('titulos a pagar no fluxo, negativos, com o id_nfc da copia antiga', $tit->count() === 2 && abs((float) $tit[0]->Valor + 600) < 0.01 && $tit[0]->Tipo === 'DÉBITO' && (int) $tit[0]->Fornecedor === $fA && (int) $tit[0]->id_nfc === (int) $N1->nfc_id && $tit[0]->Dpl === '990001/1' && $N1->nfc_id > 0);
    t('os titulos passaram pela ponte (razao com chave por parcela)', (int) $db->table('int_fluxo_lancamentos')->where('origem', 'SUP_NOTA')->where('emp_id', $id)->count() === 2 && $db->table('int_fluxo_lancamentos')->where('chave', 'SUP_NOTA:N' . $n1 . '-1')->exists());
    t('provisao do mes baixada pela ponte (5000 -> 4400) e so a do mes do vencimento', abs((float) $db->table('fluxo')->where('N', $prov)->value('ValorVenc') + 4400) < 0.01 && (int) $db->table('int_fluxo_lancamentos')->where('operacao', 'PROVISAO')->where('emp_id', $id)->count() === 1);
    $nfc = $db->table('nfc')->where('Id', $N1->nfc_id)->first(); $ni = $db->table('nfc_itens')->where('id_nfc', $N1->nfc_id)->orderBy('Id')->get();
    t('copia antiga: nfc com total, fornecedor, tipo Compra e centro de custo', $nfc && abs((float) $nfc->vl_total - 1200) < 0.01 && (int) $nfc->id_fornecedor === $fA && $nfc->tipo_nota === 'Compra' && (int) $nfc->id_centro_custo === 2903 && $nfc->nr_nota === '990001');
    t('copia antiga: itens ligados aos itens do pedido antigo e pedido_recebimentos', $ni->count() === 2 && (int) $ni[0]->pedido_item_id === (int) $item($I3[0])->pedido_item_id && (int) $db->table('pedido_recebimentos')->where('nfc_id', $N1->nfc_id)->count() === 2);
    $x = $db->table('nfc_xml')->where('chave', $N1->chave_acesso)->first();
    t('copia antiga: nfc_xml gravada com a nota', $x && (int) $x->id_nfc === (int) $N1->nfc_id && $x->status === 'gravada' && $x->hash_sha256 === $N1->xml_hash);
    t('pedido recalculado nos dois lados (TOTAL aqui e ATENDIDO no cadastro antigo)', $ped($P3)->recebimento === 'TOTAL' && $db->table('pedido')->where('id', $L3)->value('status') === 'ATENDIDO' && abs((float) $db->table('pedido_items')->where('id', $item($I3[0])->pedido_item_id)->value('quantidade_recebida') - 1000) < 0.0001);
    $rN = $db->table('sup_recebimentos')->where('nota_id', $n1)->first();
    t('recebimento da nota criado automaticamente, ligado a nota', $rN && $rN->situacao === 'REGISTRADO' && (int) $rN->pedido_id === $P3);
    $dl = $nt->xml($id, $n1);
    t('download do XML confere o SHA-256', $dl['conteudo'] === $conteudo && strpos($dl['nome'], '.xml') !== false);
    $disco = Storage::disk('local'); $orig = $disco->get($N1->xml_caminho); $disco->put($N1->xml_caminho, 'adulterado');
    t('XML adulterado no disco e recusado', (bool) erro(function () use ($nt, $id, $n1) { $nt->xml($id, $n1); }));
    $disco->put($N1->xml_caminho, $orig);
    $tmp2 = sys_get_temp_dir() . '/nfe_teste_' . uniqid() . '.xml'; file_put_contents($tmp2, $conteudo); $arquivos[] = $tmp2;
    t('a mesma NF-e nao entra duas vezes (pre-visualizacao e lancamento)', strpos((string) erro(function () use ($nt, $id, $tmp2) { $nt->prepararXml($id, new UploadedFile($tmp2, 'nfe.xml', 'text/xml', null, true)); }), 'já foi lançada') !== false);
    t('chave ja importada no cadastro antigo tambem bloqueia', SupLegadoEspelho::de($db)->chaveImportada($N1->chave_acesso));
    t('recebimento da nota nao se cancela sozinho', strpos((string) erro(function () use ($rc, $id, $rN) { $rc->cancelar($id, $rN->id, 'Tentando cancelar recebimento de nota'); }), 'cancele a nota') !== false);

    echo "[validacoes do XML]\n";
    $semDv = str_replace('NFe00000000000000000000000000000000000000000000', 'NFe00000000000000000000000000000000000000000001', $conteudo);
    t('chave com digito verificador errado e recusada', strpos(implode('|', SupNfeXml::ler($semDv)['erros']), 'chave de acesso') !== false);
    t('DOCTYPE/ENTITY recusado (XXE)', strpos(implode('|', SupNfeXml::ler('<!DOCTYPE x [<!ENTITY a "b">]>' . $conteudo)['erros']), 'DOCTYPE') !== false);
    t('arquivo que nao e NF-e recusado', strpos(implode('|', SupNfeXml::ler('<a><b/></a>')['erros']), 'não é uma NF-e') !== false);
    t('duplicatas que nao fecham com o total sao recusadas', strpos(implode('|', SupNfeXml::ler(str_replace('<vDup>600.00</vDup></dup>\n      </cobr>', '', str_replace('<vDup>600.00</vDup>', '<vDup>500.00</vDup>', $conteudo)))['erros']), 'duplicatas') !== false);
    $chv2 = chaveValida('4226' . str_pad('1', 39, '0', STR_PAD_LEFT)); $xmlCx = str_replace(['NFe00000000000000000000000000000000000000000000', '<nNF>990001</nNF>', '<uCom>UN</uCom>'], ['NFe' . $chv2, '<nNF>990002</nNF>', '<uCom>CX</uCom>'], $conteudo);
    $tmp3 = sys_get_temp_dir() . '/nfe_teste_' . uniqid() . '.xml'; file_put_contents($tmp3, $xmlCx); $arquivos[] = $tmp3;
    [$P4, $I4] = $mk($fA, [['TIJOLO EM UNIDADE', 'UN', 2000, 0.425], ['AREIA', 'M3', 3, 116.6667]]);
    $prev2 = $nt->prepararXml($id, new UploadedFile($tmp3, 'nfe.xml', 'text/xml', null, true));
    t('unidade da nota diferente da do pedido exige conversor', strpos((string) erro(function () use ($nt, $id, $prev2, $conta, $I4) { $nt->lancar($id, ['xml_token' => $prev2['token'], 'conta_id' => $conta, 'itens' => [['xml_n' => 1, 'pedido_item_id' => $I4[0]], ['xml_n' => 2, 'pedido_item_id' => $I4[1]]]]); }), 'conversor') !== false);
    $n2 = $nt->lancar($id, ['xml_token' => $prev2['token'], 'conta_id' => $conta, 'itens' => [['xml_n' => 1, 'pedido_item_id' => $I4[0], 'conversor' => '2'], ['xml_n' => 2, 'pedido_item_id' => $I4[1]]]]);
    $i2 = $db->table('sup_nota_itens')->where('nota_id', $n2)->orderBy('id')->first();
    t('conversor aplicado (1000 CX x 2 = 2000 UN) e guardado com a unidade da nota', abs((float) $i2->quantidade - 2000) < 0.0001 && $i2->und_xml === 'CX' && abs((float) $i2->conversor - 2) < 0.0001 && abs((float) $i2->qtd_xml - 1000) < 0.0001 && $ped($P4)->recebimento === 'TOTAL');

    echo "[nota manual]\n";
    [$P5, $I5, $L5] = $mk($fA, [['Brita 1', 'M3', 10, 50.00], ['Pedrisco', 'M3', 5, 60.00]]);
    $base = ['conta_id' => $conta, 'numero' => 'M-501', 'serie' => '1', 'emissao' => $hoje, 'entrada' => $hoje, 'itens' => [['pedido_item_id' => $I5[0], 'quantidade' => '10', 'valor_total' => '520,00']], 'frete' => '30,00'];
    t('parcelas que nao fecham com o total recusadas', strpos((string) erro(function () use ($nt, $id, $base) { $nt->lancar($id, $base + ['parcelas' => [['vencimento' => date('Y-m-d', strtotime('+10 days')), 'valor' => '100,00']]]); }), 'não confere') !== false);
    t('sem numero recusado', (bool) erro(function () use ($nt, $id, $base) { $nt->lancar($id, ['numero' => ''] + $base); }));
    t('emissao futura recusada', (bool) erro(function () use ($nt, $id, $base) { $nt->lancar($id, ['emissao' => date('Y-m-d', strtotime('+3 days'))] + $base); }));
    $n3 = $nt->lancar($id, $base + ['parcelas' => [['vencimento' => date('Y-m-d', strtotime('+10 days')), 'valor' => '300,00'], ['vencimento' => date('Y-m-d', strtotime('+40 days')), 'valor' => '250,00']]]);
    $N3 = $db->table('sup_notas')->where('id', $n3)->first(); $i3 = $db->table('sup_nota_itens')->where('nota_id', $n3)->first();
    t('total = produtos + frete (550), frete rateado no item e origem MANUAL', $N3->origem === 'MANUAL' && abs((float) $N3->valor_total - 550) < 0.01 && abs((float) $i3->despesa_rateada - 30) < 0.01 && $N3->chave_acesso === null && $N3->xml_hash === null);
    t('preco da nota (52/m3) diferente do pedido (50/m3): linha marcada e pedido DIVERGENTE', (int) $db->table('sup_recebimento_itens as ri')->join('sup_recebimentos as r', 'r.id', '=', 'ri.recebimento_id')->where('r.nota_id', $n3)->value('ri.divergencia_preco') === 1 && $ped($P5)->recebimento === 'DIVERGENTE');
    t('duas parcelas, dois titulos (uma por vencimento)', $db->table('sup_nota_parcelas')->where('nota_id', $n3)->count() === 2 && $db->table('fluxo')->where('id_nfc', $N3->nfc_id)->count() === 2);

    echo "[adotar recebimento sem nota]\n";
    [$P6, $I6] = $mk($fA, [['Aco CA-50', 'KG', 100, 8.00]]);
    $r6 = $rc->receber($id, ['pedido_id' => $P6, 'itens' => [['pedido_item_id' => $I6[0], 'quantidade' => '100']]]);
    $mkNota = function ($qtd, $extra = []) use ($I6, $conta, $hoje) { return ['conta_id' => $conta, 'numero' => 'M-' . mt_rand(1000, 9999), 'emissao' => $hoje, 'entrada' => $hoje, 'itens' => [['pedido_item_id' => $I6[0], 'quantidade' => $qtd, 'valor_total' => number_format($qtd * 8, 2, ',', '.')]]] + $extra; };
    t('nota com quantidade diferente do recebimento nao o adota', strpos((string) erro(function () use ($nt, $id, $mkNota, $P6, $r6) { $nt->lancar($id, $mkNota('90', ['recebimentos' => [$P6 => $r6]])); }), 'quantidade diferente') !== false);
    $n6 = $nt->lancar($id, $mkNota('100', ['recebimentos' => [$P6 => $r6]]));
    t('recebimento adotado: continua um so, agora ligado a nota (sem contar duas vezes)', (int) $db->table('sup_recebimentos')->where('pedido_id', $P6)->where('situacao', 'REGISTRADO')->count() === 1 && (int) $db->table('sup_recebimentos')->where('id', $r6)->value('nota_id') === $n6 && abs((float) $item($I6[0])->quantidade_recebida - 100) < 0.0001 && $ped($P6)->recebimento === 'TOTAL');

    echo "[sincronizar pagamentos]\n";
    $fl = $db->table('sup_nota_parcelas')->where('nota_id', $n3)->orderBy('ordem')->first();
    $db->table('fluxo')->where('N', $fl->fluxo_n)->update(['DataPagto' => $hoje, 'ValorPagto' => -300]);
    $sy = $nt->sincronizar($id);
    t('parcela paga no financeiro vira PAGA na nota', $sy['baixados'] === 1 && $db->table('sup_nota_parcelas')->where('id', $fl->id)->value('situacao') === 'PAGA' && abs((float) $db->table('sup_nota_parcelas')->where('id', $fl->id)->value('valor_pago') - 300) < 0.01);
    t('nota com parcela paga nao pode ser cancelada', strpos((string) erro(function () use ($nt, $id, $n3) { $nt->cancelar($id, $n3, 'Tentando cancelar nota com parcela paga'); }), 'já foi paga') !== false);

    echo "[cancelar nota]\n";
    t('cancelar sem motivo recusado', (bool) erro(function () use ($nt, $id, $n1) { $nt->cancelar($id, $n1, 'x'); }));
    $perm(['visualizar', 'lancar_nota']); $como($u2);
    t('sem a permissao cancelar_nota nao cancela', (bool) erro(function () use ($nt, $id, $n1) { $nt->cancelar($id, $n1, 'Cancelando sem permissao nenhuma'); }));
    $como(1);
    $fnsN1 = $pa1->pluck('fluxo_n')->all();
    $nt->cancelar($id, $n1, 'Nota lancada no pedido errado');
    t('nota CANCELADA, parcelas CANCELADA e titulos excluidos do fluxo', $db->table('sup_notas')->where('id', $n1)->value('situacao') === 'CANCELADA' && $db->table('sup_nota_parcelas')->where('nota_id', $n1)->where('situacao', 'CANCELADA')->count() === 2 && $db->table('fluxo')->whereIn('N', $fnsN1)->count() === 0);
    t('exclusao registrada na ponte (razao EXCLUIR com o titulo inteiro) e a conferencia nao acusa erro', (int) $db->table('int_fluxo_lancamentos')->where('operacao', 'EXCLUIR')->where('emp_id', $id)->count() === 2 && !array_filter(FluxoPonte::de($db)->conferir($id), function ($p) use ($n1) { return strpos($p['chave'], 'SUP_NOTA:N' . $n1 . '-') === 0; }));
    t('recebimento cancelado e pedido volta a NENHUM nos dois lados', $db->table('sup_recebimentos')->where('nota_id', $n1)->value('situacao') === 'CANCELADO' && $ped($P3)->recebimento === 'NENHUM' && $db->table('pedido')->where('id', $L3)->value('status') === 'ABERTO' && abs((float) $item($I3[0])->quantidade_recebida) < 0.0001);
    t('copia antiga removida e nfc_xml volta para conferencia', !$db->table('nfc')->where('Id', $N1->nfc_id)->exists() && $db->table('nfc_itens')->where('id_nfc', $N1->nfc_id)->count() === 0 && $db->table('nfc_xml')->where('chave', $N1->chave_acesso)->value('status') === 'conferencia' && !SupLegadoEspelho::de($db)->chaveImportada($N1->chave_acesso));
    t('cancelar de novo recusado', (bool) erro(function () use ($nt, $id, $n1) { $nt->cancelar($id, $n1, 'Cancelando a nota outra vez'); }));
    $tmp4 = sys_get_temp_dir() . '/nfe_teste_' . uniqid() . '.xml'; file_put_contents($tmp4, $conteudo); $arquivos[] = $tmp4;
    $prev3 = $nt->prepararXml($id, new UploadedFile($tmp4, 'nfe.xml', 'text/xml', null, true));
    t('com a nota cancelada a mesma NF-e pode ser lancada de novo', $prev3['token'] !== '' && count($prev3['candidatos']) >= 2);

    echo "[conciliacao com o cadastro antigo]\n";
    [$P7, $I7, $L7] = $mk($fA, [['Tubo PVC', 'M', 50, 10.00]]);
    $legItem = (int) $item($I7[0])->pedido_item_id;
    $nfcL = (int) $db->table('nfc')->insertGetId(['id_fornecedor' => $fA, 'dt_emissao' => $hoje, 'dt_chegada' => $hoje, 'nr_nota' => 'LEG-1', 'vl_total' => 200, 'id_centro_custo' => 2903, 'id_conta' => $conta, 'nr_serie' => 'CONTA', 'nf_id_origem' => 0, 'tipo_nota' => 'Compra', 'created_at' => now(), 'updated_at' => now()]);
    $nfiL = (int) $db->table('nfc_itens')->insertGetId(['id_nfc' => $nfcL, 'qtd' => 20, 'vl_unt' => 10, 'vl_total' => 200, 'nf_id_origem' => 0, 'nf_itens_id_origem' => 0, 'pedido_id' => $L7, 'pedido_item_id' => $legItem, 'created_at' => now(), 'updated_at' => now()]);
    $sl = $rc->sincronizarLegado($id);
    $RL = $db->table('sup_recebimentos')->where('pedido_id', $P7)->where('origem', 'LEGADO')->first();
    t('nota lancada na tela antiga e adotada como recebimento LEGADO (20 de 50) e pedido PARCIAL', $sl['pedidos'] === 1 && $RL && abs((float) $item($I7[0])->quantidade_recebida - 20) < 0.0001 && $ped($P7)->recebimento === 'PARCIAL');
    t('sincronizar de novo nao muda nada (idempotente)', $rc->sincronizarLegado($id)['pedidos'] === 0 && (int) $db->table('sup_recebimentos')->where('pedido_id', $P7)->where('origem', 'LEGADO')->count() === 1);
    t('recebimento LEGADO nao se cancela no modulo', strpos((string) erro(function () use ($rc, $id, $RL) { $rc->cancelar($id, $RL->id, 'Tentando cancelar recebimento legado'); }), 'cadastro antigo') !== false);
    t('com recebimento (mesmo o do cadastro antigo) o pedido emitido nao pode ser cancelado', strpos((string) erro(function () use ($id, $P7) { app(\App\Services\Suprimentos\SupPedidoService::class)->acao($id, $P7, 'cancelar', ['motivo' => 'Tentando cancelar pedido com recebimento antigo']); }), 'recebimento') !== false);
    $db->table('nfc_itens')->where('Id', $nfiL)->delete(); $db->table('nfc')->where('Id', $nfcL)->delete();
    $rc->sincronizarLegado($id);
    t('nota excluida na tela antiga: o recebimento adotado volta a zero e o pedido a NENHUM', abs((float) $item($I7[0])->quantidade_recebida) < 0.0001 && $ped($P7)->recebimento === 'NENHUM');

    echo "[espelho desligado]\n";
    config(['suprimentos.espelhar_legado' => false]);
    [$P8, $I8] = $mk($fA, [['Areia grossa', 'M3', 10, 100.00]], 'EMITIDO', false);
    $n8 = $nt->lancar($id, ['conta_id' => $conta, 'numero' => 'M-801', 'emissao' => $hoje, 'entrada' => $hoje, 'itens' => [['pedido_item_id' => $I8[0], 'quantidade' => '10', 'valor_total' => '1000,00']]]);
    $N8 = $db->table('sup_notas')->where('id', $n8)->first();
    t('sem espelho: nota so em sup_* (sem nfc_id) e titulo sem id_nfc', $N8->nfc_id === null && $db->table('fluxo')->where('N', $db->table('sup_nota_parcelas')->where('nota_id', $n8)->value('fluxo_n'))->value('id_nfc') === null && $ped($P8)->recebimento === 'TOTAL');
    $nt->cancelar($id, $n8, 'Teste de cancelamento sem espelho');
    t('sem espelho: cancela e volta a NENHUM', $ped($P8)->recebimento === 'NENHUM' && $db->table('sup_notas')->where('id', $n8)->value('situacao') === 'CANCELADA');
    t('sem espelho: sincronizar com o cadastro antigo nao faz nada', $rc->sincronizarLegado($id) === ['pedidos' => 0, 'itens' => 0]);
    config(['suprimentos.espelhar_legado' => true]);

    echo "[listagens]\n";
    $lr = $rc->listar($id); $ln = $nt->listar($id);
    t('listar devolve recebimentos com itens e notas com itens e parcelas', count($lr) >= 6 && isset($lr[0]->itens) && count($ln) >= 4 && isset($ln[0]->parcelas));
} catch (\Throwable $e) {
    $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) { echo implode(' | ', $e->erros()) . "\n"; }
}
$db->rollBack(); $central->rollBack();
$limpos = 0;
foreach (Storage::disk('local')->allFiles('suprimentos/financeiro/notas_tmp') as $a) { Storage::disk('local')->delete($a); $limpos++; }
foreach (Storage::disk('local')->allFiles('suprimentos/financeiro') as $a) { if (preg_match('#/notas/00000000000000000000000000000000000000000000\.xml$|/notas/4226[0-9]{40}\.xml$#', $a)) { Storage::disk('local')->delete($a); $limpos++; } }
foreach ($arquivos as $a) { @unlink($a); }
echo "\nresultado: $ok ok, $f falha(s); arquivos de teste removidos: $limpos\n";
exit($f ? 1 : 0);
