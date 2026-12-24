<?php

namespace App\Services\Sinapi;

use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;

/**
 * Orquestra o ciclo da publicacao SINAPI: deteccao (nova competencia ou retificacao), download, aprovacao humana, cancelamento,
 * reprocessamento de falhas e importacao manual (mesmas validacoes do automatico). As etapas pesadas rodam nos jobs da fila "sinapi".
 */
class SinapiPublicacaoService extends SinapiBase
{
    const ENTRADA = [
        'baixar'    => ['DETECTADA', 'RETIFICACAO_DETECTADA', 'DOWNLOAD_EM_ANDAMENTO'],
        'validar'   => ['ARQUIVO_BAIXADO', 'EM_VALIDACAO'],
        'preparar'  => ['EM_VALIDACAO', 'PREPARANDO'],
        'importar'  => ['AGUARDANDO_APROVACAO', 'IMPORTANDO'],
        'publicar'  => ['IMPORTADA'],
    ];
    // etapa que falhou -> estado a restaurar para reprocessar somente ela
    const REPROCESSO = ['baixar' => 'DETECTADA', 'validar' => 'ARQUIVO_BAIXADO', 'preparar' => 'EM_VALIDACAO', 'importar' => 'AGUARDANDO_APROVACAO', 'publicar' => 'IMPORTADA'];
    const JOB_DA_ETAPA = ['baixar' => 'SinapiBaixarArquivoJob', 'validar' => 'SinapiValidarArquivoJob', 'preparar' => 'SinapiPrepararImportacaoJob', 'importar' => 'SinapiImportarDadosJob', 'publicar' => 'SinapiPublicarCompetenciaJob'];

    public function despachar(string $job, ?int $pubId = null, array $extra = []): void
    {
        $cls = 'App\\Jobs\\Sinapi\\' . $job;
        dispatch(new $cls($this->base, $pubId, $extra));
    }

    private function fonte(): SinapiFonteInterface
    {
        return app(config('sinapi.fonte_classe'));
    }

    // ------------------------------------------------------------------ 1-2. verificar publicacao e detectar
    /** @return array ids das publicacoes criadas */
    public function detectar(?int $execId = null): array
    {
        $db = $this->db();
        $lista = $this->fonte()->listar();
        if (!$lista) {
            $this->log(null, 'WARN', 'A fonte oficial não listou nenhum arquivo mensal. Confira SINAPI_FONTE_MODO e a categoria em config/sinapi.php ou use "Colar link do ZIP" com o endereço do ZIP em XLSX.');
            return [];
        }
        $ativas = ['CANCELADA', 'ARQUIVO_INVALIDO'];
        $maxPub = $db->table('sinapi_publicacoes')->whereNotIn('estado', $ativas)->max('competencia');
        $maxLeg = $db->table('orc_sinapi_importacoes')->where('uf', config('sinapi.uf'))->max('competencia');
        $maxConhecida = max((string) $maxPub, (string) $maxLeg);
        $novas = [];
        foreach ($lista as $l) {
            if ($maxConhecida === '' || $l['competencia'] > $maxConhecida) {
                $novas[] = $l;
            }
        }
        if ($maxConhecida === '' && $novas) {
            $novas = [end($novas)];                    // instalacao nova: apenas a competencia mais recente, nunca o historico inteiro
        }
        $novas = array_slice($novas, 0, 3);
        $criadas = [];
        foreach ($novas as $l) {
            $id = $this->registrarDeteccao($l, false, null);
            if ($id) {
                $criadas[] = $id;
            }
        }
        // retificacao: arquivo remoto das 3 competencias mais recentes mudou desde a ultima vez
        $recentes = array_slice($lista, -3);
        foreach ($recentes as $l) {
            if (in_array($l['competencia'], array_column($novas, 'competencia'), true)) {
                continue;
            }
            $atual = $db->table('sinapi_publicacoes')->where('competencia', $l['competencia'])->whereNotIn('estado', $ativas)->orderByDesc('revisao')->first();
            if (!$atual) {
                continue;
            }
            $sig = $l['assinatura'] ?? $this->fonte()->assinatura($l['url']);      // a lista da CAIXA ja traz data de modificacao + tamanho
            $guard = $this->resumo($atual)['assinatura'] ?? null;
            if ($sig === null) {
                continue;
            }
            if ($guard === null) {
                $this->salvarResumo((int) $atual->id, ['assinatura' => $sig]);
                continue;
            }
            if ($sig !== $guard) {
                $id = $this->registrarDeteccao($l, true, $sig);
                if ($id) {
                    $criadas[] = $id;
                    $this->salvarResumo((int) $atual->id, ['assinatura' => $sig]);
                }
            }
        }
        if (!$criadas) {
            $this->log(null, 'INFO', 'Verificação concluída: nenhuma publicação nova ou retificação (' . count($lista) . ' arquivo(s) listado(s); última competência conhecida ' . ($maxConhecida ?: '—') . ').');
        }
        return $criadas;
    }

    /** Cria a publicacao (ou a revisao, se retificacao) e dispara o download. Idempotente por (competencia, revisao). */
    private function registrarDeteccao(array $l, bool $retificacao, ?string $assinatura): ?int
    {
        $db = $this->db();
        $id = $this->tx(function () use ($db, $l, $retificacao, $assinatura) {
            $max = $db->table('sinapi_publicacoes')->where('competencia', $l['competencia'])->lockForUpdate()->max('revisao');
            if ($max !== null && !$retificacao) {
                return null;                                      // ja detectada: nao duplica
            }
            $rev = $max === null ? 0 : (int) $max + 1;
            $ant = $max === null ? null : $db->table('sinapi_publicacoes')->where(['competencia' => $l['competencia'], 'revisao' => $max])->value('id');
            return (int) $db->table('sinapi_publicacoes')->insertGetId([
                'competencia' => $l['competencia'], 'revisao' => $rev, 'revisao_de_id' => $ant, 'estado' => $rev > 0 ? 'RETIFICACAO_DETECTADA' : 'DETECTADA', 'retificacao' => $rev > 0 ? 1 : 0,
                'origem' => 'AUTOMATICA', 'arquivo_nome' => $l['nome'], 'url_origem' => $l['url'], 'uf' => config('sinapi.uf'),
                'resumo' => $assinatura ? json_encode(['assinatura' => $assinatura]) : null, 'detectada_em' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        if (!$id) {
            return null;
        }
        $p = $this->pub($id);
        $this->log($id, 'OK', ($p->retificacao ? 'Retificação' : 'Publicação') . ' ' . $l['competencia'] . ($p->revisao ? ' R' . $p->revisao : '') . ' detectada: ' . $l['nome'], ['url' => $l['url']]);
        $this->despachar('SinapiBaixarArquivoJob', $id);
        return $id;
    }

    // ------------------------------------------------------------------ 3. baixar
    public function baixar(int $pubId, ?callable $progresso = null): bool
    {
        $p = $this->pub($pubId);
        $this->estado($pubId, 'DOWNLOAD_EM_ANDAMENTO', 'Download iniciado.');
        $dir = $this->dirAbs($p, 'original');
        $r = $this->fonte()->baixar((string) $p->url_origem, $dir . DIRECTORY_SEPARATOR . 'original.bin', (int) config('sinapi.download.timeout', 300), $this->maxBytes());
        $nome = preg_replace('/[^A-Za-z0-9._-]/', '_', $r['nome'] ?: 'sinapi.zip');
        $final = $dir . DIRECTORY_SEPARATOR . $nome;
        if ($final !== $dir . DIRECTORY_SEPARATOR . 'original.bin') {
            @unlink($final);
            rename($dir . DIRECTORY_SEPARATOR . 'original.bin', $final);
        }
        // mesmo hash de outra publicacao da competencia = nada mudou (idempotencia)
        $igual = $this->db()->table('sinapi_publicacoes')->where('competencia', $p->competencia)->where('id', '<>', $pubId)
            ->where('hash_sha256', $r['sha256'])->whereNotIn('estado', ['CANCELADA', 'ARQUIVO_INVALIDO', 'ERRO'])->first();
        if ($igual) {
            @unlink($final);
            $this->estado($pubId, 'CANCELADA', 'Cancelada: o arquivo tem o mesmo SHA-256 da revisão R' . $igual->revisao . '. Nada mudou.', ['hash_sha256' => $r['sha256'], 'tamanho' => $r['tamanho']]);
            return false;
        }
        $this->estado($pubId, 'ARQUIVO_BAIXADO', 'Download concluído: ' . round($r['tamanho'] / 1048576, 1) . ' MB, SHA-256 ' . substr($r['sha256'], 0, 12) . '…', [
            'tamanho' => $r['tamanho'], 'mime' => $r['mime'], 'hash_sha256' => $r['sha256'], 'arquivo_nome' => $nome, 'caminho_original' => $this->dirRel($p, 'original') . '/' . $nome, 'baixada_em' => now(),
        ]);
        return true;
    }

    // ------------------------------------------------------------------ colar o link do ZIP (a lista da CAIXA e montada por JavaScript, sem links no HTML)
    /**
     * O usuario copia o link do ZIP (XLSX) no site da CAIXA e cola no painel. O link e validado (HTTPS + dominio permitido) e o arquivo segue
     * o mesmo fluxo do automatico: baixar -> validar -> preparar -> aprovacao. Competencia ja existente vira retificacao; o hash decide se mudou.
     */
    public function importarPorLink(string $url, string $competencia = ''): int
    {
        $url = trim($url);
        $fonte = $this->fonte();
        if (!method_exists($fonte, 'urlPermitida') || !$fonte->urlPermitida($url)) {
            throw new TerrenoException('Informe um link HTTPS de um domínio permitido (' . implode(', ', (array) config('sinapi.fonte.dominios')) . ').');
        }
        $nome = rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));
        $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        if (!in_array($ext, (array) config('sinapi.fonte.extensoes'), true)) {
            throw new TerrenoException('O link deve apontar para um arquivo .zip ou .xlsx do SINAPI.');
        }
        if (preg_match('/pdf|csv/i', $nome)) {
            throw new TerrenoException('Este link parece ser do arquivo em PDF. Use o ZIP do relatório em formato XLSX.');
        }
        $comp = trim($competencia) !== '' ? trim($competencia) : (string) (new SinapiArquivoCaixaService())->competenciaDoNome($nome);
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $comp)) {
            throw new TerrenoException('Não foi possível identificar a competência pelo nome do arquivo. Informe a competência no formato AAAA-MM.');
        }
        $db = $this->db();
        $id = $this->tx(function () use ($db, $comp, $url, $nome) {
            $max = $db->table('sinapi_publicacoes')->where('competencia', $comp)->lockForUpdate()->max('revisao');
            $emCurso = $db->table('sinapi_publicacoes')->where('competencia', $comp)->whereNotIn('estado', ['PUBLICADA', 'CANCELADA', 'ARQUIVO_INVALIDO', 'ERRO'])->first();
            if ($emCurso) {
                throw new TerrenoException('Já existe uma publicação de ' . $comp . ' em andamento (' . (config('sinapi.estados')[$emCurso->estado] ?? $emCurso->estado) . '). Conclua ou cancele antes de enviar outro link.');
            }
            $rev = $max === null ? 0 : (int) $max + 1;
            if ($max === null && $db->table('orc_sinapi_importacoes')->where(['competencia' => $comp, 'uf' => config('sinapi.uf')])->exists()) {
                $rev = (int) $db->table('orc_sinapi_importacoes')->where(['competencia' => $comp, 'uf' => config('sinapi.uf')])->max('revisao') + 1;
            }
            [$uid, $usr] = $this->quem();
            return (int) $db->table('sinapi_publicacoes')->insertGetId([
                'competencia' => $comp, 'revisao' => $rev, 'revisao_de_id' => $max === null ? null : $db->table('sinapi_publicacoes')->where(['competencia' => $comp, 'revisao' => $max])->value('id'),
                'estado' => $rev > 0 ? 'RETIFICACAO_DETECTADA' : 'DETECTADA', 'retificacao' => $rev > 0 ? 1 : 0, 'origem' => 'LINK', 'arquivo_nome' => mb_substr($nome, 0, 200),
                'url_origem' => mb_substr($url, 0, 500), 'uf' => config('sinapi.uf'), 'detectada_em' => now(), 'usuario_id' => $uid, 'usuario' => mb_substr($usr, 0, 100), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        $this->log($id, 'OK', 'Link do arquivo informado para ' . $comp . ': ' . $nome, ['url' => $url]);
        $this->despachar('SinapiBaixarArquivoJob', $id);
        return $id;
    }

    // ------------------------------------------------------------------ importacao manual (mesmas validacoes)
    public function importarManual(UploadedFile $arq, string $competencia): int
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $competencia)) {
            throw new TerrenoException('Informe a competência no formato AAAA-MM.');
        }
        $ext = strtolower($arq->getClientOriginalExtension());
        if (!$arq->isValid() || !in_array($ext, (array) config('sinapi.upload.extensoes'), true)) {
            throw new TerrenoException('Arquivo inválido. Envie o ZIP ou XLSX oficial do SINAPI.');
        }
        if ($arq->getSize() > $this->maxBytes()) {
            throw new TerrenoException('O arquivo excede o limite de ' . round($this->maxBytes() / 1048576) . ' MB.');
        }
        $hash = hash_file('sha256', $arq->getRealPath());
        $db = $this->db();
        $id = $this->tx(function () use ($db, $competencia, $hash, $arq, $ext) {
            $iguais = $db->table('sinapi_publicacoes')->where('competencia', $competencia)->where('hash_sha256', $hash)->whereNotIn('estado', ['CANCELADA', 'ARQUIVO_INVALIDO', 'ERRO'])->first();
            if ($iguais) {
                throw new TerrenoException('Este arquivo já foi registrado para ' . $competencia . ' (revisão R' . $iguais->revisao . '). Nada foi duplicado.');
            }
            $max = $db->table('sinapi_publicacoes')->where('competencia', $competencia)->lockForUpdate()->max('revisao');
            $rev = $max === null ? 0 : (int) $max + 1;
            $leg = $db->table('orc_sinapi_importacoes')->where(['competencia' => $competencia, 'uf' => config('sinapi.uf')])->exists();
            if ($max === null && $leg) {
                $rev = (int) $db->table('orc_sinapi_importacoes')->where(['competencia' => $competencia, 'uf' => config('sinapi.uf')])->max('revisao') + 1;
            }
            [$uid, $usr] = $this->quem();
            return (int) $db->table('sinapi_publicacoes')->insertGetId([
                'competencia' => $competencia, 'revisao' => $rev, 'revisao_de_id' => $max === null ? null : $db->table('sinapi_publicacoes')->where(['competencia' => $competencia, 'revisao' => $max])->value('id'),
                'estado' => 'ARQUIVO_BAIXADO', 'retificacao' => $rev > 0 ? 1 : 0, 'origem' => 'MANUAL', 'arquivo_nome' => mb_substr(preg_replace('/[^A-Za-z0-9._-]/', '_', $arq->getClientOriginalName()), 0, 200),
                'tamanho' => $arq->getSize(), 'hash_sha256' => $hash, 'uf' => config('sinapi.uf'), 'detectada_em' => now(), 'baixada_em' => now(), 'usuario_id' => $uid, 'usuario' => mb_substr($usr, 0, 100), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        $p = $this->pub($id);
        $dir = $this->dirAbs($p, 'original');
        $nome = $p->arquivo_nome ?: ('manual.' . $ext);
        $arq->move($dir, $nome);
        $this->db()->table('sinapi_publicacoes')->where('id', $id)->update(['caminho_original' => $this->dirRel($p, 'original') . '/' . $nome]);
        $this->log($id, 'OK', 'Importação manual de contingência registrada (' . $competencia . ($p->revisao ? ' R' . $p->revisao : '') . '): ' . $nome . ', SHA-256 ' . substr($hash, 0, 12) . '…');
        $this->despachar('SinapiValidarArquivoJob', $id);
        return $id;
    }

    // ------------------------------------------------------------------ aprovacao humana
    public function aprovar(int $pubId, string $justificativa, bool $ciente): void
    {
        $justificativa = trim($justificativa);
        $this->tx(function () use ($pubId, $justificativa, $ciente) {
            $p = $this->pub($pubId, true);
            if ($p->estado !== 'AGUARDANDO_APROVACAO') {
                throw new TerrenoException('A competência não está aguardando aprovação (situação atual: ' . (config('sinapi.estados')[$p->estado] ?? $p->estado) . ').');
            }
            $r = $this->resumo($p);
            $alertas = (int) ($r['comparacao']['variacoes_alerta'] ?? 0);
            $erros = [];
            if ($alertas > 0 && !$ciente) {
                $erros[] = 'Confirme a ciência sobre ' . $alertas . ' variação(ões) acima de ' . ($r['comparacao']['limite_variacao_pct'] ?? '20') . '%.';
            }
            if (($p->retificacao || $alertas > 0) && mb_strlen($justificativa) < 10) {
                $erros[] = 'Informe a justificativa da aprovação (mínimo de 10 caracteres)' . ($p->retificacao ? ' — esta é uma retificação.' : '.');
            }
            if ($erros) {
                throw new TerrenoException($erros);
            }
            [$uid, $usr] = $this->quem();
            $this->db()->table('sinapi_aprovacoes')->insert(['publicacao_id' => $pubId, 'decisao' => 'APROVADA', 'usuario_id' => $uid, 'usuario' => mb_substr($usr, 0, 100), 'justificativa' => $justificativa ?: null,
                'hash_sha256' => $p->hash_sha256, 'ciencia_variacoes' => $ciente ? 1 : 0, 'variacoes_alerta' => $alertas, 'ip' => request()->ip(), 'created_at' => now()]);
            $this->db()->table('sinapi_publicacoes')->where('id', $pubId)->update(['aprovada_em' => now(), 'updated_at' => now()]);
            $this->log($pubId, 'OK', 'Aprovada por ' . $usr . ($justificativa ? ': ' . $justificativa : '.'), ['hash' => $p->hash_sha256, 'variacoes_alerta' => $alertas]);
        });
        $this->despachar('SinapiImportarDadosJob', $pubId);
    }

    public function cancelar(int $pubId, string $justificativa): void
    {
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 10) {
            throw new TerrenoException('Informe a justificativa do cancelamento (mínimo de 10 caracteres).');
        }
        $this->tx(function () use ($pubId, $justificativa) {
            $p = $this->pub($pubId, true);
            if (!in_array('CANCELADA', self::TRANSICOES[$p->estado] ?? [], true) || in_array($p->estado, ['IMPORTANDO', 'IMPORTADA'], true)) {
                throw new TerrenoException('Esta publicação não pode ser cancelada na situação atual (' . (config('sinapi.estados')[$p->estado] ?? $p->estado) . ').');
            }
            [$uid, $usr] = $this->quem();
            $this->db()->table('sinapi_aprovacoes')->insert(['publicacao_id' => $pubId, 'decisao' => 'CANCELADA', 'usuario_id' => $uid, 'usuario' => mb_substr($usr, 0, 100), 'justificativa' => $justificativa, 'hash_sha256' => $p->hash_sha256, 'ip' => request()->ip(), 'created_at' => now()]);
            $this->estado($pubId, 'CANCELADA', 'Cancelada por ' . $usr . ': ' . $justificativa);
            $this->db()->table('sinapi_stg_itens')->where('publicacao_id', $pubId)->delete();
            $this->db()->table('sinapi_stg_coef')->where('publicacao_id', $pubId)->delete();
        });
    }

    // ------------------------------------------------------------------ excluir o processo todo (registros + arquivos)
    /** Motivo que impede a exclusao (null = pode excluir): execucao recente em andamento ou orcamentos usando esta competencia/revisao. */
    public function motivoBloqueioExclusao($p): ?string
    {
        $rodando = in_array($p->estado, ['DETECTADA', 'RETIFICACAO_DETECTADA', 'DOWNLOAD_EM_ANDAMENTO', 'ARQUIVO_BAIXADO', 'EM_VALIDACAO', 'PREPARANDO', 'IMPORTANDO', 'IMPORTADA'], true) && $p->estado !== 'IMPORTADA';
        if ($rodando && $p->updated_at && strtotime((string) $p->updated_at) > time() - 900) {
            return 'O processo ainda está em execução (atividade nos últimos 15 minutos). Aguarde terminar ou cancele.';
        }
        try {
            $db = $this->db();
            if ($db->getSchemaBuilder()->hasTable('orc_orcamentos')) {
                $q = $db->table('orc_orcamentos')->where('competencia', $p->competencia)->where('sinapi_revisao', (int) $p->revisao);
                $n = (int) $q->count();
                if ($n > 0) {
                    return 'Existem ' . $n . ' orçamento(s) usando a competência ' . $p->competencia . ' revisão ' . (int) $p->revisao . '. Exclua ou migre esses orçamentos antes.';
                }
            }
        } catch (\Throwable $e) {
            return 'Não foi possível verificar se há orçamentos usando esta competência.';
        }
        return null;
    }

    public function podeExcluir($p): bool
    {
        return $this->motivoBloqueioExclusao($p) === null;
    }

    public function excluir(int $pubId, string $justificativa): void
    {
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 10) {
            throw new TerrenoException('Informe a justificativa da exclusão (mínimo de 10 caracteres).');
        }
        $p = $this->pub($pubId);
        if ($motivo = $this->motivoBloqueioExclusao($p)) {
            throw new TerrenoException('Este processo não pode ser excluído. ' . $motivo);
        }
        $this->tx(function () use ($pubId) {
            // dados ja importados na base (publicada ou nao) saem junto: itens e coeficientes das importacoes desta publicacao
            $ids = $this->db()->table('orc_sinapi_importacoes')->where('publicacao_id', $pubId)->pluck('id')->all();
            if ($ids) {
                $this->db()->table('orc_sinapi_itens')->whereIn('importacao_id', $ids)->delete();
                $this->db()->table('orc_sinapi_coef')->whereIn('importacao_id', $ids)->delete();
                $this->db()->table('orc_sinapi_importacoes')->whereIn('id', $ids)->delete();
            }
            foreach (['sinapi_stg_itens', 'sinapi_stg_coef', 'sinapi_diferencas', 'sinapi_validacoes', 'sinapi_aprovacoes', 'sinapi_execucoes', 'sinapi_logs'] as $t) {
                $this->db()->table($t)->where('publicacao_id', $pubId)->delete();
            }
            $this->db()->table('sinapi_publicacoes')->where('id', $pubId)->delete();
        });
        $dir = rtrim(storage_path('app/' . $this->dirRel($p, '')), '/\\');
        if (is_dir($dir)) {
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
        }
        $this->log(null, 'WARN', 'Processo excluído: ' . $p->competencia . ($p->revisao ? ' R' . $p->revisao : '') . ' (era ' . $p->estado . '). Justificativa: ' . $justificativa);
    }

    // ------------------------------------------------------------------ reprocessar somente falhas
    public function reprocessar(int $pubId): void
    {
        $etapa = null;
        $this->tx(function () use ($pubId, &$etapa) {
            $p = $this->pub($pubId, true);
            if ($p->estado !== 'ERRO') {
                throw new TerrenoException('Somente publicações com erro podem ser reprocessadas.');
            }
            $etapa = $this->resumo($p)['falha_etapa'] ?? null;
            if (!$etapa || !isset(self::REPROCESSO[$etapa])) {
                throw new TerrenoException('Não foi possível identificar a etapa que falhou.');
            }
            $entrada = self::REPROCESSO[$etapa];
            if ($etapa === 'baixar' && $p->retificacao) {
                $entrada = 'RETIFICACAO_DETECTADA';
            }
            $this->estado($pubId, $entrada, 'Reprocessamento da etapa "' . $etapa . '" solicitado.', ['erro' => null, 'tentativa' => 0]);
            $this->salvarResumo($pubId, ['falha_etapa' => null]);
        });
        $this->despachar(self::JOB_DA_ETAPA[$etapa], $pubId);
    }

    /** Chamado pelos jobs quando esgotam as tentativas. */
    public function falhar(int $pubId, string $etapa, string $mensagem): void
    {
        $db = $this->db();
        $p = $db->table('sinapi_publicacoes')->where('id', $pubId)->first();
        if (!$p || in_array($p->estado, ['CANCELADA', 'PUBLICADA', 'ARQUIVO_INVALIDO'], true)) {
            return;
        }
        $db->table('sinapi_publicacoes')->where('id', $pubId)->update(['estado' => 'ERRO', 'erro' => mb_substr($mensagem, 0, 2000), 'updated_at' => now()]);
        $this->salvarResumo($pubId, ['falha_etapa' => $etapa]);
        $this->log($pubId, 'ERRO', 'Falha na etapa "' . $etapa . '": ' . $mensagem);
        (new SinapiNotificador($this->base))->avisar('SINAPI: erro na competência ' . $p->competencia, 'Falha na etapa "' . $etapa . '": ' . $mensagem);
    }

    // ------------------------------------------------------------------ painel
    public function proximaVerificacao(): array
    {
        $h = (string) config('sinapi.agenda.horario', '06:20');
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $h)) {
            $h = '06:20';
        }
        $alvo = strtotime(date('Y-m-d') . ' ' . $h . ':00');
        if ($alvo <= time()) {
            $alvo = strtotime('+1 day', $alvo);
        }
        $min = (int) floor(($alvo - time()) / 60);
        return ['horario' => $h, 'em' => date('d/m/Y H:i', $alvo), 'faltam' => intdiv($min, 60) . 'h ' . ($min % 60) . 'min', 'ativo' => (bool) config('sinapi.agenda.ativo')];
    }

    public function painel(?int $pubId = null): array
    {
        $db = $this->db();
        $ativa = $pubId ? $db->table('sinapi_publicacoes')->where('id', $pubId)->first()
            : ($db->table('sinapi_publicacoes')->whereNotIn('estado', ['CANCELADA'])->orderByDesc('id')->first());
        $publicada = $db->table('sinapi_publicacoes')->where('estado', 'PUBLICADA')->orderByDesc('competencia')->orderByDesc('revisao')->first();
        $leg = $publicada ? null : $db->table('orc_sinapi_importacoes')->where('publicada', 1)->orderByDesc('competencia')->orderByDesc('revisao')->first();
        $ultimoArq = $db->table('sinapi_publicacoes')->whereNotNull('tamanho')->orderByDesc('id')->first();
        $resumoAtiva = $ativa ? $this->resumo($ativa) : [];
        $lista = $db->table('sinapi_publicacoes')->orderByDesc('competencia')->orderByDesc('revisao')->limit(60)->get();
        $exec = $ativa ? $db->table('sinapi_execucoes')->where('publicacao_id', $ativa->id)->orderBy('id')->get() : collect();
        $jobs = [];
        foreach ($exec as $e) {
            $jobs[$e->job] = $e;
        }
        $ver = $db->table('sinapi_execucoes')->where('job', 'SinapiVerificarPublicacaoJob')->orderByDesc('id')->first();
        if ($ver) {
            $jobs[$ver->job] = $ver;                       // a verificacao nao pertence a uma publicacao
        }
        // fila real: jobs parados indicam worker desligado (a tabela jobs fica na conexao padrao)
        $fila = ['pendentes' => 0, 'parado_seg' => 0];
        if (config('sinapi.fila.conexao') !== null && config('queue.connections.' . config('sinapi.fila.conexao') . '.driver') === 'database') {
            try {
                $q = \Illuminate\Support\Facades\DB::connection(config('database.default'))->table('jobs')->where('queue', config('sinapi.fila.nome'));
                $fila['pendentes'] = (int) (clone $q)->count();
                $ant = (clone $q)->min('created_at');
                $fila['parado_seg'] = $ant ? max(0, time() - (int) $ant) : 0;
            } catch (\Throwable $e) {
                $fila['erro'] = 'Tabela jobs indisponível.';
            }
        }
        return [
            'fila' => $fila,
            'kpis' => [
                'publicada' => $publicada ? ['competencia' => $publicada->competencia, 'revisao' => (int) $publicada->revisao, 'regimes' => $publicada->regimes] : ($leg ? ['competencia' => $leg->competencia, 'revisao' => (int) $leg->revisao, 'regimes' => $leg->regime, 'manual' => true] : null),
                'proxima' => $this->proximaVerificacao(),
                'ultimo_arquivo' => $ultimoArq ? ['tamanho' => (int) $ultimoArq->tamanho, 'hash' => substr((string) $ultimoArq->hash_sha256, 0, 12), 'nome' => $ultimoArq->arquivo_nome] : null,
                'pendencias' => (int) ($resumoAtiva['comparacao']['variacoes_alerta'] ?? 0),
            ],
            'ativa' => $ativa ? ['id' => (int) $ativa->id, 'competencia' => $ativa->competencia, 'revisao' => (int) $ativa->revisao, 'estado' => $ativa->estado, 'progresso' => (int) $ativa->progresso, 'retificacao' => (int) $ativa->retificacao, 'origem' => $ativa->origem, 'erro' => $ativa->erro, 'falha_etapa' => $resumoAtiva['falha_etapa'] ?? null] : null,
            'jobs' => array_values(array_map(function ($e) { return ['job' => $e->job, 'estado' => $e->estado, 'progresso' => (int) $e->progresso, 'inicio' => $e->inicio, 'fim' => $e->fim, 'mensagem' => $e->mensagem]; }, $jobs)),
            'publicacoes' => $lista->map(function ($p) { return ['id' => (int) $p->id, 'competencia' => $p->competencia, 'revisao' => (int) $p->revisao, 'arquivo' => $p->arquivo_nome, 'detectada_em' => (string) $p->detectada_em, 'hash' => substr((string) $p->hash_sha256, 0, 12), 'tamanho' => (int) $p->tamanho, 'estado' => $p->estado, 'retificacao' => (int) $p->retificacao, 'origem' => $p->origem, 'progresso' => (int) $p->progresso, 'pode_excluir' => $this->podeExcluir($p)]; })->all(),
            'execucoes' => [
                'ativos' => $db->table('sinapi_execucoes')->where('estado', 'EXECUTANDO')->orderByDesc('id')->limit(30)->get()->all(),
                'historico' => $db->table('sinapi_execucoes as e')->leftJoin('sinapi_publicacoes as p', 'p.id', '=', 'e.publicacao_id')->where('e.estado', 'SUCESSO')->orderByDesc('e.id')->limit(50)->get(['e.*', 'p.competencia'])->all(),
                'falhas' => $db->table('sinapi_execucoes as e')->leftJoin('sinapi_publicacoes as p', 'p.id', '=', 'e.publicacao_id')->where('e.estado', 'FALHA')->orderByDesc('e.id')->limit(50)->get(['e.*', 'p.competencia', 'p.estado as pub_estado'])->all(),
            ],
            'logs' => $db->table('sinapi_logs')->orderByDesc('id')->limit(200)->get()->all(),
            'config' => [
                'horario' => config('sinapi.agenda.horario'), 'frequencia' => 'Diária', 'fila' => config('sinapi.fila.nome'), 'tentativas' => config('sinapi.fila.tentativas'), 'backoff' => implode(', ', config('sinapi.fila.backoff')),
                'max_mb' => (int) $this->cfg('max_mb', config('sinapi.download.max_mb')), 'limite_variacao_pct' => $this->limiteVariacao(), 'uf' => config('sinapi.uf'), 'fonte' => config('sinapi.fonte.pagina_url'),
                'dominios' => implode(', ', config('sinapi.fonte.dominios')), 'notificar' => (string) $this->cfg('notificar', implode(',', config('sinapi.notificar'))), 'queue_conexao' => config('sinapi.fila.conexao') ?: config('queue.default'),
                'publicacao_automatica' => 'Não, exigir aprovação',
            ],
        ];
    }

    public function ultimoLogId(): int
    {
        return (int) $this->db()->table('sinapi_logs')->max('id');
    }

    /** Mensagem do ultimo log gravado depois de $id (resultado de uma execucao sincrona). */
    public function ultimoLogDesde(int $id): ?string
    {
        $l = $this->db()->table('sinapi_logs')->where('id', '>', $id)->orderByDesc('id')->first();
        return $l ? (string) $l->mensagem : null;
    }

    public function detalhe(int $pubId): array
    {
        $db = $this->db();
        $p = $this->pub($pubId);
        return [
            'publicacao' => $p,
            'resumo' => $this->resumo($p),
            'validacoes' => $db->table('sinapi_validacoes')->where('publicacao_id', $pubId)->orderBy('id')->get()->all(),
            'aprovacoes' => $db->table('sinapi_aprovacoes')->where('publicacao_id', $pubId)->orderByDesc('id')->get()->all(),
            'logs' => $db->table('sinapi_logs')->where('publicacao_id', $pubId)->orderByDesc('id')->limit(100)->get()->all(),
            'execucoes' => $db->table('sinapi_execucoes')->where('publicacao_id', $pubId)->orderByDesc('id')->get()->all(),
        ];
    }

    public function diferencas(int $pubId, array $f): array
    {
        $q = $this->db()->table('sinapi_diferencas')->where('publicacao_id', $pubId);
        if (!empty($f['tipo'])) { $q->where('tipo', (string) $f['tipo']); }
        if (!empty($f['regime'])) { $q->where('regime', (string) $f['regime']); }
        if (!empty($f['alerta'])) { $q->where('alerta', 1); }
        if (!empty($f['busca'])) {
            $b = trim((string) $f['busca']);
            $q->where(function ($w) use ($b) { $w->where('codigo', 'like', $b . '%')->orWhere('descricao', 'like', '%' . $b . '%'); });
        }
        $total = (clone $q)->count();
        $pag = max(1, (int) ($f['pagina'] ?? 1));
        $linhas = $q->orderByDesc('alerta')->orderByRaw('ABS(COALESCE(variacao_pct,0)) DESC')->orderBy('codigo')->forPage($pag, 50)->get()->all();
        return ['total' => $total, 'pagina' => $pag, 'linhas' => $linhas];
    }

    /** Itens ja publicados na base (orc_sinapi_itens das importacoes publicadas): consulta por competencia, regime, tipo, classe e texto. */
    public function itensPublicados(array $f): array
    {
        $db = $this->db();
        $comps = $db->table('orc_sinapi_importacoes')->where('publicada', 1)->where('tipo_arquivo', '!=', 'COEFICIENTE')
            ->select('competencia', 'revisao')->distinct()->orderByDesc('competencia')->orderByDesc('revisao')->get()->map(function ($c) { return ['competencia' => $c->competencia, 'revisao' => (int) $c->revisao]; })->all();
        if (!$comps) {
            return ['competencias' => [], 'classes' => [], 'total' => 0, 'pagina' => 1, 'linhas' => [], 'selecionada' => null];
        }
        $sel = $comps[0];
        if (!empty($f['comp']) && preg_match('/^(\d{4}-\d{2})\|(\d+)$/', (string) $f['comp'], $m)) {
            foreach ($comps as $c) {
                if ($c['competencia'] === $m[1] && $c['revisao'] === (int) $m[2]) { $sel = $c; }
            }
        }
        $base = $db->table('orc_sinapi_itens as i')->join('orc_sinapi_importacoes as m', 'm.id', '=', 'i.importacao_id')
            ->where('m.publicada', 1)->where('i.competencia', $sel['competencia'])->where('i.revisao', $sel['revisao']);
        $classes = (clone $base)->whereNotNull('i.classe')->where('i.classe', '!=', '')->distinct()->orderBy('i.classe')->pluck('i.classe')->all();
        $q = clone $base;
        if (!empty($f['regime'])) { $q->where('i.regime', (string) $f['regime']); }
        if (!empty($f['tipo'])) { $q->where('i.tipo', (string) $f['tipo']); }
        if (!empty($f['classe'])) { $q->where('i.classe', (string) $f['classe']); }
        foreach (preg_split('/\s+/', trim((string) ($f['busca'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) as $w) {
            $w = addcslashes($w, '%_\\');
            $q->where(function ($x) use ($w) { $x->where('i.descricao', 'like', '%' . $w . '%')->orWhere('i.codigo', 'like', $w . '%'); });
        }
        $total = (clone $q)->count();
        $pag = max(1, (int) ($f['pagina'] ?? 1));
        $linhas = $q->orderBy('i.tipo')->orderBy('i.descricao')->orderBy('i.regime')->forPage($pag, 50)
            ->get(['i.regime', 'i.tipo', 'i.codigo', 'i.descricao', 'i.unidade', 'i.classe', 'i.preco'])->all();
        return ['competencias' => $comps, 'selecionada' => $sel, 'classes' => $classes, 'total' => $total, 'pagina' => $pag, 'linhas' => $linhas];
    }

    public function salvarConfig(array $in): void
    {
        $lim = SinapiBase::numero($in['limite_variacao_pct'] ?? null);
        $max = (int) ($in['max_mb'] ?? 0);
        $erros = [];
        if ($lim === null || $lim <= 0 || $lim > 1000) { $erros[] = 'O alerta de variação deve estar entre 0,01% e 1000%.'; }
        if ($max < 10 || $max > 2048) { $erros[] = 'O limite do arquivo deve estar entre 10 e 2048 MB.'; }
        $emails = array_values(array_filter(array_map('trim', explode(',', (string) ($in['notificar'] ?? '')))));
        foreach ($emails as $e) {
            if (!filter_var($e, FILTER_VALIDATE_EMAIL)) { $erros[] = 'E-mail inválido: ' . $e; }
        }
        if ($erros) {
            throw new TerrenoException($erros);
        }
        $antes = ['limite_variacao_pct' => $this->limiteVariacao(), 'max_mb' => (int) ($this->maxBytes() / 1048576), 'notificar' => $this->cfg('notificar')];
        $this->tx(function () use ($lim, $max, $emails) {
            foreach (['limite_variacao_pct' => (string) $lim, 'max_mb' => (string) $max, 'notificar' => implode(',', $emails)] as $k => $v) {
                $ex = $this->db()->table('sinapi_config')->where('chave', $k)->first();
                if ($ex) {
                    $this->db()->table('sinapi_config')->where('chave', $k)->update(['valor' => $v, 'updated_at' => now()]);
                } else {
                    $this->db()->table('sinapi_config')->insert(['chave' => $k, 'valor' => $v, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        });
        $this->log(null, 'INFO', 'Configurações da automação alteradas.', ['antes' => $antes, 'depois' => ['limite_variacao_pct' => $lim, 'max_mb' => $max, 'notificar' => implode(',', $emails)]]);
    }
}
