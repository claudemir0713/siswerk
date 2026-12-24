<?php

namespace App\Services\Cbs;

use App\Support\BaseEmpresa;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Apuracao CBS (debitos e creditos): credencial, consulta assincrona na Receita, importacao do retorno e dados da tela.
 * Funciona por base (empresa). Na tela a base vem da sessao; no command/fila ela e passada no construtor.
 */
class CbsService
{
    const PENDENTES = ['ENVIADA', 'PENDENTE', 'EM_PROCESSAMENTO'];
    const SITUACOES = ['ENVIADA' => 'Enviada', 'PENDENTE' => 'Pendente', 'EM_PROCESSAMENTO' => 'Processando', 'CONCLUIDA' => 'Concluída', 'IMPORTADA' => 'Importada', 'ERRO' => 'Erro', 'EXPIRADA' => 'Expirada'];
    const DOCUMENTOS = [55 => 'NF-e', 57 => 'CT-e', 62 => 'NFCom', 63 => 'BP-e', 64 => 'GTV-e', 65 => 'NFC-e', 66 => 'NF3-e', 67 => 'CT-e OS', 91 => 'NFS-e', 92 => 'NFS-e Via', 93 => 'BP-e TM', 94 => 'DERE', 97 => 'CT-e Simp.'];
    const ORIGENS = [0 => 'Normal', 20 => 'Devolução (PCONT)', 21 => 'Devolução (RAD)', 22 => 'Devolução (crédito)', 30 => 'Cancelamento (crédito)', 31 => 'Cancelamento (RAD)',
        32 => 'Cancelamento (PCONT)', 50 => 'Perecimento transp. FOB', 51 => 'Perecimento transp. CIF', 52 => 'Dev. perecimento CIF (PCONT)', 53 => 'Dev. perecimento CIF (RAD)',
        54 => 'Dev. perecimento CIF (crédito)', 55 => 'Nota de crédito multa/juros'];

    private string $base;

    public CbsClient $client;

    public function __construct(?string $base = null, ?CbsClient $client = null)
    {
        $this->base = $base ?: BaseEmpresa::nome();
        $this->client = $client ?: new CbsClient();
    }

    private function db()
    {
        return DB::connection($this->base);
    }

    public function instalado(): bool
    {
        return Schema::connection($this->base)->hasTable('cbs_itens');
    }

    /* ------------------------------------------------------------------ credencial */

    public function credencial(): ?object
    {
        return $this->db()->table('cbs_credenciais')->where('ativo', 1)->orderByDesc('id')->first();
    }

    /** Nunca devolve o secret. */
    public function credencialResumo(): array
    {
        $c = $this->credencial();
        $empresa = $this->db()->table('empresa')->orderBy('id')->first();

        return [
            'configurada' => (bool) $c,
            'cnpj' => $c->cnpj ?? null,
            'client_id' => $c ? $this->mascarar($c->client_id) : null,
            'cnpj_empresa' => $empresa ? preg_replace('/\D/', '', (string) $empresa->cnpj) : null,
        ];
    }

    private function mascarar(string $s): string
    {
        return strlen($s) <= 8 ? str_repeat('•', strlen($s)) : substr($s, 0, 4).str_repeat('•', 6).substr($s, -4);
    }

    /**
     * Troca a credencial da empresa. Tenta validar na Receita antes: se ela RECUSA (400/401) nao troca, porque a nova nao funciona.
     * Se a validacao nao e possivel (limite de 2 tokens por hora, rede ou erro da Receita) ou se $validar for false, troca mesmo
     * assim e avisa, para a troca nunca ficar presa. @return array{validada:bool,aviso:?string}
     */
    public function salvarCredencial(string $cnpj, string $clientId, string $secret, bool $validar = true): array
    {
        $cnpj = preg_replace('/\D/', '', $cnpj);
        if (strlen($cnpj) !== 14) {
            throw new CbsException('Informe o CNPJ completo (14 dígitos) da matriz.');
        }
        $clientId = trim($clientId);
        $secret = trim($secret);
        if ($clientId === '' || $secret === '') {
            throw new CbsException('Informe o client_id e o client_secret gerados no portal da Receita.');
        }
        $antiga = $this->credencial();
        $igual = false;
        if ($antiga && $antiga->client_id === $clientId) {
            try {
                $igual = Crypt::decryptString($antiga->client_secret_cript) === $secret;
            } catch (\Throwable $e) {
                $igual = false;
            }
        }
        if ($igual && $antiga->cnpj === $cnpj) {
            // nada mudou: nao gasta token (a Receita permite so 2 por hora por credencial)
            return $this->validarToken($clientId, $secret, $validar);
        }
        if ($antiga && $antiga->client_id === $clientId && !$igual) {
            $this->client->esquecerToken($clientId);     // mesmo client_id com secret novo: o token guardado nao vale mais
        }
        $r = $this->validarToken($clientId, $secret, $validar);
        $this->db()->transaction(function () use ($cnpj, $clientId, $secret) {
            $this->db()->table('cbs_credenciais')->where('ativo', 1)->update(['ativo' => 0, 'client_secret_cript' => '', 'updated_at' => now()]);
            $this->db()->table('cbs_credenciais')->insert(['cnpj' => $cnpj, 'client_id' => $clientId, 'client_secret_cript' => Crypt::encryptString($secret), 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
        });

        return $r;
    }

    /** @return array{validada:bool,aviso:?string} lanca so quando a Receita recusa a credencial */
    private function validarToken(string $clientId, string $secret, bool $validar): array
    {
        if (!$validar) {
            return ['validada' => false, 'aviso' => 'Salva sem validar na Receita.'];
        }
        try {
            $this->client->token($clientId, $secret);

            return ['validada' => true, 'aviso' => null];
        } catch (CbsException $e) {
            if ($e->codigoApi === 'TOKEN' && in_array($e->getCode(), [400, 401], true)) {
                throw $e;
            }

            return ['validada' => false, 'aviso' => $e->getMessage()];
        }
    }

    /** Valida as credenciais com um token (reaproveita o token guardado: a Receita permite so 2 por hora por credencial). */
    public function testarCredencial(): void
    {
        [$c, $secret] = $this->credencialClara();
        $this->client->token($c->client_id, $secret);
    }

    private function credencialClara(): array
    {
        $c = $this->credencial();
        if (!$c) {
            throw new CbsException('Cadastre as credenciais da Receita (client_id e client_secret) antes de consultar.');
        }
        try {
            return [$c, Crypt::decryptString($c->client_secret_cript)];
        } catch (\Throwable $e) {
            throw new CbsException('Não foi possível ler o client_secret gravado. Cadastre as credenciais novamente.');
        }
    }

    /* ------------------------------------------------------------------ consulta */

    public function cotaUsada(string $tipo): int
    {
        return (int) $this->db()->table('cbs_solicitacoes')->where('tipo', $tipo)->where('enviada_em', '>=', Carbon::today())->count();
    }

    /** Pode haver so uma consulta em andamento por tipo; respeita a cota diaria (4 por API/credencial). */
    public function solicitar(string $tipo, bool $automatica = false): int
    {
        if (!isset(config('cbs.tipos')[$tipo])) {
            throw new CbsException('Tipo de consulta inválido.');
        }
        if ($this->db()->table('cbs_solicitacoes')->where('tipo', $tipo)->whereIn('situacao', self::PENDENTES)->exists()) {
            throw new CbsException('Já existe uma consulta de '.($tipo === 'debito' ? 'débitos' : 'créditos').' em andamento. Aguarde a conclusão.');
        }
        $limite = $automatica ? (int) config('cbs.cota_automatica') : (int) config('cbs.cota_diaria');
        if ($this->cotaUsada($tipo) >= $limite) {
            throw new CbsException('Cota diária da Receita atingida para esta consulta ('.$limite.' de '.config('cbs.cota_diaria').' por dia). Tente amanhã.');
        }
        [$c, $secret] = $this->credencialClara();
        $ni = substr($c->cnpj, 0, 8);
        $token = $this->client->token($c->client_id, $secret);
        $r = $this->client->solicitar($tipo, $ni, $token);

        return (int) $this->db()->table('cbs_solicitacoes')->insertGetId([
            'tipo' => $tipo, 'ni' => $ni, 'tiquete' => $r['tiquete'], 'situacao' => 'ENVIADA', 'enviada_em' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Atualiza as solicitacoes pendentes (polling) e importa as concluidas.
     * Importar nao conta na cota de consultas (situacao e download sao outras chamadas).
     *
     * @return array{atualizadas:int,importadas:int,erros:string[]}
     */
    public function atualizar(): array
    {
        $r = ['atualizadas' => 0, 'importadas' => 0, 'erros' => []];
        $abertas = $this->db()->table('cbs_solicitacoes')->where(function ($q) {
            $q->whereIn('situacao', self::PENDENTES)->orWhere('situacao', 'CONCLUIDA');
        })->orderBy('id')->get();
        if ($abertas->isEmpty()) {
            return $r;
        }
        [$c, $secret] = $this->credencialClara();
        $token = $this->client->token($c->client_id, $secret);

        foreach ($abertas as $s) {
            try {
                if (in_array($s->situacao, self::PENDENTES, true)) {
                    $sit = $this->client->situacao($s->tiquete, $token);
                    $this->db()->table('cbs_solicitacoes')->where('id', $s->id)->update([
                        'situacao' => $sit['situacao'], 'codigo_erro' => $sit['codigo_erro'], 'mensagem_erro' => $sit['mensagem_erro'],
                        'concluida_em' => $sit['situacao'] === 'CONCLUIDA' ? now() : null, 'updated_at' => now(),
                    ]);
                    $r['atualizadas']++;
                    if ($sit['situacao'] !== 'CONCLUIDA') {
                        continue;
                    }
                }
                $n = $this->importar($s->id, $s->tipo, $this->baixarEGuardar($s, $token));
                $this->db()->table('cbs_solicitacoes')->where('id', $s->id)->update(['situacao' => 'IMPORTADA', 'itens' => $n, 'updated_at' => now()]);
                $r['importadas']++;
            } catch (CbsException $e) {
                $r['erros'][] = $e->getMessage();
                // arquivo disponivel por 48 h: se sumiu, a solicitacao nao tem mais jeito
                if ($e->codigoApi === 'ARQUIVO_INDISPONIVEL' && $s->situacao === 'CONCLUIDA') {
                    $this->db()->table('cbs_solicitacoes')->where('id', $s->id)->update(['situacao' => 'ERRO', 'codigo_erro' => 'ARQUIVO_INDISPONIVEL', 'mensagem_erro' => 'Arquivo expirou antes de ser baixado.', 'updated_at' => now()]);
                }
            }
        }

        return $r;
    }

    /* ------------------------------------------------------------------ arquivo original */

    /** Disco privado (storage/app), separado por base. Nunca fica na pasta publica. */
    public function caminhoArquivo(int $id, string $tipo): string
    {
        return "cbs/{$this->base}/{$id}-{$tipo}.json";
    }

    /** Baixa o retorno e guarda o original antes de interpretar (mesmo que o JSON venha fora do esperado). */
    private function baixarEGuardar(object $s, string $token): array
    {
        try {
            return $this->client->baixar($s->tiquete, $token);
        } finally {
            if ($this->client->ultimoBruto !== null) {
                Storage::disk('local')->put($this->caminhoArquivo((int) $s->id, $s->tipo), $this->client->ultimoBruto);
            }
        }
    }

    /** Baixa de novo o retorno de uma consulta ja concluida (a Receita mantem o arquivo por 48 h) e reimporta. Nao gasta cota de consulta. */
    public function rebaixar(int $id): int
    {
        $s = $this->db()->table('cbs_solicitacoes')->where('id', $id)->first();
        if (!$s || !in_array($s->situacao, ['CONCLUIDA', 'IMPORTADA'], true)) {
            throw new CbsException('Só é possível baixar o arquivo de uma consulta concluída.');
        }
        [$c, $secret] = $this->credencialClara();
        $n = $this->importar($id, $s->tipo, $this->baixarEGuardar($s, $this->client->token($c->client_id, $secret)));
        $this->db()->table('cbs_solicitacoes')->where('id', $id)->update(['situacao' => 'IMPORTADA', 'itens' => $n, 'updated_at' => now()]);

        return $n;
    }

    /** Caminho (no disco local) do arquivo guardado da consulta, ou null. */
    public function arquivoGuardado(int $id): ?string
    {
        $s = $this->db()->table('cbs_solicitacoes')->where('id', $id)->first();
        if (!$s) {
            return null;
        }
        $caminho = $this->caminhoArquivo($id, $s->tipo);

        return Storage::disk('local')->exists($caminho) ? $caminho : null;
    }

    /**
     * Grava o retorno da Receita. Upsert por (tipo, pa, chave, origem): a consulta e incremental e o mesmo documento volta quando muda.
     * Campos zerados vem omitidos pela Receita, por isso o ?? 0. Nao valida o schema estrito: um campo novo nao pode derrubar a importacao.
     */
    public function importar(int $solicitacaoId, string $tipo, array $arquivo): int
    {
        $lista = $tipo === 'debito' ? 'debitos' : 'creditos';
        $ni = (string) ($arquivo['ni'] ?? '');
        $n = 0;
        $this->db()->transaction(function () use ($arquivo, $lista, $tipo, $ni, $solicitacaoId, &$n) {
            foreach ((array) ($arquivo['apuracao'] ?? []) as $ap) {
                $pa = (string) ($ap['pa'] ?? '');
                foreach ((array) ($ap[$lista] ?? []) as $it) {
                    $cbs = (array) ($it['cbs'] ?? []);
                    if ($tipo === 'debito') {
                        $suspenso = $cbs['suspenso'] ?? 0;
                        $saldo = $cbs['saldoDevedor'] ?? 0;
                        $extinto = $cbs['extinto'] ?? 0;
                    } else {
                        $apr = (array) ($cbs['apropriacao'] ?? []);
                        $uti = (array) ($apr['utilizacao'] ?? []);
                        $suspenso = $apr['suspenso'] ?? 0;
                        $saldo = $uti['naoUtilizado']['saldoCredor'] ?? 0;
                        $extinto = $uti['utilizado'] ?? 0;
                    }
                    $chave = (string) ($it['chave'] ?? '');
                    if ($pa === '' || $chave === '') {
                        continue;
                    }
                    $dados = [
                        'solicitacao_id' => $solicitacaoId, 'ni' => $ni !== '' ? $ni : substr((string) ($this->credencial()->cnpj ?? ''), 0, 8),
                        'documento' => (int) ($it['documento'] ?? 0),
                        'emissao' => $this->data($it['emissao'] ?? null), 'registro' => $this->data($it['registro'] ?? null), 'atualizacao' => $this->data($it['atualizacao'] ?? null),
                        'apurado' => round((float) ($cbs['apurado'] ?? 0), 2), 'excedente' => round((float) ($cbs['excedente'] ?? 0), 2),
                        'suspenso' => round((float) $suspenso, 2), 'saldo' => round((float) $saldo, 2), 'extinto' => round((float) $extinto, 2),
                        'valores' => json_encode($cbs, JSON_UNESCAPED_UNICODE), 'updated_at' => now(),
                    ];
                    $chaves = ['tipo' => $tipo, 'pa' => $pa, 'chave' => $chave, 'origem' => (int) ($it['origem'] ?? 0)];
                    if ($this->db()->table('cbs_itens')->where($chaves)->exists()) {
                        $this->db()->table('cbs_itens')->where($chaves)->update($dados);
                    } else {
                        $this->db()->table('cbs_itens')->insert($chaves + $dados + ['created_at' => now()]);
                    }
                    $n++;
                }
            }
        });

        return $n;
    }

    private function data($v): ?string
    {
        if (!$v) {
            return null;
        }
        try {
            return Carbon::parse($v)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /* ------------------------------------------------------------------ dados da tela */

    public function resumo(): array
    {
        $tot = $this->db()->table('cbs_itens')->selectRaw('tipo, pa, count(*) c, sum(apurado) apurado, sum(saldo) saldo, sum(suspenso) suspenso, sum(extinto) extinto')->groupBy('tipo', 'pa')->get();
        $competencias = [];
        foreach ($tot as $t) {
            $k = substr($t->pa, 3, 4).'-'.substr($t->pa, 0, 2);
            $competencias[$k]['pa'] = $t->pa;
            $competencias[$k][$t->tipo] = ['itens' => (int) $t->c, 'apurado' => round((float) $t->apurado, 2), 'saldo' => round((float) $t->saldo, 2), 'suspenso' => round((float) $t->suspenso, 2), 'extinto' => round((float) $t->extinto, 2)];
        }
        krsort($competencias);
        $linhas = [];
        foreach ($competencias as $k => $v) {
            $d = $v['debito'] ?? ['itens' => 0, 'apurado' => 0.0, 'saldo' => 0.0, 'suspenso' => 0.0, 'extinto' => 0.0];
            $c = $v['credito'] ?? ['itens' => 0, 'apurado' => 0.0, 'saldo' => 0.0, 'suspenso' => 0.0, 'extinto' => 0.0];
            $linhas[] = ['pa' => $v['pa'], 'debito' => $d, 'credito' => $c, 'a_pagar' => round($d['saldo'] - $c['saldo'], 2)];
        }

        return [
            'credencial' => $this->credencialResumo(),
            'competencias' => $linhas,
            'cota' => ['debito' => $this->cotaUsada('debito'), 'credito' => $this->cotaUsada('credito'), 'limite' => (int) config('cbs.cota_diaria')],
            'em_andamento' => $this->db()->table('cbs_solicitacoes')->whereIn('situacao', self::PENDENTES)->count(),
            'ultima_atualizacao' => $this->db()->table('cbs_itens')->max('updated_at'),
        ];
    }

    public function itens(array $f): array
    {
        $q = $this->db()->table('cbs_itens');
        if (!empty($f['tipo']) && isset(config('cbs.tipos')[$f['tipo']])) {
            $q->where('tipo', $f['tipo']);
        }
        if (!empty($f['pa']) && preg_match('#^\d{2}/\d{4}$#', $f['pa'])) {
            $q->where('pa', $f['pa']);
        }
        if (!empty($f['busca'])) {
            $q->where('chave', 'like', '%'.preg_replace('/\D/', '', $f['busca']).'%');
        }
        if (!empty($f['so_saldo'])) {
            $q->where('saldo', '<>', 0);
        }

        $linhas = $q->orderByDesc('emissao')->limit(500)->get(['id', 'tipo', 'pa', 'chave', 'origem', 'documento', 'emissao', 'apurado', 'excedente', 'suspenso', 'saldo', 'extinto']);
        $nomes = (new CbsDocumentoService($this->base))->fornecedores($linhas->map(fn ($r) => CbsDocumentoService::lerChave($r->chave)['cnpj'])->all());

        return $linhas->map(fn ($r) => CbsDocumentoService::lerChave($r->chave) + [
            'emitente' => $nomes[CbsDocumentoService::lerChave($r->chave)['cnpj'] ?? '']['nome'] ?? null,
            'id' => (int) $r->id, 'tipo' => $r->tipo, 'pa' => $r->pa, 'chave' => $r->chave, 'origem' => (int) $r->origem, 'origem_nome' => self::ORIGENS[$r->origem] ?? (string) $r->origem,
            'documento' => (int) $r->documento, 'documento_nome' => self::DOCUMENTOS[$r->documento] ?? (string) $r->documento, 'emissao' => $r->emissao,
            'apurado' => (float) $r->apurado, 'excedente' => (float) $r->excedente, 'suspenso' => (float) $r->suspenso, 'saldo' => (float) $r->saldo, 'extinto' => (float) $r->extinto,
        ])->all();
    }

    public function solicitacoes(): array
    {
        return $this->db()->table('cbs_solicitacoes')->orderByDesc('id')->limit(30)->get()->map(fn ($s) => [
            'id' => (int) $s->id, 'tipo' => $s->tipo, 'situacao' => $s->situacao, 'situacao_nome' => self::SITUACOES[$s->situacao] ?? $s->situacao,
            'enviada_em' => $s->enviada_em, 'itens' => (int) $s->itens, 'erro' => $s->mensagem_erro ?: $s->codigo_erro,
            'tem_arquivo' => Storage::disk('local')->exists($this->caminhoArquivo((int) $s->id, $s->tipo)),
            'pode_baixar' => in_array($s->situacao, ['CONCLUIDA', 'IMPORTADA'], true) && $s->concluida_em && Carbon::parse($s->concluida_em)->gt(now()->subHours(48)),
        ])->all();
    }
}
