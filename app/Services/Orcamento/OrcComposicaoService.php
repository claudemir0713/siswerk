<?php

namespace App\Services\Orcamento;

use App\Services\Terreno\TerrenoException;

/**
 * Composicoes proprias versionadas (coeficientes, produtividade, perdas e memoria de calculo). Uma versao VIGENTE ou SUPERADA
 * nunca e editada: alteracoes geram nova versao (RASCUNHO) e a publicacao supera a anterior. Orcamentos apontam para a
 * versao exata usada. A copia de uma composicao SINAPI cria composicao PROPRIA (a base SINAPI nao e alterada).
 */
class OrcComposicaoService extends OrcBase
{
    public function listar(): array
    {
        $db = $this->db();
        $usos = $db->table('orc_itens')->whereNotNull('composicao_id')->selectRaw('composicao_id, COUNT(*) n')->groupBy('composicao_id')->pluck('n', 'composicao_id')->all();
        $itens = $db->table('orc_composicao_itens')->orderBy('ordem')->orderBy('id')->get()->groupBy('composicao_id');
        $r = [];
        foreach ($db->table('orc_composicoes')->orderBy('codigo')->orderByDesc('versao')->get() as $c) {
            $c->itens = ($itens[$c->id] ?? collect())->values()->all();
            $c->usos = (int) ($usos[$c->id] ?? 0);
            $r[] = $c;
        }
        return $r;
    }

    private function composicao(int $id, bool $lock = false)
    {
        $q = $this->db()->table('orc_composicoes')->where('id', $id);
        $c = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$c) {
            throw new TerrenoException('Composição não encontrada.', 404);
        }
        return $c;
    }

    private function exigirRascunho($c): void
    {
        if ($c->situacao !== 'RASCUNHO') {
            throw new TerrenoException('A composição ' . $c->codigo . ' V' . $c->versao . ' está ' . mb_strtolower(config('orcamento.situacoes_composicao')[$c->situacao]) . ' e não pode ser alterada. Crie uma nova versão.');
        }
    }

    public function salvar(int $empId, array $in): int
    {
        $this->exigir('precificar');
        $this->empAcesso($empId);
        $id = (int) ($in['id'] ?? 0);
        $cod = strtoupper(preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($in['codigo'] ?? '')));
        $nome = $this->txt($in['nome'] ?? '', 200);
        $und = $this->txt($in['unidade'] ?? '', 10);
        $erros = [];
        if (!$nome) { $erros[] = 'Informe a descrição da composição.'; }
        if (!$und) { $erros[] = 'Informe a unidade.'; }
        if (!$id && $cod === '') { $erros[] = 'Informe o código da composição.'; }
        if ($erros) { throw new TerrenoException($erros); }
        return $this->tx(function () use ($empId, $id, $cod, $nome, $und, $in) {
            $db = $this->db();
            $dados = ['nome' => $nome, 'unidade' => $und, 'produtividade' => ($in['produtividade'] ?? '') === '' ? null : $this->num($in['produtividade']), 'memoria' => $this->txt($in['memoria'] ?? '', 4000), 'justificativa' => $this->txt($in['justificativa'] ?? '', 255),
                'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()];
            if ($id) {
                $c = $this->composicao($id, true);
                $this->exigirRascunho($c);
                $db->table('orc_composicoes')->where('id', $id)->update($dados);
                $this->registrar(0, 'COMPOSIÇÃO ALTERADA', ['codigo' => $c->codigo, 'versao' => $c->versao, 'nome' => $c->nome], $dados);
                return $id;
            }
            if ($db->table('orc_composicoes')->where('codigo', $cod)->exists()) {
                throw new TerrenoException('Já existe composição com o código ' . $cod . '. Para alterá-la, crie uma nova versão.');
            }
            $id = (int) $db->table('orc_composicoes')->insertGetId($dados + ['codigo' => mb_substr($cod, 0, 20), 'versao' => 1, 'origem' => 'PROPRIA', 'situacao' => 'RASCUNHO', 'created_at' => now()]);
            $this->registrar(0, 'COMPOSIÇÃO CRIADA', null, ['codigo' => $cod, 'versao' => 1, 'nome' => $nome]);
            return $id;
        });
    }

    public function salvarItem(int $empId, int $cid, array $in): int
    {
        $this->exigir('precificar');
        $this->empAcesso($empId);
        $categoria = $in['categoria'] ?? '';
        $fonte = $in['fonte_preco'] ?? 'SINAPI';
        $desc = $this->txt($in['descricao'] ?? '', 200);
        $und = $this->txt($in['unidade'] ?? '', 10);
        $coef = $this->num($in['coeficiente'] ?? 0);
        $perda = ($in['perda_pct'] ?? '') === '' ? 0.0 : $this->num($in['perda_pct']);
        $erros = [];
        if (!isset(config('orcamento.categorias_insumo')[$categoria])) { $erros[] = 'Informe a categoria do insumo.'; }
        if (!isset(config('orcamento.fontes_preco_insumo')[$fonte])) { $erros[] = 'Informe a fonte do preço.'; }
        if (!$desc) { $erros[] = 'Informe a descrição do insumo.'; }
        if (!$und) { $erros[] = 'Informe a unidade do insumo.'; }
        if ($coef <= 0) { $erros[] = 'O coeficiente deve ser maior que zero.'; }
        if ($perda < 0 || $perda > 100) { $erros[] = 'A perda deve estar entre 0 e 100%.'; }
        $sin = $this->txt($in['sinapi_codigo'] ?? '', 20);
        $prod = !empty($in['prod_id']) ? (int) $in['prod_id'] : null;
        $man = ($in['preco_manual'] ?? '') === '' ? null : $this->num($in['preco_manual']);
        if ($fonte === 'SINAPI' && !$sin) { $erros[] = 'Informe o código SINAPI.'; }
        if ($fonte === 'PRODUTO' && (!$prod || !$this->db()->table('prod')->where('Id', $prod)->exists())) { $erros[] = 'Selecione o produto cadastrado.'; }
        if ($fonte === 'MANUAL' && ($man === null || $man <= 0)) { $erros[] = 'Informe o valor manual.'; }
        if ($erros) { throw new TerrenoException($erros); }
        return $this->tx(function () use ($empId, $cid, $in, $categoria, $fonte, $desc, $und, $coef, $perda, $sin, $prod, $man) {
            $db = $this->db();
            $c = $this->composicao($cid, true);
            $this->exigirRascunho($c);
            $dados = ['categoria' => $categoria, 'descricao' => $desc, 'unidade' => $und, 'coeficiente' => $coef, 'perda_pct' => $perda, 'fonte_preco' => $fonte,
                'sinapi_tipo' => $fonte === 'SINAPI' ? (($in['sinapi_tipo'] ?? 'INSUMO') === 'COMPOSICAO' ? 'COMPOSICAO' : 'INSUMO') : null,
                'sinapi_codigo' => $fonte === 'SINAPI' ? $sin : null, 'prod_id' => $fonte === 'PRODUTO' ? $prod : null, 'preco_manual' => $fonte === 'MANUAL' ? $man : null];
            if (!empty($in['id'])) {
                if (!$db->table('orc_composicao_itens')->where('id', (int) $in['id'])->where('composicao_id', $cid)->exists()) {
                    throw new TerrenoException('Insumo não encontrado.', 404);
                }
                $db->table('orc_composicao_itens')->where('id', (int) $in['id'])->update($dados);
                $id = (int) $in['id'];
            } else {
                $id = (int) $db->table('orc_composicao_itens')->insertGetId($dados + ['composicao_id' => $cid, 'ordem' => (int) $db->table('orc_composicao_itens')->where('composicao_id', $cid)->max('ordem') + 1]);
            }
            $this->registrar(0, 'INSUMO DE COMPOSIÇÃO SALVO', null, ['composicao' => $c->codigo . ' V' . $c->versao] + $dados);
            return $id;
        });
    }

    public function excluirItem(int $empId, int $cid, int $iid): void
    {
        $this->exigir('precificar');
        $this->empAcesso($empId);
        $this->tx(function () use ($cid, $iid) {
            $c = $this->composicao($cid, true);
            $this->exigirRascunho($c);
            $it = $this->db()->table('orc_composicao_itens')->where('id', $iid)->where('composicao_id', $cid)->first();
            if (!$it) {
                throw new TerrenoException('Insumo não encontrado.', 404);
            }
            $this->db()->table('orc_composicao_itens')->where('id', $iid)->delete();
            $this->registrar(0, 'INSUMO DE COMPOSIÇÃO EXCLUÍDO', $it);
        });
    }

    /** Estrutura minima para publicar: insumos, coeficientes positivos e dados da fonte de preco. */
    public function problemas(int $cid): array
    {
        $itens = $this->db()->table('orc_composicao_itens')->where('composicao_id', $cid)->get();
        $p = [];
        if (!$itens->count()) {
            $p[] = 'A composição não tem insumos.';
        }
        foreach ($itens as $i) {
            if ((float) $i->coeficiente <= 0) { $p[] = $i->descricao . ': coeficiente inválido.'; }
            if ($i->fonte_preco === 'SINAPI' && !$i->sinapi_codigo) { $p[] = $i->descricao . ': sem código SINAPI.'; }
            if ($i->fonte_preco === 'PRODUTO' && !$i->prod_id) { $p[] = $i->descricao . ': sem produto.'; }
            if ($i->fonte_preco === 'MANUAL' && (float) $i->preco_manual <= 0) { $p[] = $i->descricao . ': sem valor manual.'; }
        }
        return $p;
    }

    public function publicar(int $empId, int $cid): void
    {
        $this->exigir('precificar');
        $this->empAcesso($empId);
        $this->tx(function () use ($cid) {
            $c = $this->composicao($cid, true);
            $this->exigirRascunho($c);
            $p = $this->problemas($cid);
            if ($p) {
                throw new TerrenoException(array_merge(['A composição está incompleta e não pode ser publicada:'], $p));
            }
            if (!$c->memoria || mb_strlen(trim($c->memoria)) < config('orcamento.memoria_min')) {
                throw new TerrenoException('Registre a memória de cálculo da composição (mínimo de ' . config('orcamento.memoria_min') . ' caracteres).');
            }
            $this->db()->table('orc_composicoes')->where('codigo', $c->codigo)->where('situacao', 'VIGENTE')->update(['situacao' => 'SUPERADA', 'updated_at' => now()]);
            $this->db()->table('orc_composicoes')->where('id', $cid)->update(['situacao' => 'VIGENTE', 'updated_at' => now()]);
            $this->registrar(0, 'COMPOSIÇÃO PUBLICADA', null, ['codigo' => $c->codigo, 'versao' => $c->versao]);
        });
    }

    /** Nova versao (rascunho) copiando a atual; a anterior permanece intacta. */
    public function novaVersao(int $empId, int $cid, ?string $justificativa): int
    {
        $this->exigir('precificar');
        $this->empAcesso($empId);
        if (!$justificativa || mb_strlen(trim($justificativa)) < 10) {
            throw new TerrenoException('Informe a justificativa da nova versão (mínimo de 10 caracteres).');
        }
        return $this->tx(function () use ($cid, $justificativa) {
            $db = $this->db();
            $c = $this->composicao($cid, true);
            if ($c->situacao === 'RASCUNHO') {
                throw new TerrenoException('Esta versão ainda é rascunho: edite-a diretamente.');
            }
            if ($db->table('orc_composicoes')->where('codigo', $c->codigo)->where('situacao', 'RASCUNHO')->exists()) {
                throw new TerrenoException('Já existe uma versão em rascunho desta composição.');
            }
            $nova = (int) $db->table('orc_composicoes')->insertGetId([
                'codigo' => $c->codigo, 'versao' => (int) $db->table('orc_composicoes')->where('codigo', $c->codigo)->max('versao') + 1, 'nome' => $c->nome, 'unidade' => $c->unidade, 'origem' => $c->origem,
                'sinapi_codigo' => $c->sinapi_codigo, 'sinapi_competencia' => $c->sinapi_competencia, 'situacao' => 'RASCUNHO', 'produtividade' => $c->produtividade, 'memoria' => $c->memoria,
                'justificativa' => mb_substr(trim($justificativa), 0, 255), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($db->table('orc_composicao_itens')->where('composicao_id', $cid)->get() as $i) {
                $a = (array) $i; unset($a['id']); $a['composicao_id'] = $nova;
                $db->table('orc_composicao_itens')->insert($a);
            }
            $this->registrar(0, 'COMPOSIÇÃO NOVA VERSÃO', ['codigo' => $c->codigo, 'versao' => $c->versao], ['versao' => $db->table('orc_composicoes')->where('id', $nova)->value('versao')], $justificativa);
            return $nova;
        });
    }

    /** Exclusao definitiva: so rascunho sem uso (a versao 1 sem outras versoes tambem libera o codigo). */
    public function excluir(int $empId, int $cid): void
    {
        $this->exigir('excluir');
        $this->empAcesso($empId);
        $this->tx(function () use ($cid) {
            $c = $this->composicao($cid, true);
            $db = $this->db();
            $deps = [];
            if ($c->situacao !== 'RASCUNHO') { $deps[] = 'Somente rascunhos podem ser excluídos; versões publicadas ficam preservadas.'; }
            if ($db->table('orc_itens')->where('composicao_id', $cid)->exists()) { $deps[] = 'Composição usada em orçamento.'; }
            if ($deps) {
                throw new TerrenoException(array_merge(['Não é possível excluir:'], $deps));
            }
            $this->registrar(0, 'COMPOSIÇÃO EXCLUÍDA', ['codigo' => $c->codigo, 'versao' => $c->versao, 'nome' => $c->nome]);
            $db->table('orc_composicao_itens')->where('composicao_id', $cid)->delete();
            $db->table('orc_composicoes')->where('id', $cid)->delete();
        });
    }

    /** Copia uma composicao SINAPI (competencia/UF/regime) como composicao PROPRIA em rascunho. */
    public function copiarSinapi(int $empId, array $in): int
    {
        $this->exigir('precificar');
        $this->empAcesso($empId);
        $comp = (string) ($in['competencia'] ?? ''); $uf = (string) ($in['uf'] ?? 'SC'); $reg = (string) ($in['regime'] ?? 'NAO_DESONERADO'); $cod = trim((string) ($in['sinapi_codigo'] ?? ''));
        $novo = strtoupper(preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($in['codigo'] ?? ''))) ?: 'P' . $cod;
        $est = app(OrcSinapiService::class)->estruturaComposicao($comp, $uf, $reg, $cod);
        if (!$est['linhas']->count()) {
            throw new TerrenoException('A estrutura (coeficientes) da composição SINAPI ' . $cod . ' não foi importada para ' . $comp . '/' . $uf . '. Importe o arquivo de coeficientes.');
        }
        $rev = (int) $est['revisao'];
        return $this->tx(function () use ($empId, $est, $comp, $uf, $reg, $cod, $novo, $rev) {
            $db = $this->db();
            if ($db->table('orc_composicoes')->where('codigo', mb_substr($novo, 0, 20))->exists()) {
                throw new TerrenoException('Já existe composição com o código ' . $novo . '.');
            }
            $id = (int) $db->table('orc_composicoes')->insertGetId([
                'codigo' => mb_substr($novo, 0, 20), 'versao' => 1, 'nome' => mb_substr($est['cab']->descricao, 0, 200), 'unidade' => mb_substr((string) ($est['cab']->unidade ?: 'UN'), 0, 10), 'origem' => 'SINAPI_COPIA', 'sinapi_codigo' => $cod,
                'sinapi_competencia' => $comp, 'situacao' => 'RASCUNHO', 'memoria' => 'Cópia da composição SINAPI ' . $cod . ' (' . $comp . '/' . $uf . ', ' . $reg . '). Revise coeficientes e perdas.', 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ordem = 0;
            foreach ($est['linhas'] as $l) {
                $ins = $db->table('orc_sinapi_itens')->where(['competencia' => $comp, 'uf' => $uf, 'regime' => $reg, 'revisao' => $rev, 'tipo' => $l->item_tipo, 'codigo' => $l->item_codigo])->first();
                $db->table('orc_composicao_itens')->insert([
                    'composicao_id' => $id, 'categoria' => 'MATERIAL', 'descricao' => mb_substr($ins ? $ins->descricao : 'Item SINAPI ' . $l->item_codigo, 0, 200), 'unidade' => mb_substr((string) (($ins && $ins->unidade) ? $ins->unidade : 'UN'), 0, 10),
                    'coeficiente' => $l->coeficiente, 'perda_pct' => 0, 'fonte_preco' => 'SINAPI', 'sinapi_tipo' => $l->item_tipo, 'sinapi_codigo' => $l->item_codigo, 'ordem' => ++$ordem,
                ]);
            }
            $this->registrar($empId, 'COMPOSIÇÃO COPIADA DO SINAPI', ['sinapi' => $cod, 'competencia' => $comp, 'uf' => $uf, 'regime' => $reg], ['composicao' => $novo, 'itens' => $ordem]);
            return $id;
        });
    }
}
