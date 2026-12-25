<?php

namespace App\Services\Suprimentos;

use App\Services\Financeiro\FinPagarService;
use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Nota fiscal de compra (manual ou XML da NF-e) ligada a itens de pedidos EMITIDOS do módulo. Lançar a nota, numa transação:
 *  1. valida emitente = fornecedor do pedido, chave/numero sem duplicidade (inclusive no cadastro antigo), unidades e conversor;
 *  2. cria sup_notas, sup_nota_itens (despesas rateadas) e um recebimento por pedido (ou adota um recebimento sem nota já registrado);
 *  3. espelha a nota no cadastro antigo (SupLegadoEspelho: nfc, nfc_itens, nfc_xml) para os relatórios fiscais de lá;
 *  4. gera os títulos a pagar PELA PONTE financeira (FluxoPonte), um por parcela, e baixa a provisão do mês como a entrada antiga faz.
 * Cancelar a nota (só sem parcela paga) exclui os títulos pela ponte, cancela os recebimentos e desfaz a cópia antiga.
 * O XML original fica guardado com SHA-256; a chave de acesso é única. Dados do XML nunca vêm do navegador: o lançamento relê o arquivo.
 */
class SupNotaService extends SupBase
{
    const EPS = 0.0005;

    private function nota(int $empId, int $id, bool $lock = false)
    {
        $q = $this->db()->table('sup_notas')->where('id', $id)->where('emp_id', $empId);
        $n = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$n) { throw new TerrenoException('Nota fiscal não encontrada.', 404); }
        return $n;
    }

    private function disco() { return Storage::disk('local'); }

    public function fornecedorPorDoc(string $doc): ?object
    {
        if ($doc === '') { return null; }
        $l = $this->db()->table('cli')->select('Cod', 'Razao', 'Forn')->whereRaw("REPLACE(REPLACE(REPLACE(Cnpj,'.',''),'/',''),'-','') = ?", [$doc])->orderBy('Forn')->first();
        return $l ?: null;
    }

    // ------------------------------------------------------------------ XML: pré-visualização

    /** Lê o XML enviado, confere duplicidade e emitente e devolve os dados para o pareamento com os itens do pedido. Guarda o arquivo sob um token. */
    public function prepararXml(int $empId, UploadedFile $arq): array
    {
        $this->exigir('lancar_nota');
        $this->empAcesso($empId);
        $cfg = config('suprimentos.nota_xml');
        if (strtolower($arq->getClientOriginalExtension()) !== 'xml') { throw new TerrenoException('Envie o arquivo XML da NF-e.'); }
        if ($arq->getSize() > $cfg['max_kb'] * 1024) { throw new TerrenoException('O XML passa do limite de ' . $cfg['max_kb'] . ' KB.'); }
        $pv = $this->prepararConteudo($empId, (string) file_get_contents($arq->getRealPath()));
        try { $this->disco()->put($this->caminhoTmp($pv['token']) . '.nome', basename(str_replace('\\', '/', (string) $arq->getClientOriginalName()))); } catch (\Throwable $e) { /* só serve para organizar a pasta de downloads */ }
        return $pv;
    }

    /** Prévia da nota a partir de um XML já baixado da Receita (SEFAZ) pela chave de acesso. */
    public function prepararSefaz(int $empId, string $chave): array
    {
        $this->exigir('lancar_nota');
        $this->empAcesso($empId);
        if (!preg_match('/^\d{44}$/', $chave)) { throw new TerrenoException('Chave de acesso inválida.'); }
        $conteudo = app(\App\Services\Fiscal\SefazDistribuicaoService::class)->xmlCompleto($chave);
        if ($conteudo === null) { throw new TerrenoException('O XML completo desta nota ainda não foi recebido. Manifeste a ciência da operação e consulte a Receita novamente.'); }
        return $this->prepararConteudo($empId, $conteudo);
    }

    private function prepararConteudo(int $empId, string $conteudo): array
    {
        $r = SupNfeXml::ler($conteudo);
        if ($r['erros']) { throw new TerrenoException($r['erros']); }
        $d = $r['dados'];
        $aviso = [];
        if ($this->duplicidade($empId, $d['chave'], $d['numero'], $d['serie'], null)) { throw new TerrenoException($this->duplicidade($empId, $d['chave'], $d['numero'], $d['serie'], null)); }
        $forn = $this->fornecedorPorDoc($d['emitente']['doc']);
        if (!$forn) { $aviso[] = 'O emitente (' . $d['emitente']['doc'] . ') não está cadastrado como fornecedor: cadastre-o antes de lançar a nota.'; }
        elseif ((int) $forn->Forn !== -1) { $aviso[] = 'O emitente está cadastrado, mas não marcado como fornecedor.'; }
        $token = bin2hex(random_bytes(16));
        $this->disco()->put($this->caminhoTmp($token), $conteudo);
        $cand = $forn ? $this->candidatos($empId, (int) $forn->Cod) : [];
        return ['token' => $token, 'dados' => $d, 'fornecedor' => $forn ? ['cod' => (int) $forn->Cod, 'razao' => trim($forn->Razao)] : null, 'avisos' => $aviso, 'candidatos' => $cand, 'vinculos' => $this->vinculosDaNota($forn ? (int) $forn->Cod : null, $d['itens'])];
    }

    private function caminhoTmp(string $token): string
    {
        return 'suprimentos/' . session('base') . '/notas_tmp/' . $token . '.xml';
    }

    /** Itens de pedidos emitidos do fornecedor que ainda têm saldo a receber. */
    public function candidatos(int $empId, int $fornecedorCli): array
    {
        $db = $this->db();
        $rows = $db->table('sup_pedido_itens as i')->join('sup_pedidos as p', 'p.id', '=', 'i.pedido_id')->where('p.emp_id', $empId)->where('p.fornecedor_cli', $fornecedorCli)->where('p.situacao', 'EMITIDO')->where('p.recebimento', '<>', 'ENCERRADO')
            ->orderByDesc('p.id')->orderBy('i.id')->limit(400)->get(['i.id', 'i.descricao', 'i.unidade', 'i.quantidade', 'i.quantidade_recebida', 'i.vlr_unit', 'i.valor_total', 'p.numero as pedido', 'p.conta_id']);
        $out = [];
        foreach ($rows as $r) {
            $saldo = round((float) $r->quantidade - (float) $r->quantidade_recebida, 4);
            if ($saldo > self::EPS) { $out[] = ['pedido_item_id' => (int) $r->id, 'pedido' => $r->pedido, 'conta_id' => $r->conta_id ? (int) $r->conta_id : null, 'descricao' => $r->descricao, 'unidade' => $r->unidade, 'saldo' => $saldo, 'unit_pedido' => (float) $r->quantidade > 0 ? round((float) $r->valor_total / (float) $r->quantidade, 4) : (float) $r->vlr_unit]; }
        }
        return $out;
    }

    /** Mensagem de duplicidade (ou null). $ignorarId: nota que está sendo tratada. */
    private function duplicidade(int $empId, ?string $chave, string $numero, ?string $serie, ?int $ignorarId): ?string
    {
        $db = $this->db();
        if ($chave) {
            $q = $db->table('sup_notas')->where('chave_acesso', $chave)->where('situacao', 'LANCADA');
            if ($ignorarId) { $q->where('id', '<>', $ignorarId); }
            if ($q->exists()) { return 'Esta NF-e (chave ' . $chave . ') já foi lançada no módulo.'; }
            if (SupLegadoEspelho::de($db)->chaveImportada($chave)) { return 'Esta NF-e já foi importada no cadastro antigo de compras.'; }
        }
        return null;
    }

    // ------------------------------------------------------------------ lançamento

    public function lancar(int $empId, array $in): int
    {
        $this->exigir('lancar_nota');
        $id = $this->tx(function ($desfazer) use ($empId, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $cfg = config('suprimentos'); $rec = app(SupRecebimentoService::class); $ponte = FluxoPonte::de($db);
            CentroCustoGuarda::exigir($db, $e, 'SupNotaService::lancar'); // antes de qualquer nota, parcela ou título no fluxo
            $conta = (int) ($in['conta_id'] ?? 0);
            if (!$conta || !$db->table('conta')->where('Cod', $conta)->exists()) { throw new TerrenoException('Informe uma conta válida do plano de contas.'); }
            $entrada = (string) ($in['entrada'] ?? date('Y-m-d'));
            if (!$this->dataValida($entrada) || $entrada > date('Y-m-d')) { throw new TerrenoException('Informe a data de entrada da nota (válida e não futura).'); }

            // ---- fonte: XML relido do disco (nunca dos campos do navegador) ou lançamento manual
            $xml = null; $origem = 'MANUAL'; $linhasFonte = [];
            if (!empty($in['xml_token'])) {
                if (!preg_match('/^[a-f0-9]{32}$/', (string) $in['xml_token'])) { throw new TerrenoException('Token do XML inválido.'); }
                $cam = $this->caminhoTmp((string) $in['xml_token']);
                if (!$this->disco()->exists($cam)) { throw new TerrenoException('O XML enviado expirou. Envie o arquivo de novo.'); }
                $conteudo = $this->disco()->get($cam);
                $r = SupNfeXml::ler($conteudo);
                if ($r['erros']) { throw new TerrenoException($r['erros']); }
                $xml = $r['dados']; $origem = 'XML';
                $numero = $xml['numero']; $serie = $xml['serie']; $chave = $xml['chave']; $emissao = $xml['emissao'];
                $forn = $this->fornecedorPorDoc($xml['emitente']['doc']);
                if (!$forn) { throw new TerrenoException('O emitente da NF-e (' . $xml['emitente']['doc'] . ') não está cadastrado como fornecedor.'); }
                $fornecedorCli = (int) $forn->Cod; $fornecedorNome = trim($forn->Razao);
                $pareadas = []; foreach ((array) ($in['itens'] ?? []) as $l) { $pareadas[(int) ($l['xml_n'] ?? 0)] = $l; }
                foreach ($xml['itens'] as $xi) {
                    $l = $pareadas[$xi['n']] ?? null;
                    $foraProd = $l && empty($l['pedido_item_id']) ? (int) ($l['fora_prod_id'] ?? 0) : 0;
                    if ($foraProd) {
                        $this->exigir('lancar_item_fora_pedido');
                        $just = trim((string) ($in['justificativa_fora'] ?? ''));
                    }
                    if (!$l || (empty($l['pedido_item_id']) && !$foraProd)) { throw new TerrenoException('O item ' . $xi['n'] . ' da NF-e (' . $xi['descricao'] . ') não foi ligado a um item de pedido nem a um produto (fora do pedido).'); }
                    $linhasFonte[] = ['cod_forn' => trim((string) ($xi['cod'] ?? '')), 'fora_prod' => $foraProd, 'justificativa_fora' => $foraProd ? mb_substr($just, 0, 255) : null, 'pedido_item_id' => (int) ($l['pedido_item_id'] ?? 0), 'descricao' => $xi['descricao'], 'und_xml' => $xi['und'], 'qtd_xml' => $xi['qtd'], 'conversor' => ($l['conversor'] ?? '') === '' ? null : $this->num($l['conversor']), 'valor_total' => $xi['valor'], 'desconto' => $xi['desconto'], 'ncm' => $xi['ncm'], 'cfop' => $xi['cfop'], 'justificativa' => $l['justificativa'] ?? null];
                }
                $tot = $xml['totais']; $dups = $xml['duplicatas'];
            } else {
                $numero = trim((string) ($in['numero'] ?? '')); $serie = trim((string) ($in['serie'] ?? '')) ?: null; $chave = null; $emissao = (string) ($in['emissao'] ?? '');
                if ($numero === '' || mb_strlen($numero) > 20) { throw new TerrenoException('Informe o número da nota (até 20 caracteres).'); }
                if (!$this->dataValida($emissao) || $emissao > date('Y-m-d')) { throw new TerrenoException('Informe a data de emissão (válida e não futura).'); }
                foreach ((array) ($in['itens'] ?? []) as $l) {
                    $linhasFonte[] = ['pedido_item_id' => (int) ($l['pedido_item_id'] ?? 0), 'descricao' => null, 'und_xml' => null, 'qtd_xml' => null, 'conversor' => null, 'quantidade' => $this->num($l['quantidade'] ?? 0), 'valor_total' => round($this->num($l['valor_total'] ?? 0), 2), 'desconto' => round($this->num($l['desconto'] ?? 0), 2), 'ncm' => null, 'cfop' => null, 'justificativa' => $l['justificativa'] ?? null];
                }
                $tot = ['produtos' => round(array_sum(array_column($linhasFonte, 'valor_total')), 2), 'frete' => round($this->num($in['frete'] ?? 0), 2), 'outras' => round($this->num($in['outras_despesas'] ?? 0), 2), 'desconto' => round(array_sum(array_column($linhasFonte, 'desconto')), 2)];
                $tot['nf'] = round($tot['produtos'] + $tot['frete'] + $tot['outras'] - $tot['desconto'], 2);
                $dups = null; $fornecedorCli = 0; $fornecedorNome = '';
            }
            if (!$linhasFonte) { throw new TerrenoException('Informe ao menos um item da nota.'); }
            if ($tot['nf'] <= 0) { throw new TerrenoException('O valor total da nota deve ser maior que zero.'); }
            if ($d = $this->duplicidade($empId, $chave, $numero, $serie, null)) { throw new TerrenoException($d); }

            // ---- itens de pedido, pedidos e fornecedor
            $pedidos = []; $erros = []; $itens = [];
            foreach ($linhasFonte as $k => $l) {
                if (!empty($l['fora_prod'])) {
                    $prod = $db->table('prod')->where('Id', $l['fora_prod'])->first(['Id', 'descricao', 'und']);
                    if (!$prod) { $erros[] = 'Item ' . ($k + 1) . ' (' . $l['descricao'] . '): o produto escolhido não existe mais no cadastro.'; continue; }
                    $pv = (object) ['id' => null, 'pedido_id' => null, 'sol_item_id' => null, 'descricao' => trim($prod->descricao), 'unidade' => trim($prod->und), 'avulso' => true, 'prod_id' => (int) $prod->Id];
                    $itens[] = ['l' => $l, 'pi' => $pv, 'p' => null];
                    continue;
                }
                $pi = $db->table('sup_pedido_itens')->where('id', $l['pedido_item_id'])->lockForUpdate()->first();
                if (!$pi) { $erros[] = 'Item ' . ($k + 1) . ': o item de pedido informado não existe.'; continue; }
                $p = $pedidos[$pi->pedido_id] ?? ($pedidos[$pi->pedido_id] = $db->table('sup_pedidos')->where('id', $pi->pedido_id)->lockForUpdate()->first());
                if ((int) $p->emp_id !== $empId) { $erros[] = 'Item ' . ($k + 1) . ': o pedido ' . $p->numero . ' é de outro empreendimento.'; continue; }
                if (!$fornecedorCli) { $fornecedorCli = (int) $p->fornecedor_cli; $fornecedorNome = $p->fornecedor_nome; }
                if ((int) $p->fornecedor_cli !== $fornecedorCli) { $erros[] = 'Item ' . ($k + 1) . ': o pedido ' . $p->numero . ' é de outro fornecedor (' . $p->fornecedor_nome . ').'; continue; }
                $itens[] = ['l' => $l, 'pi' => $pi, 'p' => $p];
            }
            if ($erros) { throw new TerrenoException($erros); }
            foreach ($pedidos as $p) { $rec->reconciliarLegado((int) $p->id); }

            // ---- quantidades na unidade do pedido, valor unitário efetivo e rateio das despesas
            $despesas = round($tot['frete'] + $tot['outras'], 2); $base = 0.0;
            foreach ($itens as &$x) {
                $l = $x['l']; $pi = $x['pi'];
                if ($l['qtd_xml'] !== null) {
                    $conv = $l['conversor'];
                    if ($conv === null) { if (strtoupper(trim($pi->unidade)) !== strtoupper(trim((string) $l['und_xml']))) { $erros[] = $l['descricao'] . ': a unidade da nota (' . $l['und_xml'] . ') difere da do pedido (' . $pi->unidade . '); informe o conversor.'; continue; } $conv = 1.0; }
                    if ($conv <= 0) { $erros[] = $l['descricao'] . ': conversor inválido.'; continue; }
                    $x['q'] = round((float) $l['qtd_xml'] * $conv, 4); $x['conv'] = $conv;
                } else { $x['q'] = round((float) $l['quantidade'], 4); $x['conv'] = null; }
                if ($x['q'] <= 0) { $erros[] = $pi->descricao . ': quantidade inválida.'; continue; }
                if ($l['valor_total'] <= 0) { $erros[] = $pi->descricao . ': valor do item inválido.'; continue; }
                $liq = round($l['valor_total'] - $l['desconto'], 2); $x['liq'] = $liq; $base += $liq;
                $x['unit'] = round($liq / $x['q'], 4);
            }
            unset($x);
            if ($erros) { throw new TerrenoException($erros); }
            if (abs(round(array_sum(array_column(array_column($itens, 'l'), 'valor_total')), 2) - $tot['produtos']) > (float) $cfg['tolerancia_total_nota']) { throw new TerrenoException('A soma dos itens não confere com o total de produtos da nota.'); }
            $resto = $despesas;
            foreach ($itens as $k => &$x) { $x['desp'] = $k === count($itens) - 1 ? round($resto, 2) : ($base > 0 ? round($despesas * $x['liq'] / $base, 2) : 0.0); $resto -= $x['desp']; }
            unset($x);

            // ---- parcelas
            $parc = [];
            $fonteParc = isset($in['parcelas']) && is_array($in['parcelas']) && $in['parcelas'] ? $in['parcelas'] : ($dups ?: [['vencimento' => $entrada, 'valor' => $tot['nf']]]);
            foreach ($fonteParc as $k => $pp) {
                $v = (string) ($pp['vencimento'] ?? ''); $val = round($this->num($pp['valor'] ?? 0), 2);
                if (!$this->dataValida($v)) { throw new TerrenoException('Parcela ' . ($k + 1) . ': informe o vencimento.'); }
                if ($val <= 0) { throw new TerrenoException('Parcela ' . ($k + 1) . ': valor inválido.'); }
                $parc[] = ['ordem' => $k + 1, 'vencimento' => $v, 'valor' => $val];
            }
            if (abs(array_sum(array_column($parc, 'valor')) - $tot['nf']) > 0.005) { throw new TerrenoException('A soma das parcelas (R$ ' . number_format(array_sum(array_column($parc, 'valor')), 2, ',', '.') . ') não confere com o total da nota (R$ ' . number_format($tot['nf'], 2, ',', '.') . ').'); }

            // ---- nota
            $hash = null; $caminho = null;
            if ($xml) {
                $caminho = 'suprimentos/' . session('base') . '/' . $empId . '/notas/' . $xml['chave'] . '.xml';
                $this->disco()->put($caminho, $conteudo); $hash = hash('sha256', $conteudo);
                $desfazer(function () use ($caminho) { $this->disco()->delete($caminho); });
            }
            $nid = (int) $db->table('sup_notas')->insertGetId(['emp_id' => $empId, 'numero' => $numero, 'serie' => $serie, 'chave_acesso' => $chave, 'fornecedor_cli' => $fornecedorCli, 'fornecedor_nome' => mb_substr($fornecedorNome, 0, 150), 'emissao' => $emissao, 'entrada' => $entrada,
                'valor_produtos' => $tot['produtos'], 'frete' => $tot['frete'], 'outras_despesas' => $tot['outras'], 'desconto' => $tot['desconto'], 'valor_total' => $tot['nf'], 'conta_id' => $conta, 'ca_cod' => (int) $e->ca_cod, 'origem' => $origem, 'situacao' => 'LANCADA',
                'xml_caminho' => $caminho, 'xml_hash' => $hash, 'observacao' => $this->txt($in['observacao'] ?? '', 1000), 'versao' => 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($itens as $x) {
                $l = $x['l'];
                $avulso = !empty($x['pi']->avulso);
                $prodId = $avulso ? $x['pi']->prod_id : ($x['pi']->sol_item_id ? $db->table('sup_solicitacao_itens as si')->join('sup_plano_itens as pl', 'pl.id', '=', 'si.plano_item_id')->where('si.id', $x['pi']->sol_item_id)->value('pl.prod_id') : null);
                $db->table('sup_nota_itens')->insert(['nota_id' => $nid, 'pedido_item_id' => $avulso ? null : $x['pi']->id, 'fora_pedido' => $avulso ? 1 : 0, 'justificativa' => $avulso ? ($l['justificativa_fora'] ?? null) : null, 'prod_id' => $prodId ?: null, 'descricao' => mb_substr($l['descricao'] ?: $x['pi']->descricao, 0, 200), 'unidade' => $x['pi']->unidade, 'quantidade' => $x['q'], 'vlr_unit' => $x['unit'], 'valor_total' => $l['valor_total'], 'desconto' => $l['desconto'],
                    'despesa_rateada' => $x['desp'], 'und_xml' => $l['und_xml'], 'qtd_xml' => $l['qtd_xml'], 'conversor' => $x['conv'], 'ncm' => $l['ncm'], 'cfop' => $l['cfop']]);
                if ($avulso && $prodId && $fornecedorCli && ($l['cod_forn'] ?? '') !== '') { $this->gravarVinculoProduto($fornecedorCli, (string) $l['cod_forn'], (int) $prodId); }
            }

            // ---- recebimentos: um por pedido (ou adota um recebimento sem nota)
            $adotar = (array) ($in['recebimentos'] ?? []);
            foreach ($pedidos as $pid => $p) {
                $linhas = [];
                foreach ($itens as $x) { if ((int) $x['pi']->pedido_id === (int) $pid) { $linhas[] = ['pedido_item_id' => $x['pi']->id, 'quantidade' => $x['q'], 'valor_unit_nota' => $x['unit'], 'justificativa' => $x['l']['justificativa'] ?? null]; } }
                if (!empty($adotar[$pid])) { $this->adotarRecebimento($empId, (int) $adotar[$pid], $p, $linhas, $nid); $rec->recalcularPedido((int) $pid); continue; }
                $prep = $rec->prepararLinhas($p, $linhas);
                $rec->gravar($e, $p, $prep, ['data' => $entrada, 'recebido_por' => $this->usuario(), 'observacao' => 'Nota fiscal ' . $numero], $nid);
            }

            // ---- cópia no cadastro antigo e títulos pela ponte
            $nfc = SupLegadoEspelho::de($db)->espelharNota($nid, $desfazer);
            $obs = '';
            foreach ($itens as $x) { $obs .= rtrim(rtrim(number_format($x['q'], 4, '.', ''), '0'), '.') . ' ' . $x['pi']->unidade . ' de ' . $x['pi']->descricao . "\n"; }
            $obs = mb_substr($obs, 0, 199);
            foreach ($parc as $pp) {
                $chaveP = 'N' . $nid . '-' . $pp['ordem'];
                $titulo = ['NF' => (int) preg_replace('/\D+/', '', $numero) ?: 0, 'Dpl' => mb_substr($numero . '/' . $pp['ordem'], 0, 13), 'Fornecedor' => $fornecedorCli, 'Desp' => $conta, 'Valor' => -$pp['valor'], 'DataCom' => $emissao, 'DataVenc' => $pp['vencimento'],
                    'CodCa' => (int) $e->ca_cod, 'Obs' => $obs, 'Lanc' => $cfg['nota_conta_lanc'], 'Tipo' => 'DÉBITO', 'CodSerie' => 1];
                if ($nfc) { $titulo['id_nfc'] = $nfc; }
                $fn = $ponte->lancar('SUP_NOTA', $chaveP, $titulo, $desfazer, $empId);
                $ponte->consumirProvisao('SUP_NOTA_PROV', $chaveP, $conta, (int) $e->ca_cod, $pp['vencimento'], $pp['valor'], $desfazer, $empId);
                $db->table('sup_nota_parcelas')->insert(['nota_id' => $nid, 'ordem' => $pp['ordem'], 'vencimento' => $pp['vencimento'], 'valor' => $pp['valor'], 'chave' => $chaveP, 'fluxo_n' => $fn, 'situacao' => 'ABERTA']);
                // Contas a Pagar: espelha a parcela na mesma transação (falha do espelho desfaz a nota inteira, inclusive os títulos do fluxo)
                app(FinPagarService::class)->espelharEmTransacao($e, ['origem_tipo' => 'SUP_NOTA', 'origem_id' => (int) $nid, 'fornecedor_cli' => $fornecedorCli, 'descricao' => 'Nota ' . $numero],
                    ['origem_tipo' => 'SUP_NOTA', 'origem_chave' => $chaveP, 'ordem' => (int) $pp['ordem'], 'tipo' => 'NOTA', 'descricao' => 'Parcela ' . $pp['ordem'] . ' da nota ' . $numero, 'vencimento' => $pp['vencimento'], 'valor_original' => $pp['valor'],
                        'fluxo_n' => $fn, 'fornecedor_cli' => $fornecedorCli, 'conta_id' => $conta], 'SupNotaService::lancar');
            }
            $this->registrar($empId, 'NOTA FISCAL LANÇADA', null, ['numero' => $numero, 'serie' => $serie, 'chave' => $chave, 'fornecedor' => $fornecedorNome, 'total' => $tot['nf'], 'itens' => count($itens), 'parcelas' => count($parc), 'origem' => $origem, 'pedidos' => array_values(array_map(function ($p) { return $p->numero; }, $pedidos)), 'nfc_id' => $nfc], null, null, null, 'NOTA', $nid);
            return ['nid' => $nid, 'tmp' => !empty($in['xml_token']) ? $this->caminhoTmp((string) $in['xml_token']) : null, 'nome' => preg_replace('/[^0-9A-Za-z_-]+/', '', (string) ($chave ?: ($numero . '-' . ($serie ?? '')))) ?: ('nota-' . $nid)];
        });
        if ($id['tmp']) {
            // o XML lançado sai da área temporária e vai para a pasta "importados" (por mês), para guardar e conferir depois
            $nomeOrig = null; try { if ($this->disco()->exists($id['tmp'] . '.nome')) { $nomeOrig = trim((string) $this->disco()->get($id['tmp'] . '.nome')); $this->disco()->delete($id['tmp'] . '.nome'); } } catch (\Throwable $e) { $nomeOrig = null; }
            $this->guardarXmlDownloads($id['tmp'], $nomeOrig);
            try {
                $dest = 'suprimentos/' . session('base') . '/notas_xml/importados/' . date('Y-m') . '/' . $id['nome'] . '.xml';
                if ($this->disco()->exists($dest)) { $dest = 'suprimentos/' . session('base') . '/notas_xml/importados/' . date('Y-m') . '/' . $id['nome'] . '-' . $id['nid'] . '.xml'; }
                $this->disco()->move($id['tmp'], $dest);
            } catch (\Throwable $e) { try { $this->disco()->delete($id['tmp']); } catch (\Throwable $e2) { /* limpeza do temporário é opcional */ } }
        }
        return (int) $id['nid'];
    }

    /** XML guardado sob o token, já lido (sem namespace), para o DANFE de conferência no modelo do concrerio. */
    public function danfeXml(int $empId, string $token): \SimpleXMLElement
    {
        $this->exigir('lancar_nota'); $this->empAcesso($empId);
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) { throw new TerrenoException('Token do XML inválido.'); }
        $cam = $this->caminhoTmp($token);
        if (!$this->disco()->exists($cam)) { throw new TerrenoException('O XML enviado expirou. Envie o arquivo de novo.'); }
        return $this->raizNfe((string) $this->disco()->get($cam));
    }

    /** XML guardado de uma nota já lançada (confere o SHA-256), pronto para o DANFE. */
    public function danfeXmlNota(int $empId, int $nid): \SimpleXMLElement
    {
        return $this->raizNfe($this->xml($empId, $nid)['conteudo']);
    }

    public function raizNfe(string $xml): \SimpleXMLElement
    {
        if (stripos($xml, '<!DOCTYPE') !== false) { throw new TerrenoException('XML recusado.'); }
        $limpo = str_replace(' xmlns="http://www.portalfiscal.inf.br/nfe"', '', $xml);
        $ant = libxml_use_internal_errors(true);
        $raiz = simplexml_load_string($limpo, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($ant);
        if ($raiz === false || !isset($raiz->NFe->infNFe)) { throw new TerrenoException('Não foi possível ler o XML da nota.'); }
        return $raiz;
    }

    /** (antigo) Dados formatados do XML. */
    public function danfeDados(int $empId, string $token): array
    {
        $this->exigir('lancar_nota'); $this->empAcesso($empId);
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) { throw new TerrenoException('Token do XML inválido.'); }
        $cam = $this->caminhoTmp($token);
        if (!$this->disco()->exists($cam)) { throw new TerrenoException('O XML enviado expirou. Envie o arquivo de novo.'); }
        $doc = new \DOMDocument();
        if (!$doc->loadXML((string) $this->disco()->get($cam), LIBXML_NONET)) { throw new TerrenoException('XML ilegível.'); }
        $xp = new \DOMXPath($doc); $xp->registerNamespace('n', 'http://www.portalfiscal.inf.br/nfe');
        $v = function (string $q, ?\DOMNode $em = null) use ($xp): string {
            $q = preg_replace('#(^|/)(?!\.|@|n:|/)([A-Za-z])#', '$1n:$2', $q);
            $no = $xp->query(($em ? './' : '//') . $q, $em)->item(0); return $no ? trim($no->textContent) : '';
        };
        $m = function ($x) { return $x === '' ? '0,00' : number_format((float) $x, 2, ',', '.'); };
        $q = function ($x) { return $x === '' ? '' : rtrim(rtrim(number_format((float) $x, 4, ',', '.'), '0'), ','); };
        $data = function ($x) { $t = $x ? strtotime($x) : false; return $t ? date('d/m/Y H:i', $t) : ''; };
        $dia = function ($x) { $t = $x ? strtotime($x) : false; return $t ? date('d/m/Y', $t) : ''; };
        $doc_ = function ($x) { $x = preg_replace('/\D/', '', (string) $x); return strlen($x) === 14 ? preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $x) : (strlen($x) === 11 ? preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $x) : $x); };
        $ender = function (string $base) use ($v) { return trim($v($base . '/xLgr') . ', ' . $v($base . '/nro') . ' - ' . $v($base . '/xBairro') . ' - ' . $v($base . '/xMun') . '/' . $v($base . '/UF') . ' - CEP ' . $v($base . '/CEP'), ' ,-'); };
        $chave = preg_replace('/\D/', '', (string) $xp->query('//n:infNFe/@Id')->item(0)?->nodeValue);
        $emissao = $v('ide/dhEmi') ?: $v('ide/dEmi');
        $itens = [];
        foreach ($xp->query('//n:det') as $det) {
            $itens[] = ['n' => $det->getAttribute('nItem'), 'cod' => $v('prod/cProd', $det), 'descricao' => $v('prod/xProd', $det), 'ncm' => $v('prod/NCM', $det), 'cfop' => $v('prod/CFOP', $det), 'und' => $v('prod/uCom', $det),
                'qtd' => $q($v('prod/qCom', $det)), 'unit' => $m($v('prod/vUnCom', $det)), 'desc' => $m($v('prod/vDesc', $det)), 'total' => $m($v('prod/vProd', $det)),
                'cst' => $v('imposto/ICMS/*/orig', $det) . ($v('imposto/ICMS/*/CST', $det) ?: $v('imposto/ICMS/*/CSOSN', $det)), 'bc' => $m($v('imposto/ICMS/*/vBC', $det)), 'icms' => $m($v('imposto/ICMS/*/vICMS', $det)), 'ipi' => $m($v('imposto/IPI/IPITrib/vIPI', $det)),
                'aliq' => $v('imposto/ICMS/*/pICMS', $det) !== '' ? $m($v('imposto/ICMS/*/pICMS', $det)) : '', 'aliqipi' => $v('imposto/IPI/IPITrib/pIPI', $det) !== '' ? $m($v('imposto/IPI/IPITrib/pIPI', $det)) : ''];
        }
        $dups = [];
        foreach ($xp->query('//n:cobr/n:dup') as $dup) { $dups[] = ['numero' => $v('nDup', $dup), 'venc' => $dia($v('dVenc', $dup)), 'valor' => $m($v('vDup', $dup))]; }
        $fretes = ['0' => '0 – Remetente (CIF)', '1' => '1 – Destinatário (FOB)', '2' => '2 – Terceiros', '3' => '3 – Próprio remetente', '4' => '4 – Próprio destinatário', '9' => '9 – Sem frete'];
        $mf = $v('transp/modFrete');
        return [
            'numero' => $v('ide/nNF'), 'serie' => $v('ide/serie'), 'tipo' => $v('ide/tpNF'), 'natureza' => $v('ide/natOp'), 'emissao' => $data($emissao), 'saida' => $data($v('ide/dhSaiEnt') ?: $v('ide/dSaiEnt')),
            'chave' => $chave, 'chave_fmt' => trim(chunk_split($chave, 4, ' ')), 'protocolo' => trim($v('protNFe/infProt/nProt') . ' ' . $data($v('protNFe/infProt/dhRecbto'))),
            'emitente' => ['nome' => $v('emit/xNome'), 'fantasia' => $v('emit/xFant'), 'doc' => $doc_($v('emit/CNPJ') ?: $v('emit/CPF')), 'ie' => $v('emit/IE'), 'fone' => $v('emit/enderEmit/fone'), 'endereco' => $ender('emit/enderEmit')],
            'destinatario' => ['nome' => $v('dest/xNome'), 'doc' => $doc_($v('dest/CNPJ') ?: $v('dest/CPF')), 'ie' => $v('dest/IE'), 'endereco' => trim($v('dest/enderDest/xLgr') . ', ' . $v('dest/enderDest/nro') . ' ' . $v('dest/enderDest/xCpl'), ' ,'), 'bairro' => $v('dest/enderDest/xBairro'), 'cep' => $v('dest/enderDest/CEP'), 'mun' => $v('dest/enderDest/xMun'), 'uf' => $v('dest/enderDest/UF'), 'fone' => $v('dest/enderDest/fone')],
            'emissao_dia' => $dia($emissao), 'saida_dia' => $dia($v('ide/dhSaiEnt') ?: $v('ide/dSaiEnt')), 'saida_hora' => ($t = strtotime($v('ide/dhSaiEnt') ?: '')) ? date('H:i:s', $t) : '', 'barras' => $this->codigoBarras128c($chave),
            'totais' => ['vBC' => $m($v('total/ICMSTot/vBC')), 'vICMS' => $m($v('total/ICMSTot/vICMS')), 'vST' => $m($v('total/ICMSTot/vST')), 'vIPI' => $m($v('total/ICMSTot/vIPI')), 'vFrete' => $m($v('total/ICMSTot/vFrete')), 'vSeg' => $m($v('total/ICMSTot/vSeg')),
                'vProd' => $m($v('total/ICMSTot/vProd')), 'vDesc' => $m($v('total/ICMSTot/vDesc')), 'vOutro' => $m($v('total/ICMSTot/vOutro')), 'vNF' => $m($v('total/ICMSTot/vNF')), 'vBCST' => $m($v('total/ICMSTot/vBCST')), 'vTotTrib' => $m($v('total/ICMSTot/vTotTrib'))],
            'transporte' => ['doc' => $doc_($v('transp/transporta/CNPJ') ?: $v('transp/transporta/CPF')), 'ender' => $v('transp/transporta/xEnder'), 'mun' => $v('transp/transporta/xMun'), 'uf' => $v('transp/transporta/UF'), 'ie' => $v('transp/transporta/IE'), 'ufveic' => $v('transp/veicTransp/UF'), 'qvol' => $v('transp/vol/qVol'), 'esp' => $v('transp/vol/esp'), 'marca' => $v('transp/vol/marca'), 'nvol' => $v('transp/vol/nVol'), 'pb' => $v('transp/vol/pesoB'), 'pl' => $v('transp/vol/pesoL'), 'nome' => $v('transp/transporta/xNome'), 'frete' => $fretes[$mf] ?? $mf, 'placa' => $v('transp/veicTransp/placa'), 'volumes' => trim($v('transp/vol/qVol') . ' ' . $v('transp/vol/esp')), 'peso' => trim($v('transp/vol/pesoB') . ' / ' . $v('transp/vol/pesoL'), ' /')],
            'itens' => $itens, 'duplicatas' => $dups, 'adicionais' => trim($v('infAdic/infCpl')),
        ];
    }

    /** Código de barras da chave de acesso (Code 128, subconjunto C) como SVG, no mesmo padrão do DANFE. */
    private function codigoBarras128c(string $chave): string
    {
        if (!preg_match('/^\d{44}$/', $chave)) { return ''; }
        $p = ['212222','222122','222221','121223','121322','131222','122213','122312','132212','221213','221312','231212','112232','122132','122231','113222','123122','123221','223211','221132','221231','213212','223112','312131','311222','321122','321221','312212','322112','322211','212123','212321','232121','111323','131123','131321','112313','132113','132311','211313','231113','231311','112133','112331','132131','113123','113321','133121','313121','211331','231131','213113','213311','213131','311123','311321','331121','312113','312311','332111','314111','221411','431111','111224','111422','121124','121421','141122','141221','112214','112412','122114','122411','142112','142211','241211','221114','413111','241112','134111','111242','121142','121241','114212','124112','124211','411212','421112','421211','212141','214121','412121','111143','111341','131141','114113','114311','411113','411311','113141','114131','311141','411131','211412','211214','211232','2331112'];
        $cod = [105]; $soma = 105;
        for ($i = 0; $i < 22; $i++) { $v = (int) substr($chave, $i * 2, 2); $cod[] = $v; $soma += $v * ($i + 1); }
        $cod[] = $soma % 103; $cod[] = 106;
        $x = 10; $rects = '';
        foreach ($cod as $c) {
            foreach (str_split($p[$c]) as $k => $w) { if ($k % 2 === 0) { $rects .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="100"/>'; } $x += (int) $w; }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . ($x + 10) . ' 100" preserveAspectRatio="none" width="100%" height="100%" fill="#000">' . $rects . '</svg>';
    }

    /** Move o XML lançado da pasta de downloads para \"importados\", só se o arquivo de mesmo nome tiver exatamente o mesmo conteúdo. */
    private function guardarXmlDownloads(string $caminhoTmp, ?string $nome): void
    {
        $pasta = rtrim((string) config('suprimentos.pasta_downloads'), '\\/');
        if ($pasta === '' || !$nome || !preg_match('/^[^\\\\\/:*?"<>|]+\.xml$/i', $nome) || !is_dir($pasta)) { return; }
        try {
            $orig = $pasta . DIRECTORY_SEPARATOR . $nome;
            if (!is_file($orig) || !$this->disco()->exists($caminhoTmp)) { return; }
            if (hash_file('sha256', $orig) !== hash('sha256', (string) $this->disco()->get($caminhoTmp))) { return; }
            $dir = $pasta . DIRECTORY_SEPARATOR . 'importados';
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) { return; }
            $dest = $dir . DIRECTORY_SEPARATOR . $nome;
            if (is_file($dest)) { $dest = $dir . DIRECTORY_SEPARATOR . pathinfo($nome, PATHINFO_FILENAME) . '-' . date('His') . '.xml'; }
            @rename($orig, $dest);
        } catch (\Throwable $e) { report($e); }
    }

    // ------------------------------------------------------------------ produtos: busca por semelhança e opções do cadastro rápido

    /** Palavras da descrição sem acento/caixa, sem artigos nem pontuação (mesma regra do cadastro de NF-e). */
    private function tokensDescricao(string $texto): array
    {
        $t = mb_strtolower($texto, 'UTF-8');
        $t = strtr($t, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n']);
        $t = preg_replace('/[^a-z0-9]+/', ' ', $t);
        $ignorar = ['de', 'da', 'do', 'das', 'dos', 'com', 'sem', 'para', 'por', 'em', 'no', 'na', 'e', 'a', 'o', 'as', 'os', 'un', 'und', 'pc', 'pct', 'cx', 'kg', 'lt', 'tipo'];
        $out = [];
        foreach (preg_split('/\s+/', trim($t)) as $p) {
            if ($p === '' || in_array($p, $ignorar, true) || (strlen($p) < 2 && !ctype_digit($p))) { continue; }
            $out[$p] = true;
        }
        return array_keys($out);
    }

    private function palavrasCasam(string $a, string $b): bool
    {
        if ($a === $b) { return true; }
        $min = min(strlen($a), strlen($b));
        return $min >= 4 && (strpos($a, $b) === 0 || strpos($b, $a) === 0);
    }

    /** Produtos mais parecidos (índice de Dice sobre as palavras, 0..1). */
    private function produtosParecidos(array $catalogo, string $desc, float $minimo, int $limite): array
    {
        $a = $this->tokensDescricao($desc);
        if (!$a) { return []; }
        $res = [];
        foreach ($catalogo as $p) {
            $b = $p['tokens'];
            if (!$b) { continue; }
            $casam = 0;
            foreach ($a as $ta) { foreach ($b as $tb) { if ($this->palavrasCasam($ta, $tb)) { $casam++; break; } } }
            if (!$casam) { continue; }
            $score = (2 * $casam) / (count($a) + count($b));
            if ($score >= $minimo) { $res[] = ['id' => $p['id'], 'descricao' => $p['descricao'], 'und' => $p['und'], 'pct' => (int) round($score * 100), '_s' => $score]; }
        }
        usort($res, function ($x, $y) { return $y['_s'] <=> $x['_s'] ?: strcmp($x['descricao'], $y['descricao']); });
        return array_map(function ($r) { unset($r['_s']); return $r; }, array_slice($res, 0, $limite));
    }

    private function catalogoProdutos(): array
    {
        $cat = [];
        foreach ($this->db()->table('prod')->select('Id', 'descricao', 'und')->get() as $p) {
            $d = trim((string) $p->descricao);
            $cat[] = ['id' => (int) $p->Id, 'descricao' => $d, 'und' => trim((string) $p->und), 'tokens' => $this->tokensDescricao($d)];
        }
        return $cat;
    }

    /** Lembra o produto escolhido para o código do item no fornecedor (mesma tabela da tela antiga: produto_fornecedor), para ligar sozinho nas próximas notas. */
    private function gravarVinculoProduto(int $fornecedorCli, string $codForn, int $prodId): void
    {
        $codForn = mb_substr(trim($codForn), 0, 50);
        if ($codForn === '' || !$fornecedorCli || !$prodId) { return; }
        try {
            $db = $this->db();
            if (!\Illuminate\Support\Facades\Schema::connection($db->getName())->hasTable('produto_fornecedor')) { return; }
            $db->table('produto_fornecedor')->where('fornecedor_id', $fornecedorCli)->where('codigo_fornecedor', $codForn)->delete();
            $db->table('produto_fornecedor')->insert(['fornecedor_id' => $fornecedorCli, 'produto_id' => $prodId, 'codigo_fornecedor' => $codForn]);
        } catch (\Throwable $e) { report($e); }
    }

    /**
     * Sugestão de conta e de conversor para um produto numa nota: conta do grupo (prod_grupo_conta) ou, sem grupo, da última nota com o produto;
     * conversor da unidade cadastrada (prod_conversao) ou, sem cadastro, o da última nota com o produto e a mesma unidade do XML.
     * @return array{conta_id: ?int, conta_origem: ?string, conversor: ?float}
     */
    private function sugestaoProduto(int $prodId, string $undXml, ?int $fornecedorCli, ?string $undProduto = null): array
    {
        $r = ['conta_id' => null, 'conta_origem' => null, 'conversor' => null];
        if (!$prodId) { return $r; }
        try {
            $db = $this->db(); $und = mb_strtoupper(trim($undXml));
            if ($c = ($this->contasDosProdutos([$prodId])[$prodId] ?? null)) { $r['conta_id'] = (int) $c; $r['conta_origem'] = 'pelo grupo do produto cadastrado'; }
            $hist = $db->table('nfc_itens as i')->join('nfc as n', 'n.Id', '=', 'i.id_nfc')->where('i.id_prod', $prodId)->where('n.id_conta', '>', 0);
            if ($fornecedorCli) { $hist->orderByRaw('(n.id_fornecedor = ?) desc', [$fornecedorCli]); }
            $h = $hist->orderByDesc('i.Id')->first(['n.id_conta', 'i.und_xml', 'i.conversor']);
            if (!$r['conta_id'] && $h && $h->id_conta) { $r['conta_id'] = (int) $h->id_conta; $r['conta_origem'] = 'pela última nota com este produto'; }
            if ($und !== '' && $und !== mb_strtoupper(trim((string) $undProduto))) {
                $pc = $db->table('prod_conversao')->where('id_prod', $prodId)->whereRaw('UPPER(TRIM(und)) = ?', [$und])->first();
                if ($pc && (float) $pc->fator > 0) { $r['conversor'] = round($pc->operador === '/' ? 1 / (float) $pc->fator : (float) $pc->fator, 6); }
                else {
                    $hc = $db->table('nfc_itens')->where('id_prod', $prodId)->whereRaw('UPPER(TRIM(und_xml)) = ?', [$und])->where('conversor', '>', 0)->orderByDesc('Id')->value('conversor');
                    if ($hc) { $r['conversor'] = round((float) $hc, 6); }
                }
            }
        } catch (\Throwable $e) { report($e); }
        return $r;
    }

    /** Sugestão para o produto escolhido na prévia (conta e conversor). */
    public function produtoSugestao(int $empId, int $prodId, string $undXml, ?int $fornecedorCli): array
    {
        $this->exigir('lancar_nota'); $this->empAcesso($empId);
        $p = $this->db()->table('prod')->where('Id', $prodId)->first(['und']);
        return $this->sugestaoProduto($prodId, $undXml, $fornecedorCli, $p ? (string) $p->und : null);
    }

    /** Vínculos já gravados do fornecedor com os códigos dos itens da nota: [n do item => produto + conta]. */
    private function vinculosDaNota(?int $fornecedorCli, array $itens): array
    {
        if (!$fornecedorCli) { return []; }
        try {
            $db = $this->db();
            if (!\Illuminate\Support\Facades\Schema::connection($db->getName())->hasTable('produto_fornecedor')) { return []; }
            $cods = []; foreach ($itens as $i) { $c = trim((string) ($i['cod'] ?? '')); if ($c !== '') { $cods[$c] = 1; } }
            if (!$cods) { return []; }
            $pf = $db->table('produto_fornecedor')->where('fornecedor_id', $fornecedorCli)->whereIn('codigo_fornecedor', array_keys($cods))->orderBy('id')->get()->keyBy(function ($r) { return trim((string) $r->codigo_fornecedor); });
            if ($pf->isEmpty()) { return []; }
            $prods = $db->table('prod')->whereIn('Id', $pf->pluck('produto_id')->all())->get(['Id', 'descricao', 'und'])->keyBy('Id');
            $out = [];
            foreach ($itens as $i) {
                $c = trim((string) ($i['cod'] ?? '')); $v = $pf[$c] ?? null; $p = $v ? ($prods[$v->produto_id] ?? null) : null;
                if ($p) { $out[(string) $i['n']] = ['id' => (int) $p->Id, 'descricao' => trim($p->descricao), 'und' => trim($p->und)] + $this->sugestaoProduto((int) $p->Id, (string) ($i['und'] ?? ''), $fornecedorCli, trim($p->und)); }
            }
            return $out;
        } catch (\Throwable $e) { report($e); return []; }
    }

    /** Conta do plano de contas de cada produto pelo cadastro: subgrupo primeiro, depois o grupo (prod_grupo_conta). Devolve [produto => conta]. */
    private function contasDosProdutos(array $produtoIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $produtoIds))));
        if (!$ids) { return []; }
        try {
            $db = $this->db();
            if (!\Illuminate\Support\Facades\Schema::connection($db->getName())->hasTable('prod_grupo_conta')) { return []; }
            $mapa = $db->table('prod_grupo_conta')->get()->mapWithKeys(function ($r) { return [$r->gru_cod . '|' . $r->sub_cod => (int) $r->id_conta]; })->all();
            $out = [];
            foreach ($db->table('prod')->whereIn('Id', $ids)->get(['Id', 'gru_cod', 'sub_cod']) as $p) {
                $c = $mapa[$p->gru_cod . '|' . $p->sub_cod] ?? $mapa[$p->gru_cod . '|0'] ?? null;
                if ($c) { $out[(int) $p->Id] = $c; }
            }
            return $out;
        } catch (\Throwable $e) { report($e); return []; }
    }

    private function comConta(array $lista): array
    {
        $m = $this->contasDosProdutos(array_column($lista, 'id'));
        return array_map(function ($r) use ($m) { $r['conta_id'] = $m[(int) $r['id']] ?? null; return $r; }, $lista);
    }

    /** Sugestões do cadastro de produtos para cada item da nota que ficou fora do pedido: $itens[n] = descrição do XML. */
    public function produtosSimilares(int $empId, array $itens): array
    {
        $this->exigir('lancar_nota'); $this->empAcesso($empId);
        $cat = $this->catalogoProdutos(); $out = [];
        foreach (array_slice($itens, 0, 200, true) as $k => $desc) { $out[(string) $k] = $this->comConta($this->produtosParecidos($cat, (string) $desc, 0.4, 4)); }
        return $out;
    }

    /** Busca livre no cadastro (trecho do nome ou código); sem resultado, cai na busca por palavras parecidas. */
    public function produtosBuscar(int $empId, string $termo): array
    {
        $this->exigir('lancar_nota'); $this->empAcesso($empId);
        $termo = trim($termo);
        if (mb_strlen($termo) < 2 && !ctype_digit($termo)) { return []; }
        $q = $this->db()->table('prod')->select('Id', 'descricao', 'und');
        $q->where(function ($w) use ($termo) {
            $w->where('descricao', 'like', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $termo) . '%');
            if (ctype_digit($termo)) { $w->orWhere('Id', (int) $termo); }
        });
        $lista = $q->orderBy('descricao')->limit(20)->get()->map(function ($p) { return ['id' => (int) $p->Id, 'descricao' => trim($p->descricao), 'und' => trim($p->und), 'pct' => null]; })->all();
        if (!$lista && !ctype_digit($termo)) { $lista = $this->produtosParecidos($this->catalogoProdutos(), $termo, 0.3, 15); }
        return $this->comConta($lista);
    }

    /** Grupos e unidades para o cadastro rápido de produto. */
    public function produtosOpcoes(int $empId): array
    {
        $this->exigir('lancar_item_fora_pedido'); $this->empAcesso($empId); $db = $this->db();
        return [
            'grupos' => $db->table('prod_grupo')->orderBy('gru_des')->get(['gru_cod as cod', 'gru_des as nome'])->all(),
            'unidades' => $db->table('und_medida')->orderBy('descricao')->get(['und', 'descricao'])->all(),
        ];
    }

    /** Liga um recebimento já registrado (sem nota) à nota que acabou de chegar; as quantidades por item precisam bater. */
    private function adotarRecebimento(int $empId, int $rid, $pedido, array $linhas, int $notaId): void
    {
        $db = $this->db();
        $r = $db->table('sup_recebimentos')->where('id', $rid)->where('emp_id', $empId)->lockForUpdate()->first();
        if (!$r || $r->situacao !== 'REGISTRADO' || $r->nota_id || $r->origem !== 'MODULO' || (int) $r->pedido_id !== (int) $pedido->id) { throw new TerrenoException('O recebimento informado para o pedido ' . $pedido->numero . ' não pode ser ligado a esta nota.'); }
        $ja = $db->table('sup_recebimento_itens')->where('recebimento_id', $rid)->pluck('quantidade', 'pedido_item_id')->map(function ($v) { return (float) $v; })->all();
        $nota = []; foreach ($linhas as $l) { $nota[$l['pedido_item_id']] = ($nota[$l['pedido_item_id']] ?? 0) + (float) $l['quantidade']; }
        ksort($ja); ksort($nota);
        if (count($ja) !== count($nota)) { throw new TerrenoException('O recebimento ' . $r->numero . ' tem itens diferentes dos da nota para o pedido ' . $pedido->numero . '.'); }
        foreach ($nota as $pi => $q) { if (!isset($ja[$pi]) || abs($ja[$pi] - $q) > self::EPS) { throw new TerrenoException('O recebimento ' . $r->numero . ' tem quantidade diferente da nota para um dos itens do pedido ' . $pedido->numero . '.'); } }
        $db->table('sup_recebimentos')->where('id', $rid)->update(['nota_id' => $notaId, 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
        foreach ($linhas as $l) {
            $ri = $db->table('sup_recebimento_itens')->where('recebimento_id', $rid)->where('pedido_item_id', $l['pedido_item_id'])->first();
            $unitPed = (float) $ri->valor_unit_pedido; $un = (float) $l['valor_unit_nota'];
            $db->table('sup_recebimento_itens')->where('id', $ri->id)->update(['valor_unit_nota' => $un, 'divergencia_preco' => abs($un - $unitPed) > (float) config('suprimentos.tolerancia_preco_unit') ? 1 : 0]);
        }
    }

    // ------------------------------------------------------------------ cancelamento

    public function cancelar(int $empId, int $nid, string $motivo): void
    {
        $this->exigir('cancelar_nota');
        $this->tx(function ($desfazer) use ($empId, $nid, $motivo) {
            $eCancel = $this->empAcesso($empId); $db = $this->db(); $ponte = FluxoPonte::de($db);
            if (mb_strlen(trim($motivo)) < 10) { throw new TerrenoException('O cancelamento exige motivo (mínimo de 10 caracteres).'); }
            $n = $this->nota($empId, $nid, true);
            if ($n->origem === 'CONTRATO') { throw new TerrenoException('Esta nota foi gerada pela medição do contrato e é somente consulta: não pode ser alterada nem cancelada aqui.'); }
            if ($n->situacao !== 'LANCADA') { throw new TerrenoException('A nota já está cancelada.'); }
            $parc = $db->table('sup_nota_parcelas')->where('nota_id', $nid)->lockForUpdate()->get();
            $pagas = $ponte->baixados($parc->pluck('fluxo_n')->filter()->all(), ['N']);
            foreach ($parc as $p) { if ($p->situacao === 'PAGA' || ($p->fluxo_n && isset($pagas[$p->fluxo_n]))) { throw new TerrenoException('A parcela ' . $p->ordem . ' já foi paga no financeiro: a nota não pode ser cancelada.'); } }
            foreach ($parc as $p) {
                if ($p->fluxo_n) { $ponte->excluir('SUP_NOTA', $p->chave, (int) $p->fluxo_n, $desfazer, $empId); }
                $db->table('sup_nota_parcelas')->where('id', $p->id)->update(['situacao' => 'CANCELADA']);
                app(FinPagarService::class)->cancelarEmTransacao($eCancel, 'SUP_NOTA', (string) $p->chave, trim($motivo), 'SupNotaService::cancelar');
            }
            $rec = app(SupRecebimentoService::class);
            $pedidos = [];
            foreach ($db->table('sup_recebimentos')->where('nota_id', $nid)->where('situacao', 'REGISTRADO')->lockForUpdate()->get() as $r) {
                $db->table('sup_recebimentos')->where('id', $r->id)->update(['situacao' => 'CANCELADO', 'motivo_cancelamento' => 'Nota fiscal ' . $n->numero . ' cancelada.', 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
                $pedidos[(int) $r->pedido_id] = 1;
            }
            foreach (array_keys($pedidos) as $pid) { $rec->recalcularPedido($pid); }
            SupLegadoEspelho::de($db)->removerNota((int) $n->nfc_id);
            $db->table('sup_notas')->where('id', $nid)->update(['situacao' => 'CANCELADA', 'motivo_cancelamento' => trim($motivo), 'cancelada_em' => now(), 'versao' => (int) $n->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'NOTA FISCAL CANCELADA', ['situacao' => 'LANCADA', 'total' => (float) $n->valor_total], ['situacao' => 'CANCELADA', 'titulos_excluidos' => $parc->count()], trim($motivo), null, null, 'NOTA', $nid);
        });
    }

    // ------------------------------------------------------------------ financeiro e consulta

    /** Traz do financeiro o pagamento das parcelas (fluxo.DataPagto), sem alterar o fluxo. */
    public function sincronizar(int $empId): array
    {
        $this->exigir('sincronizar_financeiro');
        return $this->tx(function () use ($empId) {
            $this->empAcesso($empId); $db = $this->db();
            $ps = $db->table('sup_nota_parcelas as p')->join('sup_notas as n', 'n.id', '=', 'p.nota_id')->where('n.emp_id', $empId)->where('n.situacao', 'LANCADA')->where('p.situacao', 'ABERTA')->whereNotNull('p.fluxo_n')->lockForUpdate()->get(['p.id', 'p.valor', 'p.fluxo_n']);
            $fl = FluxoPonte::de($db)->baixados($ps->pluck('fluxo_n')->all(), ['N', 'ValorPagto', 'DataPagto']); $n = 0; $tot = 0.0;
            foreach ($ps as $p) {
                $f = $fl[$p->fluxo_n] ?? null; if (!$f) { continue; }
                $v = abs((float) $f->ValorPagto) > 0 ? abs((float) $f->ValorPagto) : (float) $p->valor;
                $db->table('sup_nota_parcelas')->where('id', $p->id)->update(['situacao' => 'PAGA', 'pago_em' => $f->DataPagto, 'valor_pago' => round($v, 2)]);
                $n++; $tot += $v;
            }
            if ($n) { $this->registrar($empId, 'NOTAS: PAGAMENTOS SINCRONIZADOS', null, ['parcelas' => $n, 'valor' => round($tot, 2)], null, null, null, 'FINANCEIRO', null, 'FLUXO:financeiro'); }
            return ['baixados' => $n, 'valor' => round($tot, 2)];
        });
    }

    public function ehManual(int $empId, int $nid): bool
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        return $this->nota($empId, $nid)->origem === 'MANUAL';
    }

    /** Dados de uma nota lançada manualmente (sem XML) para o DANFE de conferência marcado como manual. */
    public function danfeManualDados(int $empId, int $nid): array
    {
        $this->exigir('visualizar'); $e = $this->empAcesso($empId);
        $n = $this->nota($empId, $nid);
        if ($n->origem !== 'MANUAL') { throw new TerrenoException('Esta nota foi lançada por XML.', 422); }
        $db = $this->db();
        $itens = $db->table('sup_nota_itens')->where('nota_id', $nid)->orderBy('id')->get();
        $parc = $db->table('sup_nota_parcelas')->where('nota_id', $nid)->orderBy('ordem')->get();
        $forn = $n->fornecedor_cli ? $db->table('cli')->where('Cod', $n->fornecedor_cli)->first() : null;
        return ['nota' => $n, 'itens' => $itens, 'parcelas' => $parc, 'forn' => $forn, 'emp' => $e];
    }

    /** Arquivo XML guardado da nota (download). */
    public function xml(int $empId, int $nid): array
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $n = $this->nota($empId, $nid);
        if (!$n->xml_caminho || !$this->disco()->exists($n->xml_caminho)) { throw new TerrenoException('A nota não tem XML guardado.', 404); }
        $c = $this->disco()->get($n->xml_caminho);
        if (hash('sha256', $c) !== $n->xml_hash) { throw new TerrenoException('O XML guardado não confere com o SHA-256 registrado.', 409); }
        return ['conteudo' => $c, 'nome' => 'nfe_' . $n->chave_acesso . '.xml'];
    }

    public function listar(int $empId): array
    {
        $db = $this->db();
        $ns = $db->table('sup_notas')->where('emp_id', $empId)->orderByDesc('id')->limit(300)->get();
        $its = $db->table('sup_nota_itens')->whereIn('nota_id', $ns->pluck('id')->all() ?: [0])->orderBy('id')->get()->groupBy('nota_id');
        $ps = $db->table('sup_nota_parcelas')->whereIn('nota_id', $ns->pluck('id')->all() ?: [0])->orderBy('ordem')->get()->groupBy('nota_id');
        $aut = SupAutorizacao::statusDasNotas($db, $ns->pluck('id')->all());
        $cn = $db->table('sup_contratos')->whereIn('id', $ns->pluck('contrato_id')->filter()->all() ?: [0])->pluck('numero', 'id');
        foreach ($ns as $n) { $n->contrato_numero = $n->contrato_id ? ($cn[$n->contrato_id] ?? null) : null; $n->fluxo_n = $n->contrato_id ? $db->table('sup_contrato_parcelas')->where('contrato_id', $n->contrato_id)->where('ordem', $n->parcela_ordem)->value('fluxo_n') : null; $n->itens = ($its[$n->id] ?? collect())->values()->all(); $n->parcelas = ($ps[$n->id] ?? collect())->values()->all(); $n->autorizacao = $aut[$n->id] ?? null; }
        return $ns->all();
    }
}
