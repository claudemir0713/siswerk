<?php

namespace App\Services\Sinapi;

/**
 * Validacao do arquivo baixado (ou enviado manualmente): origem, tamanho, assinatura e MIME, ZIP seguro (Zip Slip, caminhos ../,
 * executaveis, arquivos inesperados, zip bomb), extracao controlada, cabecalhos/layout e competencia. O mesmo codigo valida o
 * download automatico e a importacao manual. Grava cada verificacao em sinapi_validacoes e um validacao.json na area privada.
 */
class SinapiValidacaoService extends SinapiBase
{
    private $res = [];

    private function ver(int $pubId, string $chave, string $titulo, string $status, ?string $detalhe = null): void
    {
        $this->res[] = ['chave' => $chave, 'titulo' => $titulo, 'status' => $status, 'detalhe' => $detalhe];
        $this->db()->table('sinapi_validacoes')->insert(['publicacao_id' => $pubId, 'chave' => $chave, 'titulo' => $titulo, 'status' => $status, 'detalhe' => $detalhe, 'created_at' => now()]);
    }

    /** Retorna ['ok' => bool, 'arquivos' => [caminhos xlsx extraidos], 'mapas' => [arquivo => mapa]]. */
    public function validar(int $pubId, ?callable $progresso = null): array
    {
        $p = $this->pub($pubId);
        $this->res = [];
        $this->db()->table('sinapi_validacoes')->where('publicacao_id', $pubId)->delete();      // reprocessamento nao duplica
        $orig = $p->caminho_original ? $this->abs($p->caminho_original) : '';
        $fatal = false;

        // 1. origem
        if (in_array($p->origem, ['AUTOMATICA', 'LINK'], true)) {
            $fonte = app(config('sinapi.fonte_classe'));
            $ok = !method_exists($fonte, 'urlPermitida') || $fonte->urlPermitida((string) $p->url_origem);
            $this->ver($pubId, 'origem', 'Origem HTTPS e domínio permitido', $ok ? 'OK' : 'ERRO', $ok ? 'Arquivo obtido da fonte oficial configurada.' : 'URL de origem fora dos domínios permitidos ou sem HTTPS.');
            $fatal = $fatal || !$ok;
        } else {
            $this->ver($pubId, 'origem', 'Origem do arquivo', 'ALERTA', 'Importação manual (contingência): passa pelas mesmas validações do processo automático.');
        }

        if (!$orig || !is_file($orig)) {
            $this->ver($pubId, 'arquivo', 'Arquivo original preservado', 'ERRO', 'O arquivo original não foi encontrado na área privada.');
            return $this->fim($pubId, false, [], []);
        }

        // 2. tamanho e hash
        $tam = filesize($orig);
        $max = $this->maxBytes();
        $this->ver($pubId, 'tamanho', 'Tamanho dentro do limite', $tam > 0 && $tam <= $max ? 'OK' : 'ERRO', round($tam / 1048576, 1) . ' MB de no máximo ' . round($max / 1048576) . ' MB.');
        $fatal = $fatal || $tam <= 0 || $tam > $max;
        $hash = hash_file('sha256', $orig);
        $hOk = !$p->hash_sha256 || hash_equals($p->hash_sha256, $hash);
        $this->ver($pubId, 'hash', 'SHA-256 confere com o registrado', $hOk ? 'OK' : 'ERRO', substr($hash, 0, 12) . '…' . substr($hash, -6));
        $fatal = $fatal || !$hOk;

        // 3. assinatura e MIME
        $h = fopen($orig, 'rb');
        $ass = $h ? fread($h, 4) : '';
        if ($h) { fclose($h); }
        $assOk = $ass === "PK\x03\x04";
        $this->ver($pubId, 'assinatura', 'Assinatura ZIP/XLSX válida', $assOk ? 'OK' : 'ERRO', $assOk ? 'Cabeçalho PK reconhecido.' : 'O conteúdo não é um arquivo ZIP/XLSX.');
        $mime = SinapiArquivoCaixaService::mime($orig);
        $mOk = $mime === '' || in_array($mime, (array) config('sinapi.fonte.mimes_validos'), true);
        $this->ver($pubId, 'mime', 'Tipo MIME permitido', $mOk ? 'OK' : 'ERRO', $mime ?: 'não identificado');
        $fatal = $fatal || !$assOk || !$mOk;
        if ($fatal) {
            return $this->fim($pubId, false, [], []);
        }

        // 4. conteudo do ZIP (ou XLSX avulso) com extracao segura
        $dest = $this->dirAbs($p, 'extraido');
        $xlsx = [];
        $nome = strtolower((string) ($p->arquivo_nome ?: ''));
        $ehXlsxDireto = substr($nome, -5) === '.xlsx';
        if ($ehXlsxDireto) {
            $alvo = $dest . DIRECTORY_SEPARATOR . $this->nomeSeguro($nome);
            copy($orig, $alvo);
            $xlsx[] = $alvo;
            $this->ver($pubId, 'zip', 'Arquivo XLSX único', 'OK', 'Enviado diretamente como planilha.');
        } else {
            $r = $this->extrairZip($pubId, $orig, $dest);
            if (!$r['ok']) {
                return $this->fim($pubId, false, [], []);
            }
            $xlsx = $r['arquivos'];
        }
        if ($progresso) { $progresso(30); }

        // 5. layout, cabecalhos e competencia
        $leitor = new SinapiLeitorXlsx();
        $mapas = [];
        $regimes = [];
        $problemas = [];
        foreach ($xlsx as $i => $arq) {
            try {
                $m = $leitor->mapear($arq);
            } catch (\Throwable $e) {
                $problemas[] = basename($arq) . ': ' . $e->getMessage();
                continue;
            }
            $mapas[$arq] = $m;
            foreach ($m['problemas'] as $x) { $problemas[] = basename($arq) . ' → ' . $x; }
            foreach ($m['mapa'] as $reg => $tipos) {
                if (isset($tipos['INSUMO'], $tipos['COMPOSICAO'])) {
                    $regimes[$reg] = true;
                }
            }
            if ($progresso) { $progresso(30 + (int) (60 * ($i + 1) / max(1, count($xlsx)))); }
        }
        $minOk = (bool) $regimes;
        $this->ver($pubId, 'layout', 'Layout XLSX e cabeçalhos reconhecidos', $minOk ? 'OK' : 'ERRO',
            $minOk ? count($xlsx) . ' arquivo(s); regimes com insumos e composições: ' . implode(', ', array_keys($regimes)) . '.' : 'Nenhum arquivo traz insumos e composições com cabeçalho e coluna da UF ' . config('sinapi.uf') . ' reconhecidos. ' . implode(' | ', array_slice($problemas, 0, 5)));
        foreach ((array) config('sinapi.regimes') as $reg) {
            if ($minOk && !isset($regimes[$reg])) {
                $this->ver($pubId, 'regime_' . $reg, 'Regime ' . $reg . ' ausente', 'ALERTA', 'Este regime não será preparado para a competência.');
            }
        }
        $temCoef = false;
        foreach ($mapas as $m) {
            foreach ($m['mapa'] as $tipos) { $temCoef = $temCoef || isset($tipos['COEFICIENTE']); }
        }
        if ($minOk) {
            $this->ver($pubId, 'coeficientes', 'Estrutura das composições (coeficientes)', $temCoef ? 'OK' : 'ALERTA', $temCoef ? 'Aba analítica encontrada.' : 'Aba analítica não encontrada: composições não poderão ser copiadas e os totais não serão conferidos.');
        }
        $compOk = $this->conferirCompetencia($pubId, $p, $xlsx, $mapas);
        $fatalFim = !$minOk || !$compOk;
        return $this->fim($pubId, !$fatalFim, $xlsx, $mapas);
    }

    private function fim(int $pubId, bool $ok, array $xlsx, array $mapas): array
    {
        $p = $this->pub($pubId);
        $dir = $this->dirAbs($p, 'validacao');
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'validacao.json', json_encode(['ok' => $ok, 'em' => date('c'), 'verificacoes' => $this->res], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->db()->table('sinapi_publicacoes')->where('id', $pubId)->update(['caminho_validacao' => $this->dirRel($p, 'validacao'), 'caminho_extraido' => $this->dirRel($p, 'extraido'), 'validada_em' => now()]);
        return ['ok' => $ok, 'arquivos' => $xlsx, 'mapas' => $mapas, 'verificacoes' => $this->res];
    }

    private function nomeSeguro(string $n): string
    {
        $n = basename(str_replace('\\', '/', $n));
        $n = preg_replace('/[^A-Za-z0-9._ -]/', '_', $n);
        return ltrim($n, '.') ?: 'arquivo.xlsx';
    }

    /** Extrai com controle total: nunca usa extractTo; cada entrada e validada e gravada somente dentro de $dest. */
    private function extrairZip(int $pubId, string $arq, string $dest): array
    {
        $cfg = config('sinapi.zip');
        $zip = new \ZipArchive();
        $rc = $zip->open($arq, \ZipArchive::CHECKCONS);
        if ($rc !== true) {
            $this->ver($pubId, 'zip', 'Estrutura do ZIP íntegra', 'ERRO', 'Não foi possível abrir o ZIP (código ' . (is_int($rc) ? $rc : '?') . '): arquivo corrompido ou inválido.');
            return ['ok' => false];
        }
        $n = $zip->numFiles;
        $errosZip = [];
        if ($n > $cfg['max_arquivos'] || $n < 1) {
            $errosZip[] = 'Quantidade de arquivos inválida: ' . $n . ' (máximo ' . $cfg['max_arquivos'] . ').';
        }
        $total = 0;
        $permitidas = array_map('strtolower', $cfg['extensoes_permitidas']);
        $bloq = array_map('strtolower', $cfg['extensoes_bloqueadas']);
        $uteis = [];
        for ($i = 0; $i < $n && !$errosZip; $i++) {
            $st = $zip->statIndex($i);
            $nome = (string) $st['name'];
            if ($nome === '' || substr($nome, -1) === '/') {
                continue;                                          // diretorio
            }
            $norm = str_replace('\\', '/', $nome);
            if (strpos($nome, "\0") !== false || strpos($norm, '../') !== false || $norm[0] === '/' || preg_match('~^[A-Za-z]:~', $norm) || preg_match('~(^|/)\.\.($|/)~', $norm)) {
                $errosZip[] = 'Caminho perigoso no ZIP (Zip Slip): "' . mb_substr($nome, 0, 80) . '".';
                break;
            }
            $ext = strtolower(pathinfo($norm, PATHINFO_EXTENSION));
            if (in_array($ext, $bloq, true)) {
                $errosZip[] = 'Arquivo executável ou bloqueado no ZIP: "' . basename($norm) . '".';
                break;
            }
            if (!in_array($ext, $permitidas, true)) {
                $errosZip[] = 'Arquivo inesperado no ZIP: "' . basename($norm) . '" (permitidos: ' . implode(', ', $permitidas) . ').';
                break;
            }
            $total += (int) $st['size'];
            if ($total > $cfg['max_descompactado_mb'] * 1048576) {
                $errosZip[] = 'O conteúdo descompactado excede ' . $cfg['max_descompactado_mb'] . ' MB.';
                break;
            }
            if ($st['comp_size'] > 0 && $st['size'] / max(1, $st['comp_size']) > $cfg['razao_max'] && $st['size'] > 10 * 1048576) {
                $errosZip[] = 'Taxa de compressão suspeita em "' . basename($norm) . '" (possível zip bomb).';
                break;
            }
            $uteis[] = [$i, $norm, (int) $st['size']];
        }
        if (!$errosZip && !$uteis) {
            $errosZip[] = 'O ZIP não contém planilhas XLSX.';
        }
        if ($errosZip) {
            $zip->close();
            $this->ver($pubId, 'zip', 'Conteúdo do ZIP seguro', 'ERRO', implode(' ', $errosZip));
            return ['ok' => false];
        }
        $saidas = [];
        $usados = [];
        foreach ($uteis as [$i, $norm, $tam]) {
            $nm = $this->nomeSeguro($norm);
            $k = strtolower($nm);
            if (isset($usados[$k])) {
                $nm = $usados[$k]++ . '_' . $nm;
            } else {
                $usados[$k] = 1;
            }
            $alvo = $dest . DIRECTORY_SEPARATOR . $nm;
            $in = $zip->getStream($zip->getNameIndex($i));
            $out = fopen($alvo, 'wb');
            $escrito = 0;
            $ok = (bool) $in && (bool) $out;
            while ($ok && !feof($in)) {
                $buf = fread($in, 1048576);
                if ($buf === false) { $ok = false; break; }
                $escrito += strlen($buf);
                if ($escrito > $tam + 1024) { $ok = false; break; }          // mais bytes do que o declarado
                fwrite($out, $buf);
            }
            if ($in) { fclose($in); }
            if ($out) { fclose($out); }
            $h = $ok ? fopen($alvo, 'rb') : false;
            $sig = $h ? fread($h, 4) : '';
            if ($h) { fclose($h); }
            if (!$ok || $sig !== "PK\x03\x04") {
                @unlink($alvo);
                $zip->close();
                $this->ver($pubId, 'zip', 'Conteúdo do ZIP seguro', 'ERRO', 'Falha ao extrair "' . $nm . '": conteúdo inválido ou maior que o declarado.');
                return ['ok' => false];
            }
            $saidas[] = $alvo;
        }
        $zip->close();
        $this->ver($pubId, 'zip', 'Conteúdo do ZIP seguro', 'OK', count($saidas) . ' planilha(s) XLSX extraída(s); sem caminhos ../, executáveis ou arquivos inesperados.');
        return ['ok' => true, 'arquivos' => $saidas];
    }

    /** A competencia declarada na publicacao precisa bater com a do conteudo/nome quando identificavel. */
    private function conferirCompetencia(int $pubId, $p, array $xlsx, array $mapas): bool
    {
        [$ano, $mes] = explode('-', $p->competencia);
        $achada = null;
        foreach ($xlsx as $arq) {
            $nm = pathinfo($arq, PATHINFO_FILENAME);
            if (preg_match('/(20\d{2})[-_. ]?(0[1-9]|1[0-2])(?!\d)/', $nm, $m)) {
                $achada = $m[1] . '-' . $m[2];
            } elseif (preg_match('/(?<!\d)(0[1-9]|1[0-2])[-_. ]?(20\d{2})(?!\d)/', $nm, $m)) {
                $achada = $m[2] . '-' . $m[1];
            }
            if ($achada) { break; }
        }
        if ($achada === null) {
            $this->ver($pubId, 'competencia', 'Competência do conteúdo', 'ALERTA', 'Não foi possível identificar a competência pelo nome interno; vale a competência da publicação (' . $p->competencia . ').');
            return true;
        }
        $ok = $achada === $p->competencia;
        $this->ver($pubId, 'competencia', 'Competência do conteúdo confere', $ok ? 'OK' : 'ERRO', 'Publicação ' . $p->competencia . ' × arquivo ' . $achada . '.');
        return $ok;
    }
}
