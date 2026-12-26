<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;
use App\Support\BaseEmpresa;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Autorização de pagamento das notas fiscais de compra do Suprimentos (sup_notas), dada pelo diretor.
 *
 * Funciona com a conexão (base) recebida, nunca com a sessão, porque o link enviado ao diretor abre sem login:
 * o link traz a base e um segredo; só o SHA-256 do segredo fica gravado (sup_autorizacoes.lote_hash).
 * A decisão (aprovar/recusar) grava quem, quando, por onde (LINK/SISTEMA) e o IP. O financeiro consulta daqui
 * se um título de compra foi aprovado de forma digital e, com o parâmetro ligado, recusa a baixa sem aprovação.
 */
class SupAutorizacao
{
    public const PARAM = 'exigir_autorizacao_pagamento';
    /** Notas do cadastro antigo (nfc) entram aqui com nota_id = LEGADO + nfc.Id (sup_notas nunca chega perto desse número). Manter igual ao JS (LEG). */
    public const LEGADO = 1000000000;
    /** Medições/parcelas de contrato entram aqui com nota_id = CONTRATO + sup_contrato_parcelas.id (a autorização do título gerado pela medição). Manter igual ao JS (CTR). */
    public const CONTRATO = 2000000000;
    /** Títulos lançados direto no Financeiro (sem nota nem medição do Suprimentos) entram aqui com nota_id = MANUAL + fluxo.N. Manter igual ao JS, se um dia a tela precisar. */
    public const MANUAL = 3000000000;
    public const SITUACOES = ['PENDENTE' => 'Pendente', 'APROVADA' => 'Aprovada', 'RECUSADA' => 'Recusada', 'CANCELADA' => 'Cancelada'];

    /**
     * Confirma a identidade de quem decide: a senha do sistema do usuário (no link, o diretor do pedido; no sistema, o usuário logado).
     * Depois de 5 senhas erradas do mesmo usuário, bloqueia por 15 minutos. A senha nunca é gravada nem registrada.
     */
    public static function confirmarSenha(?int $uid, string $senha, int $aid): void
    {
        if (!$uid) { throw new TerrenoException('Este pedido não tem um destinatário cadastrado para confirmar a senha.', 422); }
        $chave = 'supaut:senha:' . $uid;   // limite por usuário: trocar de pedido não reinicia as tentativas
        if ((int) Cache::get($chave, 0) >= 5) { throw new TerrenoException('Muitas tentativas com senha errada. Aguarde 15 minutos e tente de novo.', 429); }
        if ($senha === '') { throw new TerrenoException('Digite a sua senha para confirmar.', 422); }
        $u = DB::connection(config('database.default'))->table('users')->where('id', $uid)->where('ativo', 'S')->first(['email']);
        if (!$u || !Auth::validate(['email' => $u->email, 'password' => $senha, 'ativo' => 'S'])) {
            $n = (int) Cache::get($chave, 0) + 1;
            Cache::put($chave, $n, now()->addMinutes(15));
            throw new TerrenoException('Senha incorreta. ' . ($n >= 5 ? 'Pedido bloqueado por 15 minutos.' : 'Restam ' . (5 - $n) . ' tentativa(s).'), 422);
        }
        Cache::forget($chave);
    }

    /**
     * Decide várias autorizações de uma vez (a senha já foi conferida uma única vez por quem chama). Cada uma é decidida em sua própria
     * transação; as que não puderem (já decididas, vencidas, notas canceladas) voltam em 'erros' sem impedir as demais.
     * @return array{feitas: int, erros: string[], codigos: array}
     */
    public static function decidirLote(ConnectionInterface $db, array $ids, string $decisao, ?string $motivo, string $via, ?int $uid, string $nome, ?string $ip, ?string $hashLote = null): array
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, 60);
        if (!$ids) { throw new TerrenoException('Marque ao menos uma nota.'); }
        $feitas = 0; $erros = []; $codigos = [];
        foreach ($ids as $aid) {
            try {
                $r = self::decidir($db, $aid, $decisao, $motivo, $via, $uid, $nome, $ip, $hashLote);
                $feitas++; $codigos[] = ['nota' => $r['nota'], 'codigo' => $r['codigo']];
            } catch (TerrenoException $e) {
                $a = $db->table('sup_autorizacoes')->where('id', $aid)->first(['nota_id', 'emp_id']);
                $n = $a ? self::nota($db, (int) $a->emp_id, (int) $a->nota_id) : null;
                $erros[] = ($n ? self::rotuloNota($n) : 'Autorização ' . $aid) . ': ' . $e->getMessage();
            }
        }
        return ['feitas' => $feitas, 'erros' => $erros, 'codigos' => $codigos];
    }

    public static function ehLegado(int $nid): bool
    {
        return $nid >= self::LEGADO && $nid < self::CONTRATO;
    }

    public static function ehContrato(int $nid): bool
    {
        return $nid >= self::CONTRATO && $nid < self::MANUAL;
    }

    public static function ehManual(int $nid): bool
    {
        return $nid >= self::MANUAL;
    }

    /** Título lançado direto no Financeiro (fluxo.N) no formato de nota das telas de autorização; null se não existir, não for débito ou não for do empreendimento. */
    public static function tituloNota(ConnectionInterface $db, int $empId, int $fluxoN)
    {
        $f = $db->table('fluxo')->where('N', $fluxoN)->first();
        if (!$f || (float) $f->Valor >= 0) { return null; }
        $emp = $f->CodCa ? $db->table('emp_empreendimentos')->where('ca_cod', $f->CodCa)->first(['id', 'codigo', 'nome', 'ca_cod']) : null;
        // centro de custo que não pertence a nenhum empreendimento: vale o empreendimento em que o pedido foi feito
        if (!$emp && $empId) { $emp = $db->table('emp_empreendimentos')->where('id', $empId)->first(['id', 'codigo', 'nome', 'ca_cod']); }
        if (!$emp || ($empId && (int) $emp->id !== $empId)) { return null; }
        $forn = $f->Fornecedor ? trim((string) $db->table('cli')->where('Cod', $f->Fornecedor)->value('Razao')) : '';
        $valor = abs((float) $f->Valor);
        $doc = trim((string) $f->Dpl) !== '' ? trim((string) $f->Dpl) : (string) $f->N;
        return (object) [
            'id' => self::MANUAL + $fluxoN, 'emp_id' => (int) $emp->id, 'fluxo_n' => $fluxoN, 'numero' => $doc, 'serie' => null, 'rotulo' => 'Título ' . $doc,
            'fornecedor_cli' => $f->Fornecedor ?: null, 'fornecedor_nome' => $forn !== '' ? $forn : 'Sem fornecedor informado', 'emissao' => $f->DataCom ?? null, 'entrada' => null,
            'valor_total' => $valor, 'valor_produtos' => $valor, 'frete' => 0, 'outras_despesas' => 0, 'desconto' => 0, 'situacao' => 'LANCADA', 'origem' => 'TITULO', 'legado' => false,
            'chave_acesso' => null, 'xml_caminho' => null, 'xml_hash' => null, 'conta_id' => $f->Desp ?: null, 'ca_cod' => $f->CodCa, 'obs' => (string) ($f->Obs ?? ''), 'vencimento' => $f->DataVenc,
        ];
    }

    /** Folha do título lançado direto no Financeiro: um item (a observação do lançamento), uma parcela, sem pedido nem solicitação. */
    private static function detalheTitulo(ConnectionInterface $db, $nota): array
    {
        $emp = $db->table('emp_empreendimentos')->where('id', $nota->emp_id)->first(['codigo', 'nome']);
        $conta = $nota->conta_id ? $db->table('conta')->where('Cod', $nota->conta_id)->value('Conta') : null;
        $ca = $nota->ca_cod ? $db->table('ca')->where('Cod', $nota->ca_cod)->value('Ca') : null;
        $v = (float) $nota->valor_total;
        $desc = trim((string) $nota->obs) !== '' ? trim((string) $nota->obs) : 'Lançamento feito direto no Financeiro';
        return ['emp' => $emp, 'conta' => $conta, 'ca' => $ca,
            'itens' => [(object) ['descricao' => $desc, 'unidade' => '', 'quantidade' => 1, 'vlr_unit' => $v, 'valor_total' => $v, 'fora_pedido' => 0]],
            'parcelas' => [(object) ['ordem' => 1, 'vencimento' => $nota->vencimento, 'valor' => $v]], 'pedidos' => [], 'solicitacoes' => [],
            'orcamento' => ['linhas' => [], 'orcado' => 0.0, 'pedido' => 0.0, 'nota' => $v, 'tem' => false]];
    }

    /** Como o documento aparece nas telas: "NF 123/1" para nota, "Medição 2 · SUPCT-1" para parcela de contrato. */
    public static function rotuloNota($n): string
    {
        if (!empty($n->rotulo)) { return (string) $n->rotulo; }
        return 'NF ' . $n->numero . ($n->serie ? '/' . $n->serie : '');
    }

    /** Parcela/medição de contrato (com título lançado) no formato de nota que as telas de autorização usam. */
    public static function contratoParcela(ConnectionInterface $db, int $empId, int $parcelaId): array
    {
        $p = $db->table('sup_contrato_parcelas')->where('id', $parcelaId)->first();
        $c = $p ? $db->table('sup_contratos')->where('id', $p->contrato_id)->first() : null;
        if (!$p || !$c || ($empId && (int) $c->emp_id !== $empId)) { throw new TerrenoException('Medição não encontrada.', 404); }
        $emp = $db->table('emp_empreendimentos')->where('id', $c->emp_id)->first();
        $liq = $p->valor_liquido !== null ? (float) $p->valor_liquido : (float) $p->valor;
        $med = ($c->pagamento ?? '') === 'MEDICAO';
        $n = (object) [
            'id' => self::CONTRATO + (int) $p->id, 'emp_id' => (int) $c->emp_id, 'contrato_id' => (int) $c->id, 'parcela_id' => (int) $p->id, 'parcela_ordem' => (int) $p->ordem,
            'numero' => $c->numero . ' · ' . ($med ? 'Med. ' : 'Parc. ') . $p->ordem, 'serie' => null, 'rotulo' => ($med ? 'Medição ' : 'Parcela ') . $p->ordem . ' · ' . $c->numero,
            'fornecedor_cli' => $c->fornecedor_cli, 'fornecedor_nome' => $c->fornecedor_nome, 'emissao' => $p->liberada_em ? substr((string) $p->liberada_em, 0, 10) : null, 'entrada' => null,
            'valor_total' => $liq, 'valor_produtos' => (float) $p->valor, 'frete' => 0, 'outras_despesas' => 0, 'desconto' => (float) $p->retencao_valor,
            'situacao' => $p->fluxo_n ? 'LANCADA' : 'ABERTA', 'origem' => 'CONTRATO', 'legado' => false, 'chave_acesso' => null, 'xml_caminho' => null, 'xml_hash' => null,
            'conta_id' => $c->conta_id, 'ca_cod' => $emp->ca_cod ?? null,
        ];
        return ['nota' => $n, 'parcela' => $p, 'contrato' => $c];
    }

    /** Nota (de sup_notas ou do cadastro antigo) com os campos que as telas de autorização usam; null se não existir. */
    public static function nota(ConnectionInterface $db, int $empId, int $nid, bool $lock = false)
    {
        if (self::ehManual($nid)) { return self::tituloNota($db, $empId, $nid - self::MANUAL); }
        if (self::ehContrato($nid)) {
            try {
                return self::contratoParcela($db, $empId, $nid - self::CONTRATO)['nota'];
            } catch (TerrenoException $e) {
                return null;
            }
        }
        if (!self::ehLegado($nid)) {
            $q = $db->table('sup_notas')->where('id', $nid);
            if ($empId) { $q->where('emp_id', $empId); }
            if ($lock) { $q->lockForUpdate(); }
            return $q->first();
        }
        try {
            return self::legado($db, $empId, $nid - self::LEGADO)['nota'];
        } catch (TerrenoException $e) {
            return null;
        }
    }

    /** Dados da nota do cadastro antigo no formato do DANFE manual, com os campos extras que a autorização espera. */
    public static function legado(ConnectionInterface $db, int $empId, int $nfcId): array
    {
        $emp = $db->table('emp_empreendimentos')->where('id', $empId)->first();
        if (!$emp) { throw new TerrenoException('Empreendimento não encontrado.', 404); }
        $d = app(SupForaDoPlano::class)->danfeLegadoCom($db, $emp, $nfcId);
        $chave = null;
        try { $chave = $db->table('nfc_xml')->where('id_nfc', $nfcId)->value('chave'); } catch (\Throwable $ex) { $chave = null; }
        $n = $d['nota'];
        $n->id = self::LEGADO + $nfcId; $n->nfc_id = $nfcId; $n->emp_id = $empId; $n->situacao = 'LANCADA'; $n->origem = 'LEGADO'; $n->legado = true;
        $n->chave_acesso = $chave; $n->xml_caminho = null; $n->xml_hash = null; $n->conta_id = null; $n->ca_cod = $emp->ca_cod;
        $d['nota'] = $n;
        return $d;
    }

    /** Dados para o DANFE de conferência de uma nota manual ou do cadastro antigo (sem XML), sem depender de sessão. */
    public static function danfeDados(ConnectionInterface $db, $nota): array
    {
        if (!empty($nota->legado)) { return self::legado($db, (int) $nota->emp_id, (int) $nota->nfc_id); }
        $emp = $db->table('emp_empreendimentos')->where('id', $nota->emp_id)->first();
        $itens = $db->table('sup_nota_itens')->where('nota_id', $nota->id)->orderBy('id')->get();
        $parc = $db->table('sup_nota_parcelas')->where('nota_id', $nota->id)->orderBy('ordem')->get();
        $forn = !empty($nota->fornecedor_cli) ? $db->table('cli')->where('Cod', $nota->fornecedor_cli)->first() : null;
        return ['nota' => $nota, 'itens' => $itens, 'parcelas' => $parc, 'forn' => $forn, 'emp' => $emp];
    }

    public static function conexao(string $base): ConnectionInterface
    {
        if (!BaseEmpresa::valida($base)) {
            throw new TerrenoException('Empresa inválida.', 403);
        }
        return DB::connection($base);
    }

    public static function disponivel(ConnectionInterface $db): bool
    {
        try {
            $s = Schema::connection($db->getName());
            return $s->hasTable('sup_autorizacoes') && $s->hasTable('sup_parametros') && $s->hasTable('sup_notas');
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ---------------------------------------------------------------- parâmetro

    public static function parametroLigado(ConnectionInterface $db): bool
    {
        try {
            if (!self::disponivel($db)) { return false; }
            return (string) $db->table('sup_parametros')->where('chave', self::PARAM)->value('valor') === '1';
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function definirParametro(ConnectionInterface $db, bool $ligado): void
    {
        $agora = now();
        $db->table('sup_parametros')->updateOrInsert(['chave' => self::PARAM], ['valor' => $ligado ? '1' : '0', 'updated_at' => $agora, 'created_at' => $agora]);
    }

    // ---------------------------------------------------------------- link

    /** Segredo do link: "<base em base64url>.<48 hex>". Devolve [token completo, SHA-256 do segredo]. */
    private static function novoToken(string $base): array
    {
        $seg = bin2hex(random_bytes(24));
        return [rtrim(strtr(base64_encode($base), '+/', '-_'), '=') . '.' . $seg, hash('sha256', $seg)];
    }

    /** @return array{0: string, 1: string} [base, hash do segredo] ou erro se o link não for válido. */
    public static function lerToken(string $token): array
    {
        $p = explode('.', $token);
        if (count($p) !== 2 || !preg_match('/^[a-f0-9]{48}$/', $p[1]) || !preg_match('/^[A-Za-z0-9_-]+$/', $p[0])) {
            throw new TerrenoException('Link de autorização inválido.', 404);
        }
        $base = (string) base64_decode(strtr($p[0], '-_', '+/'), true);
        if ($base === '' || !BaseEmpresa::valida($base)) {
            throw new TerrenoException('Link de autorização inválido.', 404);
        }
        return [$base, hash('sha256', $p[1])];
    }

    // ---------------------------------------------------------------- pedir

    /**
     * Pede a autorização de uma ou mais notas lançadas ao mesmo diretor, com um só link.
     * @return array{token: string, autorizacoes: int[], notas: array}
     */
    public static function solicitar(ConnectionInterface $db, string $base, int $empId, array $notaIds, array $dest, int $dias, array $quem): array
    {
        if (!self::disponivel($db)) { throw new TerrenoException('As tabelas de autorização ainda não foram criadas nesta empresa.'); }
        $notaIds = array_values(array_unique(array_filter(array_map('intval', $notaIds))));
        if (!$notaIds) { throw new TerrenoException('Escolha ao menos uma nota.'); }
        if ($dias < 1 || $dias > 60) { throw new TerrenoException('A validade do link deve ficar entre 1 e 60 dias.'); }
        [$token, $hash] = self::novoToken($base);
        $ids = [];
        $notas = [];
        $db->transaction(function () use ($db, $empId, $notaIds, $dest, $dias, $quem, $hash, &$ids, &$notas) {
            foreach ($notaIds as $nid) {
                $n = self::nota($db, $empId, $nid, true);
                if (!$n) { throw new TerrenoException('Nota não encontrada neste empreendimento.', 404); }
                $rot = self::rotuloNota($n) . ' (' . $n->fornecedor_nome . ')';
                if ($n->situacao !== 'LANCADA') { throw new TerrenoException($rot . ': só notas lançadas (ou medições com título lançado) podem ser enviadas para autorização.'); }
                $aberta = $db->table('sup_autorizacoes')->where('nota_id', $nid)->where('situacao', 'PENDENTE')->where('expira_em', '>', now())->exists();
                if ($aberta) { throw new TerrenoException($rot . ' já tem um pedido de autorização pendente. Cancele-o antes de pedir de novo.'); }
                $db->table('sup_autorizacoes')->where('nota_id', $nid)->where('situacao', 'PENDENTE')->update(['situacao' => 'CANCELADA', 'motivo' => 'Substituída por novo pedido (o anterior venceu).', 'updated_at' => now()]);
                $ids[] = (int) $db->table('sup_autorizacoes')->insertGetId([
                    'emp_id' => $empId, 'nota_id' => $nid, 'situacao' => 'PENDENTE', 'lote_hash' => $hash,
                    'destinatario_id' => $dest['id'], 'destinatario_nome' => $dest['nome'], 'destinatario_email' => $dest['email'] ?? null,
                    'expira_em' => now()->addDays($dias), 'solicitada_por_id' => $quem['id'], 'solicitada_por' => $quem['nome'], 'solicitada_em' => now(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $notas[] = ['id' => (int) $n->id, 'rotulo' => $rot, 'numero' => self::rotuloNota($n), 'fornecedor' => (string) $n->fornecedor_nome, 'total' => (float) $n->valor_total];
            }
        });
        return ['token' => $token, 'autorizacoes' => $ids, 'notas' => $notas];
    }

    /**
     * Autorização por impressão: a folha sai para o diretor assinar no papel e o pedido fica PENDENTE com via 'PAPEL' (sem link e sem senha),
     * valendo 60 dias. O pagamento só é liberado quando alguém registra a folha assinada (registrarAssinada). O Financeiro mostra "por impressão".
     * @return int[] ids das autorizações criadas (uma por nota)
     */
    public static function registrarImpressa(ConnectionInterface $db, int $empId, array $notaIds, array $dest, array $quem): array
    {
        if (!self::disponivel($db)) { throw new TerrenoException('As tabelas de autorização ainda não foram criadas nesta empresa.'); }
        $notaIds = array_values(array_unique(array_filter(array_map('intval', $notaIds))));
        if (!$notaIds) { throw new TerrenoException('Escolha ao menos uma nota.'); }
        $ids = [];
        $db->transaction(function () use ($db, $empId, $notaIds, $dest, $quem, &$ids) {
            $hash = hash('sha256', 'papel|' . $empId . '|' . microtime(true) . '|' . random_bytes(8));
            foreach ($notaIds as $nid) {
                $n = self::nota($db, $empId, $nid, true);
                if (!$n) { throw new TerrenoException('Nota não encontrada neste empreendimento.', 404); }
                $rot = self::rotuloNota($n) . ' (' . $n->fornecedor_nome . ')';
                if ($n->situacao !== 'LANCADA') { throw new TerrenoException($rot . ': só notas lançadas (ou medições com título lançado) podem ser autorizadas.'); }
                if ($db->table('sup_autorizacoes')->where('nota_id', $nid)->where('situacao', 'APROVADA')->exists()) { throw new TerrenoException($rot . ' já está autorizada.'); }
                if ($db->table('sup_autorizacoes')->where('nota_id', $nid)->where('situacao', 'PENDENTE')->where('expira_em', '>', now())->exists()) { throw new TerrenoException($rot . ' já tem um pedido pendente (ao diretor ou folha aguardando assinatura). Cancele-o antes de pedir de novo.'); }
                $db->table('sup_autorizacoes')->where('nota_id', $nid)->where('situacao', 'PENDENTE')->update(['situacao' => 'CANCELADA', 'motivo' => 'Substituída por autorização impressa.', 'updated_at' => now()]);
                $quando = now();
                $codigo = strtoupper(substr(hash('sha256', $nid . '|papel|' . $quando->format('c') . '|' . random_bytes(8)), 0, 10));
                $ids[] = (int) $db->table('sup_autorizacoes')->insertGetId([
                    'emp_id' => $empId, 'nota_id' => $nid, 'situacao' => 'APROVADA', 'lote_hash' => $hash,
                    'destinatario_id' => $dest['id'], 'destinatario_nome' => $dest['nome'], 'destinatario_email' => $dest['email'] ?? null,
                    'expira_em' => $quando->copy()->addDays(60), 'solicitada_por_id' => $quem['id'], 'solicitada_por' => $quem['nome'], 'solicitada_em' => $quando,
                    'decidida_via' => 'PAPEL', 'motivo' => null, 'codigo' => $codigo, 'created_at' => $quando, 'updated_at' => $quando,
                ]);
            }
        });
        return $ids;
    }

    /** Registra que a folha impressa voltou assinada pelo diretor: a autorização pendente por impressão passa a APROVADA. */
    public static function registrarAssinada(ConnectionInterface $db, int $aid, ?int $uid, string $nome, ?string $ip, string $obs = ''): array
    {
        return $db->transaction(function () use ($db, $aid, $uid, $nome, $ip, $obs) {
            $a = $db->table('sup_autorizacoes')->where('id', $aid)->lockForUpdate()->first();
            if (!$a) { throw new TerrenoException('Autorização não encontrada.', 404); }
            if ($a->decidida_via !== 'PAPEL') { throw new TerrenoException('Este pedido não é de autorização por impressão.'); }
            if ($a->situacao !== 'PENDENTE') { throw new TerrenoException('Esta autorização já foi ' . strtolower(self::SITUACOES[$a->situacao] ?? $a->situacao) . '.', 409); }
            if (strtotime((string) $a->expira_em) < time()) { throw new TerrenoException('O prazo desta folha venceu. Imprima uma nova.', 410); }
            $n = self::nota($db, (int) $a->emp_id, (int) $a->nota_id);
            if (!$n || $n->situacao !== 'LANCADA') { throw new TerrenoException('A nota não está mais lançada.', 409); }
            $quando = now();
            $db->table('sup_autorizacoes')->where('id', $aid)->update([
                'situacao' => 'APROVADA', 'decidida_por_id' => $a->destinatario_id, 'decidida_por' => mb_substr((string) $a->destinatario_nome, 0, 120), 'decidida_em' => $quando,
                'decidida_ip' => $ip ? mb_substr($ip, 0, 45) : null, 'motivo' => 'Folha assinada registrada por ' . mb_substr($nome, 0, 100) . (trim($obs) !== '' ? ' — ' . mb_substr(trim($obs), 0, 100) : ''), 'updated_at' => $quando,
            ]);
            return ['id' => $aid, 'nota_id' => (int) $a->nota_id, 'codigo' => $a->codigo, 'nota' => self::rotuloNota($n)];
        });
    }

    // ---------------------------------------------------------------- consultar

    /** Autorizações (com a nota) de um lote, para o link. */
    public static function doLote(ConnectionInterface $db, string $hash): array
    {
        $as = $db->table('sup_autorizacoes')->where('lote_hash', $hash)->orderBy('id')->get();
        if ($as->isEmpty()) { throw new TerrenoException('Link de autorização inválido.', 404); }
        $out = [];
        foreach ($as as $a) {
            $out[] = self::comNota($db, $a);
        }
        return $out;
    }

    /** Autorizações do sistema (tela do diretor): pendentes primeiro, depois as últimas decididas. */
    public static function lista(ConnectionInterface $db, ?string $situacao = null, int $limite = 120): array
    {
        $q = $db->table('sup_autorizacoes')->orderByRaw("FIELD(situacao,'PENDENTE','APROVADA','RECUSADA','CANCELADA')")->orderByDesc('id');
        if ($situacao) { $q->where('situacao', $situacao); }
        $out = [];
        foreach ($q->limit($limite)->get() as $a) { $out[] = self::comNota($db, $a); }
        return $out;
    }

    private static function comNota(ConnectionInterface $db, $a): array
    {
        $n = self::nota($db, (int) $a->emp_id, (int) $a->nota_id);
        $vencida = $a->situacao === 'PENDENTE' && strtotime((string) $a->expira_em) < time();
        return ['a' => $a, 'nota' => $n, 'vencida' => $vencida, 'situacao' => $vencida ? 'VENCIDA' : $a->situacao];
    }

    /** Situação mais recente de cada nota: [nota_id => ['situacao', 'id', 'por', 'em', 'via', 'codigo', 'expira_em']]. */
    public static function statusDasNotas(ConnectionInterface $db, array $notaIds): array
    {
        if (!$notaIds || !self::disponivel($db)) { return []; }
        $out = [];
        foreach ($db->table('sup_autorizacoes')->whereIn('nota_id', $notaIds)->orderBy('id')->get() as $a) {
            $sit = $a->situacao === 'PENDENTE' && strtotime((string) $a->expira_em) < time() ? 'VENCIDA' : $a->situacao;
            if ($sit === 'CANCELADA' && isset($out[$a->nota_id]) && $out[$a->nota_id]['situacao'] !== 'CANCELADA') { continue; }
            $out[$a->nota_id] = ['id' => (int) $a->id, 'emp_id' => (int) $a->emp_id, 'nota_id' => (int) $a->nota_id, 'sol_por' => $a->solicitada_por, 'sol_em' => $a->solicitada_em, 'situacao' => $sit, 'por' => $a->decidida_por ?: $a->destinatario_nome, 'em' => $a->decidida_em, 'via' => $a->decidida_via, 'codigo' => $a->codigo, 'expira_em' => $a->expira_em, 'destinatario' => $a->destinatario_nome, 'motivo' => $a->motivo];
        }
        return $out;
    }

    // ---------------------------------------------------------------- decidir

    /** Aprova ou recusa. $uid/$nome identificam quem decidiu (no link, o destinatário do pedido). */
    public static function decidir(ConnectionInterface $db, int $aid, string $decisao, ?string $motivo, string $via, ?int $uid, string $nome, ?string $ip, ?string $hashLote = null): array
    {
        if (!in_array($decisao, ['APROVADA', 'RECUSADA'], true)) { throw new TerrenoException('Decisão inválida.'); }
        $motivo = trim((string) $motivo);
        if ($decisao === 'RECUSADA' && mb_strlen($motivo) < 5) { throw new TerrenoException('Informe o motivo da recusa (mínimo de 5 caracteres).'); }
        return $db->transaction(function () use ($db, $aid, $decisao, $motivo, $via, $uid, $nome, $ip, $hashLote) {
            $q = $db->table('sup_autorizacoes')->where('id', $aid)->lockForUpdate();
            if ($hashLote !== null) { $q->where('lote_hash', $hashLote); }
            $a = $q->first();
            if (!$a) { throw new TerrenoException('Autorização não encontrada.', 404); }
            if ($a->situacao !== 'PENDENTE') { throw new TerrenoException('Esta autorização já foi ' . strtolower(self::SITUACOES[$a->situacao] ?? $a->situacao) . '.', 409); }
            if (strtotime((string) $a->expira_em) < time()) { throw new TerrenoException('O prazo desta autorização venceu. Peça uma nova.', 410); }
            $n = self::nota($db, (int) $a->emp_id, (int) $a->nota_id);
            if (!$n || $n->situacao !== 'LANCADA') { throw new TerrenoException('A nota não está mais lançada.', 409); }
            $quando = now();
            $codigo = strtoupper(substr(hash('sha256', $a->id . '|' . $a->nota_id . '|' . $decisao . '|' . $quando->format('c') . '|' . random_bytes(8)), 0, 10));
            $db->table('sup_autorizacoes')->where('id', $a->id)->update([
                'situacao' => $decisao, 'decidida_por_id' => $uid, 'decidida_por' => mb_substr($nome, 0, 120), 'decidida_em' => $quando, 'decidida_ip' => $ip ? mb_substr($ip, 0, 45) : null,
                'decidida_via' => $via, 'motivo' => $motivo !== '' ? mb_substr($motivo, 0, 255) : null, 'codigo' => $codigo, 'updated_at' => $quando,
            ]);
            return ['id' => (int) $a->id, 'nota_id' => (int) $a->nota_id, 'situacao' => $decisao, 'codigo' => $codigo, 'emp_id' => (int) $a->emp_id, 'nota' => self::rotuloNota($n)];
        });
    }

    /**
     * Reenvia um pedido pendente: o link antigo só guarda o hash, então gera um link novo para todo o lote
     * (o antigo deixa de valer) e renova a validade.
     * @return array{token: string, notas: array, destinatario_id: int, destinatario_nome: string, destinatario_email: ?string}
     */
    public static function reenviar(ConnectionInterface $db, string $base, int $aid, int $dias): array
    {
        if ($dias < 1 || $dias > 60) { throw new TerrenoException('A validade do link deve ficar entre 1 e 60 dias.'); }
        $a = $db->table('sup_autorizacoes')->where('id', $aid)->first();
        if (!$a) { throw new TerrenoException('Autorização não encontrada.', 404); }
        if ($a->situacao !== 'PENDENTE') { throw new TerrenoException('Só um pedido pendente pode ser reenviado.', 409); }
        [$token, $hash] = self::novoToken($base);
        $notas = [];
        $db->transaction(function () use ($db, $a, $hash, $dias, &$notas) {
            $lote = $db->table('sup_autorizacoes')->where('lote_hash', $a->lote_hash)->where('situacao', 'PENDENTE')->lockForUpdate()->get();
            foreach ($lote as $l) {
                $n = self::nota($db, (int) $l->emp_id, (int) $l->nota_id);
                if ($n) { $notas[] = ['id' => (int) $n->id, 'rotulo' => self::rotuloNota($n) . ' (' . $n->fornecedor_nome . ')', 'numero' => self::rotuloNota($n), 'fornecedor' => (string) $n->fornecedor_nome, 'total' => (float) $n->valor_total]; }
            }
            $db->table('sup_autorizacoes')->where('lote_hash', $a->lote_hash)->where('situacao', 'PENDENTE')->update(['lote_hash' => $hash, 'expira_em' => now()->addDays($dias), 'updated_at' => now()]);
        });
        return ['token' => $token, 'notas' => $notas, 'destinatario_id' => (int) $a->destinatario_id, 'destinatario_nome' => (string) $a->destinatario_nome, 'destinatario_email' => $a->destinatario_email];
    }

    public static function cancelar(ConnectionInterface $db, int $aid, ?string $motivo = null): void
    {
        $a = $db->table('sup_autorizacoes')->where('id', $aid)->first();
        if (!$a) { throw new TerrenoException('Autorização não encontrada.', 404); }
        if ($a->situacao !== 'PENDENTE') { throw new TerrenoException('Só um pedido pendente pode ser cancelado.', 409); }
        $db->table('sup_autorizacoes')->where('id', $aid)->update(['situacao' => 'CANCELADA', 'motivo' => mb_substr(trim((string) $motivo) ?: 'Cancelado por quem pediu.', 0, 255), 'updated_at' => now()]);
    }

    // ---------------------------------------------------------------- financeiro

    /** Libera a baixa: autorização aprovada, ou autorização impressa já emitida (folha por impressão, mesmo aguardando a assinatura voltar). */
    private static function liberaBaixa(?array $st): bool
    {
        if (!$st) { return false; }
        $sit = $st['situacao'] ?? null;
        return $sit === 'APROVADA' || (($st['via'] ?? null) === 'PAPEL' && $sit === 'PENDENTE');
    }

    /**
     * Títulos (fluxo.N) de nota do Suprimentos sem aprovação digital. Só devolve algo com o parâmetro ligado.
     * @return string[] mensagens, uma por nota
     */
    public static function bloqueios(ConnectionInterface $db, array $fluxoNs): array
    {
        $fluxoNs = array_values(array_unique(array_filter(array_map('intval', $fluxoNs))));
        if (!$fluxoNs || !self::parametroLigado($db)) { return []; }
        try {
            $linhas = $db->table('sup_nota_parcelas as p')->join('sup_notas as n', 'n.id', '=', 'p.nota_id')
                ->whereIn('p.fluxo_n', $fluxoNs)->where('n.situacao', 'LANCADA')->get(['n.id', 'n.numero', 'n.serie', 'n.fornecedor_nome', 'p.fluxo_n']);
            $pars = $db->table('sup_contrato_parcelas as p')->join('sup_contratos as c', 'c.id', '=', 'p.contrato_id')->whereIn('p.fluxo_n', $fluxoNs)->get(['p.id', 'p.ordem', 'p.fluxo_n', 'c.numero', 'c.fornecedor_nome', 'c.pagamento']);
            $st = $linhas->isEmpty() ? [] : self::statusDasNotas($db, $linhas->pluck('id')->unique()->all());
            $msgs = [];
            if ($pars->isNotEmpty()) {
                $stC = self::statusDasNotas($db, $pars->map(fn ($v) => self::CONTRATO + (int) $v->id)->all());
                foreach ($pars as $v) {
                    $s = $stC[self::CONTRATO + (int) $v->id]['situacao'] ?? null;
                    if (self::liberaBaixa($stC[self::CONTRATO + (int) $v->id] ?? null)) { continue; }
                    $porque = ['PENDENTE' => 'aguarda a decisão do diretor', 'VENCIDA' => 'o pedido de autorização venceu', 'RECUSADA' => 'foi recusada pelo diretor', 'CANCELADA' => 'o pedido foi cancelado', null => 'não foi enviada para autorização'][$s] ?? 'sem aprovação';
                    $msgs[] = ($v->pagamento === 'MEDICAO' ? 'Medição ' : 'Parcela ') . $v->ordem . ' do contrato ' . $v->numero . ' - ' . $v->fornecedor_nome . ' (título ' . $v->fluxo_n . '): ' . $porque . '.';
                }
            }
            foreach ($linhas->groupBy('id') as $nid => $grupo) {
                $s = $st[$nid]['situacao'] ?? null;
                if (self::liberaBaixa($st[$nid] ?? null)) { continue; }
                $l = $grupo->first();
                $porque = ['PENDENTE' => 'aguarda a decisão do diretor', 'VENCIDA' => 'o pedido de autorização venceu', 'RECUSADA' => 'foi recusada pelo diretor', 'CANCELADA' => 'o pedido foi cancelado', null => 'não foi enviada para autorização'][$s] ?? 'sem aprovação';
                $msgs[] = 'NF ' . $l->numero . ($l->serie ? '/' . $l->serie : '') . ' - ' . $l->fornecedor_nome . ' (título ' . $grupo->pluck('fluxo_n')->implode(', ') . '): ' . $porque . '.';
            }
            // Débitos lançados direto no Financeiro (sem nota nem medição do Suprimentos) também precisam de autorização aprovada.
            // Vale também para os títulos do cadastro antigo (nfc): com o parâmetro ligado, nenhum débito é baixado sem aprovação.
            $cobertos = array_merge($linhas->pluck('fluxo_n')->all(), $pars->pluck('fluxo_n')->all());
            $resto = array_values(array_diff($fluxoNs, array_map('intval', $cobertos)));
            if ($resto) {
                $rows = $db->table('fluxo')->whereIn('N', $resto)->where('Valor', '<', 0)->get(['N', 'Dpl', 'Fornecedor', 'id_nfc']);
                $ids = [];
                // o pedido pode ter sido gravado pela nota do cadastro antigo (LEGADO + nfc) ou pelo próprio título (MANUAL + N): vale qualquer um
                foreach ($rows as $r) { $ids[] = self::MANUAL + (int) $r->N; if (!empty($r->id_nfc)) { $ids[] = self::LEGADO + (int) $r->id_nfc; } }
                $stM = $ids ? self::statusDasNotas($db, $ids) : [];
                $forn = $rows->pluck('Fornecedor')->filter()->unique()->values()->all();
                $nomes = $forn ? $db->table('cli')->whereIn('Cod', $forn)->pluck('Razao', 'Cod')->all() : [];
                foreach ($rows as $r) {
                    $legado = !empty($r->id_nfc);
                    $cand = array_values(array_filter([$stM[self::MANUAL + (int) $r->N] ?? null, $legado ? ($stM[self::LEGADO + (int) $r->id_nfc] ?? null) : null]));
                    foreach ($cand as $c) { if (self::liberaBaixa($c)) { continue 2; } }
                    $s = $cand[0]['situacao'] ?? null;
                    $porque = ['PENDENTE' => 'aguarda a decisão do diretor', 'VENCIDA' => 'o pedido de autorização venceu', 'RECUSADA' => 'foi recusado pelo diretor', 'CANCELADA' => 'o pedido foi cancelado', null => 'não foi enviado para autorização'][$s] ?? 'sem aprovação';
                    $msgs[] = 'Título ' . (trim((string) $r->Dpl) !== '' ? $r->Dpl : $r->N) . ' - ' . trim((string) ($nomes[$r->Fornecedor] ?? 'sem fornecedor')) . ' (' . ($legado ? 'cadastro antigo' : 'lançado no Financeiro') . '): ' . $porque . '.';
                }
            }
            return $msgs;
        } catch (\Throwable $e) {
            report($e);
            return [];
        }
    }

    /** Autorização digital de cada título: [fluxo_n => ['situacao', 'por', 'em', 'nota']] (só títulos de nota do Suprimentos). */
    public static function statusDosTitulos(ConnectionInterface $db, array $fluxoNs): array
    {
        $fluxoNs = array_values(array_unique(array_filter(array_map('intval', $fluxoNs))));
        if (!$fluxoNs || !self::disponivel($db)) { return []; }
        try {
            $linhas = $db->table('sup_nota_parcelas as p')->join('sup_notas as n', 'n.id', '=', 'p.nota_id')->whereIn('p.fluxo_n', $fluxoNs)->where('n.situacao', 'LANCADA')->get(['n.id', 'n.numero', 'n.serie', 'p.fluxo_n']);
            $st = self::statusDasNotas($db, $linhas->pluck('id')->unique()->all());
            $out = [];
            foreach ($linhas as $l) {
                $s = $st[$l->id] ?? ['situacao' => 'SEM', 'por' => null, 'em' => null, 'codigo' => null];
                $out[(int) $l->fluxo_n] = $s + ['nota' => $l->numero . ($l->serie ? '/' . $l->serie : '')];
            }
            // Medições/parcelas de contrato: o título (fluxo.N) é o da parcela liberada.
            $pars = $db->table('sup_contrato_parcelas as p')->join('sup_contratos as c', 'c.id', '=', 'p.contrato_id')->whereIn('p.fluxo_n', array_diff($fluxoNs, array_keys($out)))->get(['p.id', 'p.ordem', 'p.fluxo_n', 'c.numero']);
            if ($pars->isNotEmpty()) {
                $stC = self::statusDasNotas($db, $pars->map(fn ($v) => self::CONTRATO + (int) $v->id)->all());
                foreach ($pars as $v) {
                    $s = $stC[self::CONTRATO + (int) $v->id] ?? ['situacao' => 'SEM', 'por' => null, 'em' => null, 'codigo' => null];
                    $out[(int) $v->fluxo_n] = $s + ['nota' => $v->numero . '/' . $v->ordem];
                }
            }
            // Notas do cadastro antigo (nfc): só entram se já tiveram pedido de autorização (senão todo título antigo apareceria como "sem pedido").
            $comPedido = $db->table('sup_autorizacoes')->where('nota_id', '>=', self::LEGADO)->where('nota_id', '<', self::CONTRATO)->distinct()->pluck('nota_id')->map(fn ($v) => (int) $v - self::LEGADO)->all();
            $velhos = $comPedido ? $db->table('fluxo')->whereIn('id_nfc', $comPedido)->whereIn('N', array_diff($fluxoNs, array_keys($out)))->get(['N', 'id_nfc']) : collect();
            if ($velhos->isNotEmpty()) {
                $stV = self::statusDasNotas($db, $velhos->map(fn ($v) => self::LEGADO + (int) $v->id_nfc)->unique()->all());
                foreach ($velhos as $v) {
                    $s = $stV[self::LEGADO + (int) $v->id_nfc] ?? null;
                    if ($s) { $out[(int) $v->N] = $s + ['nota' => '']; }
                }
            }
            // Títulos lançados direto no Financeiro: só entram se já tiveram pedido de autorização.
            $resto = array_values(array_diff($fluxoNs, array_keys($out)));
            if ($resto) {
                $stM = self::statusDasNotas($db, array_map(fn ($v) => self::MANUAL + (int) $v, $resto));
                foreach ($resto as $nn) {
                    $s = $stM[self::MANUAL + (int) $nn] ?? null;
                    if ($s) { $out[(int) $nn] = $s + ['nota' => '']; }
                }
            }
            return $out;
        } catch (\Throwable $e) {
            report($e);
            return [];
        }
    }

    /**
     * Títulos que JÁ tiveram pedido de autorização (pendente, aprovada, recusada ou vencida; pedido cancelado não conta): o filtro
     * "ainda não enviados" do Financeiro mostra todo o resto.
     * @return array{ns: int[], nfc: int[]}
     */
    public static function titulosEnviados(ConnectionInterface $db): array
    {
        $vazio = ['ns' => [], 'nfc' => []];
        if (!self::disponivel($db)) { return $vazio; }
        try {
            $ns = []; $nfc = [];
            $notaIds = $db->table('sup_autorizacoes')->where('situacao', '!=', 'CANCELADA')->distinct()->pluck('nota_id')->map(fn ($v) => (int) $v)->all();
            foreach ($notaIds as $nid) {
                if (self::ehManual($nid)) { $ns[] = $nid - self::MANUAL; }
                elseif (self::ehLegado($nid)) { $nfc[] = $nid - self::LEGADO; }
            }
            $plano = array_values(array_filter($notaIds, fn ($v) => !self::ehManual($v) && !self::ehLegado($v) && !self::ehContrato($v)));
            if ($plano) { $ns = array_merge($ns, $db->table('sup_nota_parcelas')->whereIn('nota_id', $plano)->whereNotNull('fluxo_n')->pluck('fluxo_n')->map(fn ($v) => (int) $v)->all()); }
            $ctr = array_map(fn ($v) => $v - self::CONTRATO, array_values(array_filter($notaIds, fn ($v) => self::ehContrato($v))));
            if ($ctr) { $ns = array_merge($ns, $db->table('sup_contrato_parcelas')->whereIn('id', $ctr)->whereNotNull('fluxo_n')->pluck('fluxo_n')->map(fn ($v) => (int) $v)->all()); }
            return ['ns' => array_values(array_unique($ns)), 'nfc' => array_values(array_unique($nfc))];
        } catch (\Throwable $e) {
            report($e);
            return $vazio;
        }
    }

    /**
     * Critério do Financeiro para o filtro de autorização (autorizados | nao | aguardando | recusados | sem): números de título (fluxo.N) das
     * notas do Suprimentos e ids de nota do cadastro antigo (fluxo.id_nfc, que não tem índice: por isso não os convertemos em N aqui).
     * @return array{ns: int[], nfc: int[]}
     */
    public static function titulosPorAutorizacao(ConnectionInterface $db, string $modo): array
    {
        $vazio = ['ns' => [], 'nfc' => []];
        if (!self::disponivel($db)) { return $vazio; }
        try {
            $porNota = [];   // nota_id => [fluxo_n...] (notas do plano; as do cadastro antigo entram com lista vazia)
            foreach ($db->table('sup_nota_parcelas as p')->join('sup_notas as n', 'n.id', '=', 'p.nota_id')->where('n.situacao', 'LANCADA')->whereNotNull('p.fluxo_n')->get(['n.id', 'p.fluxo_n']) as $l) { $porNota[(int) $l->id][] = (int) $l->fluxo_n; }
            foreach ($db->table('sup_autorizacoes')->where('nota_id', '>=', self::LEGADO)->where('nota_id', '<', self::CONTRATO)->distinct()->pluck('nota_id') as $v) { $porNota[(int) $v] = []; }
            foreach ($db->table('sup_contrato_parcelas')->whereNotNull('fluxo_n')->get(['id', 'fluxo_n']) as $l) { $porNota[self::CONTRATO + (int) $l->id][] = (int) $l->fluxo_n; }
            foreach ($db->table('sup_autorizacoes')->where('nota_id', '>=', self::MANUAL)->distinct()->pluck('nota_id') as $v) { $porNota[(int) $v] = [(int) $v - self::MANUAL]; }   // títulos lançados direto no Financeiro
            if (!$porNota) { return $vazio; }
            $st = self::statusDasNotas($db, array_keys($porNota));
            $ns = []; $nfc = [];
            foreach ($porNota as $nid => $titulos) {
                $sit = $st[$nid]['situacao'] ?? (self::ehLegado($nid) ? null : 'SEM');   // parcela de contrato sem pedido conta como "sem"
                if ($sit === null) { continue; }
                $ok = match ($modo) {
                    'autorizados' => $sit === 'APROVADA',
                    'nao' => $sit !== 'APROVADA',
                    'aguardando' => $sit === 'PENDENTE',
                    'recusados' => in_array($sit, ['RECUSADA', 'VENCIDA', 'CANCELADA'], true),
                    'sem' => $sit === 'SEM',
                    default => false,
                };
                if (!$ok) { continue; }
                if (self::ehLegado($nid)) { $nfc[] = $nid - self::LEGADO; } else { $ns = array_merge($ns, $titulos); }
            }
            return ['ns' => array_values(array_unique($ns)), 'nfc' => array_values(array_unique($nfc))];
        } catch (\Throwable $e) {
            report($e);
            return $vazio;
        }
    }

    // ---------------------------------------------------------------- o que o diretor precisa ver

    /** O mesmo "tudo na mão" para uma nota do cadastro antigo: itens, parcelas, pedido(s) e solicitação(ões) das tabelas antigas; sem orçamento ligado. */
    private static function detalheLegado(ConnectionInterface $db, $nota): array
    {
        $d = self::legado($db, (int) $nota->emp_id, (int) $nota->nfc_id);
        $emp = $db->table('emp_empreendimentos')->where('id', $nota->emp_id)->first(['codigo', 'nome']);
        $nfc = $db->table('nfc')->where('Id', $nota->nfc_id)->first();
        $conta = $nfc && $nfc->id_conta ? $db->table('conta')->where('Cod', $nfc->id_conta)->value('Conta') : null;
        $ca = $nota->ca_cod ? $db->table('ca')->where('Cod', $nota->ca_cod)->value('Ca') : null;
        $itens = [];
        foreach ($d['itens'] as $i) { $i->fora_pedido = 0; $itens[] = $i; }
        $pids = $db->table('nfc_itens')->where('id_nfc', $nota->nfc_id)->whereNotNull('pedido_id')->pluck('pedido_id')->unique()->values()->all();
        $pedidos = [];
        $solIds = [];
        foreach ($pids ? $db->table('pedido')->whereIn('id', $pids)->orderBy('id')->get() : [] as $p) {
            $forn = $p->fornecedor_id ? $db->table('cli')->where('Cod', $p->fornecedor_id)->value('Razao') : '';
            $lin = [];
            foreach ($db->table('pedido_items')->where('pedido_id', $p->id)->orderBy('id')->get() as $i) {
                $lin[] = (object) ['descricao' => $i->descricao, 'unidade' => $i->und, 'quantidade' => (float) $i->quantidade, 'vlr_unit' => (float) $i->valor_unitario, 'valor_total' => (float) $i->valor_total];
            }
            $pedidos[] = ['p' => (object) ['numero' => $p->nr_pedido, 'nr_pedido' => null, 'fornecedor_nome' => trim((string) $forn), 'data_pedido' => $p->data_pedido, 'emitido_em' => null, 'cond_pgto' => $p->cond_pgto, 'total' => (float) $p->total], 'itens' => $lin];
            if ($p->solicitacao_compra_id) { $solIds[$p->solicitacao_compra_id] = 1; }
        }
        $solicitacoes = [];
        foreach ($solIds ? $db->table('solicitacao_compras')->whereIn('id', array_keys($solIds))->orderBy('id')->get() : [] as $s) {
            $usuario = $s->usuario_id ? DB::connection(config('database.default'))->table('users')->where('id', $s->usuario_id)->value('name') : null;
            $lin = [];
            foreach ($db->table('solicitacao_compra_items')->where('solicitacao_compra_id', $s->id)->orderBy('id')->get() as $i) {
                $lin[] = (object) ['descricao' => $i->descricao, 'unidade' => $i->und, 'quantidade' => (float) $i->quantidade, 'quantidade_atendida' => (float) $i->quantidade_atendida, 'valor_estimado' => 0];
            }
            $solicitacoes[] = ['s' => (object) ['numero' => $s->nr_solicitacao, 'situacao' => $s->status, 'usuario' => $usuario, 'created_at' => $s->created_at ?: $s->data_solicitacao, 'data_necessidade' => $s->data_necessidade, 'obs' => $s->obs, 'justificativa' => null], 'itens' => $lin];
        }
        return ['emp' => $emp, 'conta' => $conta, 'ca' => $ca, 'itens' => $itens, 'parcelas' => $d['parcelas'], 'pedidos' => $pedidos, 'solicitacoes' => $solicitacoes,
            'orcamento' => ['linhas' => [], 'orcado' => 0.0, 'pedido' => 0.0, 'nota' => (float) $nota->valor_total, 'tem' => false]];
    }

    /** Medição/parcela de contrato: o serviço medido, a retenção e o título, sem pedido nem solicitação. */
    private static function detalheContrato(ConnectionInterface $db, $nota): array
    {
        $x = self::contratoParcela($db, (int) $nota->emp_id, (int) $nota->parcela_id);
        $p = $x['parcela']; $c = $x['contrato'];
        $emp = $db->table('emp_empreendimentos')->where('id', $nota->emp_id)->first(['codigo', 'nome']);
        $conta = $nota->conta_id ? $db->table('conta')->where('Cod', $nota->conta_id)->value('Conta') : null;
        $ca = $nota->ca_cod ? $db->table('ca')->where('Cod', $nota->ca_cod)->value('Ca') : null;
        $itens = [(object) ['descricao' => trim($p->descricao . ' — contrato ' . $c->numero . ($p->condicao_cumprida ? ' — ' . $p->condicao_cumprida : '')), 'unidade' => '', 'quantidade' => 1, 'vlr_unit' => (float) $p->valor, 'valor_total' => (float) $p->valor, 'fora_pedido' => 0]];
        if ((float) $p->retencao_valor > 0) {
            $itens[] = (object) ['descricao' => '(−) Retenção contratual de ' . number_format((float) $c->retencao_pct, 2, ',', '.') . '%', 'unidade' => '', 'quantidade' => 1, 'vlr_unit' => -(float) $p->retencao_valor, 'valor_total' => -(float) $p->retencao_valor, 'fora_pedido' => 0];
        }
        $parcelas = [(object) ['ordem' => 1, 'vencimento' => $p->vencimento, 'valor' => (float) $nota->valor_total]];
        return ['emp' => $emp, 'conta' => $conta, 'ca' => $ca, 'itens' => $itens, 'parcelas' => $parcelas, 'pedidos' => [], 'solicitacoes' => [],
            'orcamento' => ['linhas' => [], 'orcado' => 0.0, 'pedido' => 0.0, 'nota' => (float) $nota->valor_total, 'tem' => false]];
    }

    /** Cupom fiscal já lançado no financeiro, no formato de folha de autorização (mesmo modelo da nota e da medição); sem pedido nem solicitação. */
    public static function cupomFolha(ConnectionInterface $db, object $c): ?array
    {
        $fl = $c->fluxo_n ? $db->table('fluxo')->where('N', $c->fluxo_n)->first(['DataVenc', 'Valor', 'Dpl', 'CodCa', 'Desp', 'Fornecedor']) : null;
        if (!$fl) { return null; }
        $emp = $db->table('emp_empreendimentos')->where('id', $c->emp_id)->first(['codigo', 'nome', 'ca_cod']);
        $valor = abs((float) $fl->Valor);
        $doc = trim((string) $c->numero) !== '' ? trim((string) $c->numero) : 'CUP' . $c->id;
        $forn = $c->fornecedor_nome ?: ($fl->Fornecedor ? $db->table('cli')->where('Cod', $fl->Fornecedor)->value('Razao') : '');
        $contaId = $c->conta_id ?: $fl->Desp;
        $caCod = $fl->CodCa ?: ($emp->ca_cod ?? null);
        $nota = (object) [
            'id' => 0, 'emp_id' => (int) $c->emp_id, 'numero' => $doc, 'serie' => null, 'rotulo' => 'Cupom ' . $doc, 'fornecedor_nome' => trim((string) $forn),
            'emissao' => $c->emissao, 'entrada' => null, 'valor_total' => $valor, 'origem' => 'CUPOM', 'legado' => false, 'chave_acesso' => $c->chave_acesso,
            'conta_id' => $contaId, 'ca_cod' => $caCod,
        ];
        $det = [
            'emp' => $emp, 'conta' => $contaId ? $db->table('conta')->where('Cod', $contaId)->value('Conta') : null, 'ca' => $caCod ? $db->table('ca')->where('Cod', $caCod)->value('Ca') : null,
            'itens' => [(object) ['descricao' => trim((string) ($c->descricao ?: 'Compra por cupom fiscal')) . ' — enviado por ' . $c->enviado_por, 'unidade' => '', 'quantidade' => 1, 'vlr_unit' => $valor, 'valor_total' => $valor, 'fora_pedido' => 0]],
            'parcelas' => [(object) ['ordem' => 1, 'vencimento' => $fl->DataVenc, 'valor' => $valor]], 'pedidos' => [], 'solicitacoes' => [],
            'orcamento' => ['linhas' => [], 'orcado' => 0.0, 'pedido' => 0.0, 'nota' => $valor, 'tem' => false],
        ];
        return ['nota' => $nota, 'det' => $det, 'aut' => null];
    }

    /** Nota, pedido, solicitação e orçamento da nota, para decidir com tudo na mão. */
    public static function detalhe(ConnectionInterface $db, $nota): array
    {
        if (!empty($nota->legado)) { return self::detalheLegado($db, $nota); }
        if (($nota->origem ?? '') === 'CONTRATO') { return self::detalheContrato($db, $nota); }
        if (($nota->origem ?? '') === 'TITULO') { return self::detalheTitulo($db, $nota); }
        $emp = $db->table('emp_empreendimentos')->where('id', $nota->emp_id)->first(['codigo', 'nome']);
        $conta = $nota->conta_id ? $db->table('conta')->where('Cod', $nota->conta_id)->value('Conta') : null;
        $ca = $nota->ca_cod ? $db->table('ca')->where('Cod', $nota->ca_cod)->value('Ca') : null;
        $itens = $db->table('sup_nota_itens')->where('nota_id', $nota->id)->orderBy('id')->get();
        $parcelas = $db->table('sup_nota_parcelas')->where('nota_id', $nota->id)->orderBy('ordem')->get();

        $pitIds = $itens->pluck('pedido_item_id')->filter()->unique()->all();
        $pits = $pitIds ? $db->table('sup_pedido_itens')->whereIn('id', $pitIds)->get()->keyBy('id') : collect();
        $pedIds = $pits->pluck('pedido_id')->unique()->all();
        $pedidos = [];
        $solIds = [];
        foreach ($pedIds ? $db->table('sup_pedidos')->whereIn('id', $pedIds)->orderBy('id')->get() : [] as $p) {
            $lin = $db->table('sup_pedido_itens')->where('pedido_id', $p->id)->orderBy('id')->get();
            $pedidos[] = ['p' => $p, 'itens' => $lin->all()];
            if ($p->sup_solicitacao_id) { $solIds[$p->sup_solicitacao_id] = 1; }
        }
        $solicitacoes = [];
        foreach ($solIds ? $db->table('sup_solicitacoes')->whereIn('id', array_keys($solIds))->orderBy('id')->get() : [] as $s) {
            $lin = $db->table('sup_solicitacao_itens as i')->leftJoin('sup_plano_itens as pl', 'pl.id', '=', 'i.plano_item_id')->where('i.sup_solicitacao_id', $s->id)
                ->get(['i.id', 'i.quantidade', 'i.valor_estimado', 'i.quantidade_atendida', 'i.situacao', 'pl.descricao', 'pl.unidade']);
            $solicitacoes[] = ['s' => $s, 'itens' => $lin->all()];
        }
        // orçamento: o que estava orçado para cada item do pedido x o que foi pedido x o que veio na nota
        $orc = [];
        $totOrc = $totPed = $totNota = 0.0;
        foreach ($itens as $i) {
            $pi = $i->pedido_item_id ? ($pits[$i->pedido_item_id] ?? null) : null;
            $o = $pi ? (float) $pi->orcado_valor : null;
            $pd = $pi ? (float) $pi->valor_total : null;
            $nt = (float) $i->valor_total;
            $orc[] = ['descricao' => $i->descricao, 'orcado' => $o, 'pedido' => $pd, 'nota' => $nt, 'fora' => (int) $i->fora_pedido === 1];
            $totNota += $nt;
            if ($pi) { $totOrc += (float) $o; $totPed += (float) $pd; }
        }
        return ['emp' => $emp, 'conta' => $conta, 'ca' => $ca, 'itens' => $itens->all(), 'parcelas' => $parcelas->all(), 'pedidos' => $pedidos, 'solicitacoes' => $solicitacoes,
            'orcamento' => ['linhas' => $orc, 'orcado' => $totOrc, 'pedido' => $totPed, 'nota' => $totNota, 'tem' => $totOrc > 0]];
    }
}
