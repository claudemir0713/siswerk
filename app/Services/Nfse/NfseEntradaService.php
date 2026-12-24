<?php

namespace App\Services\Nfse;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entrada de uma NFS-e recebida como nota de compra. Aqui so se prepara: fornecedor, produto de servico, conta, centro de custo
 * e parcelas. A gravacao da nota e do financeiro continua sendo a da tela de Notas de Compra (/nfc/novo), onde o usuario confere
 * e salva, para nao existir uma segunda regra de lancamento.
 */
class NfseEntradaService
{
    public function __construct(private string $base)
    {
    }

    private function db()
    {
        return DB::connection($this->base);
    }

    private function nota(int $id): object
    {
        $n = $this->db()->table('nfse_recebidas')->where('id', $id)->first();
        if (!$n) {
            throw new NfseException('NFS-e não encontrada.');
        }

        return $n;
    }

    /** @param string[] $cnpjs @return array<string,object[]> cadastros de cli por CNPJ (so digitos), fornecedores primeiro */
    private function cadastros(array $cnpjs): array
    {
        $cnpjs = array_values(array_unique(array_filter($cnpjs)));
        if (!$cnpjs) {
            return [];
        }
        $limpo = "replace(replace(replace(Cnpj, '.', ''), '/', ''), '-', '')";
        $r = [];
        foreach ($this->db()->table('cli')->whereRaw("$limpo in (".implode(',', array_fill(0, count($cnpjs), '?')).')', $cnpjs)->orderBy('Forn')->get(['Cod', 'Razao', 'Cnpj', 'Forn']) as $c) {
            $r[preg_replace('/\D/', '', (string) $c->Cnpj)][] = $c;
        }

        return $r;
    }

    /**
     * Situacao de lancamento das notas listadas: 'nota' (nota de compra com mesmo fornecedor e numero, emissao proxima),
     * 'financeiro' (lancamento direto no fluxo) ou null.
     *
     * @param  object[]  $notas  linhas com id, prestador_cnpj, numero, dh_emissao, id_nfc
     * @return array<int,?array{onde:string,id:int}>
     */
    public function lancamentos(array $notas): array
    {
        $cad = $this->cadastros(array_map(fn ($n) => $n->prestador_cnpj, $notas));
        $r = [];
        foreach ($notas as $n) {
            $r[(int) $n->id] = null;
            if (!empty($n->id_nfc) && $this->db()->table('nfc')->where('Id', $n->id_nfc)->exists()) {
                $r[(int) $n->id] = ['onde' => 'nota', 'id' => (int) $n->id_nfc];
                continue;
            }
            $codigos = array_map(fn ($c) => (int) $c->Cod, $cad[$n->prestador_cnpj] ?? []);
            if (!$codigos || !ctype_digit((string) $n->numero) || !$n->dh_emissao) {
                continue;
            }
            // numeracao de NFS-e reinicia em alguns municipios: so vale se a data estiver proxima
            $de = date('Y-m-d', strtotime($n->dh_emissao.' -90 days'));
            $ate = date('Y-m-d', strtotime($n->dh_emissao.' +90 days'));
            $nfc = $this->db()->table('nfc')->whereIn('id_fornecedor', $codigos)->where('nr_nota', $n->numero)->whereBetween('dt_emissao', [$de, $ate])->value('Id');
            if ($nfc) {
                $r[(int) $n->id] = ['onde' => 'nota', 'id' => (int) $nfc];
                continue;
            }
            $f = $this->db()->table('fluxo')->whereIn('Fornecedor', $codigos)->where('NF', (int) $n->numero)->whereBetween('DataCom', [$de, $ate])->value('N');
            if ($f) {
                $r[(int) $n->id] = ['onde' => 'financeiro', 'id' => (int) $f];
            }
        }

        return $r;
    }

    private function codigoServico(object $n): string
    {
        return 'NFSE'.($n->c_trib_nac ?: '');
    }

    /** Dados para o usuario escolher antes de abrir a nota. */
    public function preparar(int $id): array
    {
        $n = $this->nota($id);
        $cad = $this->cadastros([$n->prestador_cnpj])[$n->prestador_cnpj] ?? [];
        $forn = $cad[0] ?? null;
        $sug = ['produto' => null, 'conta' => null, 'ca' => null];
        if ($forn) {
            $ult = $this->db()->table('nfc')->where('id_fornecedor', $forn->Cod)->orderByDesc('Id')->first(['Id', 'id_conta', 'id_centro_custo']);
            $sug['conta'] = $ult->id_conta ?? null;
            $sug['ca'] = $ult->id_centro_custo ?? null;
            $sug['produto'] = $this->db()->table('produto_fornecedor')->where('fornecedor_id', $forn->Cod)->where('codigo_fornecedor', $this->codigoServico($n))->value('produto_id')
                ?: ($ult ? $this->db()->table('nfc_itens as i')->join('prod as p', 'p.Id', '=', 'i.id_prod')->where('i.id_nfc', $ult->Id)->where('p.tipo', 'Servico')->value('p.Id') : null);
        }
        $total = round((float) $n->valor_servico, 2);
        $liquido = round((float) $n->valor_liquido, 2);
        $venc = date('Y-m-d', strtotime(substr((string) $n->dh_emissao, 0, 10).' +30 days'));
        $parcelas = $liquido > 0 && $liquido < $total
            ? [['dpl' => $n->numero.'/1', 'vencimento' => $venc, 'valor' => $liquido], ['dpl' => $n->numero.'/RET', 'vencimento' => $venc, 'valor' => round($total - $liquido, 2)]]
            : [['dpl' => $n->numero.'/1', 'vencimento' => $venc, 'valor' => $total]];

        return [
            'nota' => ['id' => (int) $n->id, 'numero' => $n->numero, 'prestador' => $n->prestador_nome, 'cnpj' => $n->prestador_cnpj, 'emissao' => substr((string) $n->dh_emissao, 0, 10),
                'descricao' => $n->descricao, 'total' => $total, 'liquido' => $liquido, 'cancelada' => (bool) $n->cancelada],
            'fornecedor' => $forn ? ['cod' => (int) $forn->Cod, 'razao' => trim((string) $forn->Razao), 'eh_fornecedor' => (int) $forn->Forn === -1] : null,
            'lancamento' => $this->lancamentos([$n])[(int) $n->id],
            'sugestao' => $sug,
            'parcelas' => $parcelas,
            'servicos' => $this->db()->table('prod')->where(fn ($w) => $w->where('tipo', 'Servico')->orWhere('Id', (int) $sug['produto']))->orderBy('descricao')->get(['Id as id', 'descricao'])->all(),
            'contas' => $this->db()->table('conta')->orderBy('Conta')->get(['Cod as id', 'Conta as descricao'])->all(),
            'centros' => $this->db()->table('ca')->orderBy('Ca')->get(['Cod as id', 'Ca as descricao'])->all(),
        ];
    }

    /**
     * Valida as escolhas, cadastra o prestador como fornecedor se preciso e monta o payload que a tela /nfc/novo preenche.
     *
     * @return array{token:string,payload:array}
     */
    public function montar(int $id, array $d): array
    {
        $n = $this->nota($id);
        if ($n->cancelada) {
            throw new NfseException('Esta NFS-e foi cancelada e não pode ser lançada.');
        }
        if ($l = $this->lancamentos([$n])[(int) $n->id]) {
            throw new NfseException($l['onde'] === 'nota' ? "Esta NFS-e já está lançada na nota de compra ID {$l['id']}." : "Já existe lançamento no financeiro (nº {$l['id']}) deste prestador com este número.");
        }
        $total = (int) round((float) $n->valor_servico * 100);
        if ($total <= 0) {
            throw new NfseException('A NFS-e está sem valor de serviço.');
        }
        $prod = $this->db()->table('prod')->where('Id', (int) ($d['produto'] ?? 0))->first(['Id', 'descricao', 'und']);
        if (!$prod) {
            throw new NfseException('Selecione o produto de serviço.');
        }
        $conta = (int) ($d['conta'] ?? 0);
        $ca = (int) ($d['ca'] ?? 0);
        if (!$conta || !$this->db()->table('conta')->where('Cod', $conta)->exists()) {
            throw new NfseException('Selecione a conta.');
        }
        if (!$ca || !$this->db()->table('ca')->where('Cod', $ca)->exists()) {
            throw new NfseException('Selecione o centro de custo.');
        }
        $emissao = substr((string) $n->dh_emissao, 0, 10);
        $parcelas = [];
        $soma = 0;
        foreach (array_values((array) ($d['parcelas'] ?? [])) as $k => $p) {
            $venc = (string) ($p['vencimento'] ?? '');
            $valor = (int) round((float) ($p['valor'] ?? 0) * 100);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $venc) || $venc < $emissao) {
                throw new NfseException('Parcela '.($k + 1).': vencimento inválido (não pode ser anterior à emissão).');
            }
            if ($valor <= 0) {
                throw new NfseException('Parcela '.($k + 1).': o valor deve ser maior que zero.');
            }
            // fluxo.Dpl aceita 13 caracteres
            $parcelas[] = ['dpl' => mb_substr(trim((string) ($p['dpl'] ?? '')) ?: $n->numero.'/'.($k + 1), 0, 13), 'vencimento' => $venc, 'valor' => $valor / 100];
            $soma += $valor;
        }
        if (!$parcelas || $soma !== $total) {
            throw new NfseException('As parcelas precisam somar o valor da nota (R$ '.number_format($total / 100, 2, ',', '.').').');
        }

        $forn = $this->fornecedor($n, !empty($d['cadastrar_fornecedor']));
        if (Schema::connection($this->base)->hasTable('produto_fornecedor')) {
            $chaves = ['fornecedor_id' => $forn, 'codigo_fornecedor' => $this->codigoServico($n)];
            $this->db()->table('produto_fornecedor')->where($chaves)->delete();
            $this->db()->table('produto_fornecedor')->insert($chaves + ['produto_id' => (int) $prod->Id]);
        }

        $und = trim((string) $prod->und) ?: 'UN';
        $valor = $total / 100;
        // mesmo formato de token da importacao de XML (a chave de NFS-e tem 50 digitos)
        $token = $n->chave.'-'.substr(sha1($n->chave.microtime()), 0, 12);

        return ['token' => $token, 'payload' => [
            'token' => $token, 'chave' => $n->chave, 'origem' => 'nfse',
            'fornecedor' => $forn, 'nrNota' => $n->numero, 'dtEmissao' => $emissao, 'dtChegada' => date('Y-m-d'),
            'ca' => $ca, 'conta' => $conta, 'vlrTotalNf' => $valor, 'vlrDesconto' => 0, 'vlrDespesas' => 0,
            'itens' => [['produto' => (int) $prod->Id, 'descricao' => trim((string) $prod->descricao), 'cProd' => $this->codigoServico($n),
                'und_nota' => $und, 'qtd_nota' => 1, 'fator' => 1, 'operador' => '*', 'und_estoque' => $und, 'qtd_estoque' => 1,
                'vl_unt' => $valor, 'total' => $valor, 'pedido_item_id' => '', 'justificativa' => '', 'pedido_tag' => null]],
            'parcelas' => $parcelas,
        ]];
    }

    private function fornecedor(object $n, bool $autorizado): int
    {
        $c = ($this->cadastros([$n->prestador_cnpj])[$n->prestador_cnpj] ?? [])[0] ?? null;
        if ($c && (int) $c->Forn === -1) {
            return (int) $c->Cod;
        }
        if (!$autorizado) {
            throw new NfseException($c ? 'O prestador está cadastrado, mas não como fornecedor. Marque a opção para incluí-lo.' : 'O prestador não está cadastrado. Marque a opção para cadastrá-lo.');
        }
        if ($c) {
            $this->db()->table('cli')->where('Cod', $c->Cod)->update(['Forn' => -1]);

            return (int) $c->Cod;
        }
        $cnpj = (string) $n->prestador_cnpj;
        $fmt = strlen($cnpj) === 14 ? preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $cnpj) : preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $cnpj);
        $doc = new \DOMDocument();
        $e = [];
        if (@$doc->loadXML($n->xml, LIBXML_NONET)) {
            $x = new \DOMXPath($doc);
            foreach (['xLgr', 'nro', 'xBairro', 'UF', 'CEP', 'fone', 'email'] as $campo) {
                $e[$campo] = trim((string) $x->evaluate("string(//*[local-name()='infNFSe']/*[local-name()='emit']//*[local-name()='$campo'])"));
            }
        }
        $cod = (int) $this->db()->table('cli')->max('Cod') + 1;
        $nome = mb_substr((string) $n->prestador_nome, 0, 60);
        $this->db()->table('cli')->insert(array_filter([
            'Cod' => $cod, 'Razao' => $nome, 'Nome' => $nome, 'Cnpj' => $fmt, 'Forn' => -1,
            'Ender' => mb_substr(trim(($e['xLgr'] ?? '').', '.($e['nro'] ?? ''), ' ,'), 0, 60), 'Bairro' => mb_substr($e['xBairro'] ?? '', 0, 30),
            'Mun' => mb_substr((string) $n->municipio, 0, 30), 'Uf' => $e['UF'] ?? '', 'Cep' => $e['CEP'] ?? '', 'Fone' => mb_substr($e['fone'] ?? '', 0, 20), 'Email' => mb_substr($e['email'] ?? '', 0, 80),
        ], fn ($v) => $v !== '' && $v !== null));

        return $cod;
    }

    /** Chamado depois que a nota de compra foi gravada. */
    public function vincular(string $chave, int $idNfc): void
    {
        if (Schema::connection($this->base)->hasColumn('nfse_recebidas', 'id_nfc')) {
            $this->db()->table('nfse_recebidas')->where('chave', $chave)->whereNull('id_nfc')->update(['id_nfc' => $idNfc, 'updated_at' => now()]);
        }
    }
}
