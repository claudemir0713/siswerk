<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;

/**
 * Modelo de texto do contrato, editável por tela. Vale para todos os tipos ('TODOS') ou, se existir, para um tipo específico.
 * Ordem de escolha: modelo do tipo > modelo de todos > modelo padrão do sistema. O texto usa campos entre chaves duplas, por
 * exemplo {{contratada}} e {{valor}}, trocados pelos dados do contrato ao gerar a minuta.
 */
class SupContratoModelo extends SupBase
{
    /** Campos disponíveis: nome => [descrição, exemplo]. */
    public static function variaveis(): array
    {
        return [
            'numero' => ['Número do contrato', 'SUPCT-153-00001'],
            'versao' => ['Versão da minuta', '1'],
            'tipo' => ['Tipo do contrato', 'Prestação de serviço'],
            'tipo_maiusculo' => ['Tipo em maiúsculas', 'PRESTAÇÃO DE SERVIÇO'],
            'empreendimento' => ['Código e nome do empreendimento', 'EMP-2026-001 — LUGANO'],
            'endereco_empreendimento' => ['Endereço do empreendimento', 'Rua Dom Bosco, Rio do Sul/SC'],
            'contratante' => ['Empresa contratante (cadastro Dados da empresa; SPE do empreendimento, se houver)', 'WERK EMPREENDIMENTOS IMOBILIARIOS LTDA'],
            'contratante_fantasia' => ['Nome fantasia da contratante', 'WERK'],
            'contratante_cnpj' => ['CNPJ da contratante', '14.489.110/0001-73'],
            'contratante_endereco' => ['Endereço da contratante', 'RUA RUY BARBOSA, 505, SALA 02, SUMARE, Itajaí/SC, CEP 89165-513'],
            'contratante_representante' => ['Representante legal da contratante', 'Fulano de Tal'],
            'contratante_telefone' => ['Telefone da contratante', '(47) 3522-3122'],
            'contratante_email' => ['E-mail da contratante', 'contato@empresa.com.br'],
            'contratada' => ['Fornecedor / prestador', 'INGO WEISS E CIA LTDA.'],
            'contratada_cnpj' => ['CNPJ ou CPF da contratada', '00.000.000/0001-00'],
            'contratada_endereco' => ['Endereço da contratada', 'Rua Exemplo, Centro, Rio do Sul/SC'],
            'objeto' => ['Objeto do contrato', 'Serviços hidráulicos'],
            'itens' => ['Lista de itens com quantidade e valores', "  - Serviços hidráulicos: 1 UN x R$ 30.000,00 = R$ 30.000,00"],
            'valor' => ['Valor total (R$)', 'R$ 30.000,00'],
            'valor_extenso' => ['Valor total por extenso', 'trinta mil reais'],
            'prazo_inicio' => ['Início', '01/12/2026'],
            'prazo_fim' => ['Término', '31/12/2030'],
            'cronograma' => ['Cronograma físico-financeiro (parcelas)', "   1) Medição intermediária  80,00%  —  R$ 24.000,00 — Fechamento mensal"],
            'retencao' => ['Retenção contratual', '5,00% de cada pagamento'],
            'garantia' => ['Garantia', '5,00% do valor do contrato'],
            'outras_garantias' => ['Outras garantias (se houver)', 'Seguro-garantia'],
            'conta' => ['Conta do plano de contas', '140 — SERVIÇOS DE TERCEIROS HIDRÁULICO'],
            'aprovacao' => ['Quem aprovou e quando', 'Fulano em 25/12/2026 06:50'],
            'data_hoje' => ['Data de hoje, por extenso', '25 de dezembro de 2026'],
        ];
    }

    /** Campos extras que só existem no termo de aditivo. */
    public static function variaveisAditivo(): array
    {
        return [
            'aditivo_numero' => ['Número do aditivo', '1'],
            'aditivo_tipo' => ['Tipo do aditivo', 'Valor e prazo'],
            'aditivo_motivo' => ['Motivo do aditivo', 'Serviço adicional acordado'],
            'aditivo_alteracoes' => ['Texto das alterações (valor e/ou prazo)', '  Valor: acréscimo de R$ 5.000,00 no item "Serviços" (contrato de R$ 30.000,00 passa a R$ 35.000,00); parcela adicional com vencimento em 10/01/2027.'],
            'valor_anterior' => ['Valor do contrato antes do aditivo', 'R$ 30.000,00'],
            'valor_novo' => ['Valor do contrato depois do aditivo', 'R$ 35.000,00'],
            'prazo_anterior' => ['Término antes do aditivo', '31/12/2030'],
            'prazo_novo' => ['Término depois do aditivo', '31/12/2031'],
            'aditivo_aprovacao' => ['Quem aprovou o aditivo', 'Fulano'],
        ];
    }

    /** Campos permitidos em cada modelo: o termo de aditivo aceita também os campos do aditivo. */
    public static function variaveisDe(string $tipo): array
    {
        return $tipo === 'ADITIVO' ? self::variaveis() + self::variaveisAditivo() : self::variaveis();
    }

    public static function padraoAditivo(): string
    {
        return <<<'TXT'
TERMO ADITIVO Nº {{aditivo_numero}} AO CONTRATO {{numero}}
(versão do termo: {{versao}})

CONTRATANTE: {{contratante}}
CONTRATADA: {{contratada}}
Empreendimento: {{empreendimento}}
Tipo de aditivo: {{aditivo_tipo}}

MOTIVO
{{aditivo_motivo}}

ALTERAÇÕES
{{aditivo_alteracoes}}

As demais cláusulas do contrato permanecem inalteradas.
Aprovação: {{aditivo_aprovacao}}.

{{data_hoje}}.


______________________________          ______________________________
CONTRATANTE                             CONTRATADA
TXT;
    }

    public static function padrao(): string
    {
        return <<<'TXT'
CONTRATO DE {{tipo_maiusculo}} Nº {{numero}}
Minuta V{{versao}}

Pelo presente instrumento particular, de um lado {{contratante}}, inscrita no CNPJ sob nº {{contratante_cnpj}}, com sede em {{contratante_endereco}}, neste ato representada por {{contratante_representante}}, doravante denominada CONTRATANTE, e de outro lado {{contratada}}, inscrita no CNPJ/CPF sob nº {{contratada_cnpj}}, com endereço em {{contratada_endereco}}, doravante denominada CONTRATADA, têm entre si justo e contratado o que segue, para o empreendimento {{empreendimento}}, localizado em {{endereco_empreendimento}}.

CLÁUSULA 1ª — DO OBJETO
{{objeto}}

Itens contratados:
{{itens}}

CLÁUSULA 2ª — DO PREÇO E DA FORMA DE PAGAMENTO
O valor total do contrato é de {{valor}} ({{valor_extenso}}), pago na forma abaixo, mediante o cumprimento da condição de cada parcela ou medição e a apresentação da nota fiscal/documento correspondente:
{{cronograma}}

Parágrafo único. Retenção contratual: {{retencao}}, liberada conforme o contrato.

CLÁUSULA 3ª — DO PRAZO
A execução tem início em {{prazo_inicio}} e término em {{prazo_fim}}.

CLÁUSULA 4ª — DAS GARANTIAS
Garantia: {{garantia}}. Outras garantias: {{outras_garantias}}.

CLÁUSULA 5ª — DAS OBRIGAÇÕES DA CONTRATADA
A CONTRATADA executará o objeto com boa técnica e mão de obra qualificada, responsabilizando-se pelos encargos trabalhistas, previdenciários, fiscais e comerciais, pelo cumprimento das normas de segurança do trabalho, pela emissão de ART/RRT quando exigida e pelos danos que causar à CONTRATANTE ou a terceiros.

CLÁUSULA 6ª — DAS OBRIGAÇÕES DA CONTRATANTE
A CONTRATANTE pagará o preço nas condições acima, fornecerá as informações e o acesso necessários à execução e fiscalizará o andamento dos serviços.

CLÁUSULA 7ª — DAS ALTERAÇÕES
Qualquer alteração de valor ou de prazo só vale por aditivo escrito e assinado pelas partes.

CLÁUSULA 8ª — DA RESCISÃO
O descumprimento de qualquer cláusula autoriza a rescisão, mediante notificação por escrito, sem prejuízo das penalidades previstas em lei.

CLÁUSULA 9ª — DO FORO
Fica eleito o foro da comarca do local da obra para dirimir dúvidas deste contrato.

Aprovação interna: {{aprovacao}}.

{{data_hoje}}.


______________________________          ______________________________
CONTRATANTE                             CONTRATADA
TXT;
    }

    private function tipos(): array { return array_keys(config('suprimentos.tipos_contrato')); }

    private function tipoValido(string $tipo): string
    {
        $tipo = strtoupper(trim($tipo));
        if (!in_array($tipo, array_merge(['TODOS', 'ADITIVO'], $this->tipos()), true)) { throw new TerrenoException('Tipo de contrato inválido.'); }
        return $tipo;
    }

    private function ativoDe(string $tipo)
    {
        return $this->db()->table('sup_contrato_modelos')->where('tipo', $tipo)->where('ativo', 1)->orderByDesc('versao')->first();
    }

    /** Modelo que vale para um tipo de contrato (o de uso, não o de edição). */
    public function vigente(string $tipo): array
    {
        foreach ($tipo === 'ADITIVO' ? ['ADITIVO'] : [$tipo, 'TODOS'] as $t) {
            $m = $this->ativoDe($t);
            if ($m) { return ['conteudo' => (string) $m->conteudo, 'origem' => $t, 'versao' => (int) $m->versao]; }
        }
        return ['conteudo' => $tipo === 'ADITIVO' ? self::padraoAditivo() : self::padrao(), 'origem' => 'PADRAO', 'versao' => 0];
    }

    /** Dados para a tela de edição: lista de modelos e o texto do tipo pedido. */
    public function carregar(string $tipo): array
    {
        $this->exigir('visualizar');
        $tipo = $this->tipoValido($tipo); $db = $this->db(); $tipos = ['TODOS' => 'Contrato — todos os tipos'] + config('suprimentos.tipos_contrato') + ['ADITIVO' => 'Termo de aditivo (todos os contratos)'];
        $lista = [];
        foreach ($tipos as $k => $nome) {
            $m = $this->ativoDe($k);
            $lista[] = ['tipo' => $k, 'nome' => $nome, 'proprio' => (bool) $m, 'versao' => $m ? (int) $m->versao : 0, 'por' => $m ? $m->usuario : null, 'em' => $m ? (string) $m->updated_at : null];
        }
        $atual = $this->ativoDe($tipo); $vig = $this->vigente($tipo);
        $hist = $db->table('sup_contrato_modelos')->where('tipo', $tipo)->orderByDesc('versao')->limit(10)->get(['versao', 'usuario', 'created_at', 'ativo'])->all();
        return ['tipo' => $tipo, 'conteudo' => $vig['conteudo'], 'origem' => $vig['origem'], 'proprio' => (bool) $atual, 'versao' => $atual ? (int) $atual->versao : 0, 'modelos' => $lista, 'historico' => $hist,
            'variaveis' => array_map(function ($k, $v) { return ['nome' => $k, 'descricao' => $v[0], 'exemplo' => $v[1]]; }, array_keys(self::variaveisDe($tipo)), array_values(self::variaveisDe($tipo)))];
    }

    private function limpar(string $t): string
    {
        $t = str_replace(["\r\n", "\r"], "\n", $t);
        $t = preg_replace('/[^\P{C}\n\t]+/u', '', $t);
        return rtrim($t);
    }

    private function campos(string $texto): array
    {
        preg_match_all('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', $texto, $m);
        return array_values(array_unique(array_map('strtolower', $m[1])));
    }

    public function salvar(int $empId, string $tipo, string $conteudo): array
    {
        $this->exigir('ativar_contrato');
        $tipo = $this->tipoValido($tipo); $t = $this->limpar($conteudo); $conhecidos = array_keys(self::variaveisDe($tipo));
        $erros = [];
        if (mb_strlen($t) < 200) { $erros[] = 'O modelo está curto demais (mínimo de 200 caracteres).'; }
        if (mb_strlen($t) > 60000) { $erros[] = 'O modelo passou de 60.000 caracteres.'; }
        $desc = array_values(array_diff($this->campos($t), $conhecidos));
        if ($desc) { $erros[] = 'Campo(s) que não existem: {{' . implode('}}, {{', $desc) . '}}. Use a lista de campos ao lado.'; }
        foreach ($tipo === 'ADITIVO' ? ['contratada', 'aditivo_alteracoes'] : ['objeto', 'valor', 'contratada'] as $obrig) { if (!in_array($obrig, $this->campos($t), true)) { $erros[] = 'O modelo precisa conter o campo {{' . $obrig . '}}.'; } }
        if ($erros) { throw new TerrenoException($erros); }
        return $this->tx(function () use ($empId, $tipo, $t) {
            $db = $this->db(); $ver = (int) $db->table('sup_contrato_modelos')->where('tipo', $tipo)->max('versao') + 1;
            $db->table('sup_contrato_modelos')->where('tipo', $tipo)->update(['ativo' => 0]);
            $db->table('sup_contrato_modelos')->insert(['tipo' => $tipo, 'versao' => $ver, 'conteudo' => $t, 'ativo' => 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'CONTRATO: MODELO DE TEXTO ALTERADO', null, ['tipo' => $tipo, 'versao' => $ver], null, null, null, 'CONTRATO_MODELO', null);
            return ['versao' => $ver];
        });
    }

    /** Volta ao modelo anterior da escolha: desativa o modelo próprio do tipo (cai para "todos" ou para o padrão do sistema). */
    public function restaurar(int $empId, string $tipo): void
    {
        $this->exigir('ativar_contrato');
        $tipo = $this->tipoValido($tipo);
        $this->tx(function () use ($empId, $tipo) {
            $this->db()->table('sup_contrato_modelos')->where('tipo', $tipo)->update(['ativo' => 0]);
            $this->registrar($empId, 'CONTRATO: MODELO DE TEXTO RESTAURADO', null, ['tipo' => $tipo], null, null, null, 'CONTRATO_MODELO', null);
        });
    }

    // ------------------------------------------------------------------ geração

    /** Dados da empresa (tela Cadastros > Administração > Dados da empresa): quem assina como contratante. */
    private function empresa(): array
    {
        $r = $this->db()->table('empresa')->first();
        $v = function ($k) use ($r) { $x = $r ? trim((string) ($r->$k ?? '')) : ''; return $x; };
        $end = [$v('endereco')]; if ($v('numero') !== '') { $end[0] = trim($end[0] . ', ' . $v('numero'), ', '); }
        if ($v('complemento') !== '') { $end[] = $v('complemento'); } if ($v('bairro') !== '') { $end[] = $v('bairro'); }
        $cid = $v('cidade') . ($v('uf') !== '' ? '/' . $v('uf') : ''); if (trim($cid, '/') !== '') { $end[] = $cid; }
        $txtEnd = implode(', ', array_filter($end, function ($x) { return trim($x) !== ''; })); if ($v('cep') !== '') { $txtEnd .= ($txtEnd !== '' ? ', ' : '') . 'CEP ' . $v('cep'); }
        return ['razao' => $v('razao'), 'fantasia' => $v('fantasia') !== '' ? $v('fantasia') : '—', 'cnpj' => $v('cnpj') !== '' ? $this->doc($v('cnpj')) : '—', 'endereco' => $txtEnd !== '' ? $txtEnd : '—',
            'representante' => $v('representante_legal') !== '' ? $v('representante_legal') : 'seu representante legal', 'telefone' => $v('telefone') !== '' ? $v('telefone') : '—', 'email' => $v('email') !== '' ? $v('email') : '—'];
    }

    /** Quem assina: nome, documento e representante de cada parte, para o PDF. */
    public function partes(int $empId, int $cid): array
    {
        $this->exigir('visualizar');
        $c = $this->contratoDe($empId, $cid); if (!$c) { return []; }
        $d = $this->dados($c, 1); $rep = $d['contratante_representante'];
        return [
            ['papel' => 'CONTRATANTE', 'nome' => $d['contratante'], 'doc' => $d['contratante_cnpj'] !== '—' ? 'CNPJ ' . $d['contratante_cnpj'] : '', 'rep' => $rep !== 'seu representante legal' ? 'Representante: ' . $rep : ''],
            ['papel' => 'CONTRATADA', 'nome' => $d['contratada'], 'doc' => $d['contratada_cnpj'] !== '—' ? 'CNPJ/CPF ' . $d['contratada_cnpj'] : '', 'rep' => ''],
        ];
    }

    private function contratoDe(int $empId, int $id)
    {
        return $this->db()->table('sup_contratos')->where('id', $id)->where('emp_id', $empId)->first();
    }

    private function dtBr($d): string { return $d ? date('d/m/Y', strtotime($d)) : '—'; }
    private function pct($v): string { return number_format((float) $v, 2, ',', '.') . '%'; }
    private function dinheiro($v): string { return 'R$ ' . number_format((float) $v, 2, ',', '.'); }

    private function doc($v): string
    {
        $d = preg_replace('/\D+/', '', (string) $v);
        if (strlen($d) === 14) { return preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $d); }
        if (strlen($d) === 11) { return preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $d); }
        return $d !== '' ? (string) $v : '—';
    }

    /** Valor por extenso em reais (até bilhões). */
    public function extenso(float $v): string
    {
        $cent = (int) round($v * 100); $reais = intdiv($cent, 100); $c = $cent % 100;
        $un = ['zero', 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove', 'dez', 'onze', 'doze', 'treze', 'quatorze', 'quinze', 'dezesseis', 'dezessete', 'dezoito', 'dezenove'];
        $dz = ['', '', 'vinte', 'trinta', 'quarenta', 'cinquenta', 'sessenta', 'setenta', 'oitenta', 'noventa'];
        $ce = ['', 'cento', 'duzentos', 'trezentos', 'quatrocentos', 'quinhentos', 'seiscentos', 'setecentos', 'oitocentos', 'novecentos'];
        $ate999 = function (int $n) use ($un, $dz, $ce): string {
            if ($n === 100) { return 'cem'; }
            $p = [];
            if ($n >= 100) { $p[] = $ce[intdiv($n, 100)]; $n %= 100; }
            if ($n >= 20) { $d = $dz[intdiv($n, 10)]; $u = $n % 10; $p[] = $u ? $d . ' e ' . $un[$u] : $d; }
            elseif ($n > 0) { $p[] = $un[$n]; }
            return implode(' e ', $p);
        };
        $grupos = function (int $n) use ($ate999): string {
            if ($n === 0) { return 'zero'; }
            $nomes = [[1000000000, 'bilhão', 'bilhões'], [1000000, 'milhão', 'milhões'], [1000, 'mil', 'mil']]; $p = []; $ult = 0;
            foreach ($nomes as [$base, $s, $pl]) { if ($n >= $base) { $q = intdiv($n, $base); $n %= $base; $p[] = ($base === 1000 && $q === 1) ? 'mil' : $ate999($q) . ' ' . ($q === 1 ? $s : $pl); $ult = $q; } }
            if ($n > 0) { $p[] = $ate999($n); $ult = $n; }
            if (count($p) === 1) { return $p[0]; }
            $ultimo = array_pop($p); $liga = ($ult < 100 || $ult % 100 === 0) ? ' e ' : ', ';
            return implode(', ', $p) . $liga . $ultimo;
        };
        $partes = [];
        if ($reais > 0 || $c === 0) { $partes[] = $grupos($reais) . ($reais === 1 ? ' real' : ((($reais % 1000000) === 0 && $reais > 0) ? ' de reais' : ' reais')); }
        if ($c > 0) { $partes[] = $grupos($c) . ($c === 1 ? ' centavo' : ' centavos'); }
        return implode(' e ', $partes);
    }

    /** Troca os campos {{nome}} pelos valores. */
    public function renderizar(string $texto, array $v): string
    {
        return preg_replace_callback('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', function ($m) use ($v) { $k = strtolower($m[1]); return array_key_exists($k, $v) ? (string) $v[$k] : $m[0]; }, $texto);
    }

    public function exemplo(string $tipo = 'TODOS'): array
    {
        $r = []; foreach (self::variaveisDe($tipo) as $k => $x) { $r[$k] = $x[1]; }
        return $r;
    }

    /** Valores reais de um contrato. */
    public function dados($c, int $versao): array
    {
        $db = $this->db(); $cfg = config('suprimentos');
        $e = $db->table('emp_empreendimentos')->where('id', $c->emp_id)->first(['codigo', 'nome', 'endereco', 'empresa_responsavel', 'modelo_societario', 'spe_razao', 'spe_cnpj']);
        $f = $db->table('cli')->where('Cod', $c->fornecedor_cli)->first(['Cnpj', 'Ender', 'Bairro', 'Mun', 'Uf']);
        $conta = $db->table('conta')->where('Cod', $c->conta_id)->value('Conta');
        $spe = $e && $e->spe_razao;
        $emp = $this->empresa();
        $ctnRazao = $spe ? $e->spe_razao : ($emp['razao'] ?: ($e ? ($e->empresa_responsavel ?: '—') : '—'));
        $ctnCnpj = $spe ? $this->doc($e->spe_cnpj) : $emp['cnpj'];
        $ctnEnd = $spe ? '—' : $emp['endereco'];
        $itens = ''; foreach ($db->table('sup_contrato_itens')->where('contrato_id', $c->id)->orderBy('id')->get() as $i) {
            $itens .= sprintf("  - %s: %s %s x %s = %s\n", $i->descricao, rtrim(rtrim(number_format((float) $i->quantidade, 4, ',', '.'), '0'), ','), $i->unidade, $this->dinheiro($i->vlr_unit), $this->dinheiro($i->valor_total));
        }
        $cron = ''; foreach ($db->table('sup_contrato_parcelas')->where('contrato_id', $c->id)->whereNull('aditivo_id')->orderBy('ordem')->get() as $p) {
            $dsc = mb_substr($p->descricao, 0, 28); $cron .= sprintf("  %2d) %s %8s  %s  %s%s\n", $p->ordem, $dsc . str_repeat(' ', 28 - mb_strlen($dsc)), $this->pct($p->percentual), $p->vencimento ? $this->dtBr($p->vencimento) : 'vencimento na liberação', $this->dinheiro($p->valor), $p->condicao ? ' — ' . $p->condicao : '');
        }
        if ($c->pagamento === 'MEDICAO') { $cron = "  Pagamento por medição: cada medição será paga mediante a conferência do serviço executado e a entrega do documento/nota fiscal correspondente, até o limite do valor do contrato.\n"; }
        $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        $end = $f ? trim(implode(', ', array_filter([trim((string) $f->Ender), trim((string) $f->Bairro), trim((string) $f->Mun) . ($f->Uf ? '/' . $f->Uf : '')]))) : '';
        $tipo = $cfg['tipos_contrato'][$c->tipo] ?? $c->tipo;
        return [
            'numero' => $c->numero, 'versao' => (string) $versao, 'tipo' => $tipo, 'tipo_maiusculo' => mb_strtoupper($tipo),
            'empreendimento' => $e ? $e->codigo . ' — ' . $e->nome : '—', 'endereco_empreendimento' => $e && $e->endereco ? $e->endereco : '—',
            'contratante' => $ctnRazao, 'contratante_fantasia' => $emp['fantasia'], 'contratante_cnpj' => $ctnCnpj, 'contratante_endereco' => $ctnEnd, 'contratante_representante' => $emp['representante'], 'contratante_telefone' => $emp['telefone'], 'contratante_email' => $emp['email'],
            'contratada' => $c->fornecedor_nome, 'contratada_cnpj' => $f ? $this->doc($f->Cnpj) : '—', 'contratada_endereco' => $end !== '' ? $end : '—',
            'objeto' => (string) $c->objeto, 'itens' => rtrim($itens), 'valor' => $this->dinheiro($c->valor), 'valor_extenso' => $this->extenso((float) $c->valor),
            'prazo_inicio' => $this->dtBr($c->prazo_inicio), 'prazo_fim' => $this->dtBr($c->prazo_fim), 'cronograma' => rtrim($cron),
            'retencao' => $this->pct($c->retencao_pct) . ' de cada pagamento', 'garantia' => $this->pct($c->garantia_pct) . ' do valor do contrato', 'outras_garantias' => $c->garantias ?: 'não há',
            'conta' => $c->conta_id . ($conta ? ' — ' . $conta : ''),
            'aprovacao' => ($c->decidido_por ?: '—') . ($c->decidido_em ? ' em ' . date('d/m/Y H:i', strtotime($c->decidido_em)) : ''),
            'data_hoje' => date('j') . ' de ' . $meses[(int) date('n') - 1] . ' de ' . date('Y'),
        ];
    }

    /** Texto final da minuta de um contrato. */
    public function gerar($c, int $versao): string
    {
        return $this->renderizar($this->vigente($c->tipo)['conteudo'], $this->dados($c, $versao)) . "\n";
    }

    /** Valores de um aditivo: os do contrato (antes de aplicar) mais os do próprio aditivo. */
    public function dadosAditivo($c, $a, $it, int $versao): array
    {
        $cfg = config('suprimentos'); $delta = (float) $a->delta_valor; $novoValor = (float) $c->valor + $delta;
        $alt = '';
        if ($delta != 0) {
            $alt .= '  Valor: ' . ($delta > 0 ? 'acréscimo' : 'redução') . ' de ' . $this->dinheiro(abs($delta)) . ($it ? ' no item "' . $it->descricao . '"' : '') . ' (contrato de ' . $this->dinheiro($c->valor) . ' passa a ' . $this->dinheiro($novoValor) . ')'
                . ($delta > 0 ? ($a->vencimento_parcela ? '; parcela adicional com vencimento em ' . $this->dtBr($a->vencimento_parcela) : '; parcela adicional') : '; reduzindo as parcelas finais') . ".\n";
        }
        if ($a->novo_prazo_fim) { $alt .= '  Prazo final: de ' . $this->dtBr($c->prazo_fim) . ' para ' . $this->dtBr($a->novo_prazo_fim) . ".\n"; }
        return $this->dados($c, $versao) + [
            'aditivo_numero' => (string) $a->numero, 'aditivo_tipo' => $cfg['tipos_aditivo'][$a->tipo] ?? (string) $a->tipo, 'aditivo_motivo' => (string) $a->motivo,
            'aditivo_alteracoes' => rtrim($alt) !== '' ? rtrim($alt) : '  (sem alteração de valor ou prazo)', 'valor_anterior' => $this->dinheiro($c->valor), 'valor_novo' => $this->dinheiro($novoValor),
            'prazo_anterior' => $this->dtBr($c->prazo_fim), 'prazo_novo' => $this->dtBr($a->novo_prazo_fim ?: $c->prazo_fim), 'aditivo_aprovacao' => $a->decidido_por ?: '—',
        ];
    }

    /** Texto final do termo de aditivo. */
    public function gerarAditivo($c, $a, $it, int $versao): string
    {
        return $this->renderizar($this->vigente('ADITIVO')['conteudo'], $this->dadosAditivo($c, $a, $it, $versao)) . "\n";
    }

    /** Prévia do texto que está sendo editado, com um contrato real do empreendimento (o mais recente) ou valores de exemplo. */
    public function previa(int $empId, string $conteudo, ?int $cid = null, string $tipo = 'TODOS'): array
    {
        $this->exigir('visualizar');
        $tipo = $this->tipoValido($tipo); $t = $this->limpar($conteudo); $db = $this->db();
        if ($tipo === 'ADITIVO') {
            $a = $db->table('sup_aditivos as a')->join('sup_contratos as c', 'c.id', '=', 'a.contrato_id')->where('c.emp_id', $empId)->orderByDesc('a.id')->first(['a.*']);
            if (!$a) { return ['texto' => $this->renderizar($t, $this->exemplo('ADITIVO')), 'base' => 'valores de exemplo (ainda não há aditivo)']; }
            $c = $this->contratoDe($empId, (int) $a->contrato_id); $it = $a->contrato_item_id ? $db->table('sup_contrato_itens')->where('id', $a->contrato_item_id)->first() : null;
            return ['texto' => $this->renderizar($t, $this->dadosAditivo($c, $a, $it, 1)), 'base' => 'o aditivo ' . $a->numero . ' do contrato ' . $c->numero];
        }
        $c = $cid ? $db->table('sup_contratos')->where('id', $cid)->where('emp_id', $empId)->first() : $db->table('sup_contratos')->where('emp_id', $empId)->orderByDesc('id')->first();
        return ['texto' => $this->renderizar($t, $c ? $this->dados($c, 1) : $this->exemplo()), 'base' => $c ? 'contrato ' . $c->numero : 'valores de exemplo'];
    }
}
