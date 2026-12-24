<?php

namespace App\Services\Comercial;

use App\Services\Financeiro\FinReceberService;
use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Contratos. Nascem de reserva com análise cadastral aprovada e proposta aprovada (revalidada). A minuta é versionada
 * (imutável); depois de enviada à assinatura o conteúdo é congelado (hash). O contrato só fica ATIVO com todas as assinaturas
 * obrigatórias registradas (documento assinado anexado, SHA-256). Ao ativar, em uma só transação: unidade vendida, reserva e
 * proposta preservadas, cadastro de cliente (cli) vinculado ou criado, recebíveis idempotentes no fluxo, previsão de comissão
 * e auditoria. Contrato ativo não se altera: mudanças futuras são aditivos/renegociações versionados (etapas 6 e 7).
 */
class ComContratoService extends ComBase
{
    private function contrato(int $empId, int $cid, bool $lock = false)
    {
        $q = $this->db()->table('com_contratos')->where('id', $cid)->where('emp_id', $empId);
        $c = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$c) { throw new TerrenoException('Contrato não encontrado.', 404); }
        return $c;
    }

    private function editavel($c): void
    {
        if ($c->situacao !== 'RASCUNHO') {
            throw new TerrenoException('O contrato ' . $c->numero . ' está ' . mb_strtolower(config('comercial.situacoes_contrato')[$c->situacao]) . ' e não pode ser alterado. Mudanças em contrato ativo geram aditivo ou renegociação.');
        }
    }

    private function numero(int $empId): string
    {
        $n = (int) $this->db()->table('com_contratos')->where('emp_id', $empId)->count() + 1;
        do { $num = 'CTR-' . $empId . '-' . str_pad((string) $n++, 5, '0', STR_PAD_LEFT); } while ($this->db()->table('com_contratos')->where('numero', $num)->exists());
        return $num;
    }

    private function prepararPartes(int $cid, array $extras, array $base): void
    {
        $db = $this->db(); $cfg = config('comercial'); $vistos = [];
        foreach (array_merge($base, $extras) as $p) {
            $lid = (int) ($p['lead_id'] ?? 0); $papel = (string) ($p['papel'] ?? 'COMPRADOR');
            if (!$lid || !$db->table('com_leads')->where('id', $lid)->exists()) { throw new TerrenoException('Participante não encontrado no CRM.'); }
            if (!isset($cfg['papeis_participante'][$papel])) { throw new TerrenoException('Papel de participante inválido.'); }
            if (isset($vistos[$lid])) { continue; }
            $vistos[$lid] = $papel;
            $db->table('com_contrato_partes')->insert(['contrato_id' => $cid, 'lead_id' => $lid, 'papel' => $papel, 'participacao_pct' => (float) ($p['participacao_pct'] ?? ($papel === 'COMPRADOR' ? 100 : 0))]);
        }
        if (!in_array('COMPRADOR', $vistos, true)) { throw new TerrenoException('O contrato precisa de ao menos um comprador.'); }
    }

    private function refazerAssinaturas(int $cid, $e): void
    {
        $db = $this->db();
        $db->table('com_contrato_assinaturas')->where('contrato_id', $cid)->delete();
        foreach ($db->table('com_contrato_partes as p')->join('com_leads as l', 'l.id', '=', 'p.lead_id')->where('p.contrato_id', $cid)->orderBy('p.id')->get(['p.lead_id', 'p.papel', 'l.nome']) as $p) {
            $db->table('com_contrato_assinaturas')->insert(['contrato_id' => $cid, 'lead_id' => $p->lead_id, 'papel' => $p->papel, 'nome' => $p->nome, 'obrigatoria' => 1, 'situacao' => 'PENDENTE', 'created_at' => now(), 'updated_at' => now()]);
        }
        $db->table('com_contrato_assinaturas')->insert(['contrato_id' => $cid, 'lead_id' => null, 'papel' => 'VENDEDORA', 'nome' => $e->spe_razao ?: ($e->empresa_responsavel ?: $e->nome), 'obrigatoria' => 1, 'situacao' => 'PENDENTE', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function complementos(int $empId, int $uid, array $ids, array $jaVinculados = []): array
    {
        $db = $this->db(); $r = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $c = $db->table('com_complementos')->where('id', $id)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$c) { throw new TerrenoException('Vaga ou depósito não encontrado neste empreendimento.'); }
            $meu = (int) $c->unidade_id === $uid && $c->situacao === 'VINCULADO' && in_array($id, $jaVinculados, true);
            if ($c->situacao !== 'DISPONIVEL' && !$meu) { throw new TerrenoException('O complemento ' . $c->codigo . ' não está disponível (situação: ' . mb_strtolower(config('comercial.situacoes_complemento')[$c->situacao]) . ').'); }
            $r[] = $c;
        }
        return $r;
    }

    private function quadro($c, $e): array
    {
        $db = $this->db();
        $u = $db->table('emp_unidades')->where('id', $c->unidade_id)->first();
        $ids = $c->complementos_ids ? json_decode($c->complementos_ids, true) : [];
        $cps = $ids ? $db->table('com_complementos')->whereIn('id', $ids)->get(['id', 'tipo', 'codigo', 'descricao', 'area'])->all() : [];
        $parc = $db->table('com_contrato_parcelas')->where('contrato_id', $c->id)->orderBy('ordem')->get();
        $res = []; foreach ($parc as $p) { $k = $p->tipo; $res[$k] = $res[$k] ?? ['quantidade' => 0, 'total' => 0.0]; $res[$k]['quantidade']++; $res[$k]['total'] = round($res[$k]['total'] + (float) $p->valor, 2); }
        return ['empresa_vendedora' => ['nome' => $e->spe_razao ?: ($e->empresa_responsavel ?: $e->nome), 'cnpj' => $e->spe_cnpj], 'empreendimento' => ['codigo' => $e->codigo, 'nome' => $e->nome, 'endereco' => $e->endereco],
            'unidade' => ['numero' => $u->numero, 'area_privativa' => (float) $u->area_privativa, 'area_comum' => (float) $u->area_comum, 'area_total' => (float) $u->area_total, 'fracao_ideal' => (float) $u->fracao_ideal, 'vagas' => (int) $u->vagas, 'vaga_ident' => $u->vaga_ident], 'complementos' => $cps,
            'preco' => (float) $c->preco, 'permuta' => (float) $c->permuta_valor, 'saldo_financeiro' => (float) $c->saldo_financeiro, 'parcelas' => $res, 'indices' => ['ate_chaves' => $c->indice_ate, 'apos_chaves' => $c->indice_apos, 'juros_apos_pct' => (float) $c->juros_apos_pct, 'evento_transicao' => $c->evento_transicao],
            'garantias' => $c->garantias, 'chaves_previstas' => $c->data_chaves_prevista];
    }

    public function criar(int $empId, int $reservaId, array $in): int
    {
        $this->exigir('contratar');
        return $this->tx(function () use ($empId, $reservaId, $in) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            $db = $this->db(); $cfg = config('comercial');
            $r = $db->table('com_reservas')->where('id', $reservaId)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$r) { throw new TerrenoException('Reserva não encontrada.', 404); }
            $erros = [];
            if ($r->situacao !== 'APROVADA') { $erros[] = 'A reserva precisa estar com a análise cadastral aprovada (situação atual: ' . mb_strtolower($cfg['situacoes_reserva'][$r->situacao]) . ').'; }
            if (strtotime($r->vencimento) < time()) { $erros[] = 'A reserva está vencida: prorrogue-a antes de contratar.'; }
            if (!$r->proposta_id) { $erros[] = 'Reserva por autorização não tem proposta: o contrato exige uma proposta aprovada com as condições comerciais.'; }
            if ($db->table('com_contratos')->where('reserva_id', $reservaId)->exists()) { $erros[] = 'Já existe contrato para esta reserva.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $p = $db->table('com_propostas')->where('id', $r->proposta_id)->lockForUpdate()->first();
            if ($p->situacao !== 'CONVERTIDA') { throw new TerrenoException('A proposta da reserva não está convertida.'); }
            if (app(ComPropostaService::class)->hashProposta((int) $p->id) !== $p->hash_conteudo) { throw new TerrenoException('O conteúdo da proposta diverge do que foi aprovado.'); }
            if ($db->table('com_aprovacoes')->where('entidade', 'PROPOSTA')->where('entidade_id', $p->id)->where('situacao', '<>', 'APROVADA')->exists()) { throw new TerrenoException('A proposta tem alçadas pendentes ou recusadas.'); }
            app(ComPermutaService::class)->exigirAprovadas($empId, (int) $p->id, (float) $p->permuta_valor);
            $l = $db->table('com_unidades')->where('unidade_id', $r->unidade_id)->first();
            if (!$l || $l->situacao !== 'RESERVADA') { throw new TerrenoException('A unidade não está reservada.'); }
            $evt = (string) ($in['evento_transicao'] ?? 'ENTREGA_CHAVES');
            if (!isset($cfg['eventos_transicao'][$evt])) { throw new TerrenoException('Evento de transição inválido.'); }
            $compl = $this->complementos($empId, (int) $r->unidade_id, (array) ($in['complementos_ids'] ?? []));
            $cid = (int) $db->table('com_contratos')->insertGetId(['numero' => $this->numero($empId), 'emp_id' => $empId, 'unidade_id' => $r->unidade_id, 'reserva_id' => $r->id, 'proposta_id' => $p->id, 'tabela_id' => $p->tabela_id, 'oportunidade_id' => $r->oportunidade_id,
                'situacao' => 'RASCUNHO', 'preco' => $p->preco_proposto, 'permuta_valor' => $p->permuta_valor, 'saldo_financeiro' => $p->saldo_financeiro, 'indice_ate' => $p->indice_ate, 'indice_apos' => $p->indice_apos, 'juros_apos_pct' => $p->juros_apos_pct, 'evento_transicao' => $evt,
                'data_chaves_prevista' => $p->data_chaves, 'comissao_pct' => $p->comissao_pct, 'garantias' => $this->txt($in['garantias'] ?? '', 4000), 'complementos_ids' => json_encode(array_map(function ($c) { return (int) $c->id; }, $compl)), 'versao' => 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($db->table('com_proposta_parcelas')->where('proposta_id', $p->id)->orderBy('ordem')->get() as $x) { $db->table('com_contrato_parcelas')->insert(['contrato_id' => $cid, 'tipo' => $x->tipo, 'ordem' => $x->ordem, 'vencimento' => $x->vencimento, 'valor' => $x->valor, 'indice' => $x->indice]); }
            $base = $db->table('com_proposta_participantes')->where('proposta_id', $p->id)->get(['lead_id', 'papel', 'participacao_pct'])->map(function ($x) { return (array) $x; })->all();
            $this->prepararPartes($cid, (array) ($in['partes'] ?? []), $base);
            foreach ($compl as $c) { $db->table('com_complementos')->where('id', $c->id)->update(['situacao' => 'VINCULADO', 'unidade_id' => $r->unidade_id, 'versao' => (int) $c->versao + 1, 'updated_at' => now()]); }
            $this->refazerAssinaturas($cid, $e);
            $c = $this->contrato($empId, $cid);
            $db->table('com_contratos')->where('id', $cid)->update(['quadro_resumo' => json_encode($this->quadro($c, $e), JSON_UNESCAPED_UNICODE)]);
            if ($r->oportunidade_id) { $o = $db->table('com_oportunidades')->where('id', $r->oportunidade_id)->first(); if ($o && !in_array($o->etapa, ['CONTRATO', 'GANHO'], true)) { app(ComCrmService::class)->moverEtapa($empId, (int) $r->oportunidade_id, 'CONTRATO', [], 'FLUXO:contrato'); } }
            $this->registrar($empId, 'CONTRATO CRIADO', null, ['numero' => $c->numero, 'reserva' => $r->numero, 'proposta' => $p->numero, 'preco' => (float) $p->preco_proposto, 'tabela_id' => (int) $p->tabela_id], null, null, null, 'CONTRATO', $cid);
            return $cid;
        });
    }

    public function atualizar(int $empId, int $cid, array $in): void
    {
        $this->exigir('contratar');
        $this->tx(function () use ($empId, $cid, $in) {
            $e = $this->empAcesso($empId);
            $db = $this->db(); $cfg = config('comercial');
            $c = $this->contrato($empId, $cid, true);
            $this->editavel($c);
            $evt = (string) ($in['evento_transicao'] ?? $c->evento_transicao);
            if (!isset($cfg['eventos_transicao'][$evt])) { throw new TerrenoException('Evento de transição inválido.'); }
            $atuais = $c->complementos_ids ? json_decode($c->complementos_ids, true) : [];
            $novos = array_map('intval', (array) ($in['complementos_ids'] ?? $atuais));
            $compl = $this->complementos($empId, (int) $c->unidade_id, $novos, $atuais);
            foreach (array_diff($atuais, $novos) as $rm) { $db->table('com_complementos')->where('id', $rm)->update(['situacao' => 'DISPONIVEL', 'unidade_id' => null, 'updated_at' => now()]); }
            foreach ($compl as $x) { if (!in_array((int) $x->id, $atuais, true)) { $db->table('com_complementos')->where('id', $x->id)->update(['situacao' => 'VINCULADO', 'unidade_id' => $c->unidade_id, 'versao' => (int) $x->versao + 1, 'updated_at' => now()]); } }
            if (isset($in['partes'])) {
                $base = $db->table('com_contrato_partes')->where('contrato_id', $cid)->whereIn('papel', ['COMPRADOR'])->get(['lead_id', 'papel', 'participacao_pct'])->map(function ($x) { return (array) $x; })->all();
                $db->table('com_contrato_partes')->where('contrato_id', $cid)->delete();
                $this->prepararPartes($cid, (array) $in['partes'], $base);
                $this->refazerAssinaturas($cid, $e);
            }
            $db->table('com_contratos')->where('id', $cid)->update(['garantias' => $this->txt($in['garantias'] ?? $c->garantias, 4000), 'evento_transicao' => $evt, 'complementos_ids' => json_encode(array_map(function ($x) { return (int) $x->id; }, $compl)), 'versao' => (int) $c->versao + 1, 'updated_at' => now()]);
            $n = $this->contrato($empId, $cid);
            $db->table('com_contratos')->where('id', $cid)->update(['quadro_resumo' => json_encode($this->quadro($n, $e), JSON_UNESCAPED_UNICODE)]);
            $this->registrar($empId, 'CONTRATO ALTERADO', $this->diff($c, ['garantias' => $n->garantias, 'evento_transicao' => $evt]), ['complementos' => $novos], null, null, null, 'CONTRATO', $cid);
        });
    }

    public function gerarMinuta(int $empId, int $cid): int
    {
        $this->exigir('contratar');
        return $this->tx(function () use ($empId, $cid) {
            $e = $this->empAcesso($empId);
            $db = $this->db(); $cfg = config('comercial');
            $c = $this->contrato($empId, $cid, true);
            $this->editavel($c);
            $q = json_decode($c->quadro_resumo, true);
            $partes = $db->table('com_contrato_partes as p')->join('com_leads as l', 'l.id', '=', 'p.lead_id')->where('p.contrato_id', $cid)->get(['p.papel', 'l.nome', 'l.cpf_cnpj', 'l.email', 'l.telefone']);
            $br = function ($v) { return 'R$ ' . number_format((float) $v, 2, ',', '.'); };
            $t = "CONTRATO DE PROMESSA DE COMPRA E VENDA DE UNIDADE AUTÔNOMA\nNº " . $c->numero . "\n\n";
            $t .= "VENDEDORA: " . $q['empresa_vendedora']['nome'] . ($q['empresa_vendedora']['cnpj'] ? ' — CNPJ ' . $q['empresa_vendedora']['cnpj'] : '') . "\n\nPARTES COMPRADORAS:\n";
            foreach ($partes as $p) { $t .= '- ' . $p->nome . ' (' . mb_strtolower($cfg['papeis_participante'][$p->papel]) . ') — documento ' . ($p->cpf_cnpj ?: 'não informado') . "\n"; }
            $t .= "\nEMPREENDIMENTO: " . $q['empreendimento']['codigo'] . ' — ' . $q['empreendimento']['nome'] . ($q['empreendimento']['endereco'] ? ' — ' . $q['empreendimento']['endereco'] : '') . "\n";
            $u = $q['unidade']; $t .= 'UNIDADE: ' . $u['numero'] . ' — área privativa ' . number_format($u['area_privativa'], 2, ',', '.') . ' m², comum ' . number_format($u['area_comum'], 2, ',', '.') . ' m², total ' . number_format($u['area_total'], 2, ',', '.') . ' m², fração ideal ' . number_format($u['fracao_ideal'], 6, ',', '.') . "%\n";
            foreach ($q['complementos'] as $x) { $t .= '  Inclui: ' . ($cfg['tipos_complemento'][$x['tipo']] ?? $x['tipo']) . ' ' . $x['codigo'] . ($x['descricao'] ? ' — ' . $x['descricao'] : '') . "\n"; }
            $t .= "\nPREÇO: " . $br($q['preco']) . ($q['permuta'] > 0 ? '; parte em permuta: ' . $br($q['permuta']) . '; saldo financeiro: ' . $br($q['saldo_financeiro']) : '') . "\n\nFORMA DE PAGAMENTO:\n";
            foreach ($db->table('com_contrato_parcelas')->where('contrato_id', $cid)->orderBy('ordem')->get() as $p) { $t .= sprintf("%3d) %-18s %s  %s%s\n", $p->ordem, $cfg['tipos_parcela'][$p->tipo] ?? $p->tipo, $p->vencimento ? date('d/m/Y', strtotime($p->vencimento)) : 'a definir', $br($p->valor), $p->indice ? '  [' . $p->indice . ']' : ''); }
            $t .= "\nCORREÇÃO: até o evento \"" . ($cfg['eventos_transicao'][$q['indices']['evento_transicao']] ?? $q['indices']['evento_transicao']) . '" aplica-se ' . $q['indices']['ate_chaves'] . '; depois, ' . $q['indices']['apos_chaves'] . ($q['indices']['juros_apos_pct'] > 0 ? ' acrescido de ' . number_format($q['indices']['juros_apos_pct'], 4, ',', '.') . '% ao mês' : '') . ". A modalidade dos juros (simples ou compostos) deve ser confirmada pelo Jurídico antes da assinatura.\n";
            if ($q['garantias']) { $t .= "\nGARANTIAS: " . $q['garantias'] . "\n"; }
            $t .= "\nASSINATURAS: " . implode('; ', $db->table('com_contrato_assinaturas')->where('contrato_id', $cid)->pluck('nome')->all()) . "\n";
            $v = (int) $db->table('com_contrato_versoes')->where('contrato_id', $cid)->max('versao') + 1;
            $db->table('com_contrato_versoes')->insert(['contrato_id' => $cid, 'versao' => $v, 'tipo' => 'MINUTA', 'conteudo' => $t, 'hash_sha256' => hash('sha256', $t), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
            $db->table('com_contratos')->where('id', $cid)->update(['minuta_versao' => $v, 'updated_at' => now()]);
            $this->registrar($empId, 'MINUTA GERADA', null, ['versao' => $v, 'sha256' => hash('sha256', $t)], null, null, null, 'CONTRATO', $cid);
            return $v;
        });
    }

    public function hashContrato(int $cid): string
    {
        $db = $this->db();
        $c = $db->table('com_contratos')->where('id', $cid)->first(['unidade_id', 'reserva_id', 'proposta_id', 'tabela_id', 'preco', 'permuta_valor', 'saldo_financeiro', 'indice_ate', 'indice_apos', 'juros_apos_pct', 'evento_transicao', 'data_chaves_prevista', 'comissao_pct', 'garantias', 'complementos_ids', 'minuta_versao']);
        $pack = ['c' => (array) $c, 'p' => $db->table('com_contrato_parcelas')->where('contrato_id', $cid)->orderBy('ordem')->get(['tipo', 'ordem', 'vencimento', 'valor'])->map(function ($x) { return (array) $x; })->all(),
            'pt' => $db->table('com_contrato_partes')->where('contrato_id', $cid)->orderBy('lead_id')->get(['lead_id', 'papel'])->map(function ($x) { return (array) $x; })->all(), 'm' => $db->table('com_contrato_versoes')->where('contrato_id', $cid)->where('versao', $c->minuta_versao)->value('hash_sha256')];
        return hash('sha256', json_encode($pack, JSON_UNESCAPED_UNICODE));
    }

    public function enviarAssinatura(int $empId, int $cid): void
    {
        $this->exigir('contratar');
        $this->tx(function () use ($empId, $cid) {
            $this->empAcesso($empId);
            $db = $this->db();
            $c = $this->contrato($empId, $cid, true);
            $this->editavel($c);
            $erros = [];
            if ((int) $c->minuta_versao < 1) { $erros[] = 'Gere a minuta do contrato antes de enviá-la à assinatura.'; }
            foreach ($db->table('com_contrato_partes as p')->join('com_leads as l', 'l.id', '=', 'p.lead_id')->where('p.contrato_id', $cid)->get(['l.nome', 'l.cpf_cnpj', 'l.telefone', 'l.email']) as $l) { if (!$l->cpf_cnpj || (!$l->telefone && !$l->email)) { $erros[] = 'Cadastro incompleto de ' . $l->nome . ' (CPF/CNPJ e telefone ou e-mail).'; } }
            if ($erros) { throw new TerrenoException($erros); }
            $h = $this->hashContrato($cid);
            $db->table('com_contratos')->where('id', $cid)->update(['situacao' => 'AGUARDANDO_ASSINATURA', 'hash_conteudo' => $h, 'enviado_assinatura_em' => now(), 'versao' => (int) $c->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'CONTRATO ENVIADO PARA ASSINATURA', null, ['minuta' => (int) $c->minuta_versao, 'sha256' => $h], null, null, null, 'CONTRATO', $cid);
        });
    }

    public function registrarAssinatura(int $empId, int $aid, ?string $data, UploadedFile $arq): void
    {
        $this->exigir('contratar');
        $cfg = config('comercial')['anexo_contrato'];
        if (!$arq->isValid() || !in_array(strtolower($arq->getClientOriginalExtension()), $cfg['extensoes'], true)) { throw new TerrenoException('Anexe o documento assinado em PDF.'); }
        if ($arq->getSize() > $cfg['max_kb'] * 1024) { throw new TerrenoException('O arquivo excede ' . ($cfg['max_kb'] / 1024) . ' MB.'); }
        $this->tx(function ($desfazer) use ($empId, $aid, $data, $arq) {
            $this->empAcesso($empId);
            $db = $this->db();
            $a = $db->table('com_contrato_assinaturas as a')->join('com_contratos as c', 'c.id', '=', 'a.contrato_id')->where('a.id', $aid)->where('c.emp_id', $empId)->first(['a.*']);
            if (!$a) { throw new TerrenoException('Assinatura não encontrada.', 404); }
            $c = $this->contrato($empId, (int) $a->contrato_id, true);
            if ($c->situacao !== 'AGUARDANDO_ASSINATURA') { throw new TerrenoException('O contrato não está aguardando assinaturas.'); }
            if ($a->situacao === 'ASSINADO') { throw new TerrenoException('Esta assinatura já foi registrada e não pode ser substituída.'); }
            $data = $data ?: date('Y-m-d');
            if (!$this->dataValida($data) || $data > date('Y-m-d')) { throw new TerrenoException('A data da assinatura deve ser válida e não futura.'); }
            $hash = hash_file('sha256', $arq->getRealPath());
            $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/' . $empId . '/contratos/' . $c->id, bin2hex(random_bytes(10)) . '.pdf', 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $db->table('com_contrato_assinaturas')->where('id', $aid)->update(['situacao' => 'ASSINADO', 'assinado_em' => $data, 'nome_arquivo' => mb_substr($this->nomeArquivo($arq), 0, 200), 'caminho' => $caminho, 'hash_sha256' => $hash, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()]);
            $this->registrar($empId, 'ASSINATURA REGISTRADA', null, ['parte' => $a->nome, 'papel' => $a->papel, 'data' => $data, 'sha256' => $hash], null, null, null, 'CONTRATO', (int) $c->id);
        });
    }

    public function documento(int $empId, int $aid)
    {
        $this->exigir('visualizar');
        $this->empAcesso($empId);
        $a = $this->db()->table('com_contrato_assinaturas as a')->join('com_contratos as c', 'c.id', '=', 'a.contrato_id')->where('a.id', $aid)->where('c.emp_id', $empId)->first(['a.*']);
        if (!$a || !$a->caminho || !Storage::disk('local')->exists($a->caminho)) { throw new TerrenoException('Documento não encontrado.', 404); }
        return $a;
    }

    /** Vincula ao cadastro legado (cli): usa o já vinculado, procura por CPF/CNPJ ou cria. */
    private function cliente($lead, callable $desfazer): int
    {
        $db = $this->db();
        if ($lead->cli_cod) { return (int) $lead->cli_cod; }
        $dig = preg_replace('/\D+/', '', (string) $lead->cpf_cnpj);
        $fmt = strlen($dig) === 11 ? preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $dig) : preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $dig);
        $ex = $dig !== '' ? $db->table('cli')->whereIn('Cnpj', [$dig, $fmt])->first() : null;
        if ($ex) { $cod = (int) $ex->Cod; }
        else {
            $cod = (int) $db->table('cli')->max('Cod') + 1;
            $n = (int) $db->table('cli')->insertGetId(['Cod' => $cod, 'Razao' => mb_substr($lead->nome, 0, 50), 'Nome' => mb_substr($lead->nome, 0, 50), 'Cnpj' => $fmt ?: null, 'Fone' => mb_substr((string) $lead->telefone, 0, 20), 'Email' => mb_substr((string) $lead->email, 0, 50), 'Cli' => 1, 'Forn' => 0, 'tipo_cli' => $lead->tipo_pessoa === 'PJ' ? 'J' : 'F']);
            $desfazer(function () use ($n) { $this->db()->table('cli')->where('N', $n)->delete(); });
        }
        $db->table('com_leads')->where('id', $lead->id)->update(['cli_cod' => $cod, 'updated_at' => now()]);
        return $cod;
    }

    public function ativar(int $empId, int $cid): array
    {
        $this->exigir('ativar_contrato');
        return $this->tx(function ($desfazer) use ($empId, $cid) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            $db = $this->db();
            $c = $this->contrato($empId, $cid, true);
            if ($c->situacao !== 'AGUARDANDO_ASSINATURA') { throw new TerrenoException('Só contratos aguardando assinatura podem ser ativados.'); }
            $erros = [];
            $pend = $db->table('com_contrato_assinaturas')->where('contrato_id', $cid)->where('obrigatoria', 1)->where('situacao', '<>', 'ASSINADO')->pluck('nome')->all();
            if ($pend) { $erros[] = 'Assinaturas obrigatórias pendentes: ' . implode(', ', $pend) . '.'; }
            if ($this->hashContrato($cid) !== $c->hash_conteudo) { $erros[] = 'O conteúdo do contrato diverge do que foi enviado à assinatura.'; }
            $r = $db->table('com_reservas')->where('id', $c->reserva_id)->lockForUpdate()->first();
            if (!$r || $r->situacao !== 'APROVADA') { $erros[] = 'A reserva não está aprovada.'; }
            $p = $db->table('com_propostas')->where('id', $c->proposta_id)->first();
            if (!$p || app(ComPropostaService::class)->hashProposta((int) $p->id) !== $p->hash_conteudo) { $erros[] = 'A proposta diverge do que foi aprovado.'; }
            $soma = round((float) $db->table('com_contrato_parcelas')->where('contrato_id', $cid)->sum('valor'), 2);
            if (abs($soma - (float) $c->preco) > 0.004) { $erros[] = 'As parcelas (R$ ' . number_format($soma, 2, ',', '.') . ') não fecham com o preço do contrato.'; }
            if ($erros) { throw new TerrenoException(array_merge(['O contrato não pode ser ativado:'], $erros)); }
            // centro de custo valido antes de qualquer gravacao: ativar vende a unidade, cadastra cliente no legado e lanca titulos no fluxo
            CentroCustoGuarda::exigir($db, $e, 'ComContratoService::ativar');
            // 1. unidade vendida (lock + revalidacao)
            app(ComUnidadeService::class)->transicao($empId, (int) $c->unidade_id, 'VENDIDA', 'Contrato ' . $c->numero, 'FLUXO:contrato', ['RESERVADA']);
            // 2. cadastro legado de clientes
            $partes = $db->table('com_contrato_partes as p')->join('com_leads as l', 'l.id', '=', 'p.lead_id')->where('p.contrato_id', $cid)->orderByRaw("p.papel = 'COMPRADOR' DESC")->orderBy('p.id')->get(['l.*', 'p.papel', 'p.id as parte_id']);
            $principal = 0;
            foreach ($partes as $l) { $cod = $this->cliente($l, $desfazer); $db->table('com_contrato_partes')->where('id', $l->parte_id)->update(['cli_cod' => $cod]); if (!$principal && $l->papel === 'COMPRADOR') { $principal = $cod; } }
            // 3. recebiveis idempotentes
            $ger = app(ComRecebivelService::class)->gerar($c, $e, $principal, $desfazer);
            $conf = app(ComRecebivelService::class)->conferir($cid);
            if ($conf) { throw new TerrenoException(array_merge(['Recebíveis divergentes do contrato:'], $conf)); }
            // 4. previsao de comissao (movimento original preservado nas etapas seguintes)
            $lead = $db->table('com_leads')->where('id', $partes[0]->id ?? 0)->first();
            $op = $c->oportunidade_id ? $db->table('com_oportunidades')->where('id', $c->oportunidade_id)->first() : null;
            $corretor = $r->corretor ?: ($op->corretor ?? ($partes[0]->corretor ?? null));
            if (!$db->table('com_comissoes')->where('contrato_id', $cid)->exists()) {
                $db->table('com_comissoes')->insert(['contrato_id' => $cid, 'emp_id' => $empId, 'corretor' => $corretor, 'imobiliaria' => $partes[0]->imobiliaria ?? null, 'percentual' => $c->comissao_pct, 'base_valor' => $c->preco, 'valor_previsto' => round((float) $c->preco * (float) $c->comissao_pct / 100, 2), 'situacao' => 'PREVISTA', 'regra' => json_encode(['base' => 'preco total', 'incluir_permuta' => true, 'liberacao' => 'a definir na etapa de comissoes'], JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);
            }
            // 5. complementos vendidos, reserva preservada e convertida, oportunidade ganha
            $ids = $c->complementos_ids ? json_decode($c->complementos_ids, true) : [];
            if ($ids) { $db->table('com_complementos')->whereIn('id', $ids)->update(['situacao' => 'VENDIDO', 'updated_at' => now()]); }
            app(ComPermutaService::class)->vincularContrato($empId, $cid, (int) $c->proposta_id);
            $db->table('com_reservas')->where('id', $r->id)->update(['situacao' => 'CONVERTIDA', 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
            if ($c->oportunidade_id && $op && $op->etapa !== 'GANHO') { app(ComCrmService::class)->moverEtapa($empId, (int) $c->oportunidade_id, 'GANHO', [], 'FLUXO:contrato'); }
            $db->table('com_contratos')->where('id', $cid)->update(['situacao' => 'ATIVO', 'ativado_em' => now(), 'ativado_por' => $this->usuario(), 'versao' => (int) $c->versao + 1, 'updated_at' => now()]);
            // 6. financeiro (Contas a Receber): uma parcela financeira por recebivel, na MESMA transacao. Se falhar, a ativacao inteira
            //    e desfeita (InnoDB pelo rollback; cliente e titulos do legado MyISAM pelas compensacoes registradas em $desfazer).
            $fin = app(FinReceberService::class)->espelharNaAtivacao($e, $cid);
            $this->registrar($empId, 'CONTRATO ATIVADO', ['situacao' => 'AGUARDANDO_ASSINATURA'], ['situacao' => 'ATIVO', 'recebiveis' => $ger, 'unidade' => 'VENDIDA', 'financeiro' => ['receber_id' => $fin['receber_id'], 'parcelas' => $fin['criadas']]], null, null, null, 'CONTRATO', $cid);
            $this->registrar($empId, 'EVENTO FINANCEIRO: RECEBÍVEIS GERADOS', null, $ger + ['preco' => (float) $c->preco], null, null, null, 'CONTRATO', $cid);
            return ['recebiveis' => $ger];
        });
    }

    public function cancelar(int $empId, int $cid, ?string $motivo): void
    {
        $this->exigir('contratar');
        $this->tx(function () use ($empId, $cid, $motivo) {
            $this->empAcesso($empId);
            $db = $this->db();
            $c = $this->contrato($empId, $cid, true);
            if (!in_array($c->situacao, ['RASCUNHO', 'AGUARDANDO_ASSINATURA'], true)) { throw new TerrenoException('Só contratos em rascunho ou aguardando assinatura podem ser cancelados. Contrato ativo segue distrato ou renegociação.'); }
            if (!$motivo || mb_strlen(trim($motivo)) < 10) { throw new TerrenoException('Informe o motivo do cancelamento (mínimo de 10 caracteres).'); }
            $ids = $c->complementos_ids ? json_decode($c->complementos_ids, true) : [];
            if ($ids) { $db->table('com_complementos')->whereIn('id', $ids)->update(['situacao' => 'DISPONIVEL', 'unidade_id' => null, 'updated_at' => now()]); }
            $db->table('com_contratos')->where('id', $cid)->update(['situacao' => 'CANCELADO', 'motivo' => trim($motivo), 'versao' => (int) $c->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'CONTRATO CANCELADO', ['situacao' => $c->situacao], null, trim($motivo), null, null, 'CONTRATO', $cid);
        });
    }

    public function listar(int $empId): array
    {
        $db = $this->db();
        $cs = $db->table('com_contratos as c')->join('emp_unidades as u', 'u.id', '=', 'c.unidade_id')->join('com_reservas as r', 'r.id', '=', 'c.reserva_id')->join('com_propostas as p', 'p.id', '=', 'c.proposta_id')->where('c.emp_id', $empId)->orderByDesc('c.id')
            ->get(['c.*', 'u.numero as unidade_numero', 'r.numero as reserva_numero', 'p.numero as proposta_numero']);
        $ids = $cs->pluck('id')->all() ?: [0];
        $pt = $db->table('com_contrato_partes as x')->join('com_leads as l', 'l.id', '=', 'x.lead_id')->whereIn('x.contrato_id', $ids)->get(['x.contrato_id', 'x.lead_id', 'x.papel', 'x.cli_cod', 'l.nome', 'l.cpf_cnpj'])->groupBy('contrato_id');
        $as = $db->table('com_contrato_assinaturas')->whereIn('contrato_id', $ids)->orderBy('id')->get(['id', 'contrato_id', 'lead_id', 'papel', 'nome', 'obrigatoria', 'situacao', 'assinado_em', 'nome_arquivo', 'hash_sha256'])->groupBy('contrato_id');
        $pa = $db->table('com_contrato_parcelas')->whereIn('contrato_id', $ids)->orderBy('ordem')->get()->groupBy('contrato_id');
        $vs = $db->table('com_contrato_versoes')->whereIn('contrato_id', $ids)->orderBy('versao')->get(['contrato_id', 'versao', 'tipo', 'hash_sha256', 'usuario', 'created_at'])->groupBy('contrato_id');
        $cm = $db->table('com_comissoes')->whereIn('contrato_id', $ids)->get()->keyBy('contrato_id');
        foreach ($cs as $c) { $c->partes = ($pt[$c->id] ?? collect())->values()->all(); $c->assinaturas = ($as[$c->id] ?? collect())->values()->all(); $c->parcelas = ($pa[$c->id] ?? collect())->values()->all(); $c->versoes = ($vs[$c->id] ?? collect())->values()->all(); $c->comissao = $cm[$c->id] ?? null; $c->quadro_resumo = $c->quadro_resumo ? json_decode($c->quadro_resumo, true) : null; }
        return $cs->all();
    }

    public function minuta(int $empId, int $cid, int $versao): string
    {
        $this->exigir('visualizar');
        $this->empAcesso($empId);
        $t = $this->db()->table('com_contrato_versoes as v')->join('com_contratos as c', 'c.id', '=', 'v.contrato_id')->where('v.contrato_id', $cid)->where('c.emp_id', $empId)->where('v.versao', $versao)->value('v.conteudo');
        if ($t === null) { throw new TerrenoException('Versão não encontrada.', 404); }
        return $t;
    }
}
