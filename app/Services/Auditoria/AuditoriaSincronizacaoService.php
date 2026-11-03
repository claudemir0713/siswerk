<?php

namespace App\Services\Auditoria;

use App\Services\Conta\ContaSincronizadaService;
use App\Services\Produto\ProdutoSincronizadoService;
use App\Support\BasesSincronizadas;
use Illuminate\Support\Facades\DB;

/**
 * Auditoria de sincronizacao de produtos e contas entre as tres bases.
 *
 * Os registros sao comparados pelo codigo comum (prod.Id / conta.Cod). Grupo,
 * subgrupo e unidade sao comparados pelos codigos (gru_cod, sub_cod, und), nunca
 * por Id interno. A checagem e somente leitura; o unico ponto que grava e gerar(),
 * que cria o registro apenas na base em que ele falta, com o mesmo codigo.
 *
 * Situacao de cada codigo (a primeira que se aplica):
 *   erro_leitura - alguma base nao pode ser lida;
 *   duplicado    - a mesma descricao aparece com outro codigo em alguma base;
 *   divergente   - as bases que tem o codigo discordam em algum campo;
 *   faltando     - falta em uma ou duas bases e as demais concordam;
 *   sincronizado - existe nas tres com os mesmos dados.
 */
class AuditoriaSincronizacaoService
{
    const TIPOS = ['produtos', 'contas'];

    const SITUACOES = [
        'sincronizado' => 'Sincronizado',
        'divergente' => 'Dados divergentes',
        'faltando' => 'Faltando em uma base',
        'duplicado' => 'Possível duplicado',
        'erro_leitura' => 'Erro de leitura',
    ];

    const CAMPOS = [
        'produtos' => ['codigo' => 'Código', 'descricao' => 'Descrição', 'grupo' => 'Grupo', 'subgrupo' => 'Subgrupo', 'unidade' => 'Unidade', 'tipo' => 'Tipo', 'mov_estoque' => 'Movimenta estoque', 'conversoes' => 'Conversões'],
        'contas' => ['codigo' => 'Código', 'descricao' => 'Conta', 'debito' => 'Permite débito', 'credito' => 'Permite crédito', 'adiantamento' => 'Adiantamento'],
    ];

    /** Lista completa de um tipo, com resumo por situacao. Somente leitura. */
    public function checar(string $tipo): array
    {
        $dados = $this->carregar($tipo);
        $linhas = [];
        foreach ($this->codigos($dados) as $codigo) $linhas[] = $this->linha($tipo, $dados, $codigo);

        $resumo = array_fill_keys(array_keys(self::SITUACOES), 0);
        foreach ($linhas as $linha) $resumo[$linha['status']]++;

        return [
            'tipo' => $tipo,
            'linhas' => $linhas,
            'resumo' => $resumo,
            'erros_leitura' => $this->errosLeitura($dados),
            'checado_em' => date('d/m/Y H:i:s'),
        ];
    }

    /** Comparacao campo a campo de um codigo nas tres bases. Somente leitura. */
    public function detalhe(string $tipo, int $codigo): array
    {
        return $this->montarDetalhe($tipo, $this->carregar($tipo), $codigo);
    }

    /**
     * Cria o registro somente na base em que falta, com o mesmo codigo e os dados
     * comuns das outras bases. Nada existente e alterado.
     *
     * @throws AuditoriaSincronizacaoException
     */
    public function gerar(string $tipo, int $codigo, string $base): array
    {
        $trava = $tipo === 'produtos' ? ProdutoSincronizadoService::LOCK : ContaSincronizadaService::LOCK;

        try {
            return BasesSincronizadas::comTrava($trava, function () use ($tipo, $codigo, $base) {
                // Tudo e relido dentro da trava: a tela pode estar desatualizada.
                $origem = $this->gerarItem($tipo, $this->carregar($tipo), $codigo, $base)['origem'];

                // Checagem de novo, ja com o registro gerado.
                $dados = $this->carregar($tipo);
                return [
                    'mensagem' => "Cadastro {$codigo} gerado na base " . BasesSincronizadas::nomes()[$base] . ' a partir de ' . BasesSincronizadas::nomes()[$origem] . '.',
                    'linha' => $this->linha($tipo, $dados, $codigo),
                    'detalhe' => $this->montarDetalhe($tipo, $dados, $codigo),
                ];
            }, 'Outro cadastro está sendo gravado neste momento. Tente novamente.');
        } catch (AuditoriaSincronizacaoException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            if ($e->getCode() === 409) throw new AuditoriaSincronizacaoException($e->getMessage(), 409);
            throw $e;
        }
    }

    /**
     * Previa do lote: cada par codigo/base faltante. Liberados: situacao "faltando" e
     * validacoes ok. Bloqueados: o motivo, as categorias e, quando aceitam geracao com
     * aviso (possivel duplicado / dados divergentes), as bases de origem possiveis.
     * Somente leitura.
     */
    public function previaLote(string $tipo): array
    {
        $dados = $this->carregar($tipo);
        return ['tipo' => $tipo, 'bases' => BasesSincronizadas::nomes()] + $this->separarLote($tipo, $dados) + [
            'erros_leitura' => $this->errosLeitura($dados),
            'checado_em' => date('d/m/Y H:i:s'),
        ];
    }

    /**
     * Gera os pares codigo/base selecionados na previa, um por vez, sob uma unica trava.
     * Cada item e revalidado com o estado atual antes de gravar; um item recusado ou com
     * falha nao interrompe os demais (a falha desfaz somente a gravacao dele).
     *
     * Item bloqueado (possivel duplicado / divergente) so gera com com_aviso = true, e
     * divergente exige a base de origem. Dependencias faltantes, conversoes orfas, erro
     * de leitura e codigo existente no destino sempre recusam.
     *
     * @param array<int, array{codigo:int, base:string, origem?:?string, com_aviso?:bool}> $itens
     * @throws AuditoriaSincronizacaoException quando a trava nao sai (409)
     */
    public function gerarLote(string $tipo, array $itens): array
    {
        $trava = $tipo === 'produtos' ? ProdutoSincronizadoService::LOCK : ContaSincronizadaService::LOCK;
        @set_time_limit(600);

        // Sem repetidos, na ordem de codigo e depois na ordem das bases.
        $ordemBase = array_flip(BasesSincronizadas::BASES);
        $pedidos = [];
        foreach ($itens as $item) {
            $pedidos[(int) $item['codigo'] . '|' . $item['base']] = [
                'codigo' => (int) $item['codigo'],
                'base' => $item['base'],
                'origem' => $item['origem'] ?? null,
                'com_aviso' => !empty($item['com_aviso']),
            ];
        }
        $pedidos = array_values($pedidos);
        usort($pedidos, function ($a, $b) use ($ordemBase) { return [$a['codigo'], $ordemBase[$a['base']]] <=> [$b['codigo'], $ordemBase[$b['base']]]; });

        try {
            return BasesSincronizadas::comTrava($trava, function () use ($tipo, $pedidos) {
                $dados = $this->carregar($tipo);
                $nomes = BasesSincronizadas::nomes();

                // Bloqueados no estado atual que nao foram selecionados.
                $naoSelecionados = [];
                foreach ($this->separarLote($tipo, $dados)['bloqueados'] as $b) $naoSelecionados[$b['codigo'] . '|' . $b['base']] = $b;
                foreach ($pedidos as $p) unset($naoSelecionados[$p['codigo'] . '|' . $p['base']]);

                $gerados = [];
                $geradosAviso = [];
                $naoGerados = [];
                $erros = [];

                foreach ($pedidos as $pedido) {
                    $codigo = $pedido['codigo'];
                    $base = $pedido['base'];
                    $linha = $this->linha($tipo, $dados, $codigo);
                    $item = ['codigo' => $codigo, 'descricao' => $linha['descricao'], 'base' => $base, 'base_nome' => $nomes[$base], 'com_aviso' => $pedido['com_aviso']];

                    try {
                        $r = $this->gerarItem($tipo, $dados, $codigo, $base, $pedido['origem'], $pedido['com_aviso']);
                        $this->registrarGerado($tipo, $dados, $codigo, $r['origem'], $base);
                        $item += ['origem' => $r['origem'], 'origem_nome' => $nomes[$r['origem']], 'avisos' => $r['avisos']];
                        if ($r['avisos']) $geradosAviso[] = $item; else $gerados[] = $item;
                    } catch (AuditoriaSincronizacaoException $e) {
                        if ($e->getCode() !== 500) {
                            $naoGerados[] = $item + ['motivo' => $e->getMessage()];
                            continue;
                        }
                        $erros[] = $item + ['motivo' => $e->getMessage()];
                        $dados = $this->carregar($tipo); // a falha pode ter deixado algo para tras
                    } catch (\Throwable $e) {
                        report($e);
                        $erros[] = $item + ['motivo' => "Falha ao gerar o código {$codigo} na base {$nomes[$base]}." . (config('app.debug') ? ' ' . $e->getMessage() : '')];
                        $dados = $this->carregar($tipo);
                    }
                }

                return [
                    'tipo' => $tipo,
                    'solicitados' => count($pedidos),
                    'gerados' => $gerados,
                    'gerados_aviso' => $geradosAviso,
                    'nao_gerados' => $naoGerados,
                    'nao_selecionados' => array_values($naoSelecionados),
                    'erros' => $erros,
                ];
            }, 'Outro cadastro está sendo gravado neste momento. Tente novamente.');
        } catch (AuditoriaSincronizacaoException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            if ($e->getCode() === 409) throw new AuditoriaSincronizacaoException($e->getMessage(), 409);
            throw $e;
        }
    }
    // ------------------------------------------------------------------ leitura

    private function carregar(string $tipo): array
    {
        $bases = [];
        foreach (BasesSincronizadas::BASES as $base) {
            try {
                $bases[$base] = ['ok' => true] + ($tipo === 'produtos' ? $this->lerProdutos(DB::connection($base)) : $this->lerContas(DB::connection($base)));
            } catch (\Throwable $e) {
                report($e);
                $bases[$base] = ['ok' => false, 'erro' => $e->getMessage(), 'registros' => [], 'porDescricao' => []];
            }
        }
        return ['tipo' => $tipo, 'bases' => $bases];
    }

    private function lerProdutos($db): array
    {
        $grupos = [];
        foreach ($db->table('prod_grupo')->get(['gru_cod', 'gru_des']) as $g) $grupos[(int) $g->gru_cod] = trim((string) $g->gru_des);
        $subgrupos = [];
        foreach ($db->table('prod_sub_grupo')->get(['gru_cod', 'sub_cod', 'sub_des']) as $s) $subgrupos[(int) $s->gru_cod . '|' . (int) $s->sub_cod] = trim((string) $s->sub_des);
        $unidades = [];
        foreach ($db->table('und_medida')->get(['und', 'descricao']) as $u) $unidades[$this->chaveUnd($u->und)] = ['und' => trim((string) $u->und), 'descricao' => trim((string) $u->descricao)];
        $conversoes = [];
        foreach ($db->table('prod_conversao')->orderBy('Id')->get(['id_prod', 'und', 'fator', 'operador']) as $c) {
            $conversoes[(int) $c->id_prod][] = ['und' => $this->chaveUnd($c->und), 'fator' => (float) $c->fator, 'operador' => $c->operador === '/' ? '/' : '*'];
        }

        $registros = [];
        $porDescricao = [];
        foreach ($db->table('prod')->get(['Id', 'gru_cod', 'sub_cod', 'descricao', 'und', 'tipo', 'mov_estoque']) as $p) {
            $codigo = (int) $p->Id;
            $convs = $conversoes[$codigo] ?? [];
            usort($convs, function ($a, $b) { return [$a['und'], $a['fator'], $a['operador']] <=> [$b['und'], $b['fator'], $b['operador']]; });
            $registros[$codigo] = [
                'codigo' => $codigo,
                'descricao' => trim((string) $p->descricao),
                'grupo' => (int) $p->gru_cod,
                'subgrupo' => (int) $p->sub_cod,
                'unidade' => $this->chaveUnd($p->und),
                'tipo' => trim((string) $p->tipo),
                'mov_estoque' => strtoupper(substr(trim((string) $p->mov_estoque), 0, 1)),
                'conversoes' => $convs,
            ];
            $porDescricao[$this->chaveDescricao($p->descricao)][] = $codigo;
        }

        return compact('registros', 'porDescricao', 'grupos', 'subgrupos', 'unidades', 'conversoes');
    }

    private function lerContas($db): array
    {
        $registros = [];
        $porDescricao = [];
        foreach ($db->table('conta')->whereNotNull('Cod')->get(['Cod', 'Conta', 'Debito', 'Credito', 'adiantamento']) as $c) {
            $codigo = (int) $c->Cod;
            $registros[$codigo] = [
                'codigo' => $codigo,
                'descricao' => trim((string) $c->Conta),
                'debito' => (int) $c->Debito,
                'credito' => (int) $c->Credito,
                'adiantamento' => strtoupper(trim((string) $c->adiantamento)) === 'S' ? 'S' : 'N',
            ];
            $porDescricao[$this->chaveDescricao($c->Conta)][] = $codigo;
        }
        return compact('registros', 'porDescricao');
    }

    // ------------------------------------------------------------- comparacao

    private function codigos(array $dados): array
    {
        $codigos = [];
        foreach ($dados['bases'] as $base) foreach (array_keys($base['registros']) as $codigo) $codigos[$codigo] = true;
        $codigos = array_keys($codigos);
        sort($codigos);
        return $codigos;
    }

    private function linha(string $tipo, array $dados, int $codigo): array
    {
        $presenca = [];
        $duplicados = [];
        $presentes = [];
        $erroLeitura = false;

        foreach (BasesSincronizadas::BASES as $base) {
            $b = $dados['bases'][$base];
            if (!$b['ok']) { $presenca[$base] = null; $erroLeitura = true; continue; }
            $presenca[$base] = isset($b['registros'][$codigo]);
            if ($presenca[$base]) $presentes[] = $base;
        }

        // Mesma descricao com outro codigo, em qualquer base (inclusive onde este codigo falta).
        $descricao = '';
        if ($presentes) {
            $descricao = $dados['bases'][$presentes[0]]['registros'][$codigo]['descricao'];
            $chaves = [];
            foreach ($presentes as $base) $chaves[$this->chaveDescricao($dados['bases'][$base]['registros'][$codigo]['descricao'])] = true;
            unset($chaves['']); // descricao vazia nao identifica duplicidade
            foreach (BasesSincronizadas::BASES as $base) {
                if (!$dados['bases'][$base]['ok']) continue;
                $outros = [];
                foreach (array_keys($chaves) as $chave) {
                    foreach ($dados['bases'][$base]['porDescricao'][$chave] ?? [] as $outro) if ($outro !== $codigo) $outros[] = $outro;
                }
                if ($outros) $duplicados[$base] = array_values(array_unique($outros));
            }
        }

        $divergentes = $this->camposDivergentes($tipo, $dados, $codigo, $presentes);
        $faltando = array_keys(array_filter($presenca, function ($p) { return $p === false; }));

        if ($erroLeitura) $status = 'erro_leitura';
        elseif ($duplicados) $status = 'duplicado';
        elseif ($divergentes) $status = 'divergente';
        elseif ($faltando) $status = 'faltando';
        else $status = 'sincronizado';

        $geracao = [];
        foreach ($presentes ? $faltando : [] as $base) {
            $motivo = $status === 'faltando' ? $this->bloqueioGeracao($tipo, $dados, $codigo, $presentes[0], $base) : 'Geração bloqueada: ' . mb_strtolower(self::SITUACOES[$status], 'UTF-8') . '. Verifique as diferenças.';
            $geracao[$base] = ['permitido' => $motivo === null, 'motivo' => $motivo];
        }

        return [
            'codigo' => $codigo,
            'descricao' => $descricao,
            'presenca' => $presenca,
            'duplicados' => $duplicados,
            'divergentes' => $divergentes,
            'faltando' => $faltando,
            'status' => $status,
            'situacao' => self::SITUACOES[$status],
            'geracao' => $geracao,
            'origem' => $presentes[0] ?? null,
            'presentes' => $presentes,
        ];
    }

    /** @return string[] campos em que as bases que tem o codigo discordam */
    private function camposDivergentes(string $tipo, array $dados, int $codigo, array $presentes): array
    {
        $divergentes = [];
        if (count($presentes) < 2) return $divergentes;
        foreach (array_keys(self::CAMPOS[$tipo]) as $campo) {
            $valores = [];
            foreach ($presentes as $base) $valores[$this->comparavel($campo,$dados['bases'][$base]['registros'][$codigo])] = true;
            if (count($valores) > 1) $divergentes[] = $campo;
        }
        return $divergentes;
    }

    /** Valor usado na comparacao: sem diferenca de espacos e maiusculas. */
    private function comparavel(string $campo, array $r): string
    {
        switch ($campo) {
            case 'descricao': return $this->chaveDescricao($r['descricao']);
            case 'tipo': return mb_strtoupper($r['tipo'], 'UTF-8');
            case 'conversoes':
                return implode(';', array_map(function ($c) { return $c['und'] . '|' . round($c['fator'], 6) . '|' . $c['operador']; }, $r['conversoes']));
            default: return (string) $r[$campo];
        }
    }

    /** null quando pode gerar; senao o motivo do bloqueio. */
    private function bloqueioGeracao(string $tipo, array $dados, int $codigo, string $origem, string $destino): ?string
    {
        if ($tipo !== 'produtos') return null;

        $nome = BasesSincronizadas::nomes()[$destino];
        $r = $dados['bases'][$origem]['registros'][$codigo];
        $d = $dados['bases'][$destino];
        $faltas = [];
        if (!isset($d['grupos'][$r['grupo']])) $faltas[] = "grupo {$r['grupo']}";
        if (!isset($d['subgrupos'][$r['grupo'] . '|' . $r['subgrupo']])) $faltas[] = "subgrupo {$r['grupo']}/{$r['subgrupo']}";
        if (!isset($d['unidades'][$r['unidade']])) $faltas[] = "unidade {$r['unidade']}";
        foreach ($r['conversoes'] as $c) if (!isset($d['unidades'][$c['und']])) $faltas[] = "unidade de conversão {$c['und']}";
        if ($faltas) return "Não é possível gerar na base {$nome}: falta cadastrar " . implode(', ', array_unique($faltas)) . '.';

        // Conversao orfa com este codigo seria herdada pelo produto gerado.
        if (!empty($d['conversoes'][$codigo])) return "Não é possível gerar na base {$nome}: existem conversões sem produto com o código {$codigo}. Verifique o cadastro.";
        return null;
    }

    /** Pares codigo/base faltantes: liberados para gerar e bloqueados com o motivo. */
    private function separarLote(string $tipo, array $dados): array
    {
        $nomes = BasesSincronizadas::nomes();
        $liberados = [];
        $bloqueados = [];
        foreach ($this->codigos($dados) as $codigo) {
            $linha = $this->linha($tipo, $dados, $codigo);
            foreach ($linha['geracao'] as $base => $geracao) {
                $item = [
                    'codigo' => $codigo,
                    'descricao' => $linha['descricao'],
                    'base' => $base,
                    'base_nome' => $nomes[$base],
                    'situacao' => $linha['situacao'],
                ];
                if ($geracao['permitido']) {
                    $liberados[] = $item + ['origem' => $linha['origem'], 'origem_nome' => $nomes[$linha['origem']]];
                } else {
                    $bloqueados[] = $item + $this->analisarBloqueio($tipo, $dados, $linha, $base);
                }
            }
        }
        return compact('liberados', 'bloqueados');
    }

    /**
     * Por que um par codigo/base esta bloqueado e se aceita geracao com aviso.
     * Categorias: duplicado, divergente (com aviso); dependencia, conversao_orfa,
     * erro_leitura (impedem). Divergente oferece cada base que tem o codigo como origem.
     */
    private function analisarBloqueio(string $tipo, array $dados, array $linha, string $destino): array
    {
        $nomes = BasesSincronizadas::nomes();
        $codigo = $linha['codigo'];

        if ($linha['status'] === 'erro_leitura') {
            return ['categorias' => ['erro_leitura'], 'selecionavel' => false, 'exige_origem' => false, 'origens' => [], 'origem' => null,
                'motivo' => 'Erro de leitura em alguma base: não é possível confirmar o destino.'];
        }

        $categorias = [];
        $avisos = [];
        if ($linha['duplicados']) {
            $categorias[] = 'duplicado';
            $avisos[] = 'Possível duplicado: mesma descrição em ' . implode('; ', array_map(function ($base) use ($linha, $nomes) {
                return $nomes[$base] . ' (código ' . implode(', ', $linha['duplicados'][$base]) . ')';
            }, array_keys($linha['duplicados']))) . '.';
        }
        $divergente = (bool) $linha['divergentes'];
        if ($divergente) {
            $categorias[] = 'divergente';
            $avisos[] = 'Dados divergentes em: ' . implode(', ', array_map(function ($c) use ($tipo) { return self::CAMPOS[$tipo][$c]; }, $linha['divergentes'])) . '.';
        }

        // Divergente: qualquer base que tem o codigo pode ser a origem; senao todas concordam.
        $origens = [];
        foreach ($divergente ? $linha['presentes'] : [$linha['origem']] as $origem) {
            $impedimento = $this->bloqueioGeracao($tipo, $dados, $codigo, $origem, $destino);
            $origens[] = ['base' => $origem, 'nome' => $nomes[$origem], 'permitido' => $impedimento === null, 'motivo' => $impedimento];
        }
        $permitidas = array_values(array_filter($origens, function ($o) { return $o['permitido']; }));

        if (!$permitidas) {
            $categorias[] = $this->temConversaoOrfa($tipo, $dados, $codigo, $destino) ? 'conversao_orfa' : 'dependencia';
            $avisos[] = $origens[0]['motivo'];
        } elseif (count($permitidas) < count($origens)) {
            $avisos[] = 'Algumas bases de origem não podem ser usadas por falta de dependência no destino.';
        }

        return [
            'categorias' => array_values(array_unique($categorias)),
            'selecionavel' => (bool) $permitidas,
            'exige_origem' => $divergente,
            'origens' => $origens,
            'origem' => !$divergente && $permitidas ? $permitidas[0]['base'] : null,
            'motivo' => implode(' ', $avisos),
        ];
    }

    private function temConversaoOrfa(string $tipo, array $dados, int $codigo, string $destino): bool
    {
        return $tipo === 'produtos' && !empty($dados['bases'][$destino]['conversoes'][$codigo]);
    }
    private function montarDetalhe(string $tipo, array $dados, int $codigo): array
    {
        $linha = $this->linha($tipo, $dados, $codigo);
        if (!in_array(true, $linha['presenca'], true) && $linha['status'] !== 'erro_leitura') {
            throw new AuditoriaSincronizacaoException("Código {$codigo} não encontrado em nenhuma base.", 404);
        }

        $campos = [];
        foreach (self::CAMPOS[$tipo] as $campo => $rotulo) {
            $valores = [];
            foreach (BasesSincronizadas::BASES as $base) {
                $r = $dados['bases'][$base]['registros'][$codigo] ?? null;
                $valores[$base] = $r ? $this->exibir($tipo, $campo, $r, $dados['bases'][$base]) : null;
            }
            $campos[] = ['campo' => $campo, 'rotulo' => $rotulo, 'valores' => $valores, 'diferente' => in_array($campo, $linha['divergentes'], true)];
        }

        return [
            'tipo' => $tipo,
            'codigo' => $codigo,
            'linha' => $linha,
            'bases' => BasesSincronizadas::nomes(),
            'campos' => $campos,
            'erros_leitura' => $this->errosLeitura($dados),
        ];
    }

    private function exibir(string $tipo, string $campo, array $r, array $base): string
    {
        if ($tipo === 'contas') {
            switch ($campo) {
                case 'debito': case 'credito': return $r[$campo] === -1 ? 'Sim' : ($r[$campo] === 0 ? 'Não' : (string) $r[$campo]);
                case 'adiantamento': return $r['adiantamento'] === 'S' ? 'Sim' : 'Não';
                default: return (string) $r[$campo];
            }
        }

        switch ($campo) {
            case 'grupo':
                return $r['grupo'] . ' - ' . ($base['grupos'][$r['grupo']] ?? '(não cadastrado nesta base)');
            case 'subgrupo':
                return $r['grupo'] . '/' . $r['subgrupo'] . ' - ' . ($base['subgrupos'][$r['grupo'] . '|' . $r['subgrupo']] ?? '(não cadastrado nesta base)');
            case 'unidade':
                return $r['unidade'] . (isset($base['unidades'][$r['unidade']]) ? ' - ' . $base['unidades'][$r['unidade']]['descricao'] : ' (não cadastrada nesta base)');
            case 'mov_estoque':
                return $r['mov_estoque'] === 'S' ? 'Sim' : ($r['mov_estoque'] === 'N' ? 'Não' : ($r['mov_estoque'] ?: '—'));
            case 'conversoes':
                if (!$r['conversoes']) return 'Nenhuma';
                return implode('; ', array_map(function ($c) {
                    return $c['und'] . ' ' . ($c['operador'] === '/' ? '÷' : '×') . ' ' . rtrim(rtrim(number_format($c['fator'], 6, ',', '.'), '0'), ',');
                }, $r['conversoes']));
            default:
                return (string) $r[$campo];
        }
    }

    private function errosLeitura(array $dados): array
    {
        $erros = [];
        foreach ($dados['bases'] as $base => $b) {
            if (!$b['ok']) $erros[$base] = BasesSincronizadas::nomes()[$base] . ': ' . (config('app.debug') ? $b['erro'] : 'não foi possível ler a base.');
        }
        return $erros;
    }

    // ---------------------------------------------------------------- gravacao

    /**
     * Valida e grava um codigo na base faltante, com os dados ja carregados.
     *
     * Sem $comAviso so gera a situacao "faltando". Com $comAviso aceita tambem possivel
     * duplicado e dados divergentes; divergente copia o registro de $origemEscolhida.
     * Erro de leitura, codigo existente no destino, dependencia faltante e conversao
     * orfa sempre bloqueiam.
     *
     * @return array{origem:string, avisos:string[]} base de origem e avisos aceitos
     * @throws AuditoriaSincronizacaoException 422/404 bloqueado pela regra, 500 falha ao gravar
     */
    private function gerarItem(string $tipo, array $dados, int $codigo, string $base, ?string $origemEscolhida = null, bool $comAviso = false): array
    {
        $linha = $this->linha($tipo, $dados, $codigo);
        $nomes = BasesSincronizadas::nomes();
        $nome = $nomes[$base];

        if ($linha['status'] === 'erro_leitura') throw new AuditoriaSincronizacaoException('Geração bloqueada: erro de leitura em alguma base. Execute nova checagem.');
        if (!$linha['presentes']) throw new AuditoriaSincronizacaoException("Código {$codigo} não encontrado em nenhuma base.", 404);
        if ($linha['presenca'][$base] !== false) throw new AuditoriaSincronizacaoException("O código {$codigo} já existe na base {$nome}. Nada foi alterado.");

        $avisos = [];
        if ($linha['duplicados']) $avisos[] = 'duplicado';
        if ($linha['divergentes']) $avisos[] = 'divergente';
        if ($avisos && !$comAviso) {
            throw new AuditoriaSincronizacaoException('Geração bloqueada: a situação atual é "' . self::SITUACOES[$linha['status']] . '". Verifique as diferenças.');
        }

        $origem = $linha['origem'];
        if ($linha['divergentes']) {
            if (!$origemEscolhida || !in_array($origemEscolhida, $linha['presentes'], true)) {
                throw new AuditoriaSincronizacaoException("Dados divergentes: escolha a base de origem do código {$codigo} entre " . implode(', ', array_map(function ($b) use ($nomes) { return $nomes[$b]; }, $linha['presentes'])) . '.');
            }
            $origem = $origemEscolhida;
        }

        $impedimento = $this->bloqueioGeracao($tipo, $dados, $codigo, $origem, $base);
        if ($impedimento !== null) throw new AuditoriaSincronizacaoException($impedimento);

        // Confere direto no destino: alguem pode ter gravado o codigo depois da leitura.
        if ($this->existeNoDestino($tipo, $base, $codigo)) {
            throw new AuditoriaSincronizacaoException("O código {$codigo} já existe na base {$nome}" . ($tipo === 'produtos' ? ' (produto ou conversões)' : '') . '. Nada foi alterado.');
        }

        $registro = $dados['bases'][$origem]['registros'][$codigo];
        $tipo === 'produtos'
            ? $this->gravarProduto($base, $codigo, $registro, $dados['bases'][$base])
            : $this->gravarConta($base, $codigo, $registro);
        return ['origem' => $origem, 'avisos' => $avisos];
    }
    private function existeNoDestino(string $tipo, string $base, int $codigo): bool
    {
        $db = DB::connection($base);
        if ($tipo === 'contas') return $db->table('conta')->where('Cod', $codigo)->exists();
        return $db->table('prod')->where('Id', $codigo)->exists() || $db->table('prod_conversao')->where('id_prod', $codigo)->exists();
    }

    /** Reflete nos dados carregados o registro recem-gerado, para validar os proximos do lote. */
    private function registrarGerado(string $tipo, array &$dados, int $codigo, string $origem, string $base): void
    {
        $registro = $dados['bases'][$origem]['registros'][$codigo];
        $dados['bases'][$base]['registros'][$codigo] = $registro;
        $dados['bases'][$base]['porDescricao'][$this->chaveDescricao($registro['descricao'])][] = $codigo;
        if ($tipo === 'produtos') $dados['bases'][$base]['conversoes'][$codigo] = $registro['conversoes'];
    }

    private function gravarProduto(string $base, int $codigo, array $r, array $destino): void
    {
        $db = DB::connection($base);
        $produtoGravado = false;
        $conversoesGravadas = [];

        try {
            $db->table('prod')->insert([
                'Id' => $codigo,
                'gru_cod' => $r['grupo'],
                'sub_cod' => $r['subgrupo'],
                'descricao' => $r['descricao'],
                'und' => $destino['unidades'][$r['unidade']]['und'],
                'tipo' => $r['tipo'],
                'mov_estoque' => $r['mov_estoque'],
            ]);
            $produtoGravado = true;

            foreach ($r['conversoes'] as $c) {
                $conversoesGravadas[] = $db->table('prod_conversao')->insertGetId([
                    'id_prod' => $codigo,
                    'und' => $destino['unidades'][$c['und']]['und'],
                    'fator' => $c['fator'],
                    'operador' => $c['operador'],
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
            // MyISAM: desfaz apagando somente o que este cadastro inseriu.
            try {
                if ($conversoesGravadas) $db->table('prod_conversao')->whereIn('Id', $conversoesGravadas)->delete();
                if ($produtoGravado) $db->table('prod')->where('Id', $codigo)->delete();
            } catch (\Throwable $limpeza) {
                report($limpeza);
                throw new AuditoriaSincronizacaoException("Falha ao gerar o produto {$codigo} e não foi possível desfazer a gravação parcial. Verifique o cadastro manualmente.", 500);
            }
            throw new AuditoriaSincronizacaoException("Falha ao gerar o produto {$codigo}. Nada foi gravado.", 500);
        }
    }

    private function gravarConta(string $base, int $codigo, array $r): void
    {
        try {
            $db = DB::connection($base);
            $db->table('conta')->insert([
                'N' => ((int) $db->table('conta')->max('N')) + 1,
                'Cod' => $codigo,
                'Conta' => $r['descricao'],
                'Debito' => $r['debito'],
                'Credito' => $r['credito'],
                'adiantamento' => $r['adiantamento'],
            ]);
        } catch (\Throwable $e) {
            report($e);
            throw new AuditoriaSincronizacaoException("Falha ao gerar a conta {$codigo}. Nada foi gravado.", 500);
        }
    }

    // ---------------------------------------------------------------- apoio

    private function chaveDescricao($descricao): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string) $descricao)), 'UTF-8');
    }

    private function chaveUnd($und): string
    {
        return mb_strtoupper(trim((string) $und), 'UTF-8');
    }
}
