<?php

namespace App\Services\Suprimentos;

use Illuminate\Database\ConnectionInterface;

/**
 * Anexos que o Financeiro pode abrir para conferir um título (fluxo.N): a foto do cupom enviado pelo funcionário e,
 * quando o título nasceu de uma nota de compra do Suprimentos, o DANFE e o XML guardado. Só monta os endereços;
 * a permissão de cada arquivo é conferida pela própria rota (cupom: conferir_cupom; nota: acesso à empresa).
 */
class SupAnexos
{
    /** @return array<int, array<int, array{tipo:string, url:string, img:bool}>> [fluxo.N => anexos] */
    public static function dosTitulos(ConnectionInterface $db, array $fluxoNs): array
    {
        $fluxoNs = array_values(array_unique(array_filter(array_map('intval', $fluxoNs))));
        if (!$fluxoNs) { return []; }
        $out = [];
        try {
            $sch = $db->getSchemaBuilder();
            if ($sch->hasTable('sup_cupons')) {
                foreach ($db->table('sup_cupons')->whereIn('fluxo_n', $fluxoNs)->whereNotNull('foto_caminho')->get(['id', 'emp_id', 'fluxo_n']) as $c) {
                    $out[(int) $c->fluxo_n][] = ['tipo' => 'Foto do cupom', 'url' => '/suprimentos/' . (int) $c->emp_id . '/cupons/' . (int) $c->id . '/foto', 'img' => true];
                }
            }
            if ($sch->hasTable('sup_nota_parcelas') && $sch->hasTable('sup_notas')) {
                $linhas = $db->table('sup_nota_parcelas as p')->join('sup_notas as n', 'n.id', '=', 'p.nota_id')->whereIn('p.fluxo_n', $fluxoNs)->where('n.situacao', 'LANCADA')->where('n.origem', '!=', 'CONTRATO')
                    ->get(['p.fluxo_n', 'n.id', 'n.emp_id', 'n.origem', 'n.xml_caminho']);
                foreach ($linhas as $l) {
                    $base = '/suprimentos/' . (int) $l->emp_id . '/notas/' . (int) $l->id;
                    $out[(int) $l->fluxo_n][] = ['tipo' => 'DANFE da nota', 'url' => $base . '/danfe', 'img' => false];
                    if (!empty($l->xml_caminho)) { $out[(int) $l->fluxo_n][] = ['tipo' => 'XML da nota', 'url' => $base . '/xml', 'img' => false]; }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
        return $out;
    }
}
