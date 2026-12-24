<?php

namespace App\Services\Orcamento;

use App\Services\Terreno\TerrenoException;

/**
 * Integracao EAP x SINAPI. O SINAPI nao cria a EAP nem fornece quantitativo: aqui ele apenas SUGERE familias e composicoes
 * compativeis (por caminho da EAP, palavras da descricao e unidade) a partir do mapa Familia SINAPI -> caminho da EAP.
 * A escolha da composicao continua sendo do usuario (confirmacao tecnica) e e gravada por OrcService::salvarItem.
 */
class OrcSinapiMapaService extends OrcBase
{
    /** Palavras que identificam a familia na descricao das composicoes SINAPI (mapa inicial, editavel pela tela). */
    private const PADRAO = [
        'Serviços preliminares' => 'canteiro tapume locacao mobilizacao sondagem', 'Fundações' => 'estaca escavacao reaterro fundacao bloco sapata',
        'Estruturas de concreto' => 'concreto armadura forma laje viga pilar escoramento', 'Alvenaria' => 'alvenaria vergas tijolo bloco ceramico verga', 'Impermeabilização' => 'impermeabilizacao manta argamassa polimerica',
        'Instalações hidráulicas' => 'tubo agua esgoto pvc registro louca reservatorio caixa', 'Instalações elétricas' => 'eletroduto cabo fio quadro tomada interruptor luminaria', 'Prevenção contra incêndio' => 'incendio hidrante extintor sprinkler',
        'Ar condicionado' => 'ar condicionado split exaustao', 'Revestimentos' => 'reboco emboco chapisco ceramica contrapiso piso pintura forro gesso rodape', 'Esquadrias' => 'janela porta aluminio esquadria guarda corpo',
        'Áreas comuns' => 'elevador hall piscina', 'Garagem' => 'garagem piso industrial portao', 'Urbanização' => 'paisagismo calcada pavimentacao grama', 'Administração' => 'administracao seguranca', 'Entrega' => 'limpeza final',
    ];

    private function semear(): void
    {
        $db = $this->db();
        if ($db->table('orc_sinapi_familias')->exists()) { return; }
        $modelo = config('orcamento_modelos.EDIFICIO_VERTICAL.etapas', []);
        foreach ($modelo as $i => $e) {
            $fam = $e[1] ?? $e[0];
            if ($db->table('orc_sinapi_familias')->where('familia', $fam)->exists()) { continue; }
            $db->table('orc_sinapi_familias')->insert(['familia' => $fam, 'caminho_eap' => $e[0], 'palavras' => self::PADRAO[$fam] ?? '', 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function familias(): array
    {
        $this->semear();
        return $this->db()->table('orc_sinapi_familias')->orderBy('familia')->get()->all();
    }

    public function salvarFamilia(array $in): int
    {
        $this->exigir('precificar');
        return $this->tx(function () use ($in) {
            $db = $this->db();
            $fam = $this->txt($in['familia'] ?? '', 60); $cam = $this->txt($in['caminho_eap'] ?? '', 200); $pal = $this->txt($in['palavras'] ?? '', 300);
            if (!$fam || !$cam) { throw new TerrenoException('Informe a família SINAPI e o caminho sugerido na EAP.'); }
            $id = (int) ($in['id'] ?? 0);
            $ant = $id ? $db->table('orc_sinapi_familias')->where('id', $id)->first() : null;
            if ($id && !$ant) { throw new TerrenoException('Família não encontrada.', 404); }
            if ($db->table('orc_sinapi_familias')->where('familia', $fam)->when($id, function ($q) use ($id) { $q->where('id', '!=', $id); })->exists()) { throw new TerrenoException('Já existe a família ' . $fam . '.'); }
            $d = ['familia' => $fam, 'caminho_eap' => $cam, 'palavras' => $pal, 'ativo' => empty($in['inativo']) ? 1 : 0, 'updated_at' => now()];
            if ($id) { $db->table('orc_sinapi_familias')->where('id', $id)->update($d); } else { $id = (int) $db->table('orc_sinapi_familias')->insertGetId($d + ['created_at' => now()]); }
            $this->registrar(0, $ant ? 'FAMÍLIA SINAPI ALTERADA' : 'FAMÍLIA SINAPI INCLUÍDA', $ant, $d);
            return $id;
        });
    }

    public function excluirFamilia(int $id): void
    {
        $this->exigir('excluir');
        $f = $this->db()->table('orc_sinapi_familias')->where('id', $id)->first();
        if (!$f) { throw new TerrenoException('Família não encontrada.', 404); }
        $this->db()->table('orc_sinapi_familias')->where('id', $id)->delete();
        $this->registrar(0, 'FAMÍLIA SINAPI EXCLUÍDA', $f);
    }

    /**
     * Competencia com composicoes importadas: a do orcamento, se existir; senao a mais recente importada
     * (preferindo a ultima ate a competencia do orcamento) para a mesma UF/regime/revisao.
     */
    private function competenciaEfetiva($o, int $rev): ?string
    {
        $q = function () use ($o, $rev) {
            return $this->db()->table('orc_sinapi_itens')->where(['uf' => $o->uf, 'regime' => $o->regime, 'revisao' => $rev, 'tipo' => 'COMPOSICAO']);
        };
        if ($o->competencia && $q()->where('competencia', $o->competencia)->exists()) { return $o->competencia; }
        $c = $o->competencia ? $q()->where('competencia', '<', $o->competencia)->max('competencia') : null;
        return $c ?: ($q()->max('competencia') ?: null);
    }

    /** Unidade da composicao SINAPI na competencia/UF/regime/revisao do orcamento (null se nao existir). */
    public function unidadeSinapi($o, string $codigo): ?string
    {
        $rev = (int) ($o->sinapi_revisao ?? 0);
        $u = $this->db()->table('orc_sinapi_itens')->where(['competencia' => $this->competenciaEfetiva($o, $rev), 'uf' => $o->uf, 'regime' => $o->regime, 'revisao' => $rev, 'tipo' => 'COMPOSICAO', 'codigo' => $codigo])->first(['unidade']);
        return $u ? (string) $u->unidade : null;
    }

    /**
     * Sugere familia e composicoes SINAPI compativeis para o servico: familia pelo caminho da EAP; composicoes pela familia
     * (palavras), pelo nome do servico e pela unidade. Somente leitura: a escolha exige confirmacao do usuario.
     */
    public function sugerir(int $empId, int $oid, int $eapId): array
    {
        $this->exigir('visualizar');
        $this->empAcesso($empId);
        $o = $this->orc($empId, $oid);
        $db = $this->db();
        $no = $db->table('orc_eap')->where('id', $eapId)->where('orc_id', $oid)->first();
        if (!$no || $no->tipo !== 'SERVICO') { throw new TerrenoException('Selecione um serviço da EAP.'); }
        if (!$o->competencia) { throw new TerrenoException('Defina a competência SINAPI nos parâmetros do orçamento.'); }
        $rev = (int) ($o->sinapi_revisao ?? 0);
        $comp = $this->competenciaEfetiva($o, $rev);
        if (!$comp) {
            throw new TerrenoException('Não há composições SINAPI importadas para ' . $o->uf . '/' . $o->regime . '.');
        }
        // caminho: nomes dos ancestrais
        $nomes = []; $x = $no; $g = 0;
        while ($x && $g++ < 10) { $nomes[] = OrcEapService::norm($x->nome); $x = $x->pai_id ? $db->table('orc_eap')->where('id', $x->pai_id)->first() : null; }
        $fam = null;
        foreach ($this->familias() as $f) { if ($f->ativo && in_array(OrcEapService::norm($f->caminho_eap), $nomes, true)) { $fam = $f; break; } }
        $stop = ['de', 'do', 'da', 'dos', 'das', 'para', 'com', 'em', 'e', 'a', 'o', 'tipo', 'uso', 'obra', 'obras', 'servico', 'servicos', 'geral', 'diversos', 'instalacao', 'execucao'];
        $tokens = array_values(array_filter(preg_split('/[^a-z0-9]+/', OrcEapService::norm($no->nome)), function ($t) use ($stop) { return strlen($t) >= 4 && !in_array($t, $stop, true); }));
        $tokens = array_values(array_unique(array_map(function ($t) { return strlen($t) > 4 && substr($t, -1) === 's' ? substr($t, 0, -1) : $t; }, $tokens)));
        if (!$tokens) { return ['familia' => $fam ? $fam->familia : null, 'caminho' => $fam ? $fam->caminho_eap : null, 'sugestoes' => [], 'aviso' => 'O nome do serviço é curto demais para sugerir composições. Busque pelo código ou descrição.']; }
        $qb = $db->table('orc_sinapi_itens')->where(['competencia' => $comp, 'uf' => $o->uf, 'regime' => $o->regime, 'revisao' => $rev, 'tipo' => 'COMPOSICAO']);
        $qb->where(function ($w) use ($tokens) { foreach ($tokens as $t) { $w->orWhere('descricao', 'like', '%' . $t . '%'); } });
        $pal = $fam && $fam->palavras ? preg_split('/\s+/', trim($fam->palavras)) : [];
        $nTok = count($tokens); $minimo = max(1, (int) ceil($nTok / 2));
        $uServ = $no->und ? OrcEapService::unidadeCanon($no->und) : '';
        $res = [];
        foreach ($qb->limit(3000)->get(['codigo', 'descricao', 'unidade', 'preco']) as $c) {
            // "(EXCLUSIVE MOBILIZAÇÃO E DESMOBILIZAÇÃO)" diz o que a composição NÃO inclui: não conta como correspondência
            $d = preg_replace('/exclusiv[aeo]s?[^).]*/', ' ', OrcEapService::norm($c->descricao));
            // palavra inteira (ou inicio de palavra: tapume = tapumes), nunca trecho no meio ("locacao" nao casa "colocacao")
            $casou = 0; foreach ($tokens as $t) { if (preg_match('/\b' . preg_quote($t, '/') . '/', $d)) { $casou++; } }
            // a 1a palavra do nome e o assunto do servico (tapume, locacao, escavacao): sem ela a composicao e outra coisa
            if ($casou < 1 || !preg_match('/\b' . preg_quote($tokens[0], '/') . '/', $d)) { continue; }
            $forte = $casou >= $minimo;
            $fm = 0; foreach ($pal as $p) { if ($p !== '' && strpos($d, $p) !== false) { $fm++; } }
            $inicio = (bool) preg_match('/^' . preg_quote($tokens[0], '/') . '/', trim($d));
            $ok = !$uServ || OrcEapService::unidadeCanon($c->unidade) === $uServ;
            $res[] = ['codigo' => $c->codigo, 'descricao' => $c->descricao, 'unidade' => $c->unidade, 'preco' => (float) $c->preco, 'unidade_ok' => $ok, 'aderencia' => (int) round($casou / $nTok * 100), 'forte' => $forte, 'inicio' => $inicio,
                'pontos' => $casou * 10 + ($inicio ? 30 : 0) + min($fm, 3) + ($ok ? 100 : 0) - (int) (strlen($c->descricao) / 100)];
        }
        usort($res, function ($a, $b) { return $b['pontos'] <=> $a['pontos'] ?: strcmp($a['codigo'], $b['codigo']); });
        $compat = array_values(array_filter($res, function ($r) { return $r['unidade_ok'] && $r['forte']; }));
        $aviso = 'Mostrando só composições com a mesma unidade do serviço' . ($no->und ? ' (' . $no->und . ')' : '') . ', ordenadas pela aderência ao nome. A escolha é sua: confira a descrição antes de confirmar.';
        if ($compat) { $sug = array_slice($compat, 0, 10); }
        else {
            usort($res, function ($a, $b) { return ($b['pontos'] - ($b['unidade_ok'] ? 100 : 0)) <=> ($a['pontos'] - ($a['unidade_ok'] ? 100 : 0)); });
            $sug = array_slice(array_values(array_filter($res, function ($r) { return $r['aderencia'] >= 100 || $r['inicio']; })), 0, 6);
            $aviso = 'O SINAPI não tem composição em ' . ($no->und ?: 'mesma unidade') . ' que combine com "' . $no->nome . '". ' . ($sug ? 'Abaixo, só como referência, o mais parecido pelo nome (outra unidade: não dá para usar direto). ' : '')
                . 'Serviços em verba/serviço (SV, VB) normalmente têm preço próprio: use o botão "Definir preço próprio" abaixo.';
        }
        return ['familia' => $fam ? $fam->familia : null, 'caminho' => $fam ? $fam->caminho_eap : null, 'sugestoes' => $sug, 'servico' => ['codigo' => $no->codigo, 'nome' => $no->nome, 'und' => $no->und], 'aviso' => $aviso];
    }
}
