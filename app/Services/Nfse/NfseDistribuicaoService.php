<?php

namespace App\Services\Nfse;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NFS-e recebidas: busca incremental por NSU no Ambiente de Dados Nacional com o A1 da empresa (somente leitura),
 * guarda os XMLs no banco e aplica os cancelamentos. Funciona por base (empresa).
 */
class NfseDistribuicaoService
{
    const TAMANHO_LOTE = 50;

    public NfseClient $client;

    /** @var callable function(string $cnpj): array certificado PEM */
    private $certificado;

    public function __construct(private string $base, ?NfseClient $client = null, ?callable $certificado = null)
    {
        $this->client = $client ?: new NfseClient();
        $this->certificado = $certificado ?: fn (string $cnpj) => (new CertificadoNfse())->carregar($cnpj);
    }

    private function db()
    {
        return DB::connection($this->base);
    }

    public function instalado(): bool
    {
        return Schema::connection($this->base)->hasTable('nfse_recebidas');
    }

    public function cnpj(): string
    {
        $c = preg_replace('/\D/', '', (string) $this->db()->table('empresa')->orderBy('id')->value('cnpj'));
        if (strlen($c) !== 14) {
            throw new NfseException('Cadastre o CNPJ da empresa antes de buscar as NFS-e recebidas.');
        }

        return $c;
    }

    /**
     * Le ate $maxLotes lotes a partir do ultimo NSU guardado.
     *
     * @return array{notas:int,eventos:int,ultimo_nsu:int,mais:bool}
     */
    public function sincronizar(int $maxLotes = 5): array
    {
        $trava = Cache::lock('nfse_adn_'.$this->base, 600);
        if (!$trava->get()) {
            throw new NfseException('Já existe uma busca de NFS-e recebidas em andamento nesta empresa.');
        }
        try {
            return $this->ler($maxLotes);
        } finally {
            $trava->release();
        }
    }

    private function ler(int $maxLotes): array
    {
        $cnpj = $this->cnpj();
        $pem = ($this->certificado)($cnpj);
        $ult = (int) $this->db()->table('nfse_dist_controle')->where('cnpj', $cnpj)->value('ultimo_nsu');
        $r = ['notas' => 0, 'eventos' => 0, 'ultimo_nsu' => $ult, 'mais' => false];

        for ($n = 0; $n < $maxLotes; $n++) {
            [$http, $corpo] = $this->client->distribuicao($ult, $cnpj, $pem);
            $j = json_decode($corpo, true);
            $status = is_array($j) ? (string) ($j['StatusProcessamento'] ?? '') : '';
            if (str_starts_with($status, 'NENHUM')) {
                $this->controle($cnpj, $ult, $status);
                $r['mais'] = false;
                break;
            }
            if ($http !== 200 || $status !== 'DOCUMENTOS_LOCALIZADOS') {
                $erro = trim(($status ?: 'HTTP '.$http).' '.implode(' ', array_map(fn ($e) => ($e['Codigo'] ?? '').' '.($e['Descricao'] ?? ''), (array) ($j['Erros'] ?? []))));
                $this->controle($cnpj, $ult, $erro);
                throw new NfseException($http === 429 ? 'O Ambiente Nacional pediu para aguardar (muitas consultas). Tente mais tarde.' : 'O Ambiente Nacional rejeitou a consulta: '.$erro);
            }
            $lote = (array) ($j['LoteDFe'] ?? []);
            $maior = $ult;
            $this->db()->transaction(function () use ($lote, $cnpj, &$maior, &$r) {
                foreach ($lote as $d) {
                    $nsu = (int) ($d['NSU'] ?? 0);
                    $tipo = $this->gravar($d, $nsu, $cnpj);
                    if ($tipo) {
                        $r[$tipo]++;
                    }
                    $maior = max($maior, $nsu);
                }
            });
            $avancou = $maior > $ult;
            $ult = $maior;
            $this->controle($cnpj, $ult, $status);
            $r['ultimo_nsu'] = $ult;
            $r['mais'] = $avancou && count($lote) >= self::TAMANHO_LOTE;
            if (!$r['mais']) {
                break;
            }
        }

        return $r;
    }

    private function controle(string $cnpj, int $nsu, string $status): void
    {
        $dados = ['ultimo_nsu' => $nsu, 'ultima_consulta' => now(), 'ultimo_status' => mb_substr($status, 0, 250), 'updated_at' => now()];
        if ($this->db()->table('nfse_dist_controle')->where('cnpj', $cnpj)->exists()) {
            $this->db()->table('nfse_dist_controle')->where('cnpj', $cnpj)->update($dados);
        } else {
            $this->db()->table('nfse_dist_controle')->insert($dados + ['cnpj' => $cnpj, 'created_at' => now()]);
        }
    }

    /** @return string|null 'notas' ou 'eventos' quando gravou algo */
    private function gravar(array $d, int $nsu, string $cnpj): ?string
    {
        $xml = @gzdecode((string) base64_decode((string) ($d['ArquivoXml'] ?? ''), true));
        if ($xml === false || $xml === '' || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return null;
        }
        $chave = preg_replace('/[^0-9A-Z]/', '', (string) ($d['ChaveAcesso'] ?? ''));
        if (strlen($chave) !== 50) {
            return null;
        }

        if (strtoupper((string) ($d['TipoDocumento'] ?? '')) !== 'NFSE') {
            $tipo = strtoupper((string) ($d['TipoEvento'] ?? $d['TipoDocumento'] ?? ''));
            if (!$this->db()->table('nfse_recebidas_eventos')->where('nsu', $nsu)->exists()) {
                $this->db()->table('nfse_recebidas_eventos')->insert(['nsu' => $nsu, 'chave' => $chave, 'tipo' => mb_substr($tipo, 0, 80), 'xml' => $xml, 'created_at' => now()]);
            }
            if ($this->cancela($tipo)) {
                $this->db()->table('nfse_recebidas')->where('chave', $chave)->update(['cancelada' => 1, 'updated_at' => now()]);
            }

            return 'eventos';
        }

        $dados = $this->lerXml($xml, $cnpj);
        if (!$dados) {
            return null;
        }
        $cancelada = $this->db()->table('nfse_recebidas_eventos')->where('chave', $chave)->pluck('tipo')->contains(fn ($t) => $this->cancela((string) $t));
        $dados += ['nsu' => $nsu, 'xml' => $xml, 'cancelada' => $cancelada ? 1 : 0, 'updated_at' => now()];
        if ($this->db()->table('nfse_recebidas')->where('chave', $chave)->exists()) {
            $this->db()->table('nfse_recebidas')->where('chave', $chave)->update($dados);
        } else {
            $this->db()->table('nfse_recebidas')->insert($dados + ['chave' => $chave, 'created_at' => now()]);
        }

        return 'notas';
    }

    /** Cancelamento efetivado; pedidos em analise ou indeferidos nao cancelam a nota. */
    private function cancela(string $tipo): bool
    {
        return str_starts_with($tipo, 'CANCELAMENTO') && !str_contains($tipo, 'INDEFERIDO');
    }

    public function lerXml(string $xml, string $cnpjEmpresa): ?array
    {
        $doc = new \DOMDocument();
        $ant = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($ant);
        if (!$ok) {
            return null;
        }
        $x = new \DOMXPath($doc);
        $v = function (string $caminho) use ($x): ?string {
            // caminho por nomes locais, a partir de qualquer ponto (o XML usa namespace padrao)
            $q = '';
            foreach (explode('/', $caminho) as $i => $p) {
                $q .= ($i ? '/' : '//')."*[local-name()='$p']";
            }
            $n = $x->query($q);

            return $n && $n->length ? trim($n->item(0)->textContent) : null;
        };
        $digitos = fn (?string $s) => $s === null ? null : (preg_replace('/\D/', '', $s) ?: null);
        $prest = $digitos($v('infNFSe/emit/CNPJ') ?? $v('infNFSe/emit/CPF') ?? $v('infDPS/prest/CNPJ'));
        $toma = $digitos($v('infDPS/toma/CNPJ') ?? $v('infDPS/toma/CPF'));
        $raiz = substr($cnpjEmpresa, 0, 8);
        $dh = $v('infDPS/dhEmi') ?? $v('infNFSe/dhProc');
        $compet = $v('infDPS/dCompet');
        $corta = fn (?string $s, int $n) => $s === null ? null : mb_substr($s, 0, $n);

        return [
            'papel' => $toma && str_starts_with($toma, $raiz) ? 'tomador' : ($prest && str_starts_with($prest, $raiz) ? 'prestador' : 'outro'),
            'numero' => $corta($v('infNFSe/nNFSe'), 20),
            'prestador_cnpj' => $prest, 'prestador_nome' => $corta($v('infNFSe/emit/xNome') ?? $v('infDPS/prest/xNome'), 150),
            'tomador_cnpj' => $toma, 'tomador_nome' => $corta($v('infDPS/toma/xNome'), 150),
            'dh_emissao' => $dh && strtotime($dh) ? date('Y-m-d H:i:s', strtotime($dh)) : null,
            'competencia' => $compet && preg_match('/^\d{4}-\d{2}-\d{2}/', $compet) ? substr($compet, 0, 10) : null,
            'municipio' => $corta($v('infNFSe/xLocEmi'), 80),
            'c_trib_nac' => $corta($v('serv/cServ/cTribNac'), 10),
            'descricao' => $corta($v('serv/cServ/xDescServ'), 4000),
            'valor_servico' => (float) ($v('infDPS/valores/vServPrest/vServ') ?? 0),
            'valor_liquido' => (float) ($v('infNFSe/valores/vLiq') ?? 0),
            'valor_cbs' => (float) ($v('totCIBS/gCBS/vCBS') ?? 0),
        ];
    }

    /* ------------------------------------------------------------------ tela */

    public function listar(array $f): array
    {
        $q = $this->db()->table('nfse_recebidas')->where('papel', 'tomador');
        if (!empty($f['busca'])) {
            $b = trim((string) $f['busca']);
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $b).'%';
            $dig = preg_replace('/\D/', '', $b);
            $q->where(function ($w) use ($like, $dig, $b) {
                $w->where('prestador_nome', 'like', $like)->orWhere('descricao', 'like', $like)->orWhere('numero', $b);
                if (strlen($dig) >= 8) {
                    $w->orWhere('prestador_cnpj', 'like', "%$dig%")->orWhere('chave', 'like', "%$dig%");
                }
            });
        }
        foreach (['de' => '>=', 'ate' => '<='] as $k => $op) {
            if (!empty($f[$k]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $f[$k])) {
                $q->where('dh_emissao', $op, $f[$k].($k === 'de' ? ' 00:00:00' : ' 23:59:59'));
            }
        }
        if (!empty($f['ativas'])) {
            $q->where('cancelada', 0);
        }
        $total = (clone $q)->count();
        $soma = (float) (clone $q)->where('cancelada', 0)->sum('valor_servico');
        $liquido = (float) (clone $q)->where('cancelada', 0)->sum('valor_liquido');
        $cbs = (float) (clone $q)->where('cancelada', 0)->sum('valor_cbs');
        $paginas = max(1, (int) ceil($total / 50));
        $pagina = max(1, min($paginas, (int) ($f['pagina'] ?? 1)));
        $colunas = ['id', 'chave', 'numero', 'prestador_cnpj', 'prestador_nome', 'dh_emissao', 'competencia', 'municipio', 'descricao', 'valor_servico', 'valor_liquido', 'valor_cbs', 'cancelada'];
        $comNota = Schema::connection($this->base)->hasColumn('nfse_recebidas', 'id_nfc');
        $notas = $q->orderByDesc('dh_emissao')->orderByDesc('id')->forPage($pagina, 50)->get($comNota ? array_merge($colunas, ['id_nfc']) : $colunas);
        if ($comNota) {
            $lanc = (new NfseEntradaService($this->base))->lancamentos($notas->all());
            foreach ($notas as $n) {
                $n->lancamento = $lanc[(int) $n->id] ?? null;
            }
        }
        $c = $this->db()->table('nfse_dist_controle')->orderByDesc('ultima_consulta')->first();

        return ['notas' => $notas->all(), 'total' => $total, 'soma' => round($soma, 2), 'soma_liquido' => round($liquido, 2), 'soma_cbs' => round($cbs, 2), 'pagina' => $pagina, 'paginas' => $paginas,
            'controle' => $c ? ['ultimo_nsu' => (int) $c->ultimo_nsu, 'ultima_consulta' => $c->ultima_consulta, 'status' => $c->ultimo_status] : null];
    }

    public function xml(int $id): ?object
    {
        return $this->db()->table('nfse_recebidas')->where('id', $id)->first(['chave', 'xml']);
    }
}
