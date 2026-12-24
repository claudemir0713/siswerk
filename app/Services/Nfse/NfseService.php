<?php

namespace App\Services\Nfse;

use App\Support\BaseEmpresa;
use Illuminate\Support\Facades\DB;

/**
 * Orquestra a emissao: reserva o numero da DPS, monta o XML a partir da configuracao fiscal (nfse_configuracoes / nfse_servicos),
 * valida no XSD, assina com o A1, envia a Sefin Nacional e grava o resultado. Nenhum valor fiscal fica fixo aqui.
 *
 * Estados da nota: rascunho -> enviando -> emitida | rejeitada; emitida -> cancelada.
 * "enviando" que nao recebeu resposta (queda de rede) se resolve com reconciliar(), que consulta pelo Id da DPS.
 */
class NfseService
{
    private DpsBuilder $builder;

    private XmlValidador $validador;

    private AssinadorXml $assinador;

    private NfseClient $client;

    /** @var callable|null function(string $cnpjPrestador): array{cert,pkey,extra?}  (testes) */
    public $certificado = null;

    public function __construct(?DpsBuilder $b = null, ?XmlValidador $v = null, ?AssinadorXml $a = null, ?NfseClient $c = null)
    {
        $this->builder = $b ?: new DpsBuilder();
        $this->validador = $v ?: new XmlValidador();
        $this->assinador = $a ?: new AssinadorXml();
        $this->client = $c ?: new NfseClient();
    }

    private function db()
    {
        return DB::connection(BaseEmpresa::nome());
    }

    private function pem(string $cnpj): array
    {
        return $this->certificado ? ($this->certificado)($cnpj) : (new CertificadoNfse())->carregar($cnpj);
    }

    private function agora(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone(config('nfse.fuso', 'America/Sao_Paulo')));
    }

    /* ------------------------------------------------------------------ configuracao */

    public function configuracao(?int $id = null): object
    {
        $q = $this->db()->table('nfse_configuracoes')->where('ativo', 1);
        $c = $id ? $q->where('id', $id)->first() : $q->orderBy('id')->first();
        if (! $c) {
            throw new NfseException('Configure o prestador da NFS-e (nfse_configuracoes) antes de emitir.');
        }

        return $c;
    }

    /** Produção só emite/cancela com "Emissão em produção" liberada na Configuração do prestador (aba Configuração). */
    private function exigirAmbienteLiberado(int $ambiente, int $configId): void
    {
        if ($ambiente === 1 && ! $this->db()->table('nfse_configuracoes')->where('id', $configId)->value('producao_liberada')) {
            throw new NfseException('Emissão em PRODUÇÃO bloqueada. Libere em Configuração > editar o prestador > "Emissão em produção", ou use a produção restrita.');
        }
    }

    /* ------------------------------------------------------------------ nota */

    /**
     * Cria a nota em rascunho e reserva o proximo numero da DPS (atomico). Nao envia nada.
     *
     * @param  array  $tomador  cnpj|cpf, nome, email?, fone?, endereco{logradouro, numero, complemento?, bairro, cod_municipio, cep}?
     */
    public function criarNota(int $configId, int $servicoId, array $tomador, float $valor, string $competencia, array $extra = []): int
    {
        if ($valor <= 0) {
            throw new NfseException('O valor do serviço deve ser maior que zero.');
        }
        if (! $this->db()->table('nfse_servicos')->where('id', $servicoId)->where('config_id', $configId)->where('ativo', 1)->exists()) {
            throw new NfseException('Serviço da NFS-e não encontrado ou inativo para esta configuração.');
        }

        return $this->db()->transaction(function () use ($configId, $servicoId, $tomador, $valor, $competencia, $extra) {
            $cfg = $this->db()->table('nfse_configuracoes')->where('id', $configId)->lockForUpdate()->first();
            if (! $cfg) {
                throw new NfseException('Configuração da NFS-e não encontrada.');
            }
            [$n, $id] = $this->reservaNumero($cfg);

            return (int) $this->db()->table('nfse_notas')->insertGetId([
                'config_id' => $configId, 'servico_id' => $servicoId, 'cliente_id' => $extra['cliente_id'] ?? null,
                'tomador' => json_encode($tomador, JSON_UNESCAPED_UNICODE), 'competencia' => substr($competencia, 0, 10),
                'valor_servico' => round($valor, 2), 'ambiente' => $cfg->ambiente, 'serie' => $cfg->serie, 'n_dps' => $n, 'id_dps' => $id,
                'status' => 'rascunho', 'origem' => $extra['origem'] ?? null, 'origem_id' => $extra['origem_id'] ?? null,
                'usuario_id' => $extra['usuario_id'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    /** @return array{0:int,1:string} [nDPS, Id da DPS]; precisa estar dentro de transacao com a linha da configuracao travada */
    private function reservaNumero(object $cfg): array
    {
        $n = (int) $cfg->proximo_numero;
        // pula numeros que ainda estao em notas desta configuracao (ex.: rascunhos/rejeitadas antigas depois de reiniciar a numeracao)
        while ($this->db()->table('nfse_notas')->where('config_id', $cfg->id)->where('ambiente', $cfg->ambiente)->where('serie', $cfg->serie)->where('n_dps', $n)->exists()) {
            $n++;
        }
        $this->db()->table('nfse_configuracoes')->where('id', $cfg->id)->update(['proximo_numero' => $n + 1, 'updated_at' => now()]);

        return [$n, DpsBuilder::idDps($cfg->cod_municipio, $cfg->cnpj, $cfg->serie, $n)];
    }

    /** Monta o array de entrada do DpsBuilder a partir da nota + configuracao fiscal. */
    public function dadosDps(object $nota, ?\DateTimeInterface $emissao = null): array
    {
        $cfg = $this->db()->table('nfse_configuracoes')->where('id', $nota->config_id)->first();
        $srv = $this->db()->table('nfse_servicos')->where('id', $nota->servico_id)->first();
        if (! $cfg || ! $srv) {
            throw new NfseException('Configuração ou serviço da nota não encontrados.');
        }
        $valor = (float) $nota->valor_servico;
        $pct = fn ($p) => $p === null || $p === '' ? 0 : round($valor * (float) $p / 100, 2);

        $v = [
            'servico' => $valor, 'trib_issqn' => (int) $srv->trib_issqn, 'tp_ret_issqn' => (int) $srv->tp_ret_issqn,
            'aliquota_iss' => $srv->aliquota_iss, 'ret_irrf' => $pct($srv->ret_irrf_pct), 'ret_csll' => $pct($srv->ret_csll_pct), 'ret_cp' => $pct($srv->ret_cp_pct),
        ];
        if ($srv->pis_cofins_cst !== null && $srv->pis_cofins_cst !== '') {
            $v['pis_cofins'] = [
                'cst' => $srv->pis_cofins_cst, 'base' => $valor, 'aliq_pis' => $srv->pis_aliq, 'aliq_cofins' => $srv->cofins_aliq,
                'v_pis' => $srv->pis_aliq !== null ? $pct($srv->pis_aliq) : null, 'v_cofins' => $srv->cofins_aliq !== null ? $pct($srv->cofins_aliq) : null,
                'tp_ret' => $srv->pis_cofins_ret,
            ];
        }
        $ibs = $srv->ibscbs ?: $cfg->ibscbs_padrao;

        return [
            'ambiente' => (int) $nota->ambiente, 'data_emissao' => $emissao ?: $this->agora(), 'serie' => $nota->serie, 'n_dps' => (int) $nota->n_dps,
            'competencia' => $nota->competencia, 'cod_municipio' => $cfg->cod_municipio, 'versao' => $cfg->versao_leiaute,
            'rtc' => (bool) config("nfse.ambientes.{$nota->ambiente}.dps_rtc"), 'xsd' => config("nfse.ambientes.{$nota->ambiente}.xsd"),
            'prestador' => ['cnpj' => $cfg->cnpj, 'im' => $cfg->im, 'op_simp_nac' => (int) $cfg->op_simp_nac, 'reg_esp_trib' => (int) $cfg->reg_esp_trib],
            'tomador' => json_decode((string) $nota->tomador, true) ?: [],
            'servico' => [
                'c_trib_nac' => $srv->c_trib_nac, 'c_trib_mun' => $srv->c_trib_mun, 'c_nbs' => $srv->c_nbs,
                'descricao' => $srv->x_desc_serv, 'info_complementar' => $cfg->info_complementar,
            ],
            'valores' => $v,
            'ibscbs' => $ibs ? json_decode($ibs, true) : null,
        ];
    }

    /** XML da DPS sem assinar e sem enviar (previa/conferencia). Devolve [xml, errosXsd]. */
    public function previa(int $notaId): array
    {
        $dados = $this->dadosDps($this->nota($notaId));
        [$xml] = $this->builder->dps($dados);

        return [$xml, $this->validador->validar($xml, 'DPS', $dados['versao'], $dados['xsd'])];
    }

    public function emitir(int $notaId): array
    {
        $nota = $this->nota($notaId);
        if (in_array($nota->status, ['emitida', 'cancelada'], true)) {
            throw new NfseException('Esta nota já foi emitida.');
        }
        $this->exigirAmbienteLiberado((int) $nota->ambiente, (int) $nota->config_id);

        $nota = $this->renumeraSeRejeitada($nota);
        $dados = $this->dadosDps($nota);
        [$xml, $id] = $this->builder->dps($dados);
        $erros = $this->validador->validar($xml, 'DPS', $dados['versao'], $dados['xsd']);
        if ($erros) {
            $this->rejeitar($nota->id, array_map(fn ($m) => ['Codigo' => 'XSD', 'Descricao' => $m], $erros), null, $xml);
            throw NfseException::comErros('A DPS não passou na validação do leiaute. Confira os dados fiscais.', $erros);
        }

        $pem = $this->pem($dados['prestador']['cnpj']);
        $assinado = $this->assinador->assinar($xml, 'infDPS', $pem);
        $this->atualiza($nota->id, ['status' => 'enviando', 'dps_xml' => $assinado, 'id_dps' => $id, 'erros' => null]);

        $r = $this->client->emitir($assinado, (int) $nota->ambiente, $pem);   // excecao de rede: a nota fica "enviando" (reconciliar)
        if ($r['xml'] && $r['chave']) {
            $this->atualiza($nota->id, [
                'status' => 'emitida', 'nfse_xml' => $r['xml'], 'chave_acesso' => $r['chave'], 'numero_nfse' => $this->numeroNfse($r['xml']),
                'erros' => null, 'resposta' => $r['bruto'], 'emitida_em' => now(),
            ]);

            return ['status' => 'emitida', 'chave' => $r['chave']];
        }
        $this->rejeitar($nota->id, $r['erros'] ?: [['Codigo' => 'SEM_RETORNO', 'Descricao' => 'A Sefin Nacional não devolveu a NFS-e.']], $r['bruto'], $assinado);

        throw NfseException::comErros('A NFS-e foi rejeitada: '.($r['erros'][0]['Descricao'] ?? 'sem detalhe'), $r['erros']);
    }

    /** Nota "enviando" sem resposta: consulta pelo Id da DPS e conclui (emitida) ou informa que nao existe na Sefin. */
    public function reconciliar(int $notaId): array
    {
        $nota = $this->nota($notaId);
        $cfg = $this->configuracao((int) $nota->config_id);
        $pem = $this->pem($cfg->cnpj);
        $d = $this->client->consultarDps($nota->id_dps, (int) $nota->ambiente, $pem);
        if (! $d['chave']) {
            return ['status' => $nota->status, 'encontrada' => false, 'erros' => $d['erros']];
        }
        $n = $this->client->consultar($d['chave'], (int) $nota->ambiente, $pem);
        if (! $n['xml']) {
            return ['status' => $nota->status, 'encontrada' => true, 'chave' => $d['chave'], 'erros' => $n['erros']];
        }
        $this->atualiza($nota->id, [
            'status' => 'emitida', 'nfse_xml' => $n['xml'], 'chave_acesso' => $d['chave'], 'numero_nfse' => $this->numeroNfse($n['xml']),
            'erros' => null, 'resposta' => $n['bruto'], 'emitida_em' => now(),
        ]);

        return ['status' => 'emitida', 'encontrada' => true, 'chave' => $d['chave']];
    }

    /**
     * Teste de conexao com a Sefin Nacional: confere o certificado e faz uma consulta so de leitura (convenio do municipio).
     * Nao emite nada e nao grava nada. Cada etapa traz ok/detalhe para a tela mostrar onde parou.
     *
     * @return array{ok:bool, mensagem:string, etapas:array<int, array{nome:string, ok:bool, detalhe:string}>}
     */
    public function testarConexao(int $configId): array
    {
        $cfg = $this->configuracao($configId);
        $amb = (int) $cfg->ambiente;
        $etapas = [];
        $falha = function (string $msg) use (&$etapas) {
            return ['ok' => false, 'mensagem' => $msg, 'etapas' => $etapas];
        };

        $base = $this->client->base($amb);
        $etapas[] = ['nome' => 'Ambiente', 'ok' => true, 'detalhe' => (config("nfse.ambientes.$amb.nome") ?? "Ambiente $amb").' — '.$base];
        if ($amb === 1 && ! $cfg->producao_liberada) {
            $etapas[] = ['nome' => 'Emissão em produção', 'ok' => true, 'detalhe' => 'ainda não liberada na Configuração; este teste é só de leitura e continua permitido'];
        }

        try {
            $pem = $this->pem($cfg->cnpj);
        } catch (NfseException $e) {
            $etapas[] = ['nome' => 'Certificado A1', 'ok' => false, 'detalhe' => $e->getMessage()];

            return $falha($e->getMessage());
        }
        $x = @openssl_x509_parse($pem['cert']);
        $ate = $x ? (int) $x['validTo_time_t'] : 0;
        $etapas[] = ['nome' => 'Certificado A1', 'ok' => true, 'detalhe' => ($x['subject']['CN'] ?? 'certificado').($ate ? ' — válido até '.date('d/m/Y', $ate).' ('.max(0, (int) floor(($ate - time()) / 86400)).' dia(s))' : '')];

        try {
            $r = $this->client->convenio($cfg->cod_municipio, $amb, $pem);
        } catch (NfseException $e) {
            $etapas[] = ['nome' => 'Conexão com a Sefin', 'ok' => false, 'detalhe' => $e->getMessage()];

            return $falha('Não foi possível conectar à Sefin Nacional. Confira rede, firewall e o endereço do ambiente.');
        }

        $st = (int) $r['status'];
        if ($st >= 200 && $st < 300) {
            $dados = is_array($r['dados']) ? $r['dados'] : [];
            $resumo = [];
            foreach ($dados as $k => $v) {
                if (is_scalar($v) && count($resumo) < 6) {
                    $resumo[] = $k.': '.(is_bool($v) ? ($v ? 'sim' : 'não') : $v);
                }
            }
            $etapas[] = ['nome' => 'Consulta do convênio do município '.$cfg->cod_municipio, 'ok' => true, 'detalhe' => 'HTTP '.$st.($resumo ? ' — '.implode(' • ', $resumo) : '')];

            return ['ok' => true, 'mensagem' => 'Conexão com a Sefin Nacional funcionando.', 'etapas' => $etapas];
        }
        // A rota de parametros municipais pode nao existir na Sefin (e informativa). Se for 404, prova o acesso com uma consulta de DPS inexistente:
        // resposta JSON da Sefin (200/400/404 com "erro") significa que o endereco, o TLS e o certificado foram aceitos.
        if ($st === 404) {
            $etapas[] = ['nome' => 'Consulta do convênio do município '.$cfg->cod_municipio, 'ok' => true, 'detalhe' => 'indisponível neste endereço (HTTP 404); é só informativa e não impede a emissão'];
            try {
                $idTeste = str_pad(DpsBuilder::dig($cfg->cod_municipio), 7, '0', STR_PAD_LEFT).'2'.str_pad(DpsBuilder::dig($cfg->cnpj), 14, '0', STR_PAD_LEFT).'00001'.'000000000000001';
                $p = $this->client->consultarDps($idTeste, $amb, $pem);
            } catch (NfseException $e) {
                $etapas[] = ['nome' => 'Acesso à Sefin Nacional', 'ok' => false, 'detalhe' => $e->getMessage()];

                return $falha('Não foi possível conectar à Sefin Nacional. Confira rede, firewall e o endereço do ambiente.');
            }
            $json = json_decode((string) $p['bruto'], true);
            if (is_array($json) && in_array((int) $p['status'], [200, 400, 404], true)) {
                $etapas[] = ['nome' => 'Acesso à Sefin Nacional', 'ok' => true, 'detalhe' => 'HTTP '.$p['status'].' — a Sefin aceitou o certificado e respondeu (consulta de DPS de teste inexistente)'];

                return ['ok' => true, 'mensagem' => 'Conexão com a Sefin Nacional funcionando.', 'etapas' => $etapas];
            }
            $etapas[] = ['nome' => 'Acesso à Sefin Nacional', 'ok' => false, 'detalhe' => 'HTTP '.$p['status'].($p['bruto'] !== '' ? ' — '.mb_substr(trim(strip_tags((string) $p['bruto'])), 0, 160) : '')];

            return $falha('A Sefin não respondeu como esperado. Confira o endereço do ambiente em config/nfse.php.');
        }
        $dica = match (true) {
            in_array($st, [401, 403], true) => 'A Sefin recusou o acesso: o certificado pode não estar habilitado (CNC/município) ou não ser aceito neste ambiente.',
            $st === 404 => 'Endereço ou município não encontrado. Confira os caminhos e a base em config/nfse.php, e se o município tem convênio.',
            $st >= 500 => 'A Sefin está com instabilidade. Tente novamente mais tarde.',
            default => 'A Sefin respondeu com erro.',
        };
        $etapas[] = ['nome' => 'Consulta do convênio do município '.$cfg->cod_municipio, 'ok' => false, 'detalhe' => 'HTTP '.$st.($r['bruto'] !== '' ? ' — '.mb_substr(trim(strip_tags((string) $r['bruto'])), 0, 160) : '')];

        return $falha($dica);
    }

    /** cMotivo: 1 erro na emissao, 2 servico nao prestado, 9 outros. */
    public function cancelar(int $notaId, int $motivoCodigo, string $motivo, ?int $usuarioId = null): array
    {
        $nota = $this->nota($notaId);
        if ($nota->status !== 'emitida' || ! $nota->chave_acesso) {
            throw new NfseException('Só é possível cancelar uma NFS-e emitida.');
        }
        $this->exigirAmbienteLiberado((int) $nota->ambiente, (int) $nota->config_id);
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 15 || mb_strlen($motivo) > 255) {
            throw new NfseException('Informe o motivo do cancelamento (15 a 255 caracteres).');
        }
        $cfg = $this->configuracao((int) $nota->config_id);
        [$xml] = $this->builder->cancelamento([
            'chave' => $nota->chave_acesso, 'ambiente' => (int) $nota->ambiente, 'cnpj_autor' => $cfg->cnpj, 'data_evento' => $this->agora(),
            'motivo_codigo' => $motivoCodigo, 'motivo' => $motivo, 'versao' => $cfg->versao_leiaute,
        ]);
        $erros = $this->validador->validar($xml, 'pedRegEvento', $cfg->versao_leiaute, config("nfse.ambientes.{$nota->ambiente}.xsd"));
        if ($erros) {
            throw NfseException::comErros('O pedido de cancelamento não passou na validação do leiaute.', $erros);
        }
        $pem = $this->pem($cfg->cnpj);
        $assinado = $this->assinador->assinar($xml, 'infPedReg', $pem);
        $evento = $this->db()->table('nfse_eventos')->insertGetId([
            'nota_id' => $nota->id, 'tipo' => '101101', 'motivo_codigo' => $motivoCodigo, 'motivo' => $motivo, 'xml' => $assinado,
            'status' => 'enviando', 'usuario_id' => $usuarioId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $r = $this->client->registrarEvento($nota->chave_acesso, $assinado, (int) $nota->ambiente, $pem);
        if ($r['xml']) {
            $this->db()->table('nfse_eventos')->where('id', $evento)->update(['status' => 'registrado', 'resposta' => $r['bruto'], 'updated_at' => now()]);
            $this->atualiza($nota->id, ['status' => 'cancelada']);

            return ['status' => 'cancelada'];
        }
        $this->db()->table('nfse_eventos')->where('id', $evento)->update([
            'status' => 'rejeitado', 'erros' => json_encode($r['erros'], JSON_UNESCAPED_UNICODE), 'resposta' => $r['bruto'], 'updated_at' => now(),
        ]);

        throw NfseException::comErros('O cancelamento foi rejeitado: '.($r['erros'][0]['Descricao'] ?? 'sem detalhe'), $r['erros']);
    }

    /* ------------------------------------------------------------------ interno */

    private function nota(int $id): object
    {
        $n = $this->db()->table('nfse_notas')->where('id', $id)->first();
        if (! $n) {
            throw new NfseException('NFS-e não encontrada.');
        }

        return $n;
    }

    private function atualiza(int $id, array $campos): void
    {
        $this->db()->table('nfse_notas')->where('id', $id)->update($campos + ['updated_at' => now()]);
    }

    private function rejeitar(int $id, array $erros, ?string $bruto, ?string $dpsXml): void
    {
        $this->atualiza($id, ['status' => 'rejeitada', 'erros' => json_encode($erros, JSON_UNESCAPED_UNICODE), 'resposta' => $bruto, 'dps_xml' => $dpsXml]);
    }

    /** DPS rejeitada nao e reaproveitada: uma nova tentativa reserva um novo numero (evita colisao de Id na Sefin). */
    private function renumeraSeRejeitada(object $nota): object
    {
        if ($nota->status !== 'rejeitada') {
            return $nota;
        }

        return $this->db()->transaction(function () use ($nota) {
            $cfg = $this->db()->table('nfse_configuracoes')->where('id', $nota->config_id)->lockForUpdate()->first();
            [$n, $id] = $this->reservaNumero($cfg);
            $this->atualiza($nota->id, ['n_dps' => $n, 'id_dps' => $id]);

            return $this->nota($nota->id);
        });
    }

    /** Numero da NFS-e (nNFSe) no XML devolvido, quando presente. */
    private function numeroNfse(string $xml): ?string
    {
        return preg_match('~<nNFSe>(\d+)</nNFSe>~', $xml, $m) ? $m[1] : null;
    }
}
