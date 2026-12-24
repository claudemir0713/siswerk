<?php

namespace App\Services\Extrato;

use App\Exceptions\ErroNegocio;

/**
 * Lê um extrato bancário (OFX ou PDF) e devolve as linhas no mesmo formato:
 *   ['data' => 'Y-m-d', 'valor' => float (negativo = saída), 'descricao' => string, 'doc' => string, 'id' => string]
 *
 * OFX é o formato confiável (1.x em SGML e 2.x em XML). PDF depende do texto extraído pelo pdftotext (poppler) e do desenho
 * do extrato do banco: lê o desenho "data / documento / histórico / valor / saldo" (um lançamento em várias linhas) e, na falta
 * dele, linhas simples "data histórico valor". Sempre confira o resultado antes de conciliar.
 */
class LeitorExtrato
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    /** @return array{formato: string, linhas: array, avisos: string[]} */
    public function ler(string $caminho, string $nomeOriginal): array
    {
        if (! is_file($caminho) || filesize($caminho) === 0) {
            throw new ErroNegocio('O arquivo está vazio.');
        }
        if (filesize($caminho) > self::MAX_BYTES) {
            throw new ErroNegocio('O arquivo passa de 8 MB.');
        }

        $inicio = (string) file_get_contents($caminho, false, null, 0, 2048);
        $ext = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));

        if (strpos($inicio, '%PDF') === 0) {
            return $this->lerPdf($caminho);
        }
        if ($ext === 'ofx' || stripos($inicio, 'OFXHEADER') !== false || stripos($inicio, '<OFX') !== false) {
            return $this->lerOfx((string) file_get_contents($caminho));
        }

        throw new ErroNegocio('Formato não reconhecido. Envie um arquivo OFX ou um PDF de extrato.');
    }

    /* ======================= OFX ======================= */

    /** @return array{formato: string, linhas: array, avisos: string[]} */
    public function lerOfx(string $conteudo): array
    {
        if (! mb_check_encoding($conteudo, 'UTF-8')) {
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'Windows-1252');
        }

        preg_match_all('/<STMTTRN>(.*?)(?:<\/STMTTRN>|(?=<STMTTRN>)|<\/BANKTRANLIST>)/is', $conteudo, $blocos);

        $linhas = [];
        foreach ($blocos[1] as $bloco) {
            $campo = fn (string $tag) => preg_match('/<'.$tag.'>\s*([^<\r\n]*)/i', $bloco, $m) ? trim(html_entity_decode($m[1])) : '';

            $dt = preg_replace('/\D/', '', $campo('DTPOSTED'));
            $valor = $this->numero($campo('TRNAMT'));
            if (strlen($dt) < 8 || $valor === null) {
                continue;
            }
            if (! checkdate((int) substr($dt, 4, 2), (int) substr($dt, 6, 2), (int) substr($dt, 0, 4))) {
                continue;
            }
            $data = substr($dt, 0, 4).'-'.substr($dt, 4, 2).'-'.substr($dt, 6, 2);

            $memo = $campo('MEMO');
            $nome = $campo('NAME');
            $descricao = $memo !== '' && $nome !== '' && stripos($memo, $nome) === false ? $nome.' '.$memo : ($memo !== '' ? $memo : $nome);

            $linhas[] = [
                'data' => $data, 'valor' => $valor, 'descricao' => mb_substr(trim(preg_replace('/\s+/u', ' ', $descricao)), 0, 200),
                'doc' => mb_substr($campo('CHECKNUM') ?: $campo('REFNUM'), 0, 30), 'id' => $campo('FITID'),
            ];
        }

        $avisos = $linhas ? [] : ['Nenhum lançamento foi encontrado no OFX.'];

        return ['formato' => 'OFX', 'linhas' => $linhas, 'avisos' => $avisos];
    }

    /* ======================= PDF ======================= */

    /** @return array{formato: string, linhas: array, avisos: string[]} */
    public function lerPdf(string $caminho): array
    {
        $r = $this->lerTextoPdf($this->textoDoPdf($caminho));
        $r['formato'] = 'PDF';
        if (! $r['linhas']) {
            $r['avisos'][] = 'Não consegui reconhecer lançamentos neste PDF. Prefira o OFX do banco ou envie este PDF para ajustarmos o leitor.';
        }

        return $r;
    }

    /** @return array{linhas: array, avisos: string[]} */
    public function lerTextoPdf(string $texto): array
    {
        $ls = array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/\s+/u', ' ', $l)), preg_split('/\R/u', $texto)), fn ($l) => $l !== ''));

        $linhas = $this->desenhoSequencial($ls);
        $avisos = [];
        if (! $linhas) {
            $linhas = $this->desenhoLinhaUnica($ls);
            if ($linhas) {
                $avisos[] = 'PDF lido pelo modo genérico (uma linha por lançamento): confira datas e valores antes de conciliar.';
            }
        }

        return ['linhas' => $linhas, 'avisos' => $avisos];
    }

    /**
     * Desenho em que a data vem sozinha numa linha, depois (opcional) a data efetiva com hora, o documento, o histórico e,
     * por último, uma linha terminando em "[-] R$ valor [R$ saldo C|D]".
     */
    private function desenhoSequencial(array $ls): array
    {
        $reFecha = '/^(.*?)\s*(-)?\s*R\$\s*([\d.]+,\d{2})(?:\s+R\$\s*[\d.]+,\d{2}\s*[CD])?\s*$/u';
        $saida = [];
        $atual = null;

        foreach ($ls as $l) {
            if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $l, $m)) {
                $atual = ['data' => $this->dataValida($m[3], $m[2], $m[1]), 'partes' => []];

                continue;
            }
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}\s+SALDO\b/iu', $l) || preg_match('/^SALDO\b/iu', $l)) {
                $atual = null;

                continue;
            }
            if ($atual === null || preg_match('/^\d{2}\/\d{2}\s+\d{2}:\d{2}$/', $l) || preg_match('/^Data( Efetiva)?\b/iu', $l)) {
                continue;
            }

            if (preg_match($reFecha, $l, $m)) {
                $valor = $this->numero($m[3]);
                if ($valor !== null && $atual['data'] !== null) {
                    if ($m[1] !== '') {
                        $atual['partes'][] = $m[1];
                    }
                    $partes = $atual['partes'];
                    $doc = '';
                    if ($partes && preg_match('/^(\d{3,})(?:\s+(.*))?$/u', $partes[0], $d)) {
                        $doc = $d[1];
                        $partes[0] = $d[2] ?? '';
                    }
                    $descricao = trim(implode(' ', array_filter($partes, fn ($p) => trim($p) !== '')));
                    $saida[] = ['data' => $atual['data'], 'valor' => $m[2] === '-' ? -$valor : $valor,
                        'descricao' => mb_substr($descricao, 0, 200), 'doc' => mb_substr($doc, 0, 30), 'id' => ''];
                }
                $atual = null;

                continue;
            }

            $atual['partes'][] = $l;
        }

        return $saida;
    }

    /** Uma linha por lançamento: "dd/mm[/aaaa] histórico ... valor [saldo]" com sinal "-", parênteses ou D/C no fim. */
    private function desenhoLinhaUnica(array $ls): array
    {
        $ano = (int) date('Y');
        foreach ($ls as $l) {
            if (preg_match('/\d{2}\/\d{2}\/(\d{4})\s*(?:a|à|até|-)\s*\d{2}\/\d{2}\/\d{4}/iu', $l, $p)) {
                $ano = (int) $p[1];
                break;
            }
        }

        $saida = [];
        foreach ($ls as $l) {
            if (! preg_match('/^(\d{2})\/(\d{2})(?:\/(\d{2,4}))?\s+(.+)$/u', $l, $m)) {
                continue;
            }
            preg_match_all('/(\(?-?\s*(?:R\$\s*)?[\d.]*\d,\d{2}\)?)\s*([CD])?(?=\s|$)/u', $m[4], $v, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            if (! $v) {
                continue;
            }

            $mov = $v[0];
            $textoMov = $mov[1][0];
            $valor = $this->numero(preg_replace('/[^\d,.\-]/', '', $textoMov));
            if ($valor === null || $valor == 0) {
                continue;
            }
            $neg = strpos($textoMov, '-') !== false || substr($textoMov, 0, 1) === '(' || (($mov[2][0] ?? '') === 'D');
            $valor = $neg ? -abs($valor) : abs($valor);

            $a = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : $ano;
            $a = $a < 100 ? 2000 + $a : $a;
            $data = $this->dataValida((string) $a, $m[2], $m[1]);
            if ($data === null) {
                continue;
            }

            $descricao = trim(substr($m[4], 0, $mov[0][1]));
            if (preg_match('/\bSALDO\b/iu', $descricao)) {
                continue;
            }
            $saida[] = ['data' => $data, 'valor' => $valor, 'descricao' => mb_substr($descricao, 0, 200), 'doc' => '', 'id' => ''];
        }

        return $saida;
    }

    private function textoDoPdf(string $caminho): string
    {
        $bin = $this->localizarPdftotext();
        if ($bin === null) {
            throw new ErroNegocio('Para ler PDF é preciso o pdftotext (poppler) no servidor. Informe o caminho em EXTRATO_PDFTOTEXT no .env, ou use o arquivo OFX do banco.');
        }

        $proc = proc_open([$bin, '-raw', '-enc', 'UTF-8', $caminho, '-'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($proc)) {
            throw new ErroNegocio('Não foi possível executar o leitor de PDF.');
        }
        $saida = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $codigo = proc_close($proc);

        if ($codigo !== 0 || $saida === false || trim($saida) === '') {
            throw new ErroNegocio('Não foi possível extrair texto deste PDF (pode ser uma imagem escaneada). Use o OFX do banco.');
        }

        return $saida;
    }

    private function localizarPdftotext(): ?string
    {
        $cfg = config('financeiro.pdftotext');
        if ($cfg && is_file($cfg)) {
            return $cfg;
        }
        $achou = @shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where pdftotext 2>NUL' : 'command -v pdftotext 2>/dev/null');
        $primeira = trim((string) strtok((string) $achou, "\r\n"));

        return $primeira !== '' && is_file($primeira) ? $primeira : null;
    }

    /* ======================= util ======================= */

    private function dataValida(string $a, string $m, string $d): ?string
    {
        return checkdate((int) $m, (int) $d, (int) $a) ? sprintf('%04d-%02d-%02d', $a, $m, $d) : null;
    }

    /** "1.234,56", "-1234.56", "1234,56" → float; null se não for número. */
    private function numero(string $s): ?float
    {
        $s = trim(str_replace(' ', '', $s));
        if ($s === '' || ! preg_match('/^[+-]?[\d.,]+$/', $s)) {
            return null;
        }
        $neg = (substr($s, 0, 1) === '-');
        $s = ltrim($s, '+-');

        $virgula = strrpos($s, ',');
        $ponto = strrpos($s, '.');
        if ($virgula !== false && $ponto !== false) {
            $s = $virgula > $ponto ? str_replace(',', '.', str_replace('.', '', $s)) : str_replace(',', '', $s);
        } elseif ($virgula !== false) {
            $s = str_replace(',', '.', $s);
        }

        return is_numeric($s) ? ($neg ? -1 : 1) * (float) $s : null;
    }
}
