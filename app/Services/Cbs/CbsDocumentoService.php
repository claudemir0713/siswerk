<?php

namespace App\Services\Cbs;

use App\Services\Fiscal\SefazDistribuicaoService;
use App\Services\Suprimentos\SupNfeXml;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Detalhe de um documento apurado. A Receita so devolve a chave e os valores de CBS; fornecedor, numero e produtos vem:
 *  - da propria chave de acesso (CNPJ do emitente, modelo, serie e numero);
 *  - do cadastro de clientes/fornecedores (cli), das notas de compra (nfc/nfc_itens) e das NFS-e emitidas;
 *  - do XML do documento (importado em Notas de Compra, recebido pela SEFAZ ou anexado nesta tela).
 * A SEFAZ nao distribui NFC-e ao destinatario: para ela o XML precisa ser anexado.
 */
class CbsDocumentoService
{
    const UFS = [11 => 'RO', 12 => 'AC', 13 => 'AM', 14 => 'RR', 15 => 'PA', 16 => 'AP', 17 => 'TO', 21 => 'MA', 22 => 'PI', 23 => 'CE', 24 => 'RN', 25 => 'PB', 26 => 'PE', 27 => 'AL', 28 => 'SE', 29 => 'BA',
        31 => 'MG', 32 => 'ES', 33 => 'RJ', 35 => 'SP', 41 => 'PR', 42 => 'SC', 43 => 'RS', 50 => 'MS', 51 => 'MT', 52 => 'GO', 53 => 'DF'];

    private SefazDistribuicaoService $sefaz;

    public function __construct(private string $base, ?SefazDistribuicaoService $sefaz = null)
    {
        $this->sefaz = $sefaz ?: new SefazDistribuicaoService();
    }

    private function db()
    {
        return DB::connection($this->base);
    }

    private function tem(string $tabela): bool
    {
        return Schema::connection($this->base)->hasTable($tabela);
    }

    /** O que da para ler so da chave: 44 posicoes (NF-e, NFC-e, CT-e...) ou 50 (NFS-e nacional). */
    public static function lerChave(string $chave): array
    {
        if (strlen($chave) === 44) {
            return ['cnpj' => substr($chave, 6, 14), 'numero' => ltrim(substr($chave, 25, 9), '0') ?: '0', 'serie' => ltrim(substr($chave, 22, 3), '0') ?: '0',
                'uf' => self::UFS[(int) substr($chave, 0, 2)] ?? null, 'mes' => substr($chave, 4, 2).'/20'.substr($chave, 2, 2)];
        }
        if (strlen($chave) === 50) {
            $insc = substr($chave, 9, 14);

            return ['cnpj' => $chave[8] === '1' ? substr($insc, 3) : $insc, 'numero' => ltrim(substr($chave, 23, 13), '0') ?: '0', 'serie' => null,
                'uf' => self::UFS[(int) substr($chave, 0, 2)] ?? null, 'mes' => substr($chave, 38, 2).'/20'.substr($chave, 36, 2)];
        }

        return ['cnpj' => null, 'numero' => null, 'serie' => null, 'uf' => null, 'mes' => null];
    }

    /** @param array<int,?string> $cnpjs @return array<string,array{nome?:string,codigos?:int[]}> pelo CNPJ (so digitos) */
    public function fornecedores(array $cnpjs): array
    {
        $cnpjs = array_values(array_unique(array_filter($cnpjs)));
        $r = [];
        if (!$cnpjs) {
            return $r;
        }
        if ($this->tem('cli')) {
            $limpo = "replace(replace(replace(Cnpj, '.', ''), '/', ''), '-', '')";
            $marcas = implode(',', array_fill(0, count($cnpjs), '?'));
            foreach ($this->db()->table('cli')->whereRaw("$limpo in ($marcas)", $cnpjs)->get(['Cod', 'Razao', 'Nome', 'Cnpj']) as $c) {
                $d = preg_replace('/\D/', '', (string) $c->Cnpj);
                $r[$d]['nome'] ??= trim((string) ($c->Razao ?: $c->Nome));
                $r[$d]['codigos'][] = (int) $c->Cod;
            }
        }
        if ($this->tem('nfe_distribuicao')) {
            foreach ($this->db()->table('nfe_distribuicao')->whereIn('cnpj_emitente', $cnpjs)->whereNotNull('nome_emitente')->get(['cnpj_emitente', 'nome_emitente']) as $n) {
                $r[$n->cnpj_emitente]['nome'] ??= trim((string) $n->nome_emitente);
            }
        }

        if ($this->tem('nfse_recebidas')) {
            foreach ($this->db()->table('nfse_recebidas')->whereIn('prestador_cnpj', $cnpjs)->whereNotNull('prestador_nome')->get(['prestador_cnpj', 'prestador_nome']) as $n) {
                $r[$n->prestador_cnpj]['nome'] ??= trim((string) $n->prestador_nome);
            }
        }

        return $r;
    }

    private function nfseRecebida(string $chave): ?array
    {
        if (!$this->tem('nfse_recebidas')) {
            return null;
        }
        $n = $this->db()->table('nfse_recebidas')->where('chave', $chave)->first();
        if (!$n) {
            return null;
        }

        return ['numero' => $n->numero, 'prestador' => $n->prestador_nome, 'descricao' => $n->descricao, 'municipio' => $n->municipio, 'valor' => (float) $n->valor_servico,
            'liquido' => (float) $n->valor_liquido, 'competencia' => $n->competencia, 'cancelada' => (bool) $n->cancelada];
    }

    private function item(int $id): object
    {
        $i = $this->db()->table('cbs_itens')->where('id', $id)->first();
        if (!$i) {
            throw new CbsException('Documento não encontrado.');
        }

        return $i;
    }

    public function detalhe(int $id): array
    {
        $i = $this->item($id);
        $chave = self::lerChave($i->chave);
        $forn = $chave['cnpj'] ? ($this->fornecedores([$chave['cnpj']])[$chave['cnpj']] ?? []) : [];
        [$xml, $origemXml] = $this->xml($i->chave);

        return [
            'documento' => [
                'tipo' => $i->tipo, 'pa' => $i->pa, 'chave' => $i->chave, 'modelo' => (int) $i->documento, 'modelo_nome' => CbsService::DOCUMENTOS[$i->documento] ?? (string) $i->documento,
                'origem' => CbsService::ORIGENS[$i->origem] ?? (string) $i->origem, 'emissao' => $i->emissao, 'registro' => $i->registro, 'atualizacao' => $i->atualizacao,
            ] + $chave,
            'emitente' => ['cnpj' => $chave['cnpj'], 'nome' => $xml['emitente']['nome'] ?? $forn['nome'] ?? null, 'cadastrado' => !empty($forn['codigos'])],
            'valores' => $this->achatar(json_decode((string) $i->valores, true) ?: []),
            'nota_compra' => $i->tipo === 'credito' ? $this->notaCompra($i->chave, $chave, $forn['codigos'] ?? []) : null,
            'nfse' => $i->tipo === 'debito' ? $this->nfseEmitida($i->chave) : null,
            'nfse_recebida' => $i->tipo === 'credito' && strlen($i->chave) === 50 ? $this->nfseRecebida($i->chave) : null,
            'xml' => $xml ? ['origem' => $origemXml, 'totais' => $xml['totais'], 'itens' => $xml['itens']] : null,
            'aceita_xml' => in_array((int) $i->documento, [55, 65], true),
            'sefaz' => $xml ? null : $this->situacaoSefaz($i),
        ];
    }

    /* ------------------------------------------------------------------ SEFAZ (so NF-e recebida) */

    /** O que da para fazer na SEFAZ por este documento; null quando nao se aplica (debito, NFC-e etc.). */
    private function situacaoSefaz(object $i): ?array
    {
        if ($i->tipo !== 'credito' || (int) $i->documento !== 55 || !$this->tem('nfe_distribuicao')) {
            return null;
        }
        $ciencia = $this->db()->table('nfe_distribuicao')->where('chave', $i->chave)->whereNotNull('manifestacao')->exists();
        $noPrazo = !$i->emissao || Carbon::parse($i->emissao)->startOfDay()->gte(now()->subDays(10)->startOfDay());

        return ['ciencia' => $ciencia, 'no_prazo' => $noPrazo, 'pode_ciencia' => !$ciencia && $noPrazo];
    }

    /**
     * Busca o XML da NF-e na SEFAZ pela chave; com $darCiencia registra antes a Ciencia da Operacao (evento enviado em nome
     * da empresa, sempre por acao do usuario). O XML fica em nfe_distribuicao, o mesmo lugar usado por Notas de Compra.
     *
     * @return array{xml:bool,ciencia:bool,mensagem:string}
     */
    public function buscarNaSefaz(int $id, bool $darCiencia): array
    {
        $i = $this->item($id);
        $s = $this->situacaoSefaz($i);
        if (!$s) {
            throw new CbsException('A busca na SEFAZ só vale para NF-e (modelo 55) recebida.');
        }
        if ($this->xml($i->chave)[0]) {
            return ['xml' => true, 'ciencia' => $s['ciencia'], 'mensagem' => 'O XML deste documento já está no sistema.'];
        }
        $registrada = false;
        try {
            if ($darCiencia && !$s['ciencia']) {
                if (!$s['no_prazo']) {
                    throw new CbsException('O prazo da ciência (10 dias após a emissão) já passou.');
                }
                $this->sefaz->manifestarCiencia($i->chave);
                $this->sefaz->marcarCienciaSemResumo($i->chave, $i->emissao);
                $registrada = true;
            }
            $r = $this->sefaz->consultarChave($i->chave);
        } catch (\RuntimeException $e) {
            throw new CbsException(($registrada ? 'A ciência foi registrada, mas a busca do XML falhou (use "Buscar XML" mais tarde): ' : '').$e->getMessage());
        }
        $prefixo = $registrada ? 'Ciência registrada. ' : '';

        return ['xml' => (bool) $r['xml'], 'ciencia' => $registrada || $s['ciencia'], 'mensagem' => $prefixo.($r['xml']
            ? 'XML recebido e guardado; já pode ser importado em Notas de Compra.'
            : 'A SEFAZ ainda não entregou o XML ('.trim($r['cStat'].' - '.$r['motivo'], ' -').'). Tente buscar novamente mais tarde.')];
    }

    /** Todos os campos do grupo cbs enviados pela Receita, com o caminho como nome (ex.: apropriacao.aApropriar). */
    private function achatar(array $v, string $prefixo = ''): array
    {
        $r = [];
        foreach ($v as $k => $x) {
            if (is_array($x)) {
                $r = array_merge($r, $this->achatar($x, $prefixo.$k.'.'));
            } else {
                $r[] = ['campo' => $prefixo.$k, 'valor' => (float) $x];
            }
        }

        return $r;
    }

    private function notaCompra(string $chave, array $dados, array $codigos): ?array
    {
        if (!$this->tem('nfc')) {
            return null;
        }
        $n = null;
        if ($this->tem('nfc_xml')) {
            $idNfc = $this->db()->table('nfc_xml')->where('chave', $chave)->value('id_nfc');
            $n = $idNfc ? $this->db()->table('nfc')->where('Id', $idNfc)->first() : null;
        }
        if (!$n && $codigos && $dados['numero']) {
            $n = $this->db()->table('nfc')->whereIn('id_fornecedor', $codigos)->where('nr_nota', $dados['numero'])->orderByDesc('Id')->first();
        }
        if (!$n) {
            return null;
        }
        $itens = $this->db()->table('nfc_itens as i')->leftJoin('prod as p', 'p.Id', '=', 'i.id_prod')->where('i.id_nfc', $n->Id)->orderBy('i.Id')
            ->get(['p.descricao', 'i.und', 'i.qtd', 'i.vl_unt', 'i.vl_total']);

        return ['id' => (int) $n->Id, 'numero' => $n->nr_nota, 'serie' => $n->nr_serie, 'emissao' => $n->dt_emissao, 'chegada' => $n->dt_chegada, 'total' => (float) $n->vl_total,
            'itens' => $itens->map(fn ($x) => ['descricao' => $x->descricao, 'und' => $x->und, 'qtd' => (float) $x->qtd, 'vlr_unit' => (float) $x->vl_unt, 'valor' => (float) $x->vl_total])->all()];
    }

    private function nfseEmitida(string $chave): ?array
    {
        if (!$this->tem('nfse_notas')) {
            return null;
        }
        $n = $this->db()->table('nfse_notas')->where('chave_acesso', $chave)->first();
        if (!$n) {
            return null;
        }
        $t = json_decode((string) $n->tomador, true) ?: [];

        return ['numero' => $n->numero_nfse, 'tomador' => $t['nome'] ?? null, 'valor' => (float) $n->valor_servico, 'competencia' => $n->competencia];
    }

    /* ------------------------------------------------------------------ XML */

    private function caminhoAnexo(string $chave): string
    {
        return "cbs/{$this->base}/xml/".preg_replace('/[^0-9A-Z]/', '', $chave).'.xml';
    }

    /** @return array{0:?array,1:?string} dados lidos e de onde veio */
    private function xml(string $chave): array
    {
        $fontes = [];
        if (Storage::disk('local')->exists($this->caminhoAnexo($chave))) {
            $fontes['Anexado nesta tela'] = Storage::disk('local')->path($this->caminhoAnexo($chave));
        }
        if ($this->tem('nfc_xml') && ($a = $this->db()->table('nfc_xml')->where('chave', $chave)->value('arquivo'))) {
            $fontes['Importado em Notas de Compra'] = storage_path('app/nfe_xml/'.basename($a));
        }
        if ($this->tem('nfe_distribuicao') && ($a = $this->db()->table('nfe_distribuicao')->where('chave', $chave)->whereNotNull('xml_arquivo')->value('xml_arquivo'))) {
            $fontes['Recebido da SEFAZ'] = storage_path('app/'.$a);
        }
        foreach ($fontes as $origem => $arquivo) {
            if (!is_file($arquivo)) {
                continue;
            }
            $r = SupNfeXml::ler((string) file_get_contents($arquivo), ['55', '65']);
            if ($r['dados'] && $r['dados']['chave'] === $chave) {
                return [$r['dados'], $origem];
            }
        }

        return [null, null];
    }

    /** Anexa o XML; a NF-e autorizada tambem fica disponivel para Notas de Compra. @return bool disponivel para as notas */
    public function anexarXml(int $id, string $conteudo): bool
    {
        $i = $this->item($id);
        $r = SupNfeXml::ler($conteudo, ['55', '65']);
        if (!$r['dados']) {
            throw new CbsException(implode(' ', $r['erros']));
        }
        if ($r['dados']['chave'] !== $i->chave) {
            throw new CbsException('Este XML é de outro documento: a chave de acesso não confere.');
        }
        Storage::disk('local')->put($this->caminhoAnexo($i->chave), $conteudo);

        return $i->tipo === 'credito' && $this->tem('nfe_distribuicao') && $r['dados']['protocolo'] && $this->sefaz->registrarXmlManual($conteudo);
    }
}
