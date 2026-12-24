<?php

namespace App\Services\Terreno;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Documentos a conferir por area de parecer (Engenharia, Arquitetura, Prefeitura...). Um parecer favoravel so e
 * registrado com todos os itens obrigatorios da area conferidos (ou dispensados com justificativa).
 */
class TerrenoParecerItemService extends TerrenoBase
{
    const SITUACOES = ['Pendente', 'Favorável', 'Favorável com ressalva', 'Desfavorável'];
    const OK = ['Favorável', 'Favorável com ressalva'];
    const ETAPAS = ['DUE_DILIGENCE', 'VIABILIDADE', 'APROVACAO'];

    /** Cria o checklist padrao das areas (nunca duplica). */
    public function gerarPadrao(int $id): void
    {
        $db = $this->db();
        foreach (config('terreno.pareceres_checklist') as $area => $itens) {
            $existentes = $db->table('terreno_parecer_itens')->where('oportunidade_id', $id)->where('area', $area)->pluck('item')->all();
            foreach ($itens as [$item, $obrig]) {
                if (!in_array($item, $existentes, true)) {
                    $db->table('terreno_parecer_itens')->insert(['oportunidade_id' => $id, 'area' => $area, 'item' => $item, 'obrigatorio' => $obrig ? 1 : 0, 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function listar(int $id): array
    {
        return $this->db()->table('terreno_parecer_itens')->where('oportunidade_id', $id)->orderBy('id')->get()->map(function ($i) {
            $i->tem_arquivo = !empty($i->caminho);
            unset($i->caminho);
            return $i;
        })->all();
    }

    /** Itens obrigatorios ainda nao conferidos/dispensados da area. */
    public function pendentes(int $id, string $area): array
    {
        return $this->db()->table('terreno_parecer_itens')->where('oportunidade_id', $id)->where('area', $area)->where('obrigatorio', 1)
            ->whereNotIn('situacao', self::OK)->orderBy('id')->pluck('item')->all();
    }

    private function areaAtiva(string $area): void
    {
        if (!isset(app(TerrenoParecerAreaService::class)->ativas()[$area])) {
            throw new TerrenoException('Área inválida ou desativada.');
        }
    }

    private function exigirArea(string $area): void
    {
        $this->areaAtiva($area);
        $this->exigir(TerrenoParecerAreaService::permissao($area));
    }

    /** Incluir, anexar, analisar e remover documentos: quem analisa (acao "analisar") ou tem o parecer da area. */
    private function exigirGestao(string $area): void
    {
        $this->areaAtiva($area);
        if (!TerrenoPermissao::pode('analisar')) {
            $this->exigir(TerrenoParecerAreaService::permissao($area));
        }
    }

    private function item(int $id, int $iid)
    {
        $i = $this->db()->table('terreno_parecer_itens')->where('id', $iid)->where('oportunidade_id', $id)->lockForUpdate()->first();
        if (!$i) {
            throw new TerrenoException('Item não encontrado.', 404);
        }
        return $i;
    }

    public function adicionar(int $id, array $in): void
    {
        $area = (string) ($in['area'] ?? '');
        $this->exigirGestao($area);
        $item = trim((string) ($in['item'] ?? ''));
        if (mb_strlen($item) < 3) {
            throw new TerrenoException('Informe o documento a conferir.');
        }
        $this->tx(function () use ($id, $area, $item, $in) {
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, self::ETAPAS);
            $iid = $this->db()->table('terreno_parecer_itens')->insertGetId(['oportunidade_id' => $id, 'area' => $area, 'item' => mb_substr($item, 0, 200),
                'obrigatorio' => !empty($in['obrigatorio']) ? 1 : 0, 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($id, 'PARECER ' . $area . ' • ITEM SOLICITADO', null, ['id' => $iid, 'item' => $item]);
        });
    }

    public function salvar(int $id, int $iid, array $in): void
    {
        $this->tx(function () use ($id, $iid, $in) {
            $db = $this->db();
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, self::ETAPAS);
            $i = $this->item($id, $iid);
            $this->exigirGestao($i->area);
            $sit = (string) ($in['situacao'] ?? $i->situacao);
            if (!in_array($sit, self::SITUACOES, true)) {
                throw new TerrenoException('Situação inválida.');
            }
            $obs = array_key_exists('observacao', $in) ? $this->txt($in['observacao'], 255) : $i->observacao;
            if (in_array($sit, ['Favorável com ressalva', 'Desfavorável'], true) && mb_strlen((string) $obs) < 5) {
                throw new TerrenoException('Informe as considerações (mínimo de 5 caracteres) para este parecer.');
            }
            $analisado = $sit !== 'Pendente';
            $nome = array_key_exists('item', $in) ? trim((string) $in['item']) : $i->item;
            if (mb_strlen($nome) < 3) {
                throw new TerrenoException('Informe o nome do documento.');
            }
            $nome = mb_substr($nome, 0, 200);
            $obrig = array_key_exists('obrigatorio', $in) ? (!empty($in['obrigatorio']) ? 1 : 0) : (int) $i->obrigatorio;
            $dados = ['situacao' => $sit, 'observacao' => $obs, 'item' => $nome, 'obrigatorio' => $obrig];
            if ($i->situacao !== $sit) {
                $dados += ['conferido_por' => $analisado ? $this->usuario() : null, 'conferido_em' => $analisado ? now() : null];
            }
            if ($i->situacao === $sit && $i->observacao === $obs && $i->item === $nome && (int) $i->obrigatorio === $obrig) {
                return;
            }
            $db->table('terreno_parecer_itens')->where('id', $iid)->update($dados + ['usuario' => $this->usuario(), 'updated_at' => now()]);
            if ($i->situacao !== $sit) {
                $this->registrar($id, 'PARECER ' . $i->area . ' • ITEM ' . mb_strtoupper($sit), ['item' => $i->item, 'situacao' => $i->situacao], ['situacao' => $sit], $obs);
            } else {
                $this->registrar($id, 'PARECER ' . $i->area . ' • ITEM EDITADO', ['item' => $i->item, 'obrigatorio' => (int) $i->obrigatorio, 'observacao' => $i->observacao], ['item' => $nome, 'obrigatorio' => $obrig, 'observacao' => $obs]);
            }
        });
    }

    public function anexar(int $id, int $iid, UploadedFile $arq): void
    {
        $ext = strtolower($arq->getClientOriginalExtension());
        if (!$arq->isValid() || !in_array($ext, config('terreno.anexo.extensoes'), true)) {
            throw new TerrenoException('Arquivo inválido. Extensões aceitas: ' . implode(', ', config('terreno.anexo.extensoes')) . '.');
        }
        if ($arq->getSize() > config('terreno.anexo.max_kb') * 1024) {
            throw new TerrenoException('O arquivo excede o limite de ' . (config('terreno.anexo.max_kb') / 1024) . ' MB.');
        }
        $caminho = null;
        $this->tx(function ($desfazer) use ($id, $iid, $arq, $ext, &$caminho) {
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, self::ETAPAS);
            $i = $this->item($id, $iid);
            $this->exigirGestao($i->area);
            $caminho = $arq->storeAs('terrenos/' . session('base') . '/' . $id, bin2hex(random_bytes(10)) . '.' . $ext, 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $nome = mb_substr(preg_replace('/[\r\n"]/', '', $arq->getClientOriginalName()), 0, 255);
            // novo arquivo exige nova analise; o anterior permanece no disco e referenciado no historico
            $this->db()->table('terreno_parecer_itens')->where('id', $iid)->update(['caminho' => $caminho, 'nome_arquivo' => $nome, 'versao' => (int) $i->versao + 1,
                'situacao' => 'Pendente', 'conferido_por' => null, 'conferido_em' => null, 'usuario' => $this->usuario(), 'updated_at' => now()]);
            $this->registrar($id, 'PARECER ' . $i->area . ' • ITEM ANEXADO', ['item' => $i->item, 'arquivo_anterior' => $i->caminho, 'versao' => $i->versao], ['arquivo' => $nome, 'versao' => (int) $i->versao + 1]);
        });
    }

    public function arquivo(int $id, int $iid)
    {
        $this->exigir('visualizar');
        $i = $this->db()->table('terreno_parecer_itens')->where('id', $iid)->where('oportunidade_id', $id)->first();
        if (!$i || !$i->caminho || !Storage::disk('local')->exists($i->caminho)) {
            throw new TerrenoException('Arquivo não encontrado.', 404);
        }
        return $i;
    }

    public function remover(int $id, int $iid): void
    {
        $this->tx(function () use ($id, $iid) {
            $o = $this->opp($id, true);
            $this->exigirAtiva($o);
            $this->exigirEtapa($o, self::ETAPAS);
            $i = $this->item($id, $iid);
            $this->exigirGestao($i->area);
            // o arquivo (se houver) permanece em disco e referenciado no historico
            $this->db()->table('terreno_parecer_itens')->where('id', $iid)->delete();
            $this->registrar($id, 'PARECER ' . $i->area . ' • ITEM REMOVIDO', (array) $i);
        });
    }
}
