<?php

namespace App\Http\Controllers\fiscal;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Quadro "Dados para a nota fiscal" das telas de empreendimento e de unidade. */
class DadosNotaController extends Controller
{
    private function db()
    {
        return DB::connection(session('base') ?: config('database.default'));
    }

    public function empreendimento($n, Request $request)
    {
        $v = Validator::make($request->all(), [
            'end_numero' => 'nullable|string|max:20',
            'cod_municipio_ibge' => 'nullable|digits:7',
            'cartorio_ri' => 'nullable|string|max:150',
            'matricula_mae' => 'nullable|string|max:40',
            'inscricao_imobiliaria' => 'nullable|string|max:60',
            'cib' => 'nullable|string|max:20',
            'cno' => 'nullable|string|max:20',
            'habite_se_data' => 'nullable|date',
            'indicador_incorporacao' => 'nullable|in:0,1,2',
        ] + ($this->db()->getSchemaBuilder()->hasColumn('ca', 'nfeabi_regime')
            ? ['nfeabi_regime' => 'nullable|in:'.implode(',', array_keys(\App\Services\Nfeabi\NfeAbiService::regimes(true)))] : []), [
            'nfeabi_regime.in' => 'Regime do IBS/CBS inválido.',
            'cod_municipio_ibge.digits' => 'O código IBGE do município tem 7 números.',
            'habite_se_data.date' => 'Data do habite-se inválida.',
            'max' => 'O campo :attribute passou do tamanho permitido.',
        ]);
        if ($v->fails()) return response()->json(['message' => $v->errors()->first()], 422);

        if (!$this->db()->table('ca')->where('N', $n)->exists()) return response()->json(['message' => 'Empreendimento não encontrado.'], 404);

        $dados = [];
        foreach (array_keys($v->getRules()) as $campo) {
            $valor = trim((string) $request->input($campo));
            $dados[$campo] = $valor === '' ? null : $valor;
        }
        $this->db()->table('ca')->where('N', $n)->update($dados);

        return response()->json(['message' => 'Dados da nota salvos.']);
    }

    public function unidade($id, Request $request)
    {
        $v = Validator::make($request->all(), [
            'tipo_imovel' => 'nullable|in:APARTAMENTO,SALA,BOX,CASA,LOTE,OUTRO',
            'uso_imovel' => 'nullable|in:RESIDENCIAL,COMERCIAL',
            'registro' => 'nullable|array',
            'registro.*.descricao' => 'nullable|string|max:80',
            'registro.*.matricula' => 'nullable|string|max:40',
            'registro.*.inscricao_imobiliaria' => 'nullable|string|max:60',
            'registro.*.cib' => 'nullable|string|max:20',
            'comprador' => 'nullable|array',
        ], ['max' => 'Um dos campos passou do tamanho permitido.']);
        if ($v->fails()) return response()->json(['message' => $v->errors()->first()], 422);

        if (!$this->db()->table('reservas')->where('Id', $id)->exists()) return response()->json(['message' => 'Unidade não encontrada.'], 404);

        $agora = now();
        $registros = [];
        foreach ((array) $request->input('registro', []) as $r) {
            $linha = [];
            foreach (['descricao', 'matricula', 'inscricao_imobiliaria', 'cib'] as $campo) {
                $linha[$campo] = trim((string) ($r[$campo] ?? '')) ?: null;
            }
            $linha['area'] = self::numero($r['area'] ?? null);
            $linha['valor'] = self::numero($r['valor'] ?? null);
            if (!array_filter($linha)) continue;
            $registros[] = $linha + ['id' => (int) ($r['id'] ?? 0), 'id_reserva' => (int) $id];
        }

        $compradores = [];
        foreach ((array) $request->input('comprador', []) as $c) {
            $cli = (int) ($c['cod_cli'] ?? 0);
            $pct = self::numero($c['percentual'] ?? null);
            if (!$cli && !$pct) continue;
            if (!$cli) return response()->json(['message' => 'Escolha o cliente de todos os compradores.'], 422);
            if (!$pct || $pct <= 0) return response()->json(['message' => 'Informe o percentual de cada comprador.'], 422);
            if (isset($compradores[$cli])) return response()->json(['message' => 'O mesmo cliente está repetido nos compradores.'], 422);
            $compradores[$cli] = ['id_reserva' => (int) $id, 'cod_cli' => $cli, 'percentual' => $pct, 'created_at' => $agora, 'updated_at' => $agora];
        }
        if ($compradores && abs(array_sum(array_column($compradores, 'percentual')) - 100) > 0.001) {
            return response()->json(['message' => 'A soma dos percentuais dos compradores precisa ser 100%.'], 422);
        }

        $db = $this->db();
        $db->transaction(function () use ($db, $id, $request, $registros, $compradores) {
            $db->table('reservas')->where('Id', $id)->update([
                'tipo_imovel' => $request->input('tipo_imovel') ?: null,
                'uso_imovel' => $request->input('uso_imovel') ?: null,
            ]);
            // o id de cada imóvel é mantido: a nota fiscal aponta para ele
            $mantidos = [];
            foreach ($registros as $linha) {
                $idLinha = $linha['id'];
                unset($linha['id']);
                if ($idLinha && $db->table('reservas_registro')->where('id', $idLinha)->where('id_reserva', $id)->exists()) {
                    $db->table('reservas_registro')->where('id', $idLinha)->update($linha + ['updated_at' => now()]);
                    $mantidos[] = $idLinha;
                } else {
                    $mantidos[] = $db->table('reservas_registro')->insertGetId($linha + ['created_at' => now(), 'updated_at' => now()]);
                }
            }
            $db->table('reservas_registro')->where('id_reserva', $id)->whereNotIn('id', $mantidos)->delete();
            $db->table('reservas_comprador')->where('id_reserva', $id)->delete();
            if ($compradores) $db->table('reservas_comprador')->insert(array_values($compradores));
        });

        return response()->json(['message' => 'Dados da nota salvos.']);
    }

    /** "1.234,56" ou "1234.56" => float; vazio => null. */
    private static function numero($texto)
    {
        $texto = trim((string) $texto);
        if ($texto === '') return null;
        if (strpos($texto, ',') !== false) $texto = str_replace(['.', ','], ['', '.'], $texto);
        return is_numeric($texto) ? (float) $texto : null;
    }
}
