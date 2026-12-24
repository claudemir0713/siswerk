<?php

namespace App\Services\Terreno;

use App\Support\BaseEmpresa;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Base dos servicos do modulo: conexao da empresa, usuario, historico (auditoria) e transacao com compensacao. */
abstract class TerrenoBase
{
    protected function db()
    {
        $base = (string) session('base');
        if (!BaseEmpresa::valida($base)) {
            throw new TerrenoException('Empresa não selecionada.', 403);
        }
        return DB::connection($base);
    }

    protected function usuario(): ?string
    {
        return Auth::user()->usuario ?? (Auth::user()->name ?? null);
    }

    protected function exigir(string $acao): void
    {
        TerrenoPermissao::exigir($acao);
    }

    /** Aceita 1234.56 ou "1.234,56". */
    protected function num($v): float
    {
        // "54.400" digitado sem virgula e milhar brasileiro (a tela sempre envia "54.400,00"); decimais vindos do banco tem 2 casas
        if (is_string($v) && preg_match('/^-?\d{1,3}(\.\d{3})+$/', trim($v))) {
            return (float) str_replace('.', '', trim($v));
        }
        if (is_numeric($v)) {
            return (float) $v;
        }
        $t = preg_replace('/[^0-9,.\-]/', '', (string) $v);
        if (strpos($t, ',') !== false) {
            $t = str_replace(',', '.', str_replace('.', '', $t));
        } elseif (substr_count($t, '.') > 1) {
            $t = str_replace('.', '', $t);   // 2.950.000
        }
        return is_numeric($t) ? (float) $t : 0.0;
    }

    protected function centavos($v): int
    {
        return (int) round($this->num($v) * 100);
    }

    protected function dataValida($v): bool
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return false;
        }
        [$a, $m, $d] = array_map('intval', explode('-', $v));
        return checkdate($m, $d, $a);
    }

    protected function txt($v, int $max): ?string
    {
        $v = trim((string) $v);
        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    protected function opp(int $id, bool $lock = false)
    {
        $q = $this->db()->table('terreno_oportunidades')->where('id', $id);
        $o = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$o) {
            throw new TerrenoException('Oportunidade não encontrada.', 404);
        }
        return $o;
    }

    protected function exigirAtiva($o): void
    {
        if ($o->status !== 'ATIVA') {
            $nome = ['CONCLUIDA' => 'concluída', 'RECUSADA' => 'recusada', 'CANCELADA' => 'cancelada'][$o->status] ?? 'encerrada';
            throw new TerrenoException('A oportunidade está ' . $nome . ' e não aceita alterações.');
        }
    }

    protected function exigirEtapa($o, array $etapas, ?string $msg = null): void
    {
        if (!in_array($o->etapa, $etapas, true)) {
            $nomes = array_map(function ($e) { return config('terreno.etapas')[$e]; }, $etapas);
            throw new TerrenoException($msg ?: 'Ação disponível apenas na(s) etapa(s): ' . implode(', ', $nomes) . '.');
        }
    }

    /** Auditoria: etapa, decisao, responsavel, data (created_at), justificativa, usuario e IP. */
    public function registrar(int $oppId, string $acao, $anterior = null, $novo = null, ?string $justificativa = null, ?string $etapaAnt = null, ?string $etapaNova = null): int
    {
        return (int) $this->db()->table('terreno_historicos')->insertGetId([
            'oportunidade_id'  => $oppId,
            'acao'             => $acao,
            'etapa_anterior'   => $etapaAnt,
            'etapa_nova'       => $etapaNova,
            'dados_anteriores' => $anterior === null ? null : json_encode($anterior, JSON_UNESCAPED_UNICODE),
            'dados_novos'      => $novo === null ? null : json_encode($novo, JSON_UNESCAPED_UNICODE),
            'justificativa'    => $justificativa,
            'usuario_id'       => Auth::id(),
            'usuario'          => $this->usuario(),
            'ip'               => request()->ip(),
        ]);
    }

    /** Diferenca campo a campo entre o registro atual e o novo (so o que mudou). */
    protected function diff($antes, array $novo): array
    {
        $a = [];
        $n = [];
        foreach ($novo as $k => $v) {
            $o = $antes->$k ?? null;
            if ((string) $o !== (string) $v) {
                $a[$k] = $o;
                $n[$k] = $v;
            }
        }
        return [$a, $n];
    }

    /**
     * Transacao nas tabelas InnoDB do modulo. O que vai para tabela legada MyISAM (fluxo, ca) nao tem rollback:
     * registre o desfazer com $desfazer(function () {...}); em caso de erro eles rodam em ordem inversa.
     */
    protected function tx(callable $f)
    {
        $db = $this->db();
        $desfazer = [];
        try {
            $db->beginTransaction();
            $r = $f(function (callable $d) use (&$desfazer) { $desfazer[] = $d; });
            $db->commit();
            return $r;
        } catch (\Throwable $e) {
            try {
                $db->rollBack();
            } catch (\Throwable $ignorar) {
            }
            foreach (array_reverse($desfazer) as $d) {
                try {
                    $d();
                } catch (\Throwable $ignorar) {
                }
            }
            if ($e instanceof TerrenoException) {
                throw $e;
            }
            report($e);
            throw new TerrenoException('Não foi possível concluir a operação; nada foi gravado. Tente novamente.', 500);
        }
    }

    protected function brl($v): string
    {
        return 'R$ ' . number_format((float) $v, 2, ',', '.');
    }
}
