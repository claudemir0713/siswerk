<?php

namespace App\Services\Sinapi;

use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Base da automacao SINAPI. Diferente dos servicos de tela, NAO depende de sessao: a base (conexao da empresa) e passada
 * explicitamente, porque os jobs rodam na fila/scheduler. Cuida de estados, logs, execucoes e caminhos privados.
 */
abstract class SinapiBase
{
    /** Transicoes validas do ciclo de vida da publicacao. */
    const TRANSICOES = [
        'DETECTADA'             => ['DOWNLOAD_EM_ANDAMENTO', 'CANCELADA', 'ERRO'],
        'RETIFICACAO_DETECTADA' => ['DOWNLOAD_EM_ANDAMENTO', 'CANCELADA', 'ERRO'],
        'DOWNLOAD_EM_ANDAMENTO' => ['ARQUIVO_BAIXADO', 'CANCELADA', 'ERRO'],
        'ARQUIVO_BAIXADO'       => ['EM_VALIDACAO', 'CANCELADA', 'ERRO'],
        'EM_VALIDACAO'          => ['PREPARANDO', 'ARQUIVO_INVALIDO', 'CANCELADA', 'ERRO'],
        'PREPARANDO'            => ['AGUARDANDO_APROVACAO', 'ARQUIVO_INVALIDO', 'CANCELADA', 'ERRO'],
        'AGUARDANDO_APROVACAO'  => ['IMPORTANDO', 'CANCELADA', 'ERRO'],
        'IMPORTANDO'            => ['IMPORTADA', 'ERRO'],
        'IMPORTADA'             => ['PUBLICADA', 'ERRO'],
        'ERRO'                  => ['DETECTADA', 'RETIFICACAO_DETECTADA', 'ARQUIVO_BAIXADO', 'EM_VALIDACAO', 'AGUARDANDO_APROVACAO', 'IMPORTADA', 'CANCELADA'],
        'ARQUIVO_INVALIDO'      => ['CANCELADA'],
        'PUBLICADA'             => [],
        'CANCELADA'             => [],
    ];

    protected $base;

    public function __construct(?string $base = null)
    {
        $this->base = $base ?: (string) session('base');
    }

    public function base(): string
    {
        return $this->base;
    }

    protected function db()
    {
        return DB::connection($this->base);
    }

    protected function tx(callable $f)
    {
        return $this->db()->transaction($f);
    }

    public function pub(int $id, bool $lock = false)
    {
        $q = $this->db()->table('sinapi_publicacoes')->where('id', $id);
        $p = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$p) {
            throw new TerrenoException('Publicação SINAPI não encontrada.', 404);
        }
        return $p;
    }

    /** Usuario da acao: o logado (tela) ou "sistema" (job/scheduler). */
    protected function quem(): array
    {
        $u = Auth::user();
        if ($u) {
            return [(int) $u->id, (string) ($u->usuario ?? $u->name ?? 'usuário')];
        }
        return [null, 'sistema'];
    }

    public function log(?int $pubId, string $nivel, string $mensagem, $contexto = null): void
    {
        [$uid, $usr] = $this->quem();
        $ip = null;
        try {
            $ip = app()->runningInConsole() ? null : request()->ip();
        } catch (\Throwable $e) {
        }
        $this->db()->table('sinapi_logs')->insert([
            'publicacao_id' => $pubId, 'nivel' => $nivel, 'mensagem' => mb_substr($mensagem, 0, 500),
            'contexto' => $contexto === null ? null : json_encode($contexto, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'usuario_id' => $uid, 'usuario' => mb_substr($usr, 0, 100), 'ip' => $ip, 'created_at' => now(),
        ]);
    }

    /** Muda o estado respeitando as transicoes; registra no log. Re-entrada no mesmo estado e permitida (retry de job). */
    public function estado(int $id, string $novo, ?string $msg = null, array $extra = []): void
    {
        $p = $this->pub($id, true);
        if ($p->estado !== $novo && !in_array($novo, self::TRANSICOES[$p->estado] ?? [], true)) {
            throw new \RuntimeException('Transição inválida de ' . $p->estado . ' para ' . $novo . '.');
        }
        $this->db()->table('sinapi_publicacoes')->where('id', $id)->update($extra + ['estado' => $novo, 'updated_at' => now()]);
        $this->log($id, $novo === 'ERRO' || $novo === 'ARQUIVO_INVALIDO' ? 'ERRO' : 'INFO', ($msg ?: 'Estado: ' . (config('sinapi.estados')[$novo] ?? $novo)) . ' [' . $novo . ']');
    }

    public function cfg(string $chave, $padrao = null)
    {
        $v = $this->db()->table('sinapi_config')->where('chave', $chave)->value('valor');
        return $v === null ? $padrao : $v;
    }

    public function limiteVariacao(): float
    {
        return (float) str_replace(',', '.', (string) $this->cfg('limite_variacao_pct', config('sinapi.comparacao.limite_variacao_pct')));
    }

    public function maxBytes(): int
    {
        return (int) $this->cfg('max_mb', config('sinapi.download.max_mb')) * 1024 * 1024;
    }

    // ------------------------------------------------------------------ armazenamento privado (storage/app/sinapi/{base}/{competencia}/R{rev}/{sub})
    public function dirRel($p, string $sub): string
    {
        return 'sinapi/' . $this->base . '/' . $p->competencia . '/R' . (int) $p->revisao . '/' . $sub;
    }

    public function dirAbs($p, string $sub): string
    {
        $d = storage_path('app/' . $this->dirRel($p, $sub));
        if (!is_dir($d)) {
            mkdir($d, 0775, true);
        }
        return $d;
    }

    public function abs(string $rel): string
    {
        return storage_path('app/' . ltrim($rel, '/\\'));
    }

    // ------------------------------------------------------------------ execucoes (monitoramento)
    public function iniciarExecucao(?int $pubId, string $job, int $tentativa = 1): int
    {
        return (int) $this->db()->table('sinapi_execucoes')->insertGetId([
            'publicacao_id' => $pubId, 'job' => $job, 'fila' => config('sinapi.fila.nome'), 'estado' => 'EXECUTANDO', 'tentativa' => $tentativa,
            'progresso' => 0, 'inicio' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function progresso(?int $execId, ?int $pubId, int $pct): void
    {
        $pct = max(0, min(100, $pct));
        if ($execId) {
            $this->db()->table('sinapi_execucoes')->where('id', $execId)->update(['progresso' => $pct, 'updated_at' => now()]);
        }
        if ($pubId) {
            $this->db()->table('sinapi_publicacoes')->where('id', $pubId)->update(['progresso' => $pct]);
        }
    }

    public function finalizarExecucao(?int $execId, bool $ok, ?string $msg = null): void
    {
        if ($execId) {
            $this->db()->table('sinapi_execucoes')->where('id', $execId)->update(['estado' => $ok ? 'SUCESSO' : 'FALHA', 'progresso' => $ok ? 100 : DB::raw('progresso'), 'mensagem' => $msg ? mb_substr($msg, 0, 2000) : null, 'fim' => now(), 'updated_at' => now()]);
        }
    }

    public function resumo($p): array
    {
        return $p->resumo ? (array) json_decode($p->resumo, true) : [];
    }

    public function salvarResumo(int $id, array $novo): void
    {
        $p = $this->pub($id);
        $r = array_replace_recursive($this->resumo($p), $novo);
        $this->db()->table('sinapi_publicacoes')->where('id', $id)->update(['resumo' => json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)]);
    }

    public static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'í' => 'i', 'ï' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);
        return trim(preg_replace('/[^a-z0-9]+/', '_', $s), '_');
    }

    public static function numero($v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $v = trim(str_replace(['R$', ' ', "\xC2\xA0"], '', (string) $v));
        if ($v === '' || $v === '-') {
            return null;
        }
        if (strpos($v, ',') !== false) {
            $v = str_replace(',', '.', str_replace('.', '', $v));
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $v)) {
            $v = str_replace('.', '', $v);
        }
        return is_numeric($v) ? (float) $v : null;
    }
}
