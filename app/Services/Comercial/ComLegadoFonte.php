<?php

namespace App\Services\Comercial;

use App\Services\Integracao\FluxoPonte;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;

/**
 * Leitor do cadastro antigo de vendas (reservas, reservas_movimentacao, ca, cli): é o ÚNICO ponto do Comercial que toca nessas
 * tabelas, e só LÊ. Os títulos do financeiro (fluxo.id_reserva) vêm pela ponte financeira. Aqui moram as regras de tradução do
 * formato antigo: datas "0000-00-00" viram nulas, valores viram centavos, o status antigo vira a situação do módulo e a linha ganha
 * um hash (SHA-256) para o importador saber se ela mudou desde a última importação.
 */
class ComLegadoFonte
{
    const SITUACOES = ['Vendido' => 'VENDIDA', 'Disponivel' => 'DISPONIVEL', 'Reservado' => 'RESERVADA'];

    /** Colunas da linha antiga que ficam no JSON "extras" (não viraram coluna própria). */
    const EXTRAS = ['moeda_id', 'valor_cotacao', 'valor_convertido', 'entrega_moeda_id', 'entrega_acrescimo', 'arquiteto', 'arquiteto_contato', 'arquiteto_fone', 'designer', 'designer_contato', 'designer_fone', 'tipo_envio'];

    /** @var ConnectionInterface */
    private $db;

    private function __construct(ConnectionInterface $db)
    {
        $this->db = $db;
    }

    public static function de(ConnectionInterface $db): self
    {
        return new self($db);
    }

    private static function data($v): ?string
    {
        $v = trim((string) $v);
        return ($v === '' || strpos($v, '0000-00-00') === 0 || !preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) ? null : substr($v, 0, 10);
    }

    private static function dinheiro($v): ?float
    {
        return $v === null || $v === '' ? null : round((float) $v, 2);
    }

    /** Todas as unidades do cadastro antigo, já normalizadas (chave = reserva_id). */
    public function unidades(): Collection
    {
        $nomes = $this->db->table('cli')->whereIn('Cod', $this->db->table('reservas')->whereNotNull('cod_cli')->where('cod_cli', '>', 0)->distinct()->pluck('cod_cli')->all() ?: [0])->pluck('Razao', 'Cod');
        $out = collect();
        foreach ($this->db->table('reservas')->orderBy('Id')->get() as $r) {
            $extras = [];
            foreach (self::EXTRAS as $c) { $extras[$c] = $r->$c; }
            $extras = array_filter($extras, function ($v) { return $v !== null && $v !== '' && $v !== 0 && $v !== '0' && $v != 0.0; });
            ksort($extras);
            $n = [
                'reserva_id' => (int) $r->Id, 'grupo_id' => $r->grupo_id ? (int) $r->grupo_id : null, 'ca_cod' => (int) $r->centro_custo, 'numero' => mb_substr(trim((string) $r->no_apto), 0, 30),
                'descricao' => $r->Desc_apto !== null && trim((string) $r->Desc_apto) !== '' ? trim((string) $r->Desc_apto) : null, 'vagas' => max(0, (int) $r->no_vagas_garagem),
                'area_m2' => self::dinheiro($r->m2), 'area_total_m2' => self::dinheiro($r->m2_total), 'valor_negociado' => self::dinheiro($r->vl_negociado), 'valor_permuta' => self::dinheiro($r->vlrPermuta),
                'cubs' => $r->cubs === null ? null : round((float) $r->cubs, 4), 'data_base' => self::data($r->data_base), 'dt_reserva' => self::data($r->dt_reserva), 'entrega_data' => self::data($r->entrega_data),
                'comissao_valor' => self::dinheiro($r->Vlr_comissao), 'status_legado' => $r->Status !== null ? mb_substr(trim((string) $r->Status), 0, 30) : null,
                'situacao' => self::SITUACOES[trim((string) $r->Status)] ?? 'OUTRA', 'cli_cod' => $r->cod_cli && (int) $r->cod_cli > 0 ? (int) $r->cod_cli : null,
                'cliente_nome' => ($r->nome_cli !== null && trim((string) $r->nome_cli) !== '') ? mb_substr(trim((string) $r->nome_cli), 0, 255) : (isset($nomes[$r->cod_cli]) ? mb_substr(trim((string) $nomes[$r->cod_cli]), 0, 255) : null),
                'extras' => $extras ? json_encode($extras, JSON_UNESCAPED_UNICODE) : null, 'origem_atualizada_em' => $r->updated_at && strpos((string) $r->updated_at, '0000') !== 0 ? (string) $r->updated_at : null,
            ];
            $base = $n; unset($base['origem_atualizada_em']);
            $n['hash_origem'] = hash('sha256', json_encode($base, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
            $out[(int) $r->Id] = $n;
        }
        return $out;
    }

    /** Histórico de movimentação (id antigo => linha). Os que apontam para reserva inexistente vêm marcados em 'orfao'. */
    public function movimentos(array $reservaIds): Collection
    {
        $ids = array_flip($reservaIds); $out = collect();
        foreach ($this->db->table('reservas_movimentacao')->orderBy('Id')->get() as $m) {
            $out[(int) $m->Id] = ['mov_id' => (int) $m->Id, 'reserva_id' => (int) $m->id_reserva, 'orfao' => !isset($ids[(int) $m->id_reserva]), 'indicador' => $m->indicador !== null ? mb_substr((string) $m->indicador, 0, 255) : null,
                'cliente_nome' => $m->nome_cliente !== null ? mb_substr((string) $m->nome_cliente, 0, 255) : null, 'obs' => $m->obs, 'dt_movimento' => self::data($m->dt_movimento), 'dt_reserva' => self::data($m->dt_reserva),
                'status' => $m->status !== null ? mb_substr((string) $m->status, 0, 30) : null, 'usuario' => $m->usuario !== null ? mb_substr((string) $m->usuario, 0, 100) : null, 'origem_criado_em' => $m->created_at && strpos((string) $m->created_at, '0000') !== 0 ? (string) $m->created_at : null];
        }
        return $out;
    }

    /** Dados do centro de custo (nome, cidade, uf). */
    public function centros(array $caCods): Collection
    {
        return $caCods ? $this->db->table('ca')->whereIn('Cod', $caCods)->get(['Cod', 'Ca', 'cidade', 'uf', 'nome_obra'])->keyBy('Cod') : collect();
    }

    /** Títulos do financeiro ligados às reservas (pela ponte): fluxo_n => linha normalizada. */
    public function titulos(array $reservaIds): Collection
    {
        $out = collect();
        foreach (array_chunk($reservaIds, 400) as $lote) {
            foreach (FluxoPonte::de($this->db)->porReserva($lote, ['N', 'id_reserva', 'Dpl', 'Tipo', 'Valor', 'DataVenc', 'DataPagto', 'ValorPagto']) as $f) {
                $pago = $f->DataPagto && strpos((string) $f->DataPagto, '0000') !== 0;
                $out[(int) $f->N] = ['fluxo_n' => (int) $f->N, 'reserva_id' => (int) $f->id_reserva, 'doc' => $f->Dpl !== null ? mb_substr((string) $f->Dpl, 0, 30) : null, 'tipo' => $f->Tipo !== null ? mb_substr((string) $f->Tipo, 0, 10) : null,
                    'vencimento' => self::data($f->DataVenc), 'valor' => round((float) $f->Valor, 2), 'data_pagto' => $pago ? self::data($f->DataPagto) : null, 'valor_pago' => $pago && $f->ValorPagto !== null ? round((float) $f->ValorPagto, 2) : null, 'situacao' => $pago ? 'PAGA' : 'ABERTA'];
            }
        }
        return $out;
    }

    /** Totais por centro de custo direto no cadastro antigo (para a conferência independente da importação). */
    public function totaisPorCentro(): array
    {
        $r = [];
        foreach ($this->db->table('reservas')->selectRaw("centro_custo as ca, COUNT(*) as n, COALESCE(SUM(vl_negociado), 0) as vl, SUM(Status = 'Vendido') as vend")->groupBy('centro_custo')->get() as $x) {
            $r[(int) $x->ca] = ['unidades' => (int) $x->n, 'valor' => round((float) $x->vl, 2), 'vendidas' => (int) $x->vend];
        }
        return $r;
    }

    public function totalMovimentos(): int
    {
        return (int) $this->db->table('reservas_movimentacao')->count();
    }
}
