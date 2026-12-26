<?php

namespace App\Services\Comercial;

use App\Services\Suprimentos\SupContratoModelo;
use App\Services\Terreno\TerrenoException;
use App\Support\MinutaHtml;

/**
 * Modelo da minuta do contrato de promessa de compra e venda: texto editável e versionado (com_contrato_modelos) com campos {{nome}}.
 * A minuta de cada venda nasce deste modelo e pode ser ajustada na própria venda (nova versão imutável). Também importa um contrato
 * em PDF e propõe o modelo a partir do texto dele (a revisão e o salvamento são sempre da pessoa).
 */
class ComContratoModelo extends ComBase
{
    private const VARIAVEIS = [
        'numero' => ['Número do contrato', 'CTR-1-00001'], 'data_extenso' => ['Data de hoje por extenso', '26 de dezembro de 2026.'], 'data_emissao' => ['Data de hoje', '26/12/2026'],
        'vendedora_nome' => ['Razão social da vendedora (incorporadora)', 'Construtora Exemplo Ltda'], 'vendedora_cnpj' => ['CNPJ da vendedora', '00.000.000/0001-00'],
        'compradores' => ['Lista das partes compradoras com documento e contato', '- Fulano de Tal (comprador), CPF 000.000.000-00'], 'comprador_nome' => ['Nome do 1º comprador', 'Fulano de Tal'], 'comprador_doc' => ['CPF/CNPJ do 1º comprador', 'CPF 000.000.000-00'],
        'empreendimento' => ['Nome do empreendimento', 'Residencial Exemplo'], 'empreendimento_codigo' => ['Código do empreendimento', 'EMP-2026-001'], 'endereco' => ['Endereço do empreendimento', 'Rua Exemplo, 100'], 'foro' => ['Comarca (cidade do empreendimento)', 'Rio do Sul/SC'],
        'unidade' => ['Número da unidade', '2901'], 'area_privativa' => ['Área privativa (m²)', '120,50'], 'area_comum' => ['Área comum (m²)', '30,00'], 'area_total' => ['Área total (m²)', '150,50'], 'fracao_ideal' => ['Fração ideal (%)', '0,512300'], 'vagas' => ['Vagas de garagem', '2'], 'complementos' => ['Vagas e depósitos incluídos', '  Inclui: Vaga G-12'],
        'preco' => ['Preço total', 'R$ 3.073.147,00'], 'preco_extenso' => ['Preço total por extenso', 'três milhões, setenta e três mil, cento e quarenta e sete reais'], 'permuta' => ['Parte do preço em permuta', 'R$ 0,00'], 'saldo_financeiro' => ['Saldo pago em parcelas (preço menos permuta), com a composição', 'R$ 3.073.147,00'],
        'fluxo_resumo' => ['Quadro de pagamento resumido: parcelas, quantidade, valor, total e vencimentos', '  Entrada  1  R$ 460.972,05 ...'], 'fluxo' => ['Cronograma de pagamento detalhado (todas as parcelas, uma por linha)', '    1) Entrada  25/01/2027  R$ 460.972,05'],
        'indice_ate' => ['Índice de correção até o evento (ex.: CUB-SC)', 'CUB-SC'], 'indice_apos' => ['Índice de correção depois do evento (ex.: IGP-M)', 'IGP-M'], 'juros_apos' => ['Juros ao mês depois do evento', '0,5000%'], 'evento_transicao' => ['Evento que encerra a correção até as chaves', 'Entrega efetiva das chaves'],
        'prazo_entrega' => ['Data prevista para a entrega das chaves', '15/02/2031'], 'competencia_base' => ['Data-base do índice de correção (mês/ano)', '12/2026'], 'garantias' => ['Garantias informadas no contrato', 'Alienação fiduciária'],
    ];

    public static function variaveis(): array
    {
        return self::VARIAVEIS;
    }

    public static function padrao(): string
    {
        return <<<'T'
CONTRATO DE PROMESSA DE COMPRA E VENDA DE UNIDADE AUTÔNOMA
Minuta nº {{numero}} — para conferência e assinatura

SEÇÃO 1 — QUADRO-RESUMO (art. 35-A da Lei nº 13.786/2018)
  Contrato                {{numero}}
  Vendedora               {{vendedora_nome}} — CNPJ {{vendedora_cnpj}}
  Empreendimento          {{empreendimento_codigo}} — {{empreendimento}}
  Endereço                {{endereco}}
  Unidade                 {{unidade}} — privativa {{area_privativa}} m², comum {{area_comum}} m², total {{area_total}} m²
  Fração ideal            {{fracao_ideal}}%
  Preço total             {{preco}} ({{preco_extenso}})
  Parte em permuta        {{permuta}}
  Saldo em parcelas       {{saldo_financeiro}}
  Previsão das chaves     {{prazo_entrega}} (tolerância de 180 dias corridos — cláusula 6.2)
  Correção monetária      {{indice_ate}} (data-base {{competencia_base}}) até {{evento_transicao}}; depois {{indice_apos}} + {{juros_apos}} ao mês

SEÇÃO 2 — DAS PARTES
VENDEDORA (PROMITENTE VENDEDORA): {{vendedora_nome}}, inscrita no CNPJ sob o nº {{vendedora_cnpj}}.
COMPRADOR(ES) (PROMISSÁRIO(S) COMPRADOR(ES)):
{{compradores}}
As partes acima, de comum acordo, celebram o presente contrato, que se rege pelas cláusulas seguintes e pela legislação aplicável, em especial a Lei nº 4.591/1964, a Lei nº 13.786/2018, o Código Civil e, quando cabível, o Código de Defesa do Consumidor.

CLÁUSULA 1ª — DO OBJETO
1.1 A VENDEDORA promete vender ao(s) COMPRADOR(ES), que promete(m) comprar, a unidade autônoma nº {{unidade}} do empreendimento {{empreendimento}}, situado em {{endereco}}, com as áreas e a fração ideal indicadas no Quadro-Resumo.
1.2 A unidade integra empreendimento submetido ao regime de incorporação imobiliária, e sua construção seguirá o projeto aprovado e o memorial de incorporação registrado no Cartório de Registro de Imóveis competente.
1.3 As áreas, medidas e características informadas são aproximadas e podem sofrer pequenas variações decorrentes da execução da obra, sem alteração do preço, desde que dentro dos limites da legislação e da tolerância técnica admitida.
{{complementos}}

CLÁUSULA 2ª — DO PREÇO E DA FORMA DE PAGAMENTO
2.1 O preço certo e ajustado é de {{preco}} ({{preco_extenso}}), a ser pago pelo(s) COMPRADOR(ES) nas condições do quadro abaixo e do Anexo I (cronograma detalhado).

{{fluxo_resumo}}

2.2 Os pagamentos serão feitos por boleto bancário, transferência ou depósito identificado, nas datas de vencimento indicadas. Os recibos de quitação serão válidos somente se emitidos pela VENDEDORA ou por instituição por ela indicada.
2.3 Parte do preço, no valor de {{permuta}}, é paga em permuta, nos termos do instrumento próprio, quando houver.
2.4 O pagamento em atraso sujeita o(s) COMPRADOR(ES) a multa moratória de 2% (dois por cento) sobre o valor devido, juros de mora de 1% (um por cento) ao mês, calculados pro rata die, e correção monetária pelo índice contratado.
2.5 A antecipação de parcelas é permitida, com abatimento proporcional dos encargos financeiros, mediante solicitação por escrito. As parcelas antecipadas são imputadas às últimas parcelas vincendas, salvo indicação diversa.

CLÁUSULA 3ª — DA CORREÇÃO MONETÁRIA
3.1 Até {{evento_transicao}}, as parcelas serão corrigidas mensalmente pelo índice {{indice_ate}}, tendo como data-base o mês de {{competencia_base}}.
3.2 Todas as parcelas são emitidas em {{indice_ate}}. Na data efetiva de {{evento_transicao}}, prevista para {{prazo_entrega}}, as parcelas em aberto serão atualizadas pelo {{indice_ate}} do mês do evento e, a partir de então, o saldo devedor será corrigido pelo índice {{indice_apos}}, acrescido de juros de {{juros_apos}} ao mês, calculados de forma simples, sem capitalização, salvo se houver previsão expressa e específica em aditivo assinado pelas partes.
3.3 Na extinção ou suspensão do índice, será adotado outro oficial que o substitua, ou, na falta, o de maior correlação, sem prejuízo do equilíbrio do contrato.

CLÁUSULA 4ª — DA IMISSÃO NA POSSE E DA ENTREGA DAS CHAVES
4.1 A entrega das chaves está prevista para {{prazo_entrega}}, condicionada à conclusão da obra, à expedição do Habite-se e à regularidade dos pagamentos do(s) COMPRADOR(ES).
4.2 A posse somente será transmitida com a quitação das parcelas vencidas até a data da entrega, inclusive os encargos de mora, e após a vistoria da unidade.
4.3 A partir da entrega das chaves ou da data de notificação para recebê-las, o(s) COMPRADOR(ES) passa(m) a responder pelos impostos, taxas, contribuições e despesas de condomínio relativos à unidade.

CLÁUSULA 5ª — DA CONSTRUÇÃO, DA VISTORIA E DA ASSISTÊNCIA TÉCNICA
5.1 A obra será executada conforme o projeto aprovado e o memorial descritivo, podendo a VENDEDORA fazer alterações que não reduzam o padrão da unidade, por exigência legal, técnica ou de fornecimento, mediante materiais equivalentes ou superiores.
5.2 A unidade será vistoriada em conjunto com o(s) COMPRADOR(ES), que assinarão o termo de vistoria, com a relação de eventuais pendências a serem sanadas em prazo razoável.
5.3 A VENDEDORA responde pela solidez e segurança da obra e pelos prazos de garantia previstos em lei e na norma técnica de desempenho, conforme o Manual do Proprietário.
5.4 A garantia não cobre danos decorrentes de mau uso, falta de manutenção, reformas ou alterações feitas pelo(s) COMPRADOR(ES).

CLÁUSULA 6ª — DO PRAZO DE ENTREGA E DA TOLERÂNCIA
6.1 O prazo de entrega é o indicado no Quadro-Resumo.
6.2 Fica admitida tolerância de 180 (cento e oitenta) dias corridos, contados da data prevista, para a conclusão e a entrega da unidade, sem qualquer penalidade à VENDEDORA, nos termos desta cláusula expressa e clara.
6.3 Esgotada a tolerância sem a entrega, e sem que o atraso decorra de caso fortuito ou força maior, o(s) COMPRADOR(ES) poderá(ão) optar pela resolução do contrato, com a restituição integral e imediata dos valores pagos, devidamente corrigidos, ou pela manutenção do contrato, com a multa e os encargos previstos em lei para o atraso.
6.4 O prazo poderá ser prorrogado, sem direito a indenização, por caso fortuito ou força maior, que a VENDEDORA comunicará ao(s) COMPRADOR(ES) por escrito.

CLÁUSULA 7ª — DAS OBRIGAÇÕES DO(S) COMPRADOR(ES)
7.1 Pagar pontualmente o preço, manter atualizados o endereço, o telefone e o e-mail, e comunicar por escrito qualquer mudança.
7.2 Não ceder ou transferir este contrato sem a anuência prévia e por escrito da VENDEDORA, com análise cadastral e de capacidade financeira do cessionário.
7.3 Respeitar a convenção de condomínio, o regimento interno e as normas do empreendimento, após a entrega.
7.4 Arcar com as despesas de escritura, registro, imposto de transmissão (ITBI) e demais despesas de transferência da propriedade.

CLÁUSULA 8ª — DA ESCRITURA E DO FINANCIAMENTO
8.1 Quitado o preço, ou concluída a transferência do saldo devedor a instituição financeira, a VENDEDORA outorgará a escritura definitiva em até 90 (noventa) dias após a solicitação do(s) COMPRADOR(ES) e a apresentação dos documentos necessários.
8.2 Caso o saldo seja financiado, o(s) COMPRADOR(ES) deverá(ão) iniciar o processo de crédito junto à instituição de sua escolha em tempo hábil, arcando com as taxas e exigências dela. A VENDEDORA fornecerá os documentos do empreendimento.
8.3 A recusa do crédito por fato imputável ao(s) COMPRADOR(ES) não desobriga o pagamento nas condições deste contrato.

CLÁUSULA 9ª — DAS GARANTIAS
9.1 {{garantias}}
9.2 Enquanto não quitado o preço, a VENDEDORA conserva a propriedade da unidade, que poderá ser dada em garantia ao financiamento da obra, ficando assegurados ao(s) COMPRADOR(ES) os direitos previstos na Lei nº 4.591/1964.

CLÁUSULA 10ª — DO ATRASO NOS PAGAMENTOS, DA RESOLUÇÃO E DO DISTRATO
10.1 O inadimplemento de qualquer parcela por mais de 30 (trinta) dias, depois de notificado o(s) COMPRADOR(ES) para purgar a mora em 15 (quinze) dias, autoriza a VENDEDORA a promover a resolução do contrato, nos termos da lei.
10.2 Na resolução por inadimplemento ou na desistência do(s) COMPRADOR(ES), a VENDEDORA restituirá os valores pagos, descontados: (a) a cláusula penal de 25% (vinte e cinco por cento) da quantia paga, que será de até 50% (cinquenta por cento) se o empreendimento estiver submetido ao patrimônio de afetação; (b) a comissão de corretagem, se paga pela VENDEDORA; (c) os impostos e despesas ligados à unidade até a data da resolução; e (d) a taxa de fruição de 0,5% (meio por cento) ao mês sobre o valor atualizado do contrato, pro rata die, se a posse tiver sido transmitida.
10.3 A restituição será feita de uma só vez em até 30 (trinta) dias após a emissão do Habite-se; no caso de patrimônio de afetação, em até 180 (cento e oitenta) dias contados da resolução, nos termos do art. 67-A da Lei nº 4.591/1964.
10.4 O(s) COMPRADOR(ES) declara(m) ter lido e compreendido, de forma destacada, as cláusulas 6ª (prazo de tolerância) e 10ª (resolução e distrato), e manifesta(m) a sua concordância específica com elas pela assinatura ao final.

CLÁUSULA 11ª — DO DIREITO DE ARREPENDIMENTO
11.1 Quando o contrato for firmado fora do estande de vendas ou por meios de comunicação a distância, o(s) COMPRADOR(ES) poderá(ão) desistir em até 7 (sete) dias a contar da assinatura, com a devolução integral dos valores pagos, incluída a comissão de corretagem, nos termos do art. 49 do Código de Defesa do Consumidor.

CLÁUSULA 12ª — DA CESSÃO E DA TRANSFERÊNCIA
12.1 A cessão dos direitos deste contrato depende da anuência expressa da VENDEDORA, que não será negada sem justo motivo, e do pagamento da taxa de transferência, se prevista, além do cumprimento das obrigações pendentes pelo cedente.

CLÁUSULA 13ª — DA PROTEÇÃO DE DADOS PESSOAIS
13.1 As partes tratarão os dados pessoais trocados em razão deste contrato apenas para as finalidades de execução do contrato, cumprimento de obrigações legais e regulatórias, proteção do crédito e exercício regular de direitos, conforme a Lei nº 13.709/2018 (LGPD).
13.2 O(s) COMPRADOR(ES) poderá(ão) exercer os direitos de titular mediante solicitação à VENDEDORA, pelos canais por ela informados.

CLÁUSULA 14ª — DAS DISPOSIÇÕES GERAIS
14.1 Este contrato obriga as partes e seus sucessores. A tolerância de uma parte quanto ao descumprimento de qualquer cláusula não implica novação nem renúncia.
14.2 Alterações só valem se feitas por escrito e assinadas pelas partes. As comunicações serão feitas aos endereços e e-mails indicados no cadastro, valendo como entregues quando enviadas ao último endereço informado.
14.3 Fazem parte deste contrato: o Quadro-Resumo, o cronograma de pagamento (Anexo I) e o memorial descritivo.
14.4 As partes poderão assinar este contrato por meio eletrônico, com a validade jurídica reconhecida pela Medida Provisória nº 2.200-2/2001 e pela Lei nº 14.063/2020.

CLÁUSULA 15ª — DO FORO
15.1 Fica eleito o foro da Comarca de {{foro}}, local do imóvel, para dirimir quaisquer dúvidas oriundas deste contrato, com renúncia a qualquer outro, por mais privilegiado que seja, ressalvado o foro do domicílio do consumidor, quando a lei assim garantir.

E, por estarem de acordo, as partes assinam este contrato em duas vias de igual teor, na presença de duas testemunhas.

{{data_extenso}}

____________________  ____________________
VENDEDORA  COMPRADOR
{{vendedora_nome}}  {{comprador_nome}}

____________________  ____________________
TESTEMUNHA 1  TESTEMUNHA 2
Nome:  Nome:
CPF:  CPF:

SEÇÃO — ANEXO I: CRONOGRAMA DE PAGAMENTO DETALHADO
{{fluxo}}
T;
    }

    // ------------------------------------------------------------------ modelo

    private function ativo()
    {
        return $this->db()->table('com_contrato_modelos')->where('ativo', 1)->orderByDesc('versao')->first();
    }

    public function vigente(): array
    {
        try { $m = $this->ativo(); } catch (\Throwable $e) { $m = null; }
        return $m ? ['conteudo' => (string) $m->conteudo, 'versao' => (int) $m->versao, 'proprio' => true] : ['conteudo' => self::padrao(), 'versao' => 0, 'proprio' => false];
    }

    public function carregar(int $empId): array
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $v = $this->vigente();
        try { $hist = $this->db()->table('com_contrato_modelos')->orderByDesc('versao')->limit(10)->get(['versao', 'usuario', 'created_at', 'ativo'])->all(); } catch (\Throwable $e) { $hist = []; }
        $v['conteudo'] = MinutaHtml::normalizar($v['conteudo']);
        return $v + ['historico' => $hist, 'padrao' => MinutaHtml::normalizar(self::padrao()),
            'variaveis' => array_map(function ($k, $x) { return ['nome' => $k, 'descricao' => $x[0]]; }, array_keys(self::VARIAVEIS), array_values(self::VARIAVEIS))];
    }

    public function campos(string $texto): array
    {
        preg_match_all('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', $texto, $m);
        return array_values(array_unique(array_map('strtolower', $m[1])));
    }

    private function limpar(string $conteudo): string
    {
        return rtrim(preg_replace('/[^\P{C}\n\t]+/u', '', str_replace(["\r\n", "\r"], "\n", $conteudo)));
    }

    public function salvar(int $empId, string $conteudo): array
    {
        $this->exigir('precificar'); $this->empAcesso($empId);
        $t = MinutaHtml::normalizar($this->limpar($conteudo)); $erros = [];
        if (mb_strlen(MinutaHtml::textoPuro($t)) < 300) { $erros[] = 'O modelo está curto demais (mínimo de 300 caracteres de texto).'; }
        if (mb_strlen($t) > 400000) { $erros[] = 'O modelo passou do tamanho máximo (400.000 caracteres com a formatação).'; }
        $desc = array_values(array_diff($this->campos($t), array_keys(self::VARIAVEIS)));
        if ($desc) { $erros[] = 'Campo(s) que não existem: {{' . implode('}}, {{', $desc) . '}}. Use a lista de campos ao lado.'; }
        if ($erros) { throw new TerrenoException($erros); }
        return $this->tx(function () use ($empId, $t) {
            $db = $this->db(); $ver = (int) $db->table('com_contrato_modelos')->max('versao') + 1;
            $db->table('com_contrato_modelos')->update(['ativo' => 0]);
            $db->table('com_contrato_modelos')->insert(['versao' => $ver, 'conteudo' => $t, 'ativo' => 1, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'CONTRATO: MODELO DA MINUTA ALTERADO', null, ['versao' => $ver], null, null, null, 'CONTRATO_MODELO', null);
            return ['versao' => $ver];
        });
    }

    public function restaurar(int $empId): void
    {
        $this->exigir('precificar'); $this->empAcesso($empId);
        $this->tx(function () use ($empId) {
            $this->db()->table('com_contrato_modelos')->update(['ativo' => 0]);
            $this->registrar($empId, 'CONTRATO: MODELO DA MINUTA RESTAURADO', null, null, null, null, null, 'CONTRATO_MODELO', null);
        });
    }

    // ------------------------------------------------------------------ dados e geração

    /** Composição do saldo pago em parcelas (sem a permuta): " (entrada R$ x + 5 reforços R$ y + 60 mensais R$ z)". */
    private function composicaoSaldo($parc, array $cfg): string
    {
        $g = [];
        foreach ($parc as $p) { if ($p->tipo === 'PERMUTA') { continue; } $k = $p->tipo; $g[$k] = $g[$k] ?? ['n' => 0, 't' => 0.0]; $g[$k]['n']++; $g[$k]['t'] += (float) $p->valor; }
        if (!$g) { return ''; }
        $nomes = ['SINAL' => ['sinal', 'sinais'], 'ENTRADA' => ['entrada', 'entradas'], 'MENSAL' => ['mensal', 'mensais'], 'REFORCO' => ['reforço', 'reforços'], 'CHAVES' => ['parcela nas chaves', 'parcelas nas chaves'], 'FINANCIAMENTO' => ['financiamento', 'financiamentos']];
        $it = [];
        foreach ($g as $k => $x) { $nm = $nomes[$k] ?? [mb_strtolower($cfg['tipos_parcela'][$k] ?? $k), mb_strtolower($cfg['tipos_parcela'][$k] ?? $k)]; $it[] = ($x['n'] > 1 ? $x['n'] . ' ' . $nm[1] : $nm[0]) . ' ' . $this->fBrl($x['t']); }
        return ' (' . implode(' + ', $it) . ')';
    }

    private function fBrl($v): string { return 'R$ ' . number_format((float) $v, 2, ',', '.'); }
    private function fDt($d): string { return $d ? date('d/m/Y', strtotime($d)) : 'a definir'; }
    private function fDoc($v): string
    {
        $d = preg_replace('/\D+/', '', (string) $v);
        if (strlen($d) === 11) { return 'CPF ' . preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $d); }
        if (strlen($d) === 14) { return 'CNPJ ' . preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $d); }
        return $v ? (string) $v : 'documento não informado';
    }

    /** Valores dos campos do modelo para um contrato. */
    public function dados(int $empId, int $cid): array
    {
        return $this->montar($empId, $cid)[0];
    }

    /** [valores em texto, blocos em HTML (lista de compradores, complementos, quadro e cronograma de pagamento)]. */
    private function montar(int $empId, int $cid): array
    {
        $db = $this->db(); $cfg = config('comercial');
        $c = $db->table('com_contratos')->where('id', $cid)->where('emp_id', $empId)->first();
        if (!$c) { throw new TerrenoException('Contrato não encontrado.', 404); }
        $q = json_decode((string) $c->quadro_resumo, true) ?: [];
        $partes = $db->table('com_contrato_partes as p')->join('com_leads as l', 'l.id', '=', 'p.lead_id')->where('p.contrato_id', $cid)->orderBy('p.id')->get(['p.papel', 'l.nome', 'l.cpf_cnpj', 'l.email', 'l.telefone']);
        $comp = '';
        foreach ($partes as $p) { $comp .= '- ' . $p->nome . ' (' . mb_strtolower($cfg['papeis_participante'][$p->papel] ?? $p->papel) . '), ' . $this->fDoc($p->cpf_cnpj) . ($p->email ? ', e-mail ' . $p->email : '') . ($p->telefone ? ', telefone ' . $p->telefone : '') . "\n"; }
        $comp = rtrim($comp) ?: '- (informe as partes compradoras)';
        $u = $q['unidade'] ?? []; $nf = function ($x, $d = 2) { return number_format((float) $x, $d, ',', '.'); };
        $cps = '';
        foreach (($q['complementos'] ?? []) as $x) { $cps .= '  Inclui: ' . ($cfg['tipos_complemento'][$x['tipo']] ?? $x['tipo']) . ' ' . $x['codigo'] . (!empty($x['descricao']) ? ' — ' . $x['descricao'] : '') . "\n"; }
        $parc = $db->table('com_contrato_parcelas')->where('contrato_id', $cid)->orderBy('ordem')->get();
        $det = '';
        foreach ($parc as $p) { $det .= sprintf("  %3d) %-18s %s  %s%s\n", $p->ordem, $cfg['tipos_parcela'][$p->tipo] ?? $p->tipo, $p->vencimento ? date('d/m/Y', strtotime($p->vencimento)) : 'a definir', $this->fBrl($p->valor), $p->indice ? '  [' . $p->indice . ']' : ''); }
        $grp = [];
        foreach ($parc as $p) {
            $k = $p->tipo . '|' . ($p->indice ?? '');
            if (!isset($grp[$k])) { $grp[$k] = ['t' => $p->tipo, 'n' => 0, 'tot' => 0.0, 'uni' => (float) $p->valor, 'ini' => $p->vencimento, 'fim' => $p->vencimento, 'ind' => $p->indice]; }
            $grp[$k]['n']++; $grp[$k]['tot'] += (float) $p->valor; $grp[$k]['fim'] = $p->vencimento;
        }
        $res = sprintf("  %-20s %4s  %-16s %-16s %s\n", 'Parcela', 'Qtd', '1ª parcela', 'Total', 'Vencimentos / correção');
        foreach ($grp as $g) { $res .= sprintf("  %-20s %4d  %-16s %-16s %s%s\n", $cfg['tipos_parcela'][$g['t']] ?? $g['t'], $g['n'], $this->fBrl($g['uni']), $this->fBrl($g['tot']), $this->fDt($g['ini']) . ($g['n'] > 1 ? ' a ' . $this->fDt($g['fim']) : ''), $g['ind'] ? ' [' . $g['ind'] . ']' : ''); }
        $meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        $end = (string) ($q['empreendimento']['endereco'] ?? '');
        $foro = trim((string) (strrpos($end, ',') !== false ? substr($end, strrpos($end, ',') + 1) : '')) ?: 'da situação do imóvel';
        $ind = $q['indices'] ?? [];
        $h = function ($x) { return e((string) $x); };
        $bComp = '';
        foreach ($partes as $p) { $bComp .= '<li><strong>' . $h($p->nome) . '</strong> (' . $h(mb_strtolower($cfg['papeis_participante'][$p->papel] ?? $p->papel)) . '), ' . $h($this->fDoc($p->cpf_cnpj)) . ($p->email ? ', e-mail ' . $h($p->email) : '') . ($p->telefone ? ', telefone ' . $h($p->telefone) : '') . '</li>'; }
        $bCps = '';
        foreach (($q['complementos'] ?? []) as $x) { $bCps .= '<li>Inclui: ' . $h(($cfg['tipos_complemento'][$x['tipo']] ?? $x['tipo']) . ' ' . $x['codigo'] . (!empty($x['descricao']) ? ' — ' . $x['descricao'] : '')) . '</li>'; }
        $bRes = '<table class="f"><thead><tr><th>Parcela</th><th class="c">Qtd</th><th class="r">1ª parcela</th><th class="r">Total</th><th>Vencimentos / correção</th></tr></thead><tbody>'; $soma = 0.0;
        foreach ($grp as $g) { $soma += $g['tot']; $bRes .= '<tr><td>' . $h($cfg['tipos_parcela'][$g['t']] ?? $g['t']) . '</td><td class="c">' . $g['n'] . '</td><td class="r">' . $this->fBrl($g['uni']) . '</td><td class="r">' . $this->fBrl($g['tot']) . '</td><td>' . $h($this->fDt($g['ini']) . ($g['n'] > 1 ? ' a ' . $this->fDt($g['fim']) : '') . ($g['ind'] ? ' [' . $g['ind'] . ']' : '')) . '</td></tr>'; }
        $bRes .= '<tr class="tot"><td colspan="3">Total do preço</td><td class="r">' . $this->fBrl($soma) . '</td><td></td></tr></tbody></table>';
        $bDet = '<table class="f"><thead><tr><th class="c">Nº</th><th>Parcela</th><th class="c">Vencimento</th><th class="r">Valor</th><th>Correção</th></tr></thead><tbody>'; $soma = 0.0;
        foreach ($parc as $p) { $soma += (float) $p->valor; $bDet .= '<tr><td class="c">' . (int) $p->ordem . '</td><td>' . $h($cfg['tipos_parcela'][$p->tipo] ?? $p->tipo) . '</td><td class="c">' . ($p->vencimento ? date('d/m/Y', strtotime($p->vencimento)) : 'a definir') . '</td><td class="r">' . $this->fBrl($p->valor) . '</td><td>' . $h($p->indice ?? '') . '</td></tr>'; }
        $bDet .= '<tr class="tot"><td colspan="3">Total</td><td class="r">' . $this->fBrl($soma) . '</td><td></td></tr></tbody></table>';
        $blocos = ['compradores' => $bComp ? '<ul class="partes">' . $bComp . '</ul>' : '<p>(informe as partes compradoras)</p>', 'complementos' => $bCps ? '<ul>' . $bCps . '</ul>' : '',
            'fluxo_resumo' => $parc->count() ? $bRes : '<p>(sem parcelas cadastradas)</p>', 'fluxo' => $parc->count() ? $bDet : '<p>(sem parcelas cadastradas)</p>'];
        return [[
            'numero' => $c->numero, 'data_extenso' => (int) date('j') . ' de ' . $meses[(int) date('n')] . ' de ' . date('Y') . '.', 'data_emissao' => date('d/m/Y'),
            'vendedora_nome' => (string) ($q['empresa_vendedora']['nome'] ?? ''), 'vendedora_cnpj' => (string) (($q['empresa_vendedora']['cnpj'] ?? '') ?: '—'),
            'compradores' => $comp, 'comprador_nome' => (string) ($partes[0]->nome ?? ''), 'comprador_doc' => $this->fDoc($partes[0]->cpf_cnpj ?? ''),
            'empreendimento' => (string) ($q['empreendimento']['nome'] ?? ''), 'empreendimento_codigo' => (string) ($q['empreendimento']['codigo'] ?? ''), 'endereco' => $end ?: '—', 'foro' => $foro,
            'unidade' => (string) ($u['numero'] ?? ''), 'area_privativa' => $nf($u['area_privativa'] ?? 0), 'area_comum' => $nf($u['area_comum'] ?? 0), 'area_total' => $nf($u['area_total'] ?? 0), 'fracao_ideal' => $nf($u['fracao_ideal'] ?? 0, 6), 'vagas' => (string) ($u['vagas'] ?? 0), 'complementos' => rtrim($cps),
            'preco' => $this->fBrl($c->preco), 'preco_extenso' => app(SupContratoModelo::class)->extenso((float) $c->preco), 'permuta' => $this->fBrl($c->permuta_valor), 'saldo_financeiro' => $this->fBrl($c->saldo_financeiro) . $this->composicaoSaldo($parc, $cfg),
            'fluxo_resumo' => rtrim($res), 'fluxo' => rtrim($det),
            'indice_ate' => (string) ($ind['ate_chaves'] ?? '—'), 'indice_apos' => (string) ($ind['apos_chaves'] ?? '—'), 'juros_apos' => $nf($ind['juros_apos_pct'] ?? 0, 4) . '%',
            'evento_transicao' => (string) ($cfg['eventos_transicao'][$ind['evento_transicao'] ?? ''] ?? ($ind['evento_transicao'] ?? '—')),
            'competencia_base' => !empty($c->competencia_base) ? substr($c->competencia_base, 5, 2) . '/' . substr($c->competencia_base, 0, 4) : date('m/Y', strtotime((string) $c->created_at ?: 'now')),
            'prazo_entrega' => $this->fDt($q['chaves_previstas'] ?? $c->data_chaves_prevista), 'garantias' => trim((string) ($c->garantias ?? '')) ?: 'Não há garantias adicionais além das previstas em lei.',
        ], $blocos];
    }

    public function renderizar(string $texto, array $v, array $blocos = []): string
    {
        if (MinutaHtml::ehHtml($texto)) { return MinutaHtml::renderizar($texto, $v, $blocos); }
        $t = preg_replace_callback('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', function ($m) use ($v) { $k = strtolower($m[1]); return array_key_exists($k, $v) ? (string) $v[$k] : $m[0]; }, $texto);
        return preg_replace("/\n{3,}/", "\n\n", $t);
    }

    /** Minuta (HTML) de um contrato com o modelo vigente (ou o informado, para prévia). Modelo antigo em texto é convertido antes. */
    public function texto(int $empId, int $cid, ?string $modelo = null): string
    {
        $this->empAcesso($empId);
        [$v, $blocos] = $this->montar($empId, $cid);
        return MinutaHtml::renderizar(MinutaHtml::normalizar($modelo !== null ? $modelo : $this->vigente()['conteudo']), $v, $blocos);
    }

    public function previa(int $empId, int $cid, string $modelo): array
    {
        $this->exigir('visualizar');
        return ['texto' => $this->texto($empId, $cid, $this->limpar($modelo))];
    }

    /** Prévia em PDF do modelo com os dados de um contrato (marca d'água PRÉVIA). */
    public function previaPdf(int $empId, int $cid, string $modelo)
    {
        $this->exigir('visualizar');
        $n = (string) $this->db()->table('com_contratos')->where('id', $cid)->where('emp_id', $empId)->value('numero');
        return \App\Support\PdfSaida::contrato($this->texto($empId, $cid, $this->limpar($modelo)), 'Prévia do modelo — contrato ' . $n, 'previa-modelo-' . $cid . '.pdf', true, []);
    }

    // ------------------------------------------------------------------ importar contrato em PDF

    /**
     * Lê o texto do PDF e propõe o modelo: organiza títulos e itens e troca por campos o que dá para reconhecer com segurança
     * (CNPJ da vendedora, CPF do 1º comprador, preço, data). Nada é salvo: a pessoa revisa e salva no editor.
     */
    public function importarPdf(int $empId, $arquivo): array
    {
        $this->exigir('precificar'); $this->empAcesso($empId);
        if (!$arquivo || !$arquivo->isValid()) { throw new TerrenoException('Envie o contrato em PDF.'); }
        if (strtolower($arquivo->getClientOriginalExtension()) !== 'pdf' || $arquivo->getSize() > 15 * 1024 * 1024) { throw new TerrenoException('O arquivo precisa ser um PDF de até 15 MB.'); }
        if (strncmp((string) file_get_contents($arquivo->getRealPath(), false, null, 0, 5), '%PDF-', 5) !== 0) { throw new TerrenoException('O arquivo não parece ser um PDF válido.'); }
        try {
            $texto = (new \Smalot\PdfParser\Parser())->parseFile($arquivo->getRealPath())->getText();
        } catch (\Throwable $e) {
            throw new TerrenoException('Não consegui ler este PDF (protegido ou corrompido).');
        }
        $texto = trim((string) $texto);
        if (mb_strlen(preg_replace('/\s+/u', '', $texto)) < 400) { throw new TerrenoException('Este PDF quase não tem texto: provavelmente é digitalizado (imagem). Use um PDF com texto selecionável.'); }
        [$modelo, $subs] = $this->paraModelo($texto);
        $modelo = MinutaHtml::normalizar($modelo);
        return ['conteudo' => $modelo, 'substituicoes' => $subs, 'caracteres' => mb_strlen(MinutaHtml::textoPuro($modelo))];
    }

    /** Organiza o texto bruto do PDF em parágrafos/cláusulas e troca dados reconhecíveis por campos. */
    private function paraModelo(string $t): array
    {
        $t = str_replace(["\r\n", "\r", "\f", "\xC2\xA0"], ["\n", "\n", "\n", ' '], $t);
        $t = preg_replace('/[^\P{C}\n\t]+/u', '', $t);
        $t = preg_replace('/\bP[áa]gina\s+\d+\s+de\s+\d+\b/iu', '', $t);   // rodapé de paginação
        $t = preg_replace('/(\p{L})-\n(\p{Ll})/u', '$1$2', $t);
        $t = preg_replace('/[ \t]+/', ' ', $t);
        $linhas = array_map('trim', explode("\n", $t));
        $cont = array_count_values(array_filter($linhas, function ($l) { return $l !== '' && mb_strlen($l) < 90; }));
        $linhas = array_values(array_filter($linhas, function ($l) use ($cont) {
            if (preg_match('/^(p[áa]g(ina)?\.?\s*)?\d+\s*(\/|de)\s*\d+$/iu', $l) || preg_match('/^\d{1,3}$/', $l)) { return false; }
            return !($l !== '' && isset($cont[$l]) && $cont[$l] >= 4);
        }));
        $saida = []; $par = '';
        $fecha = function () use (&$saida, &$par) { if ($par !== '') { $saida[] = trim($par); $par = ''; } };
        foreach ($linhas as $l) {
            if ($l === '') { $fecha(); continue; }
            $titulo = preg_match('/^(CL[ÁA]USULA|CAP[ÍI]TULO|SE[ÇC][ÃA]O|QUADRO)\b/iu', $l);
            $item = preg_match('/^(\d{1,2}(\.\d{1,2}){1,3}[\.\)]?|[a-z]\)|[IVX]+\s*[-–.)])\s+\S/u', $l);
            if ($titulo || $item) { $fecha(); $par = $l; if ($titulo) { $fecha(); } continue; }
            $par .= ($par === '' ? '' : ' ') . $l;
        }
        $fecha();
        $blocos = []; $atual = '';
        foreach ($saida as $b) {
            if (preg_match('/^(CL[ÁA]USULA|CAP[ÍI]TULO|SE[ÇC][ÃA]O)\b/iu', $b)) {
                if ($atual !== '') { $blocos[] = $atual; }
                $atual = mb_strlen($b) < 140 ? mb_strtoupper($b) : $b;
            } elseif ($atual !== '' && preg_match('/^(\d{1,2}(\.\d{1,2}){1,3}[\.\)]?|[a-z]\))\s/u', $b)) {
                $atual .= "\n" . $b;
            } else {
                if ($atual !== '') { $blocos[] = $atual; $atual = ''; }
                $blocos[] = $b;
            }
        }
        if ($atual !== '') { $blocos[] = $atual; }
        $m = implode("\n\n", $blocos); $subs = [];
        if (preg_match('/\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}/', $m, $x, PREG_OFFSET_CAPTURE)) { $m = substr_replace($m, '{{vendedora_cnpj}}', $x[0][1], strlen($x[0][0])); $subs[] = 'CNPJ ' . $x[0][0] . ' → {{vendedora_cnpj}} (confira se é o da vendedora)'; }
        if (preg_match('/\d{3}\.\d{3}\.\d{3}-\d{2}/', $m, $x, PREG_OFFSET_CAPTURE)) { $m = substr_replace($m, '{{comprador_doc}}', $x[0][1], strlen($x[0][0])); $subs[] = 'CPF ' . $x[0][0] . ' → {{comprador_doc}} (confira)'; }
        if (preg_match('/(pre[çc]o|valor total)[^\n]{0,120}?(R\$\s*[\d\.]+,\d{2})(\s*\([^)]{5,200}\))?/iu', $m, $x, PREG_OFFSET_CAPTURE)) {
            $len = strlen($x[2][0]) + (isset($x[3]) ? strlen($x[3][0]) : 0);
            $m = substr_replace($m, '{{preco}} ({{preco_extenso}})', $x[2][1], $len); $subs[] = 'Preço ' . $x[2][0] . ' → {{preco}} ({{preco_extenso}})';
        }
        if (preg_match_all('/\d{1,2} de \p{L}+ de \d{4}\.?/u', $m, $xs, PREG_OFFSET_CAPTURE) && $xs[0]) {
            $ult = end($xs[0]);
            if ($ult[1] > strlen($m) * 0.6) { $m = substr_replace($m, '{{data_extenso}}', $ult[1], strlen($ult[0])); $subs[] = 'Data ' . $ult[0] . ' → {{data_extenso}}'; }
        }
        $subs[] = 'Nomes das partes, endereço, unidade, áreas e cronograma não foram trocados: insira os campos da lista onde couber (ex.: {{compradores}}, {{unidade}}, {{fluxo_resumo}}).';
        return [rtrim($m), $subs];
    }
}
