<?php

/**
 * Normaliza o que e volatil por natureza (token CSRF, data e hora "de agora",
 * metadados de PDF e XLSX) e grava cada resposta em disco, com um indice
 * (indice.jsonl) que o comparar.php usa. Cada regra de normalizacao esta aqui
 * e so aqui: o relatorio as lista a partir de Normalizador::REGRAS.
 */
class Normalizador
{
    public const REGRAS = [
        'token CSRF (meta csrf-token, input _token, X-CSRF-TOKEN em JS/JSON)',
        'data de hoje com hora (Y-m-d H:i:s, d/m/Y H:i[:s], ISO 8601) -> <AGORA>; "hoje" e o dia do relogio do app (27/08/2026) e o da maquina (MariaDB)',
        'nomes de arquivo aleatorios gravados pelo app: UUID -> <UUID>, Str::random(40).pdf -> <ALEATORIO>.pdf',
        'hash bcrypt gravado na rodada (o sal e aleatorio) -> $2y$<custo>$<HASH NOVO>; os hashes que ja estavam no snapshot ficam como estao',
        'time() a ate 1 hora do relogio do app (ex.: o ?v= do CSS, que usa time()) -> <AGORA-UNIX>; o relogio de teste anda 1 microssegundo por chamada, e o segundo vira em pontos diferentes em cada versao',
        'texto em base64 de serialize() gravado no banco (snapshot da auditoria do "refazer financeiro"): decodificado e normalizado com estas mesmas regras',
        'PDF: /CreationDate, /ModDate, /ID e datas do XMP',
        'XLSX: docProps/* ignorado (datas de criacao); compara xl/*.xml',
        'ZIP: compara nome + conteudo normalizado de cada entrada',
    ];

    /** @var string[] */
    private array $hojes = [];

    /** @var array<string, true> hashes bcrypt que ja estavam no snapshot */
    private array $hashesConhecidos = [];

    /** "agora" do app em segundos (time()), ou null sem relogio parado */
    private ?int $agoraUnix = null;

    /**
     * @param string|null $relogioApp "agora" do app (libfaketime), ex. "2026-08-27 10:00:00 -03".
     *        O relogio do app anda 1 microssegundo por chamada, entao a hora
     *        gravada pode variar alguns segundos de uma rodada para outra.
     */
    public function __construct(?string $relogioApp = null, array $hashesConhecidos = [])
    {
        $this->hashesConhecidos = array_fill_keys($hashesConhecidos, true);
        // O PHP grava na hora de Sao Paulo; o MariaDB (CURRENT_TIMESTAMP) em
        // UTC, como na producao, e com o relogio real da maquina.
        $agoras = [new DateTimeImmutable('now')];
        if ($relogioApp) {
            $agoras[] = new DateTimeImmutable($relogioApp);
            $this->agoraUnix = (new DateTimeImmutable($relogioApp))->getTimestamp();
        }
        foreach ($agoras as $agora) {
            foreach (['America/Sao_Paulo', 'UTC'] as $tz) {
                $this->hojes[] = $agora->setTimezone(new DateTimeZone($tz))->format('Y-m-d');
            }
        }
        $this->hojes = array_values(array_unique($this->hojes));
    }

    public function texto(string $s): string
    {
        // serialize() em base64 (ex.: snapshot da auditoria do "refazer
        // financeiro"): o que esta dentro passa pelas mesmas regras.
        $s = preg_replace_callback("/'([A-Za-z0-9+\/]{40,}={0,2})'/", function ($m) {
            $bruto = base64_decode($m[1], true);
            if ($bruto === false || !preg_match('/^[aOs]:\d+:/', $bruto)) {
                return $m[0];
            }
            return "'base64(" . $this->texto($bruto) . ")'";
        }, $s);
        // CSRF
        $s = preg_replace('/(<meta\s+name="csrf-token"\s+content=")[^"]+(")/i', '$1<CSRF>$2', $s);
        $s = preg_replace('/(name="_token"\s+value=")[^"]+(")/i', '$1<CSRF>$2', $s);
        $s = preg_replace('/(value=")[A-Za-z0-9]{40}("\s+name="_token")/i', '$1<CSRF>$2', $s);
        $s = preg_replace('/((?:X-CSRF-TOKEN|_token|csrf_token|csrfToken)["\']?\s*[:=]\s*["\'])[A-Za-z0-9]{40}(["\'])/i', '$1<CSRF>$2', $s);
        // agora (o dia de hoje com hora); datas de hoje sem hora ficam, porque
        // as duas rodadas da comparacao acontecem no mesmo dia.
        foreach ($this->hojes as $hoje) {
            $iso = preg_quote($hoje, '/');
            $br = preg_quote(implode('/', array_reverse(explode('-', $hoje))), '/');
            $s = preg_replace('/' . $iso . '[ T]\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})?/', '<AGORA>', $s);
            $s = preg_replace('/' . $br . ',?\s+(as\s+|às\s+)?\d{2}:\d{2}(:\d{2})?/u', '<AGORA>', $s);
        }
        if ($this->agoraUnix !== null) {
            $s = preg_replace_callback('/(?<![\d.])\d{10}(?![\d.])/', function ($m) {
                return abs((int) $m[0] - $this->agoraUnix) <= 3600 ? '<AGORA-UNIX>' : $m[0];
            }, $s);
        }
        $s = preg_replace('/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i', '<UUID>', $s);
        $s = preg_replace('/\b[A-Za-z0-9]{40}\.pdf\b/', '<ALEATORIO>.pdf', $s);
        $s = preg_replace_callback('/\$2[aby]\$(\d\d)\$[.\/A-Za-z0-9]{53}/', function ($m) {
            return isset($this->hashesConhecidos[$m[0]]) ? $m[0] : '$2y$' . $m[1] . '$<HASH NOVO>';
        }, $s);
        return $s;
    }

    public function pdf(string $bin): string
    {
        $bin = preg_replace('#/CreationDate\s*\(D:[^)]*\)#', '/CreationDate (<DATA>)', $bin);
        $bin = preg_replace('#/ModDate\s*\(D:[^)]*\)#', '/ModDate (<DATA>)', $bin);
        $bin = preg_replace('#/ID\s*\[\s*<[0-9a-fA-F]+>\s*<[0-9a-fA-F]+>\s*\]#', '/ID [<ID>]', $bin);
        $bin = preg_replace('#<(xmp:CreateDate|xmp:ModifyDate|xmp:MetadataDate)>[^<]*</#', '<$1><DATA></', $bin);
        $bin = preg_replace('#(uuid:)[0-9a-fA-F-]{36}#', '$1<UUID>', $bin);
        return $bin;
    }

    /** Partes relevantes de um XLSX/ZIP, em texto, com nome de cada entrada. */
    public function zip(string $bin, string $pastaTmp): string
    {
        $arq = tempnam($pastaTmp, 'zip-');
        file_put_contents($arq, $bin);
        $zip = new ZipArchive();
        if ($zip->open($arq) !== true) {
            @unlink($arq);
            return "ZIP INVALIDO sha1=" . sha1($bin);
        }
        $partes = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nome = $zip->getNameIndex($i);
            if (strpos($nome, 'docProps/') === 0) {
                continue;
            }
            $conteudo = (string) $zip->getFromIndex($i);
            if (substr($conteudo, 0, 5) === '%PDF-') {
                $conteudo = 'PDF sha1=' . sha1($this->pdf($conteudo));
            } elseif (!mb_check_encoding($conteudo, 'UTF-8')) {
                $conteudo = 'BINARIO sha1=' . sha1($conteudo);
            } else {
                $conteudo = $this->texto($conteudo);
            }
            $partes[$nome] = "=== $nome\n" . $conteudo;
        }
        $zip->close();
        @unlink($arq);
        ksort($partes);
        return implode("\n", $partes);
    }
}

class Registro
{
    private string $pasta;
    private $indice;
    private Normalizador $norm;
    private array $vistos = [];

    public function __construct(string $pasta, ?string $relogioApp = null, array $hashesConhecidos = [])
    {
        $this->pasta = rtrim($pasta, '/');
        @mkdir($this->pasta . '/respostas', 0777, true);
        @mkdir($this->pasta . '/tmp', 0777, true);
        $this->indice = fopen($this->pasta . '/indice.jsonl', 'w');
        $this->norm = new Normalizador($relogioApp, $hashesConhecidos);
    }

    public function normalizador(): Normalizador
    {
        return $this->norm;
    }

    public function pastaTmp(): string
    {
        return $this->pasta . '/tmp';
    }

    /**
     * @param string $id identificador estavel entre rodadas, ex. "varredura/dsz/GET financeiro"
     */
    public function registrar(string $id, Resposta $r, array $extra = []): array
    {
        if (isset($this->vistos[$id])) {
            $this->vistos[$id]++;
            $id .= ' #' . $this->vistos[$id];
        } else {
            $this->vistos[$id] = 1;
        }
        $tipo = $r->tipo();
        $corpo = $r->tokens ? str_replace($r->tokens, '<CSRF>', $r->corpo) : $r->corpo;
        if (substr($corpo, 0, 5) === '%PDF-') {
            $forma = 'pdf';
            $normalizado = $this->norm->pdf($corpo);
        } elseif (substr($corpo, 0, 4) === "PK\x03\x04") {
            $forma = 'zip';
            $normalizado = $this->norm->zip($corpo, $this->pastaTmp());
        } elseif ($corpo !== '' && !mb_check_encoding($corpo, 'UTF-8')) {
            $forma = 'binario';
            $normalizado = $corpo;
        } else {
            $forma = 'texto';
            $normalizado = $this->norm->texto($corpo);
        }
        $arquivo = 'respostas/' . $this->slug($id) . ($forma === 'pdf' ? '.pdf' : ($forma === 'binario' ? '.bin' : '.txt'));
        @mkdir(dirname($this->pasta . '/' . $arquivo), 0777, true);
        file_put_contents($this->pasta . '/' . $arquivo, $normalizado);

        $location = $r->location();
        if ($location !== null) {
            $location = preg_replace('#^https?://[^/]+#', '', $location);
        }
        $linha = [
            'id' => $id,
            'metodo' => $r->metodo,
            'caminho' => preg_replace('#^https?://[^/]+#', '', $r->url),
            'status' => $r->status,
            'location' => $location,
            'tipo' => $tipo,
            'disposition' => $this->disposition($r->cabecalho('content-disposition')),
            'forma' => $forma,
            'sha1' => sha1($normalizado),
            'tamanho' => strlen($r->corpo),
            'arquivo' => $arquivo,
            'tempo' => round($r->tempo, 3),
        ] + $extra;
        fwrite($this->indice, json_encode($linha, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        return $linha;
    }

    /** Observacao que nao e resposta HTTP (ex.: contagem de linhas, erro de passo). */
    public function anotar(string $id, array $dados): void
    {
        $linha = ['id' => $id, 'metodo' => 'NOTA', 'sha1' => sha1(json_encode($dados))] + $dados;
        fwrite($this->indice, json_encode($linha, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    }

    private function disposition(?string $d): ?string
    {
        if ($d === null) {
            return null;
        }
        return $this->norm->texto($d);
    }

    private function slug(string $id): string
    {
        $s = preg_replace('/[^A-Za-z0-9._\/-]+/', '_', $id);
        $s = trim($s, '_');
        if (strlen($s) > 180) {
            $s = substr($s, 0, 140) . '_' . substr(sha1($id), 0, 12);
        }
        return $s;
    }
}
