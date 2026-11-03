<?php

namespace App\Services\Permuta;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Gestao de Permutas: edicao do bem, titulacao, documentos, venda com geracao de parcelas no financeiro,
 * cancelamento e encerramento. Todas as falhas de regra saem como PermutaException (lista de mensagens).
 *
 * fluxo e permutas sao MyISAM (sem rollback): a transacao cobre as tabelas InnoDB novas e tudo que vai
 * para MyISAM e registrado em $desfazer, que e executado em ordem inversa se qualquer etapa falhar.
 */
class PermutaService
{
    const SITUACOES = ['Pendente de recebimento', 'Recebido', 'Em regularização', 'Disponível para venda', 'Em negociação', 'Vendido', 'Encerrado', 'Cancelado'];
    /** Unicas que o usuario pode escolher na tela; Vendido/Encerrado so por venda/recebimento e Cancelado nao e manual. */
    const SITUACOES_MANUAIS = ['Pendente de recebimento', 'Recebido', 'Em regularização', 'Disponível para venda', 'Em negociação'];
    const SITUACOES_FINAIS = ['Vendido', 'Encerrado', 'Cancelado'];
    /** 'Disponível' e o valor legado gravado pelo cadastro antigo. */
    const LIBERADAS = ['Disponível para venda', 'Em negociação', 'Disponível'];
    const TIPOS_BEM = ['Sala Comercial', 'Imóvel comercial', 'Imóvel residencial', 'Terreno', 'Veículo', 'Máquina/Equipamento', 'Outro'];
    const SITUACOES_TITULACAO = ['Não iniciada', 'Documentos pendentes', 'Em conferência', 'Em transferência', 'Registrada', 'Dispensada'];
    const TIPOS_DOCUMENTO = ['Matrícula', 'Escritura', 'Registro', 'ITBI', 'Certidão', 'Contrato', 'Comprovante', 'Procuração', 'Outro'];
    const FORMAS_PAGAMENTO = ['Boleto bancário', 'PIX', 'Transferência', 'Cheque', 'Dinheiro'];
    const MAX_PARCELAS = 99;

    const CAMPOS_TITULACAO_TEXTO = ['proprietario_atual', 'matricula', 'livro', 'folha', 'inscricao_imobiliaria', 'protocolo', 'observacoes_documentais'];
    const CAMPOS_TITULACAO_DATA = ['data_escritura', 'data_registro', 'data_transferencia'];
    const CAMPOS_TITULACAO_VALOR = ['valor_escritura', 'itbi', 'custo_escritura', 'custo_registro', 'outros_custos'];

    private function db()
    {
        return DB::connection(session('base'));
    }

    private function usuario()
    {
        return Auth::user()->usuario ?? null;
    }

    private function centavos($v): int
    {
        return (int) round(((float) $v) * 100);
    }

    private function dataValida($v): bool
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return false;
        }
        [$a, $m, $d] = array_map('intval', explode('-', $v));
        return checkdate($m, $d, $a);
    }

    public function registrar(int $permutaId, string $acao, $anterior = null, $novo = null): int
    {
        return (int) $this->db()->table('permuta_historicos')->insertGetId([
            'permuta_id'       => $permutaId,
            'acao'             => $acao,
            'dados_anteriores' => $anterior === null ? null : json_encode($anterior, JSON_UNESCAPED_UNICODE),
            'dados_novos'      => $novo === null ? null : json_encode($novo, JSON_UNESCAPED_UNICODE),
            'usuario'          => $this->usuario(),
        ]);
    }

    private function permuta(int $id, bool $lock = false)
    {
        $q = $this->db()->table('permutas')->where('id', $id);
        $p = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$p) {
            throw new PermutaException('Permuta não encontrada.', 404);
        }
        return $p;
    }

    /** Garante a linha 1:1 de permuta_dados (e a devolve). */
    private function dadosAdicionais(int $permutaId, bool $lock = false)
    {
        $db = $this->db();
        if (!$db->table('permuta_dados')->where('permuta_id', $permutaId)->exists()) {
            try {
                $db->table('permuta_dados')->insert(['permuta_id' => $permutaId, 'created_at' => now(), 'updated_at' => now()]);
            } catch (\Throwable $e) {
                // outra requisicao criou ao mesmo tempo (unique permuta_id)
            }
        }
        $q = $db->table('permuta_dados')->where('permuta_id', $permutaId);
        return $lock ? $q->lockForUpdate()->first() : $q->first();
    }

    private function vendaVigente(int $permutaId, bool $lock = false)
    {
        $q = $this->db()->table('permuta_vendas')->where('permuta_id', $permutaId)->where('status', '<>', 'CANCELADA')->orderByDesc('id');
        return $lock ? $q->lockForUpdate()->first() : $q->first();
    }

    private function custos($permuta, $dados): array
    {
        $documentais = round((float) $dados->itbi + (float) $dados->custo_escritura + (float) $dados->custo_registro, 2);
        $outros = round((float) $dados->outros_custos, 2);
        $original = round((float) $permuta->valor, 2);
        return [
            'valor_original'   => $original,
            'valor_atual'      => round((float) ($permuta->valor_atual ?? $original), 2),
            'custo_documental' => $documentais,
            'outros_custos'    => $outros,
            'custo_total'      => round($original + $documentais + $outros, 2),
        ];
    }

    /* ----------------------------------------------------------------- leitura */

    public function indicadores(): array
    {
        $r = $this->db()->table('permutas')->where('situacao', '<>', 'Cancelado')
            ->selectRaw("COUNT(*) qtd, COALESCE(SUM(valor),0) entrada, COALESCE(SUM(COALESCE(valor_atual, valor)),0) atual,
                COALESCE(SUM(situacao = 'Em regularização'),0) regularizacao,
                COALESCE(SUM(situacao IN ('Disponível para venda','Disponível')),0) disponiveis")->first();
        return [
            'bens' => (int) $r->qtd, 'entrada' => (float) $r->entrada, 'atual' => (float) $r->atual,
            'regularizacao' => (int) $r->regularizacao, 'disponiveis' => (int) $r->disponiveis,
        ];
    }

    public function detalhe(int $id): array
    {
        $db = $this->db();
        $this->sincronizarEncerramento($id);
        $p = $this->permuta($id);
        $dados = $this->dadosAdicionais($id);

        $origem = [
            'cliente'       => $p->cod_cliente ? $db->table('cli')->where('Cod', $p->cod_cliente)->value('Razao') : null,
            'cod_cliente'   => $p->cod_cliente,
            'empreendimento' => $p->centro_custo ? $db->table('ca')->where('Cod', $p->centro_custo)->value('Ca') : null,
            'reserva'       => $p->id_reserva,
            'nf'            => $p->nf,
            'contrato'      => $p->centro_custo ? $db->table('ca')->where('Cod', $p->centro_custo)->value('contrato_id') : null,
            'fluxo_entrada' => $this->fluxoOrigem($p->fluxo_entrada_id),
            'fluxo_saida'   => $this->fluxoOrigem($p->fluxo_saida_id),
            'conta_entrada' => $p->conta_entrada ? $db->table('conta')->where('Cod', $p->conta_entrada)->value('Conta') : null,
            'conta_saida'   => $p->conta_saida ? $db->table('conta')->where('Cod', $p->conta_saida)->value('Conta') : null,
        ];

        $documentos = $db->table('permuta_documentos')->where('permuta_id', $id)->orderByDesc('id')->get(['id', 'tipo', 'nome', 'observacao', 'usuario', 'created_at']);
        $historico = $db->table('permuta_historicos')->where('permuta_id', $id)->orderByDesc('id')->get(['id', 'acao', 'dados_novos', 'usuario', 'created_at']);

        $venda = $this->vendaVigente($id);
        $vendaInfo = null;
        if ($venda) {
            $vendaInfo = (array) $venda;
            $vendaInfo['comprador'] = $db->table('cli')->where('Cod', $venda->comprador_id)->value('Razao');
            $vendaInfo['conta'] = $db->table('conta')->where('Cod', $venda->conta_id)->value('Conta');
            $vendaInfo['centro_custo'] = $db->table('ca')->where('Cod', $venda->centro_custo_id)->value('Ca');
            $vendaInfo['parcelas'] = $this->parcelasComSituacao((int) $venda->id);
            $vendaInfo['pode_cancelar'] = $venda->status === 'ATIVA' && !$this->impedimentosCancelamento($vendaInfo['parcelas']);
        }

        return [
            'permuta'      => $p,
            'titulacao'    => $dados,
            'origem'       => $origem,
            'documentos'   => $documentos,
            'historico'    => $historico,
            'venda'        => $vendaInfo,
            'custos'       => $this->custos($p, $dados),
            'pode_vender'  => in_array($p->situacao, self::LIBERADAS, true) && !$venda,
            'situacao_travada' => in_array($p->situacao, self::SITUACOES_FINAIS, true),
            'opcoes'       => [
                'situacoes' => self::SITUACOES_MANUAIS, 'tipos_bem' => self::TIPOS_BEM, 'titulacao' => self::SITUACOES_TITULACAO,
                'documentos' => self::TIPOS_DOCUMENTO, 'formas' => self::FORMAS_PAGAMENTO,
            ],
        ];
    }

    private function fluxoOrigem($fluxoId): ?string
    {
        if (!$fluxoId) {
            return null;
        }
        $tipo = $this->db()->table('fluxo')->where('N', $fluxoId)->value('Tipo');
        return '#' . $fluxoId . ($tipo ? ' · ' . $tipo : '');
    }

    /** Parcelas da venda + o que o fluxo diz sobre cada uma (recebida, conciliada, movimento bancario). */
    private function parcelasComSituacao(int $vendaId): array
    {
        $db = $this->db();
        $parcelas = $db->table('permuta_venda_parcelas')->where('venda_id', $vendaId)->orderBy('numero')->get();
        $saida = [];
        foreach ($parcelas as $p) {
            $f = $p->fluxo_id ? $db->table('fluxo')->where('N', $p->fluxo_id)->first(['N', 'Valor', 'DataPagto', 'ValorPagto', 'DataConc', 'CodBancoMov']) : null;
            $pago = $f && ($f->DataPagto !== null || ($f->ValorPagto !== null && abs((float) $f->ValorPagto) > 0.00001));
            $integral = $pago && $f->ValorPagto !== null && $this->centavos(abs($f->ValorPagto)) >= $this->centavos(abs($f->Valor));
            $saida[] = [
                'id' => $p->id, 'numero' => $p->numero, 'vencimento' => $p->vencimento, 'valor' => (float) $p->valor,
                'fluxo_id' => $p->fluxo_id, 'status' => $p->status,
                'paga' => (bool) $pago, 'integral' => (bool) $integral,
                'conciliada' => (bool) ($f && $f->DataConc !== null),
                'movimento_bancario' => (bool) ($f && $f->CodBancoMov !== null),
                'existe' => (bool) $f,
            ];
        }
        return $saida;
    }

    private function impedimentosCancelamento(array $parcelas): array
    {
        $erros = [];
        foreach ($parcelas as $p) {
            $n = str_pad((string) $p['numero'], 3, '0', STR_PAD_LEFT);
            if ($p['paga']) {
                $erros[] = "Parcela $n: lançamento #{$p['fluxo_id']} já recebido/baixado.";
            }
            if ($p['conciliada']) {
                $erros[] = "Parcela $n: lançamento #{$p['fluxo_id']} conciliado.";
            }
            if ($p['movimento_bancario']) {
                $erros[] = "Parcela $n: lançamento #{$p['fluxo_id']} vinculado a movimento bancário.";
            }
        }
        return $erros;
    }

    /* ------------------------------------------------------------ dados gerais */

    public function criar(array $in): array
    {
        $db = $this->db();
        $erros = [];
        $descricao = trim((string) ($in['descricao'] ?? ''));
        if ($descricao === '') {
            $erros[] = 'Informe a descrição do bem.';
        }
        if (!in_array($in['tipo_bem'] ?? '', self::TIPOS_BEM, true)) {
            $erros[] = 'Selecione o tipo do bem.';
        }
        $situacao = $in['situacao'] ?? 'Pendente de recebimento';
        if (!in_array($situacao, self::SITUACOES_MANUAIS, true)) {
            $erros[] = 'Situação inválida para um novo bem.';
        }
        $valor = $in['valor'] ?? null;
        if (!is_numeric($valor) || (float) $valor < 0) {
            $erros[] = 'Informe o valor de entrada do bem.';
        }
        $recebimento = $in['data_entrega'] ?? null;
        if ($recebimento && !$this->dataValida($recebimento)) {
            $erros[] = 'Data de recebimento inválida.';
        }
        $cliente = $in['cod_cliente'] ?? null;
        if ($cliente && !$db->table('cli')->where('Cod', $cliente)->exists()) {
            $erros[] = 'Cliente original não encontrado.';
        }
        if ($erros) {
            throw new PermutaException($erros);
        }

        $valor = round((float) $valor, 2);
        $id = (int) $db->table('permutas')->insertGetId([
            'cod_cliente' => $cliente ?: null, 'data_permuta' => $recebimento ?: date('Y-m-d'), 'valor' => $valor,
            'tipo_bem' => $in['tipo_bem'], 'descricao' => mb_substr($descricao, 0, 255),
            'identificacao' => mb_substr(trim((string) ($in['identificacao'] ?? '')), 0, 120) ?: null,
            'data_entrega' => $recebimento ?: null, 'situacao' => $situacao,
            'valor_atual' => isset($in['valor_atual']) && is_numeric($in['valor_atual']) ? round((float) $in['valor_atual'], 2) : $valor,
            'observacoes' => trim((string) ($in['observacoes'] ?? '')) ?: null, 'usuario' => $this->usuario(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $codigo = 'PMT-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
        $db->table('permutas')->where('id', $id)->update(['codigo' => $codigo]);
        $this->registrar($id, 'CADASTRO MANUAL', null, ['codigo' => $codigo, 'valor' => $valor, 'situacao' => $situacao]);
        $this->dadosAdicionais($id);

        return ['id' => $id, 'codigo' => $codigo];
    }

    public function atualizar(int $id, array $in): void
    {
        $db = $this->db();
        $p = $this->permuta($id);
        $erros = [];

        $descricao = trim((string) ($in['descricao'] ?? ''));
        if ($descricao === '') {
            $erros[] = 'Informe a descrição do bem.';
        }
        $tipo = $in['tipo_bem'] ?? '';
        if ($tipo !== $p->tipo_bem && !in_array($tipo, self::TIPOS_BEM, true)) {
            $erros[] = 'Tipo do bem inválido.';
        }
        $situacao = $in['situacao'] ?? $p->situacao;
        if ($situacao !== $p->situacao) {
            if (in_array($p->situacao, self::SITUACOES_FINAIS, true)) {
                $erros[] = 'A situação "' . $p->situacao . '" não pode ser alterada manualmente.';
            } elseif (!in_array($situacao, self::SITUACOES_MANUAIS, true)) {
                $erros[] = in_array($situacao, ['Vendido', 'Encerrado'], true)
                    ? 'A situação "' . $situacao . '" só é definida ao concluir a venda e gerar o financeiro.'
                    : 'Situação inválida.';
            }
        }
        $valorAtual = $in['valor_atual'] ?? null;
        if (!is_numeric($valorAtual) || (float) $valorAtual < 0) {
            $erros[] = 'Valor atual inválido.';
        }
        $recebimento = $in['data_entrega'] ?? null;
        if ($recebimento && !$this->dataValida($recebimento)) {
            $erros[] = 'Data de recebimento inválida.';
        }
        if ($erros) {
            throw new PermutaException($erros);
        }

        $novo = [
            'tipo_bem' => $tipo, 'situacao' => $situacao, 'descricao' => mb_substr($descricao, 0, 255),
            'identificacao' => mb_substr(trim((string) ($in['identificacao'] ?? '')), 0, 120) ?: null,
            'data_entrega' => $recebimento ?: null, 'valor_atual' => round((float) $valorAtual, 2),
            'observacoes' => trim((string) ($in['observacoes'] ?? '')) ?: null,
        ];
        $antes = array_intersect_key((array) $p, $novo);
        $mudou = array_filter($novo, function ($v, $k) use ($antes) {
            return (string) ($antes[$k] ?? '') !== (string) ($v ?? '');
        }, ARRAY_FILTER_USE_BOTH);
        if (!$mudou) {
            return;
        }

        $db->table('permutas')->where('id', $id)->update($novo + ['updated_at' => now()]);
        $this->registrar($id, 'ATUALIZAÇÃO', array_intersect_key($antes, $mudou), $mudou);
        if (isset($mudou['situacao'])) {
            $this->registrar($id, 'ALTERAÇÃO DE SITUAÇÃO', ['situacao' => $p->situacao], ['situacao' => $situacao]);
            if ($situacao === 'Recebido') {
                $this->registrar($id, 'RECEBIMENTO', null, ['data_recebimento' => $novo['data_entrega']]);
            }
        }
    }

    /* --------------------------------------------------------------- titulacao */

    public function salvarTitulacao(int $id, array $in): void
    {
        $db = $this->db();
        $p = $this->permuta($id);
        $erros = [];

        $sit = $in['situacao_titulacao'] ?? '';
        if (!in_array($sit, self::SITUACOES_TITULACAO, true)) {
            $erros[] = 'Situação da titulação inválida.';
        }
        $doc = preg_replace('/\D/', '', (string) ($in['cpf_cnpj'] ?? ''));
        if ($doc !== '' && !in_array(strlen($doc), [11, 14], true)) {
            $erros[] = 'CPF/CNPJ do proprietário deve ter 11 ou 14 dígitos.';
        }
        $novo = ['situacao_titulacao' => $sit, 'cpf_cnpj' => $doc !== '' ? $doc : null];
        foreach (self::CAMPOS_TITULACAO_TEXTO as $c) {
            $novo[$c] = trim((string) ($in[$c] ?? '')) ?: null;
        }
        foreach (self::CAMPOS_TITULACAO_DATA as $c) {
            $v = $in[$c] ?? null;
            if ($v && !$this->dataValida($v)) {
                $erros[] = 'Data inválida em ' . str_replace('_', ' ', $c) . '.';
            }
            $novo[$c] = $v ?: null;
        }
        foreach (self::CAMPOS_TITULACAO_VALOR as $c) {
            $v = $in[$c] ?? 0;
            $v = ($v === '' || $v === null) ? 0 : $v;
            if (!is_numeric($v) || (float) $v < 0) {
                $erros[] = 'Valor inválido em ' . str_replace('_', ' ', $c) . '.';
            }
            $novo[$c] = round((float) $v, 2);
        }
        $cartorio = trim((string) ($in['cartorio'] ?? '')) ?: null;
        if ($erros) {
            throw new PermutaException($erros);
        }

        $dados = $this->dadosAdicionais($id);
        $antes = array_intersect_key((array) $dados, $novo) + ['cartorio' => $p->cartorio];
        $novoComCartorio = $novo + ['cartorio' => $cartorio];
        $mudou = array_filter($novoComCartorio, function ($v, $k) use ($antes) {
            return (string) ($antes[$k] ?? '') !== (string) ($v ?? '');
        }, ARRAY_FILTER_USE_BOTH);
        if (!$mudou) {
            return;
        }

        $db->table('permuta_dados')->where('permuta_id', $id)->update($novo + ['updated_at' => now()]);
        $db->table('permutas')->where('id', $id)->update(['cartorio' => $cartorio, 'updated_at' => now()]);
        $this->registrar($id, 'ALTERAÇÃO DE TITULAÇÃO', array_intersect_key($antes, $mudou), $mudou);
    }

    /* -------------------------------------------------------------- documentos */

    public function anexarDocumento(int $id, UploadedFile $arquivo, string $tipo, ?string $observacao): int
    {
        $this->permuta($id);
        if (!in_array($tipo, self::TIPOS_DOCUMENTO, true)) {
            throw new PermutaException('Selecione o tipo do documento.');
        }
        if (!$arquivo->isValid()) {
            throw new PermutaException('O arquivo não foi enviado corretamente.');
        }
        $ext = strtolower($arquivo->getClientOriginalExtension());
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx'], true)) {
            throw new PermutaException('Formato não permitido. Use PDF, imagem, Word ou Excel.');
        }
        if ($arquivo->getSize() > 10 * 1024 * 1024) {
            throw new PermutaException('O arquivo excede 10 MB.');
        }

        $nome = mb_substr($arquivo->getClientOriginalName(), 0, 255);
        $caminho = $arquivo->storeAs('permutas/' . session('base') . '/' . $id, bin2hex(random_bytes(10)) . '.' . $ext, 'local');
        try {
            $docId = (int) $this->db()->table('permuta_documentos')->insertGetId([
                'permuta_id' => $id, 'tipo' => $tipo, 'nome' => $nome, 'caminho' => $caminho,
                'observacao' => mb_substr(trim((string) $observacao), 0, 255) ?: null, 'usuario' => $this->usuario(),
            ]);
            $this->registrar($id, 'DOCUMENTO ANEXADO', null, ['tipo' => $tipo, 'nome' => $nome]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($caminho);
            throw $e;
        }
        return $docId;
    }

    public function documento(int $id, int $docId)
    {
        $d = $this->db()->table('permuta_documentos')->where('permuta_id', $id)->where('id', $docId)->first();
        if (!$d || !Storage::disk('local')->exists($d->caminho)) {
            throw new PermutaException('Documento não encontrado.', 404);
        }
        return $d;
    }

    public function removerDocumento(int $id, int $docId): void
    {
        $p = $this->permuta($id);
        $d = $this->documento($id, $docId);

        $impedimentos = [];
        if (in_array($p->situacao, ['Vendido', 'Encerrado'], true) || $this->vendaVigente($id)) {
            $impedimentos[] = 'O bem já foi vendido: os documentos fazem parte do histórico da venda.';
        }
        $titulacao = $this->dadosAdicionais($id)->situacao_titulacao;
        if ($titulacao === 'Registrada' && in_array($d->tipo, ['Matrícula', 'Escritura', 'Registro'], true)) {
            $impedimentos[] = 'A titulação está Registrada e este documento (' . $d->tipo . ') a comprova. Altere a situação da titulação antes de removê-lo.';
        }
        if ($impedimentos) {
            throw new PermutaException($impedimentos);
        }

        $this->db()->table('permuta_documentos')->where('id', $docId)->delete();
        Storage::disk('local')->delete($d->caminho);
        $this->registrar($id, 'DOCUMENTO REMOVIDO', ['tipo' => $d->tipo, 'nome' => $d->nome], null);
    }

    /* ------------------------------------------------------------------- venda */

    /**
     * Valida a venda sem gravar nada. Devolve ['erros' => [], 'resumo' => [...]] ; a conferencia da tela e a
     * confirmacao usam esta mesma funcao (a confirmacao a repete dentro da transacao).
     */
    public function conferirVenda(int $id, array $in, bool $dentroTransacao = false): array
    {
        $db = $this->db();
        $erros = [];
        $p = $this->permuta($id, $dentroTransacao);
        $dados = $this->dadosAdicionais($id);

        if (in_array($p->situacao, self::SITUACOES_FINAIS, true)) {
            $erros[] = 'A permuta está ' . mb_strtolower($p->situacao) . ' e não pode receber nova venda.';
        } elseif (!in_array($p->situacao, self::LIBERADAS, true)) {
            $erros[] = 'A permuta ainda não está liberada para comercialização (situação atual: ' . $p->situacao . ').';
        }
        if ($this->vendaVigente($id)) {
            $erros[] = 'Já existe uma venda ativa para esta permuta.';
        }

        $comprador = !empty($in['comprador_id']) ? $db->table('cli')->where('Cod', $in['comprador_id'])->first(['Cod', 'Razao']) : null;
        if (!$comprador) {
            $erros[] = 'Selecione o comprador.';
        }
        $conta = !empty($in['conta_id']) ? $db->table('conta')->where('Cod', $in['conta_id'])->first(['Cod', 'Conta']) : null;
        if (!$conta) {
            $erros[] = 'Selecione a conta de receita.';
        }
        $centro = !empty($in['centro_custo_id']) ? $db->table('ca')->where('Cod', $in['centro_custo_id'])->first(['Cod', 'Ca']) : null;
        if (!$centro) {
            $erros[] = 'Selecione o centro de custo.';
        }
        if (!empty($in['serie_id']) && !$db->table('serie')->where('Cod', $in['serie_id'])->exists()) {
            $erros[] = 'Série não encontrada.';
        }
        if (empty($in['forma_pagamento']) || !in_array($in['forma_pagamento'], self::FORMAS_PAGAMENTO, true)) {
            $erros[] = 'Selecione a forma de pagamento.';
        }
        $dataVenda = $in['data_venda'] ?? null;
        if (!$this->dataValida($dataVenda)) {
            $erros[] = 'Informe a data da venda.';
        }
        $valorVenda = $in['valor_venda'] ?? null;
        if (!is_numeric($valorVenda) || $this->centavos($valorVenda) <= 0) {
            $erros[] = 'Informe o valor da venda.';
            $valorVenda = 0;
        }
        if (trim((string) ($in['documento'] ?? '')) === '') {
            $erros[] = 'Informe o documento ou contrato da venda.';
        }

        $parcelas = [];
        $somaCent = 0;
        $lista = is_array($in['parcelas'] ?? null) ? array_values($in['parcelas']) : [];
        if (!$lista) {
            $erros[] = 'Informe ao menos uma parcela.';
        } elseif (count($lista) > self::MAX_PARCELAS) {
            $erros[] = 'O máximo é de ' . self::MAX_PARCELAS . ' parcelas.';
        }
        foreach ($lista as $i => $par) {
            $n = $i + 1;
            $venc = $par['vencimento'] ?? null;
            $val = $par['valor'] ?? null;
            if (!$this->dataValida($venc)) {
                $erros[] = "Parcela $n: vencimento inválido.";
            }
            if (!is_numeric($val) || $this->centavos($val) <= 0) {
                $erros[] = "Parcela $n: valor inválido.";
                continue;
            }
            $somaCent += $this->centavos($val);
            $parcelas[] = ['numero' => $n, 'vencimento' => $venc, 'valor' => round((float) $val, 2)];
        }
        if ($lista && $somaCent !== $this->centavos($valorVenda)) {
            $erros[] = 'A soma das parcelas (R$ ' . number_format($somaCent / 100, 2, ',', '.') . ') deve ser exatamente igual ao valor da venda (R$ '
                . number_format($this->centavos($valorVenda) / 100, 2, ',', '.') . ').';
        }

        $custos = $this->custos($p, $dados);
        $resumo = $custos + [
            'permuta' => $p->codigo, 'bem' => $p->descricao, 'comprador' => $comprador->Razao ?? null,
            'valor_venda' => round((float) $valorVenda, 2), 'resultado' => round((float) $valorVenda - $custos['custo_total'], 2),
            'conta' => $conta ? $conta->Cod . ' - ' . $conta->Conta : null, 'centro_custo' => $centro ? $centro->Cod . ' - ' . $centro->Ca : null,
            'qtd_parcelas' => count($parcelas), 'vencimentos' => array_column($parcelas, 'vencimento'),
            'total_financeiro' => round($somaCent / 100, 2),
        ];

        return ['erros' => $erros, 'resumo' => $resumo, 'parcelas' => $parcelas, 'p' => $p, 'comprador' => $comprador];
    }

    public function gerarVenda(int $id, array $in): array
    {
        $db = $this->db();
        // falha de regra antes de abrir transacao/travar linhas
        $pre = $this->conferirVenda($id, $in);
        if ($pre['erros']) {
            throw new PermutaException($pre['erros']);
        }

        $desfazer = [];
        try {
            $db->beginTransaction();
            $this->dadosAdicionais($id, true);          // trava: duas vendas simultaneas se enfileiram aqui
            $conf = $this->conferirVenda($id, $in, true);
            if ($conf['erros']) {
                throw new PermutaException($conf['erros']);
            }
            $p = $conf['p'];
            $r = $conf['resumo'];

            $historicoIni = $this->registrar($id, 'VENDA INICIADA', null, ['comprador' => $in['comprador_id'], 'valor_venda' => $r['valor_venda']]);
            $desfazer[] = function () use ($db, $historicoIni) { $db->table('permuta_historicos')->where('id', $historicoIni)->delete(); };

            $vendaId = (int) $db->table('permuta_vendas')->insertGetId([
                'permuta_id' => $id, 'comprador_id' => (int) $in['comprador_id'], 'data_venda' => $in['data_venda'],
                'valor_venda' => $r['valor_venda'], 'documento' => mb_substr(trim($in['documento']), 0, 60),
                'conta_id' => (int) $in['conta_id'], 'centro_custo_id' => (int) $in['centro_custo_id'],
                'serie_id' => !empty($in['serie_id']) ? (int) $in['serie_id'] : null, 'forma_pagamento' => $in['forma_pagamento'],
                'observacoes' => trim((string) ($in['observacoes'] ?? '')) ?: null,
                'valor_original' => $r['valor_original'], 'valor_atual' => $r['valor_atual'],
                'custo_documental' => $r['custo_documental'], 'outros_custos' => $r['outros_custos'], 'custo_total' => $r['custo_total'],
                'resultado' => $r['resultado'], 'qtd_parcelas' => $r['qtd_parcelas'], 'status' => 'ATIVA', 'permuta_ativa_id' => $id,
                'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            $fluxoIds = [];
            foreach ($conf['parcelas'] as $par) {
                $fluxoId = (int) $db->table('fluxo')->insertGetId([
                    'Dpl' => substr($p->codigo, 0, 10) . '/' . str_pad((string) $par['numero'], 2, '0', STR_PAD_LEFT),
                    'Fornecedor' => (int) $in['comprador_id'], 'Desp' => (int) $in['conta_id'], 'Valor' => $par['valor'],
                    'DataCom' => $in['data_venda'], 'DataVenc' => $par['vencimento'], 'DataVencBaixa' => $par['vencimento'], 'ValorVenc' => $par['valor'],
                    'CodCa' => (int) $in['centro_custo_id'], 'Obs' => 'Venda do bem recebido em permuta', 'Lanc' => 'PMT-V', 'Tipo' => 'CRÉDITO',
                    'CodSerie' => !empty($in['serie_id']) ? (int) $in['serie_id'] : null, 'Doc' => $p->codigo,
                ]);
                $fluxoIds[] = $fluxoId;
                $desfazer[] = function () use ($db, $fluxoId) { $db->table('fluxo')->where('N', $fluxoId)->delete(); };

                $db->table('permuta_venda_parcelas')->insert([
                    'venda_id' => $vendaId, 'permuta_id' => $id, 'comprador_id' => (int) $in['comprador_id'], 'numero' => $par['numero'],
                    'vencimento' => $par['vencimento'], 'valor' => $par['valor'], 'fluxo_id' => $fluxoId, 'status' => 'ABERTA',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $db->table('permutas')->where('id', $id)->update(['situacao' => 'Vendido', 'updated_at' => now()]);
            $situacaoAnterior = $p->situacao;
            $desfazer[] = function () use ($db, $id, $situacaoAnterior) { $db->table('permutas')->where('id', $id)->update(['situacao' => $situacaoAnterior]); };

            foreach ([
                ['ALTERAÇÃO DE SITUAÇÃO', ['situacao' => $situacaoAnterior], ['situacao' => 'Vendido']],
                ['FINANCEIRO GERADO', null, ['venda_id' => $vendaId, 'lancamentos' => $fluxoIds, 'lanc' => 'PMT-V']],
                ['VENDA CONCLUÍDA', null, ['venda_id' => $vendaId, 'valor_venda' => $r['valor_venda'], 'resultado' => $r['resultado']]],
            ] as [$acao, $ant, $novo]) {
                $hid = $this->registrar($id, $acao, $ant, $novo);
                $desfazer[] = function () use ($db, $hid) { $db->table('permuta_historicos')->where('id', $hid)->delete(); };
            }

            $db->commit();
        } catch (\Throwable $e) {
            try {
                $db->rollBack();
            } catch (\Throwable $ignorar) {
            }
            foreach (array_reverse($desfazer) as $f) {
                try {
                    $f();
                } catch (\Throwable $ignorar) {
                }
            }
            if ($e instanceof PermutaException) {
                throw $e;
            }
            report($e);
            throw new PermutaException('Não foi possível concluir a venda; nada foi gravado. Tente novamente.', 500);
        }

        return ['venda_id' => $vendaId, 'lancamentos' => $fluxoIds, 'resultado' => $r['resultado']];
    }

    public function cancelarVenda(int $id, string $justificativa): void
    {
        $db = $this->db();
        $justificativa = trim($justificativa);
        if (mb_strlen($justificativa) < 10) {
            throw new PermutaException('Informe a justificativa do cancelamento (mínimo de 10 caracteres).');
        }
        $this->permuta($id);
        $venda = $this->vendaVigente($id);
        if (!$venda) {
            throw new PermutaException('Não há venda ativa para cancelar.');
        }
        $impedimentos = $this->impedimentosCancelamento($this->parcelasComSituacao((int) $venda->id));
        if ($impedimentos) {
            array_unshift($impedimentos, 'A venda não pode ser cancelada:');
            throw new PermutaException($impedimentos);
        }

        $desfazer = [];
        try {
            $db->beginTransaction();
            $venda = $this->vendaVigente($id, true);
            if (!$venda) {
                throw new PermutaException('Não há venda ativa para cancelar.');
            }
            // revalida dentro da trava: um recebimento pode ter entrado entre a primeira checagem e agora
            $parcelas = $this->parcelasComSituacao((int) $venda->id);
            if ($erros = $this->impedimentosCancelamento($parcelas)) {
                throw new PermutaException(array_merge(['A venda não pode ser cancelada:'], $erros));
            }

            $fluxoIds = array_values(array_filter(array_column($parcelas, 'fluxo_id')));
            if ($fluxoIds) {
                $linhas = $db->table('fluxo')->whereIn('N', $fluxoIds)->get()->map(function ($l) { return (array) $l; })->all();
                $db->table('fluxo')->whereIn('N', $fluxoIds)->delete();
                $desfazer[] = function () use ($db, $linhas) { foreach ($linhas as $l) { $db->table('fluxo')->insert($l); } };
            }

            $db->table('permuta_venda_parcelas')->where('venda_id', $venda->id)->update(['status' => 'CANCELADA', 'fluxo_id' => null, 'updated_at' => now()]);
            $db->table('permuta_vendas')->where('id', $venda->id)->update([
                'status' => 'CANCELADA', 'permuta_ativa_id' => null, 'justificativa_cancelamento' => $justificativa,
                'cancelada_em' => now(), 'updated_at' => now(),
            ]);

            $anterior = $db->table('permutas')->where('id', $id)->value('situacao');
            $db->table('permutas')->where('id', $id)->update(['situacao' => 'Disponível para venda', 'updated_at' => now()]);
            $desfazer[] = function () use ($db, $id, $anterior) { $db->table('permutas')->where('id', $id)->update(['situacao' => $anterior]); };

            $hid = $this->registrar($id, 'VENDA CANCELADA', ['venda_id' => $venda->id, 'lancamentos_removidos' => $fluxoIds, 'situacao' => $anterior],
                ['situacao' => 'Disponível para venda', 'justificativa' => $justificativa]);
            $desfazer[] = function () use ($db, $hid) { $db->table('permuta_historicos')->where('id', $hid)->delete(); };

            $db->commit();
        } catch (\Throwable $e) {
            try {
                $db->rollBack();
            } catch (\Throwable $ignorar) {
            }
            foreach (array_reverse($desfazer) as $f) {
                try {
                    $f();
                } catch (\Throwable $ignorar) {
                }
            }
            if ($e instanceof PermutaException) {
                throw $e;
            }
            report($e);
            throw new PermutaException('Não foi possível cancelar a venda; nada foi alterado. Tente novamente.', 500);
        }
    }

    /**
     * Encerra automaticamente as permutas cuja venda tem todas as parcelas integralmente recebidas.
     * Chamado ao abrir a tela e o detalhe (a baixa do financeiro nao passa por este modulo).
     */
    public function sincronizarEncerramento(?int $permutaId = null): int
    {
        $db = $this->db();
        $q = $db->table('permuta_vendas')->where('status', 'ATIVA');
        if ($permutaId) {
            $q->where('permuta_id', $permutaId);
        }
        $encerradas = 0;
        foreach ($q->get(['id', 'permuta_id']) as $venda) {
            $parcelas = $this->parcelasComSituacao((int) $venda->id);
            if (!$parcelas) {
                continue;
            }
            foreach ($parcelas as $par) {
                if (!$par['existe'] || !$par['integral']) {
                    continue 2;
                }
            }
            try {
                $db->beginTransaction();
                $afetadas = $db->table('permuta_vendas')->where('id', $venda->id)->where('status', 'ATIVA')->update(['status' => 'ENCERRADA', 'updated_at' => now()]);
                if ($afetadas) {
                    $db->table('permutas')->where('id', $venda->permuta_id)->update(['situacao' => 'Encerrado', 'updated_at' => now()]);
                    $this->registrar((int) $venda->permuta_id, 'ALTERAÇÃO DE SITUAÇÃO', ['situacao' => 'Vendido'], ['situacao' => 'Encerrado']);
                    $this->registrar((int) $venda->permuta_id, 'PERMUTA ENCERRADA', null, ['venda_id' => $venda->id, 'motivo' => 'Todas as parcelas recebidas']);
                    $encerradas++;
                }
                $db->commit();
            } catch (\Throwable $e) {
                try {
                    $db->rollBack();
                } catch (\Throwable $ignorar) {
                }
                report($e);
            }
        }
        return $encerradas;
    }
}
