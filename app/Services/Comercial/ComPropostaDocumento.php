<?php

namespace App\Services\Comercial;

use App\Services\Suprimentos\SupContratoModelo;
use App\Services\Terreno\TerrenoException;

/**
 * Documento (PDF) da proposta a partir de um modelo de texto editável e versionado (com_proposta_modelos).
 * O modelo usa campos {{nome}}; o PDF sai pelo mesmo papel timbrado dos contratos (PdfSaida::contrato).
 */
class ComPropostaDocumento extends ComBase
{
    private const VARIAVEIS = [
        'resumo' => ['Quadro-resumo: empreendimento, unidade, áreas e valor (destaque)', '(quadro)'], 'numero' => ['Número da proposta', 'PROP-1-00001'], 'data_emissao' => ['Data de hoje', '26/12/2026'], 'data_extenso' => ['Data de hoje por extenso', '26 de dezembro de 2026.'],
        'validade' => ['Validade da proposta', '29/12/2026'], 'situacao' => ['Situação da proposta', 'Aprovada'],
        'empreendimento' => ['Nome do empreendimento', 'Residencial Exemplo'], 'endereco' => ['Endereço do empreendimento', 'Rua Exemplo, 100'],
        'unidade' => ['Número da unidade', '2901'], 'tipologia' => ['Tipologia da unidade', 'TIP-DUP'], 'area_privativa' => ['Área privativa (m²)', '120,50'], 'vagas' => ['Vagas de garagem', '2'],
        'participantes' => ['Quadro com os proponentes: nome, documento e contato', '  Fulano de Tal (comprador) — CPF 000.000.000-00'], 'comprador_nome' => ['Nome do 1º proponente', 'Fulano de Tal'],
        'preco_tabela' => ['Preço de tabela', 'R$ 3.073.147,00'], 'preco_proposto' => ['Preço proposto', 'R$ 3.073.147,00'], 'preco_extenso' => ['Preço proposto por extenso', 'três milhões, setenta e três mil, cento e quarenta e sete reais'],
        'desconto' => ['Desconto (valor e %)', 'R$ 0,00 (0,00%)'], 'tabela_versao' => ['Versão da tabela de vendas', 'V1'],
        'fluxo' => ['Quadro de pagamento: parcelas, % do total e vencimentos', '  Entrada  1  R$ 460.972,05 ...'], 'indice_ate' => ['Índice até as chaves', 'CUB-SC'], 'indice_apos' => ['Índice após as chaves', 'IGP-M'], 'juros_apos' => ['Juros após as chaves (% a.m.)', '0,50%'],
        'comissao' => ['Comissão (% e valor)', '4,00% (R$ 122.925,88)'], 'permuta' => ['Valor em permuta', 'R$ 0,00'],
        'empresa_razao' => ['Razão social da empresa', 'Construtora Exemplo Ltda'], 'empresa_cnpj' => ['CNPJ da empresa', '00.000.000/0001-00'], 'empresa_representante' => ['Representante legal', 'Beltrano'],
        'corretor' => ['Corretor / vendedor (quem emitiu)', 'Ciclano'],
    ];

    public static function variaveis(): array
    {
        return self::VARIAVEIS;
    }

    public static function padrao(): string
    {
        return <<<'T'
PROPOSTA COMERCIAL Nº {{numero}}
Emitida em {{data_emissao}} · válida até {{validade}} · tabela de vendas {{tabela_versao}}

{{resumo}}

SEÇÃO 1 — PROPONENTE(S)
{{participantes}}

SEÇÃO 2 — VALOR DA PROPOSTA
O valor de tabela da unidade é de {{preco_tabela}}. O valor proposto é de {{preco_proposto}} ({{preco_extenso}}), com desconto de {{desconto}}.

SEÇÃO 3 — CONDIÇÕES DE PAGAMENTO
{{fluxo}}

As parcelas até a entrega das chaves serão corrigidas pelo índice {{indice_ate}}. Após as chaves, o saldo devedor será corrigido pelo índice {{indice_apos}}, acrescido de juros de {{juros_apos}} ao mês.

SEÇÃO 4 — CONDIÇÕES GERAIS
1. Esta proposta é válida até {{validade}}. Depois dessa data, os valores e as condições podem ser revistos.
2. Esta proposta não é contrato e não reserva a unidade, que pode ser vendida a terceiros enquanto não houver reserva ou contrato assinado.
3. A venda só se conclui após a análise cadastral dos proponentes, a assinatura do contrato de promessa de compra e venda e o pagamento da entrada.
4. As áreas e as características da unidade seguem o memorial de incorporação e o projeto aprovado.
5. Valores e datas das parcelas podem ser ajustados pelos índices indicados, conforme o contrato.

SEÇÃO 5 — ACEITE
Ao assinar abaixo, o(s) proponente(s) declara(m) ter lido e concordado com as condições desta proposta. Atendimento por {{corretor}}.

{{data_extenso}}

____________________  ____________________
INCORPORADORA  PROPONENTE
{{empresa_razao}}  {{comprador_nome}}
T;
    }

    // ------------------------------------------------------------------ modelo

    private function ativo()
    {
        return $this->db()->table('com_proposta_modelos')->where('ativo', 1)->orderByDesc('versao')->first();
    }

    public function vigente(): array
    {
        $m = $this->ativo();
        return $m ? ['conteudo' => (string) $m->conteudo, 'versao' => (int) $m->versao, 'proprio' => true] : ['conteudo' => self::padrao(), 'versao' => 0, 'proprio' => false];
    }

    public function carregar(int $empId): array
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $v = $this->vigente();
        $hist = $this->db()->table('com_proposta_modelos')->orderByDesc('versao')->limit(10)->get(['versao', 'usuario', 'created_at', 'ativo'])->all();
        return $v + ['historico' => $hist, 'padrao' => self::padrao(),
            'variaveis' => array_map(function ($k, $x) { return ['nome' => $k, 'descricao' => $x[0]]; }, array_keys(self::VARIAVEIS), array_values(self::VARIAVEIS))];
    }

    private function campos(string $texto): array
    {
        preg_match_all('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', $texto, $m);
        return array_values(array_unique(array_map('strtolower', $m[1])));
    }

    public function salvar(int $empId, string $conteudo): array
    {
        $this->exigir('precificar'); $this->empAcesso($empId);
        $t = rtrim(preg_replace('/[^\P{C}\n\t]+/u', '', str_replace(["\r\n", "\r"], "\n", $conteudo)));
        $erros = [];
        if (mb_strlen($t) < 100) { $erros[] = 'O modelo está curto demais (mínimo de 100 caracteres).'; }
        if (mb_strlen($t) > 40000) { $erros[] = 'O modelo passou de 40.000 caracteres.'; }
        $desc = array_values(array_diff($this->campos($t), array_keys(self::VARIAVEIS)));
        if ($desc) { $erros[] = 'Campo(s) que não existem: {{' . implode('}}, {{', $desc) . '}}. Use a lista de campos ao lado.'; }
        if ($erros) { throw new TerrenoException($erros); }
        return $this->tx(function () use ($empId, $t) {
            $db = $this->db(); $ver = (int) $db->table('com_proposta_modelos')->max('versao') + 1;
            $db->table('com_proposta_modelos')->update(['ativo' => 0]);
            $db->table('com_proposta_modelos')->insert(['versao' => $ver, 'conteudo' => $t, 'ativo' => 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'PROPOSTA: MODELO DO DOCUMENTO ALTERADO', null, ['versao' => $ver], null, null, null, 'PROPOSTA_MODELO', null);
            return ['versao' => $ver];
        });
    }

    /** Volta ao modelo padrão do sistema (os modelos próprios ficam no histórico). */
    public function restaurar(int $empId): void
    {
        $this->exigir('precificar'); $this->empAcesso($empId);
        $this->tx(function () use ($empId) {
            $this->db()->table('com_proposta_modelos')->update(['ativo' => 0]);
            $this->registrar($empId, 'PROPOSTA: MODELO DO DOCUMENTO RESTAURADO', null, null, null, null, null, 'PROPOSTA_MODELO', null);
        });
    }

    // ------------------------------------------------------------------ geração

    private function fBrl($v): string { return 'R$ ' . number_format((float) $v, 2, ',', '.'); }
    private function fDt($d): string { return $d ? date('d/m/Y', strtotime($d)) : '—'; }
    private function fPct($v): string { return number_format((float) $v, 2, ',', '.') . '%'; }

    private function fDoc($v): string
    {
        $d = preg_replace('/\D+/', '', (string) $v);
        if (strlen($d) === 11) { return 'CPF ' . preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $d); }
        if (strlen($d) === 14) { return 'CNPJ ' . preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $d); }
        return 'documento não informado';
    }

    private function fPad(string $s, int $n, bool $dir = false): string
    {
        $falta = max(0, $n - mb_strlen($s));
        return $dir ? str_repeat(' ', $falta) . $s : $s . str_repeat(' ', $falta);
    }

    /** Nome da parcela no quadro; quando o mesmo tipo tem dois índices (antes e depois das chaves), indica qual é qual. */
    private function rotuloParcela(string $chave, array $ord, array $tipos): string
    {
        $tipo = explode('|', $chave)[0]; $nome = $tipos[$tipo] ?? $tipo;
        $mesmos = array_values(array_filter($ord, function ($k) use ($tipo) { return explode('|', $k)[0] === $tipo; }));
        if (count($mesmos) < 2) { return $nome; }
        return $nome . ($mesmos[0] === $chave ? ' (até as chaves)' : ' (após as chaves)');
    }

    private function fluxo(array $parcelas): string
    {
        $tipos = config('comercial.tipos_parcela'); $g = []; $ord = [];
        foreach ($parcelas as $p) {
            $k = $p->tipo . '|' . $p->indice; if (!isset($g[$k])) { $g[$k] = ['n' => 0, 'total' => 0.0, 'uni' => (float) $p->valor, 'ini' => $p->vencimento, 'fim' => $p->vencimento, 'ind' => $p->indice]; $ord[] = $k; }
            $g[$k]['n']++; $g[$k]['total'] += (float) $p->valor; $g[$k]['fim'] = $p->vencimento;
        }
        if (!$ord) { return '  (quadro de pagamento ainda não calculado)'; }
        $l = ['  ' . $this->fPad('Parcela', 20) . $this->fPad('Qtd', 5, true) . $this->fPad('Valor unitário', 20, true) . $this->fPad('Total', 20, true) . '  Vencimento(s)'];
        foreach ($ord as $t) {
            $x = $g[$t];
            $venc = $x['ini'] ? $this->fDt($x['ini']) . ($x['n'] > 1 ? ' a ' . $this->fDt($x['fim']) : '') : '—';
            $l[] = '  ' . $this->fPad($this->rotuloParcela($t, $ord, $tipos), 20) . $this->fPad((string) $x['n'], 5, true) . $this->fPad($this->fBrl($x['uni']), 20, true) . $this->fPad($this->fBrl($x['total']), 20, true) . '  ' . $venc;
        }
        return implode("\n", $l);
    }

    /** Blocos em HTML (resumo, proponentes e quadro de pagamento) preenchidos por dados(). */
    private $rico = [];

    /** Valores reais de uma proposta. */
    public function dados(int $empId, int $pid): array
    {
        $db = $this->db();
        $p = $db->table('com_propostas')->where('id', $pid)->where('emp_id', $empId)->first();
        if (!$p) { throw new TerrenoException('Proposta não encontrada.', 404); }
        $e = $db->table('emp_empreendimentos')->where('id', $empId)->first(['nome', 'endereco', 'spe_razao', 'spe_cnpj', 'empresa_responsavel']);
        $u = $db->table('emp_unidades as u')->leftJoin('emp_tipologias as t', 't.id', '=', 'u.tipologia_id')->where('u.id', $p->unidade_id)->first(['u.numero', 'u.area_privativa', 'u.vagas', 't.codigo as tip']);
        $tab = $db->table('com_tabelas')->where('id', $p->tabela_id)->value('versao');
        $parc = $db->table('com_proposta_parcelas')->where('proposta_id', $pid)->orderBy('ordem')->orderBy('vencimento')->get()->all();
        $papeis = config('comercial.papeis_participante');
        $pt = $db->table('com_proposta_participantes as x')->join('com_leads as l', 'l.id', '=', 'x.lead_id')->where('x.proposta_id', $pid)->orderBy('x.lead_id')->get(['l.nome', 'l.cpf_cnpj', 'l.telefone', 'l.email', 'x.papel', 'x.participacao_pct']);
        $lin = []; foreach ($pt as $x) {
            $c = array_filter([$x->telefone, $x->email]);
            $lin[] = '  ' . $x->nome . ' (' . mb_strtolower($papeis[$x->papel] ?? $x->papel) . ') — ' . $this->fDoc($x->cpf_cnpj) . ($c ? ' — ' . implode(' · ', $c) : '') . ($pt->count() > 1 ? ' — ' . $this->fPct($x->participacao_pct) . ' da compra' : '');
        }
        $emp = $db->table('empresa')->first(); $meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        $razao = $e && $e->spe_razao ? $e->spe_razao : ($emp->razao ?? ($e->empresa_responsavel ?? '—'));
        $cnpj = $e && $e->spe_cnpj ? $e->spe_cnpj : ($emp->cnpj ?? '');
        $sit = config('comercial.situacoes_proposta')[$p->situacao] ?? $p->situacao;
        $this->rico = $this->blocosRicos($p, $e, $u, $tab, $parc, $pt, $papeis);
        $resumoTxt = "  Empreendimento: " . ($e->nome ?? '—') . "\n  Unidade: " . ($u->numero ?? '—') . ' (' . ($u->tip ?: '—') . ') — área privativa ' . number_format((float) ($u->area_privativa ?? 0), 2, ',', '.') . " m²\n  Valor da proposta: " . $this->fBrl($p->preco_proposto);
        return [
            'resumo' => $resumoTxt,
            'numero' => $p->numero, 'data_emissao' => date('d/m/Y'), 'data_extenso' => (int) date('j') . ' de ' . $meses[(int) date('n')] . ' de ' . date('Y') . '.', 'validade' => $this->fDt($p->validade), 'situacao' => $sit,
            'empreendimento' => $e->nome ?? '—', 'endereco' => $e->endereco ?: '—', 'unidade' => $u->numero ?? '—', 'tipologia' => $u->tip ?: '—',
            'area_privativa' => number_format((float) ($u->area_privativa ?? 0), 2, ',', '.'), 'vagas' => (string) ($u->vagas ?? 0),
            'participantes' => $lin ? implode("\n", $lin) : '  (nenhum proponente informado)', 'comprador_nome' => $pt->count() ? $pt[0]->nome : '—',
            'preco_tabela' => $this->fBrl($p->preco_tabela), 'preco_proposto' => $this->fBrl($p->preco_proposto), 'preco_extenso' => app(SupContratoModelo::class)->extenso((float) $p->preco_proposto),
            'desconto' => $this->fBrl($p->desconto_valor) . ' (' . $this->fPct($p->desconto_pct) . ')', 'tabela_versao' => 'V' . ($tab ?: '?'),
            'fluxo' => $this->fluxo($parc), 'indice_ate' => $p->indice_ate ?: '—', 'indice_apos' => $p->indice_apos ?: '—', 'juros_apos' => $this->fPct($p->juros_apos_pct),
            'comissao' => $this->fPct($p->comissao_pct) . ' (' . $this->fBrl($p->comissao_valor) . ')', 'permuta' => $this->fBrl($p->permuta_valor),
            'empresa_razao' => $razao, 'empresa_cnpj' => $cnpj !== '' ? preg_replace('/^CNPJ /', '', $this->fDoc($cnpj)) : '—', 'empresa_representante' => ($emp->representante_legal ?? '') ?: '—',
            'corretor' => $this->usuario() ?: '—',
        ];
    }

    private function blocosRicos($p, $e, $u, $tab, array $parc, $pt, array $papeis): array
    {
        $h = function ($x) { return e((string) $x); };
        $lab = 'font-size:7pt;color:#6b7a8c;text-transform:uppercase;letter-spacing:.3pt';
        $cel = function ($rot, $val, $w = '25%') use ($lab, $h) { return '<td width="' . $w . '" style="padding:2mm 3mm;border-right:0.4pt solid #d5deea;vertical-align:top"><div style="' . $lab . '">' . $h($rot) . '</div><div style="font-size:9.5pt;font-weight:bold;color:#0f2a4d;margin-top:0.6mm">' . $h($val) . '</div></td>'; };
        $area = number_format((float) ($u->area_privativa ?? 0), 2, ',', '.') . ' m²';
        $resumo = '<table width="100%" style="border:0.6pt solid #b9c7d9;border-collapse:collapse;margin:2mm 0 3mm;background:#f6f9fd">'
            . '<tr>' . $cel('Empreendimento', $e->nome ?? '—', '36%') . $cel('Unidade', $u->numero ?? '—', '18%') . $cel('Tipologia', ($u->tip ?? '') ?: '—', '18%') . $cel('Área privativa', $area, '28%') . '</tr>'
            . '<tr><td colspan="2" style="padding:2mm 3mm;border-top:0.4pt solid #d5deea;border-right:0.4pt solid #d5deea;vertical-align:top"><div style="' . $lab . '">Endereço</div><div style="font-size:8.5pt;color:#1b2a3d;margin-top:0.6mm">' . $h(($e->endereco ?? '') ?: '—') . '</div></td>'
            . '<td style="padding:2mm 3mm;border-top:0.4pt solid #d5deea;border-right:0.4pt solid #d5deea;vertical-align:top"><div style="' . $lab . '">Vagas</div><div style="font-size:9.5pt;font-weight:bold;color:#0f2a4d;margin-top:0.6mm">' . $h((int) ($u->vagas ?? 0)) . '</div></td>'
            . '<td style="padding:2mm 3mm;border-top:0.4pt solid #d5deea;background:#0f2a4d;vertical-align:top"><div style="font-size:7pt;color:#b9c9de;text-transform:uppercase;letter-spacing:.3pt">Valor da proposta</div><div style="font-size:11pt;font-weight:bold;color:#fff;margin-top:0.6mm;white-space:nowrap">' . $h($this->fBrl($p->preco_proposto)) . '</div></td></tr></table>';

        $th = 'background:#0f2a4d;color:#fff;font-size:7.5pt;padding:1.6mm 2.2mm;text-align:left;font-weight:bold';
        $td = 'font-size:8.5pt;padding:1.6mm 2.2mm;border-bottom:0.4pt solid #d5deea;color:#1b2a3d';
        $par = '<table width="100%" style="border-collapse:collapse;margin:1mm 0 3mm"><tr><th style="' . $th . '">Nome</th><th style="' . $th . '">Papel</th><th style="' . $th . '">Documento</th><th style="' . $th . '">Contato</th><th style="' . $th . ';text-align:right">Participação</th></tr>';
        foreach ($pt as $x) {
            $c = array_filter([$x->telefone, $x->email]);
            $par .= '<tr><td style="' . $td . ';font-weight:bold">' . $h($x->nome) . '</td><td style="' . $td . '">' . $h($papeis[$x->papel] ?? $x->papel) . '</td><td style="' . $td . '">' . $h($this->fDoc($x->cpf_cnpj)) . '</td><td style="' . $td . '">' . $h(implode(' · ', $c) ?: '—') . '</td><td style="' . $td . ';text-align:right">' . $h($this->fPct($x->participacao_pct)) . '</td></tr>';
        }
        if (!$pt->count()) { $par .= '<tr><td colspan="5" style="' . $td . '">Nenhum proponente informado.</td></tr>'; }
        $par .= '</table>';

        $tipos = config('comercial.tipos_parcela'); $g = []; $ord = []; $soma = 0.0;
        foreach ($parc as $x) {
            $k = $x->tipo . '|' . $x->indice; if (!isset($g[$k])) { $g[$k] = ['n' => 0, 'total' => 0.0, 'uni' => (float) $x->valor, 'ini' => $x->vencimento, 'fim' => $x->vencimento, 'ind' => $x->indice]; $ord[] = $k; }
            $g[$k]['n']++; $g[$k]['total'] += (float) $x->valor; $g[$k]['fim'] = $x->vencimento; $soma += (float) $x->valor;
        }
        $fl = '<table width="100%" style="border-collapse:collapse;margin:1mm 0 3mm"><tr><th style="' . $th . '">Parcela</th><th style="' . $th . ';text-align:right">Qtd</th><th style="' . $th . ';text-align:right">Valor unitário</th><th style="' . $th . ';text-align:right">Total</th><th style="' . $th . ';text-align:right">% do total</th><th style="' . $th . '">Vencimento(s)</th><th style="' . $th . '">Correção</th></tr>';
        foreach ($ord as $t) {
            $x = $g[$t]; $venc = $x['ini'] ? $this->fDt($x['ini']) . ($x['n'] > 1 ? ' a ' . $this->fDt($x['fim']) : '') : '—';
            $fl .= '<tr><td style="' . $td . ';font-weight:bold">' . $h($this->rotuloParcela($t, $ord, $tipos)) . '</td><td style="' . $td . ';text-align:right">' . $x['n'] . '</td><td style="' . $td . ';text-align:right">' . $h($this->fBrl($x['uni'])) . '</td><td style="' . $td . ';text-align:right;font-weight:bold">' . $h($this->fBrl($x['total'])) . '</td><td style="' . $td . ';text-align:right">' . $h($soma > 0 ? $this->fPct($x['total'] / $soma * 100) : '—') . '</td><td style="' . $td . '">' . $h($venc) . '</td><td style="' . $td . '">' . $h($x['ind'] ?: '—') . '</td></tr>';
        }
        if ($ord) { $fl .= '<tr><td colspan="3" style="font-size:8.5pt;padding:1.8mm 2.2mm;background:#eef3f9;font-weight:bold;color:#0f2a4d">Total do fluxo</td><td style="font-size:8.5pt;padding:1.8mm 2.2mm;background:#eef3f9;font-weight:bold;text-align:right;color:#0f2a4d">' . $h($this->fBrl($soma)) . '</td><td style="font-size:8.5pt;padding:1.8mm 2.2mm;background:#eef3f9;font-weight:bold;text-align:right;color:#0f2a4d">100,00%</td><td colspan="2" style="background:#eef3f9"></td></tr>'; }
        else { $fl .= '<tr><td colspan="7" style="' . $td . '">Quadro de pagamento ainda não calculado.</td></tr>'; }
        $fl .= '</table>';
        return ['resumo' => $resumo, 'participantes' => $par, 'fluxo' => $fl];
    }

    /** Monta o HTML do documento: blocos ricos no lugar dos campos de quadro; o restante é texto do modelo. */
    private function corpoHtml(string $modelo, array $v): string
    {
        $ink = '#1b2a3d'; $h = '';
        $blocos = preg_split('/\n{2,}/', trim($modelo));
        foreach ($blocos as $n => $b) {
            $ls = explode("\n", $b); $t = trim($b);
            if (preg_match('/^\{\{\s*(resumo|participantes|fluxo)\s*\}\}$/i', $t, $m)) { $h .= $this->rico[strtolower($m[1])] ?? ''; continue; }
            // seção com quadro logo na linha seguinte
            $rico = null; $ls2 = [];
            foreach ($ls as $l) { if (preg_match('/^\s*\{\{\s*(resumo|participantes|fluxo)\s*\}\}\s*$/i', $l, $m)) { $rico = $this->rico[strtolower($m[1])] ?? ''; } else { $ls2[] = $l; } }
            $txt = $this->renderizar(implode("\n", $ls2), $v); $ls = $txt === '' ? [] : explode("\n", $txt);
            if ($n === 0) {
                $titulo = array_shift($ls);
                $h .= '<div style="text-align:center;margin:5mm 0 3mm"><div style="font-size:16pt;font-weight:bold;color:#0f2a4d;letter-spacing:.4pt">' . e($titulo) . '</div>' . ($ls ? '<div style="font-size:8.5pt;color:#5b6b7e;margin-top:1.2mm">' . e(implode(' ', $ls)) . '</div>' : '') . '</div>';
                continue;
            }
            if ($ls && preg_match('/^_{8,}/', trim($ls[0]))) {
                $linha = preg_split('/\s{2,}/', trim($ls[0])); $rot = isset($ls[1]) ? preg_split('/\s{2,}/', trim($ls[1])) : []; $nomes = isset($ls[2]) ? preg_split('/\s{2,}/', trim($ls[2])) : [];
                $h .= '<table width="100%" style="margin-top:9mm;page-break-inside:avoid"><tr>';
                foreach (array_keys($linha) as $i) { $h .= '<td width="46%" style="text-align:center;border-top:0.8pt solid ' . $ink . ';padding-top:1.5mm;vertical-align:top"><div style="font-size:8.5pt;font-weight:bold;color:' . $ink . '">' . e($rot[$i] ?? '') . '</div>' . (isset($nomes[$i]) ? '<div style="font-size:8pt;color:#5b6b7e;margin-top:0.8mm">' . e($nomes[$i]) . '</div>' : '') . '</td>' . ($i < count($linha) - 1 ? '<td width="8%"></td>' : ''); }
                $h .= '</tr></table>'; continue;
            }
            if (count($ls) === 1 && preg_match('/^\d{1,2} de \p{L}+ de \d{4}\.?$/u', trim($ls[0]))) { $h .= '<p style="text-align:right;margin:3mm 0 0;font-size:9pt;color:' . $ink . '">' . e(trim($ls[0])) . '</p>'; continue; }
            if ($ls && preg_match('/^\s*(CLÁUSULA|CAPÍTULO|SEÇÃO)\b/u', $ls[0])) { $h .= '<div style="font-size:10pt;font-weight:bold;color:#0f2a4d;margin:3mm 0 1.2mm;border-bottom:0.5pt solid #c9d4e2;padding-bottom:0.8mm">' . e(trim(array_shift($ls))) . '</div>'; }
            if ($rico !== null) { $h .= $rico; }
            $para = [];
            $solta = function () use (&$para, &$h, $ink) { if ($para) { $h .= '<p style="text-align:justify;font-size:9pt;line-height:1.4;margin:0 0 1.6mm;color:' . $ink . '">' . implode('<br>', array_map('e', $para)) . '</p>'; $para = []; } };
            foreach ($ls as $l) { $para[] = trim($l); }
            $solta();
        }
        return $h;
    }

    /** PDF da proposta (papel timbrado) com o modelo vigente. */
    public function pdf(int $empId, int $pid)
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $v = $this->dados($empId, $pid); $modelo = $this->vigente()['conteudo'];
        $titulo = $this->renderizar(trim((string) strtok($modelo, "\n")), $v);
        $m = \App\Support\PdfSaida::mpdf(['margin_left' => 18, 'margin_right' => 16, 'margin_top' => 34, 'margin_bottom' => 18, 'margin_header' => 9, 'margin_footer' => 8, 'default_font' => 'dejavusans']);
        $m->SetTitle($titulo);
        $m->SetHTMLHeader(\App\Support\PdfSaida::cabecalhoEmpresa());
        $m->SetFooter('<span style="color:#7a8898;font-size:7.5pt">' . e($titulo) . '</span>||<span style="color:#7a8898;font-size:7.5pt">Página {PAGENO} de {nbpg}</span>');
        $m->WriteHTML('<style>body{font-family:dejavusans;}</style>' . $this->corpoHtml($modelo, $v));
        return \App\Support\PdfSaida::resposta($m, 'proposta-' . preg_replace('/[^A-Za-z0-9-]+/', '', (string) $v['numero']) . '.pdf');
    }

    private function renderizar(string $texto, array $v): string
    {
        return preg_replace_callback('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', function ($m) use ($v) { $k = strtolower($m[1]); return array_key_exists($k, $v) ? (string) $v[$k] : $m[0]; }, $texto);
    }

    /** Texto final da proposta com o modelo vigente (ou o texto informado, para prévia). */
    public function texto(int $empId, int $pid, ?string $modelo = null): string
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        return $this->renderizar($modelo !== null ? $modelo : $this->vigente()['conteudo'], $this->dados($empId, $pid));
    }

    public function previa(int $empId, int $pid, string $modelo): array
    {
        return ['texto' => $this->texto($empId, $pid, $modelo)];
    }
}
