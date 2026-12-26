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
    /** Resultado da última atualização automática da minuta (para a mensagem ao usuário). */
    public array $ultimaMinuta = ['versao' => null, 'ajuste_perdido' => false];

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
            $this->normalizarIndices($empId, $db->table('com_contratos')->where('id', $cid)->first());   // regra atual: sem parcela nas chaves e todas no índice até as chaves
            $this->registrar($empId, 'CONTRATO CRIADO', null, ['numero' => $c->numero, 'reserva' => $r->numero, 'proposta' => $p->numero, 'preco' => (float) $p->preco_proposto, 'tabela_id' => (int) $p->tabela_id], null, null, null, 'CONTRATO', $cid);
            return $cid;
        });
    }

    /**
     * Análise cadastral aprovada = próximo passo é o contrato: cria o rascunho na hora, com as partes e as parcelas da proposta.
     * Só roda se quem aprovou pode contratar; qualquer falha vira aviso (a análise continua aprovada).
     * Devolve ['contrato' => número|null, 'contrato_id' => id|null, 'avisos' => [...]].
     */
    public function criarAposAnalise(int $empId, int $reservaId): array
    {
        if (!ComPermissao::pode('contratar')) { return ['contrato' => null, 'contrato_id' => null, 'avisos' => ['Sem permissão para contratar: o contrato deve ser criado por quem tem essa permissão.']]; }
        try {
            $cid = $this->criar($empId, $reservaId, []);
            return ['contrato' => (string) $this->db()->table('com_contratos')->where('id', $cid)->value('numero'), 'contrato_id' => $cid, 'avisos' => []];
        } catch (TerrenoException $e) {
            $msg = $e->erros(); array_unshift($msg, 'A análise foi aprovada, mas o contrato não pôde ser criado agora:');
            return ['contrato' => null, 'contrato_id' => null, 'avisos' => $msg];
        }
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
            $this->ultimaMinuta = $this->minutaAutomatica($empId, $cid, 'Garantias, vagas ou partes alteradas.');
            $this->registrar($empId, 'CONTRATO ALTERADO', $this->diff($c, ['garantias' => $n->garantias, 'evento_transicao' => $evt]), ['complementos' => $novos], null, null, null, 'CONTRATO', $cid);
        });
    }

    /**
     * Grava a minuta. Enquanto o contrato nunca foi enviado para assinatura existe uma única minuta de rascunho,
     * sobrescrita a cada mudança. Versões novas (imutáveis) só depois do envio, quando o cliente pede alterações.
     */
    private function gravarMinuta(int $cid, string $t): int
    {
        $db = $this->db();
        $c = $db->table('com_contratos')->where('id', $cid)->first(['minuta_versao', 'enviado_assinatura_em']);
        $atual = (int) $c->minuta_versao > 0 ? $db->table('com_contrato_versoes')->where('contrato_id', $cid)->where('tipo', 'MINUTA')->where('versao', (int) $c->minuta_versao)->first(['id']) : null;
        $emEdicao = $atual && (!$c->enviado_assinatura_em || strtotime((string) $db->table('com_contrato_versoes')->where('id', $atual->id)->value('created_at')) > strtotime((string) $c->enviado_assinatura_em));
        if ($emEdicao) {   // ainda não enviada (ou já é a versão nova, criada depois do último envio): sobrescreve
            $db->table('com_contrato_versoes')->where('id', $atual->id)->update(['conteudo' => $t, 'hash_sha256' => hash('sha256', $t), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now()]);
            return (int) $c->minuta_versao;
        }
        $v = (int) $db->table('com_contrato_versoes')->where('contrato_id', $cid)->max('versao') + 1;
        $db->table('com_contrato_versoes')->insert(['contrato_id' => $cid, 'versao' => $v, 'tipo' => 'MINUTA', 'conteudo' => $t, 'hash_sha256' => hash('sha256', $t), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now()]);
        $db->table('com_contratos')->where('id', $cid)->update(['minuta_versao' => $v]);
        return $v;
    }

    public function gerarMinuta(int $empId, int $cid): int
    {
        $this->exigir('contratar');
        return $this->tx(function () use ($empId, $cid) {
            $e = $this->empAcesso($empId);
            $db = $this->db(); $cfg = config('comercial');
            $c = $this->contrato($empId, $cid, true);
            $this->editavel($c);
            $this->normalizarIndices($empId, $c);
            $t = app(ComContratoModelo::class)->texto($empId, $cid);   // minuta a partir do modelo vigente (editável em Comercial > Contratos)
            $v = $this->gravarMinuta($cid, $t);
            $db->table('com_contratos')->where('id', $cid)->update(['updated_at' => now()]);
            $this->registrar($empId, 'MINUTA GERADA', null, ['versao' => $v, 'sha256' => hash('sha256', $t)], null, null, null, 'CONTRATO', $cid);
            return $v;
        });
    }

    /** Grava o texto ajustado da minuta como nova versão (as anteriores continuam imutáveis). */
    public function salvarMinuta(int $empId, int $cid, string $texto, ?string $motivo): int
    {
        $this->exigir('contratar');
        return $this->tx(function () use ($empId, $cid, $texto, $motivo) {
            $this->empAcesso($empId);
            $db = $this->db();
            $c = $this->contrato($empId, $cid, true);
            $this->editavel($c);
            $t = \App\Support\MinutaHtml::normalizar(rtrim(preg_replace('/[^\P{C}\n\t]+/u', '', str_replace(["\r\n", "\r"], "\n", $texto))));
            if (mb_strlen(\App\Support\MinutaHtml::textoPuro($t)) < 300) { throw new TerrenoException('A minuta está curta demais (mínimo de 300 caracteres de texto).'); }
            if (mb_strlen($t) > 600000) { throw new TerrenoException('A minuta passou do tamanho máximo (600.000 caracteres com a formatação).'); }
            $motivo = trim((string) $motivo);
            if (mb_strlen($motivo) < 5) { throw new TerrenoException('Informe o que foi ajustado na minuta (mínimo de 5 caracteres).'); }
            $atual = (string) $db->table('com_contrato_versoes')->where('contrato_id', $cid)->where('versao', $c->minuta_versao)->value('conteudo');
            if ($atual !== '' && hash('sha256', $atual) === hash('sha256', $t)) { throw new TerrenoException('O texto não foi alterado em relação à versão vigente.'); }
            $v = $this->gravarMinuta($cid, $t);
            $db->table('com_contratos')->where('id', $cid)->update(['updated_at' => now()]);
            $this->registrar($empId, 'MINUTA AJUSTADA NA VENDA', ['versao' => (int) $c->minuta_versao], ['versao' => $v, 'sha256' => hash('sha256', $t)], $motivo, null, null, 'CONTRATO', $cid);
            return $v;
        });
    }

    /** Texto da versão da minuta (a vigente quando $versao = 0). */
    public function minutaTexto(int $empId, int $cid, int $versao = 0): array
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $db = $this->db(); $c = $this->contrato($empId, $cid);
        $v = $versao ?: (int) $c->minuta_versao;
        $t = $v ? $db->table('com_contrato_versoes')->where('contrato_id', $cid)->where('versao', $v)->value('conteudo') : null;
        return ['texto' => $t !== null ? \App\Support\MinutaHtml::normalizar((string) $t) : null, 'versao' => $v];
    }

    /** Edita as formas de pagamento do contrato em rascunho: o preço total não muda; a soma das parcelas precisa fechar com ele. */
    public function editarParcelas(int $empId, int $cid, array $linhas, ?string $motivo, array $extra = []): int
    {
        $this->exigir('contratar');
        return $this->tx(function () use ($empId, $cid, $linhas, $motivo, $extra) {
            $e = $this->empAcesso($empId);
            $db = $this->db(); $cfg = config('comercial');
            $c = $this->contrato($empId, $cid, true);
            $this->editavel($c);
            $motivo = trim((string) $motivo);
            if ($motivo === '') { $motivo = 'Formas de pagamento alteradas.'; }
            if (!$linhas || count($linhas) > 600) { throw new TerrenoException('Informe de 1 a 600 parcelas.'); }
            $novas = []; $erros = []; $soma = 0.0;
            foreach (array_values($linhas) as $i => $l) {
                $n = $i + 1; $tipo = (string) ($l['tipo'] ?? ''); $valor = round((float) str_replace(',', '.', str_replace('.', '', (string) ($l['valor'] ?? '0'))), 2);
                if (preg_match('/^-?\d+(\.\d+)?$/', (string) ($l['valor'] ?? '')) && strpos((string) $l['valor'], ',') === false) { $valor = round((float) $l['valor'], 2); }
                $venc = $l['vencimento'] ?? null; $ind = trim((string) ($l['indice'] ?? ''));
                if (!isset($cfg['tipos_parcela'][$tipo])) { $erros[] = 'Parcela ' . $n . ': tipo inválido.'; continue; }
                if ($valor <= 0) { $erros[] = 'Parcela ' . $n . ': informe um valor maior que zero.'; continue; }
                if ($venc === null || $venc === '' || !strtotime((string) $venc)) { $erros[] = 'Parcela ' . $n . ': informe o vencimento.'; continue; }
                if ($ind !== '' && !in_array($ind, $cfg['indices_aceitos'], true)) { $erros[] = 'Parcela ' . $n . ': índice inválido.'; continue; }
                $iAteReq = trim((string) ($extra['indice_ate'] ?? '')) ?: $c->indice_ate; if ($tipo !== 'PERMUTA' && $iAteReq) { $ind = $iAteReq; }
                $novas[] = ['tipo' => $tipo, 'vencimento' => date('Y-m-d', strtotime((string) $venc)), 'valor' => $valor, 'indice' => $ind !== '' ? $ind : null]; $soma = round($soma + $valor, 2);
            }
            if (!$erros && abs($soma - (float) $c->preco) > 0.004) { $erros[] = 'As parcelas somam R$ ' . number_format($soma, 2, ',', '.') . ' e o preço do contrato é R$ ' . number_format((float) $c->preco, 2, ',', '.') . ' (diferença de R$ ' . number_format($soma - (float) $c->preco, 2, ',', '.') . ').'; }
            $comp = trim((string) ($extra['competencia_base'] ?? ''));
            if ($comp !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $comp)) { $erros[] = 'Data-base do índice inválida (use mês/ano).'; }
            $iAte = trim((string) ($extra['indice_ate'] ?? '')); $iApos = trim((string) ($extra['indice_apos'] ?? ''));
            foreach ([$iAte, $iApos] as $x) { if ($x !== '' && !in_array($x, $cfg['indices_aceitos'], true)) { $erros[] = 'Índice inválido: ' . $x . '.'; } }
            $bens = $this->bensPermuta($c, $extra['permutas'] ?? null, $erros);
            if ($bens !== null) {
                $somaP = round(array_sum(array_map(function ($x) { return $x['tipo'] === 'PERMUTA' ? $x['valor'] : 0; }, $novas)), 2);
                $somaB = round(array_sum(array_column($bens, 'valor_plano')), 2);
                if (!$erros && abs($somaP - $somaB) > 0.004) { $erros[] = 'As parcelas de permuta somam R$ ' . number_format($somaP, 2, ',', '.') . ' e os bens somam R$ ' . number_format($somaB, 2, ',', '.') . '.'; }
            }
            if ($erros) { throw new TerrenoException($erros); }
            if ($bens !== null) { $this->gravarBensPermuta($empId, $c, $bens); }
            usort($novas, function ($a, $b) { return strcmp($a['vencimento'], $b['vencimento']) ?: 0; });
            $antes = $db->table('com_contrato_parcelas')->where('contrato_id', $cid)->orderBy('ordem')->get(['ordem', 'tipo', 'vencimento', 'valor', 'indice'])->map(function ($x) { return (array) $x; })->all();
            $db->table('com_contrato_parcelas')->where('contrato_id', $cid)->delete();
            foreach ($novas as $i => $x) { $db->table('com_contrato_parcelas')->insert(['contrato_id' => $cid, 'tipo' => $x['tipo'], 'ordem' => $i + 1, 'vencimento' => $x['vencimento'], 'valor' => $x['valor'], 'indice' => $x['indice']]); }
            $up = ['versao' => (int) $c->versao + 1, 'updated_at' => now()];
            if ($iAte !== '') { $up['indice_ate'] = $iAte; }
            if ($iApos !== '') { $up['indice_apos'] = $iApos; }
            if ($db->getSchemaBuilder()->hasColumn('com_contratos', 'competencia_base')) { $up['competencia_base'] = $comp !== '' ? $comp : null; }
            $dch = trim((string) ($extra['data_chaves_prevista'] ?? '')); if ($dch !== '' && strtotime($dch)) { $up['data_chaves_prevista'] = date('Y-m-d', strtotime($dch)); }
            if ($bens !== null) { $pv = round(array_sum(array_column($bens, 'valor_plano')), 2); $up['permuta_valor'] = $pv; $up['saldo_financeiro'] = round((float) $c->preco - $pv, 2); }
            $db->table('com_contratos')->where('id', $cid)->update($up);
            $n = $this->contrato($empId, $cid);
            $db->table('com_contratos')->where('id', $cid)->update(['quadro_resumo' => json_encode($this->quadro($n, $e), JSON_UNESCAPED_UNICODE)]);
            $this->ultimaMinuta = $this->minutaAutomatica($empId, $cid, 'Formas de pagamento alteradas: ' . $motivo);
            $this->registrar($empId, 'CONTRATO: FORMAS DE PAGAMENTO ALTERADAS', ['parcelas' => $antes, 'indice_ate' => $c->indice_ate, 'indice_apos' => $c->indice_apos, 'competencia_base' => $c->competencia_base ?? null], ['parcelas' => $novas, 'indice_ate' => $iAte ?: $c->indice_ate, 'indice_apos' => $iApos ?: $c->indice_apos, 'competencia_base' => $comp ?: null], $motivo, null, null, 'CONTRATO', $cid);
            return count($novas);
        });
    }

    /** Bens em permuta enviados pela tela de formas de pagamento: valida e devolve a lista (null = não enviados). */
    private function bensPermuta($c, $lista, array &$erros): ?array
    {
        if ($lista === null) { return null; }
        if (!is_array($lista)) { $lista = []; }
        $cfg = config('comercial'); $db = $this->db(); $out = [];
        $atuais = $db->table('com_permutas')->where('proposta_id', $c->proposta_id)->whereNotIn('situacao', ['RECUSADA', 'CANCELADA'])->get()->keyBy('id');
        foreach (array_values($lista) as $i => $b) {
            $n = 'Permuta ' . ($i + 1); $id = (int) ($b['id'] ?? 0); $p = $id ? ($atuais[$id] ?? null) : null;
            if ($id && !$p) { $erros[] = $n . ': bem não encontrado neste contrato.'; continue; }
            $livre = !$p || in_array($p->situacao, ['OFERECIDO', 'DOCUMENTOS', 'EM_AVALIACAO', 'ANALISE_JURIDICA', 'AGUARDA_APROVACAO', 'APROVADA'], true);
            $raw = (string) ($b['valor'] ?? '0'); $valor = strpos($raw, ',') !== false ? (float) str_replace(',', '.', str_replace('.', '', $raw)) : (float) $raw; $valor = round($valor, 2);
            $d = ['tipo_bem' => (string) ($b['tipo_bem'] ?? ''), 'descricao' => $this->txt($b['descricao'] ?? '', 255), 'identificacao' => $this->txt($b['identificacao'] ?? '', 120), 'proprietario' => $this->txt($b['proprietario'] ?? '', 150),
                'localizacao' => $this->txt($b['localizacao'] ?? '', 200), 'onus' => $this->txt($b['onus'] ?? '', 2000), 'condicao_transferencia' => (string) ($b['condicao_transferencia'] ?? 'NA_ASSINATURA'), 'prazo_transferencia' => ($b['prazo_transferencia'] ?? '') ?: null];
            if ($this->db()->getSchemaBuilder()->hasColumn('com_permutas', 'cartorio')) { $d += ['cartorio' => $this->txt($b['cartorio'] ?? '', 120), 'situacao_bem' => $this->txt($b['situacao_bem'] ?? '', 30), 'referencia' => $this->txt($b['referencia'] ?? '', 150), 'observacoes' => $this->txt($b['observacoes'] ?? '', 1000), 'conta_saida_id' => ((int) ($b['conta_saida_id'] ?? 0)) ?: null]; }
            if ($livre) {
                if (!isset($cfg['tipos_bem_permuta'][$d['tipo_bem']])) { $erros[] = $n . ': informe o tipo do bem.'; }
                if (!$d['descricao']) { $erros[] = $n . ': descreva o bem.'; }
                if ($valor <= 0) { $erros[] = $n . ': informe o valor do bem.'; }
                if (!isset($cfg['condicoes_transferencia'][$d['condicao_transferencia']])) { $erros[] = $n . ': condição de transferência inválida.'; }
                if ($d['prazo_transferencia'] && !strtotime((string) $d['prazo_transferencia'])) { $erros[] = $n . ': data de entrega inválida.'; }
                $out[] = ['id' => $id, 'livre' => true, 'dados' => $d + ['valor_informado' => $valor, 'valor_avaliado' => $valor, 'valor_aprovado' => $valor, 'diferenca' => 0, 'diferenca_pct' => 0, 'situacao' => 'APROVADA', 'decidido_por' => auth()->user()->name ?? null, 'decidido_por_id' => auth()->id(), 'decidido_em' => now(), 'data_avaliacao' => $p->data_avaliacao ?? now()->toDateString(), 'avaliador' => $p->avaliador ?? 'Valor acordado no contrato'], 'valor_plano' => $valor, 'antes' => $p];
            } else {
                // já avaliado/aprovado: os dados do bem ficam congelados e entra o valor aprovado
                $out[] = ['id' => $id, 'livre' => false, 'dados' => [], 'valor_plano' => round((float) ($p->valor_aprovado ?? $p->valor_informado), 2), 'antes' => $p];
            }
        }
        $enviados = array_filter(array_column($out, 'id'));
        foreach ($atuais as $p) {
            if (!in_array((int) $p->id, $enviados, true) && !in_array($p->situacao, ['OFERECIDO', 'DOCUMENTOS', 'EM_AVALIACAO', 'ANALISE_JURIDICA', 'AGUARDA_APROVACAO', 'APROVADA'], true)) { $erros[] = 'O bem ' . $p->numero . ' já está ' . mb_strtolower($cfg['situacoes_permuta'][$p->situacao] ?? $p->situacao) . ' e não pode ser retirado por aqui.'; }
        }
        return $out;
    }

    /** Grava os bens: o valor acordado no contrato já vale como aprovado (sem passar pela aba Permutas); retirados são cancelados. */
    private function gravarBensPermuta(int $empId, $c, array $bens): void
    {
        $db = $this->db(); $u = auth()->user(); $enviados = [];
        foreach ($bens as $b) {
            if (!$b['livre']) { $enviados[] = (int) $b['id']; continue; }
            if ($b['id']) {
                $db->table('com_permutas')->where('id', $b['id'])->update($b['dados'] + ['contrato_id' => $c->id, 'versao' => (int) $b['antes']->versao + 1, 'updated_at' => now()]);
                $this->registrar($empId, 'PERMUTA: DADOS ALTERADOS NO CONTRATO', (array) $b['antes'], $b['dados'], null, null, null, 'PERMUTA', (int) $b['id']);
                $enviados[] = (int) $b['id'];
            } else {
                $n = (int) $db->table('com_permutas')->where('emp_id', $empId)->count() + 1;
                do { $num = 'PMT-' . $empId . '-' . str_pad((string) $n++, 5, '0', STR_PAD_LEFT); } while ($db->table('com_permutas')->where('numero', $num)->exists());
                $id = (int) $db->table('com_permutas')->insertGetId($b['dados'] + ['numero' => $num, 'emp_id' => $empId, 'proposta_id' => $c->proposta_id, 'contrato_id' => $c->id, 'unidade_id' => $c->unidade_id,
                    'criado_por_id' => auth()->id(), 'criado_por' => $u->name ?? null, 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
                $this->registrar($empId, 'PERMUTA: BEM INCLUÍDO NO CONTRATO', null, $b['dados'] + ['contrato' => $c->numero], null, null, null, 'PERMUTA', $id);
                $enviados[] = $id;
            }
        }
        $sair = $db->table('com_permutas')->where('proposta_id', $c->proposta_id)->whereIn('situacao', ['OFERECIDO', 'DOCUMENTOS', 'EM_AVALIACAO', 'ANALISE_JURIDICA', 'AGUARDA_APROVACAO', 'APROVADA'])->whereNotIn('id', $enviados ?: [0])->get(['id', 'situacao', 'versao']);
        foreach ($sair as $p) {
            $db->table('com_permutas')->where('id', $p->id)->update(['situacao' => 'CANCELADA', 'motivo' => 'Retirado das formas de pagamento do contrato ' . $c->numero . '.', 'versao' => (int) $p->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'PERMUTA: RETIRADA DO CONTRATO', ['situacao' => $p->situacao], ['situacao' => 'CANCELADA'], null, null, null, 'PERMUTA', (int) $p->id);
        }
    }

    public function hashContrato(int $cid): string
    {
        $db = $this->db();
        $c = $db->table('com_contratos')->where('id', $cid)->first(['unidade_id', 'reserva_id', 'proposta_id', 'tabela_id', 'preco', 'permuta_valor', 'saldo_financeiro', 'indice_ate', 'indice_apos', 'juros_apos_pct', 'evento_transicao', 'data_chaves_prevista', 'comissao_pct', 'garantias', 'complementos_ids', 'minuta_versao']);
        $pack = ['c' => (array) $c, 'p' => $db->table('com_contrato_parcelas')->where('contrato_id', $cid)->orderBy('ordem')->get(['tipo', 'ordem', 'vencimento', 'valor'])->map(function ($x) { return (array) $x; })->all(),
            'pt' => $db->table('com_contrato_partes')->where('contrato_id', $cid)->orderBy('lead_id')->get(['lead_id', 'papel'])->map(function ($x) { return (array) $x; })->all(), 'm' => $db->table('com_contrato_versoes')->where('contrato_id', $cid)->where('versao', $c->minuta_versao)->value('hash_sha256')];
        return hash('sha256', json_encode($pack, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Regra sem parcela nas chaves (a data é incerta): o valor dela é somado ao saldo das parcelas mensais, que são
     * redivididas em valores iguais nos mesmos vencimentos (a última fecha os centavos). Só em rascunho.
     */
    private function incorporarChaves(int $empId, $c): int
    {
        $db = $this->db();
        $ch = $db->table('com_contrato_parcelas')->where('contrato_id', $c->id)->where('tipo', 'CHAVES')->get();
        $ms = $db->table('com_contrato_parcelas')->where('contrato_id', $c->id)->where('tipo', 'MENSAL')->orderBy('vencimento')->orderBy('ordem')->get();
        if ($ch->isEmpty() || $ms->isEmpty()) { return 0; }
        $vch = round((float) $ch->sum('valor'), 2); $tot = round((float) $ms->sum('valor') + $vch, 2); $q = $ms->count();
        $base = round($tot / $q, 2); $ac = 0.0;
        foreach ($ms->values() as $i => $m) { $v = $i === $q - 1 ? round($tot - $ac, 2) : $base; $ac = round($ac + $v, 2); $db->table('com_contrato_parcelas')->where('id', $m->id)->update(['valor' => $v]); }
        $db->table('com_contrato_parcelas')->where('contrato_id', $c->id)->where('tipo', 'CHAVES')->delete();
        $i = 0; foreach ($db->table('com_contrato_parcelas')->where('contrato_id', $c->id)->orderBy('vencimento')->orderBy('id')->get(['id']) as $p) { $db->table('com_contrato_parcelas')->where('id', $p->id)->update(['ordem' => ++$i]); }
        $this->registrar($empId, 'CONTRATO: PARCELA NAS CHAVES INCORPORADA ÀS MENSAIS', ['chaves' => $vch, 'mensal' => round((float) $ms->first()->valor, 2), 'qtd_mensais' => $q], ['mensal' => $base, 'qtd_mensais' => $q], 'Sem parcela nas chaves: o valor foi redistribuído nas parcelas mensais.', null, null, 'CONTRATO', (int) $c->id);
        return $ch->count();
    }

    /**
     * Regra do índice único: enquanto o contrato está em rascunho, toda parcela (menos permuta) fica no índice
     * "até as chaves". A troca de índice acontece só na rotina de entrega das chaves. Devolve quantas parcelas mudaram.
     */
    private function normalizarIndices(int $empId, $c): int
    {
        if ($c->situacao !== 'RASCUNHO' || !$c->indice_ate) { return 0; }
        $db = $this->db();
        $n = $this->incorporarChaves($empId, $c);
        $n += $db->table('com_contrato_parcelas')->where('contrato_id', $c->id)->where('tipo', '<>', 'PERMUTA')->where(function ($q) use ($c) { $q->whereNull('indice')->orWhere('indice', '<>', $c->indice_ate); })->update(['indice' => $c->indice_ate]);
        if ($n) {
            $e = $this->empAcesso($empId); $x = $this->contrato($empId, (int) $c->id);
            $db->table('com_contratos')->where('id', $c->id)->update(['quadro_resumo' => json_encode($this->quadro($x, $e), JSON_UNESCAPED_UNICODE)]);
            $this->registrar($empId, 'CONTRATO: ÍNDICE ÚNICO APLICADO', null, ['parcelas' => $n, 'indice' => $c->indice_ate], 'Todas as parcelas no índice até as chaves; a troca ocorre na entrega das chaves.', null, null, 'CONTRATO', (int) $c->id);
        }
        return $n;
    }

    /**
     * Minuta sempre em dia: gera nova versão a partir do modelo quando o texto calculado difere da versão vigente.
     * Devolve ['versao' => n|null, 'ajuste_perdido' => bool] (true quando a vigente tinha ajuste manual na venda).
     */
    private function minutaAutomatica(int $empId, int $cid, string $porque): array
    {
        $db = $this->db();
        $this->normalizarIndices($empId, $db->table('com_contratos')->where('id', $cid)->first());
        $c = $db->table('com_contratos')->where('id', $cid)->first(['minuta_versao']);
        $t = app(ComContratoModelo::class)->texto($empId, $cid);
        $atual = (string) $db->table('com_contrato_versoes')->where('contrato_id', $cid)->where('versao', (int) $c->minuta_versao)->value('conteudo');
        if ($atual !== '' && hash('sha256', $atual) === hash('sha256', $t)) { return ['versao' => null, 'ajuste_perdido' => false]; }
        $ult = $db->table('com_historicos')->where('entidade', 'CONTRATO')->where('entidade_id', $cid)->whereIn('acao', ['MINUTA GERADA', 'MINUTA AJUSTADA NA VENDA', 'MINUTA ATUALIZADA AUTOMATICAMENTE'])->orderByDesc('id')->value('acao');
        $manual = (int) $c->minuta_versao > 0 && $ult === 'MINUTA AJUSTADA NA VENDA';   // a minuta atual tem texto ajustado à mão
        $v = $this->gravarMinuta($cid, $t);
        $this->registrar($empId, 'MINUTA ATUALIZADA AUTOMATICAMENTE', ['versao' => (int) $c->minuta_versao], ['versao' => $v, 'sha256' => hash('sha256', $t)], $porque, null, null, 'CONTRATO', $cid);
        return ['versao' => $v, 'ajuste_perdido' => $manual];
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
            if ((int) $c->minuta_versao < 1) { $this->minutaAutomatica($empId, $cid, 'Envio para assinatura sem minuta gerada.'); $c = $this->contrato($empId, $cid, true); }
            foreach ($db->table('com_contrato_partes as p')->join('com_leads as l', 'l.id', '=', 'p.lead_id')->where('p.contrato_id', $cid)->get(['l.id', 'l.nome', 'l.cpf_cnpj', 'l.telefone', 'l.email']) as $l) { if (!$l->cpf_cnpj || (!$l->telefone && !$l->email)) { $falta = array_filter([!$l->cpf_cnpj ? 'CPF/CNPJ' : null, (!$l->telefone && !$l->email) ? 'telefone ou e-mail' : null]); $erros[] = 'Cadastro incompleto de ' . $l->nome . ': falta ' . implode(' e ', $falta) . '. [[corrigir:lead:' . (int) $l->id . ']]'; } }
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

    /**
     * O cliente pediu alterações depois do envio: o contrato volta para rascunho. A minuta enviada fica preservada
     * (imutável) e a próxima mudança gera uma nova versão. As assinaturas recomeçam (as registradas ficam na auditoria).
     */
    public function reabrir(int $empId, int $cid, ?string $motivo): void
    {
        $this->exigir('contratar');
        $motivo = trim((string) $motivo);
        if (mb_strlen($motivo) < 10) { throw new TerrenoException('Informe o que o cliente pediu para alterar (mínimo de 10 caracteres).'); }
        $this->tx(function () use ($empId, $cid, $motivo) {
            $e = $this->empAcesso($empId);
            $db = $this->db();
            $c = $this->contrato($empId, $cid, true);
            if ($c->situacao !== 'AGUARDANDO_ASSINATURA') { throw new TerrenoException('Só um contrato aguardando assinatura pode voltar para alteração.'); }
            $ass = $db->table('com_contrato_assinaturas')->where('contrato_id', $cid)->where('situacao', 'ASSINADO')->get(['nome', 'assinado_em', 'nome_arquivo', 'hash_sha256', 'caminho'])->map(function ($x) { return (array) $x; })->all();
            $this->refazerAssinaturas($cid, $e);
            $db->table('com_contratos')->where('id', $cid)->update(['situacao' => 'RASCUNHO', 'hash_conteudo' => null, 'versao' => (int) $c->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'CONTRATO REABERTO PARA ALTERAÇÃO', ['situacao' => 'AGUARDANDO_ASSINATURA', 'minuta_enviada' => (int) $c->minuta_versao, 'assinaturas_registradas' => $ass], ['situacao' => 'RASCUNHO'], $motivo, null, null, 'CONTRATO', $cid);
        });
    }

    /** Contrato assinado por todos num único PDF: registra de uma vez todas as assinaturas pendentes com o mesmo arquivo. */
    public function registrarTodas(int $empId, int $cid, ?string $data, UploadedFile $arq): int
    {
        $this->exigir('contratar');
        $cfg = config('comercial')['anexo_contrato'];
        if (!$arq->isValid() || !in_array(strtolower($arq->getClientOriginalExtension()), $cfg['extensoes'], true)) { throw new TerrenoException('Anexe o contrato assinado em PDF.'); }
        if ($arq->getSize() > $cfg['max_kb'] * 1024) { throw new TerrenoException('O arquivo excede ' . ($cfg['max_kb'] / 1024) . ' MB.'); }
        return $this->tx(function ($desfazer) use ($empId, $cid, $data, $arq) {
            $this->empAcesso($empId);
            $db = $this->db();
            $c = $this->contrato($empId, $cid, true);
            if ($c->situacao !== 'AGUARDANDO_ASSINATURA') { throw new TerrenoException('O contrato não está aguardando assinaturas.'); }
            $pend = $db->table('com_contrato_assinaturas')->where('contrato_id', $cid)->where('situacao', '<>', 'ASSINADO')->get();
            if ($pend->isEmpty()) { throw new TerrenoException('Todas as assinaturas já foram registradas.'); }
            $data = $data ?: date('Y-m-d');
            if (!$this->dataValida($data) || $data > date('Y-m-d')) { throw new TerrenoException('A data da assinatura deve ser válida e não futura.'); }
            $hash = hash_file('sha256', $arq->getRealPath());
            $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/' . $empId . '/contratos/' . $c->id, bin2hex(random_bytes(10)) . '.pdf', 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $nome = mb_substr($this->nomeArquivo($arq), 0, 200);
            foreach ($pend as $a) {
                $db->table('com_contrato_assinaturas')->where('id', $a->id)->update(['situacao' => 'ASSINADO', 'assinado_em' => $data, 'nome_arquivo' => $nome, 'caminho' => $caminho, 'hash_sha256' => $hash, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()]);
            }
            $this->registrar($empId, 'CONTRATO ASSINADO IMPORTADO', null, ['partes' => $pend->pluck('nome')->all(), 'data' => $data, 'sha256' => $hash, 'arquivo' => $nome], null, null, null, 'CONTRATO', $cid);
            return $pend->count();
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
            if ($pend) { $erros[] = 'Assinaturas obrigatórias pendentes: ' . implode(', ', $pend) . '. [[corrigir:contrato:' . $cid . ']]'; }
            if ($this->hashContrato($cid) !== $c->hash_conteudo) { $erros[] = 'O conteúdo do contrato diverge do que foi enviado à assinatura.'; }
            $r = $db->table('com_reservas')->where('id', $c->reserva_id)->lockForUpdate()->first();
            if (!$r || $r->situacao !== 'APROVADA') { $erros[] = 'A reserva não está aprovada.'; }
            $p = $db->table('com_propostas')->where('id', $c->proposta_id)->first();
            if (!$p || app(ComPropostaService::class)->hashProposta((int) $p->id) !== $p->hash_conteudo) { $erros[] = 'A proposta diverge do que foi aprovado.'; }
            $soma = round((float) $db->table('com_contrato_parcelas')->where('contrato_id', $cid)->sum('valor'), 2);
            if (abs($soma - (float) $c->preco) > 0.004) { $erros[] = 'As parcelas (R$ ' . number_format($soma, 2, ',', '.') . ') não fecham com o preço do contrato. [[corrigir:pagamento:' . $cid . ']]'; }
            foreach (app(ComPermutaService::class)->pendenciasFluxo((int) $c->proposta_id) as $x) { $erros[] = $x . ' [[corrigir:permuta:' . $cid . ']]'; }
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
            // 5b. permuta no fluxo: entrada (receita) e saída (conta do bem), baixadas, e cadastro do bem — como a tela financeira da unidade
            $pmtFluxo = app(ComPermutaService::class)->lancarFluxoAtivacao($empId, $c, $e, (int) $principal, $desfazer);
            $db->table('com_reservas')->where('id', $r->id)->update(['situacao' => 'CONVERTIDA', 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
            if ($c->oportunidade_id && $op && $op->etapa !== 'GANHO') { app(ComCrmService::class)->moverEtapa($empId, (int) $c->oportunidade_id, 'GANHO', [], 'FLUXO:contrato'); }
            $db->table('com_contratos')->where('id', $cid)->update(['situacao' => 'ATIVO', 'ativado_em' => now(), 'ativado_por' => $this->usuario(), 'versao' => (int) $c->versao + 1, 'updated_at' => now()]);
            // 6. financeiro (Contas a Receber): uma parcela financeira por recebivel, na MESMA transacao. Se falhar, a ativacao inteira
            //    e desfeita (InnoDB pelo rollback; cliente e titulos do legado MyISAM pelas compensacoes registradas em $desfazer).
            $fin = app(FinReceberService::class)->espelharNaAtivacao($e, $cid);
            $this->registrar($empId, 'CONTRATO ATIVADO', ['situacao' => 'AGUARDANDO_ASSINATURA'], ['situacao' => 'ATIVO', 'recebiveis' => $ger, 'unidade' => 'VENDIDA', 'financeiro' => ['receber_id' => $fin['receber_id'], 'parcelas' => $fin['criadas']], 'permuta_fluxo' => $pmtFluxo], null, null, null, 'CONTRATO', $cid);
            $this->registrar($empId, 'EVENTO FINANCEIRO: RECEBÍVEIS GERADOS', null, $ger + ['preco' => (float) $c->preco], null, null, null, 'CONTRATO', $cid);
            return ['recebiveis' => $ger, 'permuta_fluxo' => $pmtFluxo];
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
        // leftJoin: o contrato gerado do cadastro antigo (origem LEGADO) não tem proposta nem reserva do funil
        $cs = $db->table('com_contratos as c')->join('emp_unidades as u', 'u.id', '=', 'c.unidade_id')->leftJoin('com_reservas as r', 'r.id', '=', 'c.reserva_id')->leftJoin('com_propostas as p', 'p.id', '=', 'c.proposta_id')->where('c.emp_id', $empId)->orderByDesc('c.id')
            ->get(['c.*', 'u.numero as unidade_numero', 'r.numero as reserva_numero', 'p.numero as proposta_numero']);
        $ids = $cs->pluck('id')->all() ?: [0];
        $pt = $db->table('com_contrato_partes as x')->join('com_leads as l', 'l.id', '=', 'x.lead_id')->whereIn('x.contrato_id', $ids)->get(['x.contrato_id', 'x.lead_id', 'x.papel', 'x.cli_cod', 'l.nome', 'l.cpf_cnpj'])->groupBy('contrato_id');
        $as = $db->table('com_contrato_assinaturas')->whereIn('contrato_id', $ids)->orderBy('id')->get(['id', 'contrato_id', 'lead_id', 'papel', 'nome', 'obrigatoria', 'situacao', 'assinado_em', 'nome_arquivo', 'hash_sha256'])->groupBy('contrato_id');
        $pa = $db->table('com_contrato_parcelas')->whereIn('contrato_id', $ids)->orderBy('ordem')->get()->groupBy('contrato_id');
        $vs = $db->table('com_contrato_versoes')->whereIn('contrato_id', $ids)->orderBy('versao')->get(['contrato_id', 'versao', 'tipo', 'hash_sha256', 'usuario', 'created_at'])->groupBy('contrato_id');
        $cm = $db->table('com_comissoes')->whereIn('contrato_id', $ids)->get()->keyBy('contrato_id');
        // NF-e ABI de cada contrato (situação no ambiente configurado); sem a tabela na base, fica vazio
        try { $nfe = app(\App\Services\Nfeabi\NfeAbiContrato::class)->situacoes($ids); } catch (\Throwable $e) { report($e); $nfe = []; }
        foreach ($cs as $c) { $c->nfe = $nfe[$c->id] ?? null; }
        // contrato gerado do cadastro antigo: a nota pode ter sido emitida pela reserva antiga (nfeabi_notas.id_reserva); vale ela, para não emitir de novo
        $leg = $cs->filter(function ($c) { return ($c->origem ?? '') === 'LEGADO' && !$c->nfe; });
        if ($leg->count() && $db->getSchemaBuilder()->hasTable('com_leg_contratos') && $db->getSchemaBuilder()->hasTable('nfeabi_notas')) {
            $porRes = $db->table('com_leg_contratos')->whereIn('contrato_id', $leg->pluck('id')->all())->pluck('contrato_id', 'reserva_id');
            $notas = $porRes->count() ? $db->table('nfeabi_notas')->whereIn('id_reserva', $porRes->keys()->all())->where('situacao', '<>', 'CANCELADA')->orderByDesc('id')->get(['id', 'id_reserva', 'situacao', 'serie', 'numero']) : collect();
            foreach ($notas as $n) { $c = $cs->firstWhere('id', $porRes[$n->id_reserva]); if ($c && !$c->nfe) { $c->nfe = ['id' => (int) $n->id, 'situacao' => $n->situacao, 'serie' => (int) $n->serie, 'numero' => (int) $n->numero, 'legado' => true]; } }
        }
        foreach ($cs as $c) { $c->partes = ($pt[$c->id] ?? collect())->values()->all(); $c->assinaturas = ($as[$c->id] ?? collect())->values()->all(); $c->parcelas = ($pa[$c->id] ?? collect())->values()->all(); $c->versoes = ($vs[$c->id] ?? collect())->values()->all(); $c->comissao = $cm[$c->id] ?? null; $c->quadro_resumo = $c->quadro_resumo ? json_decode($c->quadro_resumo, true) : null; }
        return $cs->all();
    }

    /** Prévia em PDF do texto ainda não salvo da minuta (marca d'água PRÉVIA). */
    public function minutaPreviaPdf(int $empId, int $cid, string $texto)
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $c = $this->contrato($empId, $cid);
        return \App\Support\PdfSaida::contrato(\App\Support\MinutaHtml::normalizar($texto), 'Prévia da minuta — ' . $c->numero, 'previa-minuta-' . $cid . '.pdf', true, []);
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
