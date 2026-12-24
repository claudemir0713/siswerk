<?php

namespace App\Services\Comercial;

use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;

/**
 * Cadastro de índices econômicos (CUB-SC, INCC, IPCA, IGP-M, INPC e outros). Competências publicadas nunca são sobrescritas:
 * correção gera nova revisão e a anterior fica SUPERADA. Valor estimado nunca entra em cálculo definitivo. Para o CUB-SC,
 * quando a competência não está em com_indice_valores, lê-se (somente leitura) a tabela legada `cub`.
 */
class ComIndiceService extends ComBase
{
    public static function mesIdx(string $comp): int { return ((int) substr($comp, 0, 4)) * 12 + (int) substr($comp, 5, 2) - 1; }
    public static function idxMes(int $i): string { return sprintf('%04d-%02d', intdiv($i, 12), $i % 12 + 1); }
    public static function somaMeses(string $comp, int $n): string { return self::idxMes(self::mesIdx($comp) + $n); }
    private function compValida($c): bool { return is_string($c) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $c); }

    public function listar(): array
    {
        $db = $this->db();
        $vals = $db->table('com_indice_valores')->orderByDesc('competencia')->orderByDesc('revisao')->limit(2500)->get()->groupBy('indice_id');
        $r = [];
        foreach ($db->table('com_indices')->orderBy('codigo')->get() as $i) {
            $i->valores = ($vals[$i->id] ?? collect())->take(80)->values()->all();
            $i->ultima = ($vals[$i->id] ?? collect())->where('situacao', 'VIGENTE')->sortByDesc('competencia')->first();
            $i->legado = $i->codigo === 'CUB-SC' ? (int) $db->table('cub')->count() : 0;
            $r[] = $i;
        }
        return $r;
    }

    public function salvar(int $empId, array $in): int
    {
        $this->exigir('indices');
        return $this->tx(function () use ($empId, $in) {
            $this->empAcesso($empId);
            $db = $this->db(); $cfg = config('comercial');
            $cod = strtoupper(preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($in['codigo'] ?? ''))); $nome = $this->txt($in['nome'] ?? '', 100);
            $fmt = (string) ($in['formato'] ?? 'VARIACAO'); $per = (string) ($in['periodicidade'] ?? 'MENSAL');
            $erros = [];
            if ($cod === '') { $erros[] = 'Informe o código do índice.'; }
            if (!$nome) { $erros[] = 'Informe o nome do índice.'; }
            if (!isset($cfg['formatos_indice'][$fmt])) { $erros[] = 'Formato inválido.'; }
            if (!in_array($per, ['MENSAL', 'ANUAL'], true)) { $erros[] = 'Periodicidade inválida.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $dados = ['nome' => $nome, 'entidade' => $this->txt($in['entidade'] ?? '', 100), 'periodicidade' => $per, 'fonte' => $this->txt($in['fonte'] ?? '', 150), 'obrigatorio' => empty($in['obrigatorio']) && isset($in['obrigatorio']) ? 0 : 1, 'ativo' => empty($in['ativo']) && isset($in['ativo']) ? 0 : 1, 'updated_at' => now()];
            if (!empty($in['id'])) {
                $a = $db->table('com_indices')->where('id', (int) $in['id'])->first();
                if (!$a) { throw new TerrenoException('Índice não encontrado.', 404); }
                if ($a->formato !== $fmt && $db->table('com_indice_valores')->where('indice_id', $a->id)->exists()) { throw new TerrenoException('O formato não pode mudar depois que há valores lançados.'); }
                $db->table('com_indices')->where('id', $a->id)->update($dados + ['formato' => $fmt]);
                $this->registrar($empId, 'ÍNDICE ALTERADO', $a, $dados, null, null, null, 'INDICE', (int) $a->id);
                return (int) $a->id;
            }
            if ($db->table('com_indices')->where('codigo', $cod)->exists()) { throw new TerrenoException('Já existe índice com o código ' . $cod . '.'); }
            $id = (int) $db->table('com_indices')->insertGetId($dados + ['codigo' => mb_substr($cod, 0, 20), 'formato' => $fmt, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now()]);
            $this->registrar($empId, 'ÍNDICE CRIADO', null, $dados + ['codigo' => $cod], null, null, null, 'INDICE', $id);
            return $id;
        });
    }

    /** Lança um valor novo (revisão 1) ou uma correção (revisão seguinte, com justificativa). */
    public function lancar(int $empId, int $indiceId, array $in): int
    {
        $this->exigir('indices');
        return $this->tx(function () use ($empId, $indiceId, $in) {
            $this->empAcesso($empId);
            $db = $this->db();
            $i = $db->table('com_indices')->where('id', $indiceId)->lockForUpdate()->first();
            if (!$i) { throw new TerrenoException('Índice não encontrado.', 404); }
            $comp = (string) ($in['competencia'] ?? '');
            $erros = [];
            if (!$this->compValida($comp)) { $erros[] = 'Informe a competência no formato AAAA-MM.'; }
            $valor = ($in['valor'] ?? '') === '' ? null : $this->num($in['valor']); $perc = ($in['percentual'] ?? '') === '' ? null : $this->num($in['percentual']);
            if ($i->formato === 'VALOR' && ($valor === null || $valor <= 0)) { $erros[] = 'Informe o valor do índice (maior que zero).'; }
            if ($i->formato === 'VARIACAO' && $perc === null) { $erros[] = 'Informe a variação percentual do período.'; }
            if ($perc !== null && ($perc <= -100 || $perc > 1000)) { $erros[] = 'Variação percentual fora do intervalo aceito.'; }
            $est = !empty($in['estimado']);
            $just = trim((string) ($in['justificativa'] ?? ''));
            $pub = ($in['publicacao'] ?? '') === '' ? null : (string) $in['publicacao'];
            if ($pub && !$this->dataValida($pub)) { $erros[] = 'Data de publicação inválida.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $existe = $db->table('com_indice_valores')->where('indice_id', $indiceId)->where('competencia', $comp)->orderByDesc('revisao')->first();
            $rev = 1;
            if ($est && $existe && $existe->situacao === 'VIGENTE') { throw new TerrenoException('A competência ' . $comp . ' já tem valor oficial: estimativa não pode substituí-lo.'); }
            if ($existe) {
                if ($existe->situacao === 'ESTIMADO' && !$est) { $rev = (int) $existe->revisao + 1; }   // valor oficial substitui a estimativa (mantida no histórico)
                else {
                    if (mb_strlen($just) < 10) { throw new TerrenoException('Já existe valor para ' . $comp . '. Para corrigir, informe a justificativa (mínimo de 10 caracteres): será criada nova revisão e a anterior fica preservada.'); }
                    $rev = (int) $existe->revisao + 1;
                }
            }
            if ($est && mb_strlen($just) < 10) { throw new TerrenoException('Valor estimado exige justificativa (mínimo de 10 caracteres).'); }
            $db->table('com_indice_valores')->where('indice_id', $indiceId)->where('competencia', $comp)->where('situacao', 'VIGENTE')->update(['situacao' => 'SUPERADA']);
            $id = (int) $db->table('com_indice_valores')->insertGetId(['indice_id' => $indiceId, 'competencia' => $comp, 'revisao' => $rev, 'valor' => $valor, 'percentual' => $perc, 'publicacao' => $pub, 'fonte' => $this->txt($in['fonte'] ?? $i->fonte, 200), 'situacao' => $est ? 'ESTIMADO' : 'VIGENTE', 'justificativa' => $just ?: null, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
            $this->registrar($empId, $rev > 1 ? 'ÍNDICE: NOVA REVISÃO ' . $i->codigo . ' ' . $comp : 'ÍNDICE LANÇADO ' . $i->codigo . ' ' . $comp, $existe ? ['revisao' => (int) $existe->revisao, 'valor' => $existe->valor, 'percentual' => $existe->percentual] : null, ['revisao' => $rev, 'valor' => $valor, 'percentual' => $perc, 'estimado' => $est], $just ?: null, null, null, 'INDICE', $indiceId);
            return $id;
        });
    }

    /** Importação controlada (CSV: competencia;valor;percentual;publicacao). Competências existentes NÃO são sobrescritas. */
    public function importar(int $empId, int $indiceId, UploadedFile $arq): array
    {
        $this->exigir('indices');
        $ext = strtolower($arq->getClientOriginalExtension());
        if (!$arq->isValid() || !in_array($ext, ['csv', 'txt'], true)) { throw new TerrenoException('Envie um arquivo CSV (separador ponto e vírgula).'); }
        if ($arq->getSize() > 5 * 1024 * 1024) { throw new TerrenoException('O arquivo excede 5 MB.'); }
        $hash = hash_file('sha256', $arq->getRealPath());
        $fonte = 'IMPORTAÇÃO ' . mb_substr($this->nomeArquivo($arq), 0, 80) . ' sha256:' . substr($hash, 0, 16);
        return $this->tx(function () use ($empId, $indiceId, $arq, $fonte) {
            $this->empAcesso($empId);
            $db = $this->db();
            $i = $db->table('com_indices')->where('id', $indiceId)->lockForUpdate()->first();
            if (!$i) { throw new TerrenoException('Índice não encontrado.', 404); }
            $ok = 0; $ign = []; $rej = []; $n = 0;
            foreach (file($arq->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
                $n++;
                if (!mb_check_encoding($linha, 'UTF-8')) { $linha = mb_convert_encoding($linha, 'UTF-8', 'ISO-8859-1'); }
                $c = str_getcsv(preg_replace('/^\xEF\xBB\xBF/', '', $linha), strpos($linha, ';') !== false ? ';' : ',');
                if ($n === 1 && !preg_match('/^\d{4}-\d{2}$/', trim($c[0] ?? ''))) { continue; }   // cabecalho
                $comp = trim($c[0] ?? '');
                if (!$this->compValida($comp)) { $rej[] = 'Linha ' . $n . ': competência inválida.'; continue; }
                if ($db->table('com_indice_valores')->where('indice_id', $indiceId)->where('competencia', $comp)->exists()) { $ign[] = $comp; continue; }
                $v = trim($c[1] ?? '') === '' ? null : $this->num($c[1]); $p = trim($c[2] ?? '') === '' ? null : $this->num($c[2]); $pub = trim($c[3] ?? '');
                if (($i->formato === 'VALOR' && ($v === null || $v <= 0)) || ($i->formato === 'VARIACAO' && $p === null)) { $rej[] = 'Linha ' . $n . ': valor ausente para ' . $comp . '.'; continue; }
                $db->table('com_indice_valores')->insert(['indice_id' => $indiceId, 'competencia' => $comp, 'revisao' => 1, 'valor' => $v, 'percentual' => $p, 'publicacao' => $this->dataValida($pub) ? $pub : null, 'fonte' => $fonte, 'situacao' => 'VIGENTE', 'usuario_id' => auth()->id(), 'usuario' => $this->usuario()]);
                $ok++;
            }
            $this->registrar($empId, 'ÍNDICES IMPORTADOS ' . $i->codigo, null, ['importadas' => $ok, 'ignoradas_ja_existentes' => count($ign), 'rejeitadas' => count($rej), 'fonte' => $fonte], null, null, null, 'INDICE', $indiceId);
            return ['importadas' => $ok, 'ignoradas' => $ign, 'rejeitadas' => $rej, 'message' => $ok . ' competência(s) importada(s); ' . count($ign) . ' já existente(s) preservada(s)' . ($rej ? '; ' . count($rej) . ' linha(s) rejeitada(s)' : '') . '.'];
        });
    }

    /** Valor vigente da competência: [valor|null, percentual|null, origem]. Estimados e superados não contam. */
    public function valor(string $codigo, string $comp): array
    {
        $db = $this->db();
        $i = $db->table('com_indices')->where('codigo', $codigo)->first();
        if (!$i) { return [null, null, 'índice não cadastrado']; }
        $v = $db->table('com_indice_valores')->where('indice_id', $i->id)->where('competencia', $comp)->where('situacao', 'VIGENTE')->orderByDesc('revisao')->first();
        if ($v) { return [$v->valor === null ? null : (float) $v->valor, $v->percentual === null ? null : (float) $v->percentual, 'revisão ' . $v->revisao]; }
        if ($codigo === 'CUB-SC') {
            $l = $db->table('cub')->where('ano', (int) substr($comp, 0, 4))->where('mes', (int) substr($comp, 5, 2))->first();
            if ($l && (float) $l->valor_cub > 0) { return [(float) $l->valor_cub, null, 'tabela legada cub']; }
        }
        return [null, null, 'não publicado'];
    }

    /**
     * Fator acumulado entre a competência-base (exclusive para variação) e a de referência.
     * $pisoZero: meses de variação negativa não deflacionam (cada mês entra com no mínimo 0%); para número-índice vale o mesmo, mês a mês.
     * O valor original publicado nunca é alterado: o passo registra a variação publicada e a aplicada.
     */
    public function fator(string $codigo, string $base, string $ref, bool $pisoZero = false): array
    {
        $db = $this->db(); $i = $db->table('com_indices')->where('codigo', $codigo)->first();
        if (!$i) { return ['fator' => null, 'faltam' => [$base . ' (índice ' . $codigo . ' não cadastrado)'], 'base' => null, 'aplicado' => null]; }
        if (self::mesIdx($ref) <= self::mesIdx($base)) { return ['fator' => 1.0, 'faltam' => [], 'base' => null, 'aplicado' => null, 'passos' => []]; }
        $faltam = [];
        if ($i->formato === 'VALOR' && !$pisoZero) {
            list($vb) = $this->valor($codigo, $base); list($vr) = $this->valor($codigo, $ref);
            if ($vb === null) { $faltam[] = $base; } if ($vr === null) { $faltam[] = $ref; }
            return $faltam ? ['fator' => null, 'faltam' => $faltam, 'base' => $vb, 'aplicado' => $vr] : ['fator' => $vr / $vb, 'faltam' => [], 'base' => $vb, 'aplicado' => $vr, 'passos' => []];
        }
        $f = 1.0; $passos = [];
        if ($i->formato === 'VALOR') {   // piso zero sobre número-índice: razão entre meses consecutivos, nunca abaixo de 1
            list($ant) = $this->valor($codigo, $base); if ($ant === null) { $faltam[] = $base; }
            for ($k = self::mesIdx($base) + 1; $k <= self::mesIdx($ref); $k++) {
                $c = self::idxMes($k); list($v) = $this->valor($codigo, $c);
                if ($v === null) { $faltam[] = $c; $ant = null; continue; }
                if ($ant !== null) { $r = $v / $ant; $ap = max(1.0, $r); $f *= $ap; $passos[] = ['competencia' => $c, 'percentual' => round(($r - 1) * 100, 6), 'aplicado' => round(($ap - 1) * 100, 6), 'piso' => $ap !== $r]; }
                $ant = $v;
            }
            return $faltam ? ['fator' => null, 'faltam' => array_values(array_unique($faltam)), 'base' => null, 'aplicado' => null] : ['fator' => $f, 'faltam' => [], 'base' => null, 'aplicado' => null, 'passos' => $passos];
        }
        for ($k = self::mesIdx($base) + 1; $k <= self::mesIdx($ref); $k++) {
            $c = self::idxMes($k); list(, $p) = $this->valor($codigo, $c);
            if ($p === null) { $faltam[] = $c; continue; }
            $ap = $pisoZero ? max(0.0, $p) : $p;
            $f *= (1 + $ap / 100); $passos[] = $pisoZero ? ['competencia' => $c, 'percentual' => $p, 'aplicado' => $ap, 'piso' => $ap !== $p] : ['competencia' => $c, 'percentual' => $p];
        }
        return $faltam ? ['fator' => null, 'faltam' => $faltam, 'base' => null, 'aplicado' => null] : ['fator' => $f, 'faltam' => [], 'base' => null, 'aplicado' => null, 'passos' => $passos];
    }
}
