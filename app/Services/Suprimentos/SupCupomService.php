<?php

namespace App\Services\Suprimentos;

use App\Services\Financeiro\FinPagarService;
use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;
use App\Support\BaseEmpresa;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Lançamento simples por foto do cupom fiscal.
 *
 * O funcionário da obra abre um link (sem login, com prazo), tira a foto do cupom e informa valor e data; se o QR Code for lido,
 * a chave de acesso já traz o CNPJ do emitente (e daí o fornecedor), a série e o número. O envio fica PENDENTE: quem tem a
 * permissão "conferir_cupom" (financeiro) confere a foto, completa fornecedor e conta e lança o título a pagar, ou recusa.
 *
 * Link: "<base em base64url>.<48 hex>"; só o SHA-256 do segredo é gravado (sup_cupom_links.hash), como no link do diretor.
 */
class SupCupomService extends SupBase
{
    const MAX_FOTO_KB = 8192;
    const ENVIOS_POR_LINK = 60; // teto de envios de um mesmo link, para um link vazado não encher o disco

    // ------------------------------------------------------------------ chave de acesso (vale para o QR Code e para quem digita)

    /** Lê a chave de 44 dígitos (aceita o texto inteiro do QR Code: URL com ?p=chave|... ou só os dígitos). Devolve null se não achar. */
    public static function chaveDoTexto(string $texto): ?string
    {
        $t = trim($texto);
        if ($t === '') { return null; }
        $so = preg_replace('/\D+/', '', $t);
        if (strlen($so) === 44 && self::chaveValida($so)) { return $so; }
        if (preg_match_all('/(?<!\d)\d{44}(?!\d)/', $t, $m)) {
            foreach ($m[0] as $c) { if (self::chaveValida($c)) { return $c; } }
        }
        return null;
    }

    /** Dígito verificador (módulo 11) da chave de acesso. */
    public static function chaveValida(string $c): bool
    {
        if (!preg_match('/^\d{44}$/', $c)) { return false; }
        $soma = 0; $peso = 2;
        for ($i = 42; $i >= 0; $i--) { $soma += (int) $c[$i] * $peso; $peso = $peso === 9 ? 2 : $peso + 1; }
        $r = $soma % 11; $dv = $r < 2 ? 0 : 11 - $r;
        return $dv === (int) $c[43];
    }

    /** UF, ano/mês, CNPJ do emitente, modelo, série e número, tirados da própria chave. */
    public static function dadosDaChave(string $c): array
    {
        return ['uf' => (int) substr($c, 0, 2), 'aamm' => substr($c, 2, 4), 'cnpj' => substr($c, 6, 14), 'modelo' => substr($c, 20, 2), 'serie' => (string) (int) substr($c, 22, 3), 'numero' => (string) (int) substr($c, 25, 9)];
    }

    // ------------------------------------------------------------------ lado público (link, sem login)

    private static function linkToken(string $base): array
    {
        $seg = bin2hex(random_bytes(24));
        return [rtrim(strtr(base64_encode($base), '+/', '-_'), '=') . '.' . $seg, hash('sha256', $seg)];
    }

    /** @return array{0: ConnectionInterface, 1: object} conexão da empresa e o link válido (ativo e dentro do prazo). */
    public static function abrirLink(string $token): array
    {
        $p = explode('.', $token);
        if (count($p) !== 2 || !preg_match('/^[a-f0-9]{48}$/', $p[1]) || !preg_match('/^[A-Za-z0-9_-]+$/', $p[0])) { throw new TerrenoException('Link inválido.', 404); }
        $base = (string) base64_decode(strtr($p[0], '-_', '+/'), true);
        if ($base === '' || !BaseEmpresa::valida($base)) { throw new TerrenoException('Link inválido.', 404); }
        $db = DB::connection($base);
        try { if (!Schema::connection($base)->hasTable('sup_cupom_links')) { throw new TerrenoException('Link inválido.', 404); } } catch (TerrenoException $e) { throw $e; } catch (\Throwable $e) { throw new TerrenoException('Link inválido.', 404); }
        $l = $db->table('sup_cupom_links')->where('hash', hash('sha256', $p[1]))->first();
        if (!$l || !$l->ativo) { throw new TerrenoException('Este link foi cancelado ou não existe. Peça um novo ao financeiro.', 404); }
        if (strtotime($l->expira_em) < time()) { throw new TerrenoException('Este link venceu. Peça um novo ao financeiro.', 410); }
        return [$db, $l];
    }

    /** Dados para a tela do celular: empreendimento e o que a chave lida já diz (fornecedor, número, série). */
    public static function contexto(ConnectionInterface $db, object $l, ?string $chave): array
    {
        $e = $db->table('emp_empreendimentos')->where('id', $l->emp_id)->first(['codigo', 'nome']);
        $desp = [];   // despesas marcadas no cadastro de contas para aparecer no celular
        if (Schema::connection($db->getName())->hasColumn('conta', 'cupom_celular')) { $desp = $db->table('conta')->where('cupom_celular', 1)->orderBy('Conta')->get(['Cod', 'Conta'])->map(function ($x) { return ['id' => (int) $x->Cod, 'nome' => trim($x->Conta)]; })->all(); }
        $out = ['despesas' => $desp, 'empreendimento' => $e ? trim(($e->codigo ?? '') . ' ' . ($e->nome ?? '')) : '', 'rotulo' => $l->rotulo, 'expira_em' => $l->expira_em, 'chave' => null];
        if ($chave !== null) { $out['chave'] = self::lerChave($db, (int) $l->emp_id, $chave); }
        return $out;
    }

    /**
     * Valor e dia que o próprio QR Code traz, quando traz: só o QR de contingência offline (chave|2|tpAmb|dia|vNF|...) e o modelo antigo
     * em consulta (?chNFe=...&dhEmi=...&vNF=...). O QR comum (online) só tem a chave, então valor e dia não vêm dele.
     * @return array{valor: ?float, emissao: ?string}
     */
    public static function dadosDoQr(string $texto): array
    {
        $t = trim($texto); $valor = null; $emissao = null;
        if (preg_match('/[?&]vNF=([0-9]+(?:[.,][0-9]+)?)/i', $t, $m)) { $valor = (float) str_replace(',', '.', $m[1]); }
        if (preg_match('/[?&]dhEmi=([0-9A-Za-z:+\-]+)/', $t, $m)) {
            $s = $m[1];
            if (ctype_xdigit($s) && strlen($s) >= 40 && strlen($s) % 2 === 0) { $s = (string) @hex2bin($s); }
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $d) && checkdate((int) $d[2], (int) $d[3], (int) $d[1])) { $emissao = $d[1] . '-' . $d[2] . '-' . $d[3]; }
        }
        if ($valor === null && preg_match('/(?<!\d)(\d{44})\|\d\|[12]\|(\d{2})\|([0-9]+(?:[.,][0-9]+)?)\|/', $t, $m)) {
            $valor = (float) str_replace(',', '.', $m[3]);
            $ano = 2000 + (int) substr($m[1], 2, 2); $mes = (int) substr($m[1], 4, 2); $dia = (int) $m[2];
            if (checkdate($mes, $dia, $ano)) { $emissao = sprintf('%04d-%02d-%02d', $ano, $mes, $dia); }
        }
        return ['valor' => $valor !== null && $valor > 0 ? round($valor, 2) : null, 'emissao' => $emissao];
    }

    /** CNPJ com 14 dígitos e dígitos verificadores corretos. */
    public static function cnpjValido(string $c): bool
    {
        $c = preg_replace('/\D+/', '', $c);
        if (strlen($c) !== 14 || preg_match('/^(\d)\1{13}$/', $c)) { return false; }
        foreach ([12, 13] as $n) {
            $soma = 0; $pesos = $n === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            for ($i = 0; $i < $n; $i++) { $soma += (int) $c[$i] * $pesos[$i]; }
            $d = $soma % 11 < 2 ? 0 : 11 - $soma % 11;
            if ((int) $c[$n] !== $d) { return false; }
        }
        return true;
    }

    public static function cnpjFormatado(string $c): string
    {
        $c = preg_replace('/\D+/', '', $c);
        return strlen($c) === 14 ? preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $c) : $c;
    }

    /**
     * Consulta pública do CNPJ (BrasilAPI). Só o CNPJ do estabelecimento sai daqui; nada do usuário nem da empresa.
     * Guarda 30 dias; falha ou CNPJ desconhecido guarda 1 hora para não insistir. Devolve null se não achou.
     * @return ?array{razao: string, fantasia: string, uf: string, mun: string, bairro: string, ender: string, cep: string, fone: string, email: string, situacao: string}
     */
    public static function consultaCnpj(string $cnpj): ?array
    {
        $cnpj = preg_replace('/\D+/', '', $cnpj);
        if (!self::cnpjValido($cnpj)) { return null; }
        $k = 'sup_cnpj_' . $cnpj;
        $c = \Illuminate\Support\Facades\Cache::get($k);
        if ($c !== null) { return $c ?: null; }
        try {
            $r = \Illuminate\Support\Facades\Http::timeout(6)->acceptJson()->get('https://brasilapi.com.br/api/cnpj/v1/' . $cnpj);
            if ($r->successful() && trim((string) $r->json('razao_social')) !== '') {
                $j = $r->json();
                $out = ['razao' => trim((string) $j['razao_social']), 'fantasia' => trim((string) ($j['nome_fantasia'] ?? '')), 'uf' => (string) ($j['uf'] ?? ''), 'mun' => (string) ($j['municipio'] ?? ''), 'bairro' => (string) ($j['bairro'] ?? ''),
                    'ender' => trim(($j['descricao_tipo_de_logradouro'] ?? '') . ' ' . ($j['logradouro'] ?? '') . ', ' . ($j['numero'] ?? ''), ' ,'), 'cep' => (string) ($j['cep'] ?? ''), 'fone' => (string) ($j['ddd_telefone_1'] ?? ''),
                    'email' => (string) ($j['email'] ?? ''), 'situacao' => (string) ($j['descricao_situacao_cadastral'] ?? '')];
                \Illuminate\Support\Facades\Cache::put($k, $out, now()->addDays(30));
                return $out;
            }
            \Illuminate\Support\Facades\Cache::put($k, false, now()->addHour());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Cache::put($k, false, now()->addMinutes(10));
        }
        return null;
    }

    /** Cadastro (cli) com este CNPJ exato. */
    public static function cadastroPorCnpj(ConnectionInterface $db, string $cnpj): ?object
    {
        $cnpj = preg_replace('/\D+/', '', $cnpj);
        if (strlen($cnpj) !== 14) { return null; }
        return $db->table('cli')->select('Cod', 'Razao')->whereRaw("REPLACE(REPLACE(REPLACE(Cnpj,'.',''),'/',''),'-','') = ?", [$cnpj])->orderByDesc('Forn')->first() ?: null;
    }

    /** Outros cadastros da mesma empresa (mesma raiz de 8 dígitos: matriz e filiais), fora o CNPJ exato. */
    public static function cadastrosDaRaiz(ConnectionInterface $db, string $cnpj): array
    {
        $cnpj = preg_replace('/\D+/', '', $cnpj);
        if (strlen($cnpj) !== 14) { return []; }
        return $db->table('cli')->select('Cod', 'Razao', 'Nome', 'Cnpj', 'Forn')
            ->whereRaw("REPLACE(REPLACE(REPLACE(Cnpj,'.',''),'/',''),'-','') LIKE ?", [substr($cnpj, 0, 8) . '%'])
            ->whereRaw("REPLACE(REPLACE(REPLACE(Cnpj,'.',''),'/',''),'-','') <> ?", [$cnpj])->orderBy('Razao')->limit(20)->get()
            ->map(function ($x) { return ['Cod' => (int) $x->Cod, 'Razao' => trim($x->Razao), 'Cnpj' => $x->Cnpj, 'Forn' => (int) $x->Forn]; })->all();
    }

    /** CNPJ digitado ou lido: o que se sabe dele (cadastro daqui ou consulta pública). Para a tela do celular. */
    public static function lerCnpj(ConnectionInterface $db, string $cnpj): array
    {
        $d = preg_replace('/\D+/', '', $cnpj);
        if (!self::cnpjValido($d)) { throw new TerrenoException('Este CNPJ não é válido. Confira os números ou deixe em branco.'); }
        $f = self::cadastroPorCnpj($db, $d);
        $q = $f ? null : self::consultaCnpj($d);
        return ['cnpj' => $d, 'fornecedor_cli' => $f ? (int) $f->Cod : null, 'fornecedor_nome' => $f ? trim($f->Razao) : null, 'nome_receita' => $q ? ($q['fantasia'] !== '' ? $q['fantasia'] : $q['razao']) : null, 'razao_receita' => $q['razao'] ?? null];
    }

    /** O que se descobre pela chave: fornecedor cadastrado pelo CNPJ, número, série, e se o cupom já foi enviado/lançado. */
    public static function lerChave(ConnectionInterface $db, int $empId, string $chave): array
    {
        if (!self::chaveValida($chave)) { throw new TerrenoException('Esta chave de acesso não é válida. Confira o QR Code ou digite o valor sem ler a chave.'); }
        $d = self::dadosDaChave($chave);
        $f = $db->table('cli')->select('Cod', 'Razao')->whereRaw("REPLACE(REPLACE(REPLACE(Cnpj,'.',''),'/',''),'-','') = ?", [$d['cnpj']])->orderByDesc('Forn')->first();
        $q = $f ? null : self::consultaCnpj($d['cnpj']);   // não está no cadastro: pergunta o nome ao CNPJ (consulta pública, só o CNPJ sai daqui)
        $nomeReceita = $q ? ($q['fantasia'] !== '' ? $q['fantasia'] : $q['razao']) : null;
        $dup = null;
        if ($db->table('sup_cupons')->where('chave_acesso', $chave)->whereIn('situacao', ['PENDENTE', 'LANCADO'])->exists()) { $dup = 'Este cupom já foi enviado.'; }
        elseif ($db->table('sup_notas')->where('chave_acesso', $chave)->where('situacao', 'LANCADA')->exists()) { $dup = 'Esta nota já foi lançada no sistema.'; }
        return ['chave' => $chave, 'cnpj' => $d['cnpj'], 'numero' => $d['numero'], 'serie' => $d['serie'], 'mes' => '20' . substr($d['aamm'], 0, 2) . '-' . substr($d['aamm'], 2, 2), 'modelo' => $d['modelo'],
            'fornecedor_cli' => $f ? (int) $f->Cod : null, 'fornecedor_nome' => $f ? trim($f->Razao) : null, 'nome_receita' => $nomeReceita, 'duplicado' => $dup];
    }

    /** Recebe o envio do celular. Só grava um cupom PENDENTE e a foto; nada vai para o financeiro daqui. */
    public static function receber(ConnectionInterface $db, object $l, array $in, ?UploadedFile $foto, ?string $ip): int
    {
        if ((int) $db->table('sup_cupons')->where('link_id', $l->id)->count() >= self::ENVIOS_POR_LINK) { throw new TerrenoException('Este link atingiu o limite de envios. Peça um novo ao financeiro.', 429); }
        if (!$foto || !$foto->isValid()) { throw new TerrenoException('Tire a foto do cupom.'); }
        if ($foto->getSize() > self::MAX_FOTO_KB * 1024) { throw new TerrenoException('A foto passa de ' . (self::MAX_FOTO_KB / 1024) . ' MB. Tire de novo.'); }
        $info = @getimagesize($foto->getRealPath());
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) { throw new TerrenoException('Envie a foto em JPG, PNG ou WEBP.'); }
        $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]];

        $valor = self::dinheiro($in['valor'] ?? '');
        if ($valor <= 0) { throw new TerrenoException('Informe o valor total do cupom.'); }
        if ($valor > 99999.99) { throw new TerrenoException('O valor passa de R$ 99.999,99: lance esta compra pelo financeiro.'); }
        $emissao = (string) ($in['emissao'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $emissao) || strtotime($emissao) === false || $emissao > date('Y-m-d') || $emissao < date('Y-m-d', strtotime('-60 days'))) { throw new TerrenoException('Informe a data da compra (dos últimos 60 dias, não futura).'); }
        $quem = trim(mb_substr((string) ($in['nome'] ?? ''), 0, 80));
        if (mb_strlen($quem) < 2) { throw new TerrenoException('Informe o seu nome.'); }
        $desc = trim(mb_substr((string) ($in['descricao'] ?? ''), 0, 255));
        if (mb_strlen($desc) < 3) { throw new TerrenoException('Diga em poucas palavras o que foi comprado.'); }

        $contaId = (int) ($in['conta_id'] ?? 0) ?: null;
        $temDespesas = Schema::connection($db->getName())->hasColumn('conta', 'cupom_celular') && $db->table('conta')->where('cupom_celular', 1)->exists();
        if ($temDespesas && !$contaId) { throw new TerrenoException('Escolha o tipo de despesa.'); }   // com despesas marcadas para o celular, a escolha é obrigatória   // despesa escolhida no celular (opcional): só vale se estiver marcada para o celular
        if ($contaId && !(Schema::connection($db->getName())->hasColumn('conta', 'cupom_celular') && $db->table('conta')->where('Cod', $contaId)->where('cupom_celular', 1)->exists())) { throw new TerrenoException('Esse tipo de despesa não está disponível. Escolha outro.'); }
        $chave = null; $cnpj = null; $cli = null; $nomeForn = trim(mb_substr((string) ($in['fornecedor'] ?? ''), 0, 150)); $serie = null;
        $numero = mb_substr(preg_replace('/\D+/', '', (string) ($in['numero'] ?? '')), 0, 9) ?: null;   // sem QR Code, vale o número digitado
        $c = self::chaveDoTexto((string) ($in['chave'] ?? ''));
        if ($c !== null) {
            $x = self::lerChave($db, (int) $l->emp_id, $c);
            if ($x['duplicado']) { throw new TerrenoException($x['duplicado']); }
            $chave = $c; $cnpj = $x['cnpj']; $cli = $x['fornecedor_cli']; $numero = $x['numero']; $serie = $x['serie'];
            if ($x['fornecedor_nome']) { $nomeForn = $x['fornecedor_nome']; }
        }
        if ($c === null) {   // sem QR Code: o CNPJ digitado vale, mas é opcional
            $dg = preg_replace('/\D+/', '', (string) ($in['cnpj'] ?? ''));
            if ($dg !== '') {
                if (!self::cnpjValido($dg)) { throw new TerrenoException('O CNPJ informado não é válido. Confira ou deixe em branco.'); }
                $cnpj = $dg; $f = self::cadastroPorCnpj($db, $dg);
                if ($f) { $cli = (int) $f->Cod; $nomeForn = trim($f->Razao); }
            }
        }
        if ($nomeForn === '') { throw new TerrenoException('Informe o nome do estabelecimento (ou leia o QR Code do cupom).'); }

        $id = (int) $db->table('sup_cupons')->insertGetId(['emp_id' => $l->emp_id, 'link_id' => $l->id, 'situacao' => 'PENDENTE', 'chave_acesso' => $chave, 'cnpj_emitente' => $cnpj, 'fornecedor_cli' => $cli,
            'fornecedor_nome' => $nomeForn, 'numero' => $numero, 'serie' => $serie, 'emissao' => $emissao, 'valor' => $valor, 'descricao' => $desc, 'conta_id' => $contaId, 'enviado_por' => $quem, 'enviado_em' => now(), 'ip' => $ip, 'created_at' => now(), 'updated_at' => now()]);
        $cam = 'suprimentos/' . $db->getName() . '/' . (int) $l->emp_id . '/cupons/' . $id . '.' . $ext;
        try {
            Storage::disk('local')->put($cam, file_get_contents($foto->getRealPath()));
            $db->table('sup_cupons')->where('id', $id)->update(['foto_caminho' => $cam]);
        } catch (\Throwable $e) {
            $db->table('sup_cupons')->where('id', $id)->delete();
            throw new TerrenoException('Não foi possível guardar a foto. Tente novamente.', 500);
        }
        $db->table('sup_cupom_links')->where('id', $l->id)->increment('envios');
        return $id;
    }

    private static function dinheiro($v): float
    {
        $t = trim((string) $v);
        if ($t === '') { return 0.0; }
        if (str_contains($t, ',')) { $t = str_replace('.', '', $t); $t = str_replace(',', '.', $t); }
        return is_numeric($t) ? round((float) $t, 2) : 0.0;
    }

    // ------------------------------------------------------------------ lado do sistema (com login)

    /** Gera o link do celular. Devolve o token completo (só aparece agora; depois só o hash existe). */
    public function gerarLink(int $empId, ?string $rotulo, int $horas): array
    {
        $this->exigir('gerar_link_cupom');
        $this->empAcesso($empId);
        $db = $this->db();
        if (!Schema::connection($db->getName())->hasTable('sup_cupom_links')) { throw new TerrenoException('As tabelas do cupom ainda não foram criadas nesta empresa.'); }
        $horas = max(1, min(72, $horas));
        [$token, $hash] = self::linkToken($db->getName());
        $exp = now()->addHours($horas);
        $id = (int) $db->table('sup_cupom_links')->insertGetId(['emp_id' => $empId, 'hash' => $hash, 'rotulo' => $this->txt($rotulo, 120), 'expira_em' => $exp, 'ativo' => 1, 'criado_por_id' => auth()->id(), 'criado_por' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
        $this->registrar($empId, 'LINK DE CUPOM GERADO', null, ['rotulo' => $rotulo, 'horas' => $horas], null, null, null, 'cupom_link', $id);
        return ['token' => $token, 'expira_em' => $exp->format('Y-m-d H:i:s')];
    }

    /** Cancela os links ativos do empreendimento (o antigo para de abrir). */
    public function cancelarLinks(int $empId): int
    {
        $this->exigir('gerar_link_cupom');
        $this->empAcesso($empId);
        $n = $this->db()->table('sup_cupom_links')->where('emp_id', $empId)->where('ativo', 1)->update(['ativo' => 0, 'updated_at' => now()]);
        if ($n) { $this->registrar($empId, 'LINKS DE CUPOM CANCELADOS', null, ['links' => $n]); }
        return (int) $n;
    }

    public function listar(int $empId, string $situacao = 'PENDENTE'): array
    {
        $this->exigir('conferir_cupom');
        $this->empAcesso($empId);
        $db = $this->db();
        if (!Schema::connection($db->getName())->hasTable('sup_cupons')) { return ['itens' => [], 'pendentes' => 0, 'instalado' => false]; }
        $q = $db->table('sup_cupons')->where('emp_id', $empId);
        if ($situacao !== 'TODOS') { $q->where('situacao', $situacao); }
        $itens = $q->orderByDesc('id')->limit(200)->get();
        return ['instalado' => true, 'pendentes' => (int) $db->table('sup_cupons')->where('emp_id', $empId)->where('situacao', 'PENDENTE')->count(), 'itens' => $itens->map(function ($c) {
            return ['id' => (int) $c->id, 'situacao' => $c->situacao, 'fornecedor_cli' => $c->fornecedor_cli ? (int) $c->fornecedor_cli : null, 'fornecedor_nome' => $c->fornecedor_nome, 'numero' => $c->numero, 'serie' => $c->serie, 'chave' => $c->chave_acesso, 'cnpj' => $c->cnpj_emitente,
                'emissao' => $c->emissao, 'valor' => (float) $c->valor, 'conta_id' => $c->conta_id ? (int) $c->conta_id : null, 'descricao' => $c->descricao, 'enviado_por' => $c->enviado_por, 'enviado_em' => $c->enviado_em, 'foto' => (bool) $c->foto_caminho,
                'conferido_por' => $c->conferido_por, 'conferido_em' => $c->conferido_em, 'motivo' => $c->motivo_recusa, 'fluxo_n' => $c->fluxo_n];
        })->all()];
    }

    /** Busca no cadastro de clientes/fornecedores para o financeiro escolher o fornecedor do cupom (inclui quem ainda não está marcado como fornecedor). */
    public function buscarFornecedor(int $empId, string $q): array
    {
        $this->exigir('conferir_cupom');
        $this->empAcesso($empId);
        $q = trim($q); if (mb_strlen($q) < 2) { return []; }
        $esc = str_replace(['%', '_'], ['\\%', '\\_'], $q);
        $dig = preg_replace('/\D+/', '', $q);
        $palavras = array_values(array_filter(preg_split('/\s+/', $esc), function ($p) { return $p !== ''; }));
        $qb = $this->db()->table('cli')->where(function ($w) use ($palavras, $esc, $dig) {
            $w->where(function ($n) use ($palavras) { foreach ($palavras as $p) { $n->where(function ($z) use ($p) { $z->where('Razao', 'like', '%' . $p . '%')->orWhere('Nome', 'like', '%' . $p . '%'); }); } });
            if (strlen($dig) >= 3) { $w->orWhere('Cnpj', 'like', '%' . $dig . '%'); }
            if (ctype_digit($dig) && $dig !== '' && strlen($dig) <= 9) { $w->orWhere('Cod', $dig); }
        });
        return $qb->orderByDesc('Forn')->orderByRaw('CASE WHEN Razao LIKE ? THEN 0 ELSE 1 END', [$esc . '%'])->orderBy('Razao')->limit(20)->get(['Cod', 'Razao', 'Nome', 'Cnpj'])->all();
    }

    /** Para a conferência: o cadastro do CNPJ do cupom, outros cadastros da mesma raiz (matriz/filiais) e o nome pela consulta pública. */
    public function cadastroDoCupom(int $empId, int $id, bool $comRaiz): array
    {
        $this->exigir('conferir_cupom');
        $this->empAcesso($empId);
        $db = $this->db();
        $c = $db->table('sup_cupons')->where('id', $id)->where('emp_id', $empId)->first();
        if (!$c) { throw new TerrenoException('Cupom não encontrado.', 404); }
        $cnpj = preg_replace('/\D+/', '', (string) $c->cnpj_emitente);
        $ok = self::cnpjValido($cnpj);
        $f = $ok ? self::cadastroPorCnpj($db, $cnpj) : null;
        $q = $ok && !$f ? self::consultaCnpj($cnpj) : null;
        $emp = null;   // a empresa do empreendimento: para lançar em nome dela quando o cupom não tem CNPJ ou o estabelecimento não está cadastrado
        $nomeEmp = trim((string) $db->table('emp_empreendimentos')->where('id', $empId)->value('empresa_responsavel'));
        if ($nomeEmp !== '') {
            $x = $db->table('cli')->select('Cod', 'Razao')->where('Razao', 'like', str_replace(['%', '_'], ['\\%', '\\_'], rtrim($nomeEmp, '. ')) . '%')->orderByDesc('Forn')->orderBy('Cod')->first();
            if ($x) { $emp = ['Cod' => (int) $x->Cod, 'Razao' => trim($x->Razao)]; }
        }
        return ['empresa' => $emp, 'cnpj' => $ok ? $cnpj : null, 'cnpj_fmt' => $ok ? self::cnpjFormatado($cnpj) : null, 'raiz' => $ok ? preg_replace('/^(\d{2})(\d{3})(\d{3})$/', '$1.$2.$3', substr($cnpj, 0, 8)) : null,
            'cadastro' => $f ? ['Cod' => (int) $f->Cod, 'Razao' => trim($f->Razao)] : null,
            'raiz_cadastros' => $ok && !$f && $comRaiz ? self::cadastrosDaRaiz($db, $cnpj) : [],
            'receita' => $q, 'nome_enviado' => $c->fornecedor_nome];
    }

    /** Cadastra o estabelecimento do cupom como fornecedor (cli), com os dados da consulta pública do CNPJ quando houver. */
    public function cadastrarFornecedor(int $empId, int $id, array $in): array
    {
        $this->exigir('conferir_cupom');
        $this->empAcesso($empId);
        $db = $this->db();
        $c = $db->table('sup_cupons')->where('id', $id)->where('emp_id', $empId)->first();
        if (!$c) { throw new TerrenoException('Cupom não encontrado.', 404); }
        if ($c->situacao !== 'PENDENTE') { throw new TerrenoException('Este cupom já foi conferido.'); }
        $cnpj = preg_replace('/\D+/', '', (string) $c->cnpj_emitente); $ok = self::cnpjValido($cnpj);
        if ($ok && ($f = self::cadastroPorCnpj($db, $cnpj))) {
            $db->table('sup_cupons')->where('id', $id)->update(['fornecedor_cli' => (int) $f->Cod, 'fornecedor_nome' => mb_substr(trim($f->Razao), 0, 150), 'updated_at' => now()]);
            return ['cod' => (int) $f->Cod, 'razao' => trim($f->Razao), 'criado' => false];
        }
        $q = $ok ? self::consultaCnpj($cnpj) : null;
        $razao = trim(mb_substr((string) ($in['nome'] ?? ''), 0, 50)) ?: ($q ? mb_substr($q['razao'], 0, 50) : trim(mb_substr((string) $c->fornecedor_nome, 0, 50)));
        if (mb_strlen($razao) < 3) { throw new TerrenoException('Informe o nome do fornecedor para cadastrar.'); }
        $cod = (int) $db->table('cli')->max('Cod') + 1;
        $fantasia = $q && $q['fantasia'] !== '' ? $q['fantasia'] : $razao;
        $db->table('cli')->insert(array_filter(['Cod' => $cod, 'Razao' => $razao, 'Nome' => mb_substr($fantasia, 0, 50), 'Cnpj' => $ok ? self::cnpjFormatado($cnpj) : null, 'Forn' => -1,
            'Ender' => $q ? mb_substr($q['ender'], 0, 50) : null, 'Bairro' => $q ? mb_substr($q['bairro'], 0, 30) : null, 'Mun' => $q ? mb_substr($q['mun'], 0, 30) : null, 'Uf' => $q ? mb_substr($q['uf'], 0, 2) : null,
            'Cep' => $q ? mb_substr($q['cep'], 0, 10) : null, 'Fone' => $q ? mb_substr($q['fone'], 0, 30) : null, 'Email' => $q ? mb_substr($q['email'], 0, 50) : null,
            'Obs' => 'Cadastrado pela conferência de cupom ' . ($c->numero ?: $c->id), 'created_at' => now(), 'updated_at' => now()], function ($v) { return $v !== null && $v !== ''; }));
        $db->table('sup_cupons')->where('id', $id)->update(['fornecedor_cli' => $cod, 'fornecedor_nome' => mb_substr($razao, 0, 150), 'updated_at' => now()]);
        $this->registrar($empId, 'FORNECEDOR CADASTRADO PELO CUPOM', null, ['cod' => $cod, 'razao' => $razao, 'cnpj' => $ok ? $cnpj : null, 'origem' => $q ? 'consulta do CNPJ' : 'nome informado'], null, null, null, 'cupom', $id);
        return ['cod' => $cod, 'razao' => $razao, 'criado' => true];
    }

    /** Foto guardada: [conteúdo, mime]. */
    public function foto(int $empId, int $id): array
    {
        $this->exigir('conferir_cupom');
        $this->empAcesso($empId);
        $c = $this->db()->table('sup_cupons')->where('id', $id)->where('emp_id', $empId)->first();
        if (!$c || !$c->foto_caminho || !Storage::disk('local')->exists($c->foto_caminho)) { throw new TerrenoException('Foto não encontrada.', 404); }
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][strtolower(pathinfo($c->foto_caminho, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
        return [Storage::disk('local')->get($c->foto_caminho), $mime];
    }

    /** Confere o cupom e lança o título a pagar (uma parcela, à vista na data informada), na mesma transação do Contas a Pagar. */
    public function lancar(int $empId, int $id, array $in): int
    {
        $this->exigir('conferir_cupom');
        return (int) $this->tx(function ($desfazer) use ($empId, $id, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $cfg = config('suprimentos');
            CentroCustoGuarda::exigir($db, $e, 'SupCupomService::lancar');
            $c = $db->table('sup_cupons')->where('id', $id)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$c) { throw new TerrenoException('Cupom não encontrado.', 404); }
            if ($c->situacao !== 'PENDENTE') { throw new TerrenoException('Este cupom já foi ' . ($c->situacao === 'LANCADO' ? 'lançado' : 'recusado') . '.'); }
            $cli = (int) ($in['fornecedor_cli'] ?? 0);
            $forn = $cli ? $db->table('cli')->where('Cod', $cli)->first(['Cod', 'Razao']) : null;
            if (!$forn) { throw new TerrenoException('Escolha o fornecedor cadastrado.'); }
            $conta = (int) ($in['conta_id'] ?? 0);
            if (!$conta || !$db->table('conta')->where('Cod', $conta)->exists()) { throw new TerrenoException('Escolha a conta do plano de contas.'); }
            $valor = round($this->num($in['valor'] ?? 0), 2);
            if ($valor <= 0) { throw new TerrenoException('O valor deve ser maior que zero.'); }
            $emissao = (string) ($in['emissao'] ?? ''); $venc = (string) ($in['vencimento'] ?? '') ?: $emissao;
            if (!$this->dataValida($emissao) || $emissao > date('Y-m-d')) { throw new TerrenoException('Informe a data da compra (válida e não futura).'); }
            if (!$this->dataValida($venc) || $venc < $emissao) { throw new TerrenoException('O vencimento não pode ser anterior à data da compra.'); }
            if ($c->chave_acesso && $db->table('sup_notas')->where('chave_acesso', $c->chave_acesso)->where('situacao', 'LANCADA')->exists()) { throw new TerrenoException('Esta nota já foi lançada no sistema.'); }
            $numero = trim((string) ($c->numero ?: '')); $doc = $numero !== '' ? $numero : 'CUP' . $c->id;
            $estab = trim((string) $c->fornecedor_nome); $mesmo = $estab === '' || mb_strtoupper($estab) === mb_strtoupper(trim($forn->Razao));
            $obs = mb_substr('Cupom enviado por ' . $c->enviado_por . ($mesmo ? '' : ' (estabelecimento: ' . mb_substr($estab, 0, 40) . ($c->cnpj_emitente ? ', CNPJ ' . self::cnpjFormatado((string) $c->cnpj_emitente) : '') . ')') . ': ' . $c->descricao, 0, 199);
            $titulo = ['NF' => (int) preg_replace('/\D+/', '', $numero) ?: 0, 'Dpl' => mb_substr($doc . '/1', 0, 13), 'Fornecedor' => (int) $forn->Cod, 'Desp' => $conta, 'Valor' => -$valor, 'DataCom' => $emissao, 'DataVenc' => $venc,
                'CodCa' => (int) $e->ca_cod, 'Obs' => $obs, 'Lanc' => $cfg['nota_conta_lanc'], 'Tipo' => 'DÉBITO', 'CodSerie' => 1];
            $chaveP = 'C' . $c->id . '-1';
            $fn = FluxoPonte::de($db)->lancar('SUP_CUPOM', $chaveP, $titulo, $desfazer, $empId);
            app(FinPagarService::class)->espelharEmTransacao($e, ['origem_tipo' => 'SUP_CUPOM', 'origem_id' => (int) $c->id, 'fornecedor_cli' => (int) $forn->Cod, 'descricao' => 'Cupom ' . $doc],
                ['origem_tipo' => 'SUP_CUPOM', 'origem_chave' => $chaveP, 'ordem' => 1, 'tipo' => 'NOTA', 'descricao' => 'Cupom ' . $doc . ' — ' . mb_substr($c->descricao, 0, 80), 'vencimento' => $venc, 'valor_original' => $valor,
                    'fluxo_n' => $fn, 'fornecedor_cli' => (int) $forn->Cod, 'conta_id' => $conta], 'SupCupomService::lancar');
            $db->table('sup_cupons')->where('id', $c->id)->update(['situacao' => 'LANCADO', 'fornecedor_cli' => (int) $forn->Cod, 'fornecedor_nome' => mb_substr(trim($forn->Razao), 0, 150), 'conta_id' => $conta, 'valor' => $valor, 'emissao' => $emissao,
                'fluxo_n' => $fn, 'conferido_por_id' => auth()->id(), 'conferido_por' => $this->usuario(), 'conferido_em' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'CUPOM LANÇADO', ['valor' => (float) $c->valor], ['valor' => $valor, 'fornecedor' => trim($forn->Razao), 'fluxo' => $fn, 'enviado_por' => $c->enviado_por], null, null, null, 'cupom', (int) $c->id);
            return (int) $fn;
        });
    }

    /**
     * Elimina cupons ainda sem título no financeiro (pendentes ou recusados), com a foto. Cupom já lançado não sai por aqui:
     * o título dele existe no financeiro. Fica registro na auditoria com o que foi eliminado.
     * @return array{eliminados: int, ignorados: int}
     */
    public function eliminar(int $empId, array $ids): array
    {
        $this->exigir('conferir_cupom');
        $this->empAcesso($empId);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) { throw new TerrenoException('Escolha ao menos um cupom.'); }
        if (count($ids) > 200) { throw new TerrenoException('Elimine no máximo 200 cupons de cada vez.'); }
        $db = $this->db();
        $linhas = $db->table('sup_cupons')->where('emp_id', $empId)->whereIn('id', $ids)->whereIn('situacao', ['PENDENTE', 'RECUSADO'])->whereNull('fluxo_n')->get();
        if ($linhas->isEmpty()) { throw new TerrenoException('Nenhum destes cupons pode ser eliminado (cupom já lançado só se desfaz pelo título no financeiro).'); }
        foreach ($linhas as $c) {
            $db->table('sup_cupons')->where('id', $c->id)->delete();
            if ($c->foto_caminho) { try { Storage::disk('local')->delete($c->foto_caminho); } catch (\Throwable $e) {} }
            $this->registrar($empId, 'CUPOM ELIMINADO', ['situacao' => $c->situacao, 'valor' => (float) $c->valor, 'estabelecimento' => $c->fornecedor_nome, 'cnpj' => $c->cnpj_emitente, 'numero' => $c->numero, 'enviado_por' => $c->enviado_por, 'descricao' => $c->descricao], null, null, null, null, 'cupom', (int) $c->id);
        }
        return ['eliminados' => $linhas->count(), 'ignorados' => count($ids) - $linhas->count()];
    }

    public function recusar(int $empId, int $id, string $motivo): void
    {
        $this->exigir('conferir_cupom');
        $this->empAcesso($empId);
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 5) { throw new TerrenoException('Diga o motivo da recusa (ao menos 5 letras).'); }
        $db = $this->db();
        $n = $db->table('sup_cupons')->where('id', $id)->where('emp_id', $empId)->where('situacao', 'PENDENTE')->update(['situacao' => 'RECUSADO', 'motivo_recusa' => mb_substr($motivo, 0, 255), 'conferido_por_id' => auth()->id(), 'conferido_por' => $this->usuario(), 'conferido_em' => now(), 'updated_at' => now()]);
        if (!$n) { throw new TerrenoException('Este cupom não está pendente.'); }
        $this->registrar($empId, 'CUPOM RECUSADO', null, ['motivo' => $motivo], null, null, null, 'cupom', $id);
    }
}
