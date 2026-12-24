<?php

namespace App\Http\Controllers\financeiro;

use App\Exceptions\ErroNegocio;
use App\Http\Controllers\Controller;
use App\Models\bancos;
use App\Models\ExtratoRegra;
use App\Models\fluxo;
use App\Services\Extrato\ConciliadorExtrato;
use App\Services\Extrato\LeitorExtrato;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Importar o extrato do banco (OFX ou PDF) na tela Saldo Bancário: ler, conciliar automaticamente o que já está no sistema
 * e lançar (tarifas, em geral) o que falta, sem sair da tela. O arquivo não é guardado: é lido na hora e só a análise volta.
 */
class ExtratoBancarioController extends Controller
{
    public function analisar(Request $request, LeitorExtrato $leitor, ConciliadorExtrato $conciliador): JsonResponse
    {
        $v = $request->validate([
            'CodBancoMov' => ['required', 'integer', 'min:1'],
            'arquivo' => ['required', 'file', 'max:8192'],
        ], ['arquivo.required' => 'Escolha o arquivo do extrato (OFX ou PDF).', 'arquivo.max' => 'O arquivo passa de 8 MB.']);

        return $this->executar(function () use ($v, $request, $leitor, $conciliador) {
            if (! bancos::where('Cod', $v['CodBancoMov'])->exists()) {
                throw new ErroNegocio('Banco não encontrado.');
            }

            $arq = $request->file('arquivo');
            $lido = $leitor->ler($arq->getRealPath(), $arq->getClientOriginalName());
            $a = $conciliador->analisar((int) $v['CodBancoMov'], $lido['linhas']);
            $this->anexarRegras($a['linhas']);

            return ['ok' => true, 'formato' => $lido['formato'], 'avisos' => $lido['avisos'], 'arquivo' => $arq->getClientOriginalName()] + $a;
        });
    }

    /** Para as linhas sem lançamento, traz a regra salva do mesmo histórico (conta, centro, pessoa e série usados antes). */
    private function anexarRegras(array &$linhas): void
    {
        $chaves = [];
        foreach ($linhas as $i => $l) {
            $linhas[$i]['regra'] = null;
            if ($l['situacao'] === 'sem_lancamento') {
                $k = ExtratoRegra::chave($l['descricao']);
                if ($k !== '') {
                    $chaves[$k] = true;
                }
            }
        }
        if (! $chaves) {
            return;
        }

        $regras = [];
        try {
            foreach (ExtratoRegra::whereIn('chave', array_keys($chaves))->get() as $r) {
                $regras[$r->chave.'|'.$r->sinal] = ['Desp' => (int) $r->Desp, 'CodCa' => (int) $r->CodCa, 'Fornecedor' => (int) $r->Fornecedor, 'CodSerie' => (int) $r->CodSerie, 'usos' => (int) $r->usos];
            }
        } catch (\Throwable $e) {
            // tabela extrato_regras ainda não existe nesta base (migration pendente): segue sem regras salvas
        }
        foreach ($linhas as $i => $l) {
            if ($l['situacao'] === 'sem_lancamento') {
                $linhas[$i]['regra'] = $regras[ExtratoRegra::chave($l['descricao']).'|'.ExtratoRegra::sinal($l['valor'])] ?? null;
            }
        }
    }

    /** Guarda (ou atualiza) a regra deste histórico para as próximas importações. */
    private function guardarRegra(string $historico, float $valor, array $v): void
    {
        $chave = ExtratoRegra::chave($historico);
        if ($chave === '') {
            return;
        }
        try {
            $r = ExtratoRegra::firstOrNew(['chave' => $chave, 'sinal' => ExtratoRegra::sinal($valor)]);
            $r->fill(['Desp' => $v['Desp'], 'CodCa' => $v['CodCa'], 'Fornecedor' => $v['Fornecedor'], 'CodSerie' => $v['CodSerie'],
                'exemplo' => mb_substr($historico, 0, 200), 'ultimo_uso' => now()]);
            $r->usos = (int) $r->usos + 1;
            $r->save();
        } catch (\Throwable $e) {
            // a regra é só um atalho: se a tabela não existir, o lançamento já feito não pode falhar por isso
        }
    }

    /** Concilia os pares (lançamento do sistema × data do extrato) que a pessoa confirmou. */
    public function conciliar(Request $request): JsonResponse
    {
        $v = $request->validate([
            'CodBancoMov' => ['required', 'integer', 'min:1'],
            'itens' => ['required', 'array', 'min:1', 'max:500'],
            'itens.*.n' => ['required', 'integer', 'min:1'],
            'itens.*.data' => ['bail', 'required', 'date_format:Y-m-d', $this->dataRazoavel()],
        ], ['itens.required' => 'Marque ao menos uma linha para conciliar.']);

        return $this->executar(function () use ($v) {
            $conciliados = [];
            $ignorados = [];

            foreach ($v['itens'] as $i) {
                $f = fluxo::find((int) $i['n']);
                if (! $f) {
                    $ignorados[] = ['n' => (int) $i['n'], 'motivo' => 'lançamento não encontrado'];
                } elseif ((int) $f->CodBancoMov !== (int) $v['CodBancoMov'] || $f->DataPagto === null) {
                    $ignorados[] = ['n' => (int) $i['n'], 'motivo' => 'não é uma baixa deste banco'];
                } elseif ($f->DataConc) {
                    $ignorados[] = ['n' => (int) $i['n'], 'motivo' => 'já estava conciliado'];
                } else {
                    $f->DataConc = $i['data'];
                    $f->save();
                    $conciliados[] = (int) $i['n'];
                }
            }

            return ['ok' => true, 'conciliados' => $conciliados, 'ignorados' => $ignorados,
                'mensagem' => count($conciliados).' lançamento(s) conciliado(s)'.($ignorados ? ' e '.count($ignorados).' ignorado(s).' : '.')];
        });
    }

    /** Lança uma linha do extrato que não existe no sistema (tarifa, rendimento...) já baixada no banco e conciliada. */
    public function lancar(Request $request): JsonResponse
    {
        $v = $request->validate([
            'CodBancoMov' => ['required', 'integer', 'min:1'],
            'data' => ['bail', 'required', 'date_format:Y-m-d', $this->dataRazoavel()],
            'valor' => ['required', 'numeric', 'not_in:0', 'between:-999999999,999999999'],
            'descricao' => ['nullable', 'string', 'max:200'],
            'doc' => ['nullable', 'string', 'max:30'],
            'historico' => ['nullable', 'string', 'max:200'],
            'Desp' => ['required', 'integer', 'min:1'],
            'CodCa' => ['required', 'integer', 'min:1'],
            'Fornecedor' => ['required', 'integer', 'min:1'],
            'CodSerie' => ['required', 'integer', 'min:1'],
        ], ['Desp.required' => 'Informe a conta.', 'CodCa.required' => 'Informe o centro de custo.', 'Fornecedor.required' => 'Informe a pessoa.', 'CodSerie.required' => 'Informe a série.']);

        return $this->executar(function () use ($v) {
            $debito = (float) $v['valor'] < 0;
            $tipo = $debito ? 'DÉBITO' : 'CRÉDITO';
            $abs = abs((float) $v['valor']);
            $sinal = $debito ? -1 : 1;
            $desc = trim(preg_replace('/\s+/u', ' ', (string) ($v['descricao'] ?? '')));
            $nf = (string) (int) str_replace('-', '', $v['data']);   // aaaammdd, como nota do lançamento

            // mesmo desenho do lançamento "à vista" da tela Financeiro: tudo na data, baixado e conciliado no banco
            $f = new fluxo([
                'Tipo' => $tipo, 'NF' => $nf, 'CodSerie' => $v['CodSerie'], 'Dpl' => $this->proximaDuplicata($v['CodSerie'], $nf, $tipo),
                'Lanc' => 'CONTA', 'Doc' => mb_substr(trim((string) ($v['doc'] ?? '')), 0, 15),
                'Fornecedor' => $v['Fornecedor'], 'CodCa' => $v['CodCa'], 'Desp' => $v['Desp'],
                'Valor' => $abs * $sinal, 'ValorVenc' => $abs * $sinal, 'ValorPagto' => $abs * $sinal,
                'DataCom' => $v['data'], 'DataVenc' => $v['data'], 'DataVencBaixa' => $v['data'], 'DataPagto' => $v['data'], 'DataConc' => $v['data'],
                'Obs' => $desc === '' ? null : mb_substr($desc, 0, 200), 'CodBancoMov' => $v['CodBancoMov'],
            ]);
            $f->save();

            $this->guardarRegra((string) ($v['historico'] ?? $desc), (float) $v['valor'], $v);

            return ['ok' => true, 'n' => (int) $f->N, 'conciliado' => true, 'mensagem' => 'Lançamento criado e conciliado.'];
        });
    }

    /** Duplicata livre para a nota: "nf" se estiver livre, senão "nf/02", "nf/03"... */
    private function proximaDuplicata(int $serie, string $nf, string $tipo): string
    {
        $usadas = fluxo::where('Tipo', $tipo)->where('CodSerie', $serie)->where('NF', $nf)->pluck('Dpl')->map(function ($d) {
            return (string) $d;
        })->all();

        if (! in_array($nf, $usadas, true)) {
            return $nf;
        }
        for ($i = 2; $i < 1000; $i++) {
            $cand = $nf.'/'.sprintf('%02d', $i);
            if (! in_array($cand, $usadas, true)) {
                return $cand;
            }
        }

        throw new ErroNegocio('Não foi possível numerar a duplicata deste lançamento.');
    }

    private function executar(Closure $acao): JsonResponse
    {
        try {
            return response()->json($acao());
        } catch (ErroNegocio $e) {
            return response()->json(['ok' => false, 'mensagem' => $e->getMessage()], $e->status());
        }
    }

    private function dataRazoavel(): Closure
    {
        return function ($atributo, $valor, $falhar) {
            $ano = (int) substr((string) $valor, 0, 4);
            if ($ano < 1990 || $ano > 2100) {
                $falhar('A data informada está fora do intervalo aceito (1990 a 2100).');
            }
        };
    }
}
