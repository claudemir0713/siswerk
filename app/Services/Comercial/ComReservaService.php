<?php

namespace App\Services\Comercial;

use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Reservas. Nascem de proposta aprovada (revalidada na hora) ou de autorização específica. A unidade é bloqueada pela
 * única porta de mudança de situação (ComUnidadeService::transicao: transação, FOR UPDATE e versão), de modo que duas
 * reservas ativas da mesma unidade são impossíveis. Reservas nunca são excluídas; vencidas são liberadas pelo comando
 * comercial:liberar-reservas, exceto quando há sinal recebido, análise aprovada ou bloqueio de liberação (decisão manual).
 */
class ComReservaService extends ComBase
{
    private function reserva(int $empId, int $rid, bool $lock = false)
    {
        $q = $this->db()->table('com_reservas')->where('id', $rid)->where('emp_id', $empId);
        $r = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$r) { throw new TerrenoException('Reserva não encontrada.', 404); }
        return $r;
    }

    private function viva($r): void
    {
        if (!in_array($r->situacao, config('comercial.reservas_vivas'), true)) {
            throw new TerrenoException('A reserva ' . $r->numero . ' está ' . mb_strtolower(config('comercial.situacoes_reserva')[$r->situacao]) . ' e não aceita esta operação.');
        }
    }

    private function numero(int $empId): string
    {
        $n = (int) $this->db()->table('com_reservas')->where('emp_id', $empId)->count() + 1;
        do { $num = 'RSV-' . $empId . '-' . str_pad((string) $n++, 5, '0', STR_PAD_LEFT); } while ($this->db()->table('com_reservas')->where('numero', $num)->exists());
        return $num;
    }

    public function criar(int $empId, array $in): int
    {
        $this->exigir('reservar');
        $cfg = config('comercial');
        $porProposta = !empty($in['proposta_id']);
        if (!$porProposta) { $this->exigir('autorizar_reserva'); }
        $venc = (string) ($in['vencimento'] ?? '');
        $venc = $venc === '' ? date('Y-m-d H:i:s', strtotime('+' . $cfg['reserva_horas_padrao'] . ' hours')) : str_replace('T', ' ', $venc);
        if (strlen($venc) === 16) { $venc .= ':00'; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $venc) || !$this->dataValida(substr($venc, 0, 10)) || strtotime($venc) <= time()) { throw new TerrenoException('O vencimento da reserva deve ser uma data e hora futuras.'); }
        return $this->tx(function () use ($empId, $in, $porProposta, $venc, $cfg) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            $db = $this->db();
            $prop = null; $uid = (int) ($in['unidade_id'] ?? 0); $lead = !empty($in['lead_id']) ? (int) $in['lead_id'] : null; $sinal = ($in['sinal_previsto'] ?? '') === '' ? null : $this->num($in['sinal_previsto']);
            if ($porProposta) {
                $prop = $db->table('com_propostas')->where('id', (int) $in['proposta_id'])->where('emp_id', $empId)->lockForUpdate()->first();
                if (!$prop) { throw new TerrenoException('Proposta não encontrada.', 404); }
                $b = app(ComPropostaService::class)->revalidar($empId, (int) $prop->id);
                if ($b) { throw new TerrenoException(array_merge(['A proposta não pode ser convertida em reserva:'], $b)); }
                $uid = (int) $prop->unidade_id; $sinal = $sinal ?? (float) $prop->sinal_valor;
                $lead = (int) $db->table('com_proposta_participantes')->where('proposta_id', $prop->id)->where('papel', 'COMPRADOR')->value('lead_id');
            } else {
                $just = trim((string) ($in['autorizacao'] ?? ''));
                if (mb_strlen($just) < 10) { throw new TerrenoException('Reserva sem proposta aprovada exige a justificativa da autorização (mínimo de 10 caracteres).'); }
                if (!$uid || !$db->table('emp_unidades')->where('id', $uid)->where('emp_id', $empId)->exists()) { throw new TerrenoException('Selecione a unidade.'); }
                if (!$lead || !$db->table('com_leads')->where('id', $lead)->exists()) { throw new TerrenoException('Selecione o comprador (lead do CRM).'); }
            }
            if ($sinal !== null && $sinal < 0) { throw new TerrenoException('O sinal não pode ser negativo.'); }
            if ($db->table('com_reservas')->where('unidade_id', $uid)->whereIn('situacao', $cfg['reservas_vivas'])->exists()) { throw new TerrenoException('A unidade já possui uma reserva ativa.', 409); }
            $num = $this->numero($empId);
            // bloqueio concorrente: revalida disponibilidade, preço, tabela e liberação sob FOR UPDATE
            app(ComUnidadeService::class)->transicao($empId, $uid, 'RESERVADA', 'Reserva ' . $num, 'FLUXO:reserva', ['DISPONIVEL', 'EM_PROPOSTA'], isset($in['unidade_versao']) ? (int) $in['unidade_versao'] : null);
            $id = (int) $db->table('com_reservas')->insertGetId(['numero' => $num, 'emp_id' => $empId, 'unidade_id' => $uid, 'proposta_id' => $prop ? $prop->id : null, 'tabela_id' => $prop ? $prop->tabela_id : null, 'oportunidade_id' => $prop ? $prop->oportunidade_id : (!empty($in['oportunidade_id']) ? (int) $in['oportunidade_id'] : null),
                'lead_id' => $lead, 'situacao' => 'ATIVA', 'origem' => $prop ? 'PROPOSTA' : 'AUTORIZACAO', 'autorizacao' => $prop ? null : trim($in['autorizacao']), 'autorizada_por_id' => $prop ? null : auth()->id(), 'corretor' => $this->txt($in['corretor'] ?? '', 100),
                'inicio' => now(), 'vencimento' => $venc, 'sinal_previsto' => (float) $sinal, 'observacoes' => $this->txt($in['observacoes'] ?? '', 4000), 'versao' => 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            foreach (array_keys($cfg['documentos_reserva']) as $tp) { $db->table('com_reserva_documentos')->insert(['reserva_id' => $id, 'tipo' => $tp, 'situacao' => 'PENDENTE', 'created_at' => now(), 'updated_at' => now()]); }
            // outras propostas abertas da mesma unidade ficam sem efeito
            $outras = $db->table('com_propostas')->where('unidade_id', $uid)->whereIn('situacao', ['CALCULADA', 'ENVIADA', 'EM_APROVACAO', 'APROVADA'])->when($prop, function ($q) use ($prop) { $q->where('id', '<>', $prop->id); })->get();
            foreach ($outras as $o) {
                $db->table('com_aprovacoes')->where('entidade', 'PROPOSTA')->where('entidade_id', $o->id)->where('situacao', 'PENDENTE')->update(['situacao' => 'CANCELADA', 'updated_at' => now()]);
                $db->table('com_propostas')->where('id', $o->id)->update(['situacao' => 'CANCELADA', 'motivo' => 'Unidade reservada (' . $num . ')', 'versao' => (int) $o->versao + 1, 'updated_at' => now()]);
                $this->registrar($empId, 'PROPOSTA CANCELADA POR RESERVA', ['situacao' => $o->situacao], null, 'Unidade reservada (' . $num . ')', null, null, 'PROPOSTA', (int) $o->id, 'FLUXO:reserva');
            }
            if ($prop) { $db->table('com_propostas')->where('id', $prop->id)->update(['situacao' => 'CONVERTIDA', 'versao' => (int) $prop->versao + 1, 'updated_at' => now()]); }
            $op = $db->table('com_reservas')->where('id', $id)->value('oportunidade_id');
            if ($op) { $o = $db->table('com_oportunidades')->where('id', $op)->first(); if ($o && !in_array($o->etapa, ['RESERVA', 'CONTRATO', 'GANHO'], true)) { app(ComCrmService::class)->moverEtapa($empId, (int) $op, 'RESERVA', [], 'FLUXO:reserva'); } }
            $this->registrar($empId, 'RESERVA CRIADA', null, ['numero' => $num, 'unidade_id' => $uid, 'proposta_id' => $prop ? (int) $prop->id : null, 'vencimento' => $venc, 'origem' => $prop ? 'PROPOSTA' : 'AUTORIZACAO'], $prop ? null : trim($in['autorizacao']), null, null, 'RESERVA', $id);
            return $id;
        });
    }

    public function registrarSinal(int $empId, int $rid, array $in): int
    {
        $this->exigir('reservar');
        return $this->tx(function () use ($empId, $rid, $in) {
            $this->empAcesso($empId);
            $r = $this->reserva($empId, $rid, true);
            $this->viva($r);
            $valor = $this->num($in['valor'] ?? 0); $data = (string) ($in['data_recebimento'] ?? date('Y-m-d')); $forma = (string) ($in['forma'] ?? '');
            $erros = [];
            if ($valor <= 0) { $erros[] = 'Informe o valor do sinal.'; }
            if (!$this->dataValida($data) || $data > date('Y-m-d')) { $erros[] = 'A data de recebimento deve ser válida e não futura.'; }
            if (!isset(config('comercial.formas_sinal')[$forma])) { $erros[] = 'Informe a forma de recebimento.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $id = (int) $this->db()->table('com_reserva_sinais')->insertGetId(['reserva_id' => $rid, 'valor' => round($valor, 2), 'data_recebimento' => $data, 'forma' => $forma, 'documento' => $this->txt($in['documento'] ?? '', 60), 'observacao' => $this->txt($in['observacao'] ?? '', 255), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
            $total = round((float) $this->db()->table('com_reserva_sinais')->where('reserva_id', $rid)->sum('valor'), 2);
            $this->db()->table('com_reservas')->where('id', $rid)->update(['sinal_recebido' => $total, 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'SINAL RECEBIDO', ['sinal_recebido' => (float) $r->sinal_recebido], ['valor' => round($valor, 2), 'total' => $total, 'forma' => $forma], null, null, null, 'RESERVA', $rid);
            return $id;
        });
    }

    public function anexarDocumento(int $empId, int $rid, string $tipo, UploadedFile $arq): void
    {
        $this->exigir('reservar');
        $cfg = config('comercial');
        if (!isset($cfg['documentos_reserva'][$tipo])) { throw new TerrenoException('Tipo de documento inválido.'); }
        $ext = strtolower($arq->getClientOriginalExtension());
        if (!$arq->isValid() || !in_array($ext, $cfg['anexo_reserva']['extensoes'], true)) { throw new TerrenoException('Arquivo inválido. Extensões aceitas: ' . implode(', ', $cfg['anexo_reserva']['extensoes']) . '.'); }
        if ($arq->getSize() > $cfg['anexo_reserva']['max_kb'] * 1024) { throw new TerrenoException('O arquivo excede ' . ($cfg['anexo_reserva']['max_kb'] / 1024) . ' MB.'); }
        $this->tx(function ($desfazer) use ($empId, $rid, $tipo, $arq, $ext) {
            $this->empAcesso($empId);
            $r = $this->reserva($empId, $rid, true);
            $this->viva($r);
            $hash = hash_file('sha256', $arq->getRealPath());
            $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/' . $empId . '/reservas/' . $rid, bin2hex(random_bytes(10)) . '.' . $ext, 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $ant = $this->db()->table('com_reserva_documentos')->where('reserva_id', $rid)->where('tipo', $tipo)->first();
            $dados = ['situacao' => 'RECEBIDO', 'nome_arquivo' => mb_substr($this->nomeArquivo($arq), 0, 200), 'caminho' => $caminho, 'hash_sha256' => $hash, 'tamanho' => (int) $arq->getSize(), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()];
            if ($ant) { $this->db()->table('com_reserva_documentos')->where('id', $ant->id)->update($dados); }
            else { $this->db()->table('com_reserva_documentos')->insert($dados + ['reserva_id' => $rid, 'tipo' => $tipo, 'created_at' => now()]); }
            $this->registrar($empId, 'DOCUMENTO DA RESERVA ANEXADO', $ant && $ant->hash_sha256 ? ['sha256_anterior' => $ant->hash_sha256] : null, ['tipo' => $tipo, 'sha256' => $hash, 'arquivo' => $dados['nome_arquivo']], null, null, null, 'RESERVA', $rid);
        });
    }

    public function documento(int $empId, int $docId)
    {
        $this->exigir('visualizar');
        $this->empAcesso($empId);
        $d = $this->db()->table('com_reserva_documentos as d')->join('com_reservas as r', 'r.id', '=', 'd.reserva_id')->where('d.id', $docId)->where('r.emp_id', $empId)->first(['d.*']);
        if (!$d || !$d->caminho || !Storage::disk('local')->exists($d->caminho)) { throw new TerrenoException('Documento não encontrado.', 404); }
        return $d;
    }

    public function prorrogar(int $empId, int $rid, ?string $novo, ?string $just): void
    {
        $this->exigir('reservar');
        $this->tx(function () use ($empId, $rid, $novo, $just) {
            $this->empAcesso($empId);
            $r = $this->reserva($empId, $rid, true);
            $this->viva($r);
            $novo = str_replace('T', ' ', (string) $novo); if (strlen($novo) === 16) { $novo .= ':00'; }
            if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $novo) || strtotime($novo) === false) { throw new TerrenoException('Informe o novo vencimento.'); }
            if (strtotime($novo) <= max(strtotime($r->vencimento), time())) { throw new TerrenoException('O novo vencimento deve ser posterior ao atual e ao momento presente.'); }
            if (!$just || mb_strlen(trim($just)) < 10) { throw new TerrenoException('A prorrogação exige justificativa (mínimo de 10 caracteres).'); }
            if ((int) $r->prorrogacoes >= config('comercial.reserva_prorrogacoes_max') && !ComPermissao::pode('analisar_reserva')) { throw new TerrenoException('O limite de ' . config('comercial.reserva_prorrogacoes_max') . ' prorrogações foi atingido. Peça a quem tem permissão de análise.'); }
            $this->db()->table('com_reserva_prorrogacoes')->insert(['reserva_id' => $rid, 'vencimento_anterior' => $r->vencimento, 'vencimento_novo' => $novo, 'justificativa' => trim($just), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
            $this->db()->table('com_reservas')->where('id', $rid)->update(['vencimento' => $novo, 'prorrogacoes' => (int) $r->prorrogacoes + 1, 'vencida_pendente' => 0, 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'RESERVA PRORROGADA', ['vencimento' => $r->vencimento], ['vencimento' => $novo], trim($just), null, null, 'RESERVA', $rid);
        });
    }

    public function iniciarAnalise(int $empId, int $rid): void
    {
        $this->exigir('reservar');
        $this->tx(function () use ($empId, $rid) {
            $this->empAcesso($empId);
            $r = $this->reserva($empId, $rid, true);
            if ($r->situacao !== 'ATIVA') { throw new TerrenoException('Só reservas ativas entram em análise cadastral.'); }
            $this->db()->table('com_reservas')->where('id', $rid)->update(['situacao' => 'EM_ANALISE', 'analise' => 'PENDENTE', 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'RESERVA EM ANÁLISE CADASTRAL', ['situacao' => 'ATIVA'], ['situacao' => 'EM_ANALISE'], null, null, null, 'RESERVA', $rid);
        });
    }

    public function decidirAnalise(int $empId, int $rid, string $decisao, ?string $obs): void
    {
        $this->exigir('analisar_reserva');
        $this->tx(function () use ($empId, $rid, $decisao, $obs) {
            $this->empAcesso($empId);
            $r = $this->reserva($empId, $rid, true);
            if ($r->situacao !== 'EM_ANALISE') { throw new TerrenoException('A reserva não está em análise cadastral.'); }
            if (!in_array($decisao, ['aprovar', 'reprovar'], true)) { throw new TerrenoException('Decisão inválida.'); }
            $obs = trim((string) $obs); $obsAud = $obs;
            if (mb_strlen($obs) < 10) { throw new TerrenoException('Registre o parecer da análise (mínimo de 10 caracteres).'); }
            if ($decisao === 'aprovar') {
                $falt = $this->db()->table('com_reserva_documentos')->where('reserva_id', $rid)->where('situacao', '<>', 'RECEBIDO')->pluck('tipo')->all();
                // Só avisa (a tela já mostrou o aviso): documentos pendentes não impedem a aprovação, mas ficam registrados na auditoria.
                if ($falt) { $obsAud = $obs . ' [Aprovada com documentos pendentes: ' . implode('; ', array_map(function ($t) { return config('comercial.documentos_reserva')[$t] ?? $t; }, $falt)) . ']'; }
            }
            $apr = $decisao === 'aprovar';
            $this->db()->table('com_reservas')->where('id', $rid)->update(['situacao' => $apr ? 'APROVADA' : 'ATIVA', 'analise' => $apr ? 'APROVADA' : 'REPROVADA', 'analise_obs' => $obs, 'analise_por_id' => auth()->id(), 'analise_em' => now(), 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, $apr ? 'ANÁLISE CADASTRAL APROVADA' : 'ANÁLISE CADASTRAL REPROVADA', ['situacao' => 'EM_ANALISE'], ['situacao' => $apr ? 'APROVADA' : 'ATIVA'], $obsAud, null, null, 'RESERVA', $rid);
        });
    }

    public function bloquearLiberacao(int $empId, int $rid, bool $bloquear, ?string $motivo): void
    {
        $this->exigir('analisar_reserva');
        $this->tx(function () use ($empId, $rid, $bloquear, $motivo) {
            $this->empAcesso($empId);
            $r = $this->reserva($empId, $rid, true);
            $this->viva($r);
            if ($bloquear && (!$motivo || mb_strlen(trim($motivo)) < 10)) { throw new TerrenoException('Informe o motivo da exceção (mínimo de 10 caracteres).'); }
            $this->db()->table('com_reservas')->where('id', $rid)->update(['bloqueia_liberacao' => $bloquear ? 1 : 0, 'bloqueia_motivo' => $bloquear ? trim($motivo) : null, 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, $bloquear ? 'RESERVA: LIBERAÇÃO AUTOMÁTICA BLOQUEADA' : 'RESERVA: LIBERAÇÃO AUTOMÁTICA RESTABELECIDA', null, null, $motivo ? trim($motivo) : null, null, null, 'RESERVA', $rid);
        });
    }

    public function cancelar(int $empId, int $rid, ?string $motivo, ?string $destino): void
    {
        $this->exigir('reservar');
        $this->tx(function () use ($empId, $rid, $motivo, $destino) {
            $this->empAcesso($empId);
            $r = $this->reserva($empId, $rid, true);
            $this->viva($r);
            if (!$motivo || mb_strlen(trim($motivo)) < 10) { throw new TerrenoException('Informe o motivo do cancelamento (mínimo de 10 caracteres).'); }
            if ((float) $r->sinal_recebido > 0 && !isset(config('comercial.destinos_sinal')[(string) $destino])) { throw new TerrenoException('Há sinal recebido (R$ ' . number_format((float) $r->sinal_recebido, 2, ',', '.') . '): informe o destino do sinal.'); }
            $this->db()->table('com_reservas')->where('id', $rid)->update(['situacao' => 'CANCELADA', 'motivo' => trim($motivo), 'sinal_destino' => (float) $r->sinal_recebido > 0 ? $destino : null, 'vencida_pendente' => 0, 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
            $this->liberarUnidade($empId, $r);
            $this->registrar($empId, 'RESERVA CANCELADA', ['situacao' => $r->situacao], ['sinal_destino' => $destino], trim($motivo), null, null, 'RESERVA', $rid);
        });
    }

    private function liberarUnidade(int $empId, $r, string $origem = 'FLUXO:reserva'): void
    {
        $l = $this->db()->table('com_unidades')->where('unidade_id', $r->unidade_id)->first();
        if ($l && $l->situacao === 'RESERVADA') { app(ComUnidadeService::class)->transicao($empId, (int) $r->unidade_id, 'DISPONIVEL', 'Reserva ' . $r->numero . ' encerrada', $origem, ['RESERVADA']); }
    }

    /** Libera reservas vencidas. Com sinal recebido, análise aprovada ou exceção, apenas sinaliza para decisão manual. */
    public function liberarVencidas(?int $empId = null, string $origem = 'JOB'): array
    {
        $db = $this->db(); $lib = 0; $pend = 0;
        $q = $db->table('com_reservas')->whereIn('situacao', config('comercial.reservas_vivas'))->where('vencimento', '<', date('Y-m-d H:i:s'));
        if ($empId) { $q->where('emp_id', $empId); }
        foreach ($q->get() as $r0) {
            try {
                $this->tx(function () use ($r0, $origem, &$lib, &$pend) {
                    $r = $this->db()->table('com_reservas')->where('id', $r0->id)->lockForUpdate()->first();
                    if (!in_array($r->situacao, config('comercial.reservas_vivas'), true) || $r->vencimento >= date('Y-m-d H:i:s')) { return; }
                    if ((float) $r->sinal_recebido > 0 || $r->analise === 'APROVADA' || $r->bloqueia_liberacao) {
                        if (!$r->vencida_pendente) {
                            $this->db()->table('com_reservas')->where('id', $r->id)->update(['vencida_pendente' => 1, 'updated_at' => now()]);
                            $motivo = (float) $r->sinal_recebido > 0 ? 'sinal recebido' : ($r->analise === 'APROVADA' ? 'análise cadastral aprovada' : 'exceção registrada');
                            $this->registrar((int) $r->emp_id, 'RESERVA VENCIDA: DECISÃO MANUAL NECESSÁRIA', null, ['motivo' => $motivo], null, null, null, 'RESERVA', (int) $r->id, $origem);
                        }
                        $pend++; return;
                    }
                    $this->db()->table('com_reservas')->where('id', $r->id)->update(['situacao' => 'VENCIDA', 'motivo' => 'Vencida sem sinal, análise aprovada ou exceção', 'versao' => (int) $r->versao + 1, 'updated_at' => now()]);
                    $this->liberarUnidade((int) $r->emp_id, $r, 'FLUXO:reserva');
                    $this->registrar((int) $r->emp_id, 'RESERVA VENCIDA E LIBERADA', ['vencimento' => $r->vencimento], null, null, null, null, 'RESERVA', (int) $r->id, $origem);
                    $lib++;
                });
            } catch (\Throwable $e) { report($e); }
        }
        return ['liberadas' => $lib, 'pendentes' => $pend];
    }

    public function listar(int $empId): array
    {
        $this->liberarVencidas($empId, 'JOB');
        $db = $this->db();
        $rs = $db->table('com_reservas as r')->join('emp_unidades as u', 'u.id', '=', 'r.unidade_id')->leftJoin('com_leads as l', 'l.id', '=', 'r.lead_id')->leftJoin('com_propostas as p', 'p.id', '=', 'r.proposta_id')->where('r.emp_id', $empId)->orderByDesc('r.id')->limit(300)
            ->get(['r.*', 'u.numero as unidade_numero', 'l.nome as comprador', 'p.numero as proposta_numero', 'p.preco_proposto']);
        $ids = $rs->pluck('id')->all() ?: [0];
        $doc = $db->table('com_reserva_documentos')->whereIn('reserva_id', $ids)->get(['id', 'reserva_id', 'tipo', 'situacao', 'nome_arquivo', 'hash_sha256', 'tamanho', 'usuario', 'updated_at'])->groupBy('reserva_id');
        $sin = $db->table('com_reserva_sinais')->whereIn('reserva_id', $ids)->orderBy('id')->get()->groupBy('reserva_id');
        $pro = $db->table('com_reserva_prorrogacoes')->whereIn('reserva_id', $ids)->orderBy('id')->get()->groupBy('reserva_id');
        foreach ($rs as $r) { $r->documentos = ($doc[$r->id] ?? collect())->values()->all(); $r->sinais = ($sin[$r->id] ?? collect())->values()->all(); $r->prorrogacoes_lista = ($pro[$r->id] ?? collect())->values()->all(); }
        return $rs->all();
    }
}
