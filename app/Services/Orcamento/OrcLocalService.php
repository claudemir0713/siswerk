<?php

namespace App\Services\Orcamento;

use App\Services\Terreno\TerrenoException;

/**
 * Matriz EAP x Local: vincula um servico da EAP a obra, bloco, intervalo de pavimentos, tipologia, unidades fisicas, garagem,
 * areas comuns ou infraestrutura externa SEM duplicar o servico na EAP. "Onde" mora na estrutura fisica; "o que" mora na EAP.
 */
class OrcLocalService extends OrcBase
{
    public function listar(int $oid): array
    {
        return $this->db()->table('orc_eap_local')->where('orc_id', $oid)->orderBy('eap_id')->orderBy('id')->get()->map(function ($l) { $l->unidades = $l->unidades ? json_decode($l->unidades, true) : []; return $l; })->all();
    }

    public function salvar(int $empId, int $oid, array $in): int
    {
        $this->exigir('estruturar');
        $this->empAcesso($empId);
        $ig = app(OrcIntegridadeService::class);
        $ig->exigirCentroCusto($empId, 'vincular EAP × Local');
        $ig->exigirEstrutura($empId, 'vincular EAP × Local');
        return $this->tx(function () use ($empId, $oid, $in) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $cfg = config('orcamento');
            $erros = [];
            $no = $db->table('orc_eap')->where('id', (int) ($in['eap_id'] ?? 0))->where('orc_id', $oid)->first();
            if (!$no || $no->tipo !== 'SERVICO') { $erros[] = 'Selecione um serviço ou item orçamentário da EAP.'; }
            elseif (!$no->ativo) { $erros[] = 'O item da EAP está inativo.'; }
            $tipo = (string) ($in['tipo_local'] ?? '');
            if (!isset($cfg['locais'][$tipo])) { $erros[] = 'Informe o tipo de local.'; }
            $est = !empty($in['estrutura_id']) ? (int) $in['estrutura_id'] : null;
            $pi = !empty($in['pav_ini_id']) ? (int) $in['pav_ini_id'] : null;
            $pf = !empty($in['pav_fim_id']) ? (int) $in['pav_fim_id'] : null;
            $tip = !empty($in['tipologia_id']) ? (int) $in['tipologia_id'] : null;
            $uni = array_values(array_unique(array_filter(array_map('intval', (array) ($in['unidades'] ?? [])))));
            $estr = function ($id) use ($db, $empId) { return $id ? $db->table('emp_estrutura')->where('id', $id)->where('emp_id', $empId)->first() : null; };
            $mapaTipos = ['OBRA' => ['OBRA'], 'BLOCO' => ['BLOCO'], 'GARAGEM' => ['GARAGEM'], 'AREAS_COMUNS' => ['AREA_COMUM'], 'INFRA' => ['INFRA']];
            if (isset($mapaTipos[$tipo])) {
                $e = $estr($est);
                if (in_array($tipo, ['OBRA', 'BLOCO'], true) && !$e) { $erros[] = 'Selecione ' . ($tipo === 'OBRA' ? 'a obra' : 'o bloco') . ' na estrutura física.'; }
                if ($e && !in_array($e->tipo, $mapaTipos[$tipo], true)) { $erros[] = 'A estrutura escolhida não é do tipo ' . mb_strtolower($cfg['locais'][$tipo]) . '.'; }
                $pi = $pf = $tip = null; $uni = [];
            } elseif ($tipo === 'PAVIMENTOS') {
                $a = $estr($pi); $b = $estr($pf ?: $pi);
                if (!$a || $a->tipo !== 'PAVIMENTO') { $erros[] = 'Selecione o pavimento inicial.'; }
                elseif (!$b || $b->tipo !== 'PAVIMENTO') { $erros[] = 'Selecione o pavimento final.'; }
                else {
                    if (!$pf) { $pf = $pi; }
                    if ($a->pai_id !== $b->pai_id) { $erros[] = 'O intervalo deve ficar dentro do mesmo bloco.'; }
                    elseif ((int) $a->ordem > (int) $b->ordem) { $erros[] = 'O pavimento inicial deve vir antes do final na estrutura física.'; }
                }
                $est = null; $tip = null; $uni = [];
            } elseif ($tipo === 'TIPOLOGIA') {
                if (!$tip || !$db->table('emp_tipologias')->where('id', $tip)->where('emp_id', $empId)->exists()) { $erros[] = 'Selecione a tipologia.'; }
                $est = $pi = $pf = null; $uni = [];
            } elseif ($tipo === 'UNIDADES') {
                if (!$uni) { $erros[] = 'Selecione ao menos uma unidade física.'; }
                elseif ($db->table('emp_unidades')->where('emp_id', $empId)->whereIn('id', $uni)->count() !== count($uni)) { $erros[] = 'Há unidade que não pertence ao empreendimento.'; }
                $est = $pi = $pf = $tip = null;
            }
            $cob = (string) ($in['cobertura'] ?? 'INTEGRAL');
            if (!isset($cfg['coberturas'][$cob])) { $erros[] = 'Informe a cobertura (integral ou parcial).'; }
            $id = (int) ($in['id'] ?? 0);
            $ant = $id ? $db->table('orc_eap_local')->where('id', $id)->where('orc_id', $oid)->first() : null;
            if ($id && !$ant) { throw new TerrenoException('Vínculo não encontrado.', 404); }
            if (!$erros && $no) {
                $dup = $db->table('orc_eap_local')->where('orc_id', $oid)->where('eap_id', $no->id)->where('tipo_local', $tipo)->where('estrutura_id', $est)->where('pav_ini_id', $pi)->where('pav_fim_id', $pf)->where('tipologia_id', $tip)
                    ->when($id, function ($q) use ($id) { $q->where('id', '!=', $id); })->get()->first(function ($l) use ($uni) { return json_decode($l->unidades ?: '[]', true) == $uni; });
                if ($dup) { $erros[] = 'Este serviço já está vinculado a este local.'; }
            }
            if ($erros) { throw new TerrenoException($erros); }
            $d = ['eap_id' => $no->id, 'tipo_local' => $tipo, 'estrutura_id' => $est, 'pav_ini_id' => $pi, 'pav_fim_id' => $pf, 'tipologia_id' => $tip, 'unidades' => $uni ? json_encode($uni) : null, 'cobertura' => $cob,
                'observacao' => $this->txt($in['observacao'] ?? '', 200), 'usuario' => $this->usuario(), 'updated_at' => now()];
            if ($id) { $db->table('orc_eap_local')->where('id', $id)->update($d); }
            else { $id = (int) $db->table('orc_eap_local')->insertGetId($d + ['orc_id' => $oid, 'created_at' => now()]); }
            $this->tocar($oid);
            $this->registrar($empId, $ant ? 'LOCAL DA EAP ALTERADO' : 'LOCAL DA EAP INCLUÍDO', $ant, $d + ['eap' => $no->codigo], null, null, null, $oid);
            return $id;
        });
    }

    public function excluir(int $empId, int $oid, int $id): void
    {
        $this->exigir('excluir');
        $this->tx(function () use ($empId, $oid, $id) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $l = $db->table('orc_eap_local')->where('id', $id)->where('orc_id', $oid)->first();
            if (!$l) { throw new TerrenoException('Vínculo não encontrado.', 404); }
            $q = $db->table('orc_quantitativos')->where('local_id', $id)->count();
            if ($q) { throw new TerrenoException('Este local está em uso por ' . $q . ' quantitativo(s). Altere o local deles antes de excluir.'); }
            $db->table('orc_eap_local')->where('id', $id)->delete();
            $this->tocar($oid);
            $this->registrar($empId, 'LOCAL DA EAP EXCLUÍDO', $l, null, null, null, null, $oid);
        });
    }
}
