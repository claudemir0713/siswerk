<?php

namespace App\Services\Sinapi;

use App\Services\Terreno\TerrenoException;

/**
 * Importacao definitiva (staging -> orc_sinapi_*) em UMA transacao, e publicacao da competencia.
 * Idempotente: se a publicacao ja tem importacao concluida, nao duplica. Preserva todas as competencias e revisoes anteriores:
 * as linhas novas entram com revisao propria e publicada = 0 ate a publicacao. Nao recalcula nem altera orcamentos existentes.
 */
class SinapiImportacaoService extends SinapiBase
{
    public function importar(int $pubId, ?callable $progresso = null): array
    {
        $p = $this->pub($pubId);
        $db = $this->db();
        if (!$p->aprovada_em) {
            throw new TerrenoException('A importação exige a aprovação humana da competência.');
        }
        $ja = $db->table('orc_sinapi_importacoes')->where('publicacao_id', $pubId)->count();
        if ($ja > 0) {
            // importacao anterior concluida (a transacao e atomica): nada a duplicar
            $this->log($pubId, 'INFO', 'Importação já realizada anteriormente; nada foi duplicado.');
            return ['ja_importada' => true, 'importacoes' => $ja];
        }
        $regimes = array_filter(explode(',', (string) $p->regimes));
        if (!$regimes) {
            throw new TerrenoException('A publicação não tem regimes preparados.');
        }
        $uf = $p->uf ?: config('sinapi.uf');
        $res = $this->tx(function () use ($p, $pubId, $db, $regimes, $uf, $progresso) {
            $total = 0;
            $i = 0;
            foreach ($regimes as $reg) {
                foreach (['INSUMO', 'COMPOSICAO', 'COEFICIENTE'] as $tipo) {
                    $coef = $tipo === 'COEFICIENTE';
                    $q = $coef ? $db->table('sinapi_stg_coef') : $db->table('sinapi_stg_itens');
                    $esperado = (int) $q->where(['publicacao_id' => $pubId, 'regime' => $reg] + ($coef ? [] : ['tipo' => $tipo]))->count();
                    if ($esperado === 0) {
                        continue;
                    }
                    if ($db->table('orc_sinapi_importacoes')->where(['competencia' => $p->competencia, 'uf' => $uf, 'regime' => $reg, 'tipo_arquivo' => $tipo, 'revisao' => $p->revisao])->exists()) {
                        throw new TerrenoException('Já existe importação de ' . $tipo . ' para ' . $p->competencia . '/' . $uf . '/' . $reg . ' R' . $p->revisao . ' (base imutável).');
                    }
                    [$uid, $usr] = $this->quem();
                    $iid = (int) $db->table('orc_sinapi_importacoes')->insertGetId([
                        'competencia' => $p->competencia, 'uf' => $uf, 'regime' => $reg, 'tipo_arquivo' => $tipo, 'arquivo' => mb_substr((string) ($p->arquivo_nome ?: 'automacao'), 0, 200),
                        'caminho' => (string) $p->caminho_original, 'hash_sha256' => (string) $p->hash_sha256, 'linhas' => $esperado, 'rejeitadas' => 0,
                        'usuario_id' => $p->usuario_id ?: $uid, 'usuario' => mb_substr((string) ($p->usuario ?: $usr), 0, 100), 'ip' => null, 'created_at' => now(),
                        'revisao' => $p->revisao, 'publicada' => 0, 'publicacao_id' => $pubId,
                    ]);
                    if ($coef) {
                        $sel = $db->table('sinapi_stg_coef')->where(['publicacao_id' => $pubId, 'regime' => $reg])
                            ->selectRaw('?, ?, ?, ?, ?, comp_codigo, item_tipo, item_codigo, coeficiente', [$iid, $p->competencia, $uf, $reg, $p->revisao]);
                        $db->table('orc_sinapi_coef')->insertUsing(['importacao_id', 'competencia', 'uf', 'regime', 'revisao', 'comp_codigo', 'item_tipo', 'item_codigo', 'coeficiente'], $sel);
                        $gravado = (int) $db->table('orc_sinapi_coef')->where('importacao_id', $iid)->count();
                    } else {
                        $sel = $db->table('sinapi_stg_itens')->where(['publicacao_id' => $pubId, 'regime' => $reg, 'tipo' => $tipo])
                            ->selectRaw('?, ?, ?, ?, ?, tipo, codigo, descricao, unidade, classe, preco', [$iid, $p->competencia, $uf, $reg, $p->revisao]);
                        $db->table('orc_sinapi_itens')->insertUsing(['importacao_id', 'competencia', 'uf', 'regime', 'revisao', 'tipo', 'codigo', 'descricao', 'unidade', 'classe', 'preco'], $sel);
                        $gravado = (int) $db->table('orc_sinapi_itens')->where('importacao_id', $iid)->count();
                    }
                    if ($gravado !== $esperado) {
                        throw new \RuntimeException('Reconciliação falhou em ' . $reg . '/' . $tipo . ': staging ' . $esperado . ' × importado ' . $gravado . '. A transação foi desfeita.');
                    }
                    $total += $gravado;
                    $i++;
                    if ($progresso) { $progresso(min(95, 10 + $i * 12)); }
                }
            }
            return ['linhas' => $total];
        });
        $db->table('sinapi_publicacoes')->where('id', $pubId)->update(['importada_em' => now()]);
        $pp = $this->pub($pubId);
        $dir = $this->dirAbs($pp, 'resumo');
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'importacao.json', json_encode(['publicacao' => $pubId, 'competencia' => $pp->competencia, 'revisao' => (int) $pp->revisao, 'hash' => $pp->hash_sha256, 'regimes' => $regimes, 'linhas' => $res['linhas'], 'em' => date('c')], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->salvarResumo($pubId, ['importacao' => ['linhas' => $res['linhas'], 'em' => date('c')]]);
        return $res + ['ja_importada' => false];
    }

    /** Libera a competencia para NOVOS orcamentos. Orcamentos existentes continuam presos a competencia/regime/revisao ja usados. */
    public function publicar(int $pubId): array
    {
        $p = $this->pub($pubId);
        $db = $this->db();
        $imps = $db->table('orc_sinapi_importacoes')->where('publicacao_id', $pubId)->get();
        if ($imps->isEmpty()) {
            throw new TerrenoException('A competência ainda não foi importada.');
        }
        foreach ($imps as $im) {
            $n = $im->tipo_arquivo === 'COEFICIENTE' ? $db->table('orc_sinapi_coef')->where('importacao_id', $im->id)->count() : $db->table('orc_sinapi_itens')->where('importacao_id', $im->id)->count();
            if ((int) $n !== (int) $im->linhas) {
                throw new TerrenoException('Importação ' . $im->regime . '/' . $im->tipo_arquivo . ' inconsistente (' . $n . ' de ' . $im->linhas . '). Publicação bloqueada.');
            }
        }
        $this->tx(function () use ($pubId, $db) {
            $db->table('orc_sinapi_importacoes')->where('publicacao_id', $pubId)->update(['publicada' => 1]);
            $db->table('sinapi_publicacoes')->where('id', $pubId)->update(['publicada_em' => now(), 'progresso' => 100]);
        });
        return ['importacoes' => $imps->count()];
    }

    /** Revisao vigente (a mais recente publicada) da competencia, para novos orcamentos. */
    public static function revisaoVigente($db, string $competencia, string $uf, string $regime): ?int
    {
        $r = $db->table('orc_sinapi_importacoes')->where(['competencia' => $competencia, 'uf' => $uf, 'regime' => $regime, 'publicada' => 1])->max('revisao');
        return $r === null ? null : (int) $r;
    }
}
