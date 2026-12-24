<?php

namespace App\Services\Nfse;

use App\Support\BaseEmpresa;
use Illuminate\Support\Facades\DB;

/**
 * Le o cadastro de clientes (cli) como TOMADOR da NFS-e, audita o que falta/esta errado e permite corrigir.
 *
 * O cli guarda tudo "solto": endereco numa coluna so ("Rua A, 123 - sala 4"), municipio so pelo nome, CNPJ/CPF com ou sem mascara e lixo
 * ("N", "M", ".") no lugar de vazio. Aqui isso vira o formato da DPS (logradouro/numero/complemento/bairro/CEP/IBGE) e uma lista de pendencias.
 * Erro = impede emitir (sem CPF/CNPJ valido ou nome). Aviso = a nota sai, mas sem o endereco (o endereco do tomador e opcional na DPS).
 */
class NfseCadastroService
{
    const PENDENCIAS = [
        'DOC_AUSENTE' => ['erro', 'documento', 'Sem CPF/CNPJ'],
        'DOC_INVALIDO' => ['erro', 'documento', 'CPF/CNPJ inválido'],
        'NOME_AUSENTE' => ['erro', 'nome', 'Sem nome/razão social'],
        'LOGRADOURO_AUSENTE' => ['aviso', 'logradouro', 'Sem logradouro'],
        'NUMERO_AUSENTE' => ['aviso', 'numero', 'Sem número (sai como S/N)'],
        'BAIRRO_AUSENTE' => ['aviso', 'bairro', 'Sem bairro'],
        'CEP_INVALIDO' => ['aviso', 'cep', 'CEP ausente ou inválido'],
        'UF_INVALIDA' => ['aviso', 'municipio', 'UF ausente ou inválida'],
        'MUNICIPIO_NAO_ENCONTRADO' => ['aviso', 'municipio', 'Município não encontrado no IBGE'],
        'EMAIL_INVALIDO' => ['aviso', 'email', 'E-mail inválido'],
    ];

    private MunicipiosIbge $municipios;

    public function __construct(?MunicipiosIbge $m = null)
    {
        $this->municipios = $m ?: new MunicipiosIbge();
    }

    private function db()
    {
        return DB::connection(BaseEmpresa::nome());
    }

    /* ------------------------------------------------------------------ leitura do cadastro */

    /** Vazio de verdade: o cadastro antigo tem "N", "M", "." e afins no lugar de vazio. */
    public static function limpo($v): ?string
    {
        $v = trim((string) $v);
        if ($v === '' || preg_match('~^[.\-_/\s]+$~', $v)) {
            return null;
        }

        return in_array(MunicipiosIbge::normalizar($v), ['', 'N', 'NN', 'M', 'X', 'XX', '0', '00', 'NULL', 'NAO', 'NAO TEM', 'SI', 'S I'], true) ? null : $v;
    }

    public static function digitos($v): string
    {
        return preg_replace('/\D/', '', (string) $v);
    }

    public static function cpfValido(string $d): bool
    {
        if (! preg_match('/^\d{11}$/', $d) || preg_match('/^(\d)\1{10}$/', $d)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            for ($s = 0, $i = 0; $i < $t; $i++) {
                $s += (int) $d[$i] * (($t + 1) - $i);
            }
            if ((int) $d[$t] !== ((10 * $s) % 11) % 10) {
                return false;
            }
        }

        return true;
    }

    public static function cnpjValido(string $d): bool
    {
        if (! preg_match('/^\d{14}$/', $d) || preg_match('/^(\d)\1{13}$/', $d)) {
            return false;
        }
        foreach ([[12, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]], [13, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]]] as [$pos, $pesos]) {
            $s = 0;
            foreach ($pesos as $i => $p) {
                $s += (int) $d[$i] * $p;
            }
            $r = $s % 11;
            if ((int) $d[$pos] !== ($r < 2 ? 0 : 11 - $r)) {
                return false;
            }
        }

        return true;
    }

    public static function formatarDocumento(string $d): string
    {
        if (strlen($d) === 14) {
            return preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $d);
        }

        return strlen($d) === 11 ? preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $d) : $d;
    }

    /** "Rua A, 123 - sala 4" => [logradouro, numero, complemento]. Sem numero reconhecivel, tudo vira logradouro. */
    public static function dividirEndereco(?string $e): array
    {
        $e = self::limpo($e);
        if ($e === null) {
            return [null, null, null];
        }
        if (preg_match('/^(.*?)[,\s]+(?:n[º°o]?\.?\s*)?(s\/?n|\d+[A-Za-z]?)\b\s*(?:[-–,]\s*(.+))?$/iu', $e, $m) && trim($m[1], " ,-") !== '') {
            $num = preg_match('/^s\/?n$/i', $m[2]) ? 'S/N' : strtoupper($m[2]);

            return [trim($m[1], " ,-"), $num, isset($m[3]) && trim($m[3]) !== '' ? trim($m[3]) : null];
        }

        return [$e, null, null];
    }

    public static function montarEndereco(?string $logradouro, ?string $numero, ?string $complemento): string
    {
        $e = trim((string) $logradouro);
        if (trim((string) $numero) !== '') {
            $e .= ', '.trim($numero);
        }
        if (trim((string) $complemento) !== '') {
            $e .= ' - '.trim($complemento);
        }

        return $e;
    }

    /** Linha do cli => tomador no formato da DPS + pendencias. */
    public function tomador($cli): array
    {
        $c = (array) $cli;
        $doc = self::digitos(self::limpo($c['Cnpj'] ?? null));
        $tipo = strlen($doc) === 14 ? 'cnpj' : (strlen($doc) === 11 ? 'cpf' : null);
        $nome = self::limpo($c['Razao'] ?? null) ?? self::limpo($c['Nome'] ?? null);
        [$logr, $nro, $cpl] = self::dividirEndereco($c['Ender'] ?? null);
        $bairro = self::limpo($c['Bairro'] ?? null);
        $cepDig = self::digitos(self::limpo($c['Cep'] ?? null));
        $cep = strlen($cepDig) === 8 ? $cepDig : null;
        $ufRaw = strtoupper((string) self::limpo($c['Uf'] ?? null));
        $uf = in_array($ufRaw, MunicipiosIbge::UFS, true) ? $ufRaw : null;
        $munRaw = self::limpo($c['Mun'] ?? null);
        $mun = $munRaw ? $this->municipios->resolver($munRaw, $uf) : null;
        if (! $uf && $mun) {
            $uf = $mun['uf'];
        }
        $emailRaw = self::limpo($c['Email'] ?? null);
        $email = $emailRaw && filter_var($emailRaw, FILTER_VALIDATE_EMAIL) ? $emailRaw : null;
        $fone = self::digitos($c['Fone'] ?? '');

        $p = [];
        $add = function (string $cod) use (&$p) {
            [$g, $campo, $msg] = self::PENDENCIAS[$cod];
            $p[] = ['codigo' => $cod, 'gravidade' => $g, 'campo' => $campo, 'mensagem' => $msg];
        };
        if ($doc === '') {
            $add('DOC_AUSENTE');
        } elseif (! (($tipo === 'cnpj' && self::cnpjValido($doc)) || ($tipo === 'cpf' && self::cpfValido($doc)))) {
            $add('DOC_INVALIDO');
        }
        if (! $nome) {
            $add('NOME_AUSENTE');
        }
        if (! $logr) {
            $add('LOGRADOURO_AUSENTE');
        } elseif (! $nro) {
            $add('NUMERO_AUSENTE');
        }
        if (! $bairro) {
            $add('BAIRRO_AUSENTE');
        }
        if (! $cep) {
            $add('CEP_INVALIDO');
        }
        if (! $uf) {
            $add('UF_INVALIDA');
        }
        if (! $mun) {
            $add('MUNICIPIO_NAO_ENCONTRADO');
        }
        if ($emailRaw && ! $email) {
            $add('EMAIL_INVALIDO');
        }

        return [
            'id' => (int) ($c['Cod'] ?? 0), 'nome' => $nome, 'documento' => $doc, 'tipo' => $tipo, 'email' => $email ?? $emailRaw, 'fone' => $fone,
            'logradouro' => $logr, 'numero' => $nro, 'complemento' => $cpl, 'bairro' => $bairro, 'cep' => $cep ?? ($cepDig ?: null),
            'cod_municipio' => $mun['codigo'] ?? null, 'municipio' => $mun['nome'] ?? $munRaw, 'uf' => $uf,
            'endereco_completo' => (bool) ($logr && $bairro && $cep && $mun),
            'cadastro' => ['Ender' => $c['Ender'] ?? null, 'Bairro' => $c['Bairro'] ?? null, 'Mun' => $c['Mun'] ?? null, 'Uf' => $c['Uf'] ?? null, 'Cep' => $c['Cep'] ?? null,
                'Cnpj' => $c['Cnpj'] ?? null, 'Email' => $c['Email'] ?? null],
            'pendencias' => $p,
            'situacao' => collect($p)->contains('gravidade', 'erro') ? 'erro' : ($p ? 'aviso' : 'ok'),
        ];
    }

    private const COLUNAS = ['Cod', 'Razao', 'Nome', 'Cnpj', 'Email', 'Fone', 'Ender', 'Bairro', 'Mun', 'Uf', 'Cep', 'Cli'];

    public function cliente(int $cod): ?array
    {
        $r = $this->db()->table('cli')->where('Cod', $cod)->first(self::COLUNAS);

        return $r ? $this->tomador($r) : null;
    }

    /** Busca para preencher o tomador da nota (nome ou CPF/CNPJ). Clientes primeiro. */
    public function buscar(string $termo): array
    {
        $termo = trim($termo);
        if (mb_strlen($termo) < 2) {
            return [];
        }
        $b = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $termo).'%';
        $dig = self::digitos($termo);
        $linhas = $this->db()->table('cli')->where(function ($w) use ($b, $dig) {
            $w->where('Razao', 'like', $b)->orWhere('Nome', 'like', $b);
            if (strlen($dig) >= 3) {
                $w->orWhere('Cnpj', 'like', '%'.$dig.'%')->orWhere('Cnpj', 'like', '%'.preg_replace('/^(\d{2})(\d{3})(\d{3}).*/', '$1.$2.$3', $dig).'%');
            }
        })->orderByDesc('Cli')->orderBy('Razao')->limit(15)->get(self::COLUNAS);

        return $linhas->map(fn ($r) => $this->tomador($r))->all();
    }

    /* ------------------------------------------------------------------ auditoria */

    /**
     * Varre o cadastro e devolve contadores (do universo inteiro) + a pagina pedida.
     * Filtros: q (nome/doc), pendencia (codigo), situacao (erro|aviso|ok|pendente), escopo (clientes|todos), pagina.
     */
    public function auditar(array $f = []): array
    {
        $escopo = ($f['escopo'] ?? 'clientes') === 'todos' ? 'todos' : 'clientes';
        $q = $this->db()->table('cli')->orderBy('Cod');
        if ($escopo === 'clientes') {
            $q->where('Cli', '!=', 0);
        }
        $busca = MunicipiosIbge::normalizar($f['q'] ?? '');
        $buscaDig = self::digitos($f['q'] ?? '');
        $sit = $f['situacao'] ?? '';
        $pend = $f['pendencia'] ?? '';
        $por = 50;

        $cont = ['clientes' => 0, 'ok' => 0, 'erro' => 0, 'aviso' => 0, 'por_pendencia' => array_fill_keys(array_keys(self::PENDENCIAS), 0)];
        $filtrados = [];
        $q->chunk(500, function ($rows) use (&$cont, &$filtrados, $busca, $buscaDig, $sit, $pend) {
            foreach ($rows as $r) {
                $t = $this->tomador($r);
                $cont['clientes']++;
                $cont[$t['situacao']]++;
                foreach ($t['pendencias'] as $p) {
                    $cont['por_pendencia'][$p['codigo']]++;
                }
                if ($busca !== '' && ! str_contains(MunicipiosIbge::normalizar($t['nome']), $busca) && ($buscaDig === '' || ! str_contains($t['documento'], $buscaDig))) {
                    continue;
                }
                if ($sit === 'pendente' ? $t['situacao'] === 'ok' : ($sit !== '' && $t['situacao'] !== $sit)) {
                    continue;
                }
                if ($pend !== '' && ! collect($t['pendencias'])->contains('codigo', $pend)) {
                    continue;
                }
                $filtrados[] = $t;
            }
        });

        $total = count($filtrados);
        $paginas = max(1, (int) ceil($total / $por));
        $pagina = min(max(1, (int) ($f['pagina'] ?? 1)), $paginas);
        $itens = array_map(function ($t) {
            unset($t['cadastro']);

            return $t;
        }, array_slice($filtrados, ($pagina - 1) * $por, $por));

        return ['contadores' => $cont, 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas, 'itens' => $itens, 'pendencias' => array_map(fn ($v) => $v[2], self::PENDENCIAS)];
    }

    /* ------------------------------------------------------------------ correcao */

    /**
     * Corrige o cadastro do cliente (cli) a partir da tela. Valida tudo, grava no formato do cadastro (Ender = "logradouro, numero - complemento",
     * municipio em MAIUSCULAS, CEP so digitos, CNPJ/CPF com mascara) e registra antes/depois em nfse_cadastro_correcoes.
     *
     * @param  array  $d  documento?, email?, fone?, logradouro, numero?, complemento?, bairro, cep, cod_municipio
     */
    public function corrigir(int $cod, array $d, ?int $usuarioId = null): array
    {
        $atual = $this->db()->table('cli')->where('Cod', $cod)->first(self::COLUNAS);
        if (! $atual) {
            throw new NfseException('Cliente não encontrado.');
        }
        $novo = [];

        if (isset($d['documento']) && trim((string) $d['documento']) !== '') {
            $doc = self::digitos($d['documento']);
            if (! (self::cnpjValido($doc) || self::cpfValido($doc))) {
                throw new NfseException('CPF/CNPJ inválido (confira os dígitos).');
            }
            $novo['Cnpj'] = self::formatarDocumento($doc);
        }
        if (isset($d['email']) && trim((string) $d['email']) !== '') {
            if (! filter_var(trim($d['email']), FILTER_VALIDATE_EMAIL)) {
                throw new NfseException('E-mail inválido.');
            }
            $novo['Email'] = trim($d['email']);
        }
        if (isset($d['fone']) && trim((string) $d['fone']) !== '') {
            $novo['Fone'] = self::digitos($d['fone']);
        }

        // endereco: ou vem completo, ou nao mexe (meia correcao deixaria o cadastro pior que o original)
        $temEndereco = collect(['logradouro', 'bairro', 'cep', 'cod_municipio'])->contains(fn ($k) => isset($d[$k]) && trim((string) $d[$k]) !== '');
        if ($temEndereco) {
            $faltam = collect(['logradouro' => 'logradouro', 'bairro' => 'bairro', 'cep' => 'CEP', 'cod_municipio' => 'município'])
                ->filter(fn ($rot, $k) => ! isset($d[$k]) || trim((string) $d[$k]) === '')->values()->all();
            if ($faltam) {
                throw new NfseException('Para corrigir o endereço informe também: '.implode(', ', $faltam).'.');
            }
            $cep = self::digitos($d['cep']);
            if (strlen($cep) !== 8) {
                throw new NfseException('CEP precisa ter 8 dígitos.');
            }
            $mun = $this->municipios->porCodigo(self::digitos($d['cod_municipio']));
            if (! $mun) {
                throw new NfseException('Município não encontrado na tabela do IBGE.');
            }
            $novo['Ender'] = mb_substr(self::montarEndereco($d['logradouro'], $d['numero'] ?? null, $d['complemento'] ?? null), 0, 255);
            $novo['Bairro'] = trim($d['bairro']);
            $novo['Cep'] = $cep;
            $novo['Mun'] = mb_strtoupper($mun['nome']);
            $novo['Uf'] = $mun['uf'];
        }
        if (! $novo) {
            throw new NfseException('Nada para corrigir: informe ao menos um campo.');
        }

        $antes = array_intersect_key((array) $atual, $novo);
        $mudou = array_filter($novo, fn ($v, $k) => (string) $v !== (string) ($antes[$k] ?? ''), ARRAY_FILTER_USE_BOTH);
        if (! $mudou) {
            return ['ok' => true, 'mensagem' => 'Nenhuma alteração: o cadastro já estava assim.', 'cliente' => $this->cliente($cod)];
        }

        $this->db()->transaction(function () use ($cod, $mudou, $antes, $usuarioId) {
            $this->db()->table('cli')->where('Cod', $cod)->update($mudou + ['updated_at' => now()]);
            $this->db()->table('nfse_cadastro_correcoes')->insert([
                'cli_cod' => $cod, 'usuario_id' => $usuarioId, 'antes' => json_encode(array_intersect_key($antes, $mudou), JSON_UNESCAPED_UNICODE),
                'depois' => json_encode($mudou, JSON_UNESCAPED_UNICODE), 'created_at' => now(),
            ]);
        });

        return ['ok' => true, 'mensagem' => 'Cadastro do cliente corrigido.', 'cliente' => $this->cliente($cod)];
    }
}
