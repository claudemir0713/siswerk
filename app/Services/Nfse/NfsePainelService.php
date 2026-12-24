<?php

namespace App\Services\Nfse;

use App\Services\Fiscal\SefazDistribuicaoService;
use App\Support\BaseEmpresa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Consultas e cadastros da tela de NFS-e (configuracao do prestador, servicos e lista de notas). Regra de emissao fica em NfseService. */
class NfsePainelService
{
    const STATUS = ['rascunho' => 'Rascunho', 'enviando' => 'Enviando', 'emitida' => 'Emitida', 'rejeitada' => 'Rejeitada', 'cancelada' => 'Cancelada'];

    private function db()
    {
        return DB::connection(BaseEmpresa::nome());
    }

    public function instalado(): bool
    {
        return Schema::connection(BaseEmpresa::nome())->hasTable('nfse_notas');
    }

    /** Situacao do certificado A1 (o mesmo da SEFAZ): nunca devolve senha nem caminho do arquivo. */
    public function certificado(): array
    {
        try {
            $s = (new SefazDistribuicaoService())->status();
        } catch (\Throwable $e) {
            return ['configurado' => false, 'valido' => false, 'motivo' => 'Não foi possível ler o certificado.'];
        }

        return array_intersect_key($s, array_flip(['configurado', 'valido', 'motivo', 'titular', 'cnpj', 'valido_ate', 'dias_restantes']));
    }

    public function resumo(): array
    {
        $porStatus = $this->db()->table('nfse_notas')->selectRaw('status, count(*) c, sum(valor_servico) v')->groupBy('status')->get()->keyBy('status');
        $cfg = $this->db()->table('nfse_configuracoes')->where('ativo', 1)->orderBy('id')->first();
        $n = fn ($s) => (int) ($porStatus[$s]->c ?? 0);

        return [
            'certificado' => $this->certificado(),
            'configurado' => (bool) $cfg,
            'ambiente' => $cfg ? (int) $cfg->ambiente : null,
            'ambiente_nome' => $cfg ? (config("nfse.ambientes.{$cfg->ambiente}.nome") ?? '') : null,
            'producao_liberada' => $cfg ? (bool) ($cfg->producao_liberada ?? false) : false,
            'servicos' => (int) $this->db()->table('nfse_servicos')->where('ativo', 1)->count(),
            'rascunho' => $n('rascunho'), 'enviando' => $n('enviando'), 'emitida' => $n('emitida'), 'rejeitada' => $n('rejeitada'), 'cancelada' => $n('cancelada'),
            'valor_emitido' => round((float) ($porStatus['emitida']->v ?? 0), 2),
        ];
    }

    public function notas(array $f = []): array
    {
        $q = $this->db()->table('nfse_notas as n')->leftJoin('nfse_servicos as s', 's.id', '=', 'n.servico_id');
        if (! empty($f['status']) && isset(self::STATUS[$f['status']])) {
            $q->where('n.status', $f['status']);
        }
        if (! empty($f['busca'])) {
            $b = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $f['busca']).'%';
            $q->where(function ($w) use ($b) {
                $w->where('n.tomador', 'like', $b)->orWhere('n.chave_acesso', 'like', $b)->orWhere('n.numero_nfse', 'like', $b)->orWhere('n.id_dps', 'like', $b);
            });
        }
        $linhas = $q->orderByDesc('n.id')->limit(300)->get(['n.id', 'n.status', 'n.competencia', 'n.valor_servico', 'n.ambiente', 'n.serie', 'n.n_dps', 'n.numero_nfse', 'n.chave_acesso',
            'n.tomador', 'n.erros', 'n.emitida_em', 'n.created_at', 's.descricao as servico']);

        return $linhas->map(function ($r) {
            $t = json_decode((string) $r->tomador, true) ?: [];

            return [
                'id' => (int) $r->id, 'status' => $r->status, 'status_nome' => self::STATUS[$r->status] ?? $r->status, 'competencia' => $r->competencia,
                'valor' => (float) $r->valor_servico, 'ambiente' => (int) $r->ambiente, 'dps' => $r->serie.'/'.$r->n_dps, 'numero' => $r->numero_nfse,
                'chave' => $r->chave_acesso, 'tomador' => $t['nome'] ?? '', 'documento' => $t['cnpj'] ?? $t['cpf'] ?? '', 'servico' => $r->servico,
                'erros' => $r->erros ? json_decode($r->erros, true) : [], 'emitida_em' => $r->emitida_em, 'criada_em' => $r->created_at,
            ];
        })->all();
    }

    public function nota(int $id): ?array
    {
        $n = $this->db()->table('nfse_notas')->where('id', $id)->first();
        if (! $n) {
            return null;
        }
        $eventos = $this->db()->table('nfse_eventos')->where('nota_id', $id)->orderByDesc('id')->get(['id', 'tipo', 'motivo', 'status', 'erros', 'created_at'])->all();

        return [
            'id' => (int) $n->id, 'status' => $n->status, 'tomador' => json_decode((string) $n->tomador, true) ?: [], 'erros' => $n->erros ? json_decode($n->erros, true) : [],
            'chave' => $n->chave_acesso, 'numero' => $n->numero_nfse, 'tem_dps' => (bool) $n->dps_xml, 'tem_nfse' => (bool) $n->nfse_xml, 'eventos' => $eventos,
        ];
    }

    public function configuracoes(): array
    {
        return $this->db()->table('nfse_configuracoes')->orderBy('id')->get()->map(fn ($c) => (array) $c)->all();
    }

    public function servicos(): array
    {
        return $this->db()->table('nfse_servicos')->orderBy('config_id')->orderBy('codigo')->get()->map(fn ($s) => (array) $s)->all();
    }

    /** Dados da empresa para pre-preencher o prestador (CNPJ e razao social). */
    public function empresa(): array
    {
        $e = $this->db()->table('empresa')->orderBy('id')->first();

        return $e ? ['cnpj' => preg_replace('/\D/', '', (string) $e->cnpj), 'razao' => $e->razao ?: $e->fantasia] : [];
    }

    /* ------------------------------------------------------------------ cadastros */

    public function salvarConfiguracao(array $d): int
    {
        $this->validarJson($d['ibscbs_padrao'] ?? null, 'IBS/CBS padrão');
        $campos = [
            'cnpj' => preg_replace('/\D/', '', $d['cnpj']), 'im' => $d['im'] ?? null, 'razao' => $d['razao'] ?? null, 'cod_municipio' => preg_replace('/\D/', '', $d['cod_municipio']),
            'ambiente' => (int) $d['ambiente'], 'serie' => preg_replace('/\D/', '', $d['serie']) ?: '1', 'op_simp_nac' => (int) $d['op_simp_nac'], 'reg_esp_trib' => (int) $d['reg_esp_trib'],
            'versao_leiaute' => $d['versao_leiaute'] ?? config('nfse.versao_leiaute'), 'info_complementar' => $d['info_complementar'] ?? null,
            'ibscbs_padrao' => $this->jsonOuNulo($d['ibscbs_padrao'] ?? null), 'ativo' => ! empty($d['ativo']) ? 1 : 0, 'updated_at' => now(),
        ];
        $liberar = ! empty($d['producao_liberada']);
        if (! empty($d['id'])) {
            // identidade da DPS (CNPJ, ambiente, serie) nao muda depois de criada: o Id da DPS e a numeracao dependem disso
            // CNPJ e serie nao mudam depois de criada (o Id da DPS depende deles). O ambiente pode mudar enquanto a configuracao nao tiver notas
            // emitidas, canceladas ou enviadas: o Id da DPS nao inclui o ambiente e cada nota guarda o ambiente em que foi feita.
            $atual = $this->db()->table('nfse_configuracoes')->where('id', $d['id'])->first();
            if (! $atual) {
                throw new NfseException('Configuração não encontrada.');
            }
            $ambAtual = (int) $atual->ambiente;
            $ambNovo = (int) $campos['ambiente'];
            unset($campos['cnpj'], $campos['serie'], $campos['ambiente']);
            if ($ambNovo !== $ambAtual) {
                if (! in_array($ambNovo, [1, 2], true)) {
                    throw new NfseException('Ambiente inválido.');
                }
                if ($this->db()->table('nfse_notas')->where('config_id', $d['id'])->whereIn('status', ['emitida', 'cancelada', 'enviando'])->exists()) {
                    throw new NfseException('Esta configuração já tem notas emitidas, canceladas ou em envio no ambiente atual. Crie uma nova configuração para o outro ambiente.');
                }
                if ($this->db()->table('nfse_configuracoes')->where('cnpj', $atual->cnpj)->where('ambiente', $ambNovo)->where('serie', $atual->serie)->where('id', '<>', $d['id'])->exists()) {
                    throw new NfseException('Já existe uma configuração para este CNPJ, ambiente e série.');
                }
                $campos['ambiente'] = $ambNovo;
                // rascunhos e rejeitadas acompanham o novo ambiente (senao seriam reenviadas ao ambiente antigo)
                $this->db()->table('nfse_notas')->where('config_id', $d['id'])->whereIn('status', ['rascunho', 'rejeitada'])->update(['ambiente' => $ambNovo]);
                $ambAtual = $ambNovo;
            }
            $campos['producao_liberada'] = ($ambAtual === 1 && $liberar) ? 1 : 0;
            $this->db()->table('nfse_configuracoes')->where('id', $d['id'])->update($campos);

            return (int) $d['id'];
        }
        $dup = $this->db()->table('nfse_configuracoes')->where('cnpj', $campos['cnpj'])->where('ambiente', $campos['ambiente'])->where('serie', $campos['serie'])->exists();
        if ($dup) {
            throw new NfseException('Já existe uma configuração para este CNPJ, ambiente e série.');
        }

        return (int) $this->db()->table('nfse_configuracoes')->insertGetId($campos + ['producao_liberada' => ($campos['ambiente'] === 1 && $liberar) ? 1 : 0, 'proximo_numero' => max(1, (int) ($d['proximo_numero'] ?? 1)), 'created_at' => now()]);
    }

    /** Ajusta a numeracao so para frente: voltar o contador geraria Id de DPS repetido na Sefin. */
    public function ajustarProximoNumero(int $configId, int $numero): void
    {
        $atual = (int) $this->db()->table('nfse_configuracoes')->where('id', $configId)->value('proximo_numero');
        $maior = (int) $this->db()->table('nfse_notas')->where('config_id', $configId)->max('n_dps');
        // Reiniciar/voltar a numeracao so e seguro enquanto nenhuma nota foi emitida, cancelada ou enviada (a Sefin pode ter guardado o Id da DPS).
        $final = $this->db()->table('nfse_notas')->where('config_id', $configId)->whereIn('status', ['emitida', 'cancelada', 'enviando'])->exists();
        if ($numero < 1) {
            throw new NfseException('O próximo número precisa ser 1 ou maior.');
        }
        if ($numero <= max($atual - 1, $maior) && $final) {
            throw new NfseException('O próximo número precisa ser maior que o último já usado ('.max($atual - 1, $maior).').');
        }
        $this->db()->table('nfse_configuracoes')->where('id', $configId)->update(['proximo_numero' => $numero, 'updated_at' => now()]);
    }

    public function salvarServico(array $d): int
    {
        $this->validarJson($d['ibscbs'] ?? null, 'IBS/CBS');
        $campos = [
            'config_id' => (int) $d['config_id'], 'codigo' => trim($d['codigo']), 'descricao' => trim($d['descricao']), 'c_trib_nac' => preg_replace('/\D/', '', $d['c_trib_nac']),
            'c_trib_mun' => $this->vazio($d['c_trib_mun'] ?? null), 'c_nbs' => $this->vazio($d['c_nbs'] ?? null), 'x_desc_serv' => $d['x_desc_serv'],
            'trib_issqn' => (int) $d['trib_issqn'], 'tp_ret_issqn' => (int) $d['tp_ret_issqn'], 'aliquota_iss' => $this->num($d['aliquota_iss'] ?? null),
            'pis_cofins_cst' => $this->vazio($d['pis_cofins_cst'] ?? null), 'pis_aliq' => $this->num($d['pis_aliq'] ?? null), 'cofins_aliq' => $this->num($d['cofins_aliq'] ?? null),
            'pis_cofins_ret' => $this->num($d['pis_cofins_ret'] ?? null), 'ret_irrf_pct' => $this->num($d['ret_irrf_pct'] ?? null), 'ret_csll_pct' => $this->num($d['ret_csll_pct'] ?? null),
            'ret_cp_pct' => $this->num($d['ret_cp_pct'] ?? null), 'ibscbs' => $this->jsonOuNulo($d['ibscbs'] ?? null), 'ativo' => ! empty($d['ativo']) ? 1 : 0, 'updated_at' => now(),
        ];
        if (! $this->db()->table('nfse_configuracoes')->where('id', $campos['config_id'])->exists()) {
            throw new NfseException('Configuração do prestador não encontrada.');
        }
        $dup = $this->db()->table('nfse_servicos')->where('config_id', $campos['config_id'])->where('codigo', $campos['codigo'])->when(! empty($d['id']), fn ($q) => $q->where('id', '!=', $d['id']))->exists();
        if ($dup) {
            throw new NfseException('Já existe um serviço com este código nesta configuração.');
        }
        if (! empty($d['id'])) {
            $this->db()->table('nfse_servicos')->where('id', $d['id'])->update($campos);

            return (int) $d['id'];
        }

        return (int) $this->db()->table('nfse_servicos')->insertGetId($campos + ['created_at' => now()]);
    }

    /** Servico usado por nota nao e apagado (a nota guarda a referencia): so inativa. */
    public function inativarServico(int $id): void
    {
        $this->db()->table('nfse_servicos')->where('id', $id)->update(['ativo' => 0, 'updated_at' => now()]);
    }

    /** So rascunho pode ser excluido: nota enviada/emitida e documento fiscal. */
    public function excluirRascunho(int $id): void
    {
        $n = $this->db()->table('nfse_notas')->where('id', $id)->first();
        if (! $n || $n->status !== 'rascunho') {
            throw new NfseException('Só é possível excluir nota em rascunho.');
        }
        $this->db()->table('nfse_notas')->where('id', $id)->delete();
    }

    /** Conteudo XML guardado (dps ou nfse) para conferencia/download. */
    public function xml(int $id, string $tipo): ?string
    {
        $col = $tipo === 'nfse' ? 'nfse_xml' : 'dps_xml';
        $v = $this->db()->table('nfse_notas')->where('id', $id)->value($col);

        return $v ?: null;
    }

    /* ------------------------------------------------------------------ util */

    private function vazio($v): ?string
    {
        $v = is_string($v) ? trim($v) : $v;

        return $v === null || $v === '' ? null : (string) $v;
    }

    private function num($v)
    {
        if ($v === null || $v === '') {
            return null;
        }

        return (float) str_replace(',', '.', (string) $v);
    }

    private function validarJson($v, string $campo): void
    {
        if ($v === null || trim((string) $v) === '') {
            return;
        }
        $j = json_decode((string) $v, true);
        if (! is_array($j)) {
            throw new NfseException("O campo $campo precisa ser um JSON válido (objeto).");
        }
    }

    private function jsonOuNulo($v): ?string
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }

        return json_encode(json_decode((string) $v, true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
