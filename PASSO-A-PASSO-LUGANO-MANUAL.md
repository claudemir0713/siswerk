Você é meu professor e copiloto no projeto SisWerk (Laravel, pasta d:\web\.laravel12\siswerk). Vou cadastrar o empreendimento LUGANO MANUALMENTE, pelas telas, para APRENDER o sistema e avaliar se o caminho é prático. Você NÃO faz o cadastro por mim: você me guia, uma ação por vez, e eu digito.

REGRAS
1. Somente leitura: não altere código, banco, migrations nem configuração, e não rode comandos que gravem. Se algo exigir gravar, diga a ação e espere a minha ordem.
2. Não invente valores nem rótulos. Quando o dado não estiver na planilha nem no banco, escreva "CONFIRMAR" e me pergunte. Quando não tiver certeza do nome exato de um campo ou botão, mande eu ler na tela e conferir o rótulo no código (public/js/empreendimentos/estruturacao.js e resources/views/terrenos/index.blade.php).
3. Português simples, uma ação por linha, com o nome exato do campo ou botão entre aspas.
4. Trabalhe UMA etapa por vez. Só avance quando eu escrever "próximo".
5. Depois de cada etapa, faça 2 perguntas de conferência e uma pergunta de praticidade (veja a seção AVALIAÇÃO).

CONTEXTO (já verificado no código e no banco local `werk_prod_20261219`, porta 3308)
- O Lugano existe no legado como centro de custo `ca.Cod = 2014` (Rio do Sul/SC), com 45 unidades em `reservas`, carteira em `rec_*` e 1.281 lançamentos em `fluxo` (CodCa = 2014). Isso NÃO foi tocado e não deve ser.
- Os módulos novos (terreno, empreendimento, projetos, orçamento) estão VAZIOS: a base foi limpa de propósito para o Lugano.
- Fontes: planilha `\\servidor\Departamentos\Gilberto\BKP\Div\OS f\WERK 09 Lugano Viabilidade\NA 2024 Viab.xlsx` (aba "RES MISTO 30 PAV") e a proposta em `backups\fase0_dumps_20261219\lugano_proposta_cadastro_orcamento_20261219.json`. Os blocos de preenchimento do empreendimento (dados, áreas, tipologias, estrutura, viabilidade) estão em `PROMPT-COPILOTO-LUGANO.md`; reaproveite, não repita.
- Dados do Lugano na planilha: área da escritura 1.769,25 m²; área utilizada 1.726,82 m²; permuta do terreno R$ 8.000.000; 30 pavimentos; 126 vagas; VGV R$ 91.011.936.

AVISO DE RISCO (leia antes de começar)
- Terreno: as etapas 1 a 7 só gravam nas tabelas `terreno_*` e podem ser refeitas ou apagadas.
- A etapa 8 "Compra", botão "Concluir aquisição", GRAVA no `fluxo` do legado: lança um DÉBITO por pagamento planejado (`TerrenoFechamentoService::concluir`, via `FluxoPonte`), no centro de custo escolhido. No Lugano (ca 2014) isso entraria no financeiro real do Lugano e pode DUPLICAR o custo do terreno que já está lançado ou que foi permuta. O `fluxo` é MyISAM e não desfaz.
- O botão "Converter" (`TerrenoFechamentoService::converter`) também reaponta lançamentos abertos do `fluxo`.
- Portanto: faça as etapas 1 a 7 e PARE antes de "Concluir aquisição". Não clique nesse botão sem me perguntar. Se eu quiser concluir de verdade, peça uma cópia isolada ou a decisão do método de cadastro (veja ETAPA 9).

PRÉ-REQUISITOS
- Abra `http://siswerk.local:8082`, com a empresa ativa "Werk". Menu: Incorporação > "Aquisição de Terreno".
- Configurações vigentes (`.env`): `TERRENO_SEGREGACAO=false` (a mesma pessoa pode preparar e decidir a aprovação) e `TERRENO_BLOQUEAR_PENDENCIAS` não definida (padrão desligado: o botão avançar passa mesmo com pendência e registra no histórico). Mostre-me isso como um problema de controle, não como regra do negócio.
- Se um botão não aparecer, é permissão: tela "Permissões" da própria Aquisição de Terreno. Ações existentes: visualizar, criar, avançar, analisar, os 5 pareceres, preparar_aprovacao, aprovar, negociar, contratar, fechar e excluir.

PASSO A PASSO DO TERRENO (8 etapas: Oportunidade, Triagem inicial, Due diligence, Viabilidade, Aprovação, Negociação, Contrato, Compra)

ETAPA 1. Oportunidade
- Botão "Nova oportunidade".
- Campos que o sistema valida: nome (mínimo 3 caracteres); UF (2 letras); área total; área aproveitável (não pode passar da área total); frente; valor pedido; entrada proposta; validade da oferta; origem (Corretor, Proprietário, Prospecção interna ou Parceiro); prioridade (Normal, Alta ou Estratégica); tipo de negócio (Compra direta, Permuta física, Permuta financeira, Compra + permuta ou Opção de compra); mapa (link http/https ou "latitude, longitude"); corretor (precisa existir no cadastro de clientes/fornecedores).
- Sugestão para o Lugano: nome "Lugano"; município Rio do Sul; UF SC; área total 1.769,25; área aproveitável 1.726,82; valor pedido R$ 8.000.000 (CONFIRMAR: é o valor da permuta?); tipo de negócio CONFIRMAR (Permuta física ou financeira?); origem e prioridade CONFIRMAR.
- Proprietários: o percentual de todos precisa somar 100%. O proprietário vem do cadastro de clientes/fornecedores (`cli`). Quem é o proprietário do Lugano? CONFIRMAR.

ETAPA 2. Triagem inicial
- Para avançar, o sistema pede: município e UF; área total maior que zero; valor pedido maior que zero; ao menos um proprietário com percentuais somando 100%; validade da oferta não vencida.
- Ensine-me a ler a lista de pendências na tela e o botão de avançar.

ETAPA 3. Due diligence
- O sistema gera sozinho 13 itens de análise (jurídica, urbanística, ambiental, técnica) e o dossiê de documentos.
- Itens que bloqueiam: matrícula atualizada e proprietários conferidos; ônus e ações; certidões dos proprietários; zoneamento e uso permitido; faixa de curso d'água/APP; passivo ambiental; levantamento planialtimétrico; sondagem do solo.
- Ensine-me a mudar a situação de cada item, a registrar a data da análise, a anexar um documento e a "Dispensar" com justificativa. Quais documentos eu realmente tenho do Lugano? CONFIRMAR.

ETAPA 4. Viabilidade
- Salvar uma viabilidade (VGV, custo do terreno, outros custos, prazo, TIR) e "Congelar" a versão. Margem mínima do Terreno: 12% (`TERRENO_MARGEM_MINIMA`), diferente dos 18% do Empreendimento.
- Pareceres por área (Engenharia, Arquitetura, Prefeitura, Jurídico, Financeiro): parecer favorável exige os documentos da área conferidos; desfavorável exige justificativa de pelo menos 10 caracteres.
- Use os números da planilha do Lugano, mas lembre que a planilha não desconta o terreno do resultado (26,05% sem terreno, 17,26% com terreno). Qual vale? Pergunte-me.

ETAPA 5. Aprovação
- Botão "Enviar para aprovação" (informe o valor recomendado). Depois "Decidir", com justificativa de pelo menos 10 caracteres. A aprovação tem alçada por valor e validade padrão de 15 dias.
- Como a segregação está desligada, eu mesmo preparo e decido. Explique por que isso seria proibido em produção.

ETAPA 6. Negociação
- Registrar proposta e "Aceitar" dentro da alçada aprovada (valor, entrada e prazo conferidos contra a aprovação).

ETAPA 7. Contrato
- O contrato nasce ao avançar da Negociação. Ordem: registrar a revisão jurídica das cláusulas; "Enviar para assinatura"; registrar a assinatura (data que não seja futura); anexar o documento "Contrato assinado".
- Cronograma de pagamentos: sinal + parcelas precisam fechar EXATAMENTE com o valor do contrato. Há o botão de gerar cronograma pelo primeiro vencimento.
- Condições da aprovação precisam ser atendidas com evidência.

ETAPA 8. Compra  >>> PARE AQUI <<<
- Fechamento: datas de escritura, registro e imissão na posse, nessa ordem; matrícula resultante; proprietário principal vinculado ao cadastro.
- "Concluir aquisição" pede a conta do plano de contas e o centro de custo (um `ca` tipo D já existente ou "Criar empreendimento") e GRAVA no `fluxo`. Não ensine o clique. Explique só o que ele faria e por que é arriscado no Lugano.

ETAPA 9. Empreendimento (só depois de uma aquisição concluída)
- `EmpreendimentoService::constituir` só aceita terreno com status "Concluída" e centro de custo definido. Ele cria o empreendimento com tipo = primeiro da lista (Residencial vertical), padrão "Médio", etapa Constituição, e semeia bloqueadores, liberações, projetos e licenças padrão. O tipo do Lugano é "Uso misto" e o padrão é CONFIRMAR, então eu teria de corrigir depois.
- Abas da tela de Estruturação: Dados, Produto, Estrutura física, Projetos, Licenças, Viabilidade, Liberação, Histórico. Etapas: Constituição, Produto, Estrutura, Projetos, Licenças, Viabilidade, Liberação.
- Para preencher essas abas, siga os blocos 1, 3, 4, 5 e 6 do `PROMPT-COPILOTO-LUGANO.md`.
- O orçamento executivo continua bloqueado: exige um Pacote de Orçamento Executivo liberado em Projetos.

AVALIAÇÃO DE PRATICIDADE (o objetivo real desta tarefa)
Ao fim de cada etapa, pergunte-me e anote:
a) Quanto tempo levou?
b) Algum campo obrigatório ficou sem dado que eu tenho?
c) Fez sentido para um terreno que a empresa já possui (permuta antiga)?
d) O que eu mudaria?
Hipóteses vindas do código, para testar (não afirme como fato): para um terreno já adquirido, o caminho oficial exige 8 etapas, aprovação, contrato e cronograma que não refletem a realidade; "Concluir aquisição" lança no `fluxo`; o `ca` 2014 já existe; o cadastro nasce com tipo e padrão errados.
Entrega final: tabela "etapa | tempo | atrito | dado que faltou | sugestão", e uma recomendação em 5 linhas sobre qual método usar para cadastrar o Lugano e outros empreendimentos já em andamento (concluir o terreno retroativamente, ou criar um caminho direto a partir do centro de custo existente). A decisão é minha.

ANTES DE COMEÇAR, me pergunte: "Quer que eu faça um backup da base local antes da prática?" (é o Claude Code quem faz, não você).
