<?php

namespace App\Services\Cobranca;

use App\Services\Financeiro\FinanceiroEscopo;
use App\Support\BaseEmpresa;
use Illuminate\Support\Facades\DB;

/**
 * Leitura do titulo financeiro que origina o boleto: o `fluxo` continua sendo o contas a receber oficial e NAO e alterado
 * aqui (so a baixa, pelo LiquidacaoService). Elegivel = CREDITO em aberto (sem ValorPagto), com cliente e sem boleto ativo.
 */
class OrigemFinanceira
{
    public function __construct(private Normalizador $n)
    {
    }

    private function base()
    {
        return FinanceiroEscopo::abertos(BaseEmpresa::nome())
            ->where('f.Tipo', 'CRÉDITO')
            ->leftJoin('cli as c', 'c.Cod', '=', 'f.Fornecedor')
            ->select(['f.N', 'f.NF', 'f.Dpl', 'f.DataCom', 'f.Fornecedor', 'f.Obs', DB::raw(FinanceiroEscopo::DT.' as venc'), DB::raw(FinanceiroEscopo::VAL.' as valor'),
                'c.Razao', 'c.Nome', 'c.Ender', 'c.Bairro', 'c.Mun', 'c.Uf', 'c.Cep', 'c.Cnpj', 'c.Email', 'c.Fone']);
    }

    /** Titulos a receber em aberto sem boleto ativo. */
    public function elegiveis(string $q = '', int $limite = 60, ?string $de = null, ?string $ate = null): array
    {
        $q = trim($q);
        $rows = $this->base()
            ->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('cobranca_titulos as b')->whereColumn('b.fluxo_ativo', 'f.N'))
            ->when($q !== '', fn ($w) => $w->where(function ($x) use ($q) {
                $x->where('c.Razao', 'like', "%{$q}%")->orWhere('c.Nome', 'like', "%{$q}%")->orWhere('f.Dpl', 'like', "%{$q}%")->orWhere('f.NF', 'like', "%{$q}%");
            }))
            ->when($de, fn ($w) => $w->whereRaw(FinanceiroEscopo::DT.' >= ?', [$de]))
            ->when($ate, fn ($w) => $w->whereRaw(FinanceiroEscopo::DT.' <= ?', [$ate]))
            ->orderByRaw(FinanceiroEscopo::DT)->limit($limite)->get();

        return $rows->map(fn ($r) => [
            'n' => (int) $r->N, 'nf' => $r->NF, 'dpl' => $r->Dpl, 'cliente' => trim($r->Razao ?: $r->Nome ?: 'Sem cadastro'),
            'vencimento' => substr((string) $r->venc, 0, 10), 'valor' => round((float) $r->valor, 2), 'problemas' => $this->problemas($r), 'cliente_id' => (int) $r->Fornecedor,
        ])->all();
    }

    /** O titulo pronto para virar boleto. @throws CobrancaException se nao for elegivel. */
    public function titulo(int $n): object
    {
        $l = $this->base()->where('f.N', $n)->first();
        if (! $l) {
            throw new CobrancaException('O título não existe, não é a receber ou já foi baixado: só título a receber em aberto gera boleto.');
        }
        if (! $l->Fornecedor) {
            throw new CobrancaException('O título não tem cliente.');
        }

        return $l;
    }

    /** O titulo sem exigir que esteja em aberto (conferencia na liquidacao). */
    public function bruto(int $n): ?object
    {
        return DB::connection(BaseEmpresa::nome())->table('fluxo')->where('N', $n)->first();
    }

    /** O que impede o boleto de sair com os dados do cadastro do cliente (o "Ajustar" completa so para o boleto, sem mexer no cadastro). */
    public function problemas(object $l): array
    {
        $p = $this->pagador($l);
        $x = [];
        if (! $this->n->documento($l->Cnpj)) {
            $x[] = 'CPF/CNPJ inválido';
        }
        if (trim((string) $p['logradouro']) === '') {
            $x[] = 'Sem endereço';
        }
        if (trim((string) $p['numero']) === '') {
            $x[] = 'Sem número';
        }
        if (strlen((string) $p['cep']) !== 8) {
            $x[] = 'CEP inválido';
        }
        if (trim((string) $p['bairro']) === '') {
            $x[] = 'Sem bairro';
        }
        if (trim((string) $p['municipio']) === '' || strlen(trim((string) $p['uf'])) !== 2) {
            $x[] = 'Sem cidade/UF';
        }

        return $x;
    }

    /** Dados do pagador a partir do cadastro do cliente (nao altera o cadastro); $over troca campos so para este boleto. */
    public function pagador(object $l, array $over = []): array
    {
        [$logr, $num, $comp] = $this->n->endereco($l->Ender);

        return array_replace([
            'nome' => trim($l->Razao ?: $l->Nome), 'documento' => $this->n->digitos($l->Cnpj), 'logradouro' => $logr, 'numero' => $num, 'complemento' => $comp,
            'cep' => $this->n->digitos($l->Cep), 'bairro' => $l->Bairro, 'municipio' => $l->Mun, 'uf' => $l->Uf, 'email' => $l->Email, 'fone' => $l->Fone ?? '',
        ], array_filter($over, fn ($v) => $v !== null && $v !== ''));
    }
}
