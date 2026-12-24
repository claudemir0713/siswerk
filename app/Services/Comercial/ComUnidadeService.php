<?php

namespace App\Services\Comercial;

use App\Services\Terreno\TerrenoException;

/**
 * Situacao comercial das unidades e complementos (vagas, depositos, areas comerciais). Toda mudanca de situacao passa por
 * transicao(): transacao, bloqueio de linha (FOR UPDATE), controle de versao (concorrencia), matriz de transicoes e
 * revalidacao no momento da confirmacao. Nao existem duas reservas ou vendas ativas para a mesma unidade: a linha unica de
 * com_unidades e a fonte de verdade e so uma transicao por vez a altera.
 */
class ComUnidadeService extends ComBase
{
    /** Cria a linha comercial de cada unidade da Estruturacao que ainda nao tem (idempotente). */
    public function sincronizar(int $empId): int
    {
        $db = $this->db();
        $faltam = $db->table('emp_unidades as u')->leftJoin('com_unidades as c', 'c.unidade_id', '=', 'u.id')->where('u.emp_id', $empId)->whereNull('c.id')->pluck('u.id')->all();
        $n = 0;
        foreach ($faltam as $uid) {
            try {
                $db->table('com_unidades')->insert(['emp_id' => $empId, 'unidade_id' => $uid, 'situacao' => 'DISPONIVEL', 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
                $n++;
            } catch (\Throwable $e) {
                // outra requisicao criou a mesma linha: ignora (indice unico)
            }
        }
        return $n;
    }

    /** Motivos que impedem operar comercialmente a unidade (proposta, reserva ou venda). */
    public function bloqueios(int $empId, int $unidadeId, ?object $linha = null): array
    {
        $db = $this->db();
        $b = [];
        if (!$this->liberadoComercial($empId)) { $b[] = 'Empreendimento não liberado comercialmente.'; }
        $linha = $linha ?: $db->table('com_unidades')->where('unidade_id', $unidadeId)->first();
        if (!$linha) { $b[] = 'Unidade sem situação comercial (sincronize o espelho).'; return $b; }
        if (in_array($linha->situacao, ['BLOQ_COMERCIAL', 'BLOQ_TECNICO', 'INDISPONIVEL'], true)) { $b[] = 'Unidade ' . mb_strtolower(config('comercial.situacoes_unidade')[$linha->situacao]) . '.'; }
        $t = app(ComTabelaService::class)->vigente($empId);
        if (!$t) { $b[] = 'Não há tabela de vendas aprovada, publicada e vigente.'; }
        else {
            $it = $db->table('com_tabela_itens')->where('tabela_id', $t->id)->where('unidade_id', $unidadeId)->first();
            if (!$it || (float) $it->preco_final <= 0) { $b[] = 'Unidade sem preço na tabela vigente V' . $t->versao . '.'; }
        }
        return $b;
    }

    /**
     * Unica porta de entrada para mudar a situacao. $origem: MANUAL (tela do espelho) ou FLUXO:<modulo> (proposta, reserva, contrato).
     * $de limita as situacoes de partida aceitas (o chamador re-valida sob o lock). $versao: concorrencia otimista da tela.
     */
    public function transicao(int $empId, int $unidadeId, string $para, ?string $motivo, string $origem = 'MANUAL', ?array $de = null, ?int $versao = null): object
    {
        $manual = $origem === 'MANUAL';
        if ($manual) {
            $this->exigir('espelho');
        }
        $cfg = config('comercial');
        if (!isset($cfg['situacoes_unidade'][$para])) {
            throw new TerrenoException('Situação inválida.');
        }
        return $this->tx(function () use ($empId, $unidadeId, $para, $motivo, $origem, $de, $versao, $manual, $cfg) {
            $e = $this->empAcesso($empId);
            $this->exigirOperavel($e);
            $db = $this->db();
            $l = $db->table('com_unidades')->where('unidade_id', $unidadeId)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$l) { throw new TerrenoException('Unidade não encontrada no espelho comercial.', 404); }
            if ($versao !== null && (int) $l->versao !== $versao) {
                throw new TerrenoException('A unidade foi alterada por outra pessoa enquanto você a consultava. Atualize o espelho e tente novamente.', 409);
            }
            if ($de !== null && !in_array($l->situacao, $de, true)) {
                throw new TerrenoException('A unidade não está mais ' . implode(' ou ', array_map(function ($s) use ($cfg) { return mb_strtolower($cfg['situacoes_unidade'][$s]); }, $de)) . ' (situação atual: ' . mb_strtolower($cfg['situacoes_unidade'][$l->situacao]) . ').', 409);
            }
            $matriz = $manual ? $cfg['transicoes_manuais'] : $cfg['transicoes_fluxo'];
            if ($l->situacao === $para) {
                throw new TerrenoException('A unidade já está ' . mb_strtolower($cfg['situacoes_unidade'][$para]) . '.');
            }
            if (!in_array($para, $matriz[$l->situacao] ?? [], true)) {
                throw new TerrenoException('Não é permitido mudar a unidade de "' . $cfg['situacoes_unidade'][$l->situacao] . '" para "' . $cfg['situacoes_unidade'][$para] . '"' . ($manual ? ' pelo espelho. Vendas, reservas e propostas seguem o fluxo próprio.' : '.'));
            }
            if ($manual && in_array($para, ['BLOQ_COMERCIAL', 'BLOQ_TECNICO', 'INDISPONIVEL'], true) && (!$motivo || mb_strlen(trim($motivo)) < 10)) {
                throw new TerrenoException('Informe o motivo do bloqueio (mínimo de 10 caracteres).');
            }
            if (in_array($para, ['EM_PROPOSTA', 'RESERVADA', 'VENDIDA'], true)) {
                $b = $para === 'VENDIDA' ? ($this->liberadoComercial($empId) ? [] : ['Empreendimento não liberado comercialmente.']) : $this->bloqueios($empId, $unidadeId, (object) ['situacao' => 'DISPONIVEL']);   // revalida liberacao, preco e tabela agora (a venda segue a tabela da proposta)
                if ($b) { throw new TerrenoException(array_merge(['Operação bloqueada:'], $b)); }
            }
            $db->table('com_unidades')->where('id', $l->id)->update(['situacao' => $para, 'motivo' => $this->txt($motivo, 255), 'versao' => (int) $l->versao + 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()]);
            $this->registrar($empId, 'UNIDADE ' . mb_strtoupper($cfg['situacoes_unidade'][$para]), ['situacao' => $l->situacao, 'versao' => (int) $l->versao], ['situacao' => $para, 'versao' => (int) $l->versao + 1], $motivo ? trim($motivo) : null, null, null, 'UNIDADE', $unidadeId, $origem);
            return $db->table('com_unidades')->where('id', $l->id)->first();
        });
    }

    public function salvarDados(int $empId, int $unidadeId, array $in): void
    {
        $this->exigir('espelho');
        $this->tx(function () use ($empId, $unidadeId, $in) {
            $e = $this->empAcesso($empId);
            $this->exigirOperavel($e);
            $db = $this->db();
            $l = $db->table('com_unidades')->where('unidade_id', $unidadeId)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$l) { throw new TerrenoException('Unidade não encontrada no espelho comercial.', 404); }
            if (isset($in['versao']) && (int) $in['versao'] !== (int) $l->versao) {
                throw new TerrenoException('A unidade foi alterada por outra pessoa. Atualize o espelho e tente novamente.', 409);
            }
            $dados = ['vista' => $this->txt($in['vista'] ?? '', 80), 'diferenciais' => $this->txt($in['diferenciais'] ?? '', 255)];
            $db->table('com_unidades')->where('id', $l->id)->update($dados + ['versao' => (int) $l->versao + 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()]);
            $this->registrar($empId, 'UNIDADE DADOS COMERCIAIS', ['vista' => $l->vista, 'diferenciais' => $l->diferenciais], $dados, null, null, null, 'UNIDADE', $unidadeId, 'MANUAL');
        });
    }

    // ------------------------------------------------------------------ complementos
    public function complementos(int $empId): array
    {
        return $this->db()->table('com_complementos')->where('emp_id', $empId)->orderBy('tipo')->orderBy('codigo')->get()->all();
    }

    public function salvarComplemento(int $empId, array $in): int
    {
        $this->exigir('complementos');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId);
            $this->exigirOperavel($e);
            $db = $this->db();
            $cfg = config('comercial');
            $tipo = (string) ($in['tipo'] ?? ''); $cod = strtoupper(preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($in['codigo'] ?? '')));
            $erros = [];
            if (!isset($cfg['tipos_complemento'][$tipo])) { $erros[] = 'Informe o tipo.'; }
            if ($cod === '') { $erros[] = 'Informe o código.'; }
            $preco = ($in['preco'] ?? '') === '' ? 0.0 : $this->num($in['preco']);
            $area = ($in['area'] ?? '') === '' ? 0.0 : $this->num($in['area']);
            if ($preco < 0 || $area < 0) { $erros[] = 'Preço e área não podem ser negativos.'; }
            $est = !empty($in['estrutura_id']) ? (int) $in['estrutura_id'] : null;
            if ($est && !$db->table('emp_estrutura')->where('id', $est)->where('emp_id', $empId)->exists()) { $erros[] = 'Estrutura física não encontrada.'; }
            $uni = !empty($in['unidade_id']) ? (int) $in['unidade_id'] : null;
            if ($uni && !$db->table('emp_unidades')->where('id', $uni)->where('emp_id', $empId)->exists()) { $erros[] = 'Unidade não encontrada.'; }
            $sit = (string) ($in['situacao'] ?? 'DISPONIVEL');
            if (!isset($cfg['situacoes_complemento'][$sit])) { $erros[] = 'Situação inválida.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $dados = ['tipo' => $tipo, 'codigo' => mb_substr($cod, 0, 20), 'descricao' => $this->txt($in['descricao'] ?? '', 150), 'estrutura_id' => $est, 'area' => $area, 'preco' => $preco, 'unidade_id' => $uni, 'situacao' => $sit, 'updated_at' => now()];
            if (!empty($in['id'])) {
                $a = $db->table('com_complementos')->where('id', (int) $in['id'])->where('emp_id', $empId)->lockForUpdate()->first();
                if (!$a) { throw new TerrenoException('Registro não encontrado.', 404); }
                if (isset($in['versao']) && (int) $in['versao'] !== (int) $a->versao) { throw new TerrenoException('O registro foi alterado por outra pessoa. Atualize e tente novamente.', 409); }
                if ($a->situacao === 'VENDIDO') { throw new TerrenoException('Complemento vendido não pode ser alterado por esta tela.'); }
                if ($db->table('com_complementos')->where('emp_id', $empId)->where('tipo', $tipo)->where('codigo', $dados['codigo'])->where('id', '<>', $a->id)->exists()) { throw new TerrenoException('Já existe ' . mb_strtolower($cfg['tipos_complemento'][$tipo]) . ' com o código ' . $dados['codigo'] . '.'); }
                $db->table('com_complementos')->where('id', $a->id)->update($dados + ['versao' => (int) $a->versao + 1]);
                $this->registrar($empId, 'COMPLEMENTO ALTERADO', $a, $dados, null, null, null, 'COMPLEMENTO', (int) $a->id);
                return (int) $a->id;
            }
            if ($db->table('com_complementos')->where('emp_id', $empId)->where('tipo', $tipo)->where('codigo', $dados['codigo'])->exists()) { throw new TerrenoException('Já existe ' . mb_strtolower($cfg['tipos_complemento'][$tipo]) . ' com o código ' . $dados['codigo'] . '.'); }
            $id = (int) $db->table('com_complementos')->insertGetId($dados + ['emp_id' => $empId, 'versao' => 1, 'created_at' => now()]);
            $this->registrar($empId, 'COMPLEMENTO INCLUÍDO', null, $dados, null, null, null, 'COMPLEMENTO', $id);
            return $id;
        });
    }

    public function excluirComplemento(int $empId, int $id): void
    {
        $this->exigir('excluir');
        $this->tx(function () use ($empId, $id) {
            $this->empAcesso($empId);
            $a = $this->db()->table('com_complementos')->where('id', $id)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$a) { throw new TerrenoException('Registro não encontrado.', 404); }
            $deps = [];
            if ($a->unidade_id) { $deps[] = 'vinculado a uma unidade.'; }
            if (in_array($a->situacao, ['VINCULADO', 'VENDIDO'], true)) { $deps[] = 'situação ' . mb_strtolower(config('comercial.situacoes_complemento')[$a->situacao]) . '.'; }
            if ($deps) { throw new TerrenoException(array_merge(['Não é possível excluir ' . $a->codigo . ':'], $deps)); }
            $this->registrar($empId, 'COMPLEMENTO EXCLUÍDO', $a, null, null, null, null, 'COMPLEMENTO', $id);
            $this->db()->table('com_complementos')->where('id', $id)->delete();
        });
    }
}
