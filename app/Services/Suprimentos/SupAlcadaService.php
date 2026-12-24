<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\DB;

/**
 * Alçadas de compra, configuráveis por empresa (a base ativa), empreendimento, usuário/perfil e tipo de operação. O limite é o maior
 * valor (ou percentual) de excesso que o aprovador pode aprovar. Administradores aprovam qualquer excesso.
 */
class SupAlcadaService extends SupBase
{
    public function listar(?int $empId = null): array
    {
        $q = $this->db()->table('sup_alcadas')->orderBy('tipo_operacao')->orderBy('usuario_id');
        if ($empId) { $q->where(function ($w) use ($empId) { $w->whereNull('emp_id')->orWhere('emp_id', $empId); }); }
        $nomes = $this->nomesUsuarios();
        return $q->get()->map(function ($a) use ($nomes) { $a->usuario_nome = $nomes[$a->usuario_id] ?? ('#' . $a->usuario_id); return $a; })->all();
    }

    /** Usuários da empresa ativa (id => nome). */
    public function nomesUsuarios(): array
    {
        $base = (string) session('base');
        return DB::connection(config('database.default'))->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
            ->where('bases.base', $base)->orderBy('users.name')->pluck('users.name', 'users.id')->all();
    }

    public function salvar(int $empId, array $in): int
    {
        $this->exigir('alcadas');
        return $this->tx(function () use ($empId, $in) {
            $this->empAcesso($empId);
            $db = $this->db();
            $tipo = (string) ($in['tipo_operacao'] ?? '');
            $erros = [];
            if (!isset(config('suprimentos.tipos_alcada')[$tipo])) { $erros[] = 'Informe o tipo de operação.'; }
            $uid = (int) ($in['usuario_id'] ?? 0);
            if (!$uid || !isset($this->nomesUsuarios()[$uid])) { $erros[] = 'Selecione um usuário desta empresa.'; }
            $lim = $this->num($in['limite'] ?? 0);
            if ($lim < 0) { $erros[] = 'O limite não pode ser negativo.'; }
            $escopo = !empty($in['emp_id']) ? (int) $in['emp_id'] : null;
            if ($escopo && $escopo !== $empId && !$db->table('emp_empreendimentos')->where('id', $escopo)->exists()) { $erros[] = 'Empreendimento inválido.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $dados = ['emp_id' => $escopo, 'usuario_id' => $uid, 'perfil' => $this->txt($in['perfil'] ?? '', 60), 'tipo_operacao' => $tipo, 'limite' => $lim, 'ativo' => empty($in['ativo']) && isset($in['ativo']) ? 0 : 1, 'updated_at' => now()];
            if (!empty($in['id'])) {
                $a = $db->table('sup_alcadas')->where('id', (int) $in['id'])->first();
                if (!$a) { throw new TerrenoException('Alçada não encontrada.', 404); }
                $db->table('sup_alcadas')->where('id', $a->id)->update($dados);
                $this->registrar($empId, 'ALÇADA ALTERADA', $a, $dados, null, null, null, 'ALCADA', (int) $a->id);
                return (int) $a->id;
            }
            if ($db->table('sup_alcadas')->where('usuario_id', $uid)->where('tipo_operacao', $tipo)->where('emp_id', $escopo)->exists()) { throw new TerrenoException('Este usuário já tem alçada deste tipo neste escopo. Edite a existente.'); }
            $id = (int) $db->table('sup_alcadas')->insertGetId($dados + ['usuario_cad_id' => auth()->id(), 'created_at' => now()]);
            $this->registrar($empId, 'ALÇADA INCLUÍDA', null, $dados, null, null, null, 'ALCADA', $id);
            return $id;
        });
    }

    public function excluir(int $empId, int $id): void
    {
        $this->exigir('alcadas');
        $this->tx(function () use ($empId, $id) {
            $this->empAcesso($empId);
            $a = $this->db()->table('sup_alcadas')->where('id', $id)->first();
            if (!$a) { throw new TerrenoException('Alçada não encontrada.', 404); }
            $this->registrar($empId, 'ALÇADA EXCLUÍDA', $a, null, null, null, null, 'ALCADA', $id);
            $this->db()->table('sup_alcadas')->where('id', $id)->delete();
        });
    }

    /** Usuários que podem aprovar o excesso informado (alçada ativa com limite suficiente). */
    public function aprovadores(int $empId, string $tipo, float $excesso): array
    {
        $nomes = $this->nomesUsuarios();
        $ids = $this->db()->table('sup_alcadas')->where('tipo_operacao', $tipo)->where('ativo', 1)->where('limite', '>=', $excesso - 0.00005)
            ->where(function ($w) use ($empId) { $w->whereNull('emp_id')->orWhere('emp_id', $empId); })->pluck('usuario_id')->unique()->all();
        $r = [];
        foreach ($ids as $i) { $r[] = ['id' => (int) $i, 'nome' => $nomes[$i] ?? ('#' . $i)]; }
        return $r;
    }

    public function podeAprovar(int $empId, string $tipo, float $excesso, int $usuarioId): bool
    {
        if (in_array($usuarioId, config('suprimentos.administradores', []), true)) { return true; }
        return $this->db()->table('sup_alcadas')->where('usuario_id', $usuarioId)->where('tipo_operacao', $tipo)->where('ativo', 1)->where('limite', '>=', $excesso - 0.00005)
            ->where(function ($w) use ($empId) { $w->whereNull('emp_id')->orWhere('emp_id', $empId); })->exists();
    }
}
