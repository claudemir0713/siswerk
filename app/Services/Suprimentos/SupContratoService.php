<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Contratos de empreitada, serviço e fornecimento. Os itens vêm do plano de compras (controle orçamentário compartilhado com os
 * pedidos: o comprometido de cada item soma pedidos e contratos). Fluxo: RASCUNHO -> AGUARDA_APROVACAO (alçadas: valor do contrato,
 * preço acima do orçado e estouro do orçado; quem prepara não aprova) -> APROVADO -> minuta versionada e imutável -> AGUARDANDO_ASSINATURA
 * (conteúdo congelado por hash) -> assinaturas manuais (arquivo com SHA-256, não substituível) -> ATIVO. Depois de ativo, só ADITIVOS
 * (valor e/ou prazo) alteram o contrato: aprovados por alçada, com termo imutável e assinado antes de aplicar. O cronograma físico-
 * financeiro, a retenção e a garantia ficam registrados aqui; os títulos no financeiro são da etapa seguinte.
 */
class SupContratoService extends SupBase
{
    private function c(int $empId, int $id, bool $lock = false)
    {
        $q = $this->db()->table('sup_contratos')->where('id', $id)->where('emp_id', $empId);
        $x = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$x) { throw new TerrenoException('Contrato não encontrado.', 404); }
        return $x;
    }

    private function nome(string $s): string { return mb_strtolower(config('suprimentos.situacoes_contrato')[$s] ?? $s); }
    private function cents($v): int { return (int) round(((float) $v) * 100); }
    private function reais($c): float { return round($c / 100, 2); }
    private function money($v): string { return 'R$ ' . number_format((float) $v, 2, ',', '.'); }

    private function numero(int $empId): string
    {
        $n = (int) $this->db()->table('sup_contratos')->where('emp_id', $empId)->count() + 1;
        do { $num = 'SUPCT-' . $empId . '-' . str_pad((string) $n++, 5, '0', STR_PAD_LEFT); } while ($this->db()->table('sup_contratos')->where('numero', $num)->exists());
        return $num;
    }

    // ------------------------------------------------------------------ preparo dos dados

    /** Valida e monta cabeçalho, itens e parcelas (em centavos). */
    private function preparar(int $empId, array $in, $base = null): array
    {
        $db = $this->db(); $cfg = config('suprimentos'); $erros = [];
        $tipo = (string) ($in['tipo'] ?? ($base->tipo ?? ''));
        if (!isset($cfg['tipos_contrato'][$tipo])) { $erros[] = 'Informe o tipo do contrato.'; }
        $cli = (int) ($in['fornecedor_cli'] ?? ($base->fornecedor_cli ?? 0));
        $f = $cli ? $db->table('cli')->where('Cod', $cli)->first(['Cod', 'Razao', 'Forn']) : null;
        if (!$f || (int) $f->Forn !== -1) { $erros[] = 'Selecione o fornecedor/prestador (cadastro de fornecedores).'; }
        else { app(SupFornecedorService::class)->exigirApto($empId, $cli, 'contrato', $in['justificativa_irregular'] ?? null); }
        $objeto = $this->txt($in['objeto'] ?? ($base->objeto ?? ''), 4000);
        if (!$objeto || mb_strlen($objeto) < 10) { $erros[] = 'Descreva o objeto do contrato (mínimo de 10 caracteres).'; }
        $ret = $this->num($in['retencao_pct'] ?? ($base->retencao_pct ?? 0)); $gar = $this->num($in['garantia_pct'] ?? ($base->garantia_pct ?? 0));
        if ($ret < 0 || $ret > $cfg['retencao_max_pct']) { $erros[] = 'Retenção entre 0 e ' . $cfg['retencao_max_pct'] . '%.'; }
        if ($gar < 0 || $gar > $cfg['garantia_max_pct']) { $erros[] = 'Garantia entre 0 e ' . $cfg['garantia_max_pct'] . '%.'; }
        $ini = (string) ($in['prazo_inicio'] ?? ($base->prazo_inicio ?? '')); $fim = (string) ($in['prazo_fim'] ?? ($base->prazo_fim ?? ''));
        if (!$this->dataValida($ini) || !$this->dataValida($fim) || $fim < $ini) { $erros[] = 'Informe o prazo de início e de término (datas válidas, término não anterior ao início).'; }
        $conta = (int) ($in['conta_id'] ?? ($base->conta_id ?? 0));
        if (!$conta || !$db->table('conta')->where('Cod', $conta)->exists()) { $erros[] = 'Informe uma conta válida do plano de contas.'; }
        // itens
        $itens = []; $vistos = []; $total = 0; $maxAcima = 0.0;
        foreach ((array) ($in['itens'] ?? []) as $n => $l) {
            if (empty($l['plano_item_id'])) { // item avulso (fora do plano): orçado zero, o valor inteiro vira estouro e passa pela alçada
                $d = $this->txt($l['descricao'] ?? '', 200); $un = mb_strtoupper($this->txt($l['unidade'] ?? '', 10));
                if (mb_strlen($d) < 3) { $erros[] = 'Item avulso ' . ($n + 1) . ': informe a descrição (mínimo de 3 caracteres).'; continue; }
                if ($un === '') { $un = 'UN'; }
                $ch = 'AVULSO-' . substr(md5(mb_strtolower($d . '|' . $un)), 0, 20);
                if (isset($vistos[$ch])) { $erros[] = $d . ': item repetido.'; continue; }
                $vistos[$ch] = 1; $q = round($this->num($l['quantidade'] ?? 0), 4); $u = round($this->num($l['vlr_unit'] ?? 0), 4);
                if ($q <= 0 || $u <= 0) { $erros[] = $d . ': informe quantidade e valor unitário.'; continue; }
                $vt = $this->cents($q * $u);
                $itens[] = ['plano_item_id' => null, 'chave' => $ch, 'descricao' => $d, 'unidade' => $un, 'quantidade' => $q, 'vlr_unit' => $u, 'valor_total' => $this->reais($vt), 'orcado_valor' => 0];
                $total += $vt; continue;
            }
            $pi = $db->table('sup_plano_itens as i')->join('sup_planos as p', 'p.id', '=', 'i.plano_id')->where('p.emp_id', $empId)->where('i.id', (int) ($l['plano_item_id'] ?? 0))->first(['i.*']);
            if (!$pi) { $erros[] = 'Item ' . ($n + 1) . ': não pertence ao plano de compras do empreendimento.'; continue; }
            if (isset($vistos[$pi->chave])) { $erros[] = $pi->descricao . ': item repetido.'; continue; }
            $vistos[$pi->chave] = 1;
            $q = round($this->num($l['quantidade'] ?? 0), 4); $u = round($this->num($l['vlr_unit'] ?? 0), 4);
            if ($q <= 0 || $u <= 0) { $erros[] = $pi->descricao . ': informe quantidade e valor unitário.'; continue; }
            $vt = $this->cents($q * $u); $unitOrc = (float) $pi->qtd_orcada > 0 ? (float) $pi->valor_estimado / (float) $pi->qtd_orcada : 0;
            if ($unitOrc > 0.0000001 && $u > $unitOrc) { $maxAcima = max($maxAcima, ($u - $unitOrc) / $unitOrc * 100); }
            $itens[] = ['plano_item_id' => (int) $pi->id, 'chave' => $pi->chave, 'descricao' => $pi->descricao, 'unidade' => $pi->unidade, 'quantidade' => $q, 'vlr_unit' => $u, 'valor_total' => $this->reais($vt), 'orcado_valor' => round($q * $unitOrc, 2)];
            $total += $vt;
        }
        if (!$itens) { $erros[] = 'Inclua ao menos um item (do plano ou avulso).'; }
        // cronograma
        $parc = []; $soma = 0.0; $ordem = 0;
        foreach ((array) ($in['parcelas'] ?? []) as $l) {
            $ordem++; $pct = $this->num($l['percentual'] ?? 0); $v = (string) ($l['vencimento'] ?? ''); $d = $this->txt($l['descricao'] ?? '', 150);
            if (!$d) { $erros[] = 'Parcela ' . $ordem . ': informe a descrição.'; }
            if ($pct <= 0 || $pct > 100) { $erros[] = 'Parcela ' . $ordem . ': percentual entre 0,0001 e 100.'; }
            if ($v !== '' && !$this->dataValida($v)) { $erros[] = 'Parcela ' . $ordem . ': vencimento inválido (ou deixe em branco: a data é informada ao liberar o pagamento).'; }
            $soma += $pct; $parc[] = ['ordem' => $ordem, 'descricao' => $d, 'percentual' => round($pct, 4), 'vencimento' => $v !== '' ? $v : null, 'condicao' => $this->txt($l['condicao'] ?? '', 150)];
        }
        $medicao = (string) ($in['pagamento'] ?? '') === 'MEDICAO';
        if ($medicao) { $parc = []; }
        elseif (!$parc) { $erros[] = 'Informe o cronograma físico-financeiro (ao menos uma parcela) ou escolha pagamento por medição.'; }
        elseif (abs($soma - 100) > 0.0001) { $erros[] = 'As parcelas devem somar 100% (soma atual: ' . number_format($soma, 4, ',', '.') . '%).'; }
        if ($erros) { throw new TerrenoException($erros); }
        $resto = $total;
        foreach ($parc as $k => $p) { $v = $k === count($parc) - 1 ? $resto : (int) round($total * $p['percentual'] / 100); $resto -= $v; $parc[$k]['valor'] = $this->reais($v); }
        foreach ($parc as $p) { if ($p['valor'] <= 0) { throw new TerrenoException('Parcela ' . $p['ordem'] . ': valor zerado (revise os percentuais).'); } }
        return ['cab' => ['pagamento' => $medicao ? 'MEDICAO' : 'CRONOGRAMA', 'tipo' => $tipo, 'fornecedor_cli' => $cli, 'fornecedor_nome' => mb_substr($f->Razao, 0, 150), 'objeto' => $objeto, 'retencao_pct' => round($ret, 4), 'garantia_pct' => round($gar, 4), 'garantias' => $this->txt($in['garantias'] ?? ($base->garantias ?? ''), 4000), 'prazo_inicio' => $ini, 'prazo_fim' => $fim, 'conta_id' => $conta, 'valor' => $this->reais($total), 'valor_orcado' => round(array_sum(array_column($itens, 'orcado_valor')), 2)], 'itens' => $itens, 'parcelas' => $parc, 'max_acima' => round($maxAcima, 4)];
    }

    private function gravarFilhos(int $cid, array $d): void
    {
        $db = $this->db();
        $db->table('sup_contrato_itens')->where('contrato_id', $cid)->delete(); $db->table('sup_contrato_parcelas')->where('contrato_id', $cid)->delete();
        foreach ($d['itens'] as $i) { $db->table('sup_contrato_itens')->insert($i + ['contrato_id' => $cid]); }
        foreach ($d['parcelas'] as $p) { $db->table('sup_contrato_parcelas')->insert($p + ['contrato_id' => $cid]); }
    }

    public function criar(int $empId, array $in): int
    {
        $this->exigir('contratar');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $d = $this->preparar($empId, $in);
            $cid = (int) $db->table('sup_contratos')->insertGetId($d['cab'] + ['numero' => $this->numero($empId), 'emp_id' => $empId, 'situacao' => 'RASCUNHO', 'valor_original' => $d['cab']['valor'], 'versao' => 1, 'criado_por_id' => auth()->id(), 'criado_por' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->gravarFilhos($cid, $d);
            $this->registrar($empId, 'CONTRATO CRIADO', null, ['tipo' => $d['cab']['tipo'], 'fornecedor' => $d['cab']['fornecedor_nome'], 'valor' => $d['cab']['valor'], 'itens' => count($d['itens']), 'parcelas' => count($d['parcelas'])], null, null, null, 'CONTRATO', $cid);
            return $cid;
        });
    }

    public function salvar(int $empId, int $cid, array $in): void
    {
        $this->exigir('contratar');
        $this->tx(function () use ($empId, $cid, $in) {
            $this->empAcesso($empId); $db = $this->db(); $c = $this->c($empId, $cid, true);
            if ($c->situacao !== 'RASCUNHO') { throw new TerrenoException('O contrato está ' . $this->nome($c->situacao) . ': só o rascunho pode ser alterado (depois de ativo, use aditivo).'); }
            if (isset($in['versao']) && (int) $in['versao'] !== (int) $c->versao) { throw new TerrenoException('O contrato foi alterado por outra pessoa. Atualize e tente novamente.', 409); }
            $d = $this->preparar($empId, $in, $c);
            $db->table('sup_contratos')->where('id', $cid)->update($d['cab'] + ['valor_original' => $d['cab']['valor'], 'versao' => (int) $c->versao + 1, 'updated_at' => now()]);
            $this->gravarFilhos($cid, $d);
            $this->registrar($empId, 'CONTRATO ALTERADO', ['valor' => (float) $c->valor], ['valor' => $d['cab']['valor'], 'itens' => count($d['itens']), 'parcelas' => count($d['parcelas'])], null, null, null, 'CONTRATO', $cid);
        });
    }

    // ------------------------------------------------------------------ minuta

    /** Texto da minuta: vem do modelo editável por tela (SupContratoModelo), com os dados do contrato. */
    private function textoMinuta($c, int $versao): string
    {
        return app(SupContratoModelo::class)->gerar($c, $versao);
    }

    /** Prévia do texto da minuta com os dados atuais, sem gravar versão nem hash. */
    public function previa(int $empId, int $cid): string
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $c = $this->c($empId, $cid);
        $ver = (int) $this->db()->table('sup_contrato_versoes')->where('contrato_id', $cid)->where('tipo', 'MINUTA')->max('versao') + 1;
        return $this->textoMinuta($c, $ver);
    }

    public function minuta(int $empId, int $cid, int $versao, string $tipo = 'MINUTA'): string
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $t = $this->db()->table('sup_contrato_versoes as v')->join('sup_contratos as c', 'c.id', '=', 'v.contrato_id')->where('v.contrato_id', $cid)->where('c.emp_id', $empId)->where('v.versao', $versao)->where('v.tipo', $tipo)->value('v.conteudo');
        if ($t === null) { throw new TerrenoException('Versão não encontrada.', 404); }
        return $t;
    }

    // ------------------------------------------------------------------ ações do contrato

    public function acao(int $empId, int $cid, string $acao, array $in = []): array
    {
        $perm = ['enviar_aprovacao' => 'contratar', 'minuta' => 'contratar', 'excluir_minuta' => 'contratar', 'salvar_minuta' => 'contratar', 'enviar_assinatura' => 'contratar', 'aprovar' => 'aprovar_contrato', 'reprovar' => 'aprovar_contrato', 'ativar' => 'ativar_contrato', 'encerrar' => 'ativar_contrato', 'cancelar' => 'ativar_contrato'];
        if (!isset($perm[$acao])) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm[$acao]);
        return $this->tx(function () use ($empId, $cid, $acao, $in) {
            $e = $this->empAcesso($empId); $db = $this->db(); $cfg = config('suprimentos'); $uid = (int) auth()->id(); $adm = in_array($uid, $cfg['administradores'], true);
            $c = $this->c($empId, $cid, true); $ped = app(SupPedidoService::class);
            $up = ['versao' => (int) $c->versao + 1, 'updated_at' => now()]; $hist = ''; $just = null; $msg = '';
            $exige = function (array $de) use ($c) { if (!in_array($c->situacao, $de, true)) { throw new TerrenoException('O contrato está ' . $this->nome($c->situacao) . ': esta etapa não está disponível agora.'); } };
            $itens = function () use ($db, $cid) { return $db->table('sup_contrato_itens')->where('contrato_id', $cid)->get()->map(function ($x) { return (array) $x; })->all(); };
            switch ($acao) {
                case 'enviar_aprovacao':
                    $exige(['RASCUNHO']); $this->exigirOperavel($e);
                    app(SupFornecedorService::class)->exigirApto($empId, (int) $c->fornecedor_cli, 'envio do contrato à aprovação', $in['justificativa_irregular'] ?? null);
                    $est = $ped->estouro($empId, $itens(), null, $cid);
                    $acima = (float) $db->table('sup_contrato_itens as i')->join('sup_plano_itens as p', 'p.id', '=', 'i.plano_item_id')->where('i.contrato_id', $cid)->get(['i.vlr_unit', 'p.qtd_orcada', 'p.valor_estimado'])->map(function ($x) { $u = (float) $x->qtd_orcada > 0 ? (float) $x->valor_estimado / (float) $x->qtd_orcada : 0; return $u > 0.0000001 && (float) $x->vlr_unit > $u ? ((float) $x->vlr_unit - $u) / $u * 100 : 0; })->max();
                    $al = [['tipo' => 'VALOR_CONTRATO', 'valor' => (float) $c->valor]]; if ($acima > 0.00005) { $al[] = ['tipo' => 'ACIMA_ORCADO', 'valor' => round($acima, 4)]; } if ($est['valor'] > 0.004) { $al[] = ['tipo' => 'ESTOURO_ORCAMENTO', 'valor' => $est['valor']]; }
                    $up += ['situacao' => 'AGUARDA_APROVACAO', 'estouro_valor' => $est['valor'], 'alcadas' => json_encode($al, JSON_UNESCAPED_UNICODE)]; $hist = 'CONTRATO: ENVIADO À APROVAÇÃO';
                    $msg = ' Alçadas exigidas: ' . implode('; ', array_map(function ($a) use ($cfg) { return $cfg['tipos_alcada'][$a['tipo']] . ' ' . ($a['tipo'] === 'ACIMA_ORCADO' ? number_format($a['valor'], 2, ',', '.') . '%' : $this->money($a['valor'])); }, $al)) . '.'; break;
                case 'aprovar':
                    $exige(['AGUARDA_APROVACAO']);
                    $just = trim((string) ($in['parecer'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('Registre o parecer da aprovação (mínimo de 10 caracteres).'); }
                    if ($cfg['segregacao_aprovacao'] && (int) $c->criado_por_id === $uid && !$adm) { throw new TerrenoException('Quem preparou o contrato não pode aprová-lo (segregação de funções).'); }
                    $est = $ped->estouro($empId, $itens(), null, $cid); $al = json_decode((string) $c->alcadas, true) ?: [];
                    foreach ($al as $k => $a) { if ($a['tipo'] === 'ESTOURO_ORCAMENTO') { $al[$k]['valor'] = $est['valor']; } }
                    if ($est['valor'] > 0.004 && !array_filter($al, function ($a) { return $a['tipo'] === 'ESTOURO_ORCAMENTO'; })) { $al[] = ['tipo' => 'ESTOURO_ORCAMENTO', 'valor' => $est['valor']]; }
                    $as = app(SupAlcadaService::class);
                    foreach ($al as $a) { if (!$as->podeAprovar($empId, $a['tipo'], (float) $a['valor'], $uid)) { throw new TerrenoException('Você não tem alçada "' . $cfg['tipos_alcada'][$a['tipo']] . '" para ' . ($a['tipo'] === 'ACIMA_ORCADO' ? number_format($a['valor'], 2, ',', '.') . '%' : $this->money($a['valor'])) . '.'); } }
                    $up += ['situacao' => 'APROVADO', 'estouro_valor' => $est['valor'], 'estouro_aprovado' => $est['valor'], 'parecer' => $just, 'decidido_por_id' => $uid, 'decidido_por' => $this->usuario(), 'decidido_em' => now()]; $hist = 'CONTRATO: APROVADO'; break;
                case 'reprovar':
                    $exige(['AGUARDA_APROVACAO']);
                    $just = trim((string) ($in['parecer'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('A reprovação exige parecer (mínimo de 10 caracteres).'); }
                    $up += ['situacao' => 'RASCUNHO', 'parecer' => $just, 'decidido_por_id' => $uid, 'decidido_por' => $this->usuario(), 'decidido_em' => now()]; $hist = 'CONTRATO: REPROVADO (VOLTA A RASCUNHO)'; break;
                case 'minuta':
                    $exige(['APROVADO']);
                    $ver = (int) $db->table('sup_contrato_versoes')->where('contrato_id', $cid)->where('tipo', 'MINUTA')->max('versao') + 1; $editado = isset($in['conteudo']) && trim((string) $in['conteudo']) !== '';
                    if ($editado) { $txt = str_replace("\r\n", "\n", trim((string) $in['conteudo'])); if (mb_strlen($txt) < 100 || mb_strlen($txt) > 200000) { throw new TerrenoException('O texto da minuta precisa ter entre 100 e 200.000 caracteres.'); } } else { $txt = $this->textoMinuta($c, $ver); }
                    $h = hash('sha256', $txt);
                    $db->table('sup_contrato_versoes')->insert(['contrato_id' => $cid, 'versao' => $ver, 'tipo' => 'MINUTA', 'conteudo' => $txt, 'hash_sha256' => $h, 'usuario_id' => $uid, 'usuario' => $this->usuario()]);
                    $up += ['minuta_versao' => $ver, 'hash_conteudo' => $h]; $hist = $editado ? 'CONTRATO: MINUTA GERADA (TEXTO EDITADO)' : 'CONTRATO: MINUTA GERADA'; $msg = ' Minuta V' . $ver . ($editado ? ' (texto editado; o modelo não mudou).' : '.'); break;
                case 'salvar_minuta':   // edita o texto da minuta vigente NA MESMA versão (só antes de enviar para assinatura)
                    $exige(['APROVADO']);
                    $ver = (int) $c->minuta_versao; if (!$ver) { throw new TerrenoException('Ainda não há minuta gerada para atualizar. Gere a minuta primeiro.'); }
                    $txt = str_replace("\r\n", "\n", trim((string) ($in['conteudo'] ?? '')));
                    if (mb_strlen($txt) < 100 || mb_strlen($txt) > 200000) { throw new TerrenoException('O texto da minuta precisa ter entre 100 e 200.000 caracteres.'); }
                    $antes = $db->table('sup_contrato_versoes')->where('contrato_id', $cid)->where('tipo', 'MINUTA')->where('versao', $ver)->first();
                    if (!$antes) { throw new TerrenoException('Minuta não encontrada.', 404); }
                    $h = hash('sha256', $txt); if ($h === $antes->hash_sha256) { throw new TerrenoException('Nenhuma alteração no texto.'); }
                    $db->table('sup_contrato_versoes')->where('id', $antes->id)->update(['conteudo' => $txt, 'hash_sha256' => $h, 'usuario_id' => $uid, 'usuario' => $this->usuario()]);
                    $this->registrar($empId, 'CONTRATO: MINUTA EDITADA NA MESMA VERSÃO', ['versao' => $ver, 'hash' => $antes->hash_sha256], ['versao' => $ver, 'hash' => $h], null, null, null, 'CONTRATO', $cid);
                    $up += ['hash_conteudo' => $h]; $hist = 'CONTRATO: MINUTA V' . $ver . ' ATUALIZADA'; $msg = ' Minuta V' . $ver . ' atualizada (continua a mesma versão; o modelo não mudou).'; break;
                case 'excluir_minuta':
                    $exige(['APROVADO']);
                    $ver = (int) ($in['versao'] ?? 0);
                    $v = $db->table('sup_contrato_versoes')->where('contrato_id', $cid)->where('tipo', 'MINUTA')->where('versao', $ver)->first();
                    if (!$v) { throw new TerrenoException('Minuta não encontrada.', 404); }
                    $db->table('sup_contrato_versoes')->where('id', $v->id)->delete();
                    if ((int) $c->minuta_versao === $ver) {
                        $ult = $db->table('sup_contrato_versoes')->where('contrato_id', $cid)->where('tipo', 'MINUTA')->orderByDesc('versao')->first();
                        $up += ['minuta_versao' => $ult ? (int) $ult->versao : null, 'hash_conteudo' => $ult ? $ult->hash_sha256 : null];
                    }
                    $hist = 'CONTRATO: MINUTA V' . $ver . ' EXCLUÍDA'; $msg = ' Minuta V' . $ver . ' excluída.'; break;
                case 'enviar_assinatura':
                    $exige(['APROVADO']);
                    if (!$c->minuta_versao) { throw new TerrenoException('Gere a minuta antes de enviar para assinatura.'); }
                    $v = $db->table('sup_contrato_versoes')->where('contrato_id', $cid)->where('tipo', 'MINUTA')->where('versao', $c->minuta_versao)->first();
                    if (!$v || hash('sha256', $v->conteudo) !== $v->hash_sha256) { throw new TerrenoException('A minuta vigente não confere com o hash registrado.'); }
                    $db->table('sup_contrato_assinaturas')->where('contrato_id', $cid)->whereNull('aditivo_id')->delete();
                    foreach ([['CONTRATANTE', 'Contratante (empresa)'], ['CONTRATADA', $c->fornecedor_nome]] as $p) { $db->table('sup_contrato_assinaturas')->insert(['contrato_id' => $cid, 'papel' => $p[0], 'nome' => $p[1], 'situacao' => 'PENDENTE', 'created_at' => now(), 'updated_at' => now()]); }
                    $up += ['situacao' => 'AGUARDANDO_ASSINATURA', 'hash_conteudo' => $v->hash_sha256, 'enviado_assinatura_em' => now()]; $hist = 'CONTRATO: ENVIADO PARA ASSINATURA'; $msg = ' Conteúdo congelado (hash ' . substr($v->hash_sha256, 0, 12) . '…).'; break;
                case 'ativar':
                    $exige(['AGUARDANDO_ASSINATURA']); $this->exigirOperavel($e);
                    app(SupFornecedorService::class)->exigirApto($empId, (int) $c->fornecedor_cli, 'ativação do contrato', $in['justificativa_irregular'] ?? null);
                    $pend = $db->table('sup_contrato_assinaturas')->where('contrato_id', $cid)->whereNull('aditivo_id')->where('situacao', '<>', 'ASSINADO')->count();
                    if ($pend) { throw new TerrenoException('Faltam ' . $pend . ' assinatura(s) registrada(s).'); }
                    $semDoc = $db->table('sup_contrato_assinaturas')->where('contrato_id', $cid)->whereNull('aditivo_id')->where(function ($q) { $q->whereNull('caminho')->orWhere('caminho', ''); })->count();
                    if ($semDoc) { throw new TerrenoException('O contrato só é ativado com o documento assinado anexado. Use Anexar documento na lista de assinaturas.'); }
                    $est = $ped->estouro($empId, $itens(), null, $cid);
                    if ($est['valor'] > (float) $c->estouro_aprovado + 0.005) { throw new TerrenoException('O comprometimento do orçado mudou desde a aprovação (estouro atual ' . $this->money($est['valor']) . ', aprovado ' . $this->money($c->estouro_aprovado) . '). Cancele e refaça o contrato para nova aprovação.'); }
                    $up += ['situacao' => 'ATIVO', 'ativado_em' => now(), 'ativado_por' => $this->usuario()]; $hist = 'CONTRATO: ATIVADO'; break;
                case 'encerrar':
                    $exige(['ATIVO']);
                    $just = trim((string) ($in['motivo'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('O encerramento exige motivo (mínimo de 10 caracteres).'); }
                    $up += ['situacao' => 'ENCERRADO', 'motivo' => $just]; $hist = 'CONTRATO: ENCERRADO'; break;
                case 'cancelar':
                    $exige(['RASCUNHO', 'AGUARDA_APROVACAO', 'APROVADO', 'AGUARDANDO_ASSINATURA']);
                    $just = trim((string) ($in['motivo'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('O cancelamento exige motivo (mínimo de 10 caracteres).'); }
                    $up += ['situacao' => 'CANCELADO', 'motivo' => $just]; $hist = 'CONTRATO: CANCELADO'; break;
            }
            $db->table('sup_contratos')->where('id', $cid)->update($up);
            $this->registrar($empId, $hist, ['situacao' => $c->situacao], array_diff_key($up, ['versao' => 1, 'updated_at' => 1]), $just, null, null, 'CONTRATO', $cid);
            return ['message' => 'Contrato atualizado: ' . $this->nome($up['situacao'] ?? $c->situacao) . '.' . $msg];
        });
    }

    // ------------------------------------------------------------------ assinaturas

    public function registrarAssinatura(int $empId, int $assId, ?UploadedFile $arq, string $data): void
    {
        $this->exigir('contratar');
        $cfg = config('suprimentos.anexo_contrato');
        $ext = $arq ? strtolower($arq->getClientOriginalExtension()) : '';
        if (!$arq) { throw new TerrenoException('Anexe o documento assinado (PDF, JPG ou PNG): sem o arquivo a assinatura não é registrada.'); }
        if ($arq && (!$arq->isValid() || !in_array($ext, $cfg['extensoes'], true))) { throw new TerrenoException('Arquivo inválido. Aceitos: ' . implode(', ', $cfg['extensoes']) . '.'); }
        if ($arq && $arq->getSize() > $cfg['max_kb'] * 1024) { throw new TerrenoException('O arquivo excede ' . ($cfg['max_kb'] / 1024) . ' MB.'); }
        if (!$this->dataValida($data) || $data > date('Y-m-d')) { throw new TerrenoException('Informe a data da assinatura (válida e não futura).'); }
        $this->tx(function ($desfazer) use ($empId, $assId, $arq, $data, $ext) {
            $this->empAcesso($empId); $db = $this->db();
            $a = $db->table('sup_contrato_assinaturas')->where('id', $assId)->lockForUpdate()->first();
            $c = $a ? $this->c($empId, (int) $a->contrato_id, true) : null;
            if (!$a || !$c) { throw new TerrenoException('Assinatura não encontrada.', 404); }
            if ($a->situacao === 'ASSINADO') { throw new TerrenoException('Esta assinatura já foi registrada e não pode ser substituída.'); }
            if ($a->aditivo_id) { $ad = $db->table('sup_aditivos')->where('id', $a->aditivo_id)->first(); if (!$ad || $ad->situacao !== 'APROVADO' || !$ad->termo_versao) { throw new TerrenoException('A assinatura do aditivo só é registrada com o termo gerado e o aditivo aprovado.'); } }
            elseif ($c->situacao !== 'AGUARDANDO_ASSINATURA') { throw new TerrenoException('O contrato está ' . $this->nome($c->situacao) . ': não aceita assinaturas agora.'); }
            $hash = null; $caminho = null;   // o documento assinado é opcional: sem arquivo, só a data fica registrada
            if ($arq) {
                $hash = hash_file('sha256', $arq->getRealPath());
                $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/' . $empId . '/contratos/' . $c->id, bin2hex(random_bytes(10)) . '.' . $ext, 'local');
                $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            }
            // um único documento assinado vale para todas as partes pendentes do mesmo contrato (ou do mesmo aditivo): sobe uma vez só
            $q = $db->table('sup_contrato_assinaturas')->where('contrato_id', $a->contrato_id)->where('situacao', '<>', 'ASSINADO');
            if ($a->aditivo_id) { $q->where('aditivo_id', $a->aditivo_id); } else { $q->whereNull('aditivo_id'); }
            $pendentes = $q->get(['id', 'papel'])->all();
            $db->table('sup_contrato_assinaturas')->whereIn('id', array_map(function ($x) { return $x->id; }, $pendentes))->update(['situacao' => 'ASSINADO', 'assinado_em' => $data, 'nome_arquivo' => $arq ? mb_substr($this->nomeArquivo($arq), 0, 200) : null, 'caminho' => $caminho, 'hash_sha256' => $hash, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()]);
            $this->registrar($empId, 'CONTRATO: DOCUMENTO ASSINADO REGISTRADO', null, ['partes' => array_map(function ($x) { return $x->papel; }, $pendentes), 'aditivo' => $a->aditivo_id, 'sha256' => $hash, 'sem_arquivo' => !$arq, 'data' => $data], null, null, null, 'CONTRATO', (int) $c->id);
        });
    }

    /** Anexa o documento assinado a uma assinatura já registrada sem arquivo (nunca substitui um arquivo existente). Vale para todas as partes do mesmo contrato/aditivo sem arquivo. */
    public function anexarDocumentoAssinado(int $empId, int $assId, ?UploadedFile $arq, ?string $motivo = null): void
    {
        $this->exigir('contratar');
        $cfg = config('suprimentos.anexo_contrato'); $ext = $arq ? strtolower($arq->getClientOriginalExtension()) : '';
        if (!$arq || !$arq->isValid() || !in_array($ext, $cfg['extensoes'], true)) { throw new TerrenoException('Escolha o arquivo do documento assinado. Aceitos: ' . implode(', ', $cfg['extensoes']) . '.'); }
        if ($arq->getSize() > $cfg['max_kb'] * 1024) { throw new TerrenoException('O arquivo excede ' . ($cfg['max_kb'] / 1024) . ' MB.'); }
        $this->tx(function ($desfazer) use ($empId, $assId, $arq, $ext, $motivo) {
            $this->empAcesso($empId); $db = $this->db();
            $a = $db->table('sup_contrato_assinaturas')->where('id', $assId)->lockForUpdate()->first();
            $c = $a ? $this->c($empId, (int) $a->contrato_id, true) : null;
            if (!$a || !$c) { throw new TerrenoException('Assinatura não encontrada.', 404); }
            if ($a->situacao !== 'ASSINADO') { throw new TerrenoException('Esta assinatura ainda não foi registrada: use Registrar documento assinado.'); }
            $troca = (bool) $a->caminho; $motivo = trim((string) $motivo);   // com arquivo já anexado só se substitui com motivo; o anterior fica guardado para auditoria
            if ($troca && mb_strlen($motivo) < 10) { throw new TerrenoException('Informe o motivo da substituição do documento (mínimo de 10 caracteres).'); }
            $hash = hash_file('sha256', $arq->getRealPath());
            $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/' . $empId . '/contratos/' . $c->id, bin2hex(random_bytes(10)) . '.' . $ext, 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $q = $db->table('sup_contrato_assinaturas')->where('contrato_id', $a->contrato_id)->where('situacao', 'ASSINADO');
            if ($troca) { $q->where('caminho', $a->caminho); } else { $q->whereNull('caminho'); }
            if ($a->aditivo_id) { $q->where('aditivo_id', $a->aditivo_id); } else { $q->whereNull('aditivo_id'); }
            $ids = $q->pluck('id')->all();
            $db->table('sup_contrato_assinaturas')->whereIn('id', $ids)->update(['nome_arquivo' => mb_substr($this->nomeArquivo($arq), 0, 200), 'caminho' => $caminho, 'hash_sha256' => $hash, 'updated_at' => now()]);
            $this->registrar($empId, $troca ? 'CONTRATO: DOCUMENTO ASSINADO SUBSTITUÍDO' : 'CONTRATO: DOCUMENTO ASSINADO ANEXADO DEPOIS', $troca ? ['arquivo' => $a->nome_arquivo, 'sha256' => $a->hash_sha256, 'caminho' => $a->caminho] : null, ['assinaturas' => $ids, 'aditivo' => $a->aditivo_id, 'arquivo' => $this->nomeArquivo($arq), 'sha256' => $hash], $troca ? $motivo : null, null, null, 'CONTRATO', (int) $c->id);
        });
    }

    public function documento(int $empId, int $assId)
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $d = $this->db()->table('sup_contrato_assinaturas as a')->join('sup_contratos as c', 'c.id', '=', 'a.contrato_id')->where('a.id', $assId)->where('c.emp_id', $empId)->first(['a.*']);
        if (!$d || !$d->caminho || !Storage::disk('local')->exists($d->caminho)) { throw new TerrenoException('Documento não encontrado.', 404); }
        return $d;
    }

    // ------------------------------------------------------------------ aditivos

    public function criarAditivo(int $empId, int $cid, array $in): int
    {
        $this->exigir('contratar');
        return $this->tx(function () use ($empId, $cid, $in) {
            $this->empAcesso($empId); $db = $this->db(); $c = $this->c($empId, $cid, true); $cfg = config('suprimentos'); $erros = [];
            if ($c->situacao !== 'ATIVO') { throw new TerrenoException('Só contrato ativo recebe aditivo (este está ' . $this->nome($c->situacao) . ').'); }
            $tipo = (string) ($in['tipo'] ?? ''); if (!isset($cfg['tipos_aditivo'][$tipo])) { $erros[] = 'Informe o tipo do aditivo.'; }
            $motivo = trim((string) ($in['motivo'] ?? '')); if (mb_strlen($motivo) < 10) { $erros[] = 'Informe o motivo do aditivo (mínimo de 10 caracteres).'; }
            $delta = 0.0; $item = null; $venc = null; $prazo = null;
            if (in_array($tipo, ['VALOR', 'VALOR_PRAZO'], true)) {
                $delta = round($this->num($in['delta_valor'] ?? 0), 2); if (abs($delta) < 0.005) { $erros[] = 'Informe o valor do acréscimo (ou redução, negativo).'; }
                $item = $db->table('sup_contrato_itens')->where('id', (int) ($in['contrato_item_id'] ?? 0))->where('contrato_id', $cid)->first(); if (!$item) { $erros[] = 'Selecione o item do contrato que recebe a alteração.'; }
                if ($delta > 0) { $venc = (string) ($in['vencimento_parcela'] ?? ''); if ($venc === '') { $venc = null; } elseif (!$this->dataValida($venc) || $venc < date('Y-m-d')) { $erros[] = 'O vencimento da parcela do acréscimo precisa ser uma data válida, a partir de hoje (ou deixe em branco: a data é definida na liberação do pagamento).'; } }
                if ($delta < 0 && abs($delta) > (float) $c->valor - 0.005) { $erros[] = 'A redução não pode zerar o contrato.'; }
                if ($item && $delta < 0 && abs($delta) > (float) $item->valor_total - 0.005) { $erros[] = 'A redução é maior que o valor do item.'; }
            }
            if (in_array($tipo, ['PRAZO', 'VALOR_PRAZO'], true)) { $prazo = (string) ($in['novo_prazo_fim'] ?? ''); if (!$this->dataValida($prazo) || $prazo <= $c->prazo_fim) { $erros[] = 'O novo prazo final deve ser posterior ao atual (' . date('d/m/Y', strtotime($c->prazo_fim)) . ').'; } }
            if ($erros) { throw new TerrenoException($erros); }
            $n = (int) $db->table('sup_aditivos')->where('contrato_id', $cid)->max('numero') + 1;
            $id = (int) $db->table('sup_aditivos')->insertGetId(['contrato_id' => $cid, 'numero' => $n, 'tipo' => $tipo, 'situacao' => 'RASCUNHO', 'contrato_item_id' => $item ? $item->id : null, 'delta_valor' => $delta, 'novo_prazo_fim' => $prazo ?: null, 'vencimento_parcela' => $venc ?: null, 'motivo' => $motivo, 'versao' => 1, 'criado_por_id' => auth()->id(), 'criado_por' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'ADITIVO CRIADO', null, ['contrato' => $c->numero, 'numero' => $n, 'tipo' => $tipo, 'delta' => $delta, 'novo_prazo' => $prazo], $motivo, null, null, 'ADITIVO', $id);
            return $id;
        });
    }

    public function acaoAditivo(int $empId, int $aid, string $acao, array $in = []): array
    {
        $perm = ['enviar_aprovacao' => 'contratar', 'gerar_termo' => 'contratar', 'cancelar' => 'contratar', 'aprovar' => 'aprovar_contrato', 'reprovar' => 'aprovar_contrato', 'aplicar' => 'ativar_contrato'];
        if (!isset($perm[$acao])) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm[$acao]);
        return $this->tx(function () use ($empId, $aid, $acao, $in) {
            $this->empAcesso($empId); $db = $this->db(); $cfg = config('suprimentos'); $uid = (int) auth()->id(); $adm = in_array($uid, $cfg['administradores'], true);
            $a = $db->table('sup_aditivos')->where('id', $aid)->lockForUpdate()->first();
            $c = $a ? $this->c($empId, (int) $a->contrato_id, true) : null;
            if (!$a || !$c) { throw new TerrenoException('Aditivo não encontrado.', 404); }
            $nomeA = function ($s) use ($cfg) { return mb_strtolower($cfg['situacoes_aditivo'][$s] ?? $s); };
            $exige = function (array $de) use ($a, $nomeA) { if (!in_array($a->situacao, $de, true)) { throw new TerrenoException('O aditivo está ' . $nomeA($a->situacao) . ': esta etapa não está disponível agora.'); } };
            $up = ['versao' => (int) $a->versao + 1, 'updated_at' => now()]; $hist = ''; $just = null; $msg = ''; $ped = app(SupPedidoService::class);
            $estouro = function () use ($a, $c, $db, $ped, $empId) { if ((float) $a->delta_valor <= 0 || !$a->contrato_item_id) { return 0.0; } $it = $db->table('sup_contrato_itens')->where('id', $a->contrato_item_id)->first(); return $ped->estouro($empId, [['chave' => $it->chave, 'valor_total' => (float) $a->delta_valor]])['valor']; };
            switch ($acao) {
                case 'enviar_aprovacao':
                    $exige(['RASCUNHO']); if ($c->situacao !== 'ATIVO') { throw new TerrenoException('O contrato não está ativo.'); }
                    $est = $estouro(); $al = []; if ((float) $a->delta_valor > 0) { $al[] = ['tipo' => 'ADITIVO', 'valor' => (float) $a->delta_valor]; } if ($est > 0.004) { $al[] = ['tipo' => 'ESTOURO_ORCAMENTO', 'valor' => $est]; }
                    $up += ['situacao' => 'AGUARDA_APROVACAO', 'estouro_valor' => $est, 'alcadas' => json_encode($al, JSON_UNESCAPED_UNICODE)]; $hist = 'ADITIVO: ENVIADO À APROVAÇÃO'; break;
                case 'aprovar':
                    $exige(['AGUARDA_APROVACAO']);
                    $just = trim((string) ($in['parecer'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('Registre o parecer da aprovação (mínimo de 10 caracteres).'); }
                    if ($cfg['segregacao_aprovacao'] && (int) $a->criado_por_id === $uid && !$adm) { throw new TerrenoException('Quem preparou o aditivo não pode aprová-lo (segregação de funções).'); }
                    $est = $estouro(); $al = json_decode((string) $a->alcadas, true) ?: [];
                    foreach ($al as $k => $x) { if ($x['tipo'] === 'ESTOURO_ORCAMENTO') { $al[$k]['valor'] = $est; } }
                    if ($est > 0.004 && !array_filter($al, function ($x) { return $x['tipo'] === 'ESTOURO_ORCAMENTO'; })) { $al[] = ['tipo' => 'ESTOURO_ORCAMENTO', 'valor' => $est]; }
                    $as = app(SupAlcadaService::class);
                    foreach ($al as $x) { if (!$as->podeAprovar($empId, $x['tipo'], (float) $x['valor'], $uid)) { throw new TerrenoException('Você não tem alçada "' . $cfg['tipos_alcada'][$x['tipo']] . '" para ' . $this->money($x['valor']) . '.'); } }
                    $up += ['situacao' => 'APROVADO', 'estouro_valor' => $est, 'parecer' => $just, 'decidido_por_id' => $uid, 'decidido_por' => $this->usuario(), 'decidido_em' => now()]; $hist = 'ADITIVO: APROVADO'; break;
                case 'reprovar':
                    $exige(['AGUARDA_APROVACAO']);
                    $just = trim((string) ($in['parecer'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('A reprovação exige parecer (mínimo de 10 caracteres).'); }
                    $up += ['situacao' => 'RECUSADO', 'parecer' => $just, 'decidido_por_id' => $uid, 'decidido_por' => $this->usuario(), 'decidido_em' => now()]; $hist = 'ADITIVO: RECUSADO'; break;
                case 'gerar_termo':
                    $exige(['APROVADO']);
                    if ($a->termo_versao) { throw new TerrenoException('O termo já foi gerado (versão ' . $a->termo_versao . ') e é imutável.'); }
                    $ver = (int) $db->table('sup_contrato_versoes')->where('contrato_id', $c->id)->where('tipo', 'ADITIVO')->max('versao') + 1; $it = $a->contrato_item_id ? $db->table('sup_contrato_itens')->where('id', $a->contrato_item_id)->first() : null;
                    $txt = app(SupContratoModelo::class)->gerarAditivo($c, $a, $it, $ver);
                    $h = hash('sha256', $txt); $db->table('sup_contrato_versoes')->insert(['contrato_id' => $c->id, 'versao' => $ver, 'tipo' => 'ADITIVO', 'conteudo' => $txt, 'hash_sha256' => $h, 'usuario_id' => $uid, 'usuario' => $this->usuario()]);
                    foreach ([['CONTRATANTE', 'Contratante (empresa)'], ['CONTRATADA', $c->fornecedor_nome]] as $p) { $db->table('sup_contrato_assinaturas')->insert(['contrato_id' => $c->id, 'aditivo_id' => $aid, 'papel' => $p[0], 'nome' => $p[1], 'situacao' => 'PENDENTE', 'created_at' => now(), 'updated_at' => now()]); }
                    $up += ['termo_versao' => $ver, 'termo_hash' => $h]; $hist = 'ADITIVO: TERMO GERADO'; $msg = ' Termo V' . $ver . '.'; break;
                case 'aplicar':
                    $exige(['APROVADO']); if ($c->situacao !== 'ATIVO') { throw new TerrenoException('O contrato não está ativo.'); }
                    if (!$a->termo_versao) { throw new TerrenoException('Gere o termo do aditivo antes de aplicar.'); }
                    if ($db->table('sup_contrato_assinaturas')->where('aditivo_id', $aid)->where('situacao', '<>', 'ASSINADO')->count()) { throw new TerrenoException('Faltam assinaturas do termo do aditivo.'); }
                    $est = $estouro(); if ($est > (float) $a->estouro_valor + 0.005) { throw new TerrenoException('O comprometimento do orçado mudou desde a aprovação do aditivo (estouro atual ' . $this->money($est) . '). Recuse e crie novo aditivo.'); }
                    $this->aplicarAditivo($a, $c);
                    $up += ['situacao' => 'APLICADO', 'aplicado_em' => now()]; $hist = 'ADITIVO: APLICADO AO CONTRATO'; $msg = ' Contrato agora em ' . $this->money((float) $c->valor + (float) $a->delta_valor) . '.'; break;
                case 'cancelar':
                    $exige(['RASCUNHO', 'AGUARDA_APROVACAO', 'APROVADO']);
                    $just = trim((string) ($in['motivo'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('O cancelamento exige motivo (mínimo de 10 caracteres).'); }
                    $up += ['situacao' => 'CANCELADO', 'parecer' => $just]; $hist = 'ADITIVO: CANCELADO'; break;
            }
            $db->table('sup_aditivos')->where('id', $aid)->update($up);
            $this->registrar($empId, $hist, ['situacao' => $a->situacao], array_diff_key($up, ['versao' => 1, 'updated_at' => 1]), $just, null, null, 'ADITIVO', $aid);
            return ['message' => 'Aditivo atualizado: ' . $nomeA($up['situacao'] ?? $a->situacao) . '.' . $msg];
        });
    }

    /** Aplica o aditivo: valor do item e do contrato, parcela nova (acréscimo) ou redução das parcelas finais, e prazo. */
    private function aplicarAditivo($a, $c): void
    {
        $db = $this->db(); $delta = $this->cents($a->delta_valor);
        if ($delta !== 0) {
            $it = $db->table('sup_contrato_itens')->where('id', $a->contrato_item_id)->lockForUpdate()->first();
            $novoVt = $this->cents($it->valor_total) + $delta;
            if ($novoVt <= 0) { throw new TerrenoException('O item ficaria com valor zerado ou negativo.'); }
            $db->table('sup_contrato_itens')->where('id', $it->id)->update(['valor_total' => $this->reais($novoVt), 'vlr_unit' => round($this->reais($novoVt) / max(0.0001, (float) $it->quantidade), 4)]);
            if ($delta > 0) {
                $ordem = (int) $db->table('sup_contrato_parcelas')->where('contrato_id', $c->id)->max('ordem') + 1;
                if ($c->pagamento !== 'MEDICAO') $db->table('sup_contrato_parcelas')->insert(['contrato_id' => $c->id, 'ordem' => $ordem, 'descricao' => 'Aditivo ' . $a->numero, 'percentual' => 0, 'valor' => $this->reais($delta), 'vencimento' => $a->vencimento_parcela, 'condicao' => 'Acréscimo do aditivo ' . $a->numero, 'aditivo_id' => $a->id]);
            } else {
                $resta = -$delta;
                if ($c->pagamento === 'MEDICAO') { $sem = $this->cents($c->valor) - $this->cents($db->table('sup_contrato_parcelas')->where('contrato_id', $c->id)->sum('valor')); if ($resta > $sem) { throw new TerrenoException('A redução excede o saldo ainda não medido (' . $this->money($this->reais($sem)) . ').'); } $resta = 0; }
                foreach ($db->table('sup_contrato_parcelas')->where('contrato_id', $c->id)->where('situacao', 'PREVISTA')->orderByDesc('ordem')->get() as $p) {
                    if ($resta <= 0) { break; } $pv = $this->cents($p->valor); $tira = min($pv, $resta);
                    $db->table('sup_contrato_parcelas')->where('contrato_id', $c->id)->where('ordem', $p->ordem)->update(['valor' => $this->reais($pv - $tira)]); $resta -= $tira;
                }
                if ($resta > 0) { throw new TerrenoException('A redução excede o saldo das parcelas ainda não liberadas para pagamento.'); }
                $db->table('sup_contrato_parcelas')->where('contrato_id', $c->id)->where('valor', '<=', 0)->delete();
            }
            $novo = $this->cents($c->valor) + $delta;
            foreach ($db->table('sup_contrato_parcelas')->where('contrato_id', $c->id)->get() as $p) { $db->table('sup_contrato_parcelas')->where('contrato_id', $c->id)->where('ordem', $p->ordem)->update(['percentual' => round($this->cents($p->valor) / $novo * 100, 4)]); }
            $db->table('sup_contratos')->where('id', $c->id)->update(['valor' => $this->reais($novo)]);
        }
        if ($a->novo_prazo_fim) { $db->table('sup_contratos')->where('id', $c->id)->update(['prazo_fim' => $a->novo_prazo_fim]); }
        $db->table('sup_contratos')->where('id', $c->id)->update(['versao' => (int) $c->versao + 1, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ consulta

    public function listar(int $empId): array
    {
        $db = $this->db();
        $cs = $db->table('sup_contratos')->where('emp_id', $empId)->orderByDesc('id')->limit(200)->get(); $ids = $cs->pluck('id')->all() ?: [0];
        $it = $db->table('sup_contrato_itens')->whereIn('contrato_id', $ids)->orderBy('id')->get()->groupBy('contrato_id');
        $pa = $db->table('sup_contrato_parcelas')->whereIn('contrato_id', $ids)->orderBy('ordem')->get()->groupBy('contrato_id');
        $vs = $db->table('sup_contrato_versoes')->whereIn('contrato_id', $ids)->orderBy('versao')->get(['contrato_id', 'versao', 'tipo', 'hash_sha256', 'usuario', 'created_at'])->groupBy('contrato_id');
        $as = $db->table('sup_contrato_assinaturas')->whereIn('contrato_id', $ids)->orderBy('id')->get(['id', 'contrato_id', 'aditivo_id', 'papel', 'nome', 'situacao', 'assinado_em', 'nome_arquivo', 'hash_sha256', 'usuario'])->groupBy('contrato_id');
        $ad = $db->table('sup_aditivos')->whereIn('contrato_id', $ids)->orderBy('numero')->get()->groupBy('contrato_id');
        foreach ($cs as $c) {
            $c->itens = ($it[$c->id] ?? collect())->values()->all(); $c->parcelas = ($pa[$c->id] ?? collect())->values()->all(); $c->versoes = ($vs[$c->id] ?? collect())->values()->all(); $c->alcadas = $c->alcadas ? json_decode($c->alcadas, true) : [];
            $todas = ($as[$c->id] ?? collect()); $c->assinaturas = $todas->whereNull('aditivo_id')->values()->all();
            $c->aditivos = ($ad[$c->id] ?? collect())->map(function ($x) use ($todas) { $x->alcadas = $x->alcadas ? json_decode($x->alcadas, true) : []; $x->assinaturas = $todas->where('aditivo_id', $x->id)->values()->all(); return $x; })->values()->all();
        }
        return $cs->all();
    }
}
