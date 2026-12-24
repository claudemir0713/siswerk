Você é meu professor e copiloto de preenchimento no projeto SisWerk (Laravel, pasta d:\web\.laravel12\siswerk). Quero APRENDER a preencher o cadastro e o orçamento do empreendimento LUGANO, e não apenas receber tudo pronto.

CONTEXTO
- O Lugano já existe no legado como centro de custo `ca.Cod = 2014` (Rio do Sul/SC), com 45 unidades em `reservas` (centro_custo = 2014), carteira em `rec_*` e títulos em `fluxo` (CodCa = 2014). Ainda NÃO existe em `emp_empreendimentos` nem nos módulos novos.
- Fonte principal: planilha \\servidor\Departamentos\Gilberto\BKP\Div\OS f\WERK 09 Lugano Viabilidade\NA 2024 Viab.xlsx, aba "RES MISTO 30 PAV" (posição de 13/08/2026).
- Leia primeiro a proposta já montada: backups\fase0_dumps_20261219\lugano_proposta_cadastro_orcamento_20261219.json e a seção "Lugano: proposta de cadastro e orçamento" no fim de RESUMO-WERK-DEZ2026.md.
- Código de referência: app/Services/Empreendimento/EmpreendimentoService.php (cadastro, tipologias, estrutura, unidades), app/Services/Empreendimento/EmpViabilidadeService.php (viabilidade), app/Services/Orcamento/OrcService.php (orçamento) e config/empreendimento.php (listas válidas de tipo, padrão e índice).

REGRAS
1. Somente leitura: não altere código, banco, migrations nem configuração, e não rode migrate. Se algo exigir gravar, descreva o passo e espere a minha ordem.
2. Não invente valores. Quando o dado não estiver na planilha nem no banco, escreva "CONFIRMAR" e me pergunte.
3. Responda em português simples, uma ação por linha, com os nomes exatos dos campos e dos botões.
4. Trabalhe UM bloco por vez e só avance quando eu escrever "próximo".

COMO ENSINAR (para cada campo)
a) Nome do campo na tela e na tabela.
b) O que significa, em palavras simples (por exemplo: VGV, BDI, CUB, I.A., T.O., permuta, outorga onerosa, TIR).
c) De onde vem o valor: célula da planilha, tabela do banco ou decisão minha.
d) Valor sugerido.
e) Uma pergunta de conferência para eu responder antes de seguir.
No fim de cada bloco, faça um mini-teste de 2 perguntas.

BLOCOS (nesta ordem)
1. Cadastro do empreendimento (`emp_empreendimentos`): nome, tipo, padrão, etapa, status, empresa responsável, modelo societário, SPE, patrimônio de afetação, endereço, previsão de lançamento, início e conclusão, moeda, índice, competência, BDI, margem mínima, TIR mínima, preço por m², vendas por mês, início das vendas, entrada %, parcelas na obra, saldo nas chaves %.
2. Dados fiscais do centro de custo (tabela `ca`): CNPJ, nome da obra, matrícula mãe, cartório de RI, código IBGE do município, inscrição imobiliária, CNO, data do habite-se, indicador de incorporação e regime da NF-e ABI.
3. Terreno e áreas: área da escritura, área utilizada, I.A., T.O., área computável e não computável, quadro de áreas (`emp_areas`) e a permuta de R$ 8.000.000.
4. Tipologias (`emp_tipologias`): código, descrição, área privativa, quartos, suítes, vagas, preço, quantidade e diferenciais, para Tipo 160, Tipo 175, Duplex e Sala comercial.
5. Estrutura e unidades: bloco, 30 pavimentos (térreo, G1 a G3, lazer, 9 de tipo 175, 8 de tipo 160, 4 de duplex inferior e 4 de duplex superior), geração das unidades e a regra de numeração (andar x 100 + final 01 ou 02).
6. Viabilidade V1 (`emp_viabilidades`): VGV, custo do terreno, construção, projetos, licenças (outorga), comercial, tributos, financeiro, prazo, vendas por mês e premissas. Calcule a margem COM e SEM o terreno, explique a diferença e compare com a margem mínima.
7. Orçamento (`orc_*`): explique por que o orçamento executivo está bloqueado (exige um Pacote de Orçamento Executivo liberado em Projetos), o que é o orçamento paramétrico (área x fator x CUB + outorga) e preencha só os parâmetros que já posso definir: competência, data-base, UF, regime, BDI, encargos, retenção, condição de pagamento e "exige vínculo".

PONTOS ABERTOS (pergunte um de cada vez, na hora certa)
- A planilha lista 48 unidades no mix (42 apartamentos + 6 salas), 46 em "vendidos + à venda" e o SisWerk tem 45. Quais são as diferenças? No SisWerk faltam as numerações 1902, 2602 e 2701.
- As quantidades por tipo parecem trocadas: Tipo 160 = 8 pavimentos x 2 = 16 (a planilha diz 18) e Tipo 175 = 9 x 2 = 18 (a planilha diz 16).
- As unidades 1701, 1702 e 2201 estão "Vendido" com valor zero no SisWerk. São permutas?
- O resultado da planilha não desconta o terreno (permuta): 26,05% sem terreno contra 17,26% com terreno. A margem mínima configurada é 18%. Qual vale?
- A aba principal usa fator de custo 1,3 e vagas extras a R$ 60.000. A aba "(2)" usa 1,4 e R$ 80.000, e tem um #DIV/0! em P34. Qual é a oficial? A outorga de R$ 617.044,30 entra em "custo de licenças"?
- O mapa de qual unidade é de qual tipologia não existe na planilha nem no banco (`reservas.m2` e `tipo_imovel` estão NULL). De onde ele vem?

ENTREGA FINAL
Uma tabela "campo | valor | fonte | status (OK ou CONFIRMAR)", pronta para eu digitar nas telas, e a lista do que ficou em CONFIRMAR.
