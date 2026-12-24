<?php
// Compras (etapa 3): fonte própria em sup_* e o cadastro antigo só pelo espelho (SupLegadoEspelho).
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Suprimentos\SupNumeracao; use App\Services\Suprimentos\SupLegadoEspelho;

session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }

echo "[arquitetura: o cadastro antigo de compras só é tocado pelo espelho]\n";
$proib = '/solicitacao_compras|solicitacao_compra_items|solicitacao_compra_sequencias|SolicitacaoCompraNumeracao|pedido_items|pedido_historico|pedido_recebimentos|table\(\s*[\'"](pedido|nfc|nfc_itens|nfc_xml|nfc_anexos)[\'"]/';
$viol = [];
foreach (glob($raiz . '/app/Services/Suprimentos/*.php') as $arq) {
    $nome = basename($arq);
    if (in_array($nome, ['SupLegadoEspelho.php'], true)) { continue; }
    $src = preg_replace('#/\*.*?\*/#s', '', file_get_contents($arq)); // ignora comentários de bloco
    $src = preg_replace('#^\s*//.*$#m', '', $src);
    if (preg_match($proib, $src, $m)) { $viol[] = $nome . ' (' . $m[0] . ')'; }
}
t('nenhum serviço de Suprimentos (fora do espelho) toca no cadastro antigo de compras', !$viol, implode(', ', $viol));
$cfg = file_get_contents($raiz . '/config/suprimentos.php');
t('o espelho está ligado por padrão (o recebimento antigo ainda depende dele)', strpos($cfg, "env('SUPRIMENTOS_ESPELHAR_LEGADO', true)") !== false && SupLegadoEspelho::ativo());

echo "[estrutura das tabelas]\n";
$col = function ($t, $c) use ($db) { return (int) $db->selectOne("SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?", [$t, $c])->n === 1; };
t('sup_solicitacao_itens tem saldo próprio', $col('sup_solicitacao_itens', 'quantidade_atendida') && $col('sup_solicitacao_itens', 'quantidade_saldo') && $col('sup_solicitacao_itens', 'situacao'));
t('sup_solicitacoes tem atendimento e datas', $col('sup_solicitacoes', 'atendimento') && $col('sup_solicitacoes', 'data_necessidade') && $col('sup_solicitacoes', 'cancelada_em'));
t('sup_pedidos tem data do pedido', $col('sup_pedidos', 'data_pedido'));
t('solicitacao_id aceita NULL (solicitação sem cópia no cadastro antigo)', $db->selectOne("SELECT IS_NULLABLE v FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sup_solicitacoes' AND COLUMN_NAME = 'solicitacao_id'")->v === 'YES');
t('número da solicitação e do pedido são únicos', (int) $db->selectOne("SELECT COUNT(*) n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_NAME IN ('sup_sol_numero_uq', 'sup_ped_nr_pedido_uq')")->n === 2);

$db->beginTransaction();
try {
    echo "[numeração própria]\n";
    $id = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-NUM', 'nome' => 'Empreendimento de teste de numeração', 'ca_cod' => 2903, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);
    $id2 = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-NUM2', 'nome' => 'Outro empreendimento de teste', 'ca_cod' => 99990002, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);
    $a = SupNumeracao::proximo($db, $id, 'SOLICITACAO'); $b = SupNumeracao::proximo($db, $id, 'SOLICITACAO'); $c = SupNumeracao::proximo($db, $id, 'PEDIDO'); $d = SupNumeracao::proximo($db, $id2, 'SOLICITACAO');
    t('sequência começa em 1 e cresce de 1 em 1', $a === 1 && $b === 2);
    t('cada tipo e cada empreendimento têm a sua sequência', $c === 1 && $d === 1);
    t('uma linha por empreendimento e tipo (sem duplicar)', (int) $db->table('sup_sequencias')->where('emp_id', $id)->count() === 2);
    $e = null; try { $db->table('sup_sequencias')->insert(['emp_id' => $id, 'tipo' => 'SOLICITACAO', 'ultima_sequencia' => 9, 'created_at' => now(), 'updated_at' => now()]); } catch (\Illuminate\Database\QueryException $q) { $e = (string) ($q->errorInfo[1] ?? ''); }
    t('o banco recusa sequência duplicada (1062)', $e === '1062', (string) $e);

    echo "[espelho desligado devolve vazio e não escreve]\n";
    config(['suprimentos.espelhar_legado' => false]);
    $esp = SupLegadoEspelho::de($db);
    t('leituras vazias', $esp->pedidos([1])->isEmpty() && $esp->itensDosPedidos([1])->isEmpty() && $esp->recebimentoPorItem([1])->isEmpty() && $esp->statusSolicitacoes([1])->isEmpty() && $esp->pedidosPorSolicitacao([1]) === [] && $esp->notasDoPedido(1) === [] && !$esp->temRecebimento(1) && !$esp->nrPedidoExiste('QUALQUER'));
    t('reconciliar não faz nada', $esp->reconciliar(1) === []);
    config(['suprimentos.espelhar_legado' => true]);
} catch (\Throwable $e) {
    $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
}
$db->rollBack();
echo "\nresultado: $ok ok, $f falha(s)\n";
exit($f ? 1 : 0);
