<?php

namespace App\Services\BotCompras;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Cadastros que o bot usa. Cada empresa e um banco (base); a pessoa so ve as
 * obras das bases liberadas para ela em usuario_base. Obra = centro de custo
 * do tipo D, como na tela de solicitacao.
 */
class Catalogo
{
    /** @return array<string, string> base => nome da empresa */
    public function bases(int $usuarioId): array
    {
        return DB::connection(config('database.default'))->table('usuario_base')
            ->join('bases', 'bases.id', '=', 'usuario_base.base_id')
            ->where('usuario_base.usuario_id', $usuarioId)
            ->orderBy('bases.id')
            ->pluck('bases.nome', 'bases.base')
            ->filter(function ($nome, $base) { return array_key_exists($base, config('database.connections')); })
            ->all();
    }

    /** @return array<int, array{base: string, empresa: string, cod: int, nome: string}> */
    public function obras(int $usuarioId): array
    {
        $obras = [];
        foreach ($this->bases($usuarioId) as $base => $empresa) {
            $centros = DB::connection($base)->table('ca')->where('tipo_ca', 'D')->orderBy('Ca')->get(['Cod', 'Ca']);
            foreach ($centros as $centro) {
                $obras[] = ['base' => $base, 'empresa' => $empresa, 'cod' => (int) $centro->Cod, 'nome' => trim((string) $centro->Ca)];
            }
        }
        // A IA e os botoes identificam a obra pelo nome: nome repetido em duas
        // empresas ganha o nome da empresa junto.
        $contagem = array_count_values(array_map(function ($obra) { return mb_strtoupper($obra['nome']); }, $obras));
        foreach ($obras as &$obra) {
            if ($contagem[mb_strtoupper($obra['nome'])] > 1) $obra['nome'] .= ' (' . $obra['empresa'] . ')';
        }
        return $obras;
    }

    /** @return array<string, string> codigo => descricao, como em und_medida (igual nas tres bases) */
    public function unidades(): array
    {
        return Cache::remember('bot_compras.unidades', 3600, function () {
            $base = DB::connection(config('database.default'))->table('bases')->orderBy('id')->value('base');
            $unidades = [];
            foreach (DB::connection($base)->table('und_medida')->orderBy('und')->get(['und', 'descricao']) as $linha) {
                $codigo = mb_strtoupper(trim((string) $linha->und));
                if ($codigo !== '' && !isset($unidades[$codigo])) $unidades[$codigo] = trim((string) $linha->descricao);
            }
            return $unidades;
        });
    }
}
