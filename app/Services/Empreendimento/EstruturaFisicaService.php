<?php

namespace App\Services\Empreendimento;

use App\Services\Terreno\TerrenoException;

/**
 * Estrutura física por intervalos (DE/ATÉ): configura obra, bloco e pavimentos; classifica os pavimentos (térreo, garagem, lazer,
 * residencial, técnico...); distribui as tipologias por intervalo e unidades por andar (tipologias diferentes no mesmo pavimento
 * e duplex em dois níveis); mostra a prévia sem gravar; gera tudo em lote e desfaz o lote com justificativa e auditoria.
 *
 * Substitui o gerador antigo (gerarUnidades). Reaproveita do módulo: a transação com compensação (TerrenoBase::tx), a auditoria
 * (emp_historicos), a permissão por ação (estruturar / excluir) e as mesmas regras de exclusão por vínculo
 * (vinculosEmLote e liberarEspelhoComercial). Escreve somente em emp_estrutura, emp_unidades, emp_estrutura_lotes e emp_historicos:
 * nunca em fluxo, cli, ca, reservas nem rec_*.
 *
 * Cada erro da prévia carrega o passo do assistente que o resolve ('p': 1 Edifício, 2 Pavimentos, 3 Unidades).
 */
class EstruturaFisicaService extends EmpreendimentoService
{
    public static function classes(): array
    {
        return config('empreendimento.estrutura_fisica.classes');
    }

    /* ------------------------------------------------------------ prévia (somente leitura) */

    public function previa(int $id, array $in): array
    {
        $this->exigir('estruturar');
        $e = $this->emp($id);
        $p = $this->planejar($id, $in);
        return [
            'valido'    => !$p['erros'],
            'instalado' => $this->fisicaInstalada(),
            'aberto'    => $e->status === 'ATIVO',
            'erros'     => $p['erros'],
            'avisos'    => $p['avisos'],
            'kpis'      => $p['kpis'],
            'tipologias' => $p['tipologias'],
            'andares'   => $p['andares'],
        ];
    }

    /** "1, 2, 3, 5" -> "1 a 3, 5" */
    private function intervalos(array $nums): string
    {
        sort($nums);
        $partes = [];
        $ini = $fim = null;
        foreach ($nums as $n) {
            if ($ini === null) {
                $ini = $fim = $n;
            } elseif ($n === $fim + 1) {
                $fim = $n;
            } else {
                $partes[] = $ini === $fim ? (string) $ini : ($fim === $ini + 1 ? $ini . ' e ' . $fim : $ini . ' a ' . $fim);
                $ini = $fim = $n;
            }
        }
        if ($ini !== null) {
            $partes[] = $ini === $fim ? (string) $ini : ($fim === $ini + 1 ? $ini . ' e ' . $fim : $ini . ' a ' . $fim);
        }
        return implode(', ', $partes);
    }

    /** Obra, bloco e pavimentos que já existem na estrutura (para reaproveitar e não duplicar). */
    private function existentes(int $id, string $bloco, int $pavs): array
    {
        $db = $this->db();
        $obra = $db->table('emp_estrutura')->where('emp_id', $id)->where('tipo', 'OBRA')->whereNull('pai_id')->orderBy('id')->first();
        $blocoNo = $obra ? $db->table('emp_estrutura')->where('emp_id', $id)->where('tipo', 'BLOCO')->where('pai_id', $obra->id)->where('nome', 'Bloco ' . $bloco)->first() : null;
        $pav = [];
        if ($blocoNo) {
            $temNivel = $this->fisicaInstalada();
            foreach ($db->table('emp_estrutura')->where('emp_id', $id)->where('pai_id', $blocoNo->id)->get() as $n) {
                $nivel = $temNivel && isset($n->nivel) && $n->nivel ? (int) $n->nivel : (preg_match('/^Pavimento (\d+)\b/', $n->nome, $m) ? (int) $m[1] : 0);
                if ($nivel >= 1 && $nivel <= $pavs && !isset($pav[$nivel])) {
                    $pav[$nivel] = $n;
                }
            }
        }
        return [$obra, $blocoNo, $pav];
    }

    /**
     * Normaliza a configuração e calcula o plano completo (pavimentos, unidades, totais, erros e avisos) sem gravar nada.
     * É a única fonte da verdade: a prévia mostra exatamente o que gerar() grava.
     */
    protected function planejar(int $id, array $in): array
    {
        $db = $this->db();
        $cl = self::classes();
        $lim = config('empreendimento.estrutura_fisica');
        $erros = [];
        $avisos = [];
        $add = function ($m, $p) use (&$erros) { $erros[] = ['m' => $m, 'p' => $p]; };

        /* ---- passo 1: edifício */
        $obra = mb_substr(trim((string) ($in['obra'] ?? '')) ?: 'Obra principal', 0, 80);
        $bloco = mb_strtoupper(trim((string) ($in['bloco'] ?? '')));
        if ($bloco === '' || mb_strlen($bloco) > 10 || !preg_match('/^[\p{L}\p{N}][\p{L}\p{N} _.\-]*$/u', $bloco)) {
            $add('Informe o bloco (até 10 caracteres, só letras e números).', 1);
        }
        $N = (int) ($in['pavimentos'] ?? 0);
        if ($N < 1 || $N > $lim['max_pavimentos']) {
            $add('Informe o total de pavimentos do bloco (de 1 a ' . $lim['max_pavimentos'] . ').', 1);
            $N = 0;
        }
        $vagasTotal = (isset($in['vagas_total']) && $in['vagas_total'] !== '' && $in['vagas_total'] !== null) ? max(0, (int) $in['vagas_total']) : null;
        $prefixo = filter_var($in['prefixo_bloco'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $prefixo = $prefixo === null ? true : $prefixo;

        /* ---- passo 2: classificação dos pavimentos por intervalo */
        $faixas = [];
        $cobre = $N ? array_fill(1, $N, []) : [];
        foreach ((array) ($in['faixas'] ?? []) as $i => $f) {
            $c = strtoupper((string) ($f['classe'] ?? ''));
            $de = (int) ($f['de'] ?? 0);
            $ate = (int) ($f['ate'] ?? 0);
            if (!isset($cl[$c])) {
                $add('Intervalo ' . ($i + 1) . ' da classificação: escolha o tipo de pavimento.', 2);
                continue;
            }
            $rot = $cl[$c]['rotulo'];
            if ($de < 1 || $ate < 1 || $de > $ate) {
                $add($rot . ': o pavimento inicial (' . $de . ') deve ser menor ou igual ao final (' . $ate . ').', 2);
                continue;
            }
            if ($N && $ate > $N) {
                $add($rot . ': o intervalo ' . $de . ' a ' . $ate . ' passa dos ' . $N . ' pavimentos do bloco.', 2);
                continue;
            }
            $area = function ($v) {
                $s = trim((string) $v);
                if ($s === '') { return null; }
                if (strpos($s, ',') !== false) { $s = str_replace(['.', ','], ['', '.'], $s); }
                return is_numeric($s) && (float) $s >= 0 ? round((float) $s, 2) : false;
            };
            $ac = $area($f['area_construida'] ?? '');
            $ap = $area($f['area_computavel'] ?? '');
            if ($ac === false || $ap === false) {
                $add($rot . ': área inválida.', 2);
                continue;
            }
            if ($ac !== null && $ap !== null && $ap > $ac) {
                $add($rot . ': a área computável não pode ser maior que a construída.', 2);
                continue;
            }
            $faixas[] = ['classe' => $c, 'de' => $de, 'ate' => $ate, 'area_construida' => $ac, 'area_computavel' => $ap];
            for ($n = $de; $n <= $ate && $N; $n++) {
                $cobre[$n][] = $c;
            }
        }
        $sem = $dup = [];
        $classeDe = [];
        foreach ($cobre as $n => $lista) {
            if (!count($lista)) {
                $sem[] = $n;
            } elseif (count($lista) > 1) {
                $dup[] = $n;
            }
            if (count($lista)) {
                $classeDe[$n] = $lista[0];
            }
        }
        if ($sem) {
            $add('Pavimento(s) sem classificação: ' . $this->intervalos($sem) . '.', 2);
        }
        if ($dup) {
            $add('Pavimento(s) classificado(s) mais de uma vez (sobreposição): ' . $this->intervalos($dup) . '.', 2);
        }

        /* ---- passo 3: distribuição das tipologias por intervalo */
        $tip = $db->table('emp_tipologias')->where('emp_id', $id)->orderBy('id')->get()->keyBy('id');
        if (!$tip->count()) {
            $add('Cadastre as tipologias (com quantidade) na aba Produto antes de gerar a estrutura.', 3);
        }
        $exist = $db->table('emp_unidades')->where('emp_id', $id)->selectRaw('tipologia_id, count(*) as n')->groupBy('tipologia_id')->pluck('n', 'tipologia_id')->all();
        $usados = array_flip($db->table('emp_unidades')->where('emp_id', $id)->pluck('numero')->all());
        $porAndar = $N ? array_fill(1, $N, []) : [];
        $ocupa = [];
        $duplexes = [];
        $comErro = [];
        $regras = [];
        foreach ((array) ($in['regras'] ?? []) as $i => $r) {
            $tid = (int) ($r['tipologia_id'] ?? 0);
            $t = $tip[$tid] ?? null;
            if (!$t) {
                $add('Distribuição ' . ($i + 1) . ': escolha a tipologia.', 3);
                continue;
            }
            $cod = $t->codigo;
            $de = (int) ($r['de'] ?? 0);
            $ate = (int) ($r['ate'] ?? 0);
            $por = (int) ($r['por'] ?? 0);
            $niv = (int) ($r['niveis'] ?? 1) === 2 ? 2 : 1;
            if ($por < 1 || $por > $lim['max_por_pavimento']) {
                $add($cod . ': informe de 1 a ' . $lim['max_por_pavimento'] . ' unidade(s) por ' . ($niv === 2 ? 'par de pavimentos' : 'pavimento') . '.', 3);
                $comErro[$tid] = true;
                continue;
            }
            if ($de < 1 || $ate < 1 || $de > $ate) {
                $add($cod . ': o pavimento inicial (' . $de . ') deve ser menor ou igual ao final (' . $ate . ').', 3);
                $comErro[$tid] = true;
                continue;
            }
            if ($N && $ate > $N) {
                $add($cod . ': o intervalo ' . $de . ' a ' . $ate . ' passa dos ' . $N . ' pavimentos do bloco.', 3);
                $comErro[$tid] = true;
                continue;
            }
            if ($niv === 2 && (($ate - $de + 1) % 2) !== 0) {
                $add($cod . ': o duplex ocupa 2 pavimentos por unidade, mas o intervalo ' . $de . ' a ' . $ate . ' tem ' . ($ate - $de + 1) . ' pavimento(s) (precisa ser par).', 3);
                $comErro[$tid] = true;
                continue;
            }
            $proibidos = [];
            for ($n = $de; $n <= $ate; $n++) {
                $c = $classeDe[$n] ?? null;
                if ($c && !$cl[$c]['unidades']) {
                    $proibidos[$n] = $cl[$c]['rotulo'];
                }
            }
            if ($proibidos) {
                // maior trecho seguido de pavimentos que recebem unidade dentro do intervalo digitado, para sugerir o De/Até certo
                $trecho = null; $ini = null;
                for ($n = $de; $n <= $ate + 1; $n++) {
                    $ok = $n <= $ate && !isset($proibidos[$n]);
                    if ($ok && $ini === null) { $ini = $n; }
                    if (!$ok && $ini !== null) { if (!$trecho || ($n - 1 - $ini) > ($trecho[1] - $trecho[0])) { $trecho = [$ini, $n - 1]; } $ini = null; }
                }
                $dica = $trecho ? ' Sugestão: use De ' . $trecho[0] . ' e Até ' . $trecho[1] . ' (ou mude a classificação no passo Pavimentos).' : ' Escolha pavimentos que recebem unidade (ou mude a classificação no passo Pavimentos).';
                $add($cod . ': o intervalo ' . $de . ' a ' . $ate . ' inclui o(s) pavimento(s) ' . $this->intervalos(array_keys($proibidos)) . ' (' . implode(', ', array_unique($proibidos)) . '), que não recebe(m) unidade.' . $dica, 3);
                $comErro[$tid] = true;
                continue;
            }
            $conflito = [];
            for ($n = $de; $n <= $ate; $n++) {
                if (isset($ocupa[$tid][$n])) {
                    $conflito[] = $n;
                }
            }
            if ($conflito) {
                $add($cod . ': já está distribuída em outra linha no(s) pavimento(s) ' . $this->intervalos($conflito) . ' (sobreposição). Junte as linhas ou separe os intervalos.', 3);
                $comErro[$tid] = true;
                continue;
            }
            if ($niv === 2) {
                foreach ($duplexes as [$d2, $a2]) {
                    if (max($de, $d2) <= min($ate, $a2) && (($de - $d2) % 2) !== 0) {
                        $add($cod . ': o duplex dos pavimentos ' . $de . ' a ' . $ate . ' não alinha com outro duplex que ocupa parte dos mesmos pavimentos (os pares de pavimentos ficariam desencontrados).', 3);
                        $comErro[$tid] = true;
                        continue 2;
                    }
                }
                $duplexes[] = [$de, $ate];
            }
            for ($n = $de; $n <= $ate; $n++) {
                $ocupa[$tid][$n] = true;
            }
            if ($niv === 1) {
                for ($n = $de; $n <= $ate; $n++) {
                    for ($k = 0; $k < $por; $k++) {
                        $porAndar[$n][] = ['t' => $t, 'sup' => null];
                    }
                }
            } else {
                for ($n = $de; $n < $ate; $n += 2) {
                    for ($k = 0; $k < $por; $k++) {
                        $porAndar[$n][] = ['t' => $t, 'sup' => $n + 1];
                    }
                }
            }
            $regras[] = ['tipologia_id' => $tid, 'de' => $de, 'ate' => $ate, 'por' => $por, 'niveis' => $niv];
        }

        /* ---- numeração das unidades (andar + sequência), sem repetir número que já existe */
        $unidades = [];
        $ajustados = 0;
        $exemplo = null;
        $andares = [];
        $ocupado = [];
        $existentes = [null, null, []];
        if ($N && $bloco !== '') {
            $existentes = $this->existentes($id, $bloco, $N);
        }
        for ($n = 1; $n <= $N; $n++) {
            $linha = [];
            $seq = 0;
            foreach ($porAndar[$n] as $k => $d) {
                do {
                    $seq++;
                    $numero = ($prefixo ? $bloco . '-' : '') . $n . str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
                } while (isset($usados[$numero]));
                if ($seq !== $k + 1) {
                    $ajustados++;
                    $exemplo = $exemplo ?: $numero;
                }
                $usados[$numero] = true;
                $u = ['numero' => $numero, 'andar' => $n, 'sup' => $d['sup'], 't' => $d['t']];
                $unidades[] = $u;
                $linha[] = ['numero' => $numero, 'codigo' => $d['t']->codigo, 'sup' => $d['sup']];
                $ocupado[$n] = true;
                if ($d['sup']) {
                    $ocupado[$d['sup']] = true;
                }
            }
            $classe = $classeDe[$n] ?? null;
            $ex = $existentes[2][$n] ?? null;
            if ($ex && isset($ex->classe) && $ex->classe && $classe && $ex->classe !== $classe) {
                $avisos[] = 'Pavimento ' . $n . ' já existe como ' . ($cl[$ex->classe]['rotulo'] ?? $ex->classe) . ' e será mantido assim (a nova classificação é ' . $cl[$classe]['rotulo'] . ').';
            }
            $andares[] = ['n' => $n, 'classe' => $classe, 'rotulo' => $classe ? $cl[$classe]['rotulo'] : 'Sem classificação', 'existente' => (bool) $ex, 'unidades' => $linha];
        }
        if ($ajustados) {
            $avisos[] = $ajustados . ' número(s) de unidade foram ajustados porque já existiam (ex.: ' . $exemplo . ').';
        }

        /* ---- conferência: quantidades por tipologia, áreas e vagas */
        $dist = [];
        $area = 0.0;
        $vagas = 0;
        foreach ($unidades as $u) {
            $dist[$u['t']->id] = ($dist[$u['t']->id] ?? 0) + 1;
            $area += (float) $u['t']->area_privativa;
            $vagas += (int) $u['t']->vagas;
        }
        $resumoTip = [];
        $previstas = 0;
        foreach ($tip as $t) {
            $faltam = (int) $t->quantidade - (int) ($exist[$t->id] ?? 0);
            $d = $dist[$t->id] ?? 0;
            $ok = $d === max(0, $faltam);
            $previstas += max(0, $faltam);
            if (!$ok && !isset($comErro[$t->id])) {
                if ($faltam <= 0) {
                    $add($t->codigo . ': já tem ' . (int) ($exist[$t->id] ?? 0) . ' unidade(s) cadastrada(s) de ' . (int) $t->quantidade . ' previstas, não há o que distribuir. Remova a distribuição desta tipologia.', 3);
                } else {
                    $add($t->codigo . ': ' . $d . ' distribuída(s) de ' . $faltam . ' previstas.', 3);
                }
            }
            $resumoTip[] = ['id' => (int) $t->id, 'codigo' => $t->codigo, 'descricao' => $t->descricao, 'previstas' => max(0, $faltam), 'cadastradas' => (int) ($exist[$t->id] ?? 0),
                'distribuidas' => $d, 'ok' => $ok && !isset($comErro[$t->id])];
        }
        if ($tip->count() && !$unidades && !$erros) {
            $add('Não há unidade a gerar: todas as unidades previstas das tipologias já estão cadastradas.', 3);
        }
        if (count($unidades) > $lim['max_unidades']) {
            $add('A geração passa de ' . $lim['max_unidades'] . ' unidades; reduza a distribuição.', 3);
        }

        $vagasExist = (int) $db->table('emp_unidades')->where('emp_id', $id)->sum('vagas');
        $areaExist = (float) $db->table('emp_unidades')->where('emp_id', $id)->sum('area_privativa');
        if ($vagasTotal !== null) {
            if ($vagas + $vagasExist > $vagasTotal) {
                $add('As unidades usam ' . ($vagas + $vagasExist) . ' vaga(s), mas a garagem informada tem ' . $vagasTotal . '. Ajuste as vagas da garagem ou das tipologias.', 1);
            } elseif ($vagas + $vagasExist < $vagasTotal) {
                $avisos[] = 'Sobram ' . ($vagasTotal - $vagas - $vagasExist) . ' vaga(s) da garagem sem unidade (avulsas ou extras).';
            }
        }
        $informada = (float) $db->table('emp_areas')->where('emp_id', $id)->where('vinculo', 'UNIDADES')->sum('area_privativa');
        if ($informada > 0 && abs(($area + $areaExist) - $informada) > max(1.0, $informada * 0.005)) {
            $avisos[] = 'A área privativa das unidades (' . number_format($area + $areaExist, 2, ',', '.') . ' m²) difere da informada pela arquitetura (' . number_format($informada, 2, ',', '.') . ' m²).';
        }
        $vazios = [];
        foreach ($classeDe as $n => $c) {
            if (in_array($c, ['RESIDENCIAL', 'COMERCIAL', 'COBERTURA'], true) && empty($ocupado[$n])) {
                $vazios[] = $n;
            }
        }
        if ($vazios && $unidades) {
            $avisos[] = 'Pavimento(s) residencial(is), comercial(is) ou de cobertura sem nenhuma unidade: ' . $this->intervalos($vazios) . '.';
        }

        return [
            'cfg' => ['obra' => $obra, 'bloco' => $bloco, 'pavimentos' => $N, 'vagas_total' => $vagasTotal, 'prefixo_bloco' => $prefixo ? 1 : 0, 'faixas' => $faixas, 'regras' => $regras],
            'erros' => $erros, 'avisos' => $avisos, 'andares' => $andares, 'unidades' => $unidades, 'classeDe' => $classeDe, 'existentes' => $existentes, 'dist' => $dist,
            'tipologias' => $resumoTip,
            'kpis' => ['unidades' => count($unidades), 'previstas' => $previstas, 'pavimentos' => $N, 'area_privativa' => round($area, 2), 'vagas' => $vagas, 'vagas_total' => $vagasTotal],
        ];
    }

    /* ------------------------------------------------------------ geração em lote */

    public function gerar(int $id, array $in): array
    {
        $this->exigir('estruturar');
        if (!$this->fisicaInstalada()) {
            throw new TerrenoException('O gerador por intervalos ainda não está instalado nesta base. Aplique a migration 2026_12_31_110000_create_estrutura_fisica_lotes.');
        }
        return $this->tx(function () use ($id, $in) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $p = $this->planejar($id, $in);
            if ($p['erros']) {
                throw new TerrenoException(array_merge(['Corrija antes de gerar:'], array_map(function ($x) { return $x['m']; }, $p['erros'])));
            }
            $cfg = $p['cfg'];
            $cl = self::classes();
            $agora = now();
            $lote = (int) $db->table('emp_estrutura_lotes')->insertGetId([
                'emp_id' => $id, 'bloco' => $cfg['bloco'], 'situacao' => 'GERADO', 'configuracao' => json_encode($cfg, JSON_UNESCAPED_UNICODE),
                'usuario_id' => \Illuminate\Support\Facades\Auth::id(), 'usuario' => $this->usuario(), 'ip' => request()->ip(), 'created_at' => $agora, 'updated_at' => $agora,
            ]);
            $novos = 0;
            $reaprov = 0;
            $no = function (array $linha) use ($db, $agora, $lote, &$novos) {
                $novos++;
                return (int) $db->table('emp_estrutura')->insertGetId($linha + ['lote_id' => $lote, 'created_at' => $agora, 'updated_at' => $agora]);
            };
            [$obra, $blocoNo, $pavExist] = $p['existentes'];
            $obraId = $obra ? (int) $obra->id : $no(['emp_id' => $id, 'pai_id' => null, 'tipo' => 'OBRA', 'nome' => $cfg['obra'], 'ordem' => 0]);
            $blocoId = $blocoNo ? (int) $blocoNo->id : $no(['emp_id' => $id, 'pai_id' => $obraId, 'tipo' => 'BLOCO', 'nome' => 'Bloco ' . $cfg['bloco'], 'ordem' => 1]);
            $comUnidade = [];
            foreach ($p['unidades'] as $u) {
                $comUnidade[$u['andar']] = true;
            }
            $temComp = $db->getSchemaBuilder()->hasColumn('emp_estrutura', 'area_computavel');
            $areas = [];
            foreach ($cfg['faixas'] as $fx) {
                for ($n = $fx['de']; $n <= $fx['ate']; $n++) {
                    $a = ['area_construida' => $fx['area_construida'] ?? 0];
                    if ($temComp) { $a['area_computavel'] = $fx['area_computavel'] ?? null; }
                    $areas[$n] = $a;
                }
            }
            $pavId = [];
            for ($n = 1; $n <= $cfg['pavimentos']; $n++) {
                if (isset($pavExist[$n])) {
                    $pavId[$n] = (int) $pavExist[$n]->id;
                    $reaprov++;
                    continue;
                }
                $c = $p['classeDe'][$n];
                $tipo = $cl[$c]['tipo'];
                if ($c === 'LAZER' && !empty($comUnidade[$n])) {
                    $tipo = 'PAVIMENTO';
                }
                $pavId[$n] = $no(['emp_id' => $id, 'pai_id' => $blocoId, 'tipo' => $tipo, 'nome' => mb_substr('Pavimento ' . str_pad((string) $n, 2, '0', STR_PAD_LEFT) . ' · ' . $cl[$c]['rotulo'], 0, 80),
                    'ordem' => $n, 'classe' => $c, 'nivel' => $n] + ($areas[$n] ?? []));
            }
            $linhas = [];
            foreach ($p['unidades'] as $u) {
                $t = $u['t'];
                $linhas[] = [
                    'emp_id' => $id, 'estrutura_id' => $pavId[$u['andar']], 'estrutura_sup_id' => $u['sup'] ? $pavId[$u['sup']] : null, 'tipologia_id' => $t->id, 'numero' => $u['numero'],
                    'area_privativa' => $t->area_privativa, 'area_comum' => 0, 'area_total' => $t->area_privativa, 'quartos' => $t->quartos, 'suites' => $t->suites, 'vagas' => $t->vagas,
                    'situacao' => 'Planejada', 'lote_id' => $lote, 'created_at' => $agora, 'updated_at' => $agora,
                ];
            }
            foreach (array_chunk($linhas, 200) as $parte) {
                $db->table('emp_unidades')->insert($parte);
            }
            $porTip = [];
            foreach ($p['tipologias'] as $t) {
                if ($t['distribuidas']) {
                    $porTip[$t['codigo']] = $t['distribuidas'];
                }
            }
            $resumo = ['bloco' => $cfg['bloco'], 'pavimentos' => $cfg['pavimentos'], 'pavimentos_novos' => $novos - ($obra ? 0 : 1) - ($blocoNo ? 0 : 1), 'pavimentos_reaproveitados' => $reaprov,
                'unidades' => count($linhas), 'area_privativa' => $p['kpis']['area_privativa'], 'vagas' => $p['kpis']['vagas'], 'por_tipologia' => $porTip];
            $db->table('emp_estrutura_lotes')->where('id', $lote)->update(['resumo' => json_encode($resumo, JSON_UNESCAPED_UNICODE)]);
            $this->registrar($id, 'ESTRUTURA FÍSICA GERADA (LOTE #' . $lote . ')', null, ['lote' => $lote] + $resumo);
            return ['lote' => $lote, 'criadas' => count($linhas), 'pavimentos_novos' => $resumo['pavimentos_novos'], 'pavimentos_reaproveitados' => $reaprov];
        });
    }

    /* ------------------------------------------------------------ desfazer o lote (auditado) */

    public function desfazer(int $id, int $lote, string $justificativa): array
    {
        $this->exigir('excluir');
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 10) {
            throw new TerrenoException('Informe a justificativa (mínimo de 10 caracteres).');
        }
        if (!$this->fisicaInstalada()) {
            throw new TerrenoException('O gerador por intervalos ainda não está instalado nesta base.');
        }
        return $this->tx(function () use ($id, $lote, $justificativa) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $l = $db->table('emp_estrutura_lotes')->where('id', $lote)->where('emp_id', $id)->lockForUpdate()->first();
            if (!$l) {
                throw new TerrenoException('Lote não encontrado.', 404);
            }
            if ($l->situacao !== 'GERADO') {
                throw new TerrenoException('Este lote já foi desfeito.');
            }
            $un = $db->table('emp_unidades')->where('emp_id', $id)->where('lote_id', $lote)->get(['id', 'numero', 'situacao']);
            $idsUn = $un->pluck('id')->map(function ($x) { return (int) $x; })->all();
            $reservadas = $un->where('situacao', 'Reservada')->pluck('numero')->all();
            if ($reservadas) {
                throw new TerrenoException('Não é possível desfazer: há unidade(s) com reserva comercial ativa (' . implode(', ', array_slice($reservadas, 0, 10)) . (count($reservadas) > 10 ? '...' : '') . '). Libere a reserva antes.');
            }
            // itens do lote que ficam: os que ainda têm filho ou unidade que não é do lote (algo cadastrado depois, à mão)
            $nos = $db->table('emp_estrutura')->where('emp_id', $id)->where('lote_id', $lote)->get(['id', 'pai_id', 'tipo', 'nome']);
            $todos = $db->table('emp_estrutura')->where('emp_id', $id)->get(['id', 'pai_id']);
            $outras = $db->table('emp_unidades')->where('emp_id', $id)->where(function ($q) use ($lote) { $q->whereNull('lote_id')->orWhere('lote_id', '<>', $lote); })->get(['estrutura_id', 'estrutura_sup_id']);
            $ocupados = [];
            foreach ($outras as $o) {
                $ocupados[(int) $o->estrutura_id] = true;
                if ($o->estrutura_sup_id) {
                    $ocupados[(int) $o->estrutura_sup_id] = true;
                }
            }
            $remover = [];
            $candidatos = $nos->pluck('id')->map(function ($x) { return (int) $x; })->all();
            $mudou = true;
            while ($mudou) {
                $mudou = false;
                foreach ($candidatos as $nid) {
                    if (isset($remover[$nid]) || isset($ocupados[$nid])) {
                        continue;
                    }
                    $temFilho = false;
                    foreach ($todos as $t) {
                        if ((int) $t->pai_id === $nid && !isset($remover[(int) $t->id])) {
                            $temFilho = true;
                            break;
                        }
                    }
                    if (!$temFilho) {
                        $remover[$nid] = true;
                        $mudou = true;
                    }
                }
            }
            $idsNo = array_keys($remover);
            $bloq = array_merge($this->vinculosEmLote('unidades', $idsUn), $this->vinculosEmLote('estrutura', $idsNo, ['emp_estrutura', 'emp_unidades']));
            if ($bloq) {
                throw new TerrenoException(array_merge(['Não é possível desfazer: o lote tem vínculos com outros módulos:'], $bloq, ['Desfaça ou conclua esses vínculos antes.']));
            }
            $this->liberarEspelhoComercial($idsUn);
            foreach (array_chunk($idsUn, 200) as $parte) {
                $db->table('emp_unidades')->whereIn('id', $parte)->delete();
            }
            foreach (array_chunk($idsNo, 200) as $parte) {
                $db->table('emp_estrutura')->whereIn('id', $parte)->delete();
            }
            $mantidos = count($candidatos) - count($idsNo);
            $db->table('emp_estrutura_lotes')->where('id', $lote)->update([
                'situacao' => 'DESFEITO', 'desfeito_em' => now(), 'desfeito_por' => $this->usuario(), 'desfeito_justificativa' => $justificativa, 'updated_at' => now(),
            ]);
            $this->registrar($id, 'ESTRUTURA FÍSICA DESFEITA (LOTE #' . $lote . ')',
                ['lote' => $lote, 'unidades' => array_slice($un->pluck('numero')->all(), 0, 300)],
                ['unidades_removidas' => count($idsUn), 'itens_removidos' => count($idsNo), 'itens_mantidos' => $mantidos], $justificativa);
            return ['unidades' => count($idsUn), 'itens' => count($idsNo), 'mantidos' => $mantidos];
        });
    }
}
