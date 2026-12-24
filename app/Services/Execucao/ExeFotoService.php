<?php

namespace App\Services\Execucao;

use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Fotos e evidências da obra, vinculadas a diário, atividade, impedimento e localização (bloco/pavimento/unidade, descrição e
 * coordenadas opcionais). Cada arquivo guarda SHA-256, tipo real (a imagem é validada) e quem enviou. Foto de diário já enviado
 * ou aprovado não é removida (evidência).
 */
class ExeFotoService extends ExeBase
{
    public function listar(int $empId, int $limite = 300): array
    {
        return $this->db()->table('exe_fotos')->where('emp_id', $empId)->orderByDesc('data')->orderByDesc('id')->limit($limite)->get()->all();
    }

    public function enviar(int $empId, ?UploadedFile $arq, array $in): int
    {
        $this->exigir('anexar_fotos');
        if (!$arq || !$arq->isValid()) { throw new TerrenoException('Selecione a foto.'); }
        $cfg = config('execucao'); $ext = strtolower((string) $arq->getClientOriginalExtension());
        $erros = [];
        if (!in_array($ext, $cfg['foto_extensoes'], true)) { $erros[] = 'Formato não aceito (use ' . implode(', ', $cfg['foto_extensoes']) . ').'; }
        if ($arq->getSize() > $cfg['foto_max_kb'] * 1024) { $erros[] = 'A foto passa de ' . round($cfg['foto_max_kb'] / 1024) . ' MB.'; }
        $info = $erros ? false : @getimagesize($arq->getRealPath());
        if (!$erros && !$info) { $erros[] = 'O arquivo não é uma imagem válida.'; }
        if ($erros) { throw new TerrenoException($erros); }
        return $this->tx(function ($desfazer) use ($empId, $arq, $in, $ext, $info) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e); $db = $this->db(); $erros = [];
            $leg = $this->txt($in['legenda'] ?? '', 200); if (mb_strlen((string) $leg) < 3) { $erros[] = 'Informe a legenda da foto.'; }
            $data = ($in['data'] ?? '') !== '' ? (string) $in['data'] : date('Y-m-d'); if (!$this->dataValida($data) || $data > date('Y-m-d')) { $erros[] = 'Data da foto inválida (não pode ser futura).'; }
            $lat = ($in['latitude'] ?? '') !== '' ? round($this->num($in['latitude']), 7) : null; $lon = ($in['longitude'] ?? '') !== '' ? round($this->num($in['longitude']), 7) : null;
            if (($lat === null) !== ($lon === null) || ($lat !== null && ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180))) { $erros[] = 'Coordenadas inválidas (informe latitude e longitude).'; }
            $v = []; foreach (['diario_id' => 'exe_diarios', 'atividade_id' => 'exe_atividades', 'impedimento_id' => 'exe_impedimentos', 'estrutura_id' => 'emp_estrutura', 'unidade_id' => 'emp_unidades'] as $k => $tab) {
                $v[$k] = ($in[$k] ?? '') !== '' ? (int) $in[$k] : null;
                if ($v[$k] && !$db->table($tab)->where('id', $v[$k])->where('emp_id', $empId)->exists()) { $erros[] = 'Vínculo inválido (' . str_replace('_id', '', $k) . ').'; }
            }
            if (!array_filter($v) && mb_strlen((string) ($in['local_descricao'] ?? '')) < 3) { $erros[] = 'Vincule a foto a um diário, atividade, impedimento ou localização.'; }
            if (!$erros && $v['diario_id']) { $d = $db->table('exe_diarios')->where('id', $v['diario_id'])->first(); if ($d->situacao !== 'RASCUNHO') { $erros[] = 'O diário já foi enviado: não aceita novas fotos.'; } }
            if ($erros) { throw new TerrenoException($erros); }
            $hash = hash_file('sha256', $arq->getRealPath());
            $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/execucao/' . $empId, bin2hex(random_bytes(12)) . '.' . $ext, 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $id = (int) $db->table('exe_fotos')->insertGetId($v + ['emp_id' => $empId, 'local_descricao' => $this->txt($in['local_descricao'] ?? '', 200), 'legenda' => $leg, 'data' => $data, 'latitude' => $lat, 'longitude' => $lon, 'nome_arquivo' => mb_substr((string) $arq->getClientOriginalName(), 0, 200), 'caminho' => $caminho, 'mime' => $info['mime'], 'tamanho' => (int) $arq->getSize(), 'hash_sha256' => $hash, 'enviada_por_id' => auth()->id(), 'enviada_por' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'FOTO ENVIADA', null, ['legenda' => $leg, 'sha256' => $hash] + array_filter($v), null, null, null, 'FOTO', $id);
            return $id;
        });
    }

    public function arquivo(int $empId, int $fid)
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $f = $this->db()->table('exe_fotos')->where('id', $fid)->where('emp_id', $empId)->first();
        if (!$f || !Storage::disk('local')->exists($f->caminho)) { throw new TerrenoException('Foto não encontrada.', 404); }
        return $f;
    }

    public function remover(int $empId, int $fid, string $justificativa): void
    {
        $this->exigir('anexar_fotos');
        $caminho = $this->tx(function () use ($empId, $fid, $justificativa) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e); $db = $this->db();
            $f = $db->table('exe_fotos')->where('id', $fid)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$f) { throw new TerrenoException('Foto não encontrada.', 404); }
            $just = $this->txt($justificativa, 300); if (mb_strlen((string) $just) < 10) { throw new TerrenoException('Informe a justificativa da remoção (mín. 10 caracteres).'); }
            if ($f->diario_id) { $d = $db->table('exe_diarios')->where('id', $f->diario_id)->first(); if ($d && $d->situacao !== 'RASCUNHO') { throw new TerrenoException('A foto pertence a um diário já enviado: é evidência e não pode ser removida.'); } }
            if ((int) $f->enviada_por_id !== (int) auth()->id() && !ExePermissao::admin()) { throw new TerrenoException('Só quem enviou a foto (ou um administrador) pode removê-la.'); }
            $db->table('exe_fotos')->where('id', $fid)->delete();
            $this->registrar($empId, 'FOTO REMOVIDA', ['legenda' => $f->legenda, 'sha256' => $f->hash_sha256], null, $just, null, null, 'FOTO', $fid);
            return $f->caminho;
        });
        Storage::disk('local')->delete($caminho);
    }
}
