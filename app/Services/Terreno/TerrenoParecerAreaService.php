<?php

namespace App\Services\Terreno;

use Illuminate\Support\Str;

/**
 * Areas de parecer por empresa (Engenharia, Arquitetura, Prefeitura...): cadastro editavel.
 * A tabela e semeada a partir de config('terreno.pareceres_areas') na primeira leitura da base.
 */
class TerrenoParecerAreaService extends TerrenoBase
{
    /** Permissao da area: a propria "parecer_x" quando existe; areas criadas pela empresa usam "analisar". */
    public static function permissao(string $chave): string
    {
        $a = 'parecer_' . strtolower($chave);
        return array_key_exists($a, config('terreno.acoes')) ? $a : 'analisar';
    }

    private function semear(): void
    {
        $db = $this->db();
        if ($db->table('terreno_parecer_areas')->exists()) {
            return;
        }
        $ordem = 10;
        foreach (config('terreno.pareceres_areas') as $chave => $nome) {
            $db->table('terreno_parecer_areas')->insert(['chave' => $chave, 'nome' => $nome, 'obrigatoria' => 1, 'ativa' => 1, 'ordem' => $ordem, 'created_at' => now(), 'updated_at' => now()]);
            $ordem += 10;
        }
    }

    /** Todas as areas (inclusive desativadas), por ordem. */
    public function todas(): array
    {
        $this->semear();
        return $this->db()->table('terreno_parecer_areas')->orderBy('ordem')->orderBy('id')->get()->all();
    }

    /** Areas ativas indexadas pela chave. */
    public function ativas(): array
    {
        $r = [];
        foreach ($this->todas() as $a) {
            if ($a->ativa) {
                $r[$a->chave] = $a;
            }
        }
        return $r;
    }

    public function salvar(?int $id, array $in): array
    {
        $this->exigir('analisar');
        $nome = trim((string) ($in['nome'] ?? ''));
        if (mb_strlen($nome) < 3 || mb_strlen($nome) > 60) {
            throw new TerrenoException('Informe o nome da área (3 a 60 caracteres).');
        }
        return $this->tx(function () use ($id, $nome, $in) {
            $db = $this->db();
            $this->semear();
            $obrig = !empty($in['obrigatoria']) ? 1 : 0;
            if ($db->table('terreno_parecer_areas')->whereRaw('LOWER(nome) = ?', [mb_strtolower($nome)])->when($id, function ($q) use ($id) { $q->where('id', '<>', $id); })->exists()) {
                throw new TerrenoException('Já existe uma área com este nome.');
            }
            if (!$id) {
                $base = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper(Str::ascii($nome))), 0, 13) ?: 'AREA';
                $chave = $base;
                for ($n = 2; $db->table('terreno_parecer_areas')->where('chave', $chave)->exists(); $n++) {
                    $chave = $base . $n;
                }
                $novo = $db->table('terreno_parecer_areas')->insertGetId(['chave' => $chave, 'nome' => $nome, 'obrigatoria' => $obrig, 'ativa' => 1,
                    'ordem' => (int) $db->table('terreno_parecer_areas')->max('ordem') + 10, 'created_at' => now(), 'updated_at' => now()]);
                return ['id' => $novo, 'chave' => $chave];
            }
            $a = $db->table('terreno_parecer_areas')->where('id', $id)->lockForUpdate()->first();
            if (!$a) {
                throw new TerrenoException('Área não encontrada.', 404);
            }
            $ativa = array_key_exists('ativa', $in) ? (!empty($in['ativa']) ? 1 : 0) : (int) $a->ativa;
            $db->table('terreno_parecer_areas')->where('id', $id)->update(['nome' => $nome, 'obrigatoria' => $obrig, 'ativa' => $ativa, 'updated_at' => now()]);
            return ['id' => $id, 'chave' => $a->chave];
        });
    }
}
