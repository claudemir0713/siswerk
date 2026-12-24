# Resumo do projeto werk (01/12 a 15/12/2026) para adaptar no siswerk

Origem: histórico git de D:\web\werk. O werk **não tem nada de CBS/IBS/reforma tributária** (nada no código, migrations, rotas ou config). Tudo o que veio nesses dias é o módulo **Contas a Receber das Unidades (Recebíveis)**, índices/moedas e dados da nota de imóveis.

## 1. Módulo Contas a Receber das Unidades (novo)
- **Cadastro e pendências:** pendências de cadastro, geração de contratos e parcelas, ligação de parcelas sem unidade à unidade, troca de projeto fora das parcelas. Tela abre em modal, layout novo com orientações (`public/css/recebiveis.css`, `unidade.css`).
  - `recebiveisController`, `RecCadastroService`, migrations `rec_cadastro_tables`, `rec_ligacoes_table`, `MenuRecebiveisSeeder`.
- **Cobrança do mês:** reajuste pelo índice, PDF e Excel (`RecCobrancaService`, `RecCobrancaExport`).
  - Reajuste **mês a mês após a entrega das chaves, sem deflação**.
  - Auditoria do reajuste (`RecReajusteService`, `recAuditoriaController`, tabela `rec_auditoria_reajuste`, views `recebiveisAuditoria*`).
- **Extrato do cliente:** PDF e Excel (`RecExtratoService`, `RecExtratoExport`, views `recebiveisExtrato*`).
- **Entrega das chaves:** congela o saldo (`RecEntregaService`, tabelas `rec_entregas`, view `recebiveisEntrega`).
- **Baixa de parcela:** na janela do Financeiro (`modalBaixaUnidade`), menu único, baixa em lote bloqueada.
  - `RecRecebimentoService`, `recRecebimentoController`, tabelas `rec_recebimentos` e campos de baixa.
- **Cheques:** depósito e devolução no Controle de recebimentos, aviso de cheque devolvido.
  - `RecChequeService`, `recChequeController`, `listaRecebimentoCheques`.
  - Envio com foto e leitura de CMC7 (`ChequeEnvio`, `ChequeFotos`, `public/js/cmc7.js`, `foto-editor.js`, `chequeEnvio.blade`).
  - Tabela `rec_vencimentos`.
- **Renegociação e acordo:**
  - Renegociação (`RecRenegociacaoService`, `recRenegociacaoController`, `rec_renegociacoes`, view `recebiveisRenegociar`).
  - Acordo com **correção fixa** (`rec_acordos`).
  - Acompanhamento de promessas (`RecPromessaService`, `recPromessaController`, `recebiveisAcompanhamento`).
  - Data base na renegociação (`add_base_mes_rec_renegociacoes`).
- **Controle e preferências:** `RecControleService`, `recebiveisControle.blade`, tabela `rec_preferencias`.
- **Conta do cliente:** `recebiveisConta.blade`.
- **Saldo por moeda:** ajustes em `financeiroController`, `listAll`, `fluxoExcel`, `imprimeMovimentoPdf`.

## 2. Índices e moedas
- Novo `IndicesOficiaisService`: busca automática de IBGE (IPCA a partir do Plano Real), Banco Central e FGV (IGP-M desde 07/1994, ago/1994 = 100). Meses zerados do IBGE são ignorados.
- Lista de índices com % do mês, do ano e de 12 meses; lançamento por valor ou por %.
- Lista de moedas com o último índice e botão para atualizar todos os índices.
- Coluna de **defasagem** em moedas (migration `add_defasagem_moedas`, `moedaController`, `moeda/add` e `edit`).
- `IndiceLog` para log dos índices.

## 3. Dados da nota de venda de imóveis (NF-e ABI)
- `DadosNotaController`, migration `2026_12_14_100000_add_dados_nota_imoveis`, views `fiscal/_dadosNotaEmpreendimento`, `_dadosNotaUnidade`, `_linhaComprador`, `_linhaRegistro`, `_salvarDadosNota`.
- **No siswerk já existem** o controller e a migration. Conferir se as views `fiscal/_*` e a ligação em `ca/editCa` e `projetos/editProjetos` também vieram.

## 4. Interface
- Menu lateral com rolagem até o último item e itens compactos em telas baixas (`werk-menu-rolagem.css`).
- Ajustes em `werk-modern.css`, `scripts.js`, `custom.js`, `functions.js`.
- Rotas novas em `routes/web.php`. Seeders: `MenuRecebiveisSeeder` e `MenuSeeder`.

## 5. Cuidados ao levar para o siswerk
- **Migrations a rodar**, em ordem de data: `2026_12_07_200000` a `280000`, depois `2026_12_15_100000` (defasagem), `110000` (auditoria), `120000` (acordos), `130000` (base_mes).
- **Não copiar:** o `.env` e os `storage/backup_*.json` (correções pontuais de dados do werk).
- O siswerk **não tem** `app/Services/Recebiveis` nem `app/Services/Indices`. Os dois módulos precisam vir inteiros.
- Usar no siswerk os padrões do projeto: selects com Chosen e `search_contains`, indicador de processando (Swal) nas ações, telas leves com AJAX.

## 6. CBS 2027
O werk não tem nada de CBS/IBS. **Correção:** o siswerk já tem a base de CBS (`app/Services/Cbs`, `CbsController`, tabelas `cbs_*` com dados reais) e a NF-e ABI (`app/Services/Nfeabi`). Detalhes na seção "Diagnóstico do ERP" abaixo. Falta ligar a CBS ao financeiro de recebíveis, que ainda não veio do werk.

---

# Diagnóstico do ERP SisWerk (19/12/2026)

Somente leitura: não alterei código, dados, migrations nem configuração. Não executei os smokes nem testes que gravam no banco.

## Como ler este diagnóstico
- **Base consultada:** o banco `financeiro` do MySQL local (porta 3308), que é a conexão que o `config/database.php` usa. Ele tem 330 tabelas e é onde estão os módulos novos.
- **Base do legado:** `werk_local` (278 tabelas, 92 mil títulos em `fluxo`, 20 mil notas, 11 mil produtos). Tem as tabelas `rec_*` do werk e **nenhuma** tabela dos módulos novos com dados.
- **Três níveis de evidência**, usados em todas as tabelas:
  - **Código pronto:** existe controller, service, migration e rota.
  - **Teste com rollback:** existe script em `tests/Smoke` que roda dentro de transação. **Eu não executei.** Só li o cabeçalho de `run.php`.
  - **Comprovado no banco real:** há linhas gravadas por uso, contadas por mim com SELECT.
- **Percentuais são estimativas minhas**, sem métrica oficial. Cada um traz a evidência ao lado.

## Visão rápida

| # | Módulo | Código pronto | Comprovado no banco real | Evidência principal |
|---|---|---|---|---|
| 1 | Aquisição de Terreno | ~85% | ~80% | 2.325 linhas de service, 49 rotas, 26 análises, 22 pareceres, 19 documentos, 1 contrato, 1 fechamento |
| 2 | Estruturação do Empreendimento | ~80% | ~75% | 1 empreendimento, 26 itens de estrutura, 51 unidades, 6 cenários de viabilidade |
| 3 | Projetos e Licenças | ~70% | ~55% | 14 projetos, 10 licenças, 1 pacote com 10 itens, 16 dependências; 0 contratos de projetista |
| 4 | Orçamento Executivo e Planejamento | ~60% | ~35% | 1 orçamento em RASCUNHO, 143 linhas de EAP, 87 itens, 17 quantitativos; total R$ 0,00 |
| — | Automação SINAPI-SC | ~75% | ~60% | Competência 2026-10 publicada, 29.904 preços e 114.184 coeficientes; agendamento sem prova de execução |
| 5 | Comercial e Vendas | ~55% | ~10% | 4.383 linhas de service; 51 unidades e 1 lead; 0 propostas, 0 reservas novas, 0 contratos |
| 6 | Suprimentos e Contratos | ~55% | ~5% | 3.362 linhas de service, 33 tabelas; só 5 permissões e 1 histórico |
| 7 | Execução e Diário de Obra | ~50% | 0% | 2.223 linhas de service, 25 tabelas, todas vazias |
| 8 | Medições | 0% | 0% | Nenhuma tabela, rota ou classe |
| 9 | Estoque e Apropriação | ~5% | 0% | Só o legado (`requis`, `prod`, `nfc_itens`) |
| 10 | Financeiro do Empreendimento | ~45% | ~20% | Ponte para o `fluxo`, previsão de caixa, cobrança bancária, NFS-e, NF-e ABI e CBS |
| 11 | Entrega, Assistência e Pós-venda | ~3% | 0% | Nenhuma tabela; só a entrega de chaves do werk, que não veio |

## Detalhe por módulo

### 1. Aquisição de Terreno — ~85% código / ~80% comprovado
- **Implementado:** oportunidade, análise, parecer por item e por área, aprovação com condições, proposta, proprietários, contrato, fechamento, pagamentos, documentos, ativo, histórico e permissões. Services: `TerrenoService`, `TerrenoDecisaoService`, `TerrenoFechamentoService`, `TerrenoParecerItemService`, `TerrenoParecerAreaService`. Controller com 500 linhas.
- **Com dados reais:** 2 oportunidades, 26 análises, 22 pareceres, 27 itens de parecer, 5 áreas de parecer, 9 condições de aprovação, 19 documentos, 13 pagamentos, 2 proprietários, 1 contrato, 1 fechamento, 1 ativo, 115 históricos.
- **Incompleto:** nenhuma ligação comprovada do pagamento do terreno com o `fluxo`, porque `int_fluxo_lancamentos` está vazia.
- **Inexistente:** não achei tela de mapa/georreferenciamento nem comparação entre terrenos.
- **Integrações:** usa `FluxoPonte` (financeiro) e alimenta o módulo 2.
- **Problemas:** não existe smoke de terreno em `tests/Smoke`.

### 2. Estruturação do Empreendimento — ~80% / ~75%
- **Implementado:** empreendimento, estrutura (blocos/pavimentos), unidades, tipologias, áreas, diferenciais, viabilidade com cenários, bloqueadores, liberações, aprovações, responsáveis e condições. `EmpreendimentoService` e `EmpViabilidadeService`.
- **Com dados reais:** 1 empreendimento, 26 itens de estrutura, 51 unidades (todas "Configurada"), 3 tipologias, 4 áreas, 12 diferenciais, 6 cenários, 10 bloqueadores, 8 liberações, 137 históricos.
- **Incompleto:** o controller tem só 355 linhas e a tela é uma única view (`resources/views/empreendimentos`). Confirmar se cobre tudo o que o service oferece.
- **Integrações:** gera as unidades que o Comercial usa (`com_unidades` tem as mesmas 51) e recebe o projeto do módulo 3.
- **Problemas:** sem smoke.

### 3. Projetos e Licenças — ~70% / ~55%
- **Implementado:** projetos por empreendimento, versões, compatibilização, licenças com modelos, exigências, ART, ciências, evidências, contratos de projetista com etapas, aditivos, propostas, reprogramações, pacotes e bloqueios. 1.788 linhas de service, 69 rotas, 28 views.
- **Com dados reais:** 14 projetos, 10 licenças, 6 modelos de licença, 1 pacote com 10 itens, 16 dependências, 20 históricos, 10 permissões.
- **Incompleto:** contratos, aditivos, ART, propostas, evidências, exigências e arquivos de versão estão **vazios**. O fluxo de contratação de projetista não foi exercitado.
- **Integrações:** `PrjContratoService` e `PrjService` usam `FluxoPonte`.
- **Problemas:** sem smoke. A pasta `resources/views/projetos1` parece cópia antiga e deve ser conferida.

### 4. Orçamento Executivo e Planejamento — ~60% / ~35%
- **Implementado:** orçamento versionado, EAP com modelos, quantitativos, composições, preço por fonte (SINAPI, própria, compra), BDI, encargos, cronogramas físico e financeiro, vínculos, validação, integridade, exportação, aprovações e bloqueios. 3.662 linhas de service, 41 rotas.
- **Com dados reais:** 1 orçamento (V1, **RASCUNHO**, SC, desonerado, BDI 21,5%), 143 linhas de EAP, 155 itens de modelo de EAP, 87 itens, 17 quantitativos, 1 cronograma físico, 65 históricos.
- **Incompleto, ponto crítico:** dos 87 itens, **todos** têm fonte `PROPRIA`, **nenhum** tem código SINAPI e o total é **R$ 0,00**. Composições, vínculos e `orc_compras` estão vazios. O orçamento ainda não foi precificado.
- **Inexistente:** cronograma financeiro sem dados; não vi curva ABC nem comparativo orçado × realizado.
- **Integrações:** SINAPI (`OrcSinapiService`), `FluxoPonte` (`OrcIntegridadeService`), Suprimentos via `orc_compras`.

### Automação SINAPI-SC — ~75% / ~60%
- **Implementado:** verificação diária, download do arquivo da Caixa, validação, preparação, importação, comparação com a competência anterior, aprovação, publicação e notificação. 2.318 linhas em `app/Services/Sinapi`, jobs em `app/Jobs/Sinapi`, fila própria `sinapi`.
- **Agendamento:** `Kernel.php` roda `SinapiAgendador::disparar()` às 06:20.
- **Com dados reais:** 1 publicação (competência **2026-10**, origem **MANUAL**, ZIP de 16 MB com hash), 6 arquivos (insumo, composição e coeficiente × desonerado e não desonerado), **29.904 preços SC** (14.952 por regime) e **114.184 coeficientes**. Também 5 execuções de job bem-sucedidas, 89 diferenças, 9 validações e 1 aprovação.
- **Incompleto:** a última execução registrada é de **17/11/2026** ("Nenhuma novidade"). Hoje é 19/12 e **não há competência 2026-11 importada**. O download automático da Caixa (`SinapiArquivoCaixaService`) não aparece como usado: a publicação existente foi manual.
- **Problema:** `QUEUE_CONNECTION=sync` no `.env`. O próprio `Kernel.php` avisa que o agendador exige `schedule:run` a cada minuto e, em produção, fila `database` com worker. Nada disso está comprovado aqui.
- **Duplicação:** existe a pasta `pacote_sinapi/` na raiz com `app/`, `database/` e `manifest.sha256`. Parece o pacote de origem. Conferir se já foi incorporado ao `app/` e removê-lo do deploy.

### 5. Comercial e Vendas — ~55% / ~10%
- **Implementado:** 21 services: CRM (leads, oportunidades), tabela de preços, proposta com parcelas e participantes, reserva com sinal e prorrogação, contrato com versões e assinaturas, comissão, alçada, reajuste por índice, renegociação, permuta, recebíveis, relatórios, auditoria e **carteira legada** (`ComLegadoService`). 4.383 linhas, 8 etapas de migration, 8 smokes com rollback.
- **Com dados reais:** 51 unidades, 35 permissões, 5 índices, 1 lead, 1 oportunidade, 6 históricos.
- **Vazio:** tabelas de preço, propostas, reservas, contratos, parcelas, comissões, reajustes e a carteira legada (`com_leg_*`).
- **Incompleto:** a interface do módulo é uma única view (`comercial/index.blade.php`, 137 linhas). Verificar se o front cobre as 21 services.
- **Reaproveitável do legado:** `reservas` (343), `reservas_comprador`, `reservas_registro`, `reservas_movimentacao` (1.300), `reservas_alteracao_*`, `cub`, `cli`.
- **Duplicação (risco alto):** o legado já vende por `reservas` e o werk já tem os recebíveis em `rec_*`. O módulo novo cria `com_reservas`, `com_contratos`, `com_recebiveis` e `com_leg_*`. Definir antes de seguir qual é a fonte da verdade da venda e da parcela.

### 6. Suprimentos e Contratos — ~55% / ~5%
- **Implementado:** 18 services: solicitação, plano de compras, cotação com adjudicação, pedido, contrato com itens, parcelas, aditivos e assinaturas, recebimento, notas e XML (`SupNfeXml`), fornecedores, alçada, financeiro e espelho do legado (`SupLegadoEspelho`). 3.362 linhas, 7 etapas de migration, 7 smokes.
- **Com dados reais:** só 5 permissões e 1 histórico em `sup_*`.
- **Dados reais do legado no banco `financeiro`:** 38 cotações, 527 itens e 1.978 preços de fornecedores; 301 requisições; 11.196 produtos; 1.420 notas na distribuição da SEFAZ. Pedidos e solicitações estão **vazios** nessa base.
- **Dados reais do legado no `werk_local`:** 20.349 notas, 38.592 itens de nota, 1.198 produtos por fornecedor, 2.262 clientes/fornecedores.
- **Incompleto:** uma única view (`suprimentos/index.blade.php`, 97 linhas).
- **Duplicação:** o legado já tem `solicitacao_compras`, `pedido`, `pedido_items`, `nfc`, `cotacao` e `requis`, com services próprios (`PedidoRecebimentoService`, `SolicitacaoCompraNumeracao`, `BotCompras`). O módulo novo tem `sup_solicitacoes`, `sup_pedidos`, `sup_cotacoes`. Decidir se o novo substitui ou espelha o legado.

### 7. Execução e Diário de Obra — ~50% / 0%
- **Implementado:** atividades, linha de base, avanço físico, diário com visitas e ocorrências, fotos, alocação de equipes e equipamentos, apontamentos, restrições, impedimentos, semanas (planejamento semanal), plano mensal, reprogramação e alterações. 2.223 linhas, 7 etapas, 7 smokes.
- **Com dados reais:** nenhum. As 25 tabelas `exe_*` estão vazias.
- **Legado:** `diarioobra` existe e está vazia.
- **Incompleto:** uma única view (`execucao/index.blade.php`, 101 linhas).
- **Problemas:** o módulo nunca foi usado com uma obra real. Não há ligação comprovada com o orçamento (atividade × item de EAP).

### 8. Medições — 0%
- Nenhuma tabela, rota, controller ou service.
- **Pré-requisitos já existentes:** `ExeAvancoService` (avanço físico), `sup_contrato_parcelas`, `prj_contrato_etapas` e `orc_cron_fisico`.
- **Reaproveitar:** a medição deve gerar a parcela do contrato de suprimentos e o título no `fluxo` via `FluxoPonte`. Não criar um segundo caminho financeiro.

### 9. Estoque e Apropriação — ~5% / 0%
- Não há tabelas de estoque, saldo, movimentação ou apropriação por obra.
- **Legado reaproveitável:** `requis` (301), `prod` (11.196 produtos), `prod_conversao`, `und_medida`, `nfc_itens` (entrada por nota), `ordem_producao`, `manutencao*`.
- **Integração prevista:** a entrada vem do recebimento de Suprimentos (`SupRecebimentoService`) e a saída é apropriada ao item de EAP do Orçamento.

### 10. Financeiro do Empreendimento — ~45% / ~20%
- **Implementado:**
  - `FluxoPonte` (ponte única, idempotente) e razão `int_fluxo_lancamentos`.
  - `FluxoCaixaPrevistoService`, `VisaoFinanceiraService`, `VinculoMoedaUnidade`.
  - Cobrança bancária Bradesco, Caixa, Inter e Itaú (3.230 linhas e testes PHPUnit).
  - NFS-e emitida e recebida, NF-e ABI e CBS.
- **Com dados reais:** `fluxo` com 4.310 títulos no `financeiro`; NFS-e recebidas (1.555); `nfeabi_notas` (6, uma **autorizada em homologação**, ambiente 2); `cbs_solicitacoes` (15 importadas) e `cbs_itens` (106).
- **Vazio:** `int_fluxo_lancamentos` (0). Nenhum módulo novo lançou título de verdade. As tabelas de cobrança estão sem dados nessa base.
- **Faltando:** os Recebíveis do werk (`rec_*`) **não existem** no siswerk. Veja a seção 1 deste arquivo.

### 11. Entrega, Assistência e Pós-venda — ~3% / 0%
- Nenhuma tabela ou rota de chamado, garantia, vistoria ou termo de entrega.
- **Existe no werk, ainda não no siswerk:** entrega de chaves com congelamento do saldo (`rec_entregas`, `RecEntregaService`).
- **Existe no siswerk:** `habite_se_data` no cadastro do empreendimento e a NF-e ABI.

## O que o sistema legado já oferece para reaproveitar

| Área | O que existe | Onde |
|---|---|---|
| Financeiro | `fluxo`, `conta`, `bancos`, `moedas`, `moeda_ptax`, `cub`, extrato bancário com regras (`extrato_regras`), `FluxoCaixaPrevistoService` | `financeiro`, `werk_local` |
| Cobrança | boleto e retorno bancário (4 bancos), configuração e painel | `app/Services/Cobranca` |
| Compras | `solicitacao_compras`, `pedido`, `pedido_items`, `cotacao*`, `requis`, `nfc`, `nfc_itens`, distribuição SEFAZ, bot de compras | legado + `app/Services/Pedido`, `BotCompras` |
| Estoque | `prod*`, `und_medida`, `requis`, `ordem_producao` | `werk_local` |
| Contratos | `contrato`, `contrato_reserva`, `reservas_contrato`, `documento_modelo` | legado (tabelas vazias) |
| Unidades e vendas | `reservas` (343), `reservas_comprador`, `reservas_registro`, `reservas_projetos` (226), `cli` (2.262) | `financeiro`, `werk_local` |
| Fiscal | NFS-e, NF-e ABI, CBS, certificado A1, SEFAZ | `Nfse`, `Nfeabi`, `Cbs` |
| Do werk, ainda por trazer | Recebíveis (`rec_*`, 625 parcelas e 11 contratos em `werk_local`), índices oficiais, renegociação, cheques | ver seções 1 a 5 |

## Resumo final

### 1. Percentual geral estimado do ERP
- **Código pronto: ~46%.** É a média simples dos 11 módulos da tabela acima.
- **Comprovado com dados reais: ~25%.**
- A diferença entre os dois é o que mais preocupa: vários módulos têm código volumoso e **nenhum uso**.

### 2. Módulos efetivamente operacionais (têm uso real)
- **1. Aquisição de Terreno**
- **2. Estruturação do Empreendimento**
- **3. Projetos e Licenças**, parcialmente (projetos e licenças sim; contratos não)
- **SINAPI-SC**, importação manual de 2026-10 (automação não comprovada)
- Fora da lista dos 11, mas operacionais: NF-e ABI em homologação, CBS (consulta e importação) e NFS-e.

### 3. Módulos que precisam apenas de ajustes
- **4. Orçamento:** vincular os 87 itens ao SINAPI, precificar, aprovar e liberar.
- **SINAPI:** importar 2026-11, ligar worker e agendador, tirar a duplicidade de `pacote_sinapi/`.
- **3. Projetos:** exercitar contratos de projetista, ART e evidências.

### 4. Módulos que ainda precisam ser desenvolvidos ou validados do zero
- **8. Medições** e **9. Estoque e Apropriação**: não existem.
- **11. Entrega e Pós-venda**: não existe (aproveitar a entrega de chaves do werk).
- **5. Comercial, 6. Suprimentos, 7. Execução:** o código existe, mas **nunca rodou com dados reais** e as telas são finas. Precisam de uso piloto, não de código novo.
- **10. Financeiro:** falta trazer os Recebíveis do werk e ligar tudo ao `FluxoPonte`.

### 5. Pendências críticas

**P0**
1. **Migrations fora do controle.** Cerca de 100 dos 106 arquivos de `database/migrations` não têm registro na tabela `migrations` do banco `financeiro` (76 registradas), embora as tabelas existam. Um `migrate` pode tentar recriar tudo. Registrar o estado atual como baseline. O doc `CONVERSA-COM-O-DESENVOLVEDOR.md` já avisa que as migrations rodam uma vez por empresa e que o padrão cai em `schmitt_acesso`.
2. **Fonte da verdade da venda e do recebível.** Comercial novo × `reservas` do legado × `rec_*` do werk. Decidir **antes** de trazer o werk, senão haverá três caminhos para a mesma parcela.
3. **Orçamento sem preço.** 87 itens, nenhum com SINAPI, total R$ 0,00. Sem isso, Suprimentos, Medição e Financeiro não têm base.
4. **SINAPI sem automação comprovada.** `QUEUE_CONNECTION=sync`, última verificação em 17/11, competência 2026-11 ausente.
5. **Smokes gravam no banco real.** `tests/Smoke/run.php` roda no banco `financeiro` com rollback. O comentário do `FluxoPonte` diz que o `fluxo` "pode ser MyISAM em produção", e MyISAM **não desfaz** transação. Conferir o engine de `fluxo` e de `int_fluxo_lancamentos` antes de rodar qualquer smoke que lance título.

**P1**
1. Pilotar Suprimentos, Execução e Comercial com uma obra real, para sair do zero registros.
2. Telas finas: Comercial, Suprimentos e Execução têm uma view cada (97 a 137 linhas). Confirmar se o front cobre o backend.
3. Sem testes automatizados para Terreno, Empreendimento, Projetos e Orçamento. PHPUnit só cobre Cbs, Cobrança e NFS-e.
4. Trazer do werk os Recebíveis, os índices oficiais e a data base de renegociação (seções 1 e 2 deste arquivo).
5. NF-e ABI só foi autorizada em homologação (ambiente 2). Falta a emissão em produção e a ligação com os recebimentos (evento 112310).
6. `int_fluxo_lancamentos` vazia: nenhum módulo novo lançou título de verdade. Testar o primeiro fluxo ponta a ponta.
7. Limpar a pasta `projetos1` e a `pacote_sinapi/`, se forem cópias.

### 6. Sequência recomendada, sem duplicar
1. **Congelar a base:** registrar as migrations existentes e conferir o engine das tabelas financeiras (P0.1 e P0.5).
2. **Decidir a fonte da verdade** de venda, parcela e contrato (P0.2). Sugestão: a venda fica em `reservas` e `rec_*`; o Comercial novo apenas lê e cuida de CRM, proposta e tabela de preço.
3. **Trazer os Recebíveis do werk** (seções 1 e 2 deste arquivo), já ligados ao `FluxoPonte`. Isso fecha o módulo 10 e o 5.
4. **Fechar SINAPI e Orçamento:** importar 2026-11, ligar worker e agenda, precificar os 87 itens, aprovar a V1.
5. **Piloto de Suprimentos** com o orçamento aprovado, reaproveitando cotação, pedido e nota do legado (decidir espelhar ou substituir).
6. **Piloto de Execução e Diário** ligado à EAP do orçamento.
7. **Criar Medições**, gerando parcela de contrato e título pelo `FluxoPonte`.
8. **Criar Estoque e Apropriação**, entrando pelo recebimento de Suprimentos e saindo para a EAP.
9. **Criar Entrega e Pós-venda**, aproveitando a entrega de chaves do werk e o Habite-se.
10. **CBS 2027:** ligar CBS e NF-e ABI aos recebimentos já unificados (passo 3), em vez de tratar cada nota isoladamente.

### Limites desta análise
- Não executei nenhum smoke nem teste. "Teste com rollback" significa que o script existe e foi escrito assim.
- "Comprovado" significa linhas gravadas por uso, não que o resultado esteja correto.
- Não abri as telas no navegador: a avaliação de interface vem do tamanho das views e do número de rotas.
- Os percentuais são julgamento meu a partir desses indícios.

---

# Comparativo Werk (01 a 15/12/2026) × SisWerk atual

Somente leitura. Base de comparação: classes, tabelas e rotas lidas nos dois projetos e contagens nos bancos locais `financeiro` (SisWerk) e `werk_local` (Werk). **Não executei nenhum cálculo**, então "equivalente" abaixo quer dizer "mesma finalidade pela leitura do código", não "mesmo resultado numérico".

## Premissas
- O **Comercial V2 é o projeto principal** (`app/Services/Comercial`, tabelas `com_*`, rotas `com.*`). Nada do Werk deve substituí-lo nem reescrever as regras de proposta, reserva, contrato, permuta, reajuste, renegociação e comissão.
- O Werk trabalha sobre o **cadastro antigo**: `reservas` (343 unidades) + `fluxo` (títulos) + `moedas`/`moeda_ptax`/`cub`. O Comercial V2 trabalha sobre **contratos novos** (`com_contratos` → `com_recebiveis`). Hoje `com_contratos` e `com_recebiveis` estão **vazias**, e as 343 unidades legadas **não têm contrato** no Comercial V2.
- Por isso o que o Werk entregou é, em grande parte, a **cobrança da carteira legada**, que o Comercial V2 ainda não cobre. A pergunta certa não é "copiar ou não", e sim "onde cada regra do Werk passa a morar".

## Matriz comparativa

Legenda: **EXISTE** = já existe no SisWerk · **PARCIAL** · **NÃO EXISTE** · **LEGADO** = existe no cadastro antigo do SisWerk (`financeiro`, `reservas`, `fluxo`).

| # | Funcionalidade | Werk (classes / tabelas / rotas) | SisWerk (classes / tabelas / rotas) | Situação no SisWerk | Incorporar? |
|---|---|---|---|---|---|
| 1 | Recebíveis e controle de parcelas | `RecCadastroService` (gerar contratos e parcelas, ligar títulos soltos), `RecControleService` (previsto × recebido do mês) · `rec_contratos` (11), `rec_parcelas` (625), `rec_ligacoes` (551), `rec_preferencias` · rotas `recebiveis.cadastro/gerar/soltas/ligar/controle/preferencia` | `ComRecebivelService`, `ComCarteiraService` (aging e sincronização da baixa), `ComLegadoService` + `ComLegadoFonte` (carteira do cadastro antigo, só leitura) · `com_recebiveis`, `com_leg_unidades`, `com_leg_titulos`, `com_leg_movimentos` · rotas `com.carteira.sincronizar`, `com.legado.*` | **PARCIAL** | **Sim, adaptado** |
| 2 | Reajuste antes e depois das chaves | `RecCobrancaService` (`calcular`, `evoluirPosEntrega`, `defasagem`), `RecReajusteService` (fechamento mensal e auditoria) · `rec_auditoria_reajuste` · rotas `recebiveis.cobranca`, `recebiveis.auditoria*` | `ComReajusteService` (duas fases, evento de transição, memória de cálculo idempotente, validação jurídica) · `com_reajuste_regras`, `com_reajuste_eventos`, `com_reajuste_calculos` · rotas `com.reajuste.*` | **EXISTE** para contrato novo; **LEGADO** para as 343 unidades | **Parcial**: só para a carteira legada |
| 3 | Entrega das chaves e congelamento do saldo | `RecEntregaService` (`registrar`, `cancelar`, `conferir`, `historico`) · `rec_entregas` (1), `rec_congelamentos` (4) · rotas `recebiveis.entrega*` | `ComReajusteService::registrarEvento` (evento de transição) · `com_reajuste_eventos` · rota `com.reajuste.evento` · colunas `reservas.entrega_data/entrega_moeda_id/entrega_acrescimo` | **PARCIAL** (evento sim; congelamento do saldo do mês, não encontrei) | **Sim, pequeno** |
| 4 | Renegociações e acordos | `RecRenegociacaoService` (`previa`, `gravar`, `desfazerRenegociacao`), acordo com correção fixa · `rec_renegociacoes`, `rec_acordos` · rotas `recebiveis.renegociar*` | `ComRenegociacaoService` (simulada → aprovação por alçada → aditivo versionado → aplicada; título legado neutralizado) · `com_renegociacoes`, `com_reneg_parcelas`, `com_reneg_documentos` · rotas `com.reneg.*` | **EXISTE** (mais robusto) para contrato ativo; **NÃO EXISTE** para a carteira legada | **Não copiar** a renegociação; ver decisão D2 |
| 4b | Acompanhamento de promessas de pagamento | `RecPromessaService` · `rec_acordos` (promessas), view `recebiveisAcompanhamento` · rotas `recebiveis.acompanhamento*` | Nada de cobrança. O CRM (`ComCrmService`, `com_leads`, `com_oportunidades`) é de venda, não de cobrança | **NÃO EXISTE** | **Sim** |
| 5 | Extrato e conta do cliente | `RecExtratoService`, `RecExtratoExport`, `recebiveisExtrato*`, `recebiveisConta` · rotas `recebiveis.extrato*` | `ComRelatorioService` (`gerar`, `csv`); no legado, `financeiroController::listaRecebimentoUnidadePdf/Excel` e `listaRecebimentoDados` · rotas `financeiro.listaRecebimento*` | **PARCIAL** (por unidade existe no legado; por cliente, com todas as unidades e reajuste, não) | **Sim, adaptado** |
| 6a | Recebimento e baixa (multa, juros, crédito, estorno) | `RecRecebimentoService` (`receber`, `estornar`, `emAberto`, `credito`, `corrigidos`) · `rec_recebimentos`, `rec_recebimento_itens`, `rec_creditos` · rotas `recebiveis.receber/estornar/titulo` | Baixa só no legado (`financeiroController`, `modalBaixaSelecionados`, `modalBaixaCheque`); `ComCarteiraService::sincronizar` apenas lê a baixa do `fluxo`. A regra tem `multa_pct` e mora, mas não há baixa que as aplique | **LEGADO / PARCIAL** | **Sim, é o item de maior valor** |
| 6b | Cheques: depósito, devolução, dívida | `RecChequeService`, `ChequeEnvio`, `ChequeFotos`, `cmc7.js` · `rec_cheques` · rotas `recebiveis.cheques*`, `cheques/envio/{token}` | Só o legado: `modalBaixaCheque`, `modalBaixaChequePagto`, `bancoController` | **LEGADO** (sem devolução nem dívida do cheque; sem envio por foto) | **Sim, depois do 6a** |
| 7a | Índices oficiais: busca automática | `IndicesOficiaisService` (IBGE SIDRA, Banco Central, CUB Sinduscon), `IndiceLog` · grava `moeda_ptax` · botão "atualizar todos" | `ComIndiceService` (cadastro, `lancar`, `importar` por arquivo, revisão imutável) · `com_indices` (5), `com_indice_valores` (0) · rotas `com.indice.*`. Nenhuma busca em fonte oficial | **NÃO EXISTE** a busca automática | **Sim** |
| 7b | Atualização e leitura por moeda (legado) | `moedaController` (lista com % mês/ano/12m, lançamento por %) · `moedas`, `moeda_ptax` (1.030), `cub` (182) | As tabelas existem, mas **vazias** no `financeiro` (`moeda_ptax` 0, `cub` 0). `ComIndiceService::valor` lê o CUB legado | **LEGADO sem dados** | **Sim**, junto com 7a |
| 7c | Defasagem | `add_defasagem_moedas`, `RecCobrancaService::defasagem` | `ComReajusteService` (regra `defasagem2_meses` e defasagem da fase 1), migration `comercial_etapa5` | **EXISTE** no Comercial V2; **NÃO EXISTE** na moeda legada | **Só se** a carteira legada for cobrada pelo cálculo do Werk |
| 8 | NF-e ABI e CBS | só os dados da nota (`DadosNotaController`, `add_dados_nota_imoveis`) | `NfeAbiService`, `NfeAbiWebService`, `NfeAbiAssinador`, `NfeAbiDanfe`, `CbsService`, `CbsDocumentoService` · `nfeabi_*`, `cbs_*` · rotas `nfeabi.*`, `cbs.*` | **EXISTE** (ver seção fiscal) | **Nada a copiar**; ver integração |

## Evidências que sustentam a matriz

- **Dados de recebíveis só existem no Werk.** `werk_local` tem `rec_contratos` 11, `rec_parcelas` 625, `rec_ligacoes` 551, `rec_congelamentos` 4, `rec_entregas` 1. O SisWerk não tem nenhuma tabela `rec_*`.
- **Comercial V2 sem uso.** No `financeiro`, `com_contratos`, `com_recebiveis`, `com_reajuste_*`, `com_renegociacoes`, `com_leg_*` e `com_comissoes` têm 0 linhas. A única tabela com carga é `com_unidades` (51), mais 5 índices cadastrados sem valores.
- **A carteira legada é onde está o dinheiro hoje.** `reservas` tem 343 linhas e `fluxo` tem 4.310 títulos no `financeiro` (92.027 no `werk_local`).
- **Snapshot do Werk defasado.** As tabelas das migrations de 15/12 (`rec_acordos`, `rec_auditoria_reajuste`, `rec_preferencias`, `rec_vencimentos`) e a coluna `moedas.defasagem` **não existem** no `werk_local`. Só li o código dessas partes, sem dados.
- **`fluxo` é MyISAM nos dois bancos.** Confirmado: não há rollback. Isso vale para o Werk (guarda o histórico antes de gravar) e para o Comercial V2 (compensação por `$desfazer`).
- **Estrutura de índices.** O `financeiro` tem `moeda_ptax` e `cub` vazias; o Comercial V2 depende de `com_indice_valores` (também vazia) ou do `cub` legado. **Hoje nenhum cálculo definitivo de reajuste pode rodar nesse banco.**
- **Coluna possivelmente ausente.** No `financeiro`, `fluxo` **não tem** `id_reserva` (no `werk_local` tem). `NfeAbiService` (linha 65) e `VinculoMoedaUnidade` consultam essa coluna. Confirmar em qual base isso roda de fato; pode ser a migration `2023_10_05_142314_add_reserva_id_fluxo`, que aparece sem registro.

## Duplicidades

| Duplicidade | Onde | Risco | Decisão sugerida |
|---|---|---|---|
| Três modelos de parcela | `rec_parcelas` (Werk) × `com_recebiveis` (Comercial V2) × `com_leg_titulos` (carteira do cadastro antigo) | A mesma parcela com três donos | Não criar `rec_*` no SisWerk. A carteira legada vive em `com_leg_*`; as regras do Werk viram serviços sobre ela |
| Dois motores de reajuste | `RecCobrancaService` × `ComReajusteService` | Dois valores diferentes para a mesma parcela | Um motor só. `ComReajusteService` para contratos novos; a fórmula do Werk fica restrita à carteira legada, atrás de uma interface única |
| Duas renegociações | `RecRenegociacaoService` × `ComRenegociacaoService` | O Werk permite desfazer; o Comercial V2 nunca apaga | Manter `ComRenegociacaoService`. Não portar `desfazerRenegociacao` |
| Duas políticas para índice ausente | Werk usa o último índice e avisa; Comercial V2 **bloqueia** o cálculo definitivo | Valores de cobrança divergentes | Decidir por escrito. Sugestão: cobrança do mês (só consulta) pode estimar; baixa e cálculo definitivo seguem o bloqueio |
| Dois cadastros de índice | `moeda_ptax` (Werk e legado) × `com_indice_valores` (Comercial V2) | Índice lançado em um lado e não no outro | Uma busca oficial gravando nos dois, via `ComIndiceService::lancar` |
| Dois locais para a entrega das chaves | `rec_entregas` (Werk) × `com_reajuste_eventos` (Comercial V2) × `reservas.entrega_*` (legado) | Data de entrega diferente | `reservas.entrega_*` fica como dado do legado; o evento do Comercial V2 é o do contrato novo |
| Dois fluxos de baixa | `RecRecebimentoService` × baixa do `financeiroController` | A baixa parcial do Werk **cria outro título proporcional**, e o `ComCarteiraService` espera 1 título por `com_recebiveis` (chave `C{contrato}-{ordem}`) | Antes de portar a baixa, definir como a divisão de título se reflete em `com_recebiveis` |

## Lacunas (o que o Werk tem e o SisWerk ainda não)

1. **Cobrança do mês da carteira legada** (reajuste, PDF e Excel) e o **controle mensal** previsto × recebido.
2. **Baixa com multa e juros**, crédito da unidade e estorno.
3. **Cheques**: depósito, devolução, dívida e envio por foto.
4. **Promessas de pagamento** e o acompanhamento da cobrança.
5. **Extrato por cliente**, com todas as unidades.
6. **Busca automática de índices oficiais** (IBGE, Banco Central, Sinduscon).
7. **Congelamento do saldo no mês da entrega** e a auditoria mensal do reajuste.
8. **Elo da carteira legada com o Comercial V2** (contrato de migração). Hoje o Comercial V2 não enxerga nenhuma das 343 unidades como contrato.

## O que o SisWerk já tem de melhor e deve ser preservado

- Contrato versionado com assinatura e hash (`ComContratoService`).
- Reajuste em duas fases com memória de cálculo imutável (`ComReajusteService`).
- Renegociação com alçada, segregação de funções e aditivo (`ComRenegociacaoService`).
- Comissão liberada pelo que foi recebido e estorno em vez de exclusão (`ComComissaoService`).
- Permuta com avaliação, documentos e transferência (`ComPermutaService`).
- Reserva com bloqueio único da unidade e liberação automática (`ComReservaService`).

## Decisões que precisam ser tomadas antes de codificar

- **D1.** A carteira legada (343 unidades) entra no Comercial V2 como contrato (migração) ou fica numa cobrança à parte? Isso define se o item 6a nasce dentro do `ComRecebivelService` ou como serviço novo sobre `com_leg_titulos`.
- **D2.** Renegociação da carteira legada: usar `ComRenegociacaoService` (exige contrato ativo) ou manter uma versão reduzida do Werk só para o legado?
- **D3.** Índice ausente: estimar (Werk) ou bloquear (Comercial V2), e em quais telas?
- **D4.** Baixa parcial: dividir o título (Werk) ou registrar parcial no mesmo título (Comercial V2)?

## Prioridades

| Prioridade | Item | Por quê | Adaptação mínima |
|---|---|---|---|
| **P0** | 7a/7b Busca de índices oficiais | Sem valores em `moeda_ptax` e `com_indice_valores`, nenhum reajuste definitivo roda. É também pré-requisito do item 2 | Portar `IndicesOficiaisService`, gravando via `ComIndiceService::lancar` e em `moeda_ptax` |
| **P0** | D1 a D4 | Evitam três modelos de parcela | Reunião de decisão e registro em documento |
| **P1** | 1 e 2 para a carteira legada | É a cobrança que acontece de fato hoje | Serviço de cobrança do mês sobre `com_leg_titulos` e `reservas`, só consulta |
| **P1** | 6a Baixa com multa e juros | Maior valor operacional, e alimenta a NF-e ABI (evento 112310) | Portar `RecRecebimentoService` respeitando D4 e o `FluxoPonte` |
| **P1** | 3 Entrega e congelamento | Pré-requisito do reajuste pós-chaves da carteira legada | `RecEntregaService` + 2 tabelas, gravando em `reservas.entrega_*` |
| **P2** | 5 Extrato por cliente | Leitura, sem risco | `RecExtratoService` como relatório do Comercial V2 |
| **P2** | 4b Promessas | Independente e pequeno | `RecPromessaService` + 1 tabela |
| **P2** | 6b Cheques | Depende do 6a | `RecChequeService`, depois o envio por foto |
| **P3** | Auditoria mensal do reajuste (`RecReajusteService`) | Útil depois de a cobrança estar em uso | Só se o motor de reajuste do legado for mantido |

**Não incorporar:** `RecCadastroService::gerar` (cria `rec_contratos` e `rec_parcelas`, que duplicariam `com_*`), `RecRenegociacaoService` e as tabelas `rec_*` como modelo próprio.

## NF-e ABI e CBS (integração fiscal, separada)

**O que existe no SisWerk**
- **NF-e ABI:** `NfeAbiService`, `NfeAbiWebService`, `NfeAbiAssinador`, `NfeAbiDanfe`, `fiscal/NfeAbiController`, tabelas `nfeabi_config`, `nfeabi_notas`, `nfeabi_eventos`, `nfeabi_regimes` e rotas `nfeabi.*` (emissão, envio, consulta, cancelamento, evento de pagamento 112310 por título, DANFE).
  - Dados reais: 6 notas, **1 autorizada em homologação** (ambiente 2).
  - O distrato e a produção ainda faltam, segundo o próprio `NFE-ABI.md`.
- **CBS:** `CbsService`, `CbsDocumentoService`, `CbsClient`, `CbsController`, tabelas `cbs_credenciais`, `cbs_solicitacoes` (15 importadas) e `cbs_itens` (106); rotas `cbs.*`. É a apuração de débito e crédito na Receita.

**O que o Werk tem de fiscal:** só os dados cadastrais da nota (`DadosNotaController`, `reservas_registro`, `reservas_comprador`, campos de matrícula/CIB/CNO em `ca`). O SisWerk já tem essa migration e o controller. **Não há nada de NF-e ABI nem CBS no Werk para trazer.**

**Pontos de integração a resolver**

| Ponto | Situação | Ação |
|---|---|---|
| A NF-e ABI nasce de `reservas.id_reserva` e dos títulos de `fluxo`, **não** do contrato do Comercial V2 | `NfeAbiService` lê `fluxo` por `id_reserva`; `com_contratos` não é usado | Quando D1 for decidida, ligar a nota ao contrato (ou manter pela reserva, com a ponte de migração) |
| O evento 112310 usa o valor principal e os acréscimos (correção, multa, juros) da baixa | Hoje a baixa do legado não calcula multa e juros; a do Werk calcula | O item 6a precisa gravar esses valores de forma legível pela NF-e ABI |
| Baixa parcial do Werk **cria outro título** | O evento 112310 é "um por título baixado" | Definir se cada título proporcional gera um evento, ou um único por recebimento |
| CBS (apuração) e NF-e ABI não se conversam | Nenhuma referência a `nfeabi` em `app/Services/Cbs` | Conciliar `cbs_itens` com `nfeabi_eventos` (débitos e créditos) |
| Redutor de ajuste e redutor social por contrato | Previstos no `NFE-ABI.md` como "rateado" e ainda por fazer | Fica no cadastro do contrato; depende de D1 |
| `fluxo.id_reserva` ausente no `financeiro` | A coluna não existe nessa base, mas dois serviços a usam | Confirmar a base real de execução antes de qualquer teste fiscal |
| Regime IBS/CBS por empreendimento | `ca.nfeabi_regime` e `nfeabi_regimes` já existem | Sem ação |

**Prioridade fiscal:** P1 para ligar baixa → evento 112310 (depende do 6a); P2 para conciliar CBS × NF-e ABI; P3 para distrato e produção. Nenhum desses itens exige código do Werk.

## Sequência recomendada (sem duplicar)

1. Decidir D1 a D4 e registrar.
2. Portar a busca de índices oficiais, gravando em `ComIndiceService` e em `moeda_ptax` (7a, 7b).
3. Construir a cobrança do mês da carteira legada, só consulta, sobre `com_leg_titulos` (itens 1 e 2).
4. Entrega das chaves e congelamento, gravando em `reservas.entrega_*` (item 3).
5. Baixa com multa, juros, crédito e estorno, respeitando D4 e o `FluxoPonte` (6a).
6. Evento 112310 da NF-e ABI a partir dessa baixa (fiscal).
7. Extrato por cliente, promessas e cheques (itens 5, 4b e 6b).
8. Só então avaliar auditoria mensal do reajuste e o elo da carteira legada com contratos do Comercial V2.

### Limites desta comparação
- Não rodei nenhum cálculo. A equivalência entre `RecCobrancaService` e `ComReajusteService` precisa de um teste lado a lado em uma unidade real antes de qualquer decisão.
- Não conferi todas as colunas de `com_reajuste_*` e `com_renegociacoes`; li os serviços e as rotas.
- O `werk_local` é um retrato antigo (não tem as migrations de 15/12). O código do Werk é mais novo que os dados.

---

# Diagnóstico técnico pré-implementação (19/12/2026)

Somente leitura. Nada foi alterado. Premissas fixas: o Comercial V2 é o motor principal e **não** entram `rec_*` nem os serviços de recebíveis do Werk. As quatro decisões a validar:

1. Carteira legada integrada **por vínculo**, sem converter automaticamente as 343 unidades.
2. Renegociação dos contratos legados pelo `ComRenegociacaoService`.
3. Índice ausente: **simulação estimada permitida; reajuste definitivo bloqueado**.
4. Baixa parcial: **título original mantido**, com pagamentos parciais registrados e vinculados.

## 1. Qual banco `NfeAbiService` e `VinculoMoedaUnidade` usam, e `fluxo.id_reserva`

**Como a conexão é escolhida**
- `NfeAbiService::db()` usa `DB::connection(BaseEmpresa::nome())`. `BaseEmpresa::nome()` devolve `session('base')` ou, sem sessão, `config('database.default')`.
- `VinculoMoedaUnidade` abre `DB::connection($conn)` e usa o model `fluxo` (`getConnectionName()`).
- A tabela central `werk_acesso.bases` tem **uma única linha**: "Werk" → base `financeiro`. Todos os usuários de `usuario_base` apontam para ela. **Logo, a base em uso neste ambiente é `financeiro`.**

**Fato sobre o `config/database.php`**
- No commit (HEAD) as conexões eram `schmitt`, `dma` e `dsz`.
- A cópia de trabalho **não commitada** apagou as três e deixou só `financeiro` (`git diff`: 2 linhas a mais, 40 a menos).
- `werk_local` e `werk_rec_teste` **não são conexões configuradas**. `BaseEmpresa::valida()` só aceita nomes presentes em `config('database.connections')`. O SisWerk **não consegue abrir o `werk_local`** como base.

**O que há em cada banco**

| | `financeiro` (usado pelo app) | `werk_local` (usado pelo projeto Werk) |
|---|---|---|
| `fluxo` | 4.310 títulos, 1.219 CRÉDITO, MyISAM | 92.027 títulos, MyISAM |
| `fluxo.id_reserva` | **não existe** | existe; 3.420 títulos CRÉDITO ligados a 70 unidades |
| Colunas de `fluxo` | trazem `os` e `placa` (estrutura de oficina) | estrutura imobiliária |
| `fluxo.valor_cotacao > 0` / CUB | 0 / 0 | 1.258 / 3.203 títulos |
| Migration `2023_10_05_142314_add_reserva_id_fluxo` | **sem registro** em `migrations` | registrada |
| `reservas` | 343 (279 Vendido, 63 Disponível, 1 Reservado) | 343 (mesma distribuição) |

**Consequência técnica**
- `NfeAbiService::parcelasSugeridas` (linha 65) faz `fluxo.where('id_reserva', …)` e `VinculoMoedaUnidade` filtra por `id_reserva` em pelo menos 6 pontos (linhas 37, 160, 248, 294, 375, e cria índice na 464). **No banco `financeiro` essas consultas dão "Unknown column 'id_reserva'".**
- `nfeabi_notas` (6) e `nfeabi_eventos` (10) existem em `financeiro`, com `id_fluxo` preenchido. **Não consegui provar por qual base ou caminho foram gravados.** Pode ter sido outra base já removida do config, ou carga manual.
- O `DEPLOY.md` (12/09) descreve o `financeiro` da Werk com 81.861 títulos e 1.968 clientes. O atual tem 4.310. **O `financeiro` local não é o mesmo banco descrito lá.**
- O `ComRecebivelService` e o `FluxoPonte` já evitam `id_reserva` de propósito ("o vínculo legado `fluxo.id_reserva` NÃO é gravado"). Só o legado e a NF-e ABI dependem dele.

**Decisão necessária:** definir qual é a base real da carteira legada (restaurar o histórico do Werk em `financeiro`, ou configurar `werk_local` como conexão) **antes** de qualquer trabalho de vínculo. Sem isso, a decisão 1 não é testável.

## 2. Origem dos índices CUB e PTAX e por que estão vazios

- **Tabelas legadas:** `moedas`, `moeda_ptax` (cotações) e `cub` (valor do CUB por ano/mês).
- **Origem dos dados:** lançamento **manual** pelas telas `CubController` e `moedaController` (`storePtax`, `buscaPtax`). No SisWerk não existe busca em fonte oficial (nenhuma referência a `IndicesOficiais`, IBGE ou Banco Central em `app/`). A busca automática só existe no Werk, na data de 07/12.
- **Contagens por banco:**

| Banco | `moedas` | `moeda_ptax` | `cub` |
|---|---|---|---|
| `financeiro` | 0 | 0 | 0 |
| `recuperauto` | 0 | 0 | 0 |
| `werk_local` | 4 (CUB, INCC, IGPM, IPCA) | 1.030 | 182 |
| `werk_rec_teste` | 3 | 251 | 181 |

- **Por que estão vazios no `financeiro`:**
  1. A estrutura veio por migrations (`create_moedas`, `create_moeda_ptax`, `cub`), mas **não houve carga**.
  2. `config/nova_base.php` só copia como dado-padrão a tabela `moedas` ("CUB e INCC"). **Nunca** copia `moeda_ptax` nem `cub`. Mesmo assim `moedas` está vazia, então `financeiro` **não foi criada por essa rotina**; foi restaurada ou recriada sem esses dados.
  3. Cotações são dado de referência, e não entram na lista de "cadastros básicos".
  - Não consigo provar qual dos caminhos ocorreu; só que o resultado é o descrito.
- **Efeitos medidos:**
  - `reservas.moeda_id` está preenchido em 15 unidades vendidas no `financeiro`, mas `moedas` tem 0 linhas: **referências órfãs**.
  - `ComIndiceService` lê `cub` legado como alternativa do `CUB-SC`, e `com_indice_valores` tem 0 linhas; `com_indices` tem 5 índices sem valor.
  - **Nenhum reajuste definitivo pode ser calculado hoje no `financeiro`.**
- **Mapeamento que falta:** o legado usa `moedas.id` (CUB, INCC, IGPM, IPCA) e o Comercial V2 usa códigos de `com_indices` (por exemplo `CUB-SC`). **Não achei tabela ou regra de correspondência.**

## 3. Diferenças entre os motores de reajuste

Comparação por leitura de `RecCobrancaService::calcular/evoluirPosEntrega` (Werk) e `ComReajusteService::calcularParcela` + `ComIndiceService::fator` (SisWerk). **Não executei os dois lado a lado.**

| Aspecto | Werk (`RecCobrancaService`) | SisWerk (`ComReajusteService`) | Efeito |
|---|---|---|---|
| Base de cálculo | **Por título**: `Valor ÷ valor_cotacao × índice do mês`, ou **quantidade de CUB** do título × CUB do mês | **Por contrato**: competência-base única da proposta, fator acumulado entre a base e a referência | O legado tem cotação e CUB por título (3.203 dos 3.420 com CUB); o V2 não guarda isso |
| Data de referência | Mês da cobrança, para todas as parcelas em aberto | Vencimento da parcela, ou a data de referência se estiver vencida | Valor "do mês" diferente do valor "no vencimento" |
| Quando vale a fase pós-chaves | Mês da cobrança **depois** do mês da entrega, vale para toda parcela em aberto | Por parcela: `vencimento >= data do evento` | Parcela vencida antes da entrega e ainda em aberto usa índice pós-entrega no Werk e o índice da fase 1 no V2 |
| Fase pós-chaves | **Mês a mês**: `valor = arredonda(valor × (1 + var% do mês + acréscimo%), 2)`; variação **negativa vale zero**; 2 casas | **Uma razão só**: índice da referência ÷ índice do mês do evento (para índices em valor) ou produto das variações; **sem piso em zero**; juros à parte (simples ou composto) | Resultados diferentes: o Werk soma `índice + acréscimo` em cada mês; o V2 multiplica o índice e aplica o juro depois |
| Deflação | Não deflaciona (regra da planilha) | Não vi piso em zero em `fator()` | Divergência em meses de índice negativo |
| Arredondamento | Centavos **a cada mês** | Uma vez, ao final (`arredondamento` da regra) | Diferença de centavos acumulada |
| Defasagem | Por **moeda** (`moedas.defasagem`), só no índice pós-entrega | Por **contrato**: `defasagem_meses` (fase 1) e `defasagem2_meses` (fase 2) | Cadastro em lugares diferentes |
| Índice ausente | Usa o último publicado e **avisa** | **Bloqueia** o definitivo; no modo estimado, `permiteUltimo` faz `fator = 1.0` (sem correção) | Ver a inconsistência abaixo |
| Mês de uso (INCC, CUB) | O índice entra no mês de uso, não na competência | Competência do índice | Pode deslocar um mês |
| Multa e juros de mora | Não entram na cobrança; ficam na baixa (compostos por dia) | Já entram no cálculo: `multa_pct` e `mora_pct_mes` (mora simples por dias/30) | Metodologias diferentes |
| Memória de cálculo | Texto livre por parcela; passos mensais | Estruturada e imutável (`com_reajuste_calculos`) | O V2 é mais auditável |
| Renegociada | Muda moeda, cotação-base e `base_mes`; "correção fixa" com moeda 0 | Renegociação cria novos recebíveis com chave `R{n}`; regra do contrato não muda | Mapeamento a definir |

**Inconsistência no próprio SisWerk (decisão 3):** o parâmetro se chama `permiteUltimo`, sugerindo "usar o último índice", mas o código faz `fator = 1.0` e marca `estimado`. Ou seja, a **simulação estimada hoje não projeta nada**: simplesmente não corrige. Se a decisão 3 pretende "simular com o último índice publicado", é preciso mudar o comportamento. Se pretende "simular sem correção", o nome induz a erro.

**Conclusão:** os dois motores **não são equivalentes**. Substituir um pelo outro muda valores cobrados. Antes de qualquer unificação é preciso um teste lado a lado em unidades reais (idealmente as 21 vendidas com data de entrega no `werk_local`).

## 4. Compatibilidade da carteira legada com o Comercial V2

**Dimensão real da carteira (no `werk_local`)**
- 343 unidades: 279 vendidas, 63 disponíveis, 1 reservada.
- Só **70 unidades** têm títulos CRÉDITO ligados por `id_reserva` (3.420 títulos).
- 34 vendidas têm `moeda_id`, 21 têm data de entrega e 33 têm índice pós-entrega.
- No `financeiro` (em uso): 15 vendidas com `moeda_id` (órfão), 3 com entrega e **nenhum título ligado**.
- `com_leg_*` está com **0 linhas** (a importação do legado nunca rodou).

**Restrições do Comercial V2 que a carteira legada não atende**
- `com_contratos` exige (NOT NULL): `unidade_id`, `reserva_id`, `proposta_id`, `numero`, `preco`, `permuta_valor`, `saldo_financeiro`, `evento_transicao`. `ComContratoService::criar` ainda exige reserva com análise cadastral aprovada e proposta aprovada. **O legado não tem proposta, análise nem assinatura.**
- `com_recebiveis` exige `contrato_id`, `unidade_id`, `chave` (formato `C{contrato}-{ordem}`) e `ordem`.
- `ComRenegociacaoService::criar` chama `contratoAtivo(...)`. `com_renegociacoes.contrato_id` e `com_reneg_parcelas.recebivel_id` apontam para `com_*`, não para `com_leg_*`.
- `com_leg_titulos` guarda só `fluxo_n`, `doc`, `tipo`, `vencimento`, `valor`, `data_pagto`, `valor_pago`, `situacao`. **Faltam** `valor_cotacao`, `valor_em_cub` e `moeda_id` do título, que o cálculo legado exige.
- `com_leg_unidades` guarda `moeda_id`, `valor_cotacao`, `entrega_moeda_id` e `entrega_acrescimo` apenas no campo `extras` (constante `EXTRAS` de `ComLegadoFonte`), sem colunas próprias.
- `com_leg_unidades.emp_unidade_id` liga ao novo cadastro de unidades, que tem **51** linhas (outro empreendimento). As 343 unidades legadas não têm unidade correspondente em `emp_unidades`/`com_unidades`. Não conferi se há chave estrangeira (migration `2026_12_13_100000_add_integridade_referencial_modulos`).

**Conflito entre as decisões 1 e 2.** A renegociação do V2 só opera sobre contrato ativo e recebíveis `com_recebiveis`. Sem converter, não há contrato para renegociar. Há três caminhos, cada um com custo:

| Caminho | Como | Risco |
|---|---|---|
| **A. Vínculo preguiçoso** | Ao pedir a renegociação de uma unidade legada, criar nesse momento um contrato "LEGADO" mínimo e os `com_recebiveis` espelhando os títulos abertos | É conversão, só que sob demanda; precisa de campos fictícios (proposta, reserva) ou de colunas anuláveis nas tabelas atuais |
| **B. Generalizar o serviço** | `elegiveis` e `criar` passam a aceitar `com_leg_titulos` como origem; `com_reneg_parcelas` ganha `leg_titulo_id` | Muda o coração da renegociação e as regras de aplicação (que hoje trocam recebíveis e neutralizam o título) |
| **C. Tabela de vínculo** | `com_leg_vinculos` liga unidade legada ↔ contrato ↔ recebíveis, sem tocar nos contratos; só unidades que renegociam entram | É o menor impacto, mas exige o mesmo contrato mínimo do caminho A para a renegociação funcionar |

Em qualquer caso, a "mesma renegociação" continua precisando de um `contrato_id`. A decisão 1 (sem conversão automática) e a 2 só são compatíveis se **"vínculo" for definido como criação sob demanda e limitada**, não como cadastro em massa.

## 5. Impacto de cada decisão (riscos)

### Decisão 1: carteira por vínculo
- **Base inexistente para testar:** sem `fluxo.id_reserva`, `ComLegadoFonte::titulos` não funciona em `financeiro`.
- **Pouco volume real:** a carteira em andamento são cerca de 70 unidades, não 343. O vínculo em massa seria desproporcional.
- **Dados de índice por título** (cotação, CUB) não estão no snapshot `com_leg_titulos`. Ler direto do `fluxo` por `FluxoPonte` ou acrescentar colunas.
- **Mapeamento `moedas` → `com_indices`** inexistente.

### Decisão 2: renegociação legada pelo `ComRenegociacaoService`
- **Parcela com recebimento parcial é recusada** (`elegiveis`: "Já tem recebimento parcial"). Isso colide com a decisão 4.
- A aplicação **neutraliza o título legado** (`Valor 0`, `Doc "Renegociado"`) e cria novos títulos no `fluxo`. O `fluxo` é MyISAM: **sem rollback**. A compensação depende do `$desfazer`.
- Exige `Valor` do título igual a `valor_original`; no legado o valor muda (reajuste) e pode divergir.
- Deve respeitar o que o Werk fazia com `base_mes` e `moeda_id` na renegociação, ou a cobrança do mês pós-renegociação ficará incorreta.

### Decisão 3: índice ausente
- Já existe o bloqueio do definitivo (`indice_pendente = BLOQUEAR`). Falta a **simulação**: hoje `fator = 1.0` (não corrige).
- Precisa definir qual estimativa (último índice, média, zero) e **onde aparece** (tela de simulação, cobrança do mês).
- Os índices estão **vazios** no banco em uso, então tudo seria estimativa até a carga de `cub` e `moeda_ptax`.

### Decisão 4: baixa parcial
- `ComCarteiraService::sincronizar` trata **qualquer** baixa no `fluxo` (`DataPagto` ou `ValorPagto ≠ 0`, ver `FluxoPonte` linha 164) como **RECEBIDA integral**, gravando `valor_recebido = ValorPagto`. **Não existe situação PARCIAL.** Uma baixa parcial viraria "RECEBIDA" com valor menor.
- **Falta tabela** de pagamentos vinculados (por exemplo `com_recebimentos`) e uma situação PARCIAL em `config/comercial.php` (`situacoes_recebivel`).
- O `fluxo` legado marca baixa **no próprio título** (`ValorPagto`, `DataPagto`, `DataConc`, `CodBancoMov`). Manter o título original aberto significa que o **caixa realizado, a conciliação e o extrato bancário não enxergam o pagamento parcial**, a menos que também sejam alterados.
- `FluxoPonte::ALTERAVEIS` só permite `Valor`, `ValorVenc`, `Doc`, `Obs`, `CodCa`; a baixa é feita pelo `financeiroController`, fora da ponte.
- **Comissão** (`ComComissaoService`) libera em proporção ao recebido: precisa ler os pagamentos parciais.
- **NF-e ABI:** o evento 112310 hoje é "um por título" (`nfeabi_eventos.id_fluxo`). Com pagamentos parciais vinculados, o evento deve ser **por pagamento**; `nfeabi_eventos.sequencia` (smallint) existe e pode servir.
- Há 12 títulos com pagamento parcial no `werk_local`; o legado já convive com isso por outro meio.

## 6. Arquivos e tabelas afetados (previsão, sem alterar nada agora)

**Banco e configuração**
- `config/database.php` (conexões; o que foi removido do HEAD), `config/comercial.php` (`situacoes_recebivel`), `config/nova_base.php` (dados-padrão de índices).
- `financeiro.fluxo` (coluna `id_reserva`), migration `2023_10_05_142314_add_reserva_id_fluxo` (sem registro).
- `moedas`, `moeda_ptax`, `cub` (carga), `reservas.moeda_id` (órfão).

**Comercial V2 (existentes)**
- `ComReajusteService` (modo estimado; piso em zero, se adotado), `ComIndiceService` (mapeamento e carga), `ComRecebivelService`, `ComCarteiraService` (baixa parcial), `ComRenegociacaoService` (`elegiveis`, `criar`, aplicação), `ComLegadoService`, `ComLegadoFonte`, `ComComissaoService`.
- Tabelas `com_recebiveis`, `com_contratos`, `com_renegociacoes`, `com_reneg_parcelas`, `com_leg_unidades`, `com_leg_titulos`, `com_reajuste_regras`, `com_reajuste_eventos`, `com_reajuste_calculos`, `com_indices`, `com_indice_valores`.
- Rotas `com.carteira.sincronizar`, `com.legado.*`, `com.reneg.*`, `com.reajuste.*`, `com.indice.*`.

**Novos, se as decisões forem mantidas**
- Vínculo da carteira (por exemplo `com_leg_vinculos`) e pagamentos parciais (por exemplo `com_recebimentos`).
- Mapeamento de índices (`moedas.id` ↔ `com_indices.codigo`).
- Colunas de cotação e CUB em `com_leg_titulos`, ou leitura direta do `fluxo`.

**Fiscal e financeiro legado**
- `NfeAbiService` (linha 65), `VinculoMoedaUnidade`, `nfeabi_eventos`.
- `financeiroController` (baixa), `FluxoPonte`, conciliação e extrato bancário (leitura de `ValorPagto`/`DataPagto`).

## 7. Perguntas a responder antes de implementar

1. **Qual é a base real da carteira legada?** Restaurar o histórico do Werk em `financeiro` (que hoje tem a estrutura de oficina) ou configurar `werk_local` como conexão? A mudança não commitada de `config/database.php` é intencional?
2. **Quem alimenta `moedas`, `moeda_ptax` e `cub`?** Carga única a partir do `werk_local`, ou a busca automática do Werk?
3. **"Vínculo" significa criar contrato mínimo sob demanda?** Se sim, em quais campos obrigatórios (`proposta_id`, `reserva_id`) o contrato legado pode usar valores nulos ou marcadores?
4. **Estimativa:** último índice publicado, ou sem correção?
5. **Baixa parcial:** o pagamento parcial deve **aparecer no caixa e na conciliação**? Se sim, o título original não pode ficar sem registro de baixa no `fluxo`.
6. **Valor de referência:** a cobrança legada é o valor "do mês" (Werk) ou o valor "no vencimento" (V2)? A regra de atrasadas depende disso.

## 8. Limites deste diagnóstico
- Não executei cálculos nem testes. As diferenças entre motores vêm da leitura do código.
- Não confirmei por qual base foram gravadas as 6 notas e os 10 eventos da NF-e ABI.
- Não conferi chaves estrangeiras de `com_*` com as unidades legadas.
- Não li `RecRecebimentoService` linha a linha; as regras de baixa do Werk estão resumidas pelo docblock.

---

# Arquitetura dos bancos: Werk × SisWerk (19/12/2026)

Somente leitura. Não alterei arquivos, conexões, migrations nem bancos. **Não conectei ao servidor 192.168.2.254** (produção do Werk): ele está fora desta máquina e não foi autorizado. Usei as credenciais do `.env` do SisWerk, só com SELECT e `information_schema`, nas duas instâncias MySQL desta máquina (portas 3306 e 3308). Na 3306 listei os nomes dos bancos (há dezenas de outros clientes) e li apenas o `financeiro` e o `werk_acesso`.

## 1. Resumo

- **O nome `financeiro` designa quatro bancos diferentes.** Isso é a origem da confusão.
- O Werk usa, por `.env`, o `financeiro` do servidor **192.168.2.254** (produção). Em desenvolvimento alterna para o `financeiro` da instância local 3306.
- O SisWerk usa o `financeiro` da instância local 3308. **Esse banco não é a operação do Werk**: é um clone da estrutura do `recuperauto` (oficina) com as `reservas` do Werk coladas e as tabelas dos módulos novos.
- A carteira verdadeira e mais atual está na **produção (192.168.2.254)**, que não pude consultar. As cópias locais param em **07 a 10/12**; há evidência de ajustes de dados em **15 e 16/12**.
- A alteração do `config/database.php` foi **intencional na direção** (trocar as três bases da D. Schmitt por uma base Werk), mas **nunca foi commitada**.

## 2. Mapa dos bancos

| # | Instância | Banco | O que contém | Pertence à operação Werk? |
|---|---|---|---|---|
| A | **192.168.2.254:3306** (servidor da rede; esta máquina é `GP-112`, IPs 192.168.0.11 e 100.86.141.123) | `financeiro` | Produção do Werk. **Não consultado** | **Sim** (é o que o `.env` do Werk usa, com `APP_ENV=production`) |
| B | 127.0.0.1:**3306** (MySQL **5.1.50**, `D:\MySql\Data`) | `financeiro` | `empresa` = WERK EMPREENDIMENTOS IMOBILIARIOS LTDA; `fluxo` 92.028; `reservas` 343 (279 Vendido); `cli` 2.262; `moeda_ptax` 1.030; `cub` 182; `rec_*` 12 tabelas (`rec_parcelas` 3.391, `rec_contratos` 71); 121 migrations (a última é de 07/12); mais 140 tabelas dos módulos novos, quase todas vazias (`com_contratos` 0, `orc_orcamentos` 0) | **Sim** (cópia de desenvolvimento) |
| B2 | 127.0.0.1:3306 | `werk_acesso` | `bases` = 1 linha (Werk → `financeiro`), `users` 6, `menu` 54 | acesso |
| C | 127.0.0.1:**3308** (MySQL **8.4.13**, `D:\MySql\Data84`) | `werk_local` | Retrato do Werk restaurado em **07/12 20:31**: `fluxo` 92.027, `reservas` 343, `cli` 2.262, `rec_parcelas` 625, `rec_contratos` 11; 120 migrations (última de 14/12) | **Sim** (cópia mais antiga) |
| D | 3308 | `werk_rec_teste` | Cópia em InnoDB de 07/12 21:32 (`fluxo` 91.472; `rec_parcelas` 2.868) para testar recebíveis | **Sim** (teste) |
| E | 3308 | **`financeiro`** (o do SisWerk) | `fluxo` 4.310 e `os`/`placa` nas colunas; **sem `empresa`**; `cli` 190; `reservas` 343 (soma de `vl_negociado` idêntica à do Werk); módulos novos | **Não** (híbrido) |
| E2 | 3308 | `werk_acesso` | `bases` = 1 linha (Werk → `financeiro`); é o `DB_DATABASE` do `.env` do SisWerk | acesso do SisWerk |

**Prova de que o banco E não é a operação Werk:** o `fluxo` do `financeiro` (3308) é **idêntico** ao do `recuperauto` (3308): 4.310 linhas, mesmo intervalo de datas (2025-11-27 a 2027-02-08) e 1.219 créditos. Já o `fluxo` do Werk tem 92 mil linhas e histórico antigo. No banco E a tabela `empresa` está **vazia**.

## 3. Respostas

### 1. Qual banco o Werk usa hoje?
- O Werk tem **uma única conexão** (`mysql`, lida do `.env`). Não há `BaseEmpresa`, `bases` nem `werk_acesso` no código dele.
- O `.env` do último commit (15/12) aponta para `DB_HOST=192.168.2.254`, `DB_PORT=3306`, `DB_DATABASE=financeiro` e `APP_ENV=production`.
- Desde 10/2025, o `.env` alterou o host entre `127.0.0.1` e `192.168.2.254` ao menos 7 vezes (commits de 22/10/2025, 18/08, 20/10, 26/10, 01/12, 08/12 e 15/12/2026). As duas linhas ficam no arquivo, uma comentada.
- Em `127.0.0.1` sem porta, vale a 3306, ou seja, o banco B (MySQL 5.1).

### 2. Qual banco o SisWerk deveria usar?
- **A operação real do Werk**, ou seja, o mesmo dado de A (produção) ou, em desenvolvimento, uma restauração recente dele. O banco E não serve, porque não tem a carteira.
- O desenho do SisWerk é "um banco de acesso + bases por empresa" (`werk_acesso.bases` → `BaseEmpresa::nome()`). A base operacional Werk deve ser a de A/B, não a de E.

### 3. Por que `config/database.php` foi alterado para `financeiro`?
- No commit (HEAD), o arquivo tinha as conexões `schmitt`, `dma` e `dsz` (o SisWerk nasceu do sistema da D. Schmitt; ver `DEPLOY.md`).
- A cópia de trabalho foi editada em **03/11 às 15:48**, 44 minutos depois do último commit (15:04). Nessa mesma janela mudaram, de forma coordenada:
  - `database/seeders/bases.php`: três empresas viraram uma só (`Werk` → `financeiro`);
  - `config/nova_base.php`: `'modelos' => ['financeiro']`;
  - `app/Support/BasesSincronizadas.php`: `BASES = ['financeiro']`;
  - `database/seeders/UserSeeder.php`: usuários da D. Schmitt removidos.
- O `DEPLOY.md` (12/09) já descrevia que `financeiro` é a base da Werk e "não está no `config/database.php`". Ou seja, a troca teve o motivo de **dar nome Werk à base** e usar o mesmo nome do banco existente.

### 4. Foi intencional ou provisória?
- **Intencional**: seis arquivos alterados juntos, com a mesma intenção.
- **Provisória, não há registro**: nada afirma que seria temporária. Mas o resultado ficou **não commitado** (há 239 arquivos modificados), então o HEAD ainda é o das três bases da Schmitt.
- A escolha do nome `financeiro` foi correta como nome, mas **o banco local com esse nome não é o da carteira** (ver o mapa).

### 5. `financeiro` e `werk_local` pertencem à mesma operação?
- **O `financeiro` da 3306 (B) e o `werk_local` (C): sim.** Mesma `empresa`, 343 reservas com a mesma soma (R$ 244.582.850,35), 2.262 clientes, 182 CUB e 1.030 cotações.
- **O `financeiro` da 3308 (E) e o `werk_local`: não.** E é um híbrido; só as `reservas` coincidem.

### 6. Qual banco tem a carteira verdadeira e atualizada?
- **A produção (A)**, mas **não verifiquei**. Evidências de que ela tem dados mais novos que qualquer cópia local:
  - Os commits de **15/12** do Werk trouxeram arquivos `storage/backup_*.json` de ajustes de unidades, com horários de **15/12 21:44 a 16/12 02:51**. Nesse dia o `.env` apontava para a produção.
  - Todas as cópias locais têm `fluxo` até **07/12** e pagamentos até **10/12**.
- **Entre as cópias locais**, nenhuma está completa:

| Critério | B (`financeiro` 3306) | C (`werk_local` 3308) |
|---|---|---|
| Títulos de CRÉDITO ligados a unidades (`id_reserva`) | 3.484 | 3.420 |
| `rec_parcelas` / `rec_contratos` | **3.391 / 71** | 625 / 11 |
| Migrations | até 07/12 (121) | até 14/12 (120) |
| Última atualização de `fluxo` | 07/12 21:58 | 07/12 20:32 |

  B é a mais completa em dados de recebíveis; C tem as migrations de 14/12 (dados da nota). **Nenhuma contém os ajustes de 15 e 16/12.**

### 7. Como o SisWerk pode usar a carteira sem copiar, duplicar ou alterar dados?
Ver a arquitetura recomendada a seguir.

## 4. Arquitetura atual

```
SisWerk (app, .env: 127.0.0.1:3308, DB_DATABASE=werk_acesso)
  ├─ conexão central  mysql      → werk_acesso (3308): users, menu, bases(Werk→financeiro), usuario_base
  └─ conexão base     financeiro → financeiro (3308)  ← híbrido (recuperauto + reservas Werk + módulos novos)
                                     fluxo sem id_reserva, sem índices, sem empresa

Werk (app, .env: 192.168.2.254:3306, DB=financeiro, APP_ENV=production)
  └─ conexão única    mysql      → financeiro de PRODUÇÃO (não consultado)
       alternando com → 127.0.0.1:3306 financeiro (MySQL 5.1, cópia de 07/12)

Cópias soltas: werk_local (3308, 07/12 20:31) e werk_rec_teste (3308, 07/12 21:32)
```

Consequências já observadas: `fluxo.id_reserva` ausente, `moeda_ptax`/`cub` vazias, `com_*` vazias, e o SisWerk **não consegue abrir** `werk_local` (não é conexão configurada).

## 5. Arquitetura recomendada

**Princípio:** o código do SisWerk assume **um só banco** para os módulos novos e para o `fluxo` legado. O `FluxoPonte::de($db)` grava `int_fluxo_lancamentos` e lê/escreve `fluxo` **na mesma conexão e na mesma transação**; a NF-e ABI e o `VinculoMoedaUnidade` fazem `fluxo.where('id_reserva')`. Dividir "carteira" e "módulos" em bancos separados quebra essas junções e as transações. Por isso a recomendação é **um banco Werk operacional**, não uma cópia ao lado.

```
SisWerk
  ├─ conexão central  mysql      → werk_acesso (users, menu, bases, usuario_base)
  └─ conexão base     werk       → banco OPERACIONAL do Werk (o mesmo da operação)
                                   legado (fluxo, reservas, cli, ca, moedas, moeda_ptax, cub, nfc, ...)
                                   + tabelas novas SOMENTE ADITIVAS (com_*, emp_*, orc_*, sup_*, exe_*, nfeabi_*, cbs_*, int_*)
```

**Produção:** o SisWerk aponta para o mesmo banco do Werk (A), com migrations só aditivas (nunca `ALTER`/`DROP` em tabela legada). O vínculo da carteira é lógico: `com_leg_*` guarda referências, não dados duplicados.

**Desenvolvimento e testes:** uma restauração datada da produção em um banco com **nome próprio e único** (por exemplo `werk_dev_AAAAMMDD`), em **uma só instância** (preferencialmente a mesma versão da produção). O nome `financeiro` deve ficar reservado a um único banco.

**Acesso:** um usuário MySQL próprio do SisWerk, com permissão apenas no banco Werk, e não o `root` usado hoje.

**Etapas**

| Fase | O que fazer | Altera o legado? |
|---|---|---|
| 0 | Decidir qual banco é a base real; congelar o `config/database.php` (commit) e documentar | Não |
| 1 | Restaurar um dump recente da produção em banco de dev com nome único; apontar a conexão `werk` para ele | Não (é cópia de dev) |
| 2 | Só leitura: `ComLegadoFonte`, `ComLegadoService::importar` (aditivo), cobrança do mês, extrato | Não |
| 3 | Escritas controladas pela `FluxoPonte` (auditadas e idempotentes): baixa parcial, renegociação | Sim, no `fluxo` (MyISAM, sem rollback) |
| 4 | Produção: migrations aditivas e usuário restrito | Só cria tabelas novas |

Se for preciso **não instalar nada** no banco do Werk, a alternativa é uma segunda conexão **somente leitura** (`werk_carteira`) para o legado, e o resto continuar no banco do SisWerk. Perde-se a transação conjunta e as junções, e **só serve para as fases 1 e 2**. Qualquer escrita no `fluxo` (decisões 2 e 4) exigiria escrita nessa conexão.

## 6. Riscos

| # | Risco | Evidência | Gravidade |
|---|---|---|---|
| 1 | **Quatro bancos com o nome `financeiro`**; o SisWerk usa o híbrido | Mapa acima | Alta |
| 2 | **Mudança de `config/database.php` não commitada** (239 arquivos modificados); o HEAD ainda é o das três bases da Schmitt | `git status`, `git diff` | Alta |
| 3 | **Dados defasados**: as cópias param em 07 a 10/12; ajustes de 15 e 16/12 só existem na produção | Datas de `fluxo` e `backup_*.json` | Alta |
| 4 | **Duas versões de MySQL**: 5.1.50 (3306) e 8.4.13 (3308) | `select version()` | Alta |
| 5 | **Datas `0000-00-00`** no legado: no MySQL 8.4, comparar essas colunas deu erro 1525 ("Incorrect DATE value") nas minhas consultas. O mesmo código pode quebrar no 8.4 | Consultas em `werk_local` e `financeiro` (3308) | Alta |
| 6 | **`fluxo` MyISAM** nas duas instâncias: sem rollback; a compensação é do código | `information_schema.tables` | Alta |
| 7 | **`.env` do Werk está versionado no git** (`git ls-files .env`), com host e credenciais de produção no histórico | `git ls-files` | Alta |
| 8 | **`root` com a mesma senha** acessa as duas instâncias, incluindo dezenas de bancos de outros clientes na 3306 | Listagem de bancos | Média |
| 9 | **Migrations não registradas** no banco do SisWerk e tabelas dos módulos novas já presentes em B (140): risco de reexecução ou divergência de estrutura entre B, E e produção | `migrations` | Média |
| 10 | **`rec_*` do Werk existe no banco B** e na produção. Ao unificar, o SisWerk deve **ignorá-las**, não migrá-las nem duplicá-las | Contagens de B | Média |
| 11 | **`nova_base` clona a estrutura de `financeiro`**: se `financeiro` for o híbrido, novas bases nascem com a estrutura errada | `config/nova_base.php` | Média |
| 12 | **Produção não verificada**: tudo sobre A vem do `.env` e do histórico do git | — | Alta (lacuna de prova) |

## 7. O que preciso que você decida ou autorize

1. **O banco de produção em 192.168.2.254 é, de fato, a carteira real?** Posso fazer uma consulta somente de leitura lá (contagens e datas) se você autorizar, ou você me entrega um dump recente.
2. **O banco E (`financeiro` da 3308) pode ser descartado/recriado**, ou há dados do SisWerk nele que precisam ser preservados (usuários, `terreno_*` com 13 análises, `emp_*`, `orc_*`, `nfeabi_*`)? **Esses dados são os únicos que provam o uso dos módulos novos.** Qualquer troca de banco deve preservá-los.
3. **Produção do SisWerk:** o mesmo banco do Werk, ou um banco próprio com leitura da carteira?
4. **Versão do MySQL alvo:** 5.1 (como hoje) ou 8.4? Depende do risco 5.
5. **Commitar** a configuração atual do SisWerk (Werk em vez de Schmitt) antes de qualquer mudança de banco.

## 8. Limites
- Não acessei a produção (A). O que digo sobre ela vem de `.env`, do histórico git e dos arquivos de backup.
- Não comparei linha a linha as cópias B e C; usei contagens e datas.
- Não verifiquei por qual caminho o banco E recebeu a estrutura do `recuperauto`. Está claro **o que** ele é, não **quando e por quem** foi montado.
- O horário da edição do `config/database.php` (03/11 15:48) é do sistema de arquivos; pode refletir um salvamento, e não a primeira edição.

---

# Viabilidade de reorganizar o Financeiro do SisWerk (19/12/2026)

Somente leitura. Nada foi alterado. Os números do `fluxo` vêm da cópia de desenvolvimento do Werk (`financeiro` da instância 3306, 92.028 linhas, dados de até 07 a 10/12). A produção não foi consultada. Premissas das seções anteriores continuam valendo: Comercial V2 é o motor de recebíveis e não entram `rec_*`.

## 1. Veredito

**Viável, com uma condição de desenho:** separar obrigação de movimentação como **camada lógica e aditiva sobre o `fluxo`**, e não como migração física do que está no `fluxo`.

- A proposta é correta no conceito: hoje o `fluxo` mistura obrigação (título a pagar/receber) e movimentação bancária (baixa) **na mesma linha**.
- Mas o `fluxo` é lido e escrito por cerca de 11 classes e cerca de 40 pontos de gravação, e alimenta caixa previsto, visão financeira, saldos, conciliação, cobrança e NF-e ABI. **Mudar a semântica das 92 mil linhas existentes é o risco principal**, não a criação de tabelas.
- Portanto: tabelas novas para a obrigação **de tudo que nasce a partir de agora**, o `fluxo` continua dono do movimento e do saldo, e a carteira legada **não é migrada**: é lida por uma visão unificada.
- **Receber já existe**: `com_contratos`, `com_recebiveis`, `com_reajuste_*` e `com_renegociacoes` fazem o que a proposta pede. **Pagar é o que realmente falta** como camada própria.

## 2. Estado atual (evidências)

**O `fluxo` hoje**
- Uma linha reúne o título (`Valor`, `ValorVenc`, `DataVenc`, `Dpl`, `Doc`, `Fornecedor`, `Desp`, `CodCa`, `Tipo`, `id_nfc`, `id_reserva`) e a baixa (`DataPagto`, `ValorPagto`, `CodBancoMov`, `DataConc`, `Lanc`).
- `Valor`, `ValorPagto` e `ValorVenc` são `double`. O único índice único é `N`. Engine **MyISAM**: sem transação, sem chave estrangeira.
- Composição: 74.562 linhas com fornecedor/cliente; **17.020 transferências** (`Tipo` nulo e `Desp < 0`, todas conciliadas); 4.088 em aberto (907 a pagar, 2.729 a receber); 87.939 conciliadas.
- **9.525 linhas** têm `|ValorPagto| ≠ |Valor|` (juros, desconto ou parcial). 1.852 têm "parcial" ou "saldo" na observação. Na cópia do Werk existem as colunas `valor_correcao`, `valor_juros` e `nr_fatura`; **no banco do SisWerk (3308) essas colunas não existem**.
- Fechamento de período: `num.DataFechamento` = 10/11/2026.

**Como o legado baixa**
- `financeiroController::baixa` (linhas 388 a 495): baixa parcial com `NovaParcela = S` **muda o `Valor` da linha original para o valor pago** e cria **outra linha** (`replicate`) com o saldo. O `estorna` só limpa `DataPagto/ValorPagto/CodBancoMov/DataConc` e **não reúne** as duas linhas.
- Transferência (linha 640): **duas** linhas, `Desp` negativa, `Tipo` nulo, já conciliadas.
- Fatura (linhas 1020 a 1056): baixa várias linhas e cria uma linha nova com o total.
- Conciliação: `ConciliadorExtrato` casa extrato × `fluxo.CodBancoMov/DataPagto/ValorPagto`; quem grava `DataConc` é o `ExtratoBancarioController`.

**Quem escreve no `fluxo`** (fora da `FluxoPonte`): `financeiroController`, `NfcController`, `PedidoEntradaNotaController`, `ReservasProjetosController` (inclusive permuta), `previsaoController`, `Helpers/addFluxo`, `PermutaService`, `LiquidacaoService` (cobrança) e `solicitacaoCompraController`. Outros arquivos (`CaController`, `ClientesController`, `bancoController`, `contaController`) só consultam o `fluxo` antes de excluir cadastros. Pela ponte: Comercial, Suprimentos, Projetos, Terreno e Orçamento.

**O que cada módulo novo já guarda como "obrigação"** (todos ligados ao `fluxo` por `fluxo_n`/`fluxo_id`):

| Tabela | Papel | Chave contra duplicidade |
|---|---|---|
| `com_recebiveis` | parcela a receber do contrato | `chave` única (`C{contrato}-{ordem}`) |
| `com_contrato_parcelas` | plano de parcelas da proposta | `(contrato_id, ordem)` |
| `sup_contrato_parcelas` | parcela a pagar do contrato de suprimentos (`liberada_em`, `retencao_valor`, `valor_liquido`, `fluxo_n`, `pago_em`, `valor_pago`) | `chave` única + `(contrato_id, ordem)` |
| `sup_retencoes` | retenções liberadas | `chave` única |
| `prj_contrato_etapas` | etapa de pagamento do projetista (`fluxo_id`) | nenhuma |
| `terreno_pagamentos` | pagamentos da aquisição (`fluxo_id`) | nenhuma |
| `orc_cron_financeiro` | cronograma financeiro orçado (previsão, não obrigação) | `(orc_id, mes)` |
| `pedido` / `nfc` | compromisso e documento de compra; a nota gera linhas no `fluxo` (`id_nfc`: 15.330 linhas) | `nr_pedido` único |
| `int_fluxo_lancamentos` | **razão** de tudo que os módulos entregaram ao `fluxo` | `chave` única (`ORIGEM:chave`) |
| `cobranca_titulos` | boleto por título (`fluxo_n`) | `fluxo_ativo` único |
| `cobranca_retornos` | pagamento visto no banco | `chave` única |
| `nfeabi_eventos` | evento 112310 por título | `(id_nota, tipo, id_fluxo)` único |

**Medições** não existem (nenhuma tabela). A "condição cumprida" de `sup_contrato_parcelas` é o gancho que uma futura medição usaria.

## 3. O que reaproveitar

| Reaproveitar | Como |
|---|---|
| `FluxoPonte` e `int_fluxo_lancamentos` | Única porta de escrita dos módulos no `fluxo`; já é idempotente e guarda o "antes". Ampliar, não substituir |
| `com_recebiveis`, `com_contratos`, `com_reajuste_*`, `com_renegociacoes` | **Receber** completo. Nenhuma tabela nova de obrigação a receber |
| `sup_contrato_parcelas`, `sup_retencoes` | Modelo de "liberar parcela → título" já bom para **Pagar** |
| `LiquidacaoService` e `cobranca_*` | Baixa por boleto com idempotência em três camadas; manter e passar a chamar o serviço único de baixa |
| `ConciliadorExtrato` e `ExtratoBancarioController` | Conciliação continua sobre o `fluxo`. Não duplicar |
| `FluxoCaixaPrevistoService`, `VisaoFinanceiraService` | Continuam lendo o `fluxo`; passam a ler também a visão unificada |
| `PedidoRecebimentoService` | Recebimento do pedido (`nfc_itens.pedido_item_id`) como origem de obrigações a pagar |
| `NfeAbiService`, `CbsService` | Integração fiscal existente; ver seção 8 |

## 4. Tabelas que realmente precisam ser criadas

**Mínimo, todas InnoDB, todas aditivas:**

| Tabela | Para quê | Campos essenciais | Chaves |
|---|---|---|---|
| `fin_baixas` | **Uma linha por pagamento ou recebimento aplicado a uma parcela.** É a peça que resolve parcial, estorno e duplicidade | `id`, `chave` (única, idempotência), `lado` (PAGAR/RECEBER), `parcela_tipo` (`COM_RECEBIVEL`, `PAGAR_PARCELA`, `LEGADO_FLUXO`), `parcela_id`, `fluxo_n_movimento`, `fluxo_n_residual`, `valor_principal`, `valor_correcao`, `valor_juros`, `valor_multa`, `valor_desconto`, `valor_total`, `data`, `banco_cod`, `situacao` (ATIVA/ESTORNADA), `estornada_por`, `origem` (BAIXA, COBRANCA, EXTRATO, FATURA), usuário e datas | `chave` única; `fluxo_n_movimento` único quando ATIVA; índice em `(parcela_tipo, parcela_id)` |
| `pagar_obrigacoes` | Cabeçalho do compromisso a pagar (nota de compra, contrato de suprimentos, etapa de projeto, parcela de terreno, imposto) | `id`, `origem_tipo`, `origem_id`, `fornecedor_cli`, `emp_id`, `conta_id`, `ca_cod`, `documento` (chave NF-e/NFS-e), `valor_total`, `situacao` | `(origem_tipo, origem_id)` único |
| `pagar_parcelas` | Parcela a pagar: valor bruto, retenção, líquido, vencimento, condição de liberação, `fluxo_n` do título atual | `id`, `obrigacao_id`, `ordem`, `chave` (única), `vencimento`, `valor`, `retencao`, `valor_liquido`, `liberada_em`, `fluxo_n`, `situacao` (PROVISIONADA, LIBERADA, PARCIAL, PAGA, CANCELADA) | `chave` única; `(obrigacao_id, ordem)` único |
| `com_leg_vinculos` | Vínculo da carteira legada ao Comercial V2, sem conversão em massa (decisão 1 do diagnóstico anterior) | `leg_unidade_id`, `contrato_id` (nulo até haver contrato sob demanda), `reserva_id`, `fluxo_n`, `situacao` | `(reserva_id, fluxo_n)` único |

**Opcional, só se a decisão for unificar:** `fin_parcela_fluxo` (histórico de qual `fluxo.N` representa cada parcela ao longo do tempo, útil porque o split legado troca o `N`). **Pode ser incorporada em `fin_baixas`** e evitada.

**Não criar:** `rec_*`, `fin_movimentos` (o movimento **é** o `fluxo`), `fin_contas` ou qualquer cópia de cadastro. Também não criar uma segunda tabela de parcelas a receber: `com_recebiveis` já é ela.

**Estruturas existentes que viram "plano" e não obrigação:** `sup_contrato_parcelas`, `prj_contrato_etapas` e `terreno_pagamentos` passariam a ser **cronogramas**. A obrigação a pagar nasce em `pagar_parcelas` quando a parcela é liberada. Isso substitui três caminhos de escrita por um, mas exige migrar o *código* desses três módulos, não os dados já lançados.

## 5. Pagamentos e recebimentos parciais

**O problema.** O legado trata parcial dividindo a linha: a original passa a valer o que foi pago e nasce uma linha nova com o saldo. Isso preserva os saldos, a conciliação e os relatórios, mas **perde o vínculo entre as duas linhas** e troca o `N` da parcela.

| Opção | Como funciona | Compatibilidade | Veredito |
|---|---|---|---|
| **A. Manter o split legado e registrar o vínculo em `fin_baixas`** | A linha original (`N`) vira a paga; nasce a linha residual (`N2`). `fin_baixas` guarda `fluxo_n_movimento = N`, `fluxo_n_residual = N2`, os componentes e a ordem. A parcela passa a apontar para `N2` | Total: caixa, saldo bancário, conciliação, boleto e NF-e ABI (um evento por `N`, e a chave `(nota, tipo, id_fluxo)` continua válida) | **Recomendada** |
| **B. Título original aberto e movimento em linha separada** | A linha original continua com o valor cheio; cada pagamento vira outra linha | **Dupla contagem** nos relatórios que leem aberto = `Valor` sem `DataPagto`, a menos que o `ValorVenc` da original seja reduzido a cada pagamento | Não recomendada |
| **C. Só `fin_baixas`, sem escrever no `fluxo`** | O pagamento parcial existe apenas na tabela nova | **O pagamento não aparece no saldo bancário, no caixa nem na conciliação** (todos leem `fluxo.ValorPagto`) | Rejeitada |

**Conflito com a decisão 4** ("manter o título original e registrar pagamentos parciais vinculados"): ela só é compatível com a opção A **se "original" significar a *obrigação* (a parcela, com chave e identidade estáveis), e não a linha do `fluxo`**. A linha do `fluxo` continua mudando de `N` no split. Isso precisa ser decidido explicitamente.

**Pontos que o parcial exige:**
- `ComCarteiraService::sincronizar` hoje marca `RECEBIDA` por qualquer baixa; precisa somar `fin_baixas` e aceitar `PARCIAL`.
- `ComRenegociacaoService::elegiveis` recusa parcela com recebimento parcial; passaria a renegociar só o **saldo**.
- `LiquidacaoService` baixa o `fluxo` com `whereNull('ValorPagto')`: um boleto parcial exige a mesma regra de split.
- Estorno: o legado não reúne as linhas. O estorno novo deve marcar a baixa como ESTORNADA em `fin_baixas` e reabrir o saldo da parcela; a reunião física das duas linhas fica como operação explícita.
- `ValorPagto` diferente de `Valor` em 9.525 linhas: o juros e o desconto **já são pagos hoje dentro do mesmo campo**. `fin_baixas` separa principal, correção, juros, multa e desconto para que a parcela não fique "parcial" por causa de juros.

## 6. Reajustes e renegociações

- **Reajuste** continua em `com_reajuste_*`. O `fluxo` **nunca guarda o valor reajustado como obrigação**: guarda o valor original (`Valor`) e, na baixa, o valor efetivamente pago. O componente de correção e de juros vai para `fin_baixas` e, quando as colunas existirem, para `fluxo.valor_correcao` e `fluxo.valor_juros` (existem na cópia do Werk, não no banco do SisWerk).
- A **cobrança do mês** (o valor reajustado a cobrar) é cálculo sob demanda, não dado gravado.
- **Renegociação** continua no `ComRenegociacaoService`. O ajuste necessário:
  - elegibilidade passa a olhar o **saldo** (valor original menos `fin_baixas` ativas), não "recebimento parcial = recusa";
  - a aplicação neutraliza o título (`Valor 0`, `Doc "Renegociado"`): com baixas parciais, só a **linha residual** é neutralizada. As linhas já pagas ficam intactas;
  - os novos recebíveis nascem com chave `R{reneg}-{n}` e passam pela mesma `FluxoPonte`.
- **Para o lado Pagar**, a retenção (`sup_retencoes`) e a liberação por condição (`sup_contrato_parcelas`) já seguem esse padrão; `pagar_parcelas` o generaliza.

## 7. Carteira legada: como preservar

- **Nenhuma linha do `fluxo` é movida, recriada ou alterada.** Hoje há 4.088 em aberto, 17.020 transferências e 87.939 conciliadas.
- A carteira legada entra por uma **visão unificada de leitura** (serviço `ParcelaFinanceira`, ou *view* no banco) que combina:
  `com_recebiveis` ∪ `pagar_parcelas` ∪ linhas abertas do `fluxo` sem parcela nova (`LEGADO_FLUXO`).
  Cada linha informa a origem, se há `fin_baixas` e se é legada.
- `fin_baixas` aceita `parcela_tipo = LEGADO_FLUXO` e `parcela_id = fluxo.N`: assim uma baixa **nova** de um título **antigo** passa pelo serviço único sem exigir conversão.
- `com_leg_vinculos` liga a carteira legada ao Comercial V2 só quando houver necessidade (renegociação sob demanda).
- Antes de qualquer fase, repetir o procedimento que o Werk já usa: tabela de backup do trecho tocado (`fluxo_backup_AAAAMMDD`, como a `fluxo_backup_18441_20260901`) e arquivos `storage/backup_*.json`.

## 8. Impacto em bancos, conciliação e NF-e ABI/CBS

**Bancos e conciliação**
- O saldo bancário é `Σ fluxo.ValorPagto` por `CodBancoMov`. **Toda baixa nova precisa gravar o movimento no `fluxo` nesse formato**, ou o saldo e a conciliação divergem.
- A conciliação usa `DataPagto`, `ValorPagto` e `DataConc`. Uma baixa parcial em opção A produz **uma linha paga por pagamento**: casa com uma linha do extrato, como hoje.
- `DataConc` só deve ser gravada pelo fluxo de conciliação. O serviço único não grava.
- **Período fechado** (`num.DataFechamento`): a baixa nova e o estorno devem respeitar essa data, como o `estorna` legado já faz.
- Transferências (2 linhas, `Desp < 0`, `Tipo` nulo) ficam **fora** de `fin_baixas`; não são obrigação.

**NF-e ABI**
- O evento 112310 é por `id_fluxo`; com a opção A cada pagamento é uma linha distinta, e a chave única `(id_nota, tipo, id_fluxo)` continua valendo.
- O evento precisa de **principal, correção, multa e juros** separados; hoje `NfeAbiService` usa `ValorPagto` total (linha 409). `fin_baixas` fornece essa decomposição.
- `NfeAbiService` e `VinculoMoedaUnidade` dependem de `fluxo.id_reserva`, que não existe no banco do SisWerk (ver seção de bancos).

**CBS**
- A apuração (`cbs_itens`) é por **chave de documento**, sem ligação com o `fluxo`. A obrigação a pagar deve guardar a chave do documento fiscal em `pagar_obrigacoes.documento`, e a baixa de venda aponta para a nota ABI. Só assim é possível conciliar crédito de CBS (compra) e débito (venda) com os pagamentos.

## 9. Impedir duplicidade de títulos e baixas

**Proteções que já existem:** `int_fluxo_lancamentos.chave`, `com_recebiveis.chave`, `sup_contrato_parcelas.chave`, `cobranca_titulos.fluxo_ativo`, `cobranca_retornos.chave`, `nfeabi_eventos (nota, tipo, fluxo)`.

**Lacunas medidas (cópia do Werk):**
- 194 grupos (570 linhas) com mesmo fornecedor, NF, `Dpl` e valor; 10 grupos (22 linhas) com mesma reserva, `Dpl`, vencimento e valor. **Podem ser parcelas legítimas ou repetições**; precisam de triagem, não de correção automática.
- O `fluxo` não tem nenhuma chave única além de `N`; as cerca de 11 classes que escrevem nele não passam pela ponte.
- A única proteção de baixa dupla é a do `LiquidacaoService` (`whereNull('ValorPagto')` no próprio `UPDATE`).

**Proposta:**
1. Todas as baixas novas por **um serviço** (`BaixaService`) com `chave` idempotente (`ORIGEM:id:data:valor`) e `UNIQUE` em `fin_baixas`.
2. `fluxo_n_movimento` único para baixas ativas: **uma linha do `fluxo` nunca é aplicada a duas baixas**.
3. Invariante verificável: `Σ fin_baixas ativas` da parcela = `valor_original` − `saldo`; conferido por rotina noturna, como a `FluxoPonte::conferir` já faz com os lançamentos.
4. Relatório de triagem dos grupos duplicados do legado, **sem alterar nada**.
5. Migrar, módulo a módulo, os pontos de escrita diretos para o serviço (ver plano).
6. Opcional: gatilho de auditoria no `fluxo` (MyISAM aceita gatilhos), que apenas **registra** alterações de baixa feitas fora do serviço, sem bloquear.

## 10. Riscos de transação e integridade com o legado

| # | Risco | Evidência | Mitigação |
|---|---|---|---|
| 1 | `fluxo` é **MyISAM**: sem rollback | `information_schema` | Manter `$desfazer` e registrar o "antes"; mover para InnoDB só com projeto próprio e janela de manutenção |
| 2 | `lockForUpdate` **não tem efeito** em MyISAM (a `FluxoPonte` o usa em `fluxo`) | `FluxoPonte::atualizar/excluir` | A concorrência hoje só é protegida pelas tabelas InnoDB (`int_fluxo_lancamentos`); incluir bloqueio por chave em `fin_baixas` |
| 3 | Transação atravessa **dois engines**: a parte InnoDB desfaz, a MyISAM não | `PermutaService` já documenta | Gravar `fin_baixas` **depois** do movimento no `fluxo` e compensar em caso de falha; rotina de conferência |
| 4 | **`double`** no `fluxo` contra `decimal` nas tabelas novas | Estrutura | Comparar em centavos com tolerância de 0,004 (como a ponte faz); nunca comparar `==` |
| 5 | Escritas **fora da ponte** (cerca de 11 classes) podem divergir de `fin_baixas` | Levantamento | Fase de observação (shadow) antes de impor o serviço; conferência diária |
| 6 | Exclusão de título no legado (`financeiroController` linhas 592 e 619, `previsaoController`) deixa órfã a parcela nova | Código | Bloquear exclusão de linha referenciada por `fin_baixas`/`pagar_parcelas`; conferir com `FluxoPonte::conferir` |
| 7 | **Split legado troca o `N`**; qualquer `fluxo_n` guardado fica velho | `baixa()` | Atualizar o ponteiro da parcela dentro do `BaixaService`; guardar o histórico em `fin_baixas` |
| 8 | Estorno legado limpa só os campos de baixa e **não reúne** as linhas | `estorna()` | Estorno novo reabre saldo via `fin_baixas`; reunião física explícita |
| 9 | Bancos diferentes: nome `financeiro` ambíguo, `fluxo.id_reserva` ausente no banco do SisWerk, MySQL 5.1 × 8.4 e datas `0000-00-00` | Seção "Arquitetura dos bancos" | Resolver **antes** de qualquer fase que escreva |
| 10 | Período fechado (`DataFechamento`) | `num` | Validação no serviço único |
| 11 | Produção não verificada | — | Repetir os levantamentos contra um dump recente |

## 11. Relacionamentos (arquitetura recomendada)

```
ORIGENS (planos, não são o financeiro)
  sup_contratos ─ sup_contrato_parcelas ┐
  prj_contrato_etapas                   ├─ liberar ──► pagar_obrigacoes ─1:N─► pagar_parcelas
  terreno_pagamentos                    │                 (origem_tipo,origem_id,documento NF-e)    │ fluxo_n
  nfc / pedido (nota de compra)         ┘                                                            │
                                                                                                     ▼
  com_contratos ─ com_recebiveis (RECEBER, já existe) ─────────────────────────────┐               │
        │          └─ com_reajuste_*, com_renegociacoes (já existem)               │               │
        └─ com_leg_vinculos ◄─ carteira legada (reservas + fluxo.id_reserva)       │               │
                                                                                    ▼               ▼
                                              fin_baixas  (parcela_tipo, parcela_id, valores, chave única)
                                                    │ fluxo_n_movimento / fluxo_n_residual
                                                    ▼
                               fluxo  (LEGADO, MyISAM) = movimentação, saldo, conciliação, transferência
                                    ├─ CodBancoMov/DataPagto/ValorPagto ─► saldo bancário, ConciliadorExtrato (DataConc)
                                    ├─ cobranca_titulos / cobranca_retornos (boleto, LiquidacaoService → BaixaService)
                                    └─ nfeabi_eventos (112310 por id_fluxo) ◄─ decomposição de fin_baixas
  int_fluxo_lancamentos (razão da ponte)  ─ garante criação idempotente do título aberto no fluxo
  cbs_itens (por chave de documento)      ─ conciliada com pagar_obrigacoes.documento e nota ABI
```

Leitura unificada: serviço `ParcelaFinanceira` = `com_recebiveis` ∪ `pagar_parcelas` ∪ `fluxo` legado em aberto.

## 12. Plano de transição sem perda de dados

| Fase | Entrega | Escreve no `fluxo`? | Critério de saída |
|---|---|---|---|
| 0 | Resolver banco único (produção ou dump), commitar a configuração, backup completo, congelar migrations | Não | Banco de teste igual ao de produção; backup restaurado com sucesso |
| 1 | **Somente leitura**: `ParcelaFinanceira` e relatórios de conferência (duplicidades, `Σ` por conta/banco, parcelas sem título, títulos sem parcela) | Não | Relatórios batem com as telas atuais |
| 2 | Criar `fin_baixas`, `pagar_obrigacoes`, `pagar_parcelas`, `com_leg_vinculos` (aditivo, InnoDB) | Não | Migrations idempotentes, rodadas em cópia |
| 3 | **Modo sombra**: `BaixaService` registra em `fin_baixas` o que a baixa legada já fez (leitura periódica do `fluxo`), sem mudar telas | Não | Conferência diária sem divergência por 2 fechamentos |
| 4 | Módulos novos passam a baixar por `BaixaService` (Comercial, Suprimentos, Projetos, Terreno); cobrança passa a chamá-lo | Sim, pelo serviço | Idempotência provada em teste (repetir não duplica) |
| 5 | Parcial, reajuste e renegociação sobre saldo; NF-e ABI com decomposição | Sim | Casos reais conferidos lado a lado |
| 6 | Telas legadas (`baixa`, `baixaVarios`, fatura) passam a usar o serviço, **por empresa e atrás de chave de configuração** | Sim | Rollback = desligar a chave |
| 7 | Avaliar InnoDB para o `fluxo`, janela de manutenção própria | — | Decisão separada |

**Regras de segurança do plano:** todas as fases são aditivas; nenhuma coluna do `fluxo` é alterada nem removida; nada é excluído; cada fase tem chave de desligamento e relatório de conferência; baixas no período fechado são recusadas.

## 13. Decisões necessárias

1. "Título original mantido" significa a **obrigação** (parcela) ou a **linha do `fluxo`**? (Seção 5.)
2. Qual é a base real e única onde isso será construído? (Pré-requisito da fase 0.)
3. `pagar_*` substitui os planos de `sup_contrato_parcelas`/`prj_contrato_etapas`/`terreno_pagamentos` ou convive com eles?
4. O `fluxo` ganha as colunas `valor_correcao`/`valor_juros` no banco do SisWerk, como no Werk, ou a decomposição fica só em `fin_baixas`?
5. A baixa dos módulos antigos (`financeiroController`) deve ser trocada pelo serviço único, ou apenas observada?
6. Há interesse em converter o `fluxo` para InnoDB? Isso afeta o risco 1 e o 2.

## 14. Limites
- Levantamento por leitura de código e por contagens na cópia do Werk (3306). Não executei baixas, nem testei os cenários.
- Não li todas as 40 gravações no `fluxo` linha a linha; contei os arquivos e abri a baixa, a transferência, a fatura e o estorno.
- Não confirmei se os grupos duplicados são erro ou parcelas legítimas.
- Não existe medição no sistema; a ligação Medição → Pagar é prevista, não verificada.

---

# Proposta de implementação do Financeiro: seis tabelas `fin_*` (19/12/2026)

**Situação: proposta para aprovação. Nada foi implementado, criado ou alterado.** Esta seção detalha a seção "Viabilidade de reorganizar o Financeiro" com os nomes de tabela pedidos. Conferido no banco do SisWerk (3308/`financeiro`): **nenhuma tabela `fin_*` ou `pagar*` existe**, então não há conflito de nome.

## 1. Fatos do código e do banco que condicionam o desenho

| Fato | Evidência | Consequência no desenho |
|---|---|---|
| `fluxo`, `cli`, `bancos`, `ca` e `num` são **MyISAM** | `information_schema` | **Não há chave estrangeira** para essas tabelas. Os ponteiros (`fluxo_n`, `cli_cod`, `banco_cod`, `ca_cod`) são colunas simples, conferidas por rotina |
| `emp_empreendimentos`, `com_recebiveis`, `com_contratos`, `sup_contrato_parcelas`, `int_fluxo_lancamentos` são InnoDB | idem | **FK possível** para elas (padrão da migration `add_integridade_referencial_modulos`: RESTRICT, só se não houver órfãos) |
| Tipos: `fluxo.N` = `int unsigned`; `cli.Cod`, `bancos.Cod`, `fluxo.CodCa/Desp/Fornecedor/CodBancoMov` = `int` (com sinal); ids novos = `int unsigned` | idem | Respeitar o tipo de cada ponteiro. Valores do `fluxo` são `double`; os novos serão `decimal(16,2)` |
| `fluxo` do banco do SisWerk **não tem** `id_reserva`, `valor_correcao`, `valor_juros`, `nr_fatura` | consulta de colunas: 0 de 4 | A decomposição da baixa **não pode depender** dessas colunas. Fica em `fin_baixas_vinculos` |
| Já existem 3 mecanismos de idempotência | `int_fluxo_lancamentos.chave`, `com_recebiveis.chave`, `sup_contrato_parcelas.chave`, `cobranca_retornos.chave` | Reusar o padrão `ORIGEM:chave`; não criar um quarto estilo |
| Split legado da baixa parcial (`financeiroController::baixa`, linha 388) | a linha original passa a valer o pago; `replicate()` cria a linha do saldo | O desenho precisa **registrar** o split, não impedi-lo |
| Baixa em lote (`baixaVarios`, linha 967) | cada linha vira paga e nasce uma linha nova "fatura" com o total, sem vínculo gravado | Uma baixa para várias parcelas hoje **perde a rastreabilidade**; é o que `fin_baixas_vinculos` resolve |
| Auditoria do Comercial | `ComBase::registrar` grava em `com_historicos`, que exige `emp_id` | O Financeiro precisa de auditoria própria (ver tabela 6 opcional) |
| Convenção de migration | loop em `config('database.connections')`, só cria se `emp_empreendimentos` existe e a tabela não existe, `InnoDB`, `report($e)` em falha, `down()` vazio | Seguir exatamente, **datar depois da última migration (`2026_12_24_130000`)** |

## 2. Estrutura das tabelas

Convenções comuns: `InnoDB`, `utf8mb4`, `decimal(16,2)`, `timestamps`, `usuario_id` e `usuario` (como `int_fluxo_lancamentos`), `emp_id` com FK para `emp_empreendimentos` (RESTRICT) onde fizer sentido. **Nada é apagado fisicamente**: cancelamento e estorno mudam `situacao`.

### 2.1 `fin_receber` — cabeçalho da obrigação a receber
Uma linha por **fonte de recebimento** (contrato do Comercial V2, reserva legada, outro). Não guarda valores; só identidade, origem e situação, para não duplicar `com_contratos`.

| Coluna | Tipo | Observação |
|---|---|---|
| `id` | `int unsigned` PK | |
| `origem_tipo` | `varchar(20)` | `COM_CONTRATO`, `LEGADO_RESERVA`, `OUTRO` (imutável) |
| `origem_id` | `int unsigned` | id do contrato, ou `reservas.Id` (imutável) |
| `chave` | `varchar(60)` **UNIQUE** | `RC:{origem_tipo}:{origem_id}` |
| `emp_id` | `int unsigned` nulo, FK `emp_empreendimentos` | nulo para carteira legada sem empreendimento |
| `contrato_id` | `int unsigned` nulo, FK `com_contratos` | |
| `reserva_id` | `int` nulo | legado, sem FK |
| `cli_cod` | `int` | cliente (`cli.Cod`), sem FK |
| `situacao` | `varchar(14)` | `ATIVA`, `ENCERRADA`, `CANCELADA` |
| auditoria | | `usuario_id`, `usuario`, `created_at`, `updated_at` |

### 2.2 `fin_receber_parcelas` — parcela a receber (envelope financeiro)
**Não substitui `com_recebiveis`**: aponta para ela. Para parcelas do Comercial, é criada **sob demanda** (primeira baixa ou renegociação) e a origem continua sendo o recebível.

| Coluna | Tipo | Observação |
|---|---|---|
| `id` | `int unsigned` PK | |
| `receber_id` | `int unsigned`, FK `fin_receber` | |
| `origem_tipo` | `varchar(20)` | `COM_RECEBIVEL`, `FLUXO_LEGADO` (imutável) |
| `origem_id` | `int unsigned` | `com_recebiveis.id` ou `fluxo.N` inicial |
| `chave` | `varchar(60)` **UNIQUE** | `RP:{origem_tipo}:{origem_id}`. **É a trava contra título duplicado** |
| `recebivel_id` | `int unsigned` nulo, **UNIQUE**, FK `com_recebiveis` | uma parcela financeira por recebível |
| `ordem` | `smallint unsigned` | |
| `tipo` | `varchar(14)` | espelha `com_recebiveis.tipo` |
| `vencimento` | `date` nulo | |
| `valor_devido` | `decimal(16,2)` | valor vigente da parcela. Para `COM_RECEBIVEL` é gravado pelo serviço do Comercial na mesma transação que altera `com_recebiveis` (reajuste, renegociação) e **conferido todo dia** contra ela |
| `valor_quitado` | `decimal(16,2)` | Σ (principal + desconto) das baixas ATIVAS. Cache, recalculável |
| `saldo` | `decimal(16,2)` | `valor_devido − valor_quitado`. Cache, recalculável |
| `fluxo_n` | `int unsigned` nulo, **UNIQUE** | linha **aberta atual** no `fluxo`. Muda quando há saldo residual; o MySQL aceita vários `NULL` |
| `situacao` | `varchar(14)` | `ABERTA`, `PARCIAL`, `QUITADA`, `SUBSTITUIDA`, `CANCELADA` |
| `substituida_por` | `int unsigned` nulo | renegociação (autorreferência lógica) |
| `versao` | `int unsigned` | controle otimista contra edição simultânea |
| auditoria | | |

### 2.3 `fin_pagar` — cabeçalho da obrigação a pagar
| Coluna | Tipo | Observação |
|---|---|---|
| `id` | `int unsigned` PK | |
| `origem_tipo` | `varchar(20)` | `SUP_CONTRATO`, `PRJ_CONTRATO`, `TERRENO`, `NFC`, `PEDIDO`, `COMISSAO`, `IMPOSTO`, `MANUAL` |
| `origem_id` | `int unsigned` | |
| `chave` | `varchar(60)` **UNIQUE** | `PG:{origem_tipo}:{origem_id}` |
| `emp_id`, `fornecedor_cod`, `documento` | | `documento` = chave da NF-e/NFS-e para cruzar com CBS e a NF-e ABI |
| `ca_cod`, `desp_cod` | `int` nulo | centro de custo e conta, sem FK (MyISAM) |
| `valor_total` | `decimal(16,2)` | total do compromisso |
| `situacao` | `varchar(14)` | `ABERTA`, `ENCERRADA`, `CANCELADA` |
| auditoria | | |

### 2.4 `fin_pagar_parcelas` — parcela a pagar
Mesma estrutura de `fin_receber_parcelas`, com os campos de pagar:

| Coluna | Observação |
|---|---|
| `pagar_id` FK `fin_pagar`; `origem_tipo`, `origem_id`, `chave` **UNIQUE** | `PP:{origem_tipo}:{origem_id}`. Ex.: `SUP_PARCELA` + `sup_contrato_parcelas.id`, `PRJ_ETAPA`, `TER_PAGAMENTO` |
| `ordem`, `vencimento`, `valor_bruto`, `retencao`, `valor_devido` | `valor_devido` = líquido a pagar (`valor_bruto − retencao`), como `sup_contrato_parcelas.valor_liquido` |
| `valor_quitado`, `saldo`, `fluxo_n` **UNIQUE**, `situacao`, `versao` | `situacao`: `PROVISIONADA`, `LIBERADA`, `PARCIAL`, `PAGA`, `CANCELADA` |
| `liberada_em`, `liberada_por` | só gera título no `fluxo` depois de liberada (regra já existente em `SupFinanceiroService`) |

### 2.5 `fin_baixas` — o evento de pagamento ou recebimento
Um registro por **movimentação de caixa/banco** (o que apareceria no extrato), independente de quantas parcelas ela quita.

| Coluna | Tipo | Observação |
|---|---|---|
| `id` | `int unsigned` PK | |
| `chave` | `varchar(80)` **UNIQUE** | **idempotência**. `MANUAL:{token da tela}`, `COBRANCA:{cobranca_retornos.chave}`, `EXTRATO:{banco}:{data}:{hash}`, `FATURA:{nr}` |
| `lado` | `char(1)` | `R` receber, `P` pagar |
| `origem_baixa` | `varchar(12)` | `MANUAL`, `COBRANCA`, `EXTRATO`, `FATURA`, `AJUSTE` |
| `data_baixa` | `date` | respeita `num.DataFechamento` |
| `banco_cod` | `int` | `fluxo.CodBancoMov`, sem FK |
| `valor_movimento` | `decimal(16,2)` | total que entrou/saiu no banco |
| `total_principal`, `total_correcao`, `total_juros`, `total_multa`, `total_desconto` | `decimal(16,2)` | somas dos vínculos; `valor_movimento = principal + correcao + juros + multa − desconto` (conferido) |
| `fluxo_n_movimento` | `int unsigned` nulo | quando o banco recebeu **uma** linha consolidada (fatura) |
| `situacao` | `varchar(10)` | `PENDENTE` → `ATIVA` → `ESTORNADA`. `PENDENTE` marca a janela em que o `fluxo` já foi tocado e a baixa ainda não confirmou (detecta queda no meio) |
| `estorno_de_id` | `int unsigned` nulo | estorno é **uma nova linha** que aponta para a original; a original muda para `ESTORNADA` |
| `justificativa`, `ip` | | obrigatórios no estorno |
| `hash_payload`, `payload` | `char(64)`, `longtext` | o que foi pedido, para auditar e detectar reenvio com conteúdo diferente (como a `FluxoPonte`) |
| auditoria | | |

### 2.6 `fin_baixas_vinculos` — baixa × parcela × linha do `fluxo`
É a tabela que permite **uma baixa para várias parcelas** e **várias baixas para uma parcela**.

| Coluna | Tipo | Observação |
|---|---|---|
| `id` | `int unsigned` PK | |
| `baixa_id` | `int unsigned`, FK `fin_baixas` | |
| `receber_parcela_id` | `int unsigned` nulo, FK `fin_receber_parcelas` | |
| `pagar_parcela_id` | `int unsigned` nulo, FK `fin_pagar_parcelas` | exatamente **um** dos dois preenchido (regra no serviço; MySQL 8.4 aceita `CHECK`, o 5.1 não) |
| `valor_principal`, `valor_correcao`, `valor_juros`, `valor_multa`, `valor_desconto` | `decimal(16,2)` | decomposição por parcela |
| `fluxo_n_pago` | `int unsigned` nulo | linha do `fluxo` que ficou **paga** por este vínculo |
| `fluxo_n_residual` | `int unsigned` nulo | linha criada com o **saldo** (split), quando parcial |
| `fluxo_n_antes` | `int unsigned` nulo | linha aberta que existia antes da baixa (para estorno) |
| `valor_fluxo_antes` | `decimal(16,2)` nulo | `Valor` da linha antes do split (para reunir no estorno) |
| `tipo` | `varchar(8)` | `TOTAL` ou `PARCIAL` |
| `situacao` | `varchar(10)` | `ATIVO`, `ESTORNADO` |
| índice `UNIQUE (baixa_id, receber_parcela_id, pagar_parcela_id)` | | uma parcela aparece uma vez por baixa |
| índice `UNIQUE (fluxo_n_pago)` | | **uma linha paga do `fluxo` pertence a um só vínculo ativo** (trava contra baixa duplicada) |
| auditoria | | |

### 2.7 Opcional: `fin_eventos` (auditoria)
Os seis nomes pedidos não incluem auditoria dedicada. Recomendo uma sétima tabela simples (`entidade`, `entidade_id`, `acao`, `dados_anteriores`, `dados_novos`, `justificativa`, `usuario`, `ip`), no padrão de `com_historicos` **sem exigir `emp_id`**. Sem ela, a auditoria fica limitada às colunas de cada tabela, ao `payload` de `fin_baixas` e ao log do Laravel. **Decisão sua.**

## 3. Relacionamentos

```
com_contratos ─┬─ com_recebiveis ──(1:1, recebivel_id UNIQUE)──► fin_receber_parcelas ◄─N:1─ fin_receber ─(contrato_id)─► com_contratos
               │                                                          │ valor_devido/saldo/fluxo_n
  reservas (legado) ───────────────(reserva_id, sob demanda)──────────────┘
                                                                           │
sup_contrato_parcelas / prj_contrato_etapas / terreno_pagamentos / nfc ──► fin_pagar_parcelas ◄─N:1─ fin_pagar
   (planos e documentos: continuam donos da origem)                        │
                                                                           ▼
                                   fin_baixas_vinculos (N:N)  ──► fin_baixas (evento de caixa, chave única)
                                          │ fluxo_n_pago / fluxo_n_residual / fluxo_n_antes
                                          ▼
                       fluxo (MyISAM, LEGADO): movimento, saldo bancário, DataConc, transferência
                              ├─ conciliação: ConciliadorExtrato / ExtratoBancarioController (inalterados)
                              ├─ cobranca_titulos/retornos ─► LiquidacaoService ─► FinBaixaService
                              └─ nfeabi_eventos (112310): lê o vínculo (principal, correção, multa, juros)
int_fluxo_lancamentos: continua sendo o razão de tudo que entra no fluxo (inclusive as linhas residuais)
```

**Quem é dono do quê:** o Comercial continua dono de `com_recebiveis`, reajuste e renegociação; Suprimentos, Projetos e Terreno continuam donos dos seus planos; o `fluxo` continua dono do movimento e da conciliação; **o Financeiro novo é dono só da obrigação financeira, do saldo e da baixa**.

## 4. Regras de negócio que o desenho garante

1. **Sem título duplicado.** `fin_*_parcelas.chave` única, `recebivel_id` único, `fluxo_n` único. Criar a mesma parcela duas vezes devolve a existente.
2. **Sem baixa duplicada.** `fin_baixas.chave` única; `fluxo_n_pago` único entre vínculos ativos; o `UPDATE` no `fluxo` é condicional (`WHERE N=? AND ValorPagto IS NULL`, e confere `affected rows = 1`), como o `LiquidacaoService` já faz.
3. **Baixa parcial.** Mesmo comportamento do legado (a linha original passa a valer o pago e nasce uma linha com o saldo), **mais** o registro em `fin_baixas_vinculos`. A parcela passa a apontar para a linha residual e entra em `PARCIAL`. A nova linha residual passa pela `FluxoPonte` com chave `{chave da parcela}:R{seq}`, então fica no razão.
4. **Uma baixa, várias parcelas.** Um `fin_baixas` e N vínculos. No `fluxo`, **uma linha por parcela** (cada uma recebe `DataPagto/ValorPagto/CodBancoMov`), como o legado já faz; opcionalmente uma linha consolidada (`fluxo_n_movimento`) quando a pessoa quiser conciliar por total. A escolha precisa ser feita (decisão 4 da seção 9).
5. **Várias baixas, uma parcela.** Cada pagamento parcial é uma baixa; `valor_quitado` é a soma dos vínculos ativos.
6. **Correção, juros, multa e desconto.** Ficam separados por vínculo. `ValorPagto` do `fluxo` recebe o **total pago** (como o legado: 9.525 linhas já têm `ValorPagto ≠ Valor`). A parcela só é reduzida por **principal + desconto**; correção, juros e multa são acessórios e não geram saldo.
7. **Estorno.** Cria baixa de estorno, marca a original e os vínculos como `ESTORNADO` e reabre o saldo. No `fluxo`: limpa `DataPagto/ValorPagto/CodBancoMov/DataConc` (como o `estorna` atual); se havia linha residual **ainda aberta e intacta**, reúne (`Valor` volta a `valor_fluxo_antes` e a linha residual é excluída via `FluxoPonte::excluir`, guardando o "antes" no razão). Se o residual já foi pago ou alterado, o estorno é **recusado** com mensagem clara. Respeita `num.DataFechamento`.
8. **Saldo sempre recalculável.** `saldo` e `valor_quitado` são caches; uma rotina recomputa a partir dos vínculos e aponta divergências, **sem corrigir sozinha**.
9. **Origem preservada.** `origem_tipo`, `origem_id` e `chave` são imutáveis nas parcelas e nos cabeçalhos; renegociação cria nova parcela e marca a antiga `SUBSTITUIDA` com `substituida_por`.
10. **Carteira legada sem conversão.** Linha do `fluxo` em aberto só ganha `fin_*_parcelas` (origem `FLUXO_LEGADO`) **quando alguém a baixa ou renegocia**. Nenhuma carga em massa e nenhuma coluna do `fluxo` é tocada.

## 5. Ordem de escrita (por causa do `fluxo` MyISAM)

Tudo em um `FinBaixaService`, por cima do `tx()` com compensação que o projeto já usa:

1. Valida permissão, período fechado, valores e o `versao` da parcela (`lockForUpdate` nas tabelas InnoDB; **no `fluxo` o lock não funciona**).
2. Insere `fin_baixas` com `situacao = PENDENTE` (se a `chave` já existe: devolve o resultado anterior, sem repetir).
3. Altera o `fluxo` (UPDATE condicional; split se parcial; residual pela `FluxoPonte`), registrando no `$desfazer` a compensação de cada passo.
4. Insere os vínculos e atualiza `valor_quitado`, `saldo`, `fluxo_n` e `situacao` das parcelas.
5. Marca a baixa `ATIVA` e faz `commit`. Qualquer erro: `rollback` das tabelas InnoDB e execução do `$desfazer` no `fluxo`.
6. Uma baixa que ficou `PENDENTE` além de poucos minutos (queda do processo entre os passos 3 e 5) aparece na rotina de conferência, que mostra o `fluxo` correspondente. **A recuperação é manual e assistida.**

## 6. Reuso e integração com o que existe

| Existente | O que muda |
|---|---|
| `com_recebiveis`, `ComRecebivelService` | Continua gerando o recebível e o título (pela `FluxoPonte`). Passa a criar/atualizar `fin_receber_parcelas` na mesma transação |
| `ComCarteiraService::sincronizar` | Deixa de marcar `RECEBIDA` por qualquer baixa; lê `saldo` da parcela financeira e passa a aceitar `PARCIAL` |
| `ComRenegociacaoService` | Elegibilidade por **saldo** (hoje recusa recebimento parcial); só a linha residual é neutralizada |
| `ComReajusteService` | Inalterado; o novo valor vigente vai para `valor_devido` |
| `SupFinanceiroService`, `PrjContratoService`, `TerrenoFechamentoService`, `NfeAbiService` | Passam a criar `fin_pagar_parcelas` (origem preservada) e a baixar por `FinBaixaService`. Os planos (`sup_contrato_parcelas` etc.) continuam como estão |
| `LiquidacaoService` | Troca o `UPDATE` direto por `FinBaixaService`, mantendo as três camadas de idempotência |
| `FluxoCaixaPrevistoService`, `VisaoFinanceiraService` | Continuam lendo o `fluxo`; ganham uma leitura de parcelas via `fin_*` quando existir |
| `ConciliadorExtrato`, `ExtratoBancarioController` | **Inalterados.** Conciliação continua sobre `fluxo.DataPagto/ValorPagto/CodBancoMov/DataConc` |
| `financeiroController` (baixa, baixaVarios, estorna, transferência) | **Inalterado na primeira etapa** (modo sombra); troca por serviço só em fase posterior, por empresa, atrás de chave |
| NF-e ABI (evento 112310) | Evento por vínculo: usa principal, correção, multa e juros em vez do `ValorPagto` total |
| CBS | `fin_pagar.documento` guarda a chave do documento para cruzar `cbs_itens` com o pagamento |

## 7. Riscos

| # | Risco | Mitigação |
|---|---|---|
| 1 | **Banco errado.** Esta proposta usa o `fluxo`; o `financeiro` do SisWerk (3308) é clone de outro sistema, sem as colunas de Werk | Fase 0 obrigatória: definir a base real |
| 2 | `fluxo` MyISAM: sem rollback e `lockForUpdate` sem efeito | Ordem de escrita da seção 5, `PENDENTE`, UPDATE condicional, conferência diária |
| 3 | Duas representações do mesmo valor (`com_recebiveis` e `valor_devido`) | Escrita só pelo serviço do dono, na mesma transação, e comparação diária. Alternativa: não guardar `valor_devido` para `COM_RECEBIVEL` e ler por junção (mais simples, porém a baixa deixa de ser autocontida) |
| 4 | Escritas do legado fora do serviço (cerca de 11 classes) alteram o `fluxo` sem passar por `fin_baixas` | Modo sombra: a conferência detecta linha paga sem vínculo. Telas legadas só mudam depois |
| 5 | Split legado troca o `N` e o `fluxo_n` guardado fica velho | `fin_*_parcelas.fluxo_n` atualizado dentro do serviço; histórico em `fluxo_n_antes/pago/residual` |
| 6 | Exclusão de linha do `fluxo` pelo legado (`financeiroController`, `previsaoController`) deixa vínculo órfão | A conferência lista; bloquear exclusão de linha referenciada na fase de troca das telas |
| 7 | `double` do `fluxo` × `decimal` novo | Comparar em centavos com tolerância 0,004, nunca `==` |
| 8 | Baixa de várias parcelas gera várias linhas e o extrato mostra **uma** linha | Linha consolidada opcional (`fluxo_n_movimento`) ou conciliação por soma; decisão 4 |
| 9 | MySQL 5.1 × 8.4: `CHECK` e datas `0000-00-00` | Sem `CHECK` obrigatório; validação no serviço; consultas com `sql_mode` tolerante só na conferência |
| 10 | Produção não consultada; os 194 grupos de títulos que parecem duplicados no `fluxo` podem ser parcelas legítimas | Relatório de triagem na fase 1, sem correção automática |
| 11 | 239 arquivos do SisWerk sem commit e cerca de 100 migrations sem registro na tabela `migrations` | Resolver antes de rodar qualquer migration nova (um `migrate` pode tentar recriar tudo) |

## 8. Plano de implantação (cada fase só começa com a anterior aprovada)

| Fase | Entrega | Escreve no `fluxo`? | Saída |
|---|---|---|---|
| 0 | Banco único definido (produção ou dump datado), commit da configuração atual, backup restaurável, registro das migrations já aplicadas | Não | Banco de teste igual ao real |
| 1 | **Somente leitura**: relatório de conferência (parcelas sem título, títulos sem parcela, duplicidades, saldos por banco) e triagem dos grupos duplicados | Não | Relatório bate com as telas |
| 2 | **Migration das seis tabelas** (+ `fin_eventos` se aprovada), idempotente, só em cópia | Não | Estrutura criada; nenhuma tabela legada alterada |
| 3 | `FinBaixaService`, `FinPermissao` e testes **em banco de teste isolado** (nunca no real: o `fluxo` não desfaz) | Só no banco de teste | Idempotência, parcial, vários vínculos e estorno provados |
| 4 | **Modo sombra**: rotina que registra em `fin_*` o que a baixa legada já fez | Não | Dois fechamentos sem divergência |
| 5 | Comercial V2 e cobrança passam a baixar por `FinBaixaService` (recebíveis primeiro) | Sim, pelo serviço | Casos reais conferidos lado a lado |
| 6 | Contas a Pagar: Suprimentos, Projetos, Terreno e notas de compra criam `fin_pagar*` | Sim | Origem preservada em todos |
| 7 | NF-e ABI por vínculo e ligação com CBS | Sim | Evento 112310 com decomposição |
| 8 | Telas legadas de baixa passam a usar o serviço, por empresa e atrás de chave de configuração | Sim | Desligar a chave devolve o comportamento antigo |

**Regras de segurança:** todas as fases são aditivas; nenhuma coluna do `fluxo` é alterada ou removida; nada é excluído; cada fase tem chave de desligamento; o `down()` das migrations é vazio (padrão do projeto), então o desfazer é **restaurar o backup da fase 0**.

## 9. Decisões que preciso de você antes de implementar

1. **Base de dados** (pré-requisito): qual banco recebe as tabelas e o código? Sem isso a fase 0 não fecha.
2. **`valor_devido` guardado** em `fin_receber_parcelas` (recomendado, com conferência) **ou** lido por junção em `com_recebiveis`?
3. **Sétima tabela** `fin_eventos` para auditoria: aprovada ou só as colunas de auditoria das seis?
4. **Baixa de várias parcelas**: uma linha do `fluxo` por parcela (como o legado, recomendado) ou também uma linha consolidada para o extrato?
5. **Acessórios (correção, juros, multa)** entram no valor de `ValorPagto` do `fluxo` (como hoje) e ficam separados só em `fin_baixas_vinculos`: confirma?
6. **Estorno de baixa parcial** com residual já pago: recusar (recomendado) ou permitir com ajuste manual?
7. **Escopo da primeira entrega**: só Receber (recebíveis do Comercial e carteira legada) ou Receber e Pagar juntos?
8. **Colunas `valor_correcao` e `valor_juros` no `fluxo`**: não criar (recomendado, mantém a regra de não alterar o legado) ou criar como no Werk?

## 10. Limites desta proposta
- Estrutura conferida por leitura de código e do banco local do SisWerk (3308). Nada foi executado em escrita.
- Os números sobre o `fluxo` (linhas, duplicidades, 9.525 pagamentos diferentes do valor) vêm da cópia do Werk (3306), não da produção.
- Não validei como a tela de cobrança do Comercial reage a `PARCIAL`; é trabalho da fase 5.
- Não desenhei telas, menu nem permissões; seguirão o padrão do Comercial (`ComPermissao`, seeders de menu).

---

# Financeiro SisWerk: diagnóstico da Fase 0 (19/12/2026)

**Escopo:** Fase 0 aprovada **só para diagnóstico e preparação**. Mantidas as seis tabelas `fin_receber`, `fin_receber_parcelas`, `fin_pagar`, `fin_pagar_parcelas`, `fin_baixas` e `fin_baixas_vinculos`. Ordem: **Contas a Receber primeiro, Contas a Pagar depois.** Foi só leitura (arquivos, `information_schema`, contagens). Não criei tabelas, não rodei migration, não alterei banco, conexão ou arquivo do projeto (só este .md). A produção (192.168.2.254) **não foi consultada**.

## 1. Base de desenvolvimento correta

### 1.1 O que existe hoje

| | `3308/financeiro` (**a que o SisWerk usa**) | `3308/werk_local` | `3306/financeiro` |
|---|---|---|---|
| Servidor | MySQL 8.4 | MySQL 8.4 | MySQL 5.1 |
| Tabelas (InnoDB / MyISAM) | 331 (317 / 14) | 278 (226 / 52) | 297 (245 / 52) |
| Tamanho | 109 MB | 60 MB | 64 MB |
| `fluxo` (linhas) | **4.310** | **92.027** | **92.028** |
| Última `DataPagto` no `fluxo` | 16/12 | 10/12 | 10/12 |
| Colunas `id_reserva`, `valor_correcao`, `valor_juros`, `nr_fatura`, `id_nfc`, `moeda_id` | **1 de 6** | 6 de 6 | 6 de 6 |
| `reservas` | 343, **InnoDB** | 343, MyISAM | 343, MyISAM |
| Tabelas `rec_*` (Werk) | 0 | 10 | 12 |
| Migrations registradas / arquivos pendentes | 76 / **89** | 120 / **10** | 121 / **11** |
| Módulos novos | **todos, incluindo os mais novos** (`cbs` 3, `nfeabi` 4, `nfse` 10, `exe` 25, `sup` 33, `com` 46) | até as versões do Werk (`nfse` 4, `exe` 17, `sup` 23, `com` 43) | idem `werk_local` |
| `.env` do SisWerk aponta para | **sim** (`3308`, central `werk_acesso`) | não | não |

**Em todas, o `fluxo` é MyISAM**, assim como `cli`, `bancos`, `ca` e `num`. Nas cópias do Werk também são MyISAM `nfc`, `nfc_itens`, `prod`, `cub`, `cotacao*`, `reservas*` e outras: **não dá FK para elas**, e isso importa para o Contas a Pagar (nota de compra).

### 1.2 Conclusão
- **`3308/financeiro` não serve como base da carteira real.** Tem 4.310 linhas no `fluxo` (a carteira do Werk tem 92 mil), e o `fluxo` não tem `id_reserva`, `valor_correcao`, `valor_juros`, `nr_fatura`, `moeda_id`. Ele é o **laboratório dos módulos novos** e guarda dados que **só existem nele**: 137 históricos de Estruturação, 108 de Terreno, 65 de Orçamento, 38 eventos de NFS-e recebidas, 11 eventos NF-e ABI, SINAPI e demais.
- **A carteira imobiliária real é a do Werk** (produção ou cópia). As cópias locais param em 10/12.
- **Recomendação para desenvolvimento: restaurar a cópia mais completa do Werk (`3306/financeiro`, 92.028 linhas, 6 de 6 colunas, `rec_*` mais atualizadas) em um banco novo e datado na instância 3308 (MySQL 8.4)**, e aplicar nele só as migrations pendentes do SisWerk. Motivos: é o dado mais recente disponível; a instância 3308 é o alvo (8.4); `werk_local` fica intacto como referência; e as 10 a 11 migrations pendentes são justamente as do SisWerk (NFS-e, CBS, NF-e ABI).
- **Quando houver autorização**, trocar a cópia por um dump da produção.
- **`3308/financeiro` não pode ser sobrescrito nem recriado**; antes de qualquer coisa, tirar dump dele.

### 1.3 O que precisaria mudar no projeto (não mudei)
- `config/database.php`: a conexão `financeiro` tem o **nome do banco fixo** (`'database' => 'financeiro'`), a porta vem de `DB_PORT`. Um banco com outro nome exige parametrizar o nome (variável de ambiente) ou criar nova conexão.
- A "base" é o **nome da conexão**: `BaseEmpresa::nome()` devolve `session('base')`, e `werk_acesso.bases` tem uma linha, `Werk → financeiro`. Trocar o banco implica `bases.php`/`werk_acesso.bases`, `nova_base.php`, `BasesSincronizadas` e `UserSeeder` (os mesmos arquivos que a alteração de 03/11 tocou).
- Isso fica para depois da aprovação, porque são mudanças de configuração.
- Alternativa que **não muda nenhum arquivo**: restaurar a cópia no `3308` com o nome `financeiro` apenas depois de salvar o atual, o que **substitui o laboratório** (descartada pelo risco).

### 1.4 Riscos específicos da base
| Risco | Detalhe |
|---|---|
| Datas `0000-00-00` | Dados do 5.1 restaurados no 8.4: comparar datas vazias deu erro 1525 nas minhas consultas. A importação precisa de `sql_mode` permissivo e as telas/serviços do Financeiro precisam ser testados no 8.4 |
| Charset | Conexão `financeiro` usa `utf8`/`utf8_unicode_ci` (3 bytes). Dado com 4 bytes (emoji) é perdido |
| Dado defasado | Cópia de 10/12; a produção tem correções de 15 e 16/12 (backups `storage/backup_*.json` do Werk). Qualquer homologação de baixa precisa de dump novo |
| Duas instâncias com a mesma senha de `root` | Um comando na porta errada atinge outro banco. Manter a porta no nome do script de restauração |
| Produção | `.env` do Werk versionado, com credencial no histórico do git. **Não usar**; pedir dump |

### 1.5 Preservação dos dados (plano, nada executado)
Os dumps abaixo **só leem** os bancos, mas gravam arquivo em disco, então precisam da sua aprovação. `mysqldump` existe para as duas versões (`C:\Program Files\MySQL\MySQL Server 8.4\bin` e `5.1\bin`), e o disco `D:` tem 206 GB livres.

| # | Dump | Motivo |
|---|---|---|
| 1 | `3308/financeiro` | **único** com os dados dos módulos novos (inclui NF-e ABI, CBS, NFS-e) |
| 2 | `3308/werk_acesso` | usuários, menu e permissões |
| 3 | `3308/werk_local` | referência do Werk já na 8.4 |
| 4 | `3306/financeiro` | origem da restauração |
| 5 | pasta `D:\MySql\Data84` | cópia física, com o servidor parado (opcional) |

Verificação: contagem de linhas de todas as tabelas antes e depois (script de leitura) e restauração de teste em banco descartável. **Backups existentes:** `backups\` do SisWerk (por etapa, o último de 14/11) e `D:\MySql\Conversao_InnoDB_20261114_*\antes_conversao.sql` (14/11). Nada é recente.

## 2. Planejamento das migrations

### 2.1 Situação
- 105 arquivos em `database/migrations` e mais 12 em `database/migrations/acesso` (central).
- **O `DEPLOY.md` (seção 3.5) já manda não rodar `php artisan migrate` puro**: `acesso` vai para `--database=mysql`, as operacionais para a base da empresa.
- Os registros **não batem** com os arquivos:

| Base | Registradas | Arquivos sem registro | Registros sem arquivo |
|---|---|---|---|
| `3308/financeiro` | 76 | **89** (61 com guarda, **28 sem guarda**) | 60 |
| `3308/werk_acesso` | 56 | 60 (são as operacionais: esperado, não pertencem à central) | 11 |
| `3308/werk_local` | 120 | **10** | 25 |
| `3306/financeiro` | 121 | **11** | 27 |

### 2.2 O que isso significa
- **`3308/financeiro` (usada hoje):** as tabelas existem, mas 89 migrations não estão registradas. Um `migrate` ali tentaria rodar todas. **As 28 sem guarda incluem `2023_10_05_142314_add_reserva_id_fluxo` e `2024_08_16_202813_add_fatura_fluxo`, que fariam `ALTER TABLE fluxo` (adicionam `id_reserva` e `nr_fatura`) e várias criações de tabelas de compras e reservas.** Isso **alteraria a tabela legada**, contra a regra do projeto. Nunca rodar `migrate` sem `--path`.
- **Cópias do Werk:** só as migrations novas do SisWerk estão pendentes (10 em `werk_local`; 11 em `3306`, incluindo `add_dados_nota_imoveis`): `nfse_municipios`, `producao_liberada_nfse`, `cbs_apuracao`, `nfse_recebidas` (2), `nfeabi` (5). **Nenhuma delas toca `fluxo`.** Esse é o motivo principal da recomendação de base.
- **Registros do Werk sem arquivo no SisWerk** (25 em `werk_local`): `rec_*` (7 arquivos de 07/12), `permutas`, `pedido`, `solicitacao_compras`, `tipo_pagamento`, `menu`, `documento_modelo`, `reservas_desfazer_venda_auditorias` etc. Existem **duas séries paralelas** de nomes (SisWerk de setembro e outubro; Werk de 20 a 22/10). Ambas estão registradas no Werk: **não copiar** as do Werk e **não renomear** nada.
- **Nenhuma `rec_*` do Werk está nos arquivos do SisWerk**, confirmando que o SisWerk não duplicou os recebíveis.

### 2.3 Regras para a migration do Financeiro
1. **Um arquivo só (ou um por etapa)**, datado depois de `2026_12_24_130000` (por exemplo `2026_12_26_100000_create_fin_receber_tables`), no padrão do projeto: laço em `config('database.connections')`, cria só se `emp_empreendimentos` existe e a tabela não existe, `InnoDB`, `report($e)` em falha, `down()` vazio.
2. **Executar sempre com `--path=database/migrations/<arquivo>` e `--database=<base>`**, nunca `migrate` puro.
3. **FK só para InnoDB**: `emp_empreendimentos`, `com_contratos`, `com_recebiveis`, `sup_contrato_parcelas`, `int_fluxo_lancamentos`. **Sem FK** para `fluxo`, `cli`, `bancos`, `ca`, `nfc`, `reservas` (MyISAM): ponteiro simples com índice e conferência por rotina.
4. **Checagem prévia de tipo**: `fluxo.N` é `int unsigned`; `cli.Cod`, `bancos.Cod`, `CodBancoMov`, `CodCa`, `Desp` são `int` com sinal.
5. **Sem tocar `fluxo`**: nenhuma coluna nova. `valor_correcao` e `valor_juros` ficam em `fin_baixas_vinculos`.
6. **Registro das migrations atrasadas** (normalização do que já existe): **só na cópia de desenvolvimento**, depois de conferir cada arquivo contra a existência das tabelas e colunas. Na base real, tratado em separado e com backup.
7. **Teste da migration** primeiro em banco descartável restaurado do dump, depois na cópia de desenvolvimento.

## 3. Integração com `com_recebiveis` e `fluxo`

### 3.1 Fluxo atual (verificado no código)
| Passo | Onde | O que faz |
|---|---|---|
| Gerar | `ComRecebivelService::gerar` (linhas 17 a 47) | Para cada parcela do contrato: chave `C{contrato}-{ordem}`; se existe em `com_recebiveis`, pula; senão `FluxoPonte::lancar('COM_RECEBIVEL', chave, título, $desfazer)` cria a linha no `fluxo` e grava `com_recebiveis.fluxo_n`. Parcela de **permuta** não gera título |
| Conferir | `ComRecebivelService::conferir` | Compara `fluxo.Valor` com `valor_original` (tolerância 0,004) e aponta título sumido ou divergente |
| Receber | `ComCarteiraService::sincronizar` (linhas 15 a 35) | **Puxa**: lê as linhas do `fluxo` com `DataPagto` (`FluxoPonte::baixados`) e marca o recebível `RECEBIDA`, com `valor_recebido = ValorPagto` (ou `valor_original` se zero) |
| Escrever no `fluxo` | `FluxoPonte::atualizar` | **Só** `Valor`, `ValorVenc`, `Doc`, `Obs`, `CodCa` (constante `ALTERAVEIS`) |
| Baixar | `financeiroController::baixa`, `baixaVarios`, `baixaPorCub`; `LiquidacaoService` (boleto) | Gravam `DataPagto/ValorPagto/CodBancoMov` direto no `fluxo` |

### 3.2 O que isso exige
1. **`FluxoPonte` não consegue baixar.** `ALTERAVEIS` exclui `DataPagto`, `ValorPagto`, `CodBancoMov` e `DataConc`. A baixa pelo serviço novo precisa de **métodos novos e estreitos** na própria ponte (por exemplo registrar baixa, dividir em saldo residual, reabrir), cada um com o mesmo padrão: razão em `int_fluxo_lancamentos`, estado "antes" e compensação. **Não** alargar `ALTERAVEIS`.
2. **A carteira já tem uma falha latente com o split legado** (por leitura, não executei): se uma baixa parcial for feita pela tela legada em um título ligado a `com_recebiveis`, o `fluxo` fica com a linha paga (valor reduzido ao pago) e uma **linha nova de saldo sem vínculo**; `sincronizar` então marca o recebível `RECEBIDA`, e o saldo vira linha órfã. Hoje não há efeito nos dados (`com_contratos` e `com_recebiveis` têm 0 linhas), mas surge assim que o Comercial V2 for usado. É o principal argumento para a fase de **modo sombra** antes de ligar os módulos.
3. **`com_recebiveis` não tem estado `PARCIAL`** (`config/comercial.php`: ABERTA, RECEBIDA, RECEBIDA_NA_RESERVA, NAO_FINANCEIRA, RECEBIDA_PERMUTA, SUBSTITUIDA). `valor_recebido` hoje é o **valor pago**, que pode incluir juros; em `carteira()` o total "recebido" soma isso para todas as parcelas.
4. **Mapeamento de campos (Receber):**

| Campo novo | Origem ou destino |
|---|---|
| `fin_receber.contrato_id` / `emp_id` | `com_contratos.id` / `emp_id` |
| `fin_receber_parcelas.recebivel_id` (único) | `com_recebiveis.id` |
| `fin_receber_parcelas.valor_devido` | `com_recebiveis.valor_original` (reajuste e renegociação alteram o recebível, que atualiza este campo na mesma transação) |
| `fin_receber_parcelas.fluxo_n` (único) | `com_recebiveis.fluxo_n` (hoje); passa a seguir a linha **aberta** após split |
| `fin_baixas.banco_cod` | `fluxo.CodBancoMov` |
| `fin_baixas.data_baixa` | `fluxo.DataPagto` (respeita `num.DataFechamento`) |
| `fin_baixas_vinculos.fluxo_n_pago` | linha do `fluxo` que ficou paga |
| `fin_baixas_vinculos.fluxo_n_residual` | linha criada com o saldo, via `FluxoPonte::lancar` com chave `{parcela}:R{seq}` |
| `com_recebiveis.valor_recebido` / `situacao` | continua sendo gravado pelo Comercial, **derivado** de `fin_receber_parcelas`; `sincronizar` passa a ler os vínculos e a aceitar `PARCIAL` |

5. **Carteira legada** (reservas sem contrato): título é só a linha do `fluxo` (`id_reserva`, `Tipo = CRÉDITO`). `fin_receber_parcelas` com `origem_tipo = FLUXO_LEGADO` nasce **sob demanda**, sem carga em massa. `NfeAbiService` e `VinculoMoedaUnidade` já consultam `fluxo.id_reserva`, que só existe nas cópias do Werk: reforça a escolha de base.

## 4. Baixas parciais, estornos e compensação no `fluxo` MyISAM

### 4.1 Cenários verificados por leitura
| Cenário | Legado hoje | Desenho proposto | Situação |
|---|---|---|---|
| Baixa total | `UPDATE` nas colunas de baixa | Mesmo `UPDATE`, **condicional** (`WHERE N=? AND ValorPagto IS NULL`, exigindo 1 linha afetada, como o `LiquidacaoService` já faz) | validado no código |
| Baixa parcial | A linha original passa a valer o pago (`Valor`, `ValorVenc`) e `replicate()` cria a linha do saldo. **Duas gravações sem transação** (`baixa()`, linhas 388 a 495): se falhar entre elas, a linha paga fica com valor reduzido e **o saldo some** | Mesmo resultado no `fluxo`, mas com a intenção registrada antes e o saldo criado pela `FluxoPonte` (razão + compensação) | desenho coerente; **não testado** |
| Baixa por CUB | `DB::transaction` com `lockForUpdate` **sobre MyISAM**: não protege nem desfaz | Nenhuma mudança na fase 3 | risco já existente |
| Baixa de várias | `baixaVarios` (linha 967): cada linha vira paga e nasce uma **linha-fatura** nova com o total, sem vínculo gravado | `fin_baixas` + N vínculos | rastreabilidade nova |
| Estorno | `estorna` (linha 359): só limpa `DataPagto/ValorPagto/CodBancoMov/DataConc`; **não reúne** as duas linhas do split; respeita `DataFechamento`; só `Log::info` | Estorno como nova baixa de estorno; reúne o split **somente** se o residual está aberto e intacto (`FluxoPonte::atualizar` já altera `Valor/ValorVenc`; `excluir` já só apaga título não pago e guarda o "antes"); caso contrário recusa | viável com a ponte atual **mais** um método para limpar a baixa |
| Conciliação | `DataConc` só pelo `ExtratoBancarioController::conciliar` | Inalterada | validado |

### 4.2 Compensação (`tx()` em `TerrenoBase`) — o que a leitura mostra
- `tx()` abre transação InnoDB; em erro faz `rollBack` e roda, **em ordem inversa**, os `$desfazer` registrados. **Qualquer falha dentro de um `$desfazer` é descartada sem registro** (`catch (\Throwable $ignorar)`). Para baixa financeira isso é inaceitável: uma compensação que falhou precisa **deixar rastro** e marcar a baixa para revisão.
- `lockForUpdate` sobre `fluxo` **não faz nada** (MyISAM). A única serialização real é o `lockForUpdate` nas tabelas InnoDB (`int_fluxo_lancamentos`, e as novas `fin_receber_parcelas`). Duas baixas **de origens diferentes** na mesma linha só são detectadas pelo `UPDATE` condicional e pela conferência.
- **Correção ao desenho que apresentei antes (seção 5 da proposta das seis tabelas):** gravar o `PENDENTE` **dentro** da transação **não protege contra queda do processo**, porque o MySQL desfaz o `PENDENTE` junto, mas o `fluxo` (MyISAM) já foi alterado, e o rastro some. **O correto é uma intenção gravada e confirmada antes** de tocar o `fluxo` (`INSERT` em autocommit, antes do `beginTransaction`), ainda sem efeito financeiro. Na sequência: transação, alteração do `fluxo`, vínculos, atualização das parcelas, `ATIVA`. A intenção `PENDENTE` que sobrar é a lista de conferência após uma queda. Se a mesma `chave` voltar a ser enviada, o serviço **retoma** (confere o `fluxo` e completa) em vez de repetir.
- A mesma fragilidade existe hoje em `int_fluxo_lancamentos` (a linha do razão entra na mesma transação do título). Não é urgente, mas vale registrar.

### 4.3 Compensação por passo (a validar nos testes da fase 3)
| Passo no `fluxo` | Desfazer | Informação guardada antes |
|---|---|---|
| Marcar a linha como paga | Restaurar `DataPagto/ValorPagto/CodBancoMov` anteriores | valores anteriores em `fin_baixas.payload` e no razão |
| Dividir (reduzir `Valor` da original e criar residual) | Restaurar `Valor/ValorVenc` e apagar o residual pelo `N` | `fluxo_n_antes`, `valor_fluxo_antes`, `fluxo_n_residual` |
| Reunir no estorno (apagar residual) | Reinserir a linha com o mesmo `N` (a `excluir` já faz isso) | linha completa no razão |
| Limpar a baixa no estorno | Restaurar os quatro campos | valores anteriores no vínculo |

Testes **só em banco descartável** (nunca no real: o `fluxo` não desfaz).

## 5. Auditoria existente a reaproveitar

| Existente | Estrutura | Uso proposto |
|---|---|---|
| `com_historicos` (`ComBase::registrar`) | `emp_id` **NOT NULL**, `entidade`, `entidade_id`, `acao`, `origem`, `dados_anteriores/novos` (JSON), `justificativa`, `usuario_id`, `usuario`, `ip` | **Receber** com empreendimento: `entidade = FIN_BAIXA / FIN_PARCELA`. Mesmo método, mesmo formato, mesmas telas de histórico |
| `emp_`, `orc_`, `prj_`, `terreno_`, `sup_`, `exe_historicos` | mesma forma | **Pagar**: cada origem registra no histórico do seu módulo (Suprimentos em `sup_historicos`, Projetos em `prj_historicos`, Terreno em `terreno_historicos`) |
| `int_fluxo_lancamentos` | razão: chave, origem, operação, `fluxo_n`, `hash_payload`, `payload`, `antes`, usuário | Toda alteração do `fluxo` pela ponte (incluindo as baixas) com origem `FIN_BAIXA`. É a auditoria do lado MyISAM |
| `fin_baixas.payload` / `hash_payload` | (proposto) | Conteúdo pedido, para detectar reenvio diferente |
| `cobranca_eventos`, `nfeabi_eventos` | requisição/resposta, `sequencia` | Ficam como estão; a baixa por boleto guarda a chave de `cobranca_retornos` |
| `fluxo_vinculo_moeda_auditorias` | auditoria de vínculo de moeda no `fluxo` | Mesmo padrão para ligações de `fluxo` |
| `Log::info('Estorno de baixa')` (legado) | arquivo | Mantido; não é auditoria |

**Lacuna:** `com_historicos.emp_id` é obrigatório, e **a carteira legada e as baixas manuais podem não ter empreendimento**. Não verifiquei quantas reservas/linhas do `fluxo` ficam sem `emp_id`. Opções (decidir na fase 2, depois de medir):
1. Exigir empreendimento em `fin_receber` (mapa por `com_leg_vinculos`) e usar `com_historicos`.
2. Aceitar a lacuna na carteira legada e registrar só em `int_fluxo_lancamentos` + `fin_baixas.payload`.
3. Criar uma sétima tabela de auditoria (`fin_historicos`, igual a `com_historicos` com `emp_id` opcional), seguindo o padrão de cada módulo ter a sua. **Só se a medição mostrar que a lacuna é relevante.**

Sem nova tabela de auditoria por enquanto: as seis ficam como aprovado.

## 6. Plano de implementação (Receber, depois Pagar)

| Etapa | Escopo | Escreve? | Condição para avançar |
|---|---|---|---|
| **F0.1** | Aprovar dumps e restauração em banco novo e datado (seção 1.5) | só arquivo em disco e banco novo | contagens iguais origem × restaurado |
| **F0.2** | Aprovar a mudança de configuração para o novo banco (seção 1.3) e commitar o estado atual do SisWerk (239 arquivos) | arquivos do projeto | `git status` limpo |
| **F0.3** | Normalizar o registro de migrations **só na cópia de desenvolvimento**; aplicar as 10 a 11 pendentes do SisWerk com `--path` | só a cópia | `migrate:status` sem pendências |
| **F1** | Relatórios de leitura: duplicidades do `fluxo` (194 grupos, 10 por reserva, a triar), títulos sem parcela, saldos por banco, linhas pagas ainda sem `fin_baixas`, quantidade de reservas sem empreendimento | não | relatório confere com as telas |
| **F2** | Migration das seis tabelas, só em banco descartável e depois na cópia | só cópia | estrutura criada sem tocar tabela legada |
| **F3 (Receber)** | `FinBaixaService` e métodos novos na `FluxoPonte`; `PARCIAL` em `com_recebiveis`; testes de total, parcial, vários vínculos, repetição, estorno e queda no meio, **em banco descartável** | só descartável | todos os cenários da seção 4 provados |
| **F4 (Receber)** | **Modo sombra**: registrar em `fin_*` o que a baixa legada fez, sem mudar telas | só `fin_*` | dois fechamentos sem divergência |
| **F5 (Receber)** | Comercial V2 e cobrança (`LiquidacaoService`) baixam pelo serviço; renegociação por saldo; NF-e ABI por vínculo | sim | casos reais conferidos lado a lado |
| **F6 (Pagar)** | `fin_pagar*` a partir de `sup_contrato_parcelas`, `prj_contrato_etapas`, `terreno_pagamentos` e notas de compra; `documento` com a chave do documento fiscal para cruzar com CBS | sim | origem preservada nas quatro fontes |
| **F7** | Telas legadas de baixa passam a usar o serviço, por empresa e atrás de chave | sim | desligar a chave devolve o comportamento antigo |

## 7. Riscos consolidados

| # | Risco | Gravidade | Tratamento |
|---|---|---|---|
| 1 | `migrate` sem `--path` na base atual altera `fluxo` (28 migrations sem guarda) | **Alta** | Nunca rodar sem `--path`; normalizar registro só na cópia |
| 2 | Banco de trabalho (`3308/financeiro`) não é a carteira real e é o único com dados dos módulos novos | **Alta** | Dump antes de tudo; base de desenvolvimento nova |
| 3 | `PENDENTE` dentro da transação não sobrevive a queda do processo | **Alta** | Intenção confirmada antes de tocar o `fluxo` (seção 4.2) |
| 4 | Compensação que falha é descartada sem registro (`tx()`) | **Alta** | Registrar falha, manter a baixa em revisão, nunca silenciar |
| 5 | Split legado sem vínculo com `com_recebiveis` (saldo órfão e recebível `RECEBIDA` por engano) | Média hoje (0 contratos), **Alta** quando o Comercial V2 entrar | Modo sombra e `PARCIAL`; bloquear baixa parcial legada em título ligado |
| 6 | `FluxoPonte` não grava baixa | Média | Métodos novos e estreitos; não ampliar `ALTERAVEIS` |
| 7 | MyISAM: sem rollback, `lockForUpdate` sem efeito, sem FK | Média | `UPDATE` condicional, serialização pelas tabelas InnoDB, conferência |
| 8 | MySQL 5.1 × 8.4: datas `0000-00-00`, `sql_mode`, charset `utf8` | Média | Importar com modo permissivo e testar telas no 8.4 |
| 9 | Dado defasado (cópia de 10/12; correções de 15 e 16/12 na produção) | Média | Dump novo antes de homologar baixa |
| 10 | Lacuna de auditoria na carteira sem empreendimento | Baixa a média | Medir na F1; decidir na F2 |
| 11 | 239 arquivos sem commit | Média | Commitar antes de mexer em configuração |
| 12 | Duplicidades do `fluxo` (194 grupos) podem ser parcelas legítimas | Baixa | Triagem sem correção automática |

## 8. O que preciso que você aprove (nada foi feito)
1. **Dumps** (seção 1.5): quais, e onde guardar.
2. **Restaurar a cópia `3306/financeiro` em banco novo e datado na instância 3308** (e o nome dele).
3. **Mudar a configuração** (`config/database.php` e a lista de bases) para apontar para esse banco, ou preferir outra forma.
4. **Commitar** o estado atual do SisWerk antes da configuração.
5. **Normalizar o registro das migrations** só na cópia de desenvolvimento.
6. **Autorizar a consulta ou o dump da produção** quando quiser trocar a cópia.
7. Confirmar que **Receber vem primeiro** e que `fin_historicos` fica adiada até medirmos a lacuna.

## 9. Limites
- Só leitura. Não executei baixa, estorno, migration nem teste; a validação dos cenários é por leitura de código.
- Produção não consultada; contagens e datas vêm das três cópias locais.
- Não medi quantas reservas e linhas do `fluxo` não têm empreendimento.
- Não li todas as gravações no `fluxo`, apenas baixa, baixa por CUB, baixa em lote, estorno, transferência, conciliação, `LiquidacaoService`, `FluxoPonte` e os serviços do Comercial.
- Não verifiquei os conteúdos dos 28 arquivos de migration sem guarda além dos nomes e de dois que alteram `fluxo`.

---

# Dump da produção do Werk (19/12/2026)

Autorizado pelo usuário em chat. Conexão **somente leitura** a `192.168.2.254:3306`, banco `financeiro`, com as credenciais do `.env` do Werk (não reproduzidas aqui). Nada foi restaurado, migrado ou alterado em nenhum banco.

| Item | Valor |
|---|---|
| Arquivo | `backups\fase0_dumps_20261219\financeiro_PRODUCAO_192.168.2.254_mysql5.5.35_20261219.sql` (pasta ignorada pelo git, fora de commit) |
| Tamanho | 147.151.692 bytes (cerca de 140 MB) |
| SHA-256 | `f8657aa7faa354087ed6f8b30ac885ff8ef46b6660ee4e336c27b9e1bdfe51eb` (conferido com `sha256sum -c`: OK; arquivo `.sha256` ao lado) |
| Origem | MySQL **5.5.35**, `financeiro`, gerado com `mysqldump` 5.1.50 |
| Opções | `--single-transaction --skip-lock-tables` (sem travar a produção), `--skip-extended-insert --complete-insert --hex-blob --triggers --add-drop-table`, charset `utf8` |
| Contagem prévia | `contagem_antes_PRODUCAO_192.168.2.254_financeiro.json` (SHA-256 `3bf5d805b39375de8d773f81a3658cac3a9c80ea0a8bf43663d1c85d0c33382f`) |

**Validações:** 286 tabelas na origem e 286 `CREATE TABLE` no dump (0 faltando, 0 extras); 254.555 linhas na origem e 254.555 `INSERT` no dump, **0 tabelas com diferença**; mensagem "Dump completed" presente; `mysqldump` terminou com código 0 e sem avisos. Contagem de `fluxo` (92.461), `rec_parcelas` (5.922), `reservas` (343) e `cli` (2.276) igual antes e depois do dump.

**A produção em números:** 286 tabelas (234 InnoDB, 52 MyISAM), 62 MB; `fluxo` com **92.461** linhas e as 6 colunas (`id_reserva`, `valor_correcao`, `valor_juros`, `nr_fatura`, `id_nfc`, `moeda_id`); 127 migrations registradas; `rec_parcelas` 5.922 (as cópias locais tinham 625 e 3.391). A última `DataPagto` no `fluxo` é **05/01/2027**, posterior à data de hoje: precisa de conferência (lançamento futuro ou data errada).

**Limites do dump:**
- Não inclui **rotinas nem eventos**: o usuário não tem permissão para `SHOW EVENTS` e a tabela `mysql.proc` do servidor não pôde ser lida (erro 1548, provável falta de `mysql_upgrade`). Não há triggers nem views no banco. Se existirem funções ou procedures, ficaram de fora.
- Sem trava, as tabelas MyISAM (`fluxo` inclusive) não têm consistência entre si garantida; a contagem antes e depois bateu, mas é um retrato aproximado.
- Cerca de 106 mil linhas do arquivo contêm `0000-00-00`: a restauração no MySQL 8.4 exige `sql_mode` permissivo.
- O arquivo contém dados reais de clientes: não commitar, não copiar para fora da máquina sem decisão.

**Dumps locais (3306 e 3308):** a primeira tentativa falhou por opção incompatível (`--single-transaction` com `--lock-all-tables`) e **não gerou dump**. Ficaram 2 arquivos `.sql` de 0 byte e `contagem_antes_*.json` dos dois bancos locais. O dump do `3308/financeiro`, que guarda dados dos módulos novos que só existem nele, **continua pendente**.

## Restauração da produção em banco novo (19/12/2026)

Aprovada pelo usuário em chat. **Banco criado: `werk_prod_20261219`** (MySQL 8.4.13, porta 3308, `utf8`/`utf8_unicode_ci`), a partir de `financeiro_PRODUCAO_192.168.2.254_mysql5.5.35_20261219.sql` (SHA-256 `f8657aa7…e51eb`). O banco não existia antes; nenhum banco existente foi tocado. Sem mudança de conexão, de arquivo do projeto ou de migration.

- **Como:** `mysql` 8.4 com `sql_mode=''` (por causa de `0000-00-00`), `autocommit` desligado durante a carga e `COMMIT` no fim. Saída de erro vazia, código de saída 0.
- **Resultado:** 286 tabelas restauradas (0 faltando, 0 extras); 254.555 linhas (as mesmas da origem); **0 tabelas com contagem ou engine diferente** da produção (`fluxo` 92.461, MyISAM; 127 migrations).
- **Banco antigo intacto:** `3308/financeiro` com as mesmas contagens de antes (arquivos `contagem_antes_` e `contagem_depois_3308_financeiro.json`).
- **Limite:** a contagem por tabela prova que as linhas chegaram, mas não compara o conteúdo campo a campo. Rotinas e eventos não existem no dump (ver seção anterior).
- **Próximo passo, sem fazer:** o SisWerk **não** aponta para esse banco; usar `werk_prod_20261219` exige a mudança de configuração da seção 1.3 da Fase 0 e a aplicação das migrations pendentes só nele, com aprovação.

## SisWerk apontado para a cópia da produção e migrations aplicadas (19/12/2026)

Aprovado pelo usuário em chat ("Sim, apontar e migrar").

**Configuração (as duas únicas mudanças):**
1. `config/database.php`, conexão `financeiro`: `'database' => env('DB_DATABASE_FINANCEIRO', 'financeiro')` (antes fixo em `financeiro`). Sem a variável, o comportamento é o antigo.
2. `.env` (ignorado pelo git): linha `DB_DATABASE_FINANCEIRO=werk_prod_20261219`. **Para voltar ao banco antigo basta remover essa linha e rodar `php artisan config:clear`.** Cópia do `.env` anterior em `backups\fase0_dumps_20261219\env_antes_20261219.bak` (contém a senha: não sair da máquina).

O nome da conexão e da base continua `financeiro` (`werk_acesso.bases`, sessão, usuários e permissões não mudaram). Confirmado por `artisan tinker`: a conexão `financeiro` abre `werk_prod_20261219` na porta 3308 e lê 92.461 linhas do `fluxo`.

**Migrations (somente na base nova, uma a uma, com `--database=financeiro --path=<arquivo> --force`):** 9 aplicadas, sem erro, e `pendentes = 0` ao final (127 → 136 registradas; 286 → 296 tabelas):
`2026_11_26_110000_nfse_municipios_e_correcoes` (5.570 municípios carregados), `2026_12_18_100000_add_producao_liberada_nfse_configuracoes`, `2026_12_19_100000_create_cbs_apuracao_tables`, `2026_12_20_100000_create_nfse_recebidas_tables`, `2026_12_21_100000_add_id_nfc_nfse_recebidas`, `2026_12_24_100000_create_nfeabi_eventos`, `2026_12_24_110000_nfeabi_eventos_pagamento`, `2026_12_24_120000_ca_nfeabi_regime` (adiciona `ca.nfeabi_regime`, **a única alteração em tabela legada**), `2026_12_24_130000_create_nfeabi_regimes` (3 linhas).

**Conferido depois:** `fluxo` com as mesmas 92.461 linhas; `3308/financeiro` com 76 migrations e **sem** `ca.nfeabi_regime` (intacto, mesmas contagens de antes); `werk_acesso` com 56 migrations e 19 tabelas (intacto). Nenhuma `fin_*` foi criada.

**Atenção:**
- As tabelas CBS, NFS-e recebidas e NF-e ABI estão **vazias** na base nova; os dados que existiam no `3308/financeiro` (11 eventos NF-e ABI, 38 de NFS-e recebidas, CBS) não vieram. Eles continuam lá, e o dump do `3308/financeiro` segue pendente.
- A base é **uma cópia da produção de hoje 09:43**: tudo que for gravado nela a partir de agora não volta para a produção.
- Não testei as telas do SisWerk nesta base; só a conexão e a contagem.

---

# Validação das telas e rotas na base `werk_prod_20261219` (19/12/2026)

Somente leitura, aprovada pelo usuário. Nenhum dado gravado, nenhuma migration, nenhuma conexão alterada, bancos anteriores preservados.

## Como foi validado
- **Rotas:** `artisan route:list` (785 rotas) cruzado com `werk_acesso.menu`, controladores e métodos.
- **Esquema:** tabelas e colunas usadas pelo código e pelas migrations, comparadas com o laboratório `3308/financeiro` (esquema completo do SisWerk); 264 relações de FK verificadas por busca de órfãos.
- **Telas:** 95 telas (GET sem parâmetro, dos módulos pedidos mais Cadastros, Compras, NFS-e, NF-e ABI, CBS e Cobrança) abertas **em memória** no kernel do Laravel, como o usuário 1 (administrador), com sessão em memória e `SET SESSION transaction_read_only=1` nas duas conexões. A trava foi **provada** (um `UPDATE` sem efeito foi recusado com erro 1792). O ouvinte de SQL registrou **0 comandos que não fossem consulta**.
- **Sem gravação, conferido:** contagem de linhas por tabela antes e depois, em `werk_prod_20261219`, `werk_acesso` e `3308/financeiro`: **0 diferenças**. Só cresceu o `storage/logs/laravel.log` (arquivo).
- **Correção de método:** a primeira passada deu "Undefined variable $menu" em quase tudo. Era artefato do teste: o `AppServiceProvider` só registra o compositor do menu fora do console. Refiz simulando o modo web; os números abaixo são da segunda passada.

## Resultado das telas (usuário 1)
| Módulo | Telas | OK (200) | Observação |
|---|---|---|---|
| Terreno | 4 | 4 | |
| Empreendimentos | 3 | 3 | |
| Projetos e Licenças | 11 | 10 | 1 erro, ver P3 |
| Orçamento e SINAPI | 6 | 6 | |
| Comercial | 6 | 6 | |
| Suprimentos | 3 | 3 | |
| Execução | 3 | 3 | |
| Financeiro | 10 | 9 | 1 erro, ver P3 |
| Cadastros, Compras, NFS-e, NF-e ABI, CBS, Cobrança | 49 | 45 | 2 redirecionamentos, 1 rota 404, 1 exigência de empreendimento |

**Atenção:** "200" significa que a tela de abertura renderiza. **Não prova** que as telas internas funcionam: as que dependem de `{empreendimento}` ou de dados não puderam ser abertas, porque a base nova **não tem nenhum empreendimento** (ver P1).

## Problemas encontrados

### P0 — Esquema incompleto: o `migrate` informa "0 pendentes", mas faltam tabelas, colunas e FKs
A base nova tem 27 migrations dos módulos (lote 21) **registradas como aplicadas**, e **não foram aplicadas**. Comparado ao laboratório:
- **28 tabelas ausentes:** `com_comissao_beneficiarios`, `com_comissao_pagamentos`, `com_relatorio_execucoes`, `exe_alteracoes`, `exe_avancos`, `exe_avanco_itens`, `exe_fotos`, `exe_impedimentos`, `exe_reprogramacoes`, `exe_reprogramacao_itens`, `exe_relatorio_execucoes`, `orc_eap_local`, `orc_eap_lotes`, `orc_eap_modelos`, `orc_eap_modelo_itens`, `orc_quant_importacoes`, `orc_sinapi_familias`, `sup_fornecedores`, `sup_forn_documentos`, `sup_forn_avaliacoes`, `sup_notas`, `sup_nota_itens`, `sup_nota_parcelas`, `sup_recebimentos`, `sup_recebimento_itens`, `sup_retencoes`, `sup_relatorio_execucoes`, `nfse_certificados`.
- **15 tabelas com colunas ausentes**, entre elas as que o Financeiro novo usa: `com_recebiveis` (`reneg_id`, `substituido_por`, `data_baixa`), `sup_contrato_parcelas` (`chave`, `situacao`, `liberada_em`, `liberada_por`, `condicao_cumprida`, `retencao_valor`, `valor_liquido`, `fluxo_n`, `pago_em`, `valor_pago`), `com_comissoes` (`base_original`, `versao`, `recalculada_em`), `orc_eap`, `orc_quantitativos`, `sup_pedidos`, `sup_pedido_itens`, `sup_solicitacoes`, `sup_solicitacao_itens`, `exe_atividades`, `exe_linhas_base`, `emp_projetos` (`ordem`), `nfse_configuracoes`, `nfse_notas`, `nfse_servicos`.
- **FKs:** 267 na base nova contra 318 no laboratório (56 constraints ausentes, as das tabelas e colunas acima).
- **Nenhum tipo de coluna difere** nas tabelas comuns.
- **Impacto:** `ComRenegociacaoService`, `ComCarteiraService`, `SupFinanceiroService` (liberação e retenção de parcelas), Recebimento e Notas de Suprimentos, Execução (avanços, fotos, impedimentos, reprogramação), EAP e quantitativos do Orçamento e comissões do Comercial **vão falhar ao usarem essas tabelas ou colunas**. A tela de abertura não consulta tudo isso, por isso abre.
- **Causa (verificada em parte):** os registros estão em `migrations` (lote 21), mas os arquivos **não existem no projeto Werk** (`D:\web\werk\database\migrations`: 53 arquivos, nenhum desses). O que **não sei** é como os registros foram parar lá (cópia da tabela `migrations` de outra base, execução interrompida ou `INSERT` manual).
- **Correção possível, sem executar:** os arquivos envolvidos têm guarda (`hasTable`/`hasColumn`); reaplicar as migrations afetadas **ignorando o registro**, primeiro em cópia descartável, comparando depois com o laboratório. Alternativas: apagar só esses registros de `migrations` e rodar cada arquivo com `--path`, ou clonar o esquema do laboratório. **Decisão sua.**
- **Efeito no plano do Financeiro:** a Fase 1 e as tabelas `fin_*` dependem de `com_recebiveis.reneg_id` e de `sup_contrato_parcelas.fluxo_n`. Precisa ser resolvido antes.

### P1 — Base nova sem dados dos módulos e sem permissões
| Tabela | Laboratório | Base nova |
|---|---|---|
| `emp_empreendimentos` | 1 | **0** |
| `orc_orcamentos` | 1 | **0** |
| `terreno_oportunidades` | 2 | 1 |
| `emp_permissoes` / `prj_permissoes` / `orc_permissoes` / `com_permissoes` / `sup_permissoes` | 7 / 10 / 12 / 35 / 5 | **0 / 0 / 0 / 0 / 0** |
| `terreno_permissoes` | 15 | 15 |

- Só o usuário 1 (`EMP_ADMINS=1`) tem acesso às ações dos módulos. **Os outros 5 usuários** têm de 42 a 44 itens de menu, mas **nenhuma permissão por ação** nos módulos (por leitura de `ComPermissao`: administrador ou linha em `*_permissoes`). Não exercitei um usuário comum.
- Sem empreendimento, não dá para validar as telas internas de Empreendimentos, Projetos, Orçamento, SINAPI, Comercial, Suprimentos e Execução. **Isso fica pendente**: exige carregar dados de teste ou copiar do laboratório (gravação, fora desta etapa).

### P2 — Rotas e telas com defeito (as 6 primeiras **também existem no Werk**: dívida antiga, não causada pela base)
| Rota | Problema |
|---|---|
| `GET financeiro/controleRecebimento` e `POST financeiro/controleRecebimentoDados` | Método inexistente em `financeiroController` (erro 500 ao abrir) |
| `DELETE menu/destroy/{menu}` | `menuController@destroy` não existe |
| `POST nfc/verificaCnpj` | `NfcController@verificaCnpj` não existe |
| `GET usuario/edit/{usuario}` | `usuarioController@formEdit` não existe |
| `POST usuario/etapalUsuario` | método inexistente |

### P3 — Observações de menor gravidade
- **Lentidão:** `/projetos/alteracao` levou **61 s** (63 s na primeira passada) e `/financeiro/vinculaFinanceiro` 4,5 s. Provável varredura de `reservas`/`fluxo` (92 mil linhas). Não investiguei a causa.
- `/projetos/formListComissao/projeto/empreendimento/cliente_id`: erro "Attempt to read property Vlr_comissao on null". A rota tem segmentos literais; não é um teste válido (precisa de parâmetros reais).
- `/nfeabi/unidades` devolve 422 "Escolha um empreendimento": esperado sem empreendimento.
- `/pedido/editar` e `/solicitacao-compra/nova` redirecionam: esperado. `/pedido/entrada-nota/dados-manual` devolve 404 (depende de parâmetro).
- A tabela `bot_compras_conversas`, usada por `Services/BotCompras/Conversa.php`, **não existe nem no laboratório**.
- **Integridade:** 264 relações de FK sem nenhuma linha órfã. No legado: `fluxo.id_reserva`, `Fornecedor`, `CodBancoMov`, `id_nfc` sem órfãos; **17 linhas do `fluxo` com `CodCa` sem centro de custo correspondente em `ca`** (dado antigo).
- `storage/logs/laravel.log` ganhou erros do teste (arquivo de 20 MB, 356 linhas de erro no total, a maioria de antes).
- O menu central tem 56 links, **todos com rota existente**.

## Limites
- Só GET sem parâmetro (95 de 143), como administrador; fora: POST, modais, JavaScript, exportações, telas com parâmetro, usuários comuns, e rotas cujo nome sugeria ação (sincronizar, baixar, importar, enviar etc.).
- Não validei cálculos (reajuste, baixa, NF-e ABI), nem o conteúdo das listas.
- Sem empreendimentos, as telas de módulo foram abertas **vazias**.

---

# Esquema dos módulos completado em `werk_prod_20261219` (19/12/2026)

Aprovado pelo usuário em chat. Aplicado **direto** em `werk_prod_20261219` (3308), sem outra cópia, **sem `migrate` geral**, só as 13 migrations necessárias, uma a uma, em ordem de dependência. Nenhum commit, push ou deploy.

## Backup antes
| Item | Valor |
|---|---|
| Arquivo | `backups\fase0_dumps_20261219\backup_werk_prod_20261219_antes_migrations_20261219.sql` (147.889.089 bytes) |
| SHA-256 | `96bbb3731497dad33a0bda188e715ec6d042fb522ab713ed3385cd67538cb576` (conferido com `sha256sum -c`: OK; arquivo `.sha256` ao lado) |
| Geração | `mysqldump` 8.4, `--lock-all-tables` (consistente, banco sem uso), `--skip-extended-insert --routines --triggers --events` |
| Validação | 296 tabelas e 260.137 linhas na origem = 296 `CREATE TABLE` e 260.137 `INSERT` no arquivo; 0 diferenças |

## Como foi aplicado
Por um script temporário fora do projeto (pasta do scratchpad), que carrega cada arquivo de `database/migrations` e chama o `up()` **ignorando o registro** (as migrations já constavam como aplicadas), com a conexão padrão fixada em `financeiro`. O registro `migrations` **não foi alterado** (continua com 136 linhas). Os `up()` desses arquivos engolem exceções (`report($e)`), então a validação não depende do código de saída: após **cada** migration o script comparou o esquema inteiro (colunas, tipos, índices, FKs) e as linhas de todas as tabelas, e **interromperia na primeira divergência**.

**Verificações a cada passo (todas passaram nos 13):**
- nenhuma tabela removida;
- só mudaram tabelas dos módulos (`emp_`, `prj_`, `orc_`, `com_`, `sup_`, `exe_`); **`fluxo`, `reservas`, `cli`, `ca` e qualquer tabela legada com esquema idêntico**;
- nenhuma linha mudou em nenhuma tabela existente; tabelas novas nasceram vazias;
- os objetos esperados de cada migration passaram a existir;
- nenhuma linha `ERROR` nova no `laravel.log` e nenhum aviso;
- `3308/financeiro` e `werk_acesso` com contagens idênticas.

## Resultado (13 migrations, ordem aplicada)
| # | Migration | Tabelas novas | Tabelas alteradas |
|---|---|---|---|
| 1 | `2026_11_25_100000_create_comercial_etapa7_tables` | 0 | 1 (`com_recebiveis`: `reneg_id`, `substituido_por`) |
| 2 | `2026_11_26_100000_create_comercial_etapa8_tables` | 3 | 2 (`com_comissoes`, `com_recebiveis.data_baixa`) |
| 3 | `2026_12_01_100000_create_suprimentos_etapa5_tables` | 1 (`sup_retencoes`) | 1 (`sup_contrato_parcelas`: 10 colunas, entre elas `chave`, `fluxo_n`, `valor_liquido`) |
| 4 | `2026_12_02_100000_create_suprimentos_etapa6_tables` | 3 | 0 |
| 5 | `2026_12_03_100000_create_suprimentos_etapa7_tables` | 1 | 0 |
| 6 | `2026_12_08_100000_create_execucao_etapa5_tables` | 2 | 1 |
| 7 | `2026_12_09_100000_create_execucao_etapa6_tables` | 3 | 0 |
| 8 | `2026_12_10_100000_create_execucao_etapa7_tables` | 3 | 2 |
| 9 | `2026_12_11_100000_add_ordem_emp_projetos` | 0 | 1 (`emp_projetos.ordem`) |
| 10 | `2026_12_12_100000_evolui_orcamento_eap_quantitativos` | 6 | 2 (`orc_eap`, `orc_quantitativos`) |
| 11 | `2026_12_15_100000_suprimentos_solicitacao_pedido_fonte_propria` | 0 | 3 |
| 12 | `2026_12_16_100000_suprimentos_recebimento_e_notas` | 5 | 2 |
| 13 | `2026_12_13_100000_add_integridade_referencial_modulos` (por último, para cobrir as tabelas novas) | 0 | 20 (só FKs) |

**Total:** 27 tabelas novas, todas vazias; tabelas de 296 para **323**; FKs de 267 para **323**. Detalhe em `migracoes_aplicadas_20261219.json`.

## Conferência final contra o laboratório (`3308/financeiro`)
- **FKs:** as 318 do laboratório existem na base nova (0 ausentes), **264 mais 54 que ficaram possíveis**; **0 linhas órfãs** nas 318 relações. A base nova tem 5 FKs a mais que o laboratório (as do legado da produção).
- **Tabelas e colunas dos módulos:** 0 diferenças de tipo; o que ainda difere do laboratório **não tem migration nem uso no código** (`grep` em `app`, `config`, `database`, `routes`: 0 ocorrências): `nfse_certificados` (tabela), `nfse_configuracoes.email` e `.fone`, `nfse_notas.placa`, `nfse_servicos.p_tot_trib_sn`, e a tabela de backup `terreno_propostas_backup_correcao_20261114`. **Não criei nada disso.**
- **Dados:** nenhuma linha mudou em tabela pré-existente (260.137 linhas, igual ao backup); o **5.570 municípios** e demais dados das etapas anteriores permanecem.
- **Preservados:** `3308/financeiro` (399.969 linhas, 331 tabelas) e `werk_acesso` (406 linhas, 19 tabelas) com contagens idênticas; `fluxo`, `reservas`, `cli` e `ca` com esquema idêntico ao de antes de cada passo; **a produção 192.168.2.254 não foi acessada nesta etapa**.

## O que continua pendente
- **Dados e permissões dos módulos:** a base continua **sem empreendimentos** e com `emp_/prj_/orc_/com_/sup_permissoes` vazias; só o usuário 1 acessa as ações. As telas internas ainda não foram testadas.
- **`php artisan migrate`** continua dizendo "0 pendentes" e **não** serve para auditar o esquema (o registro já estava adiantado). A fonte da verdade passa a ser a comparação de esquema.
- A migration `2026_12_13` registra pulos de FK no log; **não houve avisos**.
- O `.env` continua apontando `DB_DATABASE_FINANCEIRO=werk_prod_20261219`. Nada commitado.

---

# Plano de carga de teste: laboratório `3308/financeiro` para `3308/werk_prod_20261219` (19/12/2026)

**Só análise. Nada foi carregado, apagado nem alterado.** Fontes comparadas: `financeiro` (laboratório) e `werk_prod_20261219` (cópia da produção). Todas as contagens são `COUNT(*)` exatos. As linhas "iguais" foram comparadas campo a campo, ignorando `created_at` e `updated_at`.

## 1. Escopo: o que existe no laboratório
85 tabelas dos módulos têm dados. O que entra na carga (empreendimento completo + permissões):

| Grupo | Tabelas (linhas no laboratório) | Linhas a inserir |
|---|---|---|
| **terreno_*** | oportunidades 2, analises 26, viabilidades 1, aprovacoes 1, aprovacao_condicoes 9, ativos 1, contratos 1, documentos 19, fechamento 1, historicos 115, pagamentos 13, parecer_itens 27, pareceres 22, proprietarios 2 | 217 (ver §3) |
| **emp_*** | empreendimentos 1 (id 152), estrutura 26, tipologias 3, unidades 51, viabilidades 1, viab_cenarios 6, aprovacoes 1, areas 4, bloqueadores 10, diferenciais 12, liberacoes 8, licencas 10, projetos 14, historicos 137, permissoes 7 | 291 |
| **prj_*** | pacotes 1, pacote_itens 10, dependencias 16, historicos 20, permissoes 10 | 57 |
| **orc_*** | orcamentos 1, eap_modelos 1, eap_lotes 2, eap_modelo_itens 155, eap 143, cron_fisico 1, itens 87, quantitativos 17, familias 16, importacoes SINAPI 6, historicos 65, permissoes 12 | 506 |
| **orc_sinapi_*** (pesado) | itens 29.904, coef 114.184 | 144.088 |
| **sinapi_*** (pais das importações) | publicacoes 1, aprovacoes 1, diferencas 89, execucoes 5, logs 10, validacoes 9 | 115 |
| **com_*** (dependem do empreendimento) | unidades 51, leads 1, oportunidades 1, historicos 6, permissoes 35 | 94 |
| **sup_*** | permissoes 5, historicos 1 | 6 |
| **Total** | | **≈ 145.374 linhas** (99% é SINAPI) |

**Já iguais nas duas bases, não carregar:** `com_indices` 5, `nfeabi_regimes` 3, `nfse_municipios` 5.570, `prj_licenca_modelos` 6, `terreno_permissoes` 15, `terreno_propostas` 1, `terreno_parecer_areas` 5.

**Fora deste plano (decidir à parte):** `sinapi_stg_coef` 114.184 e `sinapi_stg_itens` 29.904 (staging, refeitos a cada importação); `cbs_*` (125), `nfeabi_*`, `nfse_*` (inclui 1.555 recebidas), `extrato_regras` 6. O `nfse_certificados` nem existe na base nova.

## 2. Ordem de carga (respeita as 318 FKs; nenhuma auto-referência)
1. Pais SINAPI: `sinapi_publicacoes` → `orc_sinapi_importacoes` → `orc_sinapi_itens`/`orc_sinapi_coef`/`orc_sinapi_familias`; depois `sinapi_aprovacoes`, `sinapi_diferencas`, `sinapi_execucoes`, `sinapi_logs`, `sinapi_validacoes`.
2. `terreno_oportunidades` → demais `terreno_*`.
3. `emp_empreendimentos` → `emp_estrutura`, `emp_tipologias`, `emp_unidades`, `emp_viabilidades`, `emp_aprovacoes`, `emp_areas`, `emp_bloqueadores`, `emp_diferenciais`, `emp_liberacoes`, `emp_licencas`, `emp_projetos`, `emp_viab_cenarios`, `emp_historicos`, `emp_permissoes`.
4. `prj_pacotes` → `prj_pacote_itens`, `prj_dependencias`, `prj_historicos`, `prj_permissoes`.
5. `orc_eap_modelos` → `orc_orcamentos` → `orc_eap_lotes`, `orc_eap_modelo_itens`, `orc_eap`, `orc_cron_fisico`, `orc_itens`, `orc_quantitativos`, `orc_historicos`, `orc_permissoes`.
6. `com_leads`, `com_oportunidades`, `com_unidades`, `com_historicos`, `com_permissoes`; `sup_historicos`, `sup_permissoes`.

As 8 FKs que apontam para tabelas vazias (`com_propostas`, `prj_contratos`, `orc_composicoes`, `orc_quant_importacoes`, `orc_eap_local`, `emp_projeto_versoes`) são **anuláveis e sem valor no laboratório**, então não bloqueiam. A única com valor é `orc_sinapi_importacoes.publicacao_id` (6 linhas), resolvida pela etapa 1.

## 3. Conflitos com dados existentes (o ponto crítico)
**Os dados de terreno que já estão na base nova colidem com os do laboratório, com os mesmos IDs e conteúdo diferente.** A base nova tem um único terreno: `id 1`, código `TR-2026-0001`, "Terreno teste", etapa FECHAMENTO, criado em 13/11/2026 (18:56). O laboratório tem `id 1` com o **mesmo código** `TR-2026-0001`, "Residencial Jardim das Araucárias" (CONCLUIDA, criado em 14/11, dono do empreendimento 152), e o `id 2` "North Residence".

| Tabela | Iguais | Mesmo ID, conteúdo diferente | Só no laboratório |
|---|---|---|---|
| terreno_oportunidades | 0 | 1 | 1 |
| terreno_analises | 0 | 13 | 13 |
| terreno_viabilidades / aprovacoes / contratos / fechamento | 0 | 1 cada | 0 |
| terreno_aprovacao_condicoes | 0 | 1 | 8 |
| terreno_documentos | 4 | 3 | 12 |
| terreno_historicos | 0 | 54 | 61 |
| terreno_pagamentos | 0 | 13 | 0 |
| terreno_pareceres | 6 | 1 | 15 |
| terreno_parecer_itens | 13 | 0 | 14 |
| terreno_proprietarios | 0 | 1 | 1 |

Em `terreno_historicos`, 3 linhas da base nova têm `oportunidade_id = 0` ("PERMISSÕES ALTERADAS", 13/11). **Nenhuma outra tabela depende desse terreno de teste**: `emp_empreendimentos` e `orc_orcamentos` estão vazias na base nova.

Opções (a escolha é sua):
- **A (recomendada). Substituir o terreno de teste pelo do laboratório, preservando IDs.** Antes, exportar as 90 linhas em conflito para JSON com SHA-256 e removê-las (analises 13, aprovacao_condicoes 1, aprovacoes 1, contratos 1, documentos 3, fechamento 1, historicos 54, oportunidades 1, pagamentos 13, pareceres 1, proprietarios 1, viabilidades 1). As 44 linhas iguais ficam. Mantém os IDs, o vínculo terreno→empreendimento 152 e a pasta `storage/app/empreendimentos/financeiro/152`. **Exige apagar dados existentes da base nova.**
- **B. Remapear os IDs do laboratório** (offset) e renumerar o código `TR-2026-0001`. Não apaga nada, mas perde os IDs originais e exige reescrever `emp_empreendimentos.oportunidade_id` e os JSON em `terreno_historicos.dados_*`.
- **C. Não carregar `terreno_*`.** Preserva o teste, mas `emp_empreendimentos.oportunidade_id = 1` passaria a apontar para o "Terreno teste" errado.

## 4. Vínculos com o legado que não podem ser carregados como estão
| Campo | No laboratório | Na base nova | Tratamento proposto |
|---|---|---|---|
| `terreno_pagamentos.fluxo_id` (13 linhas, N 109749 a 109761) | não existe no `fluxo` do laboratório (máx. 4.674) | **existe, e é receita real**: "Receita venda Apto :Sala 807", CRÉDITO, cliente 2202 | **Carregar `fluxo_id = NULL`** e status `PLANEJADO`, como já está na base nova. Carregar como está ligaria pagamentos de terreno a recebíveis reais |
| `terreno_proprietarios.cli_cod` = 2277 | não existe | **é outra pessoa**: GALO COMERCIO DE COMBUSTIVEIS LTDA | Carregar `NULL` (a linha já guarda o nome "Imobiliária Araucárias Ltda") |
| `ca_cod` = 2905 em `emp_empreendimentos`, `terreno_oportunidades` e `terreno_ativos` | não existe no `ca` do laboratório (1 a 153) | não existe (`ca` vai de 1001 a 7000) | Carregar `NULL`. Quando o empreendimento gerar centro de custo, o sistema grava o código novo |
| `usuario_id` (todas as tabelas) | usuários 1 a 6 | usuários 1 a 6 em `werk_acesso.users` | OK: 0 usuários inexistentes nas 26 colunas verificadas |

As três tabelas legadas (`fluxo`, `ca`, `cli`) **não são alteradas**; só deixo de copiar o vínculo.

## 5. Permissões
Linhas a carregar: `emp_permissoes` 7, `prj_permissoes` 10, `orc_permissoes` 12, `com_permissoes` 35, `sup_permissoes` 5 (69). `terreno_permissoes` (15) já é igual nas duas bases. Os usuários existem em `werk_acesso.users`, e o menu fica em `werk_acesso` (não é tocado). Depois da carga, os usuários comuns passam a ter acesso às ações. Hoje só o usuário 1 acessa.

## 6. Documentos e arquivos
- **Banco:** `terreno_documentos` (19) não guarda `caminho`; é checklist. Só `terreno_parecer_itens.caminho` (14) e `orc_sinapi_importacoes.caminho` (6) e `sinapi_publicacoes.caminho_*` (1) têm arquivo, e **todos existem em disco** (14 + 6 + 2).
- **Storage compartilhado:** os dois bancos usam a mesma pasta `storage/app`, e os caminhos usam o nome da base (`.../financeiro/...`), não o do banco. **Não é preciso copiar arquivo.** Isso também é um risco: apagar ou regravar um arquivo mexe nas duas bases.
- Fora do escopo: `nfse_certificados.arquivo` aponta para um `.pfx` que **não está no disco**.

## 7. IDs, históricos e versões
- IDs: inserção com o ID original (nada de `AUTO_INCREMENT` na carga). O contador da base nova sobe sozinho para o maior ID + 1. No laboratório os contadores são maiores (por exemplo `emp_empreendimentos` 397, `orc_sinapi_coef` 384.791) por linhas já excluídas; isso não será reproduzido.
- Históricos (`*_historicos`, 344 linhas) entram junto com o ID e o `usuario_id`, sem regerar.
- `created_at`/`updated_at` e hashes (`hash_conteudo`, `hash_sha256`) são copiados sem recálculo.

## 8. Método e validações propostos
**Antes:** (1) **dump do `3308/financeiro` com SHA-256**: é a única cópia desses dados e o dump segue pendente desde a Fase 0; (2) novo backup de `werk_prod_20261219` com SHA-256; (3) exportação em JSON das 90 linhas que a opção A removeria.

**Execução:** `INSERT ... SELECT` com lista explícita de colunas, uma tabela por transação (todas InnoDB), na ordem do §2, com FKs ligadas e **anti-junção pela chave primária** (rodar duas vezes não duplica). O script só escreve em tabelas dos módulos, em lista fixa, e **aborta antes de gravar** se a tabela não estiver vazia no ponto esperado, se faltar coluna ou se houver conflito não previsto no plano.

**Validação após cada tabela:** contagem exata igual ao esperado; hash `MD5` linha a linha igual ao do laboratório (exceto os campos anulados no §4); 0 órfãos nas 318 FKs; `fluxo`, `ca`, `cli`, `reservas` com contagem e esquema idênticos; `3308/financeiro` e `werk_acesso` sem mudança. Divergência interrompe a carga.

**Validação final:** novo comparativo de esquema e linhas; o relatório de telas (89 de 95 abriam) refeito com o empreendimento 152 e usuário comum.

## 9. Riscos
1. **Apagar dados existentes (opção A).** Mitigado por backup, exportação das 90 linhas e SHA-256.
2. **Colisão com o legado** em `fluxo_id`, `cli_cod` e `ca_cod` (§4). Já tratada com `NULL`.
3. **Codificação:** a base nova é `utf8`/`utf8_unicode_ci`. Não verifiquei a do laboratório; caracteres fora do BMP seriam perdidos. O hash por linha acusa.
4. **Carga SINAPI:** 144 mil linhas, em lotes; o tempo e o espaço em disco ainda não foram medidos.
5. **Dados de teste em base de produção:** a base nova é cópia descartável; nada do que for gravado volta para a produção `192.168.2.254`.
6. **A base nova não tem Orçamento nem Empreendimento hoje**, então os testes de tela da Fase 1 só fazem sentido depois desta carga.
7. **Divergência entre estimativas do MySQL e contagens exatas** (`table_rows` do `information_schema` mostra, por exemplo, 851 notas recebidas contra 1.555 exatas). Todos os números deste plano são contagens exatas.

## 10. Decisões que preciso de você
1. Opção **A, B ou C** para o `terreno_*` (§3).
2. Incluir as 144 mil linhas de SINAPI agora ou só o orçamento (506 linhas)?
3. Incluir `com_*`, `sup_*` e permissões no mesmo passo?
4. Tratar `fluxo_id`, `cli_cod` e `ca_cod` como `NULL` (§4) ou prefere outro critério?
5. Autorizar o dump do `3308/financeiro` e o novo backup da base nova antes de qualquer escrita.
6. `cbs_*`, `nfeabi_*` e `nfse_*` ficam para um passo à parte?

---

# Backups e verificações antes da carga (19/12/2026)

Resposta ao pedido de não substituir o terreno de teste: **só backups e leitura. Nada foi apagado, carregado nem alterado.** Antes e depois das verificações, as contagens de linhas por tabela das duas bases são idênticas.

## 1. Backups com SHA-256
| Banco | Arquivo (em `backups\fase0_dumps_20261219`) | Bytes | SHA-256 |
|---|---|---|---|
| `3308/financeiro` (laboratório) | `backup_3308_financeiro_antes_carga_20261219.sql` | 127.867.248 | `c0b433236247b7cc63b26163521958be88e5e8d2a0568389e5d57e5412d5a319` |
| `3308/werk_prod_20261219` | `backup_3308_werk_prod_20261219_antes_carga_20261219.sql` | 147.942.720 | `0f851926583a7939b7faa5d0676a8ebc0c6137632874819901ba82fada522204` |

- Gerados com `mysqldump` 8.4, `--lock-all-tables --routines --triggers --events --hex-blob --skip-extended-insert --complete-insert`, `utf8mb4`; saída sem erro e com a linha "Dump completed". Os `.sha256` ficam ao lado e `sha256sum -c` deu **OK** nos dois.
- **Validação:** laboratório com 331 tabelas = 331 `CREATE TABLE` e 399.969 linhas = 399.969 `INSERT`; base nova com 323 = 323 e 260.137 = 260.137. 0 tabelas com diferença. Nenhuma rotina, trigger ou evento nos dois (o laboratório não tem).
- Isso fecha o dump do `3308/financeiro` que estava pendente desde a Fase 0.
- **Segurança:** os arquivos têm dados reais de clientes. Pasta fora do git; não copiar para fora da máquina.

## 2. Correção a um número do plano anterior
O plano dizia **90** registros em conflito. O total correto é **91**: a soma das linhas que eu listei era 91, errei a conta no total. Linhas iguais (não conflitantes): 44. A lista por tabela está certa.

| Tabela | Conflitantes (mesmo ID, conteúdo diferente) |
|---|---|
| terreno_oportunidades | 1 |
| terreno_analises | 13 |
| terreno_viabilidades / aprovacoes / contratos / fechamento | 1 cada (4) |
| terreno_aprovacao_condicoes | 1 |
| terreno_documentos | 3 |
| terreno_historicos | 54 (inclui 3 com `oportunidade_id = 0`, "PERMISSÕES ALTERADAS", 13/11) |
| terreno_pagamentos | 13 |
| terreno_pareceres | 1 |
| terreno_proprietarios | 1 |
| **Total** | **91** |

## 3. Dependências dos 91 registros na base nova
**Por FK (16 FKs apontam para tabelas `terreno_*`):**
- Todas as linhas que apontam para os registros em conflito **estão dentro do próprio conjunto de 91**, exceto 3 grupos de linhas **iguais** ao laboratório, que apontam para `oportunidade_id = 1`: `terreno_documentos` 4, `terreno_pareceres` 6 e `terreno_propostas` 1. Elas passariam a pertencer ao terreno 1 do laboratório, com o mesmo conteúdo.
- `emp_empreendimentos`, `terreno_ativos` e `terreno_contratos.proposta_id`: **0 linhas** apontam para os conflitantes. Nenhum empreendimento depende do terreno de teste.

**Sem FK (vínculos lógicos), varridas todas as colunas da base nova cujo nome sugere vínculo:**
- `terreno_historicos.oportunidade_id`: 51 linhas com valor (ficam dentro do conjunto de 91; as 3 com `0` são as permissões).
- `terreno_parecer_itens.oportunidade_id`: **13 linhas, todas iguais ao laboratório** (fora do conjunto), apontam para o terreno 1.
- `int_fluxo_lancamentos` (a ponte com o `fluxo`): **0 linhas**.
- `fluxo`: nenhuma linha cita `TR-2026`, "Terreno teste" ou "Jardim das Araucárias". As 286 linhas com "terreno" na observação são lançamentos legados de compra de terreno e **não têm vínculo por ID** com o módulo.
- As demais colunas encontradas (`rec_parcelas.contrato_id`, `nfc.nf_id_origem`, `requis.Id_origem`) são de outros sistemas, sem relação.
- **Textos:** 4 históricos da base nova e 5 do laboratório citam `oportunidade/fluxo/cli/ca` dentro do JSON de `dados_*`; são só registro do que mudou, não referência ativa.
- **Arquivos:** `terreno_documentos` não guarda arquivo. Os 14 PDFs dos pareceres estão em `storage/app/terrenos/financeiro/2/`, ou seja, do **terreno 2 (North Residence)**, que não existe na base nova e não tem conflito. Os 13 `parecer_itens` do terreno 1 não têm arquivo.

**Conclusão:** nenhum dado fora do módulo `terreno_*` depende dos 91 registros. A substituição não quebra FK nem lançamento financeiro, mas **só deve ocorrer com a sua autorização**.

## 4. Vínculos com o legado: referência original × o que existe hoje
Importante: **no próprio laboratório esses três vínculos já estavam soltos** (o laboratório não tem `fluxo` acima de 4.674, `cli` acima de 191 nem `ca` 2905). Os valores originais são ponteiros para registros que nunca estiveram na base do laboratório.

| Vínculo (laboratório) | Valor original | O que existe hoje na base nova com esse código | Situação |
|---|---|---|---|
| `terreno_pagamentos.fluxo_id`, 13 linhas | N 109749 a 109761 | `fluxo` CRÉDITO "Receita venda Apto :Sala 807", cliente 2202, R$ 9.270,83, vencimentos 2027-06 a 2028-06. Valor e vencimento do pagamento de terreno (R$ 50.000 / 29.166,66) **não coincidem em nenhum dos 13** | **INCOMPATÍVEL** |
| `terreno_proprietarios.cli_cod` (proprietário 1) | 2277 | `cli` 2277 = "GALO COMERCIO DE COMBUSTIVEIS LTDA". O proprietário é "Imobiliária Araucárias Ltda", CNPJ 12.345.678/0001-95 (CNPJ de teste). Não há `cli` com esse CNPJ nem nome parecido | **INCOMPATÍVEL** |
| `emp_empreendimentos.ca_cod` (152), `terreno_oportunidades.ca_cod` (1), `terreno_ativos.ca_cod` (1) | 2905 | não existe `ca` 2905 (`ca` vai de 1001 a 7000, 30 linhas) e nenhum centro de custo tem "Araucária" no nome | **INEXISTENTE** |
| `usuario_id` em todas as tabelas | 1 a 6 | `werk_acesso.users` 1 a 6 | compatível |

**Pendências geradas:** 13 + 1 + 3 = **17 vínculos incompatíveis**.

## 5. Regra para a carga e relatório de migração (proposta)
1. **Nenhuma referência é recriada nem "adivinhada".** Nos 17 vínculos, o campo é carregado `NULL`.
2. **Relatório de migração em arquivo** (`relatorio_migracao_terreno_<data>.json` e `.csv`, com SHA-256), uma linha por vínculo: tabela, ID, campo, **valor original**, o que existia na base nova nesse código (tipo, descrição, valor), motivo e status `PENDENTE_VINCULO`. Também lista as 91 linhas substituídas (conteúdo anterior completo), com o mesmo hash.
3. **Marca no banco (precisa da sua aprovação, pois é tabela nova):** uma tabela aditiva `mig_vinculos_pendentes` (InnoDB), com as mesmas colunas do relatório e `status` (`PENDENTE_VINCULO`, `RESOLVIDO`, `DESCARTADO`, com quem e quando). Sem ela, o único registro seria o arquivo; as tabelas do módulo não têm campo para isso e eu não altero esquema delas.
4. `terreno_pagamentos` entra com `fluxo_id = NULL` e status `PLANEJADO`, como a base nova já tem; os valores e vencimentos do laboratório são preservados.
5. Quando o pagamento for gerado de fato, o `FluxoPonte` cria o `fluxo` e preenche o vínculo pelo caminho normal; o item correspondente vira `RESOLVIDO`.

## 6. Codificação
- **Padrão dos bancos:** `financeiro` é `latin1`/`latin1_swedish_ci`; `werk_prod_20261219` é `utf8mb3`/`utf8mb3_unicode_ci`. Isso é só o padrão para tabelas novas.
- **Colunas de texto das tabelas dos módulos (860, de `terreno_`, `emp_`, `prj_`, `orc_`, `com_`, `sup_`, `sinapi_`):** **todas `utf8mb3` com a mesma collation nas duas bases.** Diferença: 0. Só a tabela de backup do laboratório (`terreno_propostas_backup_correcao_20261114`, 4 colunas) não existe na base nova, e não entra na carga.
- Por serem a mesma codificação, o `INSERT ... SELECT` dentro do servidor **não converte nada**. Não há risco de perda de caracteres fora do BMP, porque `utf8mb3` não os guarda nem no laboratório. Conferi os bytes: "Á" está como `C381` no laboratório (UTF-8 correto).
- O dump usa `utf8mb4` como conexão, sem relação com a carga.
- Resta a validação por hash linha a linha depois da carga (já prevista).

## 7. Resumo para aprovação
- Backups feitos, íntegros e com SHA-256.
- Os 91 registros do terreno de teste **não têm dependentes fora do módulo**.
- Codificação compatível; nenhuma conversão.
- 17 vínculos incompatíveis seriam carregados como `NULL` e registrados como pendentes.
- Os IDs do terreno 1, do terreno 2 (com os 14 PDFs) e do empreendimento 152 (com a pasta `empreendimentos/financeiro/152`) são preservados.
- **Aguardando:** (a) autorização para remover e substituir as 91 linhas do terreno de teste, depois de exportá-las no relatório; (b) criar `mig_vinculos_pendentes`; (c) escopo da carga (SINAPI, `com_*`, `sup_*`, permissões).

---

# Carga controlada: INTERROMPIDA na primeira divergência (19/12/2026)

Autorizada a carga do laboratório `3308/financeiro` para `3308/werk_prod_20261219`. A execução parou em `emp_bloqueadores`, como pedido ("interromper na primeira divergência"). Nenhuma outra base foi tocada.

## O que foi feito
1. **Pré-voo:** SHA-256 dos dois backups reconferido (iguais), contagens das duas bases iguais ao momento do backup, checksum de `fluxo`, `cli`, `ca`, `reservas`, `bancos`, `conta` e `nfc` registrado, varredura de vínculos com o legado (só os 17 previstos) e FKs, engines (todas InnoDB) e colunas idênticas entre as duas bases.
2. **Simulação (sem gravar):** 66 tabelas, **145.283 linhas a inserir, 91 a substituir, 55 iguais mantidas**; os 91 conflitos são exatamente os aprovados (mesmos IDs, tabela a tabela).
3. **Tabela `mig_vinculos_pendentes`** criada pela migration `2026_12_24_140000_create_mig_vinculos_pendentes` (arquivo novo no projeto), aplicada com `--path` só na conexão `financeiro` (agora `werk_prod_20261219`). `3308/financeiro` e `werk_acesso` não receberam a tabela (76 e 56 migrations, como antes). O registro de migrations da base nova foi de 136 para 137.
4. **Conteúdo anterior dos 91 registros preservado** em `relatorio_migracao_terreno_conteudo_anterior_20261219.json` (58.077 bytes, SHA-256 `51ea05659541d41cff5583f63e2b27e9332dd87273050736209f53ccaa0d3815`, conferido).
5. **Carga por lote** (transação por lote, FKs ligadas, validação de contagem, IDs, hash, timestamps e valores tratados antes do `COMMIT`). Concluídas e validadas: `com_historicos` 6, `terreno_oportunidades` (1 inserida + 1 substituída), `emp_empreendimentos` 1, `com_leads` 1, `emp_estrutura` 26, `emp_tipologias` 3, `emp_unidades` 51, `com_oportunidades` 1, `com_permissoes` 35, `com_unidades` 51, `emp_viabilidades` 1, `emp_aprovacoes` 1, `emp_areas` 4. Registradas 2 pendências em `mig_vinculos_pendentes` (`ca_cod` 2905 do terreno 1 e do empreendimento 152).

## A divergência
`emp_bloqueadores`: `INSERT` recusado pela FK `fk_emp_bloqueadores_emp_id`. O lote foi desfeito (0 linhas gravadas nessa tabela). **A causa está nos dados do laboratório:** há **22 linhas órfãs** que apontam para o empreendimento **id 4**, que não existe mais no laboratório (só existe o 152). A migration `add_integridade_referencial_modulos` pulou essas 5 FKs no laboratório justamente por causa dessas linhas; na base nova ela foi aplicada quando as tabelas estavam vazias, então as 5 FKs existem lá (323 FKs, contra 318 no laboratório).

| Tabela.coluna (FK só na base nova) | Linhas órfãs no laboratório |
|---|---|
| `emp_bloqueadores.emp_id` | 5 de 10 |
| `emp_liberacoes.emp_id` | 4 de 8 |
| `emp_licencas.emp_id` | 4 de 10 |
| `emp_projetos.emp_id` | 6 de 14 |
| `emp_viab_cenarios.viabilidade_id` | 3 de 6 (a viabilidade pertence ao empreendimento 4) |
| **Total** | **22** |

Sem FK, mas com o mesmo vínculo quebrado: `emp_historicos` tem 51 linhas com `emp_id = 4` (e 3 com `0`); `com_historicos`, 1 com `emp_id = 0`. Essas carregariam sem erro, mas apontam para um empreendimento inexistente.

## Estado atual da base nova (parcial, íntegro, mas incompleto)
- **0 órfãos** em todas as FKs. `fluxo`, `cli`, `ca`, `reservas`, `bancos`, `conta`, `nfc` com **checksum idêntico** ao de antes da carga.
- 15 tabelas diferentes do backup: as 13 já carregadas acima, `mig_vinculos_pendentes` (2 linhas) e `migrations` (137).
- **Atenção:** `terreno_oportunidades` já tem o terreno 1 do laboratório ("Residencial Jardim das Araucárias") no lugar do de teste, mas os filhos do terreno 1 (`analises`, `historicos`, `pagamentos`…) ainda são os antigos. Isso se resolve ao concluir a carga (ou voltando ao backup).
- O script de carga **não retoma** de onde parou (recusa-se a rodar se a base não bater com o backup). Para continuar é preciso ajustá-lo ou restaurar o backup e rodar tudo.

## Opções (decisão sua)
- **A (recomendada). Não carregar as 22 linhas órfãs**, manter as 5 FKs ligadas e registrá-las no relatório de migração (conteúdo completo, motivo "empreendimento 4 inexistente no laboratório") e em `mig_vinculos_pendentes`. As 51 linhas de histórico com `emp_id = 4` entram como estão (são auditoria sem FK) e ficam marcadas como pendência de vínculo. Contagens finais: as tabelas dessas 5 FKs terão 22 linhas a menos que o laboratório, e isso será um desvio **declarado**, não uma divergência.
- **B. Carregar tudo, inclusive as 22 órfãs**, o que exige remover essas 5 FKs na base nova (deixando o esquema igual ao do laboratório). Contraria "FKs habilitadas" e "validar órfãos".
- **C. Parar aqui** e restaurar o backup de `werk_prod_20261219` (SHA-256 `0f851926…2204`) para a base ficar como antes da carga.

---

# Carga concluída (opção A) em `werk_prod_20261219`: relatório consolidado (19/12/2026)

Retomada da carga interrompida, exclusivamente em `3308/werk_prod_20261219`, sem repetir as 13 tabelas já concluídas. **Validação global OK, 0 divergências.** Sem commit, push nem deploy; o Financeiro `fin_*` não foi iniciado.

## Resultado
| Item | Linhas |
|---|---|
| Laboratório, tabelas no escopo (66) | 145.429 |
| **Quarentena** (não importadas) | **73** |
| **Resultado na base nova** | **145.356** (= 145.429 − 73) |
| Importadas (novas) | 145.210 |
| Substituídas (conteúdo anterior preservado) | 91 |
| Iguais, mantidas | 55 |
| Já existiam antes da carga | 146 (= 91 + 55) |

Por módulo (laboratório / quarentena / final / importadas / substituídas / iguais):
| Módulo | Lab | Quar. | Final | Importadas | Subst. | Iguais |
|---|---|---|---|---|---|---|
| `terreno_*` | 261 | 0 | 261 | 126 | 91 | 44 |
| `emp_*` | 291 | **73** | 218 | 218 | 0 | 0 |
| `prj_*` | 63 | 0 | 63 | 57 | 0 | 6 |
| `orc_*` (sem SINAPI pesado) | 484 | 0 | 484 | 484 | 0 | 0 |
| `orc_sinapi_*` (itens 29.904, coef 114.184, importações 6, famílias 16) | 144.110 | 0 | 144.110 | 144.110 | 0 | 0 |
| `sinapi_*` (publicações, aprovações, diferenças, execuções, logs, validações) | 115 | 0 | 115 | 115 | 0 | 0 |
| `com_*` (inclui 35 permissões) | 99 | 0 | 99 | 94 | 0 | 5 |
| `sup_*` (5 permissões + 1 histórico) | 6 | 0 | 6 | 6 | 0 | 0 |

- **Permissões carregadas:** `emp_permissoes` 7, `prj_permissoes` 10, `orc_permissoes` 12, `com_permissoes` 35, `sup_permissoes` 5 (69); `terreno_permissoes` 15 já era igual.
- **IDs originais preservados.** O empreendimento **152** e os terrenos **1** e **2** estão com os IDs do laboratório. Os contadores `AUTO_INCREMENT` ficaram corretos (por exemplo `emp_empreendimentos` próximo id 153). O `information_schema` mostrou valores antigos por cache de estatísticas; com `information_schema_stats_expiry = 0` aparecem os reais.
- **Não carregadas por não serem pedidas:** `sinapi_stg_*` (staging, 144.088 linhas), `cbs_*`, `nfeabi_*`, `nfse_*`, `extrato_regras`.

## Validações (em cada lote, dentro da transação, antes do `COMMIT`; e de novo por tabela e no final)
- **Contagem** = laboratório − quarentena, em todas as 66 tabelas.
- **IDs:** conjunto igual nos dois sentidos (nenhum a mais, nenhum a menos, descontada a quarentena).
- **Hash linha a linha** (MD5 de todas as colunas, menos as tratadas) igual ao do laboratório; **`created_at`/`updated_at`** iguais nas linhas inseridas e substituídas.
- **Valores tratados** (`fluxo_id`, `cli_cod`, `ca_cod`) conferidos.
- **FKs:** 323 verificadas, **0 órfãos**; FKs sempre habilitadas.
- **Legado intacto:** `fluxo`, `cli`, `ca`, `reservas`, `bancos`, `conta`, `nfc` com **checksum idêntico** ao anterior à carga. Tabelas fora do escopo com contagem igual à do backup; `migrations` = 137 (a da `mig_vinculos_pendentes`). `3308/financeiro` e `werk_acesso` sem alteração; produção `192.168.2.254` não acessada.
- Escrita só por `INSERT INTO`/`UPDATE` em `werk_prod_20261219`; qualquer outro comando era recusado pelo próprio script. Duração da retomada: 39 s.

## Quarentena: 73 registros preservados e não importados
`relatorio_quarentena_emp4_20261219.json` (90.804 bytes), SHA-256 `9e0ed75cf9aa031c6605cab60df569b2809e47c72c36beb4339cc931eb9155a0`: IDs, conteúdo original completo, origem (`financeiro.<tabela>`), coluna e valor sem pai, motivo e SHA-256 de cada linha.

| Tabela | Linhas | Motivo |
|---|---|---|
| emp_bloqueadores | 5 | FK `emp_id`: empreendimento 4 inexistente |
| emp_liberacoes | 4 | idem |
| emp_licencas | 4 | idem |
| emp_projetos | 6 | idem |
| emp_viab_cenarios | 3 | FK `viabilidade_id`: viabilidade do empreendimento 4 |
| emp_historicos | 51 | histórico do empreendimento 4 (sem FK; não importado como registro operacional) |
| **Total** | **73** | |

As 3 linhas de `emp_historicos` com `emp_id = 0` e a 1 de `com_historicos` com `emp_id = 0` **foram importadas** (não são do empreendimento 4).

## Pendências em `mig_vinculos_pendentes` (90, todas `PENDENTE_VINCULO`)
| Motivo | Campo | Linhas | Tratamento |
|---|---|---|---|
| INCOMPATIVEL | `terreno_pagamentos.fluxo_id` | 13 | carregado `NULL`, status `PLANEJADO` (original `GERADO`) |
| INCOMPATIVEL | `terreno_proprietarios.cli_cod` | 1 | carregado `NULL` |
| INEXISTENTE | `ca_cod` (terreno 1, ativo do terreno, empreendimento 152) | 3 | `NULL` nas duas tabelas de terreno; **`0` no empreendimento 152** (coluna NOT NULL) |
| QUARENTENA | `emp_id` | 70 | não importadas |
| QUARENTENA | `viabilidade_id` | 3 | não importadas |

Nenhum vínculo fictício foi criado: cada linha guarda o valor original, o que existe hoje no destino e o motivo.

## Arquivos de relatório (em `backups\fase0_dumps_20261219`, com `.sha256` conferido)
- `relatorio_carga_20261219.json` (27.004 bytes): por tabela e consolidado.
- `relatorio_quarentena_emp4_20261219.json`: os 73 (acima).
- `relatorio_migracao_terreno_conteudo_anterior_20261219.json` (58.077 bytes, SHA-256 `51ea05659541d41cff5583f63e2b27e9332dd87273050736209f53ccaa0d3815`): conteúdo anterior dos 91 registros substituídos.
- `carga_execucao_20261219.log` e `carga_execucao_retomada_20261219.log`: saída das duas execuções.
- Backups usados: `backup_3308_financeiro_antes_carga_20261219.sql` (SHA-256 `c0b43323…a319`) e `backup_3308_werk_prod_20261219_antes_carga_20261219.sql` (SHA-256 `0f851926…2204`). Para voltar ao estado anterior à carga, restaurar o segundo.
- Arquivo novo no projeto: `database/migrations/2026_12_24_140000_create_mig_vinculos_pendentes.php`.

## `ca_cod = 0` no empreendimento 152: o bloqueio das operações financeiras é só parcial
Li o código. O empreendimento é recusado com a mensagem "não tem centro de custo" em:
- `ComRecebivelService` (gerar recebíveis) e `ComRenegociacaoService` (renegociar);
- `SupFinanceiroService::titulo` (parcelas de contrato de suprimentos);
- `OrcIntegridadeService` (aponta como problema).

**Sem essa trava, e portanto capazes de lançar no `fluxo` com `CodCa = 0`:**
- `PrjContratoService` (lançar etapa de contrato de projeto, `CodCa => (int) $e->ca_cod`);
- `SupNotaService` (parcelas da nota fiscal de compra, e `SupLegadoEspelho::espelharNota` grava `id_centro_custo = 0`).

Hoje nenhum dos dois pode disparar com dados reais: `prj_contratos`, `sup_notas` e `sup_contratos` estão vazios na base nova. **Não alterei código.** Recomendo, antes de usar esses fluxos, acrescentar a mesma guarda `if (!$e->ca_cod) throw ...` nesses dois serviços (duas linhas) ou resolver a pendência do centro de custo. Fica para sua decisão.

## Próximo passo
Fase 1 (relatórios e testes de tela com o empreendimento 152 e usuário comum) e, só com nova autorização, o Financeiro `fin_*`.

---

# Guarda financeira do centro de custo em `PrjContratoService` e `SupNotaService` (19/12/2026)

Implementada e validada **só no ambiente local**. Sem commit, push nem deploy; nenhum dado, tabela, `fluxo`, `ca` ou outro serviço alterado.

## Correção ao relatório da carga
Eu havia escrito que `SupNotaService` não tinha trava. **Estava errado:** ele já recusava `ca_cod` NULL ou 0 (`if (!$e->ca_cod)`), mas não conferia se o centro de custo **existe** em `ca`. O serviço que não tinha trava nenhuma era o `PrjContratoService`. Nenhum dos dois conferia a existência em `ca`.

## O que mudou
- **Novo:** `app/Services/Integracao/CentroCustoGuarda.php`. `CentroCustoGuarda::exigir($db, $emp, $origem)` devolve o `ca_cod` ou lança `TerrenoException`:
  - `ca_cod` NULL, 0 ou negativo: *"O empreendimento não tem centro de custo (ca) definido."* (a mesma frase que `ComRecebivelService`, `ComRenegociacaoService` e `SupFinanceiroService` já usam, então a tela mostra a mesma coisa);
  - `ca_cod` inexistente em `ca`: *"O centro de custo (ca) 2905 do empreendimento não existe no cadastro de centros de custo. Regularize o vínculo antes de gerar parcelas ou lançamentos financeiros."*
  - Só faz um `SELECT` em `ca`. Não cria centro de custo, não altera o empreendimento.
- **`SupNotaService::lancar`:** a linha `if (!$e->ca_cod) …` foi trocada pela guarda, no mesmo ponto (antes de qualquer nota, item, parcela ou título).
- **`PrjContratoService`:** guarda em dois pontos que geram parcela ou lançamento:
  - `acaoEtapa('lancar')`, antes de `FluxoPonte::lancar` (lançamento no `fluxo`);
  - `decidirAditivo('aprovar')`, quando o aditivo tem valor positivo (vira uma nova etapa de pagamento), antes de qualquer gravação.
  Liberar etapa, recusar aditivo, aprovar contrato e os demais caminhos não geram parcela nem `fluxo`, então não mudaram.
- **Auditoria:** cada bloqueio grava um `warning` no `storage/logs/laravel.log` com serviço, empreendimento, `ca_cod`, motivo e usuário. Fica fora da transação do serviço, então não some quando ela é desfeita. Exemplo real da validação: `Operação financeira bloqueada: sem centro de custo (NULL ou 0) {"origem":"SupNotaService::lancar","emp_id":152,"emp_codigo":"EMP-2026-001","ca_cod":0,"usuario_id":1}`.
- **Teste novo:** `tests/Unit/CentroCustoGuardaTest.php` (SQLite em memória, como manda o `phpunit.xml`; nunca toca os MySQL).

## Validação
- `php -l` nos três arquivos: sem erro.
- **PHPUnit:** os 7 casos novos passam (válido e existente; NULL, 0, `'0'`, vazio e negativo; inexistente, conferindo que nada foi criado em `ca`). Suíte inteira: 158 testes, 1 falha, que **não é minha**: `Tests\Feature\ExampleTest` (teste padrão do Laravel; a rota `/` responde 302 para o login em vez de 200).
- **Contra a base local `werk_prod_20261219`, só leitura** (sessão `transaction_read_only`, comprovada com um `UPDATE` recusado): o empreendimento 152 real (`ca_cod = 0`), `ca_cod` NULL e `ca_cod` 2905 são **bloqueados**; `ca_cod` 1001 (existe em `ca`) **passa**.
- **Ponta a ponta no `SupNotaService::lancar(152, [])` como usuário 1:** `TerrenoException` 422 com a mensagem acima, 4 comandos no banco (só `SELECT` e a transação), `fluxo` com 92.461 linhas antes e depois, 0 comandos de escrita.
- **Ordem no código** (a guarda sempre vem antes da primeira gravação): `PrjContratoService`, aditivo: guarda na linha 171, antes do `update` (174) e do `insert` da etapa (179); lançamento: guarda na 215, antes do `FluxoPonte::lancar` (225). `SupNotaService`: guarda na 106, antes do `insertGetId` da nota (202), do espelho no legado (223) e do `lancar` no fluxo (232).

## O que NÃO foi validado
Os caminhos do `PrjContratoService` não foram executados de ponta a ponta: não existe contrato, etapa nem aditivo de projeto na base local, e criá-los exigiria gravar dados. Eles estão cobertos pelo teste da guarda e pela conferência de ordem acima, não por uma execução real do serviço.

## Efeito sobre o empreendimento 152
Com `ca_cod = 0`, o 152 continua sem poder gerar nota de compra, etapa de contrato de projeto nem aditivo com valor, até a pendência do centro de custo (`mig_vinculos_pendentes`, `ca_cod` 2905) ser tratada. Os serviços de Comercial e de parcelas de contrato de Suprimentos já recusavam o 152 pelo `!ca_cod`; eles **não** foram alterados e continuam sem conferir a existência em `ca`.

---

# Padronização da guarda de centro de custo: Comercial V2 e Suprimentos (19/12/2026)

Aplicada e validada **só no ambiente local**. Sem commit, push nem deploy. Nenhum cadastro, consulta, dado ou outro módulo alterado; `fluxo` e `ca` intactos.

## Arquivos alterados
| Arquivo | Mudança |
|---|---|
| `app/Services/Comercial/ComContratoService.php` | `ativar`: `CentroCustoGuarda::exigir` logo depois das validações do contrato e **antes** de vender a unidade, cadastrar cliente no legado e gerar recebíveis. É a porta de entrada: sem ela o `ca_cod` inválido só seria pego depois de a unidade já ter virado VENDIDA e o cliente já ter sido criado no `cli` (a transação desfaz, mas o `cli` é MyISAM e depende de compensação). |
| `app/Services/Comercial/ComRecebivelService.php` | `gerar`: o `!$e->ca_cod` virou a guarda (mesmo ponto). |
| `app/Services/Comercial/ComRenegociacaoService.php` | `aplicar`: o `!$e->ca_cod` virou a guarda (mesmo ponto, antes de zerar títulos e criar os novos). |
| `app/Services/Suprimentos/SupFinanceiroService.php` | `titulo` (único ponto que lança parcela de contrato e liberação de retenção no `fluxo`): o `!$e->ca_cod` virou a guarda. |
| `tests/Unit/CentroCustoServicosTest.php` | Teste novo, isolado (SQLite em memória). |

Já guardados no passo anterior, sem nova mudança: `SupNotaService::lancar`, `PrjContratoService` (lançar etapa e aprovar aditivo com valor). Todos usam a mesma `CentroCustoGuarda`, então a mensagem e o log de auditoria são os mesmos em todo o ERP.

## O que ficou de fora de propósito
- **`SupContratoService`** (insere `sup_contrato_parcelas`): é o cronograma PREVISTO do contrato, sem movimentação financeira. O título só nasce na liberação da parcela, que passa por `SupFinanceiroService::titulo` (guardado).
- **`SupSolicitacaoService`**: tem a própria trava `!ca_cod`, mas é para numerar a solicitação, não para gerar financeiro. Não é guarda financeira e não foi tocado.
- **Comissão** (`com_comissoes`): previsão gravada no `ativar`, sem `fluxo`; já fica atrás da guarda do `ativar`.
- **Demais usos de `FluxoPonte`** (`baixados`, `titulo`, `titulos`, `atualizar`): só leitura/conferência.

## Validação
- `php -l` nos arquivos alterados: sem erro.
- **Teste novo:** 10 testes, 80 asserções, passando. Cobrem `ComRecebivelService::gerar`, `ComRenegociacaoService::aplicar` e `SupFinanceiroService::titulo` com `ca_cod` NULL, 0, `'0'`, negativo e inexistente (nada vai ao `fluxo`, nenhum recebível, `ca` sem linha nova); o caso válido passa pela guarda; e a **ordem no código-fonte** (a guarda antes da primeira gravação) em `ComContratoService::ativar`, `PrjContratoService` (lançar etapa e aditivo) e `SupNotaService::lancar`.
- **Suíte inteira:** 168 testes, 1 falha, a mesma de antes e que não é minha: `ExampleTest` (a rota `/` responde 302 para o login em vez de 200).
- **Base local `werk_prod_20261219`, só leitura** (sessão `transaction_read_only`): os três serviços bloqueiam o empreendimento 152 real (`ca_cod = 0`), `ca_cod` 2905 e `ca_cod` -1, com as mensagens esperadas. 15 comandos no banco, **0 de escrita**; `fluxo` 92.461, `com_recebiveis` 0, `sup_notas` 0 e `ca` 30, iguais antes e depois. O log registrou 9 bloqueios.

## Limites
- `ComContratoService::ativar` e os caminhos do `PrjContratoService` não foram executados de ponta a ponta: não há contrato, etapa nem aditivo na base local, e criá-los exigiria gravar dados. A cobertura deles é a conferência de ordem no código e a guarda testada isoladamente.
- Efeito prático: o empreendimento 152 (`ca_cod = 0`) não consegue ativar contrato de venda, gerar recebível, aplicar renegociação, liberar parcela ou retenção de contrato, lançar nota de compra, lançar etapa de projeto nem aprovar aditivo com valor, até a pendência do centro de custo (2905) ser tratada em `mig_vinculos_pendentes`.

---

# Financeiro, Fase 1: Contas a Receber (`fin_receber` e `fin_receber_parcelas`) (19/12/2026)

Implementado **só em `werk_prod_20261219` (porta 3308)**. Sem commit, push nem deploy. `3308/financeiro`, `werk_acesso` e a produção 192.168.2.254 não foram tocados. **Não** foram feitos: Contas a Pagar, `fin_baixas`, `fin_baixas_vinculos`, tela, rota nem migração da carteira histórica.

## Estrutura encontrada antes de implementar
`com_contratos` e `com_recebiveis` são InnoDB e estão **vazias** na base (o Comercial V2 ainda não foi usado). Contrato: `RASCUNHO`, `AGUARDANDO_ASSINATURA`, `ATIVO`, `CANCELADO`. Recebível: `valor_original`, `valor_recebido`, `fluxo_n`, `reneg_id`, `substituido_por`. **Reajuste não altera o recebível**: fica em `com_reajuste_calculos` (`vigente`, `valor_atualizado`). Auditoria existente: `com_historicos` (exige `emp_id`, que todo contrato do Comercial tem). Permissões existentes: `com_permissoes` (coluna `acao`) e `com_acessos` (por empreendimento).

## O que foi feito
1. **Backup antes de qualquer alteração:** `backup_3308_werk_prod_20261219_antes_fin_receber_20261219.sql`, 70.508.194 bytes (em `backups\fase0_dumps_20261219`, fora do git), SHA-256 `3891c6ce9fd37bdaa4cf2d644adfbd45dfe9467c3ba494f0ccf3aeb9a03f87dc`. Conferido contra o banco: 324 tabelas e 405.438 linhas, **0 divergências**. (É menor que o backup da carga só porque usa inserts em lote, não porque falte dado.)
2. **Migration** `database/migrations/2026_12_25_100000_create_fin_receber_tables.php`, aplicada **só com `--path`** (nunca `migrate` geral). Resultado: 324 para 326 tabelas, as duas novas vazias, registro de migrations 137 para 138. Nenhuma outra tabela mudou; checksums de `fluxo`, `cli`, `ca` e `reservas` idênticos.
3. **Serviço** `app/Services/Financeiro/FinReceberService.php` e **config** `config/fin.php`.
4. **Testes** `tests/Unit/FinReceberServiceTest.php` (SQLite em memória, 18 testes, 68 asserções).

## Estrutura das tabelas (InnoDB, utf8mb3)
- **`fin_receber`**: um cabeçalho por contrato. `chave` única `RC:COM_CONTRATO:{id}`, `contrato_id` único, `origem_tipo`/`origem_id` imutáveis, `emp_id`, `unidade_id`, `cli_cod` (sem FK, `cli` é MyISAM), `situacao` (`ATIVA`/`ENCERRADA`/`CANCELADA`), `versao`, usuário e timestamps. FKs: `emp_empreendimentos`, `com_contratos`, `emp_unidades`.
- **`fin_receber_parcelas`**: um envelope por recebível. `chave` única `RP:COM_RECEBIVEL:{id}`, **`recebivel_id` único** (vínculo único com a parcela original), **`fluxo_n` único** (um título do fluxo pertence a uma só parcela), `valor_original` **congelado na criação**, `valor_devido`, `valor_quitado`, `saldo`, `situacao` (`ABERTA`/`PARCIAL`/`QUITADA`/`SUBSTITUIDA`/`CANCELADA`), `reneg_id`, `substituida_por` (FK para a própria tabela), `versao`. FKs: `fin_receber`, `com_recebiveis`.
- Preparação para `fin_baixas` / `fin_baixas_vinculos`: `valor_quitado`, `saldo`, `fluxo_n` e `versao` já existem. As FKs dessas duas tabelas serão criadas quando elas existirem.

## Regras do serviço (`FinReceberService`)
- **`sincronizarContrato(empId, contratoId)`** (ação `fin_receber_sync`): cria ou atualiza o cabeçalho e as parcelas a partir de `com_recebiveis`. **Idempotente**: segunda chamada não grava, não audita e não muda `versao`. Em uma transação InnoDB; qualquer erro desfaz tudo.
  - Reaproveita `com_contratos`/`com_recebiveis`: não cria obrigação própria. Parcela de permuta (`NAO_FINANCEIRA`) não ganha envelope.
  - **Valores**: `valor_original` nunca muda; `valor_devido` espelha `com_recebiveis.valor_original`; `valor_quitado` espelha `valor_recebido` (baixa parcial vira `PARCIAL`, total vira `QUITADA`). **Reajuste não é copiado** (continua em `com_reajuste_calculos`, ligado pelo `recebivel_id`).
  - **Renegociação**: a parcela substituída vira `SUBSTITUIDA`, perde o `fluxo_n` no envelope (o título antigo foi zerado no fluxo), mantém o valor original e aponta `substituida_por` para a nova; `reneg_id` é espelhado.
  - Recusa, com mensagem clara, título do fluxo já usado por outra parcela e situação de recebível desconhecida (não espelha em silêncio).
  - Só aceita contrato `ATIVO` (ou `CANCELADO` que já tenha cabeçalho).
- **`conferirContrato`** (ação `fin_receber_ver`, só leitura): aponta `SEM_CABECALHO`, `SEM_PARCELA`, `VALOR_ORIGINAL_ALTERADO`, `DESATUALIZADO`, `QUITADA_COM_SALDO` (a baixa integral do Comercial com valor menor que o devido), `SALDO_NEGATIVO` e `PARCELA_ORFA`.
- **`contrato`** (ação `fin_receber_ver`, só leitura): cabeçalho, parcelas e totais (ignora substituídas e canceladas).
- **`CentroCustoGuarda`** roda antes de qualquer escrita; **permissão** pelas tabelas existentes, mais acesso por empreendimento; **auditoria** em `com_historicos` (entidade `FIN_RECEBER`, origem `FIN_RECEBER:sincronizar`, com usuário e IP) só quando algo muda.
- **Não altera o `fluxo`** (o serviço nem o consulta), `com_contratos`, `com_recebiveis`, `ComContratoService`, `ComReajusteService` nem `ComRenegociacaoService`.

## Validação
- **PHPUnit:** os 18 testes novos passam. Cobrem criação e vínculo único, idempotência, que `com_*` não muda, baixa parcial e total, renegociação (substituída e nova, com a nova vindo depois na ordem), cabeçalho encerrado e cancelado, bloqueio por `ca_cod` 0 e inexistente sem gravar nada, rollback quando o título do fluxo está duplicado, situação desconhecida, unicidade no banco, conferência, leitura sem escrita, permissão por ação (403), acesso por empreendimento, usuário fora da empresa e contrato de outro empreendimento. Suíte inteira: 186 testes, 1 falha, a mesma de antes e que não é minha (`ExampleTest`, rota `/` responde 302).
- **Estrutura na engine real (MySQL 8.4):** inseri 1 cabeçalho e 1 parcela com as FKs desligadas só nesta sessão, só nestas duas tabelas e **desfeitos por rollback**. O banco recusou `recebivel_id`, `fluxo_n`, `chave` e `contrato_id` repetidos. Depois do rollback as duas tabelas estão com 0 linhas e o `AUTO_INCREMENT` voltou a 1.
- **Serviço na base real, empreendimento 152 (`ca_cod = 0`):** `sincronizarContrato` é bloqueado pela guarda (422, "O empreendimento não tem centro de custo (ca) definido."), com 3 comandos no banco e **nenhuma escrita**, e o bloqueio fica no `laravel.log`.
- **Integridade final:** 326 tabelas, 405.439 linhas (a única diferença é a linha nova de `migrations`); `fluxo`, `cli`, `ca` e `reservas` com checksum idêntico; `com_recebiveis` e `com_contratos` com 0 linhas, como antes.

## Limites e pontos a decidir
- **Sincronização de ponta a ponta contra o MySQL não foi executada:** não há contrato nem recebível na base, e criá-los exigiria gravar dados (e consumir `AUTO_INCREMENT`) nas tabelas do Comercial. O comportamento está provado em SQLite e a estrutura na engine real; falta o teste real quando o primeiro contrato for ativado.
- **O envelope não é criado sozinho:** `ComContratoService::ativar` não chama o serviço (não mudei o Comercial). Hoje a sincronização é explícita. Ligar a ativação ao serviço, e as renegociações/baixas, é decisão para a próxima fase.
- **Sem tela, rota nem seeder de permissão:** as ações `fin_receber_ver` e `fin_receber_sync` valem para administradores; usuário comum precisa de linhas em `com_permissoes`. A tela de permissões ainda não lista essas ações.
- **`valor_devido` guarda uma cópia** do valor do recebível (decisão já recomendada); a conferência existe justamente para detectar deriva.
- **Pendência herdada:** o empreendimento 152 tem `ca_cod = 0`, então hoje não consegue sincronizar nenhum contrato até a pendência do centro de custo (2905) ser tratada.
- **Rollback desta fase:** restaurar o backup acima (ou apagar as duas tabelas, que estão vazias, e a linha da migration).

---

# Financeiro, Fase 2: ativação do contrato gera o Contas a Receber (19/12/2026)

Implementado e validado **só em testes isolados (SQLite em memória)**. Nenhuma tabela criada, nenhuma migration, nenhum dado gravado na base: `werk_prod_20261219` ficou idêntico (326 tabelas, 405.439 linhas, checksums de `fluxo`, `cli`, `ca` e `reservas` iguais). Sem commit, push nem deploy; produção não tocada. **Não** foram feitos Contas a Pagar, baixas nem migração histórica.

## O que mudou
| Arquivo | Mudança |
|---|---|
| `app/Services/Comercial/ComContratoService.php` | `ativar`: depois de gerar e conferir os `com_recebiveis`, e depois de o contrato virar `ATIVO` (mesma transação, `tx()` com compensações), chama `FinReceberService::espelharNaAtivacao($e, $cid)` e inclui `financeiro` (`receber_id`, `parcelas`) no histórico `CONTRATO ATIVADO`. Sem `try/catch`: qualquer falha desfaz a ativação inteira. |
| `app/Services/Financeiro/FinReceberService.php` | Corpo extraído para `espelhar()` (compartilhado). `sincronizarContrato` continua com permissão `fin_receber_sync` e transação própria. Novo `espelharNaAtivacao`: **sem permissão extra** (vale a de `ativar_contrato`), **recusa rodar fora de transação** (`LogicException`, para nunca gravar solto), chama `CentroCustoGuarda`, espelha e **confere o resultado** (`conferencia()`); se houver qualquer divergência, lança e impede a ativação. A auditoria usa a origem `FIN_RECEBER:ativacao`. |
| `tests/Unit/FinReceberTestCase.php` | Novo: esquema SQLite e helpers extraídos do teste da Fase 1 (sem mudar o que ele testa). |
| `tests/Unit/FinReceberAtivacaoTest.php` | Novo: 9 testes. |

Não alterei reajuste, renegociação, permuta, `ComRecebivelService`, `ComCarteiraService` nem o `fluxo`.

## Regras atendidas
- **Uma parcela financeira por recebível, sem duplicidade:** `recebivel_id` e `chave` únicos; repetir o espelho não grava nem audita de novo.
- **Mesma transação da ativação; falha impede a conclusão:** o espelho roda dentro do `tx()` de `ativar`. Falha de guarda, título do fluxo duplicado, situação de recebível desconhecida ou divergência na conferência desfaz tudo.
- **Efeito parcial no legado MyISAM:** a transação não desfaz `cli` nem `fluxo`. Quem os cria (`cliente()` e `FluxoPonte::lancar`) já registra a compensação em `$desfazer`; como o espelho vem **depois** deles, uma falha dele aciona essas compensações. O espelho só escreve em InnoDB, então não cria efeito novo no legado. Teste simula o legado com uma lista fora do rollback: após a falha, a lista fica vazia (compensação rodou), o contrato volta a `AGUARDANDO_ASSINATURA`, nenhum histórico e nenhum envelope ficam.
- **Preservação:** `valor_original`, origem, contrato, unidade e cliente espelhados; `com_recebiveis` não muda (testado).
- **`CentroCustoGuarda`:** já bloqueia no começo de `ativar` e de novo dentro do espelho.
- **Auditoria:** `com_historicos` com entidade `FIN_RECEBER` e origem `FIN_RECEBER:ativacao`, usuário e IP.

## Validação
- **PHPUnit:** os 9 testes novos passam (fora da transação recusa; ativação cria uma parcela por recebível sem exigir `fin_receber_sync`; idempotência; falha desfaz InnoDB e aciona compensação; centro de custo 0 e 2905 sem efeito parcial; situação desconhecida impede; contrato só de permuta cria cabeçalho sem parcelas; `com_recebiveis` intacto; e a **posição da chamada no código-fonte**: depois de `gerar`, de `conferir` e do contrato ficar `ATIVO`, antes do histórico final, dentro do `tx()` e sem `catch`). Os 18 da Fase 1 continuam passando. Suíte inteira: 195 testes, 1 falha, a mesma de antes (`ExampleTest`, rota `/` responde 302).

## O que NÃO foi validado
- **Ciclo real de ativação no MySQL:** não rodei. A base não tem contrato nem proposta, e o smoke existente (`tests/Smoke/comercial_etapa4.php`) grava em `fluxo` e `cli` (MyISAM, com limpeza manual) e consome `AUTO_INCREMENT` de tabelas com IDs preservados na carga. Ele também não conhece o espelho novo. Posso rodá-lo, com seu aval, depois de decidir: (1) trocar o `ca_cod = 0` do 152 numa transação desfeita; (2) aceitar o consumo de `AUTO_INCREMENT`; (3) incluir asserções do espelho no smoke.
- **`ativar()` inteiro em SQLite:** é monolítico (unidade, cliente, fluxo, permuta, CRM). Provei a composição (transação, compensação, ordem) e não a execução do método completo.

## Limites e próximos passos
- O espelho só nasce na ativação. **Baixa, renegociação e reajuste mudam `com_recebiveis` depois**: o envelope fica desatualizado até `sincronizarContrato` (manual) ser chamado; `conferirContrato` aponta a deriva. Ligar isso é a Fase 3 (junto com `fin_baixas`).
- Contratos já ativos antes desta fase não têm envelope (não migrei a carteira histórica); hoje a base não tem nenhum.
- Rollback: reverter a edição em `ComContratoService::ativar` (3 linhas e 1 `use`); o resto é aditivo.

---

# Ciclo completo de ativação com o espelho financeiro, em cópia isolada (19/12/2026)

Executado **somente em `werk_smoke_fin_20261219`** (banco novo na 3308, cópia de `werk_prod_20261219`). `werk_prod_20261219`, `3308/financeiro`, `werk_acesso` e a produção não foram alterados. Sem commit, push nem deploy.

## A cópia isolada
- **Origem do dump:** `werk_prod_20261219`, `werk_prod_20261219_origem_para_smoke_20261219.sql` (70.512.473 bytes, SHA-256 `bd7fd4788d8dcc4bd7934cc537c5c04f75fb9860198d1249f63a94c81f7cca79`, em `backups\fase0_dumps_20261219`, fora do git).
- **Conferência da cópia contra a origem:** 326 tabelas, 405.439 linhas, 329 FKs, engines iguais e checksums de `fluxo`, `cli`, `ca`, `reservas`, `com_historicos`, `emp_empreendimentos` e `emp_unidades` iguais. Repetida **depois** do smoke: continua idêntica.
- **Como o smoke chega nela:** variável de ambiente do processo (`DB_DATABASE_FINANCEIRO=werk_smoke_fin_20261219`); o `.env` do projeto não foi mexido.

## O que mudou no smoke (`tests/Smoke/comercial_etapa4.php`)
- **Trava de segurança:** recusa rodar (exit 2) se o nome da base não contiver `smoke`. Testado: sem o override ele recusou `werk_prod_20261219` sem gravar nada.
- **Centro de custo:** o empreendimento 152 (`ca_cod = 0` após a carga) passa a usar um `ca` real **dentro da transação do smoke** (desfeito no rollback), porque a `CentroCustoGuarda` exige um centro existente.
- **Falha no espelho, depois de gravar no legado:** novo cenário. O mapa de situações sem `RECEBIDA_NA_RESERVA` faz o espelho recusar o sinal **depois** de o cliente (`cli`) e os títulos (`fluxo`) já estarem gravados; o smoke confere que a compensação os removeu e que o rollback desfez recebíveis, razão do fluxo, comissão e histórico.
- **Seção do espelho:** cabeçalho, uma parcela por recebível, valores/saldos/origens, `fluxo_n`, sinal quitado, auditoria, conferência.
- **Idempotência:** sincronizar de novo não cria nem audita; o banco recusa duplicidade; baixa parcial vira `PARCIAL` com valor original preservado e a conferência fecha.
- **Resíduo:** retrato (contagem e checksum) de **todas as 52 tabelas MyISAM** antes e depois, mais contagens de `fin_*`, contratos, recebíveis, razão do fluxo e históricos. O `AUTO_INCREMENT` de `fluxo` e `cli` é informado.
- **Correção de um defeito antigo do smoke:** a limpeza de `cli` só apagava nomes com "Teste" e deixava o **cônjuge** ("Joao Conjuge") no legado. Foi a primeira execução que acusou isso (1 falha: `cli` com 2276 para 2277 linhas). A limpeza agora apaga todo cliente criado pela ativação (`N` e `Cod` acima do início).

## Resultado
- **1ª execução** (`smoke_etapa4_execucao_1.log`): 64 ok e 1 falha, exatamente o resíduo do cônjuge em `cli`. A cópia foi recriada do dump e conferida antes da 2ª.
- **2ª execução** (`smoke_etapa4_execucao_2.log`): **65 ok, 0 falhas**.
  - **Ativação:** contrato `ATIVO`, unidade `VENDIDA`, reserva `CONVERTIDA`, vaga `VENDIDA`, oportunidade `GANHO`.
  - **Recebíveis:** 45, um por parcela do contrato. O sinal de R$ 5.000,00 recebido na reserva não gera título. Os títulos mais o sinal somam o preço (R$ 550.000,00), todos com a conta de receita 132 e o centro de custo do empreendimento.
  - **Espelho:** 1 cabeçalho (`RC:COM_CONTRATO:{id}`) e **45 parcelas, sem duplicidade** (`RP:COM_RECEBIVEL:{id}`). Valor original, devido, quitado, saldo, origem, ordem, tipo, vencimento e `fluxo_n` iguais aos do recebível. Sinal `QUITADA` com saldo zero; demais `ABERTA`. **Saldo total R$ 545.000,00 = preço menos sinal**. Conferência sem divergências.
  - **Auditoria:** uma linha `FIN_RECEBER` com origem `FIN_RECEBER:ativacao` e usuário 1, e a referência `financeiro` no histórico `CONTRATO ATIVADO`.
  - **Idempotência:** segunda sincronização sem criar nem atualizar nada; o banco recusa segunda parcela do mesmo recebível e segundo cabeçalho do contrato.
  - **Falha simulada:** a ativação foi recusada com mensagem clara, `cli` voltou a 2.276 e `fluxo` a 92.461 linhas, e unidade, contrato e reserva voltaram aos estados anteriores, sem espelho.

## Resíduo no `fluxo` e no `cli`
- **Conteúdo:** nenhum. Retrato idêntico nas 52 tabelas MyISAM; `fluxo` com `N` máximo 109.834 e `cli` com `N` máximo 2.349, iguais aos do início. A limpeza apagou 44 títulos do `fluxo` e 2 clientes (comprador e cônjuge).
- **`AUTO_INCREMENT` (único resíduo, sem como desfazer):** `fluxo` 109.835 para 109.923 e `cli` 2.350 para 2.356. Existe só na cópia; uma ativação real no `werk_prod_20261219` também o consumiria.
- **Arquivos:** o smoke grava PDFs de assinatura no disco (`storage`); os 7 criados foram removidos pela própria limpeza.

## Bancos que não mudaram
`werk_prod_20261219`: 326 tabelas e 405.439 linhas, checksums de `fluxo`, `cli`, `ca` e `reservas` iguais ao de antes. `3308/financeiro`: 399.969 linhas (a mesma contagem da Fase 0). `werk_acesso`: 19 tabelas e 406 linhas.

## Limites
- O smoke roda com o administrador (usuário 1); usuário comum com só `ativar_contrato` está provado no teste isolado, não aqui.
- Os testes `com_*` usam 1 contrato; o ciclo não cobre renegociação nem reajuste definitivo sobre o espelho (Fase 3).
- A cópia `werk_smoke_fin_20261219` continua na 3308 (ocupa o espaço do dump restaurado). Pode ser apagada quando você quiser.

---

# Exclusão da base descartável `werk_smoke_fin_20261219` (19/12/2026)

Autorizada pelo usuário, **somente** essa base, na porta 3308.

- **Conferido antes de excluir:** o dump original `werk_prod_20261219_origem_para_smoke_20261219.sql` (70.512.473 bytes) bate com o SHA-256 `bd7fd4788d8dcc4bd7934cc537c5c04f75fb9860198d1249f63a94c81f7cca79` (`sha256sum -c`: OK). Os dois logs estão no disco: `smoke_etapa4_execucao_1.log` (64 ok, 1 falha: o resíduo do cônjuge em `cli`, já corrigido) e `smoke_etapa4_execucao_2.log` (65 ok, 0 falhas). O smoke corrigido (`tests/Smoke/comercial_etapa4.php`) está no projeto, com a trava de nome e a limpeza total do `cli`, e passa em `php -l`.
- **Excluída:** `DROP DATABASE werk_smoke_fin_20261219`. A base tinha 326 tabelas e 405.439 linhas. Bancos da 3308: 15 antes, 14 depois.
- **Não alterados (contagem antes e depois):** `werk_prod_20261219` (326 tabelas, 405.439 linhas), `financeiro` (331 tabelas, 399.969 linhas) e `werk_acesso` (19 tabelas, 406 linhas). A produção 192.168.2.254 não foi acessada. Os demais bancos da instância não foram lidos.
- **Mantidos no disco** (fora do git, com dados reais): o dump, os dois logs e os backups anteriores em `backups\fase0_dumps_20261219`. Uma nova cópia se recria a partir do dump em poucos minutos.

---

# Financeiro, Fase 3: plano curto (sincronizar reajustes, renegociações e baixas com `fin_receber_parcelas`) (19/12/2026)

**Só plano. Nada foi implementado nem alterado.** Base-alvo: `werk_prod_20261219`; testes e smoke só em cópia isolada.

## Onde o `com_recebiveis` muda depois da ativação (e o espelho hoje não acompanha)
| Evento | Quem escreve | O que muda | Espelho hoje |
|---|---|---|---|
| Renegociação aplicada | `ComRenegociacaoService::aplicar` | antigos viram `SUBSTITUIDA`, nascem novos com `reneg_id`, títulos antigos zerados no `fluxo` | só com `sincronizarContrato` manual |
| Baixa do financeiro | `ComCarteiraService::sincronizar` | `ABERTA` vira `RECEBIDA`, com `valor_recebido` e `data_baixa` lidos do `fluxo` | idem |
| Liquidação de permuta | `ComPermutaService::acao` | `valor_recebido` e situação do recebível | idem |
| Reajuste definitivo | `ComReajusteService::calcular` | **não altera o recebível**: grava linha nova em `com_reajuste_calculos` (`vigente`) | não existe vínculo |

## Proposta em três passos (cada um com backup, testes isolados e smoke na cópia)
1. **Fase 3.1, renegociação, permuta e baixa total (sem tabela nova).** Extrair em `FinReceberService` um ponto de entrada interno `espelharEmTransacao` (como o da ativação, sem permissão extra, recusa fora de transação, chama `CentroCustoGuarda` e confere o resultado) e chamá-lo, **na transação do dono**, ao fim de `aplicar`, de `ComCarteiraService::sincronizar` (por contrato afetado) e da liquidação de permuta. Contrato ativo sem envelope é criado na hora (corrige sozinho a carteira ativada antes da Fase 2). O espelho já sabe `SUBSTITUIDA`, `substituida_por`, `reneg_id`, `PARCIAL` e `QUITADA` (testado). Quem não mexo: as regras de reajuste, renegociação e permuta.
2. **Fase 3.2, reajuste.** Migration **aditiva** em `fin_receber_parcelas`: `reajuste_calculo_id` (FK para `com_reajuste_calculos`), `valor_atualizado`, `correcao`, `juros`, `multa`. `ComReajusteService::calcular(definitivo)` chama o espelho, que copia o cálculo `vigente` de cada parcela. `valor_original` e `valor_devido` **não mudam** (o reajuste não é aplicado ao recebível nem ao `fluxo` hoje); o corrigido fica ao lado, com a referência à memória de cálculo.
3. **Fase 3.3, baixas em modo sombra.** Criar `fin_baixas` e `fin_baixas_vinculos` (as seis tabelas aprovadas; InnoDB). Cada baixa que o `ComCarteiraService` reconhece vira uma `fin_baixas` com chave idempotente `FLUXO:{fluxo_n}:{DataPagto}` e um vínculo por parcela, com principal, `fluxo_n_pago` e `valor_fluxo_antes`. **O `fluxo` continua dono**: nesta fase `fin_baixas` só **registra** o que o legado já baixou, sem escrever no `fluxo`; escrita pelo SisWerk (baixa nova, split, estorno com compensação) fica para a Fase 4.

## Regras valem para os três passos
- **Falha do espelho impede a operação do dono**, igual à ativação: transação InnoDB, compensação do MyISAM já registrada pelo dono, nada de efeito parcial.
- Idempotência por chave e vínculo único; auditoria em `com_historicos` (`FIN_RECEBER`, origem por evento); `CentroCustoGuarda` reaproveitada; permissões das ações existentes.
- Sem tocar em `fluxo`, `cli`, `ca` e `reservas`; migrations só com `--path`.

## Riscos a tratar
- `ComCarteiraService` marca **qualquer** baixa como integral, mesmo quando o valor pago difere do devido (a conferência já mostra `QUITADA_COM_SALDO`). A baixa parcial feita na tela legada cria no `fluxo` uma linha de saldo que o `com_recebiveis` não conhece. Proposta: **detectar e relatar**, nunca ligar sozinho.
- O hook em `ComCarteiraService` roda em lote por empreendimento: um contrato com espelho recusado bloquearia a baixa do lote inteiro. Decidir entre bloquear tudo (mais seguro) ou isolar por contrato.
- `valor_quitado` só vira soma dos vínculos na Fase 3.3; até lá continua espelhando `valor_recebido`.
- O smoke consome `AUTO_INCREMENT` de `fluxo` e `cli` (só na cópia).

## Decisões que preciso de você
1. Falha do espelho bloqueia sempre a operação do dono (recomendado), inclusive a baixa em lote?
2. Reajuste: guardar o corrigido ao lado, sem mexer em `valor_devido` (recomendado), ou o corrigido passa a ser o devido?
3. Baixa em modo sombra primeiro (recomendado), ou já escrever baixas novas no `fluxo` com compensação?
4. Baixa parcial do legado: só relatar (recomendado) ou propor ligação assistida?
5. Começar pela Fase 3.1 (menor risco e já cobre ativados antes da Fase 2)?

---

# Financeiro, Fase 3.1: renegociação, permuta e baixa em lote espelhadas no Contas a Receber (19/12/2026)

Implementada só no código e validada em testes isolados e em **cópia descartável** (`werk_smoke_fin31_20261219`, 3308). Nenhuma tabela nova, nenhuma migration, nenhum dado de `werk_prod_20261219`, `financeiro`, `werk_acesso` ou produção foi alterado. Sem commit, push ou deploy.

## O que mudou no código
| Arquivo | Mudança |
|---|---|
| `FinReceberService` | Novo ponto de entrada `espelharEmTransacao($e, $cid, $origem, $evento, ?$soRecebivel)`: recusa fora de transação, cria o espelho **sob demanda** (contrato ativo sem envelope ganha cabeçalho e parcelas, sem duplicar), chama `CentroCustoGuarda` e confere o resultado. Conferência com **gravidade**: ERRO bloqueia a operação; AVISO (`QUITADA_COM_SALDO`, `SALDO_NEGATIVO`, ex.: juros pagos a mais) só informa. A ativação passou a usar o mesmo ponto de entrada. |
| `ComRenegociacaoService::aplicar` | Chama o espelho na mesma transação, depois de `aplicar()` gravar o legado. Falha desfaz o InnoDB e aciona as compensações do `fluxo`. |
| `ComPermutaService::acao('liquidar')` | Chama o espelho depois de atualizar o recebível e antes de marcar a permuta LIQUIDADA. |
| `ComCarteiraService::sincronizar` | Reescrito: **cada título em transação própria**. Falha do espelho volta só aquele título e entra em `falhas`; os demais seguem. **Baixa parcial não quita**: grava só `valor_recebido`, a parcela segue ABERTA/PARCIAL e entra em `parciais`; a linha residual do `fluxo` **não é ligada** a nada. O retorno ganhou `parciais` e `falhas`; a auditoria do lote (`CARTEIRA: BAIXAS SINCRONIZADAS DO FINANCEIRO`) leva as duas listas. O serviço não escreve no `fluxo`. |

## Defeito encontrado pelo smoke e corrigido
`com_recebiveis.substituido_por` guarda o **id da renegociação**, não de um recebível. O espelho (Fase 1) o tratava como id de recebível e podia ligar a parcela antiga a uma parcela alheia de mesmo número. Agora a parcela antiga recebe `reneg_id` da renegociação e `substituida_por` aponta para a **primeira parcela criada por ela**. Teste de regressão: `test_substituida_por_usa_a_renegociacao_e_nao_confunde_com_recebivel_de_mesmo_id`. Nenhum dado real foi afetado (não havia renegociação aplicada em `werk_prod_20261219`).

## Validação
- **Testes isolados:** 215 testes, 1 falha (`ExampleTest`, pré-existente: rota `/` responde 302). Novos: `FinReceberFase31Test` (20 testes) cobrindo recusa fora de transação, espelho sob demanda e idempotente, permissão da operação de origem, renegociação com valor original preservado, falha com compensação do legado, permuta total e parcial, baixa total, parcial, a mais, falha isolada, centro de custo inválido, `fluxo` intacto, permissões e a posição das chamadas no código-fonte.
- **Smoke em cópia descartável:** `tests/Smoke/financeiro_fase31.php` (recusa rodar se o nome da base não contiver `smoke`). Cópia restaurada do dump de `werk_prod_20261219` (SHA-256 `bd7fd478…ca79`, conferido), idêntica à origem: 326 tabelas, 405.439 linhas. **Execução final: 30 ok, 0 falhas** (`smoke_fase31_execucao_2.log`). A 1ª execução (29 ok, 1 falha) revelou o defeito acima.
  - **Baixa em lote:** 1 baixado, 1 parcial, 1 falha isolada com motivo claro; título com falha voltou atrás e foi baixado no lote seguinte; repetir é idempotente; o `fluxo` ficou com o mesmo checksum.
  - **Falha após gravar no legado:** a renegociação já tinha neutralizado os títulos antigos e criado os novos no `fluxo` (MyISAM) quando o espelho recusou; a compensação restaurou os antigos e removeu os novos, e o InnoDB (renegociação APROVADA, recebíveis, razão, histórico, espelho) voltou ao estado anterior.
  - **Depois de corrigido:** aplicada com 3 parcelas SUBSTITUIDA (valor original preservado, ligadas à substituta) e 6 novas, sem duplicidade, conferência sem erro, auditoria `FIN_RECEBER:renegociacao`, reaplicar não muda nada.
  - **Resíduo:** retrato das 52 tabelas MyISAM idêntico ao início; só `AUTO_INCREMENT` consumido na cópia (fluxo 109.892→109.949, cli 2.351→2.352).
- **Bancos reais:** `werk_prod_20261219` 326/405.439, `financeiro` 331/399.969 e `werk_acesso` 19/406, iguais ao de antes; checksums de `fluxo`, `cli`, `ca` e `reservas` idênticos.

## Limites
- **Permuta:** o smoke não monta o fluxo completo de bens e documentos; a liquidação está coberta só pelos testes isolados.
- **Baixa parcial legada:** a linha de saldo criada pela tela legada continua sem origem comprovada e fica só relatada. Falta decidir uma ligação assistida.
- **Baixa em lote:** com o centro de custo inválido (`ca_cod` 0, como no empreendimento 152) cada título falha e nada é baixado. É o bloqueio pedido, mas a carteira legada desse empreendimento não sincroniza até o 2905 ser tratado.
- **Escrita:** o espelho continua sem escrever no `fluxo`; baixa nova, split e estorno (`fin_baixas`) ficam para a Fase 4.
- A cópia `werk_smoke_fin31_20261219` continua na 3308; só se apaga com autorização.

---

# Exclusão da cópia descartável `werk_smoke_fin31_20261219` (19/12/2026)

Autorizada pelo usuário, **somente** essa base, na porta 3308.

- **Preservado e conferido antes:** o dump original `werk_prod_20261219_origem_para_smoke_20261219.sql` (70.512.473 bytes) bate com o SHA-256 `bd7fd4788d8dcc4bd7934cc537c5c04f75fb9860198d1249f63a94c81f7cca79` (`sha256sum -c`: OK). Os dois logs estão no disco: `smoke_fase31_execucao_1.log` (29 ok, 1 falha: o defeito do `substituido_por`, já corrigido) e `smoke_fase31_execucao_2.log` (30 ok, 0 falhas). O smoke corrigido `tests/Smoke/financeiro_fase31.php` passa em `php -l`, tem a trava de nome e o filtro corrigido; uma cópia foi guardada em `backups\fase0_dumps_20261219\financeiro_fase31.smoke_preservado.php`.
- **Excluída:** `DROP DATABASE werk_smoke_fin31_20261219` (326 tabelas, 405.439 linhas). Bancos da 3308: 15 antes, 14 depois.
- **Não alterados (contagem antes e depois):** `werk_prod_20261219` (326 tabelas, 405.439 linhas), `financeiro` (331 tabelas, 399.969 linhas) e `werk_acesso` (19 tabelas, 406 linhas). A produção não foi acessada.

---

# Financeiro, Fase 3.2: plano curto (reajuste definitivo sincronizado com `fin_receber_parcelas`) (19/12/2026)

**Só plano. Nada foi implementado nem alterado.** Base-alvo: `werk_prod_20261219`; testes e smoke só em cópia isolada.

## Como o reajuste funciona hoje (leitura do código e da base)
- `ComReajusteService::calcular(definitivo=true)` roda numa transação, só para contrato ATIVO com regra, e calcula só recebíveis **ABERTA** vencidos até a data de referência. Cada resultado é uma linha **nova** em `com_reajuste_calculos` (chave SHA-256 idempotente, `vigente=1`; a anterior da mesma parcela vira `vigente=0`), com memória completa. Índice ausente, juros sem modalidade ou regra pendente **bloqueiam** o definitivo.
- O cálculo **não altera** `com_recebiveis`, a parcela espelho nem o `fluxo`: a carteira e o título continuam no `valor_original`. Hoje o espelho não sabe que existe reajuste.
- Colunas do cálculo: `valor_original`, `indice`, `indice_base`, `indice_aplicado`, `fator`, `correcao`, `taxa_adicional_pct`, `juros`, `multa`, `mora`, `abatimentos`, `valor_atualizado`, `fase`, `data_referencia`, `regra_versao`, `vigente`. FKs para contrato, empreendimento e recebível.
- **Estado dos dados em `werk_prod_20261219`:** `com_reajuste_calculos`, `com_reajuste_regras`, `com_reajuste_eventos` e `com_indice_valores` têm **0 linhas**; `com_indices` tem 5 códigos (CUB-SC, IGP-M, INCC, INPC, IPCA) sem valores. O legado tem `cub` (182), `moeda_ptax` (1.031) e `moedas` (4), ainda sem mapeamento para `com_indices`. Ou seja: **nenhum reajuste definitivo roda hoje**, por falta de índice, e é o bloqueio esperado (decisão já tomada: índice ausente só simula).

## Proposta (um passo, aditivo)
1. **Migration aditiva** em `fin_receber_parcelas` (`--path`, InnoDB, backup antes): `reajuste_calculo_id` (FK nula para `com_reajuste_calculos`), `valor_atualizado`, `correcao`, `juros`, `multa`, `mora`, `abatimentos`, `reajuste_ref` (data de referência) e `saldo_atualizado` (= `valor_atualizado` − `valor_quitado`). **`valor_original`, `valor_devido` e `saldo` não mudam** (continuam batendo com `com_recebiveis`, a carteira e o `fluxo`).
2. **Ligação:** o espelho lê, por recebível, o cálculo `vigente=1` e copia os campos. `ComReajusteService::calcular(definitivo)` chama `FinReceberService::espelharEmTransacao(..., 'ComReajusteService::calcular', 'reajuste')` ao fim da transação, por contrato. Falha do espelho (ERRO) desfaz o cálculo inteiro; como o reajuste não escreve no `fluxo`, não há compensação MyISAM.
3. **Conferência:** nova divergência `REAJUSTE_DESATUALIZADO` (ERRO) quando a parcela aponta para um cálculo que deixou de ser vigente; a parcela sem cálculo continua sem campos de reajuste. Auditoria em `com_historicos` com origem `FIN_RECEBER:reajuste`, só quando muda.
4. **Idempotência:** o mesmo cálculo (mesma chave) não muda o espelho; um cálculo novo troca `reajuste_calculo_id` e incrementa a versão da parcela; parcela quitada ou substituída mantém o último cálculo como histórico.
5. **Não faz:** não grava no `fluxo`, não altera a cobrança, não recalcula nem muda regras de reajuste, renegociação ou permuta.

## Validação prevista
- **Testes isolados (SQLite):** espelho copia o vigente, troca ao haver novo cálculo, idempotente, parcela sem cálculo intacta, conferência acusa cálculo superado, falha do espelho desfaz o cálculo, centro de custo inválido bloqueia.
- **Smoke em nova cópia descartável** (sem apagar a anterior sem autorização): cria regra, evento e valores de índice **de teste dentro da transação**, calcula definitivo, confere o espelho e o `fluxo` (checksum igual), repete (idempotência), calcula com nova data (troca o vigente), bloqueia por índice ausente e mostra falha com rollback.

## Riscos
- Os motores Werk e SisWerk não são equivalentes (base de cálculo, pós-chaves, arredondamento); o valor corrigido só vale para a carteira do Comercial V2.
- `valor_atualizado` é informativo enquanto o título do `fluxo` não for atualizado: quem cobra no banco continua cobrando o valor do título. Atualizar o título é Fase 4 (escrita no `fluxo`, com `fin_baixas`).
- Renegociar parcela reajustada: hoje a elegibilidade usa o valor do recebível, sem o corrigido.
- Sem dados reais (0 contratos, 0 regras, 0 índices), só há prova em cópia com dados de teste.

## Decisões que preciso de você
1. O `valor_devido` continua o original, com o corrigido ao lado (recomendado), ou passa a ser o corrigido?
2. Importar antes o CUB (182) e o PTAX (1.031) legados para `com_indice_valores` pelo `ComIndiceService`? Preciso do mapeamento (CUB-SC e demais) e de quem valida.
3. A renegociação sobre parcela reajustada usa o valor original (hoje) ou o atualizado?
4. Confirma que a Fase 3.2 **não** atualiza o título do `fluxo` (fica para a Fase 4)?

---

# Financeiro SisWerk: Fase 3.2 (reajuste definitivo no espelho do Contas a Receber)

Data: 19/12/2026. Escopo: só a Fase 3.2, conforme as quatro decisões aprovadas. Sem commit, push nem deploy. A produção (192.168.2.254), o `3308/financeiro` e o `werk_acesso` não foram alterados. Não houve `migrate` geral: a única migration foi aplicada com `--path`.

## 1. O que foi implementado

| Item | Arquivo | O que faz |
|---|---|---|
| Migration aditiva | `database/migrations/2026_12_26_100000_add_reajuste_to_fin_receber_parcelas.php` | Acrescenta a `fin_receber_parcelas` nove colunas nulas: `reajuste_calculo_id` (FK para `com_reajuste_calculos`), `reajuste_ref`, `valor_atualizado`, `correcao`, `juros`, `multa`, `mora`, `abatimentos` e `saldo_atualizado`. Só age onde a tabela existe e a coluna ainda não. `down()` vazio (convenção do projeto) |
| Espelho do reajuste | `FinReceberService` | Lê o cálculo vigente (`vigente = 1`) de cada recebível e copia os campos ao lado. Sem a migration, o espelho funciona como antes (detecção por esquema) |
| Ponto de ligação | `ComReajusteService::calcular` | No definitivo, chama `espelharEmTransacao` na mesma transação, depois de gravar os cálculos e antes da auditoria. Se o espelho recusar, o cálculo não é gravado |
| Renegociação | `ComRenegociacaoService` | Parte do saldo atualizado, registra o reajuste nos parâmetros e bloqueia a aplicação enquanto o reajuste não estiver reconciliado com o título do financeiro |

**Decisão 1 (valores preservados).** `valor_original`, `valor_devido` e `saldo` não mudam. O reajuste fica em colunas próprias. O `valor_atualizado` do cálculo já vem líquido dos abatimentos que existiam na data do cálculo (`corrigido + juros + multa + mora − abatimentos`). Por isso:

`saldo_atualizado = valor_atualizado + abatimentos − valor_quitado de hoje` (0 se quitada ou substituída; nunca negativo)

Sem essa correção, o recebido seria descontado duas vezes. Achei isso lendo `ComReajusteService::calcularParcela` antes do smoke e corrigi, com teste próprio.

**Decisão 3 (renegociação).**
- **Valor da parcela:** `elegiveis` usa o saldo atualizado quando há reajuste vigente. Informa `valor_original`, o valor atualizado, os encargos e se está reconciliado.
- **Título do fluxo:** o título confere se estiver igual ao valor original ou igual ao valor atualizado vigente. Qualquer outro valor continua sendo recusado ("Valor do título difere do recebível").
- **Simulação e aprovação:** seguem permitidas. O reajuste entra nos parâmetros da simulação, e portanto no hash dela, e no termo aditivo.
- **Aplicar:** antes de gravar qualquer coisa no legado, exige reconciliação: título do fluxo igual ao valor atualizado, ou nenhuma diferença a cobrar. Senão, bloqueia com a lista das parcelas.
- **Revalidação:** `revalidar` passa a comparar com o saldo atualizado vigente. Um cálculo novo desde a simulação a torna "desatualizada".

**Decisão 4.** Nada grava no `fluxo` e nada gera cobrança. A atualização do título é Fase 4.

**Comportamento herdado que não mudei.** O reajuste só calcula recebíveis `ABERTA` vencidos até a data de referência. O índice ausente continua bloqueando o definitivo.

## 2. Mapeamento CUB/PTAX × `com_indices` (só leitura; nada importado)

Estrutura do legado, em `werk_prod_20261219`: `moedas` (id, simbolo, defasagem), `moeda_ptax` (moeda_id, data no dia 1, ano, mes, valor) e `cub` (ano, mes, valor_cub). A tabela `moeda_ptax` guarda os valores mensais de cada moeda da empresa; não é o PTAX do Banco Central. `com_indice_valores` tem 0 linhas.

| Legado | Linhas e período | `com_indices` | Formato | Observação |
|---|---|---|---|---|
| `cub` e `moeda_ptax` moeda 1 ("Cub") | 182 meses, 2011-11 a 2026-12, sem lacuna, sem duplicata e sem valor zerado. As duas tabelas coincidem nos 182 meses | `CUB-SC` (VALOR) | Número-índice em R$ | **Já funciona sem importar**: `ComIndiceService::valor('CUB-SC')` cai na tabela legada `cub` quando não há valor vigente |
| `moeda_ptax` moeda 2 ("INCC") | 71 meses, 2021-01 a 2026-12; falta **2025-12** | `INCC` (VALOR) | Número-índice (850,495 a 1.305,59) | Compatível. Precisa do valor de 2025-12 antes de qualquer reajuste que cruze esse mês |
| `moeda_ptax` moeda 3 ("IGPM") | 389 meses, 1994-07 a 2026-11, sem lacuna | `IGP-M` (**VARIACAO**) | Número-índice acumulado (96,2 a 1.259,65) | **Não compatível direto**: o SisWerk espera a variação mensal em %. Exige conversão `valor(t) / valor(t−1) − 1`, com o primeiro mês sem variação |
| `moeda_ptax` moeda 4 ("IPCA") | 389 meses, 1994-07 a 2026-11, sem lacuna | `IPCA` (**VARIACAO**) | Número-índice acumulado (915,93 a 7.734,33) | Mesma conversão do IGP-M |
| (sem equivalente) | n/a | `INPC` | n/a | Não existe no legado |

Uso nas vendas: `reservas.moeda_id` = 0 (sem moeda) em 218 reservas, 1 (CUB) em 111, 2 (INCC) em 11, 3 (IGPM) em 2 e 4 (IPCA) em 1. O CUB cobre quase toda a carteira indexada.

`moedas.defasagem` (CUB 0, INCC 0, IGPM 1, IPCA 2) é atraso de publicação, e no SisWerk a defasagem fica na regra de cada contrato (`defasagem_meses`), não no índice. Não deve ser importada junto com os valores.

**Pontos que preciso que você valide antes de qualquer importação:**
1. A competência do legado (`ano`/`mes`, data no dia 1) é o **mês de referência** do índice ou o mês em que foi publicado? Um deslocamento de um mês muda todo reajuste.
2. A série "INCC" do legado é o INCC-M da FGV (o `com_indices.INCC` diz "INCC-M")? Ou é INCC-DI?
3. Confirma a conversão do IGP-M e do IPCA de número-índice para variação mensal? A alternativa é mudar o formato do índice no SisWerk, o que afeta `fator()`.
4. Quem fornece o INCC de 2025-12, que falta no legado?
5. Em `com_indice_valores`, `fonte` e `publicacao` seriam preenchidos com "legado `moeda_ptax`" e sem data de publicação. Serve?

Nada foi importado. A importação, quando autorizada, deve passar por `ComIndiceService::lancar` para manter revisão, histórico e auditoria.

## 3. Validação

**Testes isolados (SQLite em memória).** `tests/Unit/FinReceberFase32Test.php`, com 20 testes e 62 asserções, passando. Cobrem:
- cópia do cálculo vigente sem tocar `valor_original`, `valor_devido` e `saldo`;
- troca do vigente quando há cálculo novo, e idempotência;
- saldo atualizado: quitada e substituída zeram, nunca negativo, e o valor atualizado líquido de abatimentos não desconta o recebido duas vezes;
- conferência acusando cálculo superado;
- `com_reajuste_calculos` e `com_recebiveis` intactos depois do espelho;
- falha do espelho desfazendo o cálculo, e centro de custo inválido sem efeito parcial;
- base sem a migration funcionando como antes;
- posição da chamada em `calcular` e ausência de acesso ao `fluxo`;
- renegociação: saldo atualizado, título já atualizado, título com valor estranho recusado, reajuste nos parâmetros, bloqueio sem reconciliação, revalidação e posição da guarda antes de gravar no legado.

Suíte inteira: 235 testes, 1259 asserções e 1 falha, que é o `ExampleTest` padrão do Laravel (a rota `/` responde 302 em vez de 200), anterior a esta fase.

**Smoke em cópia descartável.** `tests/Smoke/financeiro_fase32.php`, que só roda se o nome do banco contiver `smoke`. Copia salva em `backups\fase0_dumps_20261219\financeiro_fase32.smoke_preservado.php`.
- **Cópia:** `werk_smoke_fin32_20261219` (3308), restaurada do dump `werk_prod_20261219_origem_para_smoke_20261219.sql`, SHA-256 `bd7fd4788d8dcc4bd7934cc537c5c04f75fb9860198d1249f63a94c81f7cca79`, conferido antes. A migration foi aplicada só nela.
- **Dados de teste:** regra de reajuste (INCC, base 2026-10) e índices de 2026-10, 11 e 12 criados dentro da transação. Seis mensais com vencimento antecipado, uma delas com recebimento parcial. Tudo desfeito no rollback.
- **Resultado final:** **36 ok, 0 falhas**, em `smoke_fase32_execucao_2.log`. A primeira execução (`_1.log`) teve 35 ok e 1 falha. A falha foi do meu roteiro: reutilizei o nome de uma variável que o fecho usa para comparar o histórico. Não era defeito do produto.

| Prova | Resultado |
|---|---|
| Índice ausente (INCC 2026-12) | Definitivo bloqueado com a pendência clara. Nada gravado: cálculos, espelho e recebíveis iguais |
| Definitivo com índice | 6 cálculos vigentes (um por parcela vencida), cada parcela aponta para o seu, com valor, correção, multa, mora e data copiados |
| Valores preservados | `valor_original`, `valor_devido`, `saldo`, `valor_quitado` e situação do espelho idênticos aos de antes |
| Recebimento parcial | Parcela `PARCIAL`, abatimento igual ao recebido e saldo atualizado igual ao valor atualizado (sem desconto duplo) |
| `fluxo` e `com_recebiveis` | Checksum idêntico antes e depois do reajuste |
| Auditoria | Uma linha `FIN_RECEBER:reajuste` com o usuário 1 |
| Idempotência | Repetir o mesmo cálculo e sincronizar não grava nada |
| Cálculo novo | Cálculos anteriores preservados sem alteração (só deixaram de ser vigentes). O espelho aponta para o novo e a versão da parcela sobe |
| Falha do espelho | Valor original adulterado: o definitivo é recusado, sem cálculo novo, e espelho e histórico ficam como antes |
| Renegociação (parcelas reajustadas) | Entram pelo saldo atualizado e a simulação soma exatamente o saldo atualizado (R$ 21.559,98) |
| Aplicar sem reconciliação | **Bloqueado** com a mensagem por parcela. Antes de gravar: `fluxo`, recebíveis e espelho intactos |
| Renegociação (parcelas sem reajuste) | Aplica normalmente: 3 parcelas substituídas e 6 novas, sem duplicidade (Fase 3.1 preservada) |
| Resíduo | As 52 tabelas MyISAM ficaram idênticas (linhas e checksum). Só o `AUTO_INCREMENT` da cópia avançou: `fluxo` 109.885 → 109.935 e `cli` 2.351 → 2.352 |

## 4. Aplicação em `werk_prod_20261219` (3308)

- **Backup antes:** `backup_3308_werk_prod_20261219_antes_fase32_20261219.sql`, 70.512.473 bytes, **SHA-256 `6c53f5bba7aa247e7a02e466fda010b90a6e250fa7d802ee9d6e0cc70ece8212`**. O `sha256sum -c` deu OK, com 326 `CREATE TABLE` e a linha "Dump completed". Sem saída de erro.
- **Migration:** aplicada com `--database=financeiro --path=database/migrations/2026_12_26_100000_add_reajuste_to_fin_receber_parcelas.php --force`. As 9 colunas existem, a FK `fin_rec_parc_fk_reaj` aponta para `com_reajuste_calculos`, a engine é InnoDB e há 0 órfãos.
- **Antes e depois, nos três bancos (retratos em `retrato_antes_fase32.json` e `retrato_depois_fase32.json`):**
  - `werk_prod_20261219`: a única diferença é a linha nova em `migrations`, de 138 para 139 (405.439 para 405.440 linhas). As 326 tabelas e os checksums de `fluxo`, `cli`, `ca` e `reservas` são idênticos.
  - `financeiro` (331 tabelas, 399.969 linhas) e `werk_acesso` (19 tabelas, 406 linhas): idênticos em contagens e checksums.
- **Dados:** `fin_receber` e `fin_receber_parcelas` seguem com 0 linhas; `com_reajuste_calculos`, regras, eventos e `com_indice_valores` seguem vazios. Nenhum dado legado foi tocado.

## 5. Limites e riscos

- **Sem prova com dados reais.** A base não tem contrato, regra, evento nem valor de índice em `com_indice_valores`. A prova é em cópia com dados de teste. O CUB-SC funciona pelo fallback para a tabela legada `cub`, mas isso só foi exercitado pelo código, não por um contrato real.
- **O valor atualizado é informativo.** Quem cobra no banco continua cobrando o valor do título do `fluxo`. Enquanto o título não for atualizado (Fase 4), toda parcela reajustada ficará "não reconciliada" e a renegociação dela ficará bloqueada. É o comportamento pedido, mas na prática **nenhuma parcela com reajuste vigente pode ser renegociada até a Fase 4**.
- **Caminho de sucesso com reajuste não rodou no smoke.** Provar que a aplicação passa quando o título já está atualizado exigiria alterar o `fluxo` (MyISAM, sem rollback). Está coberto só pelos testes isolados.
- **Reajuste de parcela com recebimento parcial.** O cálculo desconta o recebido (abatimento), mas a renegociação continua recusando parcela com recebimento parcial, como antes.
- **Motores de reajuste Werk e SisWerk não são equivalentes** (base de cálculo, pós-chaves, arredondamento). O valor reajustado só vale para a carteira do Comercial V2.
- **Empreendimento 152** (`ca_cod = 0`): continua sem poder sincronizar o espelho, pela guarda de centro de custo.
- **Cópia mantida.** `werk_smoke_fin32_20261219` continua na 3308, e só será excluída com sua autorização.
- **Arquivos novos sem commit** (como todo o projeto): a migration, `FinReceberFase32Test.php` e `tests/Smoke/financeiro_fase32.php`.

## 6. Voltar atrás

Restaurar o backup acima em `werk_prod_20261219`, ou, como as colunas são nulas e as tabelas estão vazias, remover a FK `fin_rec_parc_fk_reaj`, as 9 colunas e a linha `2026_12_26_100000_add_reajuste_to_fin_receber_parcelas` de `migrations`. O código continua funcionando sem as colunas, porque detecta o esquema.

## 7. Próximo passo (aguardando aprovação)

A **Fase 4** (`fin_baixas`, `fin_baixas_vinculos`, escrita no `fluxo`, atualização do título reajustado e cobrança) **não foi iniciada**. Antes dela, preciso das respostas da seção 2 sobre o mapeamento dos índices, se for importar CUB/INCC/IGP-M/IPCA.

---

# Validação do mapeamento de índices e comparativo de cálculo Werk × SisWerk (19/12/2026)

Escopo: só leitura e simulação em cópia isolada. **Nenhum índice foi importado** e nada foi gravado no `fluxo`, em `werk_prod_20261219`, no `3308/financeiro`, no `werk_acesso` ou na produção. A comparação rodou em `werk_smoke_fin32_20261219` dentro de uma transação desfeita (`com_indice_valores` voltou a 0 linhas). Os retratos dos três bancos reais, antes e depois, são idênticos (0 diferenças). Sem commit, push nem deploy. A Fase 4 **não** foi iniciada.

Arquivos gerados em `backups\fase0_dumps_20261219` (fora do git):
- `mapeamento_indices_legado_20261219.csv` (1.031 linhas, SHA-256 `1cbb660a4e99433211a33948238be7d242e1e29ddf58ed4699ace6c8da48d7fb`);
- `comparativo_werk_sis_20261219.json` e `.log` (SHA-256 em `comparativo_werk_sis_20261219.sha256`);
- `reajuste_comparativo_werk.smoke_preservado.php` (cópia do script, que também está em `tests/Smoke/reajuste_comparativo_werk.php`).

## 1. Competência de referência, publicação e aplicação

No legado só existe **uma** data por valor: `moeda_ptax.data` (sempre dia 1), que é a "chave" do mês. `created_at` **não** é data de publicação: é carimbo de carga (INCC: 70 de 71 linhas nulas e 1 em 07/12/2026; IGP-M: 389 linhas em 07/12/2026; CUB: 171 em 01/02/2026 e 10 nulas). A **publicação, portanto, não existe no legado** e não deve ser inventada.

O significado da chave muda conforme o índice, e isso está no código do Werk (`IndicesOficiaisService`) e foi confirmado contra a série oficial:

| Série | Chave do legado | Referência | Aplicação | Evidência |
|---|---|---|---|---|
| CUB (moeda 1) | mês de uso | chave − 1 | chave | Comentário do código: "gravados pelo mês de uso". **Não conferi contra a série oficial do Sinduscon** (não tenho a série). A carga de fevereiro/2026 pode esconder a mesma emenda do INCC |
| INCC (moeda 2) | **muda no meio da série** (ver item 4) | até 2025-11: a própria chave; de 2026-01: chave − 1 | chave | Conferido mês a mês contra o BCB/SGS 7456 |
| IGP-M (moeda 3) | mês de referência | chave | chave + 1 (`moedas.defasagem` = 1) | Variação do legado = BCB/SGS 189 em todos os meses testados |
| IPCA (moeda 4) | mês de referência | chave | chave + 2 (`defasagem` = 2) | Variação do legado = BCB/SGS 433 (IBGE) em todos os meses testados |

**Proposta para o SisWerk** (nada criado): em `com_indice_valores` separar `competencia` (referência oficial), `aplicacao` (mês em que a cobrança passa a usar) e `publicacao` (nula quando desconhecida). Hoje a tabela só tem `competencia` e `publicacao`, e a defasagem fica na regra de cada contrato. O comparativo (item 6) mostra que isso importa: carregar a variação do IPCA pela **referência** com `defasagem2 = 2` faz o SisWerk ignorar 2 meses de índice; carregar pela **aplicação** com `defasagem2 = 0` reproduz o Werk.

## 2. Qual INCC existe no Werk

**INCC-M (FGV IBRE).** Provas: (1) o código busca a série SGS 7456 do Banco Central, rotulada "INCC-M, variação mensal"; (2) em todos os meses de 2021-02 a 2026-12 a variação do legado bate com a série 7456 até 0,01 ponto percentual (nenhum mês sem correspondência); (3) as notas oficiais da FGV IBRE confirmam os valores de 11/2025 e 12/2025 (ver item 4). O `com_indices.INCC` do SisWerk também diz "INCC-M". Não existe INCC-DI nem INCC-10 no Werk. Ressalva: não consegui abrir a página do SGS para ler o nome da série 7456; a identificação vem do código do Werk, de agregadores e da coincidência numérica com a FGV.

## 3. Conversão de IGP-M e IPCA (número-índice para variação mensal)

Feita em arquivo, **preservando o valor original** em cada linha (`mapeamento_indices_legado_20261219.csv`, colunas `valor_original`, `variacao_pct_6casas` e `variacao_pct_2casas_werk`). Fórmula: `valor(t) / valor(t−1) − 1`. O primeiro mês de cada série (07/1994) fica sem variação.

| Série | Reconstrução pela cadeia de variações (desvio máximo contra o número-índice original) |
|---|---|
| IGP-M, 6 casas | 4,4 × 10⁻¹⁴ (exato) |
| IPCA, 6 casas | 8,5 × 10⁻⁸ (exato na prática) |
| IGP-M, 2 casas e piso em zero (como o Werk lê) | **40,6%** de desvio acumulado em 389 meses |
| IPCA, 2 casas e piso em zero | **4,6%** de desvio acumulado |

Conclusão: importar com **6 casas** (a coluna `percentual` do SisWerk é `decimal(12,6)`) e guardar o número-índice original. Quanto ao Werk, ele usa duas casas e **zera variação negativa** a cada mês. Isso não se reproduz importando o dado exato, e o SisWerk não tem piso: precisa de uma opção na regra (ver item 6).

A variação do INCC de 2026-01 ficou em branco no arquivo: o mês anterior da chave (2025-12) não existe. O valor correto é +0,2071% (BCB: +0,21%, nota da FGV: +0,21%).

## 4. INCC "ausente" de 12/2025

**Não é dado perdido: é a emenda de uma mudança de convenção no legado.**
- De 2021-02 a 2025-11, a chave do INCC é o **mês de referência** (lançamento manual): a variação da chave 2025-11 é +0,28%, que é a do INCC-M de novembro/2025.
- De 2026-01 em diante, a chave é o **mês de uso** (busca automática, que desloca a série +1 mês): a variação da chave 2026-01 é +0,21%, a de dezembro/2025, e a da chave 2026-12 é +0,30%, a de novembro/2026.
- Por isso a chave 2025-12 não existe: o nível de referência de novembro/2025 (1.222,865) já está na chave 2025-11, e o de dezembro/2025 (1.225,398) está na chave 2026-01.
- Valores oficiais (FGV IBRE): **novembro/2025 = +0,28% e dezembro/2025 = +0,21%**, iguais ao BCB/SGS 7456. Fontes: [nota FGV IBRE de dezembro/2025 (hospedada pelo Sinduscon-SP)](https://sindusconsp.com.br/wp-content/uploads/2026/01/INCC-M_FGV_press-release_Dez25.pdf), [nota FGV IBRE de novembro/2025](https://portalibre.fgv.br/system/files/divulgacao/noticias/mat-complementar/2025-11/INCC-M_FGV_press%20release_Nov25.pdf) e a série consultada na API pública do BCB (somente leitura, nada salvo além de arquivos de trabalho).
- **Não há valor a "obter".** Para o SisWerk, basta carregar por **mês de referência** (reconstruído a partir do legado: referência R = chave R até 2025-11 e chave R+1 de 2025-12 em diante) e derivar a aplicação. Para a aplicação 2025-12, o valor é o nível da referência de novembro/2025 (1.222,865).
- **O efeito prático da emenda precisa da sua decisão:** até 11/2025 o Werk cobrava o INCC do próprio mês, e a partir de 01/2026 cobra o do mês anterior. Se o contrato diz "índice do mês anterior", as cobranças anteriores a 2026 usaram um mês a mais. Isso só vale para o INCC; o CUB precisa da série oficial do Sinduscon para a mesma checagem.

## 5. `moeda_ptax` como origem histórica

**Não é a PTAX cambial.** A tabela guarda só quatro séries mensais de índices de construção e preços (CUB, INCC, IGP-M e IPCA), sem moeda estrangeira nem cotação diária; o nome é herdado. No arquivo de conversão toda linha traz a origem "moeda_ptax (histórico do Werk; NÃO é a PTAX cambial do Banco Central)". Proposta: `fonte = 'legado Werk: moeda_ptax'` e `publicacao` nula na importação, sem usar o termo PTAX.

## 6. Comparativo de cálculo Werk × SisWerk

**Como foi feito.**
- **Werk:** o arquivo real `RecCobrancaService` do Werk, carregado sem alteração (sem reescrever a conta). A multa e os juros da baixa seguem a fórmula do `RecRecebimentoService` (multa 2%, juros de 1% a.m. compostos por dia sobre o valor corrigido).
- **SisWerk:** `ComReajusteService::calcularParcela`, a mesma função do cálculo definitivo. CUB-SC lido pelo fallback da tabela legada `cub`. IPCA carregado só dentro da transação.
- **Contrato fictício:** base CUB 06/2024 (R$ 2.774,29), entrega em 03/2026, cobrança em 12/2026 (CUB R$ 3.195,36), parcela de R$ 10.000, multa 2% e mora 1% a.m.
- **Parcela de teste e montagem do pagamento parcial:** o Werk foi alimentado com o saldo residual que a baixa dele gera. Essa montagem segue a leitura que fiz do código; não executei o código de baixa, que depende de tabelas MyISAM.

"Corrigido" é valor + correção + juros adicionais, sem multa e mora. "Exigível" é o que cada sistema cobraria na data (no SisWerk, `valor_atualizado`).

| Caso | Werk corrigido | SisWerk corrigido | Diferença | Werk exigível | SisWerk exigível | Diferença |
|---|---:|---:|---:|---:|---:|---:|
| **A1** antes das chaves | 11.517,76 | 11.517,76 | **0,00** | 12.101,06 | 12.097,49 | −3,57 |
| **A2** antes das chaves, pago R$ 3.000 | 8.436,26 | (sem abatimento) 11.517,76 | n/a | 9.593,29 | 10.030,43 | **+437,14** |
| **A3** após as chaves (janela por referência) | 11.362,33 | 11.149,13 | −213,20 | 12.300,60 | 12.052,21 | −248,39 |
| **B3** após as chaves (janela por aplicação) | 11.362,33 | 11.325,97 | −36,36 | 12.300,60 | 12.243,37 | −57,23 |
| **D3** idem B3 + 2 casas e piso em zero | 11.362,33 | 11.362,33 | **0,00** | 12.300,60 | 12.282,68 | −17,92 |
| **A5** vencida antes da entrega, cobrada depois | 11.362,33 | 11.517,76 | +155,43 | 12.920,67 | 13.030,43 | +109,76 |
| **D4c** acréscimo 0,5% a.m., composto | 11.881,61 | 11.883,98 | +2,37 | 12.862,75 | 12.846,58 | −16,17 |
| **D4s** acréscimo 0,5% a.m., simples | 11.881,61 | 11.873,63 | −7,98 | 12.862,75 | 12.835,39 | −27,36 |
| **D6** após as chaves, pago R$ 3.000 | 8.449,16 | (sem abatimento) 11.362,33 | n/a | 9.146,86 | 9.282,68 | **+135,82** |
| **R1** renegociada em 05/2026 (CUB novo + 1% a.m.) | 12.348,59 | 12.720,94 | **+372,35** | 13.105,49 | 13.492,68 | **+387,19** |
| **R2** idem, se a regra partisse da base 05/2026 | 12.348,59 | 11.517,76 | −830,83 | 13.105,49 | 12.216,51 | −888,98 |

**Onde os dois motores são iguais:** antes das chaves o valor corrigido é **idêntico, ao centavo** (A1). Depois das chaves, **alinhadas as regras do índice** (janela e piso em zero), o corrigido também é idêntico (D3, 0,00).

**Diferenças encontradas, em ordem de impacto:**
1. **Pagamento parcial (A2 e D6): o SisWerk cobra mais.** O Werk divide o título na baixa e passa a reajustar só o saldo ainda não pago (a fração do valor nominal proporcional ao devido na data do pagamento). O SisWerk reajusta o valor inteiro e desconta o recebido em valor nominal, ou seja, cobra reajuste também sobre a parte já paga: +R$ 437,14 (4,6%) antes das chaves e +R$ 135,82 depois, com apenas R$ 3.000 pagos.
2. **Renegociação (R1): o SisWerk corrige em duplicidade e perde o acréscimo.** A parcela renegociada nasce com `indice` nulo, e `calcularParcela` ignora o campo e aplica a regra do contrato a partir da base original (CUB de 06/2024). Isso repete a correção até 05/2026 (CUB 3.064,10 ÷ 2.774,29 = +10,4%) e não aplica o acréscimo mensal acordado (1% a.m. por 7 meses = +7,2% no Werk). Os dois erros se compensam parcialmente (+R$ 372,35), mas nada garante que o saldo líquido seja pequeno em outros casos (R2 mostra −R$ 830,83 se só a base fosse corrigida).
3. **A fase pós-chaves depende de quê (A5):** o Werk decide pelo mês da cobrança (a parcela de janeiro cobrada em dezembro, depois da entrega, usa o índice pós-entrega). O SisWerk decide pelo vencimento da parcela (vencida antes da entrega continua com o CUB): +R$ 155,43 (1,4%).
4. **Janela do índice pós-entrega (A3 contra B3):** com a variação carregada por mês de referência e `defasagem2 = 2`, o SisWerk ignora 2 meses de IPCA que o Werk aplica (−R$ 176,84 do −213,20). Se carregada por aplicação com defasagem 0, a janela fica igual.
5. **Piso em zero (B3 contra D3):** o IPCA de outubro/2026 aplicado em dezembro é −0,32%. O Werk zera a variação negativa e o SisWerk aplica a queda: −R$ 36,36.
6. **Juros adicionais (D4):** o Werk soma o acréscimo ao índice a cada mês, com arredondamento mensal. O SisWerk calcula depois, como juros simples ou compostos sobre o corrigido. O composto fica mais perto (+R$ 2,37) que o simples (−R$ 7,98) neste prazo de 9 meses.
7. **Multa e mora (exigível: −3,57 em A1 e −17,92 em D3):** a multa de 2% é igual. O Werk calcula juros compostos por dia (`(1+1%)^(dias/30) − 1`) e o SisWerk, mora simples pró-rata. A diferença cresce com o atraso.
8. **Parcela a vencer:** o Werk corrige todas as abertas até o mês do índice (a parcela de 10/01/2027 sai corrigida em R$ 11.362,33). O SisWerk, por desenho, só calcula parcelas vencidas até a data de referência.

**Não comparado:** parcela em quantidade de CUB (`valor_em_cub`), renegociação com correção fixa (sem índice), permuta e arredondamento por unidade inteira. Os casos são fictícios e representativos, não unidades reais da carteira.

## 7. Recomendação para liberar a Fase 4

**Dividir a Fase 4 em duas partes.**

**4A, pode ser liberada já:** `fin_baixas` e `fin_baixas_vinculos`, baixa e estorno no valor do título que o `fluxo` já tem. Não dependem do cálculo do reajuste do SisWerk. Os vínculos, com principal, correção, juros, multa e desconto por parcela, são exatamente o que falta para o pagamento parcial correto (item 1).

**4B, só depois destes ajustes, todos hoje pendentes:**
1. **Pagamento parcial:** reajustar o saldo nominal remanescente, proporcional ao devido na data do pagamento (como o Werk), em vez de reajustar o total e descontar o recebido. Precisa da decomposição gravada na baixa, que a 4A fornece.
2. **Renegociação:** a parcela renegociada precisa carregar a própria base (índice, competência-base e acréscimo mensal) e `calcularParcela` precisa respeitá-la. Hoje o campo `indice` existe e é ignorado.
3. **Carga dos índices:** por mês de aplicação e 6 casas, com `aplicacao` e `publicacao` separadas e o INCC reconstruído por referência. Depende das suas respostas abaixo.
4. **Opção de regra "piso de variação em zero"**, para reproduzir o Werk nos contratos que dependem dele.
5. **Fase por mês da cobrança ou por vencimento:** decisão contratual, hoje divergente (A5).
6. **Mora:** composta por dia (Werk) ou simples (SisWerk), a mesma decisão para todo o ERP.
7. **Juros adicionais:** aditivos mensais, como no Werk, ou composto/simples depois (hoje as duas formas ficam próximas, mas não iguais).

**Critério sugerido para a 4B:** repetir este comparativo com 5 a 10 unidades reais da carteira do Werk, com diferença de até R$ 0,01 por parcela nos casos sem decisão contratual pendente. Enquanto isso, o título do `fluxo` continua com o valor do Werk e nenhuma parcela reajustada do SisWerk é atualizada nele, como já decidido.

## 8. Decisões e dados que dependem de você

1. **Convenção do INCC:** o contrato manda cobrar o INCC do mês da cobrança (como o Werk fez até 11/2025) ou o do mês anterior (como passou a fazer em 01/2026)? A emenda foi intencional?
2. **CUB:** é possível obter a série oficial do Sinduscon para checar a mesma emenda?
3. **Fase pós-chaves:** pelo mês da cobrança (Werk) ou pelo vencimento da parcela (SisWerk)?
4. **Pagamento parcial:** confirma o critério proporcional do Werk como o correto?
5. **Mora:** composta por dia (Werk) ou simples?
6. **Piso em zero** do índice pós-entrega: é regra contratual ou só da planilha antiga?
7. **Amostra real:** posso usar 5 a 10 unidades reais da carteira, a partir da cópia local do banco do Werk, para repetir a comparação?

Limites: os dados da carteira real não foram usados; o Werk foi executado só pelo motor de cobrança (o de baixa foi lido, não executado); a série oficial foi consultada na API pública do BCB e em notas da FGV, não em arquivo salvo no projeto; a série do CUB não foi verificada.

---

# Financeiro SisWerk: Fase 4A, baixas em modo sombra (19/12/2026)

Escopo autorizado: criar `fin_baixas` e `fin_baixas_vinculos` (InnoDB) e registrar, em **modo sombra**, baixas totais, parciais, múltiplas e estornos. Não substitui as baixas legadas, não escreve pagamento no `fluxo`, não recalcula reajuste, não migra histórico e não mexe no Comercial V2. A Fase 4B **não** foi iniciada. Sem commit, push nem deploy.

## 1. O que foi criado

| Item | Arquivo |
|---|---|
| Migration (aditiva, só cria as duas tabelas) | `database/migrations/2026_12_27_100000_create_fin_baixas_tables.php` |
| Serviço | `app/Services/Financeiro/FinBaixaService.php` |
| Ações de permissão | `config/fin.php`: `fin_baixa_ver`, `fin_baixa_registrar`, `fin_baixa_estornar`, `fin_baixa_sombra` |
| Testes isolados (SQLite em memória) | `tests/Unit/FinBaixaFase4ATest.php` (15 testes, 104 asserções) |
| Smoke em cópia descartável | `tests/Smoke/financeiro_fase4a.php` |

**`fin_baixas`** é o evento (o que aparece no extrato): chave de idempotência única, SHA-256 do conteúdo, tipo `BAIXA` ou `ESTORNO`, baixa de origem (um estorno por baixa, garantido por chave única), modo `SOMBRA`, origem (`MANUAL` ou `LEGADO_FLUXO`), data, principal, correção, juros, multa, desconto, valor sem composição, total, situação (`CONFIRMADA` ou `ESTORNADA`), justificativa, versão e usuário.

**`fin_baixas_vinculos`** liga a baixa a cada parcela: os mesmos componentes separados, `saldo_antes` e `saldo_depois` (sobre o principal), `fluxo_n_original`, `fluxo_n_pago`, `fluxo_n_residual`, `ativo` (1 enquanto a baixa vale, NULL depois do estorno) e o vínculo de origem no estorno. Chaves únicas: `(baixa, parcela)`, `(fluxo_n_pago, ativo)` e `(fluxo_n_residual, ativo)`, o que impede uma linha do `fluxo` pertencer a dois vínculos ativos. Cinco FKs (todas para tabelas InnoDB); `fluxo` e `cli` (MyISAM) ficam sem FK.

## 2. Regras implementadas

- **Idempotência:** repetir a mesma chave com o mesmo conteúdo devolve a baixa existente e não grava baixa, vínculo nem auditoria. A mesma chave com conteúdo diferente é recusada.
- **Saldo:** o principal acumulado de uma parcela nunca passa do `valor_devido`. Correção, juros, multa e desconto são registrados à parte e não consomem o principal.
- **Parcial e múltipla:** várias baixas na mesma parcela (extrato soma) e uma baixa em várias parcelas, cada uma com seu saldo.
- **Estorno:** é uma nova baixa do tipo `ESTORNO` que aponta para a original; a original fica `ESTORNADA` e seus vínculos deixam de estar ativos; nada é apagado. Estorno repetido devolve o já feito. Estorno de estorno é recusado. Só estorno total da baixa.
- **Linha paga do `fluxo`:** precisa existir e estar baixada (`DataPagto`).
- **Linha residual:** só é ligada com **origem comprovada**: junto com a linha paga que a originou, em aberto, valendo o saldo da parcela depois da baixa e com a mesma identidade do título pago (`NF`, `Dpl`, `DataVenc`, `CodCa`, `Fornecedor`, `Desp`). Sem isso a ligação é recusada e a baixa inteira não é gravada. A residual do split legado nunca é ligada sozinha.
- **Captura do legado** (`capturarDoLegado`): lê as parcelas já baixadas pelo legado e sem baixa na sombra e registra uma baixa por parcela, cada uma na sua transação. Separa correção e juros quando o `fluxo` informa (`valor_correcao`, `valor_juros`), o principal vai até o devido e o resto fica em "sem composição". O sinal recebido na reserva (sem título no `fluxo`) é datado pelo recebimento do sinal da reserva. Parcela com baixa na sombra de total diferente é só sinalizada. Baixa capturada e estornada não é recriada.
- **Conferência** (`conferir`): acusa principal acima do devido, total da baixa diferente da soma dos vínculos e vínculo incoerente com a situação (ERRO), e avisa quando o quitado do Comercial e a sombra ainda divergem (esperado enquanto o legado é o dono da baixa).
- **Segurança:** permissão por ação e por empreendimento (as mesmas tabelas do Comercial), `CentroCustoGuarda` antes de qualquer escrita, uma transação InnoDB por operação, auditoria em `com_historicos` (entidade `FIN_BAIXA`, origem `FIN_BAIXA:registro` ou `:estorno`, com usuário e justificativa).
- **Nunca escreve** no `fluxo`, em `com_*`, `fin_receber` nem `fin_receber_parcelas`: o `fluxo` é só lido, pela `FluxoPonte`. Um teste lê o código-fonte e recusa qualquer escrita nessas tabelas.

## 3. Validação

- **Testes isolados:** os 15 novos passam. Suíte inteira: 250 testes e 1 falha, o `ExampleTest` padrão do Laravel (a rota `/` responde 302), anterior a esta fase.
- **Smoke em cópia descartável:** `werk_smoke_fin4a_20261219`, restaurada do backup abaixo e com a migration aplicada só nela. **34 verificações ok e 0 falhas** na 3ª execução. As duas primeiras acharam dois defeitos reais, corrigidos no serviço:
  1. O sinal recebido na reserva (sem linha no `fluxo`) não tinha data: agora usa o recebimento do sinal da reserva.
  2. Uma linha residual de **outra** parcela, só por ter o mesmo valor, era aceita: agora exige a mesma identidade do título pago. O teste unitário correspondente foi acrescentado.
- **O que o smoke provou:** captura de 4 baixas (total, parcial com residual não ligado, total com correção e juros, sinal da reserva) sem escrever no `fluxo` (checksum e linhas iguais) nem alterar `com_recebiveis` e o espelho; captura idempotente; baixa parcial manual com residual comprovado, repetição, chave conflitante, excesso de principal e segunda baixa quitando; baixa múltipla em 2 parcelas; estorno, estorno repetido e captura que não recria baixa estornada; **falha simulada depois de gravar** (duas parcelas com a mesma linha paga: a chave única estoura no segundo vínculo, já com o primeiro gravado) que desfaz baixa, vínculos e auditoria sem deixar resíduo no `fluxo` nem no espelho, e a mesma chave grava normalmente depois; `ca_cod` 0 bloqueia registrar e estornar; usuário só com `fin_baixa_ver` consulta e não registra (403); conferência final sem ERRO.
- **Resíduo após o rollback:** as 52 tabelas MyISAM ficaram idênticas (linhas e checksum); `fin_receber`, `fin_receber_parcelas`, `fin_baixas` e `fin_baixas_vinculos` voltaram a 0. Só o `AUTO_INCREMENT` da cópia avançou (fluxo e cli), porque uma ativação o consome e não há como desfazê-lo.

## 4. Aplicação em `werk_prod_20261219`

- **Backup antes:** `backup_3308_werk_prod_20261219_antes_fase4a_20261219.sql`, 70.513.318 bytes, SHA-256 `967d752fda35a0f6ec205232f80c300e03b27cd7b0d94cc711ce767f11dd0779` (conferido com `sha256sum -c`).
- **Aplicação:** `php artisan migrate --database=financeiro --path=<arquivo> --force`, só essa migration. Resultado: `fin_baixas` e `fin_baixas_vinculos` InnoDB, 0 linhas, 5 FKs.
- **Antes e depois, nos três bancos:** a única diferença é em `werk_prod_20261219`: 326 para 328 tabelas, 405.440 para 405.441 linhas (o registro da migration) e `migrations` de 139 para 140. `fluxo`, `cli`, `ca` e `reservas` têm checksum idêntico; `3308/financeiro` e `werk_acesso` não mudaram. A produção (192.168.2.254) não foi acessada.
- **Rollback:** restaurar o backup acima, ou apagar as duas tabelas (vazias) e a linha da migration.

## 5. Arquivos gerados (`backups\fase0_dumps_20261219`, fora do git)

`backup_..._antes_fase4a_20261219.sql` (+ `.sha256`), `retrato_antes_fase4a.json`, `retrato_depois_fase4a.json`, `smoke_fase4a_execucao_1.log`, `_2.log`, `_3.log`, `financeiro_fase4a.smoke_preservado.php` e `hashes_fase4a.sha256`. O backup tem dados reais de clientes: não deve sair da máquina.

## 6. Limites e pendências

- **Ainda é sombra:** `fin_receber_parcelas.valor_quitado` continua sendo espelho do Comercial. A conferência mostra `QUITADO_DIVERGE_SOMBRA` (aviso) quando a sombra e o Comercial divergem, o que é esperado.
- **Sem integração automática:** nenhum serviço do Comercial chama o `FinBaixaService`. Hoje a captura é manual (`capturarDoLegado`). Ligá-la à `ComCarteiraService::sincronizar` é decisão da próxima etapa.
- **Sem tela, rota nem permissão semeada:** só o serviço. Usuário comum precisa de linhas em `com_permissoes` para as quatro ações novas.
- **Decomposição do legado é parcial:** o `fluxo` só informa correção e juros. Multa e desconto do legado não são separáveis e o excesso entra em "sem composição". O `fluxo` do `3308/financeiro` e o do SisWerk original não têm essas colunas.
- **Estorno só total.** Estorno parcial fica para depois.
- **Sem dados reais:** a base não tem contrato nem recebível. A prova é na cópia, com contrato de teste criado dentro da transação.
- **O smoke da 4A não cobre** baixa em mais de um empreendimento, concorrência real entre dois usuários (as travas estão no código, mas não foram disputadas) nem o `fluxo` do Werk de produção.
- **Cópia mantida:** `werk_smoke_fin4a_20261219` e `werk_smoke_fin32_20261219` continuam na 3308 e só serão excluídas com a sua autorização.
- **Fase 4B não iniciada:** escrita da baixa no `fluxo`, split, estorno no `fluxo`, atualização do título pelo reajuste e `valor_quitado` derivado das baixas dependem das decisões da seção "Validação do mapeamento de índices" e de nova autorização.

---

# Exclusão das cópias descartáveis do smoke (19/12/2026)

Autorizada por você: somente `werk_smoke_fin4a_20261219` e `werk_smoke_fin32_20261219`, na porta 3308. Nenhum outro banco, código ou configuração foi alterado. A Fase 4B não foi iniciada.

**Conferido antes de excluir** (tudo em `backups\fase0_dumps_20261219`, fora do git): os cinco backups da 3308 e o dump da produção com `sha256sum -c` OK; o backup `antes_migrations` com o hash igual ao registrado; os logs `smoke_fase32_execucao_1/2.log` e `smoke_fase4a_execucao_1/2/3.log`; os scripts `financeiro_fase31`, `financeiro_fase32` e `financeiro_fase4a.smoke_preservado.php`; os retratos antes e depois da 4A; e o novo `hashes_smokes_fase32_fase4a_20261219.sha256` com o SHA-256 dos logs e scripts de smoke. O dump que originou a cópia da 4A é `backup_3308_werk_prod_20261219_antes_fase4a_20261219.sql` (SHA-256 `967d752fda35a0f6ec205232f80c300e03b27cd7b0d94cc711ce767f11dd0779`); o da cópia da 3.2 é `..._antes_fase32_20261219.sql` (SHA-256 `6c53f5bba7aa247e7a02e466fda010b90a6e250fa7d802ee9d6e0cc70ece8212`).

**Estado final das bases na 3308** (retrato antes e depois da exclusão idêntico, 0 diferenças; arquivo `retrato_final_pos_exclusao_20261219.json`):

| Base | Tabelas | Linhas | Migrations |
|---|---:|---:|---:|
| `werk_prod_20261219` (alvo do SisWerk) | 328 | 405.441 | 140 |
| `financeiro` (laboratório) | 331 | 399.969 | 76 |
| `werk_acesso` | 19 | 406 | 56 |

`werk_local` e `werk_rec_teste` continuam como estavam. Não restam cópias de smoke. A produção (192.168.2.254) não foi acessada.


---

# Validação das regras de reajuste em contratos reais: Werk × Comercial V2 (19/12/2026)

> Somente diagnóstico, antes da Fase 4B. Nada foi alterado: nenhum código, índice, contrato, `fluxo` ou banco. A Fase 4B **não** foi iniciada. Os três bancos têm retrato idêntico antes e depois (`werk_prod_20261219` 328 tabelas / 405.441 linhas / 140 migrations; `financeiro` 331 / 399.969 / 76; `werk_acesso` 19 / 406 / 56; checksums de `fluxo`, `cli`, `ca` e `reservas` iguais). A produção (192.168.2.254) não foi acessada.

## 1. Método e limites da amostra

- **Base:** `werk_prod_20261219`, cópia local da produção de 15/12/2026. A conexão foi aberta com `SET SESSION TRANSACTION READ ONLY`.
- **Contratos:** 9 contratos reais (reservas 177, 188, 187, 263, 213, 221, 215, 165 e 294). O contrato 4 (reserva 177) não entra nos números porque a única parcela aberta dele é a renegociada, tratada na seção 5.3.
- **Motor Werk:** o `RecCobrancaService::calcular` real, com `mesIndice = 2026-12`.
- **Motor SisWerk:** o `ComReajusteService::calcularParcela` real, com `dataRef = 2026-12-31`. Como `com_indice_valores` tem 0 linhas, os índices vêm de um `ComIndiceService` substituto **em memória**, alimentado pelas séries legadas `moeda_ptax` e `cub`. Nada foi gravado.
- **Parâmetros:** multa 2% e mora 1% a.m. vêm da tabela `num`, porque `multa_pct` e `mora_pct_mes` são NULL em todos os contratos.
- **Dois modos do SisWerk:**
  - **natural:** variação por mês de referência, 6 casas, sem piso e com a defasagem legada de cada índice.
  - **alinhado:** chave de índice por mês de aplicação (como o Werk), variação em 2 casas, piso em zero e `defasagem2 = 0`. É a configuração que o Werk obriga o SisWerk a ter para dar o mesmo resultado, não uma regra que o SisWerk já tem.
- **O que cada número mede:** o valor corrigido de cada parcela aberta em 12/2026, paga em 31/12/2026. O SisWerk só calcula parcelas vencidas; as 282 parcelas a vencer do recorte foram forçadas para comparar.
- **Fragilidade principal:** só duas parcelas estavam vencidas (R1 do contrato 104, 11 dias; 49582/33 do contrato 36, 1 dia). Multa e mora quase não têm amostra.
- **Arquivos gerados** (sem dados fora da máquina): `comparativo_contratos_reais_20261219.json` e `comparativo_contratos_reais_extra_20261219.json` em `backups\fase0_dumps_20261219`, e os três scripts em `scripts_reajuste_20261219` na mesma pasta. O `cmp_extra.php` faz `require` do `prelude.php` pelo caminho do scratchpad e precisa desse caminho ajustado para rodar de novo.

## 2. Resultado por contrato (valor corrigido em 12/2026; dif = SisWerk − Werk)

| Contrato (reserva / unidade) | Índices | Fase | Parcelas | Werk | SisWerk alinhado | Dif (alinhado) | Maior dif por parcela | SisWerk natural | SisWerk sem piso |
|---|---|---|---:|---:|---:|---:|---:|---:|---:|
| 82 (263 / Sala 708) | CUB→IPCA | antes das chaves | 17 | 172.209,13 | 172.209,14 | +0,01 | 0,09 | +0,01 | +0,01 |
| 67 (294 / Sala 901) | CUB→INCC | antes das chaves | 8 | 271.340,09 | 271.339,86 | −0,23 | 0,15 | −0,23 | −0,23 |
| 104 (213 / 1201) | INCC→INCC | antes das chaves (entrega 12/2026) | 100 | 2.723.220,68 | 2.723.220,68 | 0,00 | 0,00 | 100 parcelas sem índice | 0,00 |
| 6 (188 / 1102) | CUB→IPCA | após as chaves (09/2026) | 18 | 242.233,71 | 242.248,45 | +14,74 (0,006%) | 7,94 | −1.955,70 (−0,81%) | −760,60 |
| 14 (221 / 1701) | CUB→IGP-M | após as chaves (11/2026) | 99 | 3.042.037,08 | 3.042.353,04 | +315,96 (0,010%) | 10,38 | −36.946,86 (−1,22%) | +315,96 |
| 36 (215 / 1401) | CUB→CUB | após as chaves (08/2026) | 16 | 587.637,92 | 587.946,85 | +308,93 (0,053%) | 19,32 | +308,93 | +308,93 |
| 49 (165 / Sala 01) | IGP-M→IGP-M | após as chaves (07/2026) | 22 | 336.167,01 | 336.291,76 | +124,75 (0,037%) | 20,30 | −614,97 (−0,18%) | −4.507,55 (−1,34%) |
| 15 (187 / 1101) | CUB→IPCA | após as chaves (08/2026) | 5 | 291.619,50 | 292.700,78 | +1.081,28 (0,371%) | 1.079,08 | +876,29 | +144,62 |

O contrato 15 mistura dois efeitos (seção 3.4) e por isso destoa.

**O motor Werk reproduz a produção.** Em 5 itens reais de baixa de 14 e 15/12, o `RecCobrancaService` recalculado bate com o `corrigido` gravado em 4 deles, com diferença de R$ 0,00 (reservas 263, 232, 235 e 308). No quinto (reserva 187, recebimento de 14/12) o gravado foi R$ 298.739,91 e o motor de hoje dá R$ 299.683,64 (+943,73; o SisWerk dá +2.243,89). O contrato 15 foi alterado em 16/12 às 00:06, depois dessa baixa, então o provável é que os parâmetros mudaram, mas isso não foi comprovado.

## 3. Os sete tópicos

### 3.1 Competência e defasagem do INCC
- A série legada é o INCC-M. A chave do legado mudou de convenção: até 2025-11 é o mês de referência; a partir de 2026-01 é o mês de uso (referência + 1). Por isso "falta" a chave 2025-12.
- O Werk lê o INCC da chave do mês de cobrança. Isso equivale a defasagem de 1 mês sobre a referência.
- A cotação-base do contrato 104 (R$ 1.241,72) é a chave 2026-04, com `data_base` 2026-03. Isso é coerente com a chave ser referência + 1.
- O SisWerk reproduz o Werk **só** com `defasagem_meses = 1` e a série por mês de referência. Com defasagem 0 as 100 parcelas do contrato 104 ficam sem índice (pendência). Com defasagem 1 a diferença é R$ 0,00 em 100 parcelas (R$ 2.723.220,68).

### 3.2 Série oficial e aplicação do CUB-SC
- A cotação-base de cada contrato corresponde ao valor da série na competência da `data_base`, nos 9 contratos (no INCC com chave + 1).
- O legado `cub` tem 182 meses sem lacuna e é igual à série da moeda 1 em `moeda_ptax`.
- A chave `2026-12` já existe em 19/12/2026. Um CUB de referência dezembro ainda não poderia estar publicado, então a chave é o mês de **uso**, publicado no mês anterior. Isso é inferência, não leitura da fonte oficial.
- O valor da chave 2026-07 (R$ 3.121,62) coincide com o "CUB SC julho/2026" de uma página de terceiros (myside.com.br/guia-balneario-camboriu/cub-sc), que cita a média das categorias do Sinduscon SC. É corroboração parcial.
- **A série oficial do Sinduscon da Grande Florianópolis (R8-N) não foi obtida.** A busca não achou a tabela, e a convenção de uso × referência segue sem confirmação.
- Antes das chaves, o CUB reproduz o Werk em centavos (contratos 82 e 67, 25 parcelas, diferença total de R$ 0,01 e −R$ 0,23).

### 3.3 Transição do índice antes e depois das chaves
- Nenhuma parcela da amostra tem vencimento anterior à entrega e cobrança posterior. Por isso a divergência "fase pelo mês da cobrança (Werk) × pelo vencimento (SisWerk)" **não apareceu**. Ela continua sendo uma decisão em aberto.
- Nas parcelas após as chaves, a diferença natural vem da janela. O SisWerk aplica a defasagem do índice só na ponta final da janela e perde `defasagem` meses de variação: IPCA (defasagem 2) −0,81% e IGP-M (defasagem 1) −1,22% no contrato 14.
- Alinhando a janela, usando piso zero e 2 casas, as diferenças caem a no máximo 0,053% e R$ 20,30 por parcela (contratos 6, 14, 36 e 49).
- No contrato 36 (CUB→CUB, sem acréscimo) sobra +R$ 19,32 por parcela. A causa provável é o Werk arredondar a variação mensal a 2 casas e o valor a centavos mês a mês, enquanto o SisWerk usa a razão direta. Não comprovei.

### 3.4 Correção do saldo em pagamentos parciais
- **Werk:** `rec_recebimento_itens`/`baixar()` divide o título proporcionalmente ao devido. Só o residual continua sendo corrigido.
- **SisWerk:** corrige o total pela regra e abate o recebido em reais (`valor_recebido`), sem reduzir a base.
- **Simulação** com os dados do contrato 15 (50.000 pagos em 15/09/2026, cobrança em 31/12/2026): Werk R$ 248.444,63 e SisWerk R$ 250.983,80, ou seja R$ 2.539,17 a mais (1,02%). Corrigindo só o residual, o SisWerk ficaria R$ 1.077,71 acima, e isso é a diferença de janela da seção 3.3.
- **Antes das chaves** (contrato 82, parcela 68402, 40% pago em 09/2026): Werk R$ 3.094,71 e SisWerk R$ 3.118,33, +R$ 23,62 (0,76%).
- **Anomalia nos dados reais (a investigar):** no pagamento parcial real do contrato 15 em 14/12 o título 109692 ficou com `Valor` R$ 37.660,19, bate com a fórmula. O residual 109694 ficou com `Valor` R$ 186.752,31 e 76,5846 CUB, mas a fórmula dá R$ 187.351,86 e 76,8305 CUB. São R$ 599,55 a menos no residual, que fazem a quantidade de CUB × cotação divergir do nominal em 0,43%. Esse residual explica quase toda a diferença do contrato 15 (R$ 1.079,08 de R$ 1.081,28). Não é falha do motor do SisWerk.
- **Atenção:** o Werk calcula em quantidade de CUB e o SisWerk em reais pela razão da cotação. Só são equivalentes quando `valor_em_cub = Valor / cotação`. A checagem `qtd × cotação ≠ nominal` em 59% a 61% nos contratos 104 e 49 **não é divergência**: o Werk só usa a quantidade quando a moeda é CUB.

### 3.5 Multa e juros de mora
- Multa 2% e mora 1% a.m. vêm de `num` nos dois lados, e a contagem de dias é a mesma.
- **Mora:** o Werk usa juros compostos por dia (`(1+1%)^(dias/30) − 1`) e o SisWerk, mora simples pro-rata.
  - Contrato 104 (11 dias): mora R$ 360,29 × R$ 361,43 (+1,14).
  - Contrato 36 (1 dia): R$ 12,18 × R$ 12,25.
  - A diferença cresce com o atraso e não é representativa com 2 parcelas.
- **Multa:** R$ 1.971,44 nos dois no contrato 104. No contrato 36 R$ 734,55 × R$ 734,93, só porque a base corrigida difere em R$ 19,32.
- **Exigível** (corrigido + multa + mora): contrato 104 R$ 100.903,92 × R$ 100.905,06; contrato 36 R$ 37.474,10 × R$ 37.493,87.

### 3.6 Tratamento de índices negativos
- O Werk zera o mês negativo (`max(0, ...)`). O SisWerk compõe o `VARIACAO` sem piso.
- Nos últimos 36 meses houve 12 meses negativos no IGP-M (por exemplo 2025-06 −1,67% e 2026-07 −1,16%) e 3 no IPCA (2026-08 −0,32%).
- Sem piso, o valor cai −0,31% no contrato 6 (−R$ 760,60 sobre o Werk) e −1,34% no contrato 49 (−R$ 4.507,55). Com piso, as diferenças ficam em +R$ 14,74 e +R$ 124,75.
- Não há evidência de que o piso seja regra contratual, só de que o Werk o aplica.

### 3.7 Reajustes e renegociações
- **Renegociações reais** (correção fixa, moeda 0):

| Renegociação | Taxa e base | Werk | SisWerk com a regra do contrato | SisWerk com regra própria da renegociação |
|---|---|---:|---:|---:|
| 1 (reserva 177) | 1,34% a.m., base 2026-11 | 336.680,20 | 461.630,30 (+124.950,10; +37,1%) | 336.680,20 (dif 0,00) |
| 2 (reserva 188) | 1,50% a.m., base 2026-11 | 7.183,56 | 8.571,73 (+1.388,17; +19,3%) | 7.183,56 (dif 0,00) |

- O `calcularParcela` recalcula o recebível de renegociação pela regra do contrato desde a base, ignorando `reneg_id`. Isso cobra a mais. Modelada como regra própria (correção fixa composta desde `base_mes`), a conta fecha em R$ 0,00.

## 4. Classificação

### 4.1 Regras comprovadas e equivalentes
1. Antes das chaves, CUB e INCC: diferença total de R$ 0,01, −R$ 0,23 e R$ 0,00 (125 parcelas), com INCC em defasagem 1.
2. A cotação-base do contrato é o valor da série na competência da `data_base` (9 de 9; INCC com chave + 1).
3. Multa de 2% e contagem de dias do atraso são iguais.
4. Renegociação de correção fixa: reproduzível exatamente como regra própria.
5. O motor do Werk reproduz a produção (4 de 5 baixas; o quinto tem causa provável em alteração posterior do contrato).
6. Após as chaves, com janela alinhada, piso zero e 2 casas, a diferença fica em até 0,053% e R$ 20,30 por parcela.

### 4.2 Divergências que exigem correção (no SisWerk, antes de ligar a 4B)
- **D1.** Janela pós-chaves encurtada em `defasagem2` meses (−0,81% a −1,22%).
- **D2.** Pagamento parcial: o SisWerk não corrige só o residual (+1,02% e +0,76% nos casos simulados).
- **D3.** Renegociação recalculada pela regra do contrato (+37,1% e +19,3% nas duas reais).
- **D4.** INCC exige defasagem 1, série por mês de referência e a competência 2025-12.
- **D5.** Índices precisam ser importados com 6 casas, mas o Werk arredonda a 2 casas por mês (causa provável da sobra de +0,053% no CUB→CUB).
- **D6.** Dado: o residual 109694 (reserva 187) tem R$ 599,55 a menos que a fórmula. Precisa de investigação com o financeiro antes de qualquer migração, não de mudança no motor.

### 4.3 Decisões contratuais (dependem de aprovação)
1. **INCC:** convenção de chave (referência × uso) e a defasagem de 1 mês, conforme a cláusula do contrato.
2. **Piso zero:** vale para meses negativos de IGP-M e IPCA? Impacto de −0,31% a −1,34%.
3. **Fase pós-chaves:** vale pelo mês da cobrança (Werk) ou pelo vencimento (SisWerk)?
4. **Pagamento parcial:** o critério proporcional ao devido do Werk é o correto?
5. **Mora:** composta por dia ou simples? Multa de 2% e mora de 1% a.m. viram cláusula por contrato ou ficam na tabela `num`?
6. **Parcela a vencer:** é corrigida (Werk) ou fica no valor original (SisWerk)?
7. **Renegociação de correção fixa:** modelar como regra própria (recomendado).
8. **CUB:** quem fornece a série oficial do Sinduscon e qual convenção ela adota.

## 5. Recomendação para liberar a Fase 4B

- **4B continua bloqueada.** A 4A (modo sombra) não depende dela e segue como está.
- **Ordem sugerida:**
  1. Responder as decisões 4.3.1 a 4.3.5 e 4.3.7.
  2. Corrigir D1, D2 e D3 no SisWerk, cada uma com teste isolado.
  3. Mapear e carregar os índices por mês de referência, com 6 casas (CUB-SC, INCC e a conversão de IGP-M e IPCA).
  4. Investigar D6 com o financeiro.
  5. Repetir este comparativo com uma amostra maior e com mais parcelas vencidas, tolerância de R$ 0,01 por parcela nos casos sem decisão pendente.
- **Não ligar** atualização do título pelo reajuste, baixa no `fluxo` nem renegociação de parcela reajustada antes de D1 a D3 estarem corrigidas.

## 6. O que não foi feito

- Não foram executadas a baixa nem a renegociação do Werk. O residual do pagamento parcial foi montado pela leitura da fórmula.
- A série oficial do Sinduscon (Grande Florianópolis, R8-N) não foi verificada.
- A amostra é de 8 contratos com parcelas abertas. Só 2 parcelas vencidas e nenhuma com vencimento anterior à entrega.


---

# Correção do motor de reajuste do SisWerk (antes da Fase 4B) (19/12/2026)

> Só código e testes isolados. **Nenhum banco foi alterado**: a migration nova foi escrita e **não foi aplicada em nenhum banco**. Não houve alteração em `fluxo`, títulos, índices, contratos ou dados; os três bancos têm retrato idêntico (`werk_prod_20261219` 328 tabelas / 405.441 linhas / 140 migrations; `financeiro` 331 / 399.969 / 76; `werk_acesso` 19 / 406 / 56). A Fase 4B não foi iniciada e não houve commit, push ou deploy.

## 1. O que mudou no código

| Arquivo | Mudança |
|---|---|
| `app/Services/Comercial/ComReajusteService.php` | `calcularParcela` reescrito; `calcular` passa a carregar a data-base da renegociação e os pagamentos; `regraPadrao` e `salvarRegra` aceitam as opções novas; `opcoes()` novo |
| `app/Services/Comercial/ComIndiceService.php` | `fator(..., $pisoZero = false)`: piso zero mês a mês, em variação e em número-índice; a variação publicada continua na memória |
| `config/comercial.php` | listas `transicoes_pos_chaves`, `janelas_fase2`, `modalidades_mora` |
| `database/migrations/2026_12_28_100000_add_opcoes_motor_reajuste.php` | **não aplicada.** Só adiciona 5 colunas em `com_reajuste_regras`, todas com padrão. Rodar só com `--path` |
| `tests/Unit/ReajusteMotorTest.php` | 19 testes, 79 asserções |

**Os quatro defeitos tratados**
1. **Saldo residual após pagamento parcial.** A cada pagamento, o devido na data define a fração amortizada (`pago ÷ devido`); só o saldo nominal restante continua sendo corrigido. Os pagamentos vêm de `fin_baixas_vinculos` (só os confirmados, ativos e não estornados). `valor_atualizado` passa a ser o saldo e `abatimentos` guarda a soma paga, então a fórmula dos consumidores (`atualizado + abatimentos − quitado`) continua coerente. Recebimento parcial sem a composição registrada **fica como pendência** e bloqueia o cálculo definitivo, em vez de abater valor nominal de saldo corrigido.
2. **Renegociação.** A parcela renegociada nasce com o valor já corrigido até a data-base da renegociação. Antes, o motor a corrigia de novo desde a data-base do contrato. Agora a correção recomeça da data-base da renegociação, só com o índice próprio da parcela (`com_recebiveis.indice`). Sem índice próprio o valor é fixo e não recebe os juros adicionais do contrato.
3. **Janela dos índices.** O SisWerk aplicava a defasagem só na ponta final e perdia `defasagem` meses de variação. Na janela `DEFASADA` ela vale nas duas pontas, e a fase 1 também termina com a defasagem da fase 1 na transição (defeito novo achado no contrato 104: o INCC deixava 100 parcelas sem índice). A janela `NIVEL_EVENTO` preserva o comportamento anterior.
4. **Opções por contrato**, em `com_reajuste_regras` (padrão = comportamento anterior, exceto a janela, ver seção 5):

| Opção | Valores | Padrão |
|---|---|---|
| `piso_zero` | meses negativos pós-chaves não deflacionam | 0 (aplica o índice como publicado) |
| `transicao_pos_chaves` | `VENCIMENTO` (vence a partir do evento) ou `COBRANCA` (cobrança depois do mês do evento) | `VENCIMENTO` |
| `janela_fase2` | `DEFASADA` ou `NIVEL_EVENTO` | `DEFASADA` |
| `mora_modalidade` | `SIMPLES` ou `COMPOSTA` por dia | `SIMPLES` |
| `corrige_futuras` | parcelas a vencer corrigidas até a data de referência, sem multa nem mora | 0 |

Sem a migration, a regra sem as colunas usa os padrões. `salvarRegra` **recusa** opção fora do padrão e avisa que a migration é necessária.

**Preservado:** competência-base, índices publicados, `valor_original` (a memória sempre devolve o valor da parcela), memória de cálculo (agora com `opcoes`, `renegociada`, `pagamento_parcial`, `piso` e `janela`) e a idempotência do cálculo definitivo.

## 2. Comparativo antes/depois nos contratos de referência

Valores corrigidos de cada parcela aberta em 12/2026, paga em 31/12/2026; entre parênteses, a diferença para o Werk. "Config Werk" = piso zero, cobrança, janela defasada, mora composta e parcelas futuras; índices em memória, sem escrita.

| Contrato | Índices | Werk | ANTES (motor antigo) | DEPOIS, opções padrão | DEPOIS, config Werk |
|---|---|---:|---:|---:|---:|
| 82 | CUB→IPCA, antes das chaves | 172.209,13 | 172.209,14 (+0,01) | 172.209,14 (+0,01) | 172.209,14 (+0,01) |
| 67 | CUB→INCC, antes das chaves | 271.340,09 | 271.339,86 (−0,23) | 271.339,86 (−0,23) | 271.339,86 (−0,23) |
| 104 | INCC→INCC, entrega 12/2026 | 2.723.220,68 | 100 parcelas sem índice | 2.723.220,68 (0,00) | 2.723.220,68 (0,00) |
| 6 | CUB→IPCA, após as chaves | 242.233,71 | 240.278,01 (−1.955,70) | 241.473,08 (−760,63) | 242.248,18 (+14,47) |
| 14 | CUB→IGP-M, após as chaves | 3.042.037,08 | 3.005.090,22 (−36.946,86) | 3.042.353,04 (+315,96) | 3.042.353,04 (+315,96) |
| 49 | IGP-M→IGP-M, após as chaves | 336.167,01 | 335.552,04 (−614,97) | 331.659,46 (−4.507,55) | 336.291,76 (+124,75) |
| 36 | CUB→CUB, após as chaves | 587.637,92 | 587.946,85 (+308,93) | 587.946,85 (+308,93) | 587.946,85 (+308,93) |
| 15 | CUB→IPCA, após as chaves | 291.619,50 | 292.495,79 (+876,29) | 291.764,17 (+144,67) | 292.700,63 (+1.081,13) |

- **Regressão:** com `NIVEL_EVENTO`, piso 0, `VENCIMENTO` e mora simples o motor novo devolve **os mesmos valores do antigo**, diferença +0,00 em todos os contratos em que o antigo calculava. O contrato 104 só calcula com a janela `DEFASADA`.
- **Multa e mora:** contrato 104 R$ 2.331,73 nos dois (antes R$ 2.332,87, por causa da mora simples). Contrato 36: R$ 746,73 × R$ 747,12, só pela base corrigida maior.
- **Arredondamento em 2 casas do Werk:** não muda nada (contrato 6: +14,47 com 6 casas e +14,74 com 2 casas). Não replico.

**Diferenças que sobram e as causas comprovadas** (rodando de novo sem o acréscimo pós-chaves, `ACR0=1`):

| Contrato | Com acréscimo | Sem acréscimo | Causa |
|---|---:|---:|---|
| 6 | +14,47 | −1,88 | acréscimo somado à variação mensal no Werk |
| 14 | +315,96 | −12,87 | idem |
| 49 | +124,75 | **+0,01** | idem (o motor reproduz o Werk ao centavo) |
| 36 | +308,93 | +308,93 | **dado**: ver abaixo |

- **Acréscimo pós-chaves.** O Werk soma o acréscimo à variação de cada mês `(1 + índice + acréscimo)`. O SisWerk compõe o juros adicional sobre o valor corrigido. É a diferença do termo cruzado, e é decisão contratual (seção 5).
- **Contrato 36 (R$ 19,32 por parcela).** O Werk usa `valor_em_cub = 11,4943` CUB e o valor em reais dividido pela cotação-base dá 11,5000 (−0,05%). Não é erro do motor. Na carteira de CUB aberta há 1.888 parcelas: **188 (10%) com diferença acima de 0,05%** e **106 (5,6%) acima de 0,5%**, em 11 dos 80 contratos.
- **Contrato 15:** com o nominal trocado por quantidade × cotação (R$ 224.051,47 em vez de R$ 225.012,05) a diferença do exemplo de pagamento parcial cai de R$ 1.297,51 para **R$ 12,61**. O resíduo 109694 (R$ 599,55 a menos, já relatado) é a origem; é dado a investigar com o financeiro.

## 3. Pagamento parcial e renegociação, antes e depois

| Caso | Werk | SisWerk ANTES | SisWerk DEPOIS |
|---|---:|---:|---:|
| Contrato 82, pré-chaves, 40% pago em 30/09 | 3.094,71 | 3.118,33 (+23,62) | 3.094,77 (**+0,06**) |
| Contrato 15, pós-chaves, 50.000 pagos em 15/09 | 248.444,63 | 250.983,66 (+2.539,03) | 249.742,14 (+1.297,51, quase tudo dado, ver acima) |
| Renegociação 1 (reserva 177, fixa 1,34% a.m.) | 336.680,20 | 461.629,91 (+124.949,71) | 332.228,34 (−4.451,86) |
| Renegociação 2 (reserva 188, fixa 1,5% a.m.) | 7.183,56 | 8.571,73 (+1.388,17) | 7.077,40 (−106,16) |

Nas renegociações, a sobra negativa de hoje é a **correção fixa contínua** do Werk (1,34% e 1,5% a.m. depois da data-base). O `ComRenegociacaoService` hoje não guarda uma taxa contínua: a parcela renegociada nasce com valor fixo. Isso é uma lacuna de produto e decisão contratual, não um defeito do motor (seção 5.8).

## 4. Regra contratual × comportamento legado

Não assumi que o Werk está certo. Resumo do que cada lado faz e do que o SisWerk adotou:

| Tema | Werk (legado) | SisWerk (agora) |
|---|---|---|
| Pagamento parcial | corrige só o residual, proporcional ao devido | **adotado** como padrão do motor |
| Parcela renegociada | usa a moeda e o acréscimo da própria renegociação | **adotado**: recomeça da data-base da renegociação |
| Janela pós-chaves | variação de `(mês − defasagem)` em cada mês cobrado | **adotado como padrão** (`DEFASADA`); `NIVEL_EVENTO` fica disponível |
| Piso zero | zera mês negativo | **opção**, desligado por padrão |
| Fase pós-chaves | pelo mês da cobrança | **opção** (`COBRANCA`); padrão continua por vencimento |
| Mora | composta por dia | **opção**; padrão continua simples |
| Parcela a vencer | corrigida | **opção**; padrão continua só vencida |
| Variação mensal | arredondada a 2 casas | **não replicado** (sem efeito comprovado) |
| Quantidade de CUB | usa `valor_em_cub` | **não replicado**: SisWerk usa R$ ÷ cotação-base |
| Acréscimo pós-chaves | somado à variação mensal | **não replicado**: juros adicional composto sobre o corrigido |

## 5. Decisões contratuais ainda pendentes

1. **Janela pós-chaves:** o contrato diz "variação do mês m−def aplicada no mês m" (`DEFASADA`, adotada como padrão) ou "índice acumulado desde o mês do evento até m−def" (`NIVEL_EVENTO`)? A escolha muda o valor cobrado em −0,8% a −1,2% nos contratos com defasagem. **O padrão `DEFASADA` altera o resultado de contratos com `defasagem2_meses > 0` em relação ao motor antigo**; hoje a base não tem contrato, regra nem cálculo, então nada muda na prática.
2. **Piso zero** para meses negativos de IGP-M e IPCA (−0,31% a −1,34% quando desligado).
3. **Fase pós-chaves** pelo vencimento ou pelo mês da cobrança. Nenhuma parcela real tem vencimento anterior à entrega e cobrança posterior.
4. **Mora** simples ou composta; **multa 2% e mora 1% a.m.** como cláusula por contrato (hoje vêm da tabela `num` e os contratos têm NULL).
5. **Parcelas a vencer** são corrigidas ou ficam no valor original.
6. **Pagamento parcial:** confirmar que a fração é `pago ÷ devido na data`, com os encargos do dia dentro do devido.
7. **Acréscimo pós-chaves** somado à variação mensal (Werk) ou composto sobre o corrigido (SisWerk). Efeito nos contratos 6, 14 e 49: R$ 14,47, R$ 315,96 e R$ 124,75.
8. **Renegociação:** a parcela renegociada tem taxa contínua após a data-base (como as duas renegociações reais do Werk) ou valor fixo? Se for contínua, falta um campo de taxa em `com_renegociacoes`, que não existe.
9. **Valor contratual em quantidade de CUB** (Werk) ou em reais na data-base (SisWerk). Auditar os 188 casos antes de migrar a carteira.
10. **Ainda abertas das rodadas anteriores:** convenção de chave do INCC (referência × uso, com defasagem 1 e a competência 2025-12), série oficial do CUB no Sinduscon e a origem dos R$ 599,55 do resíduo 109694.

## 6. Limites e o que não foi feito

- **Banco real:** a migration não foi aplicada. O `calcular()` foi testado em SQLite (renegociação e pagamentos vindos do banco). Os números reais usam `calcularParcela` com índices em memória; o carregador do `calcular()` não rodou contra o `werk_prod_20261219`.
- **Sem dados para provar em banco:** `com_contratos`, `com_reajuste_*` e `fin_baixas` têm 0 linhas, então não há cálculo definitivo nem pagamento real no SisWerk para comparar.
- **Telas:** nenhum campo novo na tela da regra de reajuste. O `salvarRegra` aceita as opções, mas a interface não as mostra.
- **`ComRenegociacaoService` e `FinReceberService`** não foram alterados. A renegociação continua recusando parcela com recebimento parcial, e o espelho continua lendo `abatimentos` do mesmo jeito.
- **Pagamentos vindos do Comercial:** `ComCarteiraService` registra o parcial só em `valor_recebido`, sem a data. Até a Fase 4A registrar a baixa (`fin_baixas`), o parcial fica como pendência de cálculo.
- **Testes:** 269 testes, 1 falha anterior (`ExampleTest`: a rota `/` responde 302). Os 19 testes novos passam, incluindo regressão do motor antigo, cada opção, renegociação, pagamento parcial, estorno e o carregador do banco.
- **Arquivos gerados** (fora do git, em `backups\fase0_dumps_20261219`): `comparativo_motor_corrigido_20261219.txt/.json` e a pasta `scripts_motor_reajuste_20261219`. Os scripts fazem `require` do `prelude.php` pelo caminho do scratchpad e precisam desse caminho ajustado para rodar de novo.

## 7. Recomendação para liberar a Fase 4B

- **Antes:** responder as decisões 1 a 8 acima (as 1, 2, 3 e 8 mudam valores de verdade) e investigar os 188 casos de CUB.
- **Com isso respondido:** aplicar a migration com `--path` em um banco isolado, configurar a regra de cada contrato e repetir o comparativo com a carteira real.
- **A 4B (atualizar o título do `fluxo` pelo reajuste) continua bloqueada**, e só deve ser liberada depois do comparativo repetido com tolerância de R$ 0,01 por parcela nos casos sem decisão pendente.


---

# Validação das regras contratuais pendentes (antes da Fase 4B) (19/12/2026)

> **Só leitura.** Nenhum código, banco, índice, contrato ou título foi alterado. A migration `2026_12_28_100000_add_opcoes_motor_reajuste` continua **não aplicada**. A Fase 4B não foi iniciada, a produção (192.168.2.254) não foi acessada e não houve commit, push nem deploy. As consultas rodaram em `werk_prod_20261219` (porta 3308) e os arquivos `storage/backup_*.json` do Werk foram só lidos.

## 1. O que existe como "termo contratual" (e o que não existe)

**Não há texto de contrato em nenhum lugar acessível.** As tabelas que guardariam cláusulas estão vazias: `contrato`, `contrato_financeiro`, `contrato_reserva`, `reservas_contrato`, `documento_modelo` e `reservas_anexos` têm 0 linhas. Não há minuta, cláusula nem modelo nos arquivos do Werk (`storage` e `public`). O que existe são **parâmetros gravados por contrato** em `rec_contratos` (105 contratos), as parcelas (`rec_parcelas`, `fluxo`), duas renegociações e cinco baixas reais.

Consequência: **nenhuma regra abaixo pôde ser provada por cláusula.** "Comprovada" significa que os parâmetros e as baixas reais são consistentes entre si e com o código. O que depende de ler o contrato assinado está na seção 6.

## 2. Perfil dos 105 contratos de `rec_contratos`

| Parâmetro | Valores encontrados |
|---|---|
| Índice antes das chaves | CUB em 99, INCC em 2, IGP-M em 2, IPCA em 1, sem índice em 1 |
| Índice depois das chaves | IPCA em 72, IGP-M em 24, CUB em 4, INCC em 4, sem índice em 1 |
| Defasagem (`moedas.defasagem`) | CUB 0, INCC 0, IGP-M 1, IPCA 2 (uma só por índice, não por contrato) |
| Data de entrega | em 43 contratos (35 em 2026); **62 contratos não têm data**. `reservas` e `rec_contratos` concordam nos 43 |
| Acréscimo pós-chaves (% a.m.) | 0,7 em 40; 0,89 em 23; 0,8 em 18; 0,5 em 16; 0 em 6; 0,4 em 1; 0,95 em 1 |
| Multa e mora por contrato | `multa_pct` e `mora_pct_mes` **NULL nos 105**; a tabela `num` tem multa 2 e juros 1 (um só valor para a empresa) |
| Base do contrato | `valor_cotacao` + `data_base` em cada contrato; quantidade de CUB em `rec_parcelas.qtd_cub` e em `fluxo.valor_em_cub` |

## 3. Matriz das oito regras

Legenda: **C** = comprovada nos dados, **D** = divergência a corrigir, **V** = depende de validação contratual.

| # | Regra | Evidência real | Werk | SisWerk (motor corrigido) | Situação |
|---|---|---|---|---|---|
| 1 | **Base em CUB ou reais** | 99 de 105 contratos em CUB. Cada parcela guarda a quantidade de CUB; o valor em reais é consequência | Cobra `quantidade × CUB do mês` | Converte `R$ ÷ cotação-base do contrato` e aplica o fator do índice | **D** em 188 parcelas (seção 4); a regra "contrato em CUB" é **C** |
| 2 | **Índice e defasagem** | Defasagem única por índice: IPCA 2 meses, IGP-M 1, CUB e INCC 0. Os 71 contratos CUB→IPCA dependem do IPCA com 2 meses | Variação do mês `m − defasagem` aplicada no mês `m` | Padrão `DEFASADA`, igual ao Werk; `NIVEL_EVENTO` fica como opção | **C** para CUB (sem defasagem); **V** para a janela (decisão 1) e para a convenção de chave do INCC |
| 3 | **Piso para índice negativo** | Em 2020 a 2026 houve 24 meses negativos de IGP-M (pior −1,93%) e 9 de IPCA (pior −0,68%) | Pós-chaves: `max(0, variação)`. Antes das chaves não há piso | Opção `piso_zero`, desligada por padrão | **V**: é regra do código, não de cláusula. Muda o valor em 0,31% a 1,34% |
| 4 | **Evento de transição pós-chaves** | Só 43 contratos têm data de entrega; 62 não têm | "Entregue" quando o mês da cobrança é posterior ao mês da entrega; guarda o congelamento em `rec_entregas` e `rec_congelamentos` | Padrão: pelo vencimento da parcela; opção `COBRANCA` | **V**: nenhuma parcela aberta hoje distingue as duas regras. **Lacuna:** 62 contratos sem entrega são tratados como pré-chaves para sempre |
| 5 | **Juros e acréscimos** | 99 de 105 contratos têm acréscimo de 0,4% a 0,95% a.m. | Soma o acréscimo à variação de cada mês `(1 + índice + acréscimo)` | Juros adicional composto separado do índice | **D/V**: efeito de R$ 14,47, R$ 315,96 e R$ 124,75 nos contratos 6, 14 e 49 |
| 6 | **Mora** | 0 contrato define multa ou mora. Nas 5 baixas reais de 15/12, `multa` e `juros` são 0, **inclusive numa parcela vencida há 30 dias** (reserva 235, venc. 15/11, paga 15/12) | Multa 2% e mora 1% a.m. da tabela `num`; mora composta por dia | Padrão: mora simples; opção `COMPOSTA` | **V**: a prática real não cobra, o código cobra, o contrato não está disponível |
| 7 | **Correção de parcelas futuras** | Baixa real da reserva 308: parcela de R$ 30.000 com vencimento 16/12, paga em 15/12, saiu a R$ 34.851,79 (10,907 CUB × CUB de 12/2026), sem multa nem mora | Corrige pelo CUB do mês da baixa, mesmo antes do vencimento | Padrão: só vencidas; opção `corrige_futuras` | **C** como comportamento do Werk; **V** como cláusula |
| 8 | **Renegociações** | Duas, ambas em 15/12: reserva 177 (taxa fixa 1,34% a.m., total R$ 332.228,34) e reserva 188 (1,5% a.m., R$ 7.077,40, "planilha IPCA Eliane"). As duas com `moeda_id = 0` | Correção fixa composta mensal a partir da `base_mes` da renegociação | Recomeça da data-base da renegociação, mas **não guarda taxa contínua** | **D** (lacuna de modelo) e **V**. A regra da renegociação 2 vive numa planilha fora do sistema |

Nas cinco baixas reais, o valor cobrado é `quantidade de CUB × CUB do mês da baixa`, e não o CUB do mês do vencimento. Exemplo: 1,6142 CUB × R$ 3.195,36 (CUB de 12/2026) = R$ 5.157,97, contra R$ 5.157,95 gravado. Isso confirma o CUB com defasagem 0 e sem piso antes das chaves, e é o único comportamento comprovado em baixa real.

## 4. As 188 parcelas com divergência de quantidade de CUB

**Método.** Para as 1.888 parcelas abertas em CUB, sem renegociação nem permuta, comparei `R$ ÷ quantidade de CUB` com a cotação-base do contrato. Há 188 com diferença acima de 0,05%, em 11 de 80 contratos. O nominal dessas parcelas soma R$ 4.752.192,21.

**Qual quantidade confere com qual cotação**

| Verificação | Resultado |
|---|---|
| `rec_parcelas.qtd_cub` igual a `fluxo.valor_em_cub` | 172 de 188 |
| `rec_parcelas.qtd_cub` vazio | 16 de 188, todas do contrato 46 |
| `qtd_cub × cotação do contrato` fecha com o valor da parcela | **0 de 188** |

As duas tabelas guardam a mesma quantidade. O que não fecha é a **cotação-base do contrato**, e a diferença é sistemática por contrato, não ruído por parcela: cada contrato tem uma única cotação implícita.

| Contrato | Reserva | Data-base | Cotação do contrato = CUB de | Cotação implícita na quantidade = CUB de | Parcelas | Desvio | Sentido |
|---|---:|---|---|---|---:|---:|---|
| 27 | 343 | 31/10/2025 | 2025-10 | **2025-11** (+1 mês) | 47 | 0,121% | Werk cobra menos |
| 53 | 141 | 06/05/2022 | 2022-05 | **2022-06** (+1) | 37 | 2,883% | Werk cobra menos |
| 55 | 131 | 30/11/2020 | 2020-11 | **2020-12** (+1) | 28 | 1,039% | Werk cobra menos |
| 34 | 212 | 22/08/2024 | 2024-08 | **2024-07** (−1) | 21 | 0,666% | Werk cobra mais |
| 52 | 135 | 18/03/2020 | 2020-03 | **2020-04** (+1) | 20 | 0,132% | Werk cobra menos |
| 46 | 224 | 04/10/2023 | 2023-10 | **2025-08** (+22) | 16 | 7,497% | Werk cobra menos |
| 63 | 233 | 16/08/2023 | 2023-08 | **2023-07** (−1) | 10 | 0,095% | Werk cobra mais |
| 33 | 322 | 10/11/2025 | 2025-11 | **2025-10** (−1) | 4 | 0,121% | Werk cobra mais |
| 13 | 189 | 24/05/2022 | 2022-05 | **2022-09** (+4) | 3 | 5,816% | Werk cobra menos |
| 15 | 187 | 01/01/2022 | 2022-01 | **2022-02** (+1) | 1 | 0,427% | Werk cobra menos (é o 109694) |
| 23 | 328 | 30/10/2025 | 2025-10 | **sem mês correspondente** | 1 | 34,401% | Werk cobra menos |

**Leitura**
- **168 das 188 (89%) estão defasadas em exatamente 1 mês** em relação à cotação do contrato: 133 com o CUB do mês seguinte e 35 com o do mês anterior. Os dois sentidos convivem na carteira, então não é uma convenção única.
- **Fora desse padrão:** 20 parcelas, nos contratos 13 (+4 meses), 46 (+22 meses, e as 16 parcelas foram criadas ou ajustadas em 15/12 e não têm `qtd_cub` em `rec_parcelas`) e 23 (sem correspondência no CUB). Parecem recálculo posterior, mas **não consegui provar**.
- **Não é regra contratual comprovada:** não há texto de contrato, e a diferença muda de sentido de um contrato para outro.
- **Impacto estimado:** usando o CUB de 12/2026 para todas, a quantidade gravada resulta em **R$ 28.249,75 a menos** (−0,59% do nominal) que `R$ ÷ cotação do contrato`. É ordem de grandeza, não valor exato de cobrança.

**Duas leituras possíveis, que só o contrato resolve**
1. A cotação do contrato manda: a quantidade gravada está errada nos 11 contratos, e o Werk cobra a menos em 8 e a mais em 3.
2. A quantidade manda: a cotação do contrato está errada ou registra outra data (por exemplo, o CUB do mês da proposta).

## 5. O saldo residual 109694

**O que os dados mostram** (reserva 187, unidade 1101, título `1101/01`):

| Passo | Valor | Fonte |
|---|---:|---|
| Título original das chaves (107181) | R$ 188.479,80 | recebimento 5, campo `antes` |
| Baixa de R$ 50.000 em 26/11 | residual 138.479,80 (56,7887 CUB × 2.438,51) | recebimento 5 e `rec_congelamentos` |
| Título 109692 no snapshot de 14/12 | **R$ 225.012,05** (92,2744 CUB × 2.438,51) | recebimento 6, campo `antes` |
| Valor corrigido nessa data | R$ 298.739,91 | recebimento 6 |
| Pago em 14/12 | R$ 50.000 = 16,7367% do corrigido | recebimento 6 |
| Parcela paga proporcional | R$ 37.660,19 (15,4439 CUB), **igual ao 109692 gravado** | `fluxo` |
| Residual esperado | R$ 225.012,05 − 37.660,19 = **R$ 187.351,86** (76,8305 CUB) | cálculo |
| Residual gravado (109694) | **R$ 186.752,31** (76,5846 CUB) | `fluxo` e `rec_parcelas` 5281 |
| **Diferença** | **R$ 599,55** (0,2459 CUB = R$ 599,63) | |

- **O que o dado diz:** 109692 + 109694 somam R$ 224.412,50 (92,0285 CUB), e não os R$ 225.012,05 do snapshot. O split gravou o residual a partir de uma base de R$ 224.412,50.
- **Não é arredondamento nem a fórmula do Werk:** a parcela paga bate ao centavo com a fração proporcional, e só o residual não bate.
- **De onde veio a base de R$ 224.412,50:** **não está no banco.** `log` não registra esses títulos, e o aumento de R$ 138.479,80 para R$ 225.012,05 entre 26/11 e 14/12 (+R$ 86.532,25) também não tem origem registrada.
- **Contexto provável, não provado:** em 15 e 16/12 a unidade recebeu correções manuais (o recebimento 5 foi lançado depois como "correção 15/12/2026" e há backups `backup_ajuste_1101_cub_*` e `backup_ligacao_monet_*`). Qualquer um desses ajustes pode ter alterado o título entre o cálculo do split e o snapshot.
- **Por que isso importa:** é a **única** parcela das 188 que não segue o padrão por contrato; as outras 187 são sistemáticas.
- **Quem decide:** o financeiro deve confirmar se o cliente deve R$ 187.351,86 (proporcional) ou R$ 186.752,31 (gravado), e qual era o valor correto do título antes da baixa. Eu não corrijo nada.

## 6. Classificação final

### 6.1 Regras comprovadas e equivalentes entre Werk e SisWerk
- Contrato em CUB (99 de 105) e correção pelo CUB do mês da cobrança, defasagem 0, sem piso antes das chaves (confirmado nas 5 baixas reais, ao centavo).
- Recomeço da correção na data-base da renegociação (dois casos reais) e valor fixo quando não há índice próprio.
- Pagamento parcial corrige só o residual proporcional (a parcela paga do 109692 bate ao centavo).
- Defasagem do IPCA (2) e do IGP-M (1) por índice, igual nos dois motores com a janela `DEFASADA`.
- Contrato 49 com acréscimo zerado: diferença de R$ 0,01.

### 6.2 Divergências que exigem correção ou investigação
1. **188 parcelas de CUB** em 11 contratos: cotação do contrato e quantidade gravada não fecham. Auditar contrato a contrato com o texto assinado. Nenhuma correção automática.
2. **Resíduo 109694:** R$ 599,55 sem origem. Confirmar com o financeiro.
3. **62 contratos sem data de entrega:** a transição pós-chaves não pode ser determinada para eles.
4. **Renegociação com taxa contínua:** `com_renegociacoes` não tem campo de taxa. As renegociações 1 e 2 do Werk (1,34% e 1,5% a.m.) saem R$ 4.451,86 e R$ 106,16 abaixo no SisWerk.
5. **Regra da renegociação 2 fora do sistema:** "planilha IPCA Eliane". Registrar a regra no sistema antes de migrar.
6. **INCC de 12/2026 editado à mão** em 16/12 (`backup_incc_2026_12`, valor anterior 1.305,62516): confirmar a série oficial.
7. **Série oficial do CUB (Sinduscon):** a busca anterior não achou a tabela; falta a fonte oficial.

### 6.3 Decisões que dependem de validação contratual
| # | Decisão | Opções | Muda valor? |
|---|---|---|---|
| 1 | Janela pós-chaves | `DEFASADA` (padrão) ou `NIVEL_EVENTO` | sim, −0,8% a −1,2% com defasagem |
| 2 | Piso zero em índice negativo | sim ou não | sim, 0,31% a 1,34% |
| 3 | Transição pós-chaves | por vencimento ou por cobrança | hoje não distingue |
| 4 | Multa e mora | cláusula por contrato ou global (2% e 1%); simples ou composta; **cobrar ou não**, já que as 5 baixas reais não cobraram | sim, cresce com o atraso |
| 5 | Parcelas a vencer | corrigir ou manter o valor original | sim |
| 6 | Acréscimo pós-chaves | somado à variação mensal (Werk) ou composto (SisWerk) | sim, R$ 14,47 a R$ 315,96 nos exemplos |
| 7 | Renegociação | taxa contínua (modelo novo) ou valor fixo | sim, R$ 106,16 e R$ 4.451,86 nos exemplos |
| 8 | Base do CUB | cotação do contrato ou quantidade gravada, **contrato a contrato** | sim, R$ 28.249,75 estimados |
| 9 | Contratos sem entrega | como tratar os 62 | sim |
| 10 | Convenção de chave do INCC | referência ou uso, defasagem 1 e competência 2025-12 | sim |

## 7. Recomendação

- **A 4B continua bloqueada.** Atualizar o título do `fluxo` pelo reajuste, hoje, escreveria valores baseados em regras que ninguém comprovou por cláusula e em 188 parcelas cuja quantidade pode estar errada.
- **Sem escrever em nada**, o próximo passo é levantar os **11 contratos** da seção 4 e o texto assinado do **109694/reserva 187**, e preencher as decisões 1 a 10. O financeiro pode confirmar as decisões 4 a 7 sem o contrato.
- **Depois das decisões:** aplicar a migration `2026_12_28_100000` com `--path` em cópia isolada, gravar as opções de cada contrato e repetir o comparativo com a tolerância de R$ 0,01 por parcela.
- **Cadastro:** sugiro criar, em fase própria e aditiva, o campo "cotação de referência da quantidade" por contrato e a data de entrega obrigatória para contratos em andamento. Não implementei nada disso.

## 8. Limites

- **Sem cláusulas:** toda a matriz vem de parâmetros, baixas e código. Nada foi cotejado com texto de contrato.
- **Amostra de baixas:** só 5 baixas reais (todas de 15/12) e 2 renegociações, então multa, mora e renegociação têm pouca prova.
- **Dados em movimento:** os títulos de várias unidades foram ajustados à mão em 15 e 16/12. O que está no banco já pode refletir esses ajustes.
- **Origem do 109694:** não rastreada até o fato gerador; a sequência exata não está no banco.
- **Estimativa de impacto:** os R$ 28.249,75 usam o CUB de 12/2026 para todas as parcelas.
- **Não executei** a baixa nem a renegociação do Werk.
- **Arquivos de apoio** (fora do git): scripts `cub188.php` e `rastro109694.php` no scratchpad da sessão.


---

# Planilha de conferência dos 11 contratos de CUB e do título 109694 (19/12/2026)

> **Só leitura.** Nenhum contrato, parcela, índice ou banco foi alterado e a Fase 4B não foi iniciada. A planilha contém nomes de clientes e valores reais: fica em `backups\fase0_dumps_20261219` (fora do git) e não deve sair da empresa.

**Arquivo:** `backups\fase0_dumps_20261219\conferencia_cub_11_contratos_20261219.xlsx` (35.660 bytes, SHA-256 `76c9b3f8880db8d1d11d60ac78b448e438f64bec3f7216b77677cd3a6ed45e8c`), gerado a partir de `werk_prod_20261219`.

| Aba | Conteúdo |
|---|---|
| Leia-me | método, como ler as diferenças e como preencher |
| Contratos | 11 linhas: cliente, unidade, reserva, valor negociado, CUB total, data-base, cotação contratual × utilizada (com o mês do CUB de cada uma), parcelas afetadas, diferenças em R$, ajustes manuais, documentos e os campos de decisão, justificativa, responsável, data, aprovação e aprovador |
| Título 109694 | reconstituição passo a passo, histórico de ajustes da unidade 1101, documentos e campos de decisão próprios |
| Parcelas afetadas | as 188 parcelas, uma por linha, com filtro |
| Ajustes manuais | backups, recebimentos, ligações, vencimentos, entregas e renegociações por contrato |
| Documentos | 50 itens de checklist com situação e responsável |

**Números conferidos no arquivo:** 188 parcelas, nominal R$ 4.752.192,21, diferença na data-base R$ 21.700,72 e diferença estimada em 12/2026 de −R$ 28.249,74 (a soma por parcela dá −R$ 28.249,44, por arredondamento). Todas as decisões começam vazias e todas as aprovações como "Pendente".

**Achados novos ao montar a relação**
- **Cliente diferente no contrato 46:** a reserva aponta para o cód. 731 e o contrato de recebíveis para o cód. 1894. Os outros 10 coincidem.
- **Nome do cliente:** em `cli`, o campo `Nome` está vazio em 1.955 de 2.276 cadastros. O nome vem de `Razao`, que é o que as telas de recebíveis usam via `cli.Cod`.
- **Ajustes manuais registrados** só existem para os contratos 15 e 34 (backups, recebimentos, vencimentos e entregas de 15 e 16/12) e para o 46 (16 parcelas criadas ou ajustadas em 15/12). Nos demais só há a ligação em lote de 08 e 09/12.

**Limites:** os totais são valores fixos, sem fórmula, e as listas de decisão ficam numa aba oculta (`Listas`). Registrar a decisão na planilha não altera o sistema. Não validei a planilha no Excel; ela foi gerada e relida por código.

---

## Conferência Financeira: implementação local e revisão estática (19/12/2026)

**Situação: código escrito e revisado por leitura. NÃO executado: os testes isolados não rodaram, nenhuma migration foi aplicada, nenhuma pendência foi importada e nenhum banco foi alterado.** Nada foi commitado.

### O que existe no projeto (todos novos, sem alterar o legado)
- **Tela** `Financeiro > Conferência Financeira` (rota `conferenciaFinanceira.index`, `/financeiro/conferencia`, menu 04.009 nos dois seeders): lista com filtros e KPIs; detalhe com abas Resumo, Parcelas, Índices, Cálculos, Pagamentos, Histórico, Documentos e Decisão. Tudo por AJAX, com SweetAlert e indicador de processamento.
- **Fluxo:** Pendente → Em análise → Proposta de correção → Aprovação → Aprovada. A devolução volta para Em análise.
- **Segregação de funções:** quem registrou, alterou ou enviou qualquer proposta da pendência (a atual ou uma já devolvida) não aprova nem devolve. Vale também para administradores.
- **Controle de concorrência:** trava otimista por `versao` e conferência da `proposta_versao` na aprovação.
- **Permissões:** acesso à tela pelo menu (`menu_usuario`) e quatro ações em `com_permissoes` da empresa (`fin_conf_ver`, `fin_conf_analisar`, `fin_conf_propor`, `fin_conf_aprovar`), listadas na tela de permissões existente.
- **Auditoria:** trilha própria em `fin_conferencia_historico` (só inserção), na mesma transação InnoDB de cada passo.
- **Só registra:** aprovar não aplica nada. Contratos, parcelas, índices, `fluxo`, `cli` e `ca` são apenas lidos. Toda escrita vai para as quatro tabelas `fin_conferencia*`.
- **Importação** (`php artisan fin:conferencia-importar {base} [--gravar]`): simula por padrão e só grava com `--gravar`. É idempotente pela chave (`CUB:contrato:{id}`, `RESIDUAL:{fluxo_n}`, `CLIENTE:contrato:{id}`) e nunca reescreve uma decisão já registrada. Esperado na base atual: 13 pendências (11 de CUB, o título 109694 e o cliente do contrato 46), com 188 parcelas.
- **Arquivos:** `config/fin_conferencia.php`, migration `2026_12_29_100000_create_fin_conferencia_tables.php` (não aplicada), `FinConferenciaService`, `FinConferenciaPermissao`, `FinConferenciaImportador`, comando `FinConferenciaImportar`, `conferenciaFinanceiraController`, view, `public/js/financeiro/conferencia.js`, `public/css/financeiro/conferencia.css` e `tests/Unit/FinConferenciaTest.php` (21 testes em SQLite em memória).

### Revisão estática (sem executar)
- **Sintaxe:** `php -l` limpo em todos os arquivos PHP; o JavaScript compila.
- **Colunas do legado conferidas nas migrations do Werk:** as tabelas e colunas que o importador lê existem (`rec_ligacoes`, `rec_vencimentos`, `rec_renegociacoes`, `rec_entregas`, `rec_recebimentos`, `rec_recebimento_itens`, `rec_parcelas.renegociacao_id` e `rec_contratos`). O histórico de cada uma está protegido por `try/catch`, mas só é omitido sem aviso se a coluna faltar.
- **Interface:** as classes `tz-*`, `@yield('content')` e `@stack('scripts')` usados existem; `FinanceiroEscopo::autorizar` tem a assinatura esperada.
- **Defeitos achados e corrigidos:**
  1. O diálogo de erro ao abrir uma pendência seria fechado na hora pelo `Swal.close()` do chamador. O fechamento do indicador agora só ocorre no sucesso.
  2. A segregação só olhava o proponente atual. Quem propôs antes de uma devolução poderia aprovar a proposta refeita por outra pessoa. Agora o histórico também conta (há teste para isso).
  3. Textos longos podiam estourar as colunas do MySQL em modo estrito. A importação agora trunca título, cliente, unidade, empreendimento e documentos ao tamanho de cada coluna.
- **Limite da revisão:** o que depende de execução continua sem prova (a lógica dos 21 testes, o comportamento no MySQL 8.4 e a tela no navegador).

### Para executar os testes (precisa de autorização do modo automático)
```
C:\xampp82\php\php.exe vendor\bin\phpunit tests\Unit\FinConferenciaTest.php
```
Execute na pasta `d:\web\.laravel12\siswerk`. Os testes usam SQLite em memória e não abrem conexão com nenhum MySQL.

### Depois dos testes aprovados (nada disso foi feito)
1. Backup de `werk_prod_20261219` com SHA-256.
2. Migration só com `--path`: `php artisan migrate --database=financeiro --path=database/migrations/2026_12_29_100000_create_fin_conferencia_tables.php --force`.
3. `php artisan fin:conferencia-importar financeiro` (simulação) e, se bater com o esperado, `--gravar`.
4. Comparar o retrato dos três bancos e conferir a tela no navegador.

---

## Conferência Financeira: migration aplicada e simulação da importação (19/12/2026)

**Os 21 testes isolados passaram (192 asserções, 0 falhas), executados pelo usuário.** Em seguida, só em `3308/werk_prod_20261219`:

- **Backup antes de mexer:** `backup_3308_werk_prod_20261219_antes_conferencia_20261219.sql`, 70.517.763 bytes, 328 tabelas, SHA-256 `9bb46c27ab36028cf05d8b9fe3b3c684479c127061b7d3e4584ceed9681adf16`, conferido com `sha256sum -c` (arquivo `.sha256` ao lado). Está em `backups\fase0_dumps_20261219`, fora do git e com dados reais.
- **Migration:** `2026_12_29_100000_create_fin_conferencia_tables.php`, só com `--path` e `--database=financeiro`. A conexão `mysql` (`werk_acesso`) não tem `fin_receber_parcelas`, então foi ignorada pela própria migration.
- **Resultado:** 4 tabelas novas, todas InnoDB, `utf8mb3_unicode_ci`, vazias, com 3 FKs (`fin_conf_parcelas_fk`, `fin_conf_hist_fk`, `fin_conf_docs_fk`). `werk_prod_20261219` foi de 328 para 332 tabelas e de 140 para 141 migrations. `financeiro` (331 tabelas) e `werk_acesso` (19) não mudaram.
- **Legado intacto:** o `CHECKSUM TABLE` de `fluxo`, `cli`, `ca`, `reservas`, `rec_contratos`, `rec_parcelas`, `com_recebiveis`, `fin_receber_parcelas` e `cub` é idêntico antes e depois, tanto da migration quanto da simulação (arquivos `checksums_*_conferencia_20261219.txt`).

### Simulação da importação (nada gravado)
`php artisan fin:conferencia-importar financeiro` (sem `--gravar`): **13 pendências a criar, 0 existentes, 188 parcelas, 22 registros de histórico e 59 documentos.**

| Pendência | Parcelas | Diferença estimada (R$) |
|---|---:|---:|
| CUB contrato 13 | 3 | -3.310,84 |
| CUB contrato 15 | 1 | -1.049,17 |
| CUB contrato 23 | 1 | -3.195,22 |
| CUB contrato 27 | 47 | -1.092,22 |
| CUB contrato 33 | 4 | 1.549,63 |
| CUB contrato 34 | 21 | 9.620,10 |
| CUB contrato 46 | 16 | -10.125,22 |
| CUB contrato 52 | 20 | -216,69 |
| CUB contrato 53 | 37 | -18.035,89 |
| CUB contrato 55 | 28 | -2.756,03 |
| CUB contrato 63 | 10 | 361,81 |
| Residual do título 109694 | 0 | 599,55 |
| Cliente divergente (contrato 46) | 0 | 0,00 |

- **Totais que batem com a planilha de conferência:** 188 parcelas e soma de CUB de −28.249,74.
- **Vínculos (leitura):** os 11 contratos existem com reserva e cliente, e os 188 títulos existem no `fluxo`. Não há nenhuma parcela repetida entre pendências (188 `fluxo_n` distintos). O título 109694 aparece só na pendência de CUB do contrato 15 e na do residual: é o mesmo título nas duas, por desenho, e as chaves são diferentes.
- **Campos:** nenhum estouro de tamanho; todas as pendências têm cliente, unidade e empreendimento; todos os eventos de histórico têm data.
- **Parcelas marcadas como ajustadas em 15 a 16/12:** 38 (contrato 15: 1, contrato 34: 21, contrato 46: 16), igual à planilha.

### Ponto a decidir antes de gravar
O contrato 46 mostra os 16 ajustes de 15/12 na aba **Parcelas** (marca "ajustada") e nas observações, mas **não há evento próprio na aba Histórico**: os eventos vêm das tabelas `rec_*`, e essa criação em lote não deixou registro lá. Os contratos 23, 27 e 33 também não têm evento nenhum. A correção seria o importador gerar um evento "N parcela(s) criada(s) ou ajustada(s) a partir de 15/12" por contrato. Isso muda código já testado, então exigiria repetir os testes.

### Estado
Importação definitiva **não executada**: aguarda aprovação. Para gravar: `php artisan fin:conferencia-importar financeiro --gravar`. Desfazer: restaurar o backup acima, ou apagar as quatro tabelas (estão vazias) e a linha da migration.

---

## Conferência Financeira: importação gravada (19/12/2026)

Autorizada pelo usuário; código mantido, sem eventos históricos retroativos. `php artisan fin:conferencia-importar financeiro --gravar` em `3308/werk_prod_20261219`.

- **Gravado:** 13 pendências (11 CUB, 1 residual do título 109694, 1 cliente divergente do contrato 46), todas em `PENDENTE`; 188 parcelas, 35 registros de histórico (22 do legado e dos ajustes mais 13 de importação) e 59 documentos, todos `PENDENTE`.
- **Validação:** 0 chaves duplicadas; 188 `fluxo_n` distintos, nenhum repetido; 0 parcelas órfãs; 0 documentos duplicados. Parcelas por contrato: 13:3, 15:1, 23:1, 27:47, 33:4, 34:21, 46:16, 52:20, 53:37, 55:28, 63:10. Nominal R$ 4.752.192,21 e soma da diferença de CUB −R$ 28.249,74, ambos iguais à planilha. As 188 parcelas existem no `fluxo`, continuam em aberto e têm o mesmo valor. 13 de 13 contratos, reservas e clientes existem. Ajustadas: contrato 15 (1), 34 (21) e 46 (16).
- **Idempotência:** repetir o comando devolve 0 a criar e 13 já existentes, e as contagens não mudam.
- **Legado intacto:** o checksum de `fluxo`, `cli`, `ca`, `reservas`, `rec_contratos`, `rec_parcelas`, `com_recebiveis`, `fin_receber_parcelas` e `cub` é idêntico ao anterior à migration. `3308/financeiro` e `werk_acesso` não mudaram.
- **Desfazer:** restaurar `backup_3308_werk_prod_20261219_antes_conferencia_20261219.sql` (SHA-256 `9bb46c27ab36028cf05d8b9fe3b3c684479c127061b7d3e4584ceed9681adf16`).

**Divergências e pendências**
- O registro do residual guarda `parcelas_afetadas = 1`, mas a tabela de parcelas não tem linha dele, porque o título 109694 já está na pendência de CUB do contrato 15. A tela só mostra essa coluna para CUB.
- Os contratos 46 (16 ajustes de 15/12), 23, 27 e 33 não têm evento próprio no histórico. As marcas por parcela e as observações existem.
- A tela ainda não foi aberta no navegador e nenhum usuário comum tem as ações `fin_conf_*`. Só o usuário 1 (administrador) consegue usar.
- A aplicação das correções aprovadas não foi iniciada.

---

## Conferência Financeira: verificação na tela (19/12/2026)

Menu cadastrado (`MenuFinanceiroSeeder`: 1 linha em `werk_acesso.menu`, id 63, ordem 04.009) e liberado pelo usuário em "Menu Usuario". Abri `http://siswerk.local:8082/financeiro/conferencia` no Chrome do usuário (Claude in Chrome), só leitura: nada foi iniciado, proposto, aprovado nem gravado.

- **Lista:** 13 pendências, todas em Pendente, com os KPIs por situação e diferença de CUB de −R$ 28.249,74.
- **Detalhe aberto nos três tipos:** CUB (contrato 15), residual (título 109694) e cliente divergente (contrato 46). As abas Resumo, Parcelas, Índices, Cálculos, Pagamentos, Histórico, Documentos e Decisão carregam com dados reais. Console do navegador sem erros.
- **Conferido contra a análise anterior:** residual esperado R$ 187.351,86 contra gravado R$ 186.752,31 (diferença R$ 599,55); CUB de 01/2022 e 02/2022 lidos da tabela `cub`; recebimentos 5 e 6 da reserva 187; histórico com os ajustes de 15 e 16/12 e o backup de ajuste.
- **Contrato 46:** os 100 títulos do fluxo da reserva estão todos em nome do cliente do contrato (cód. 1894); nenhum no cliente da reserva (cód. 731, "ant. Pablo"). É só informação para o financeiro decidir.
- **Corrigido na hora:** a nota da aba Cálculos descrevia o sinal da "diferença na data-base" no sentido oposto. Agora explica cada diferença separadamente (arquivo `public/js/financeiro/conferencia.js`).
- **Detalhes cosméticos (texto já gravado na importação, não alterado):** a observação do cliente divergente cita o nome interno `titulos_por_cliente`; alguns textos mostram datas como `2026-11-26` e meses como `2022-01`.
- **Não verificado:** o fluxo de decisão (iniciar análise, propor, aprovar), os diálogos de SweetAlert, o comportamento de um usuário comum sem permissões e o registro de documentos. Esses passos gravam em `fin_conferencia*` e precisam de pelo menos duas pessoas com permissão.

---

## Financeiro SisWerk, Fase 5: Contas a Pagar (19/12/2026)

Pedido: concluir o Financeiro reaproveitando o já feito: `fin_pagar` e `fin_pagar_parcelas`, integração com Suprimentos e Projetos, baixas totais, parciais, múltiplas e estornos ligados ao `fluxo`, telas e permissões. Regra: não habilitar baixa efetiva sem provar integridade e recuperação de falha no `fluxo` (MyISAM). Trabalho só no ambiente local, sem commit, push ou deploy.

### 1. O que foi feito (código)
- **Migration** `2026_12_30_100000_create_fin_pagar_tables.php` (aditiva, InnoDB, **NÃO aplicada em `werk_prod_20261219`**): cria `fin_pagar` (obrigação: contrato de suprimentos, nota de compra, contrato de projeto) e `fin_pagar_parcelas` (chave única da origem, `fluxo_n` único, `valor_original` congelado, `valor_quitado`, `total_pago`, `saldo`). Nas tabelas de baixa da Fase 4A (vazias) acrescenta `natureza` (RECEBER/PAGAR), `plano` (imagem anterior do fluxo), `erro`, `conta_banco`, `confirmada_em` e `fin_baixas_vinculos.parcela_pagar_id`; `parcela_id` passou a aceitar NULL.
- **`FinPagarService`:** espelho idempotente (`espelharEmTransacao`, recusa fora de transação, valor original imutável, título nunca ligado a duas parcelas nem a uma parcela a receber), cancelamento pela origem (`cancelarEmTransacao`, recusa se há baixa), sincronização do que já foi lançado, lista, detalhe e conferência (saldo × baixas, título ausente, pago no legado, baixa sem DataPagto, baixa interrompida).
- **`FinPagarBaixaService`:** baixa efetiva (total, parcial com divisão da linha, várias parcelas numa baixa, várias baixas na mesma parcela), estorno, recuperação e captura do legado em modo sombra. Todas passam por `CentroCustoGuarda`, `fin_pagar_*` em `com_permissoes`, `num.DataFechamento`, `bancos.Cod`, chave de idempotência com hash do conteúdo e auditoria em `com_historicos`.
- **`FluxoPonte`:** dois métodos novos e estreitos, `baixar` e `desbaixar`. Só escrevem `Valor`, `ValorVenc`, `ValorPagto`, `DataPagto`, `DataVencBaixa`, `CodBancoMov`, `valor_correcao` e `valor_juros`. **`DataConc` fica de fora de propósito:** conciliar continua sendo do financeiro legado.
- **Integração (mesma transação da origem; falha do espelho desfaz a operação inteira):** `SupFinanceiroService::liberarParcela` e `liberarRetencao`, `SupNotaService::lancar` (e `cancelar`) e `PrjContratoService::acaoEtapa('lancar')`.
- **Permissões:** 5 ações `fin_pagar_ver|sync|baixar|estornar|recuperar` em `config/comercial.php`, checadas por `FinPagarPermissao` (menu da tela + linha em `com_permissoes`; o Comercial não precisa estar liberado).
- **Tela** "Contas a Pagar" (`/financeiro/pagar`, menu 04.010): `pagarFinanceiroController`, 10 rotas `pagarFinanceiro.*` com throttle, view, `public/css/financeiro/pagar.css` e `public/js/financeiro/pagar.js` (AJAX, SweetAlert com indicador de processamento, Chosen com `search_contains` no empreendimento). Itens de menu nos dois seeders (**não executados**).
- **Flag `FIN_BAIXA_EFETIVA` (`config/financeiro.php`), padrão `false`.** Desligada, o módulo só consulta, sincroniza e captura o que o legado já baixou; baixa e estorno manuais são recusados. **Baixa a receber continua bloqueada** (depende de reajuste validado, Fase 4B).

### 2. Desenho da baixa efetiva com o `fluxo` MyISAM
1. **Fase A, intenção:** em transação própria e já confirmada, valida tudo e grava a baixa como `PENDENTE` com o **plano** (imagem anterior de cada linha do fluxo, colunas novas, linha de saldo e marca).
2. **Fase B, execução:** em uma transação InnoDB, escreve o `fluxo` (cada escrita registra seu desfazer), os vínculos, as parcelas e marca `CONFIRMADA`.
3. **Erro comum:** desfaz o InnoDB, roda as compensações do `fluxo` e marca `FALHOU` com o motivo. Repetir a mesma chave e o mesmo conteúdo reaproveita a mesma linha.
4. **Compensação que falha:** a baixa fica `PENDENTE` com o erro e lança `FinCompensacaoIncompleta`. Nenhuma baixa nova é aceita no empreendimento enquanto houver pendente interrompida.
5. **Queda do processo:** a `PENDENTE` sobrevive ao rollback do servidor. `recuperar()` compara cada linha com a imagem anterior e a posterior do plano e devolve o `fluxo`; a linha de saldo é achada pela marca `Saldo da baixa FIN#{id}` no fim de `Obs`. Linha que não bate com nenhuma das duas imagens, ou linha de saldo já baixada ou ocupada por outro registro, **não é tocada** e vai para conferência manual.
6. **Estorno:** é uma nova baixa tipo ESTORNO que aponta para a original, nas mesmas duas fases. Recusa título conciliado, linha de saldo já baixada ou alterada (ordem inversa), período fechado e baixa que veio do legado.

### 3. Provas (cópia descartável `werk_smoke_conf_20261219`, porta 3308)
- **Smoke** [financeiro_pagar.php](tests/Smoke/financeiro_pagar.php) (recusa base sem "smoke" no nome; sem transação externa, porque a fase A precisa de commit real): **88 ok, 0 falhas** na primeira execução. Log: `backups\fase0_dumps_20261219\smoke_financeiro_pagar_20261219_run1.log`.
- **Cobertura:** espelho e duplicidade; flag desligada; usuário sem permissão (403); centro de custo 0; baixa total com juros; parcial com linha de saldo e segunda baixa na mesma parcela; uma baixa para duas parcelas; recusas (principal maior que o saldo, item repetido, período fechado, banco inexistente, título já baixado); estorno com o título voltando **idêntico em todas as colunas**; estorno fora de ordem e de título conciliado recusados; falha simulada depois de escrever o fluxo e antes do commit (e no estorno); queda simulada na baixa e no estorno seguida de recuperação; recuperação recusando linha de saldo alterada; compensação incompleta provocada com uma linha intrusa; captura do legado (3 capturadas, 2 divergentes não capturadas, sem escrever no fluxo); cancelamento da origem; integridade global e auditoria.
- **Resíduo:** as 52 tabelas MyISAM ficaram idênticas ao início (contagem e checksum). Sobrou só o `AUTO_INCREMENT` do `fluxo` na cópia (109.835 para 109.858); `cli` não mudou. Observação: `fluxo.created_at` tem `ON UPDATE CURRENT_TIMESTAMP` e muda a cada UPDATE, então a comparação linha a linha ignora essa coluna.
- **Bancos reais intactos:** `werk_prod_20261219` (332 tabelas, 141 migrations, 0 tabelas `fin_pagar*`, `fluxo` com 92.461), `3308/financeiro` (331 tabelas, 76 migrations) e `werk_acesso` (19 tabelas, 63 itens de menu). A produção 192.168.2.254 não foi acessada.
- **Verificação estática:** `php -l` em todos os arquivos, `node --check` no JS, a view Blade compila e `route:list` mostra as 10 rotas. Teste novo para o usuário rodar: [FinPagarIntegracaoTest.php](tests/Unit/FinPagarIntegracaoTest.php).

### 4. O que NÃO foi provado
- **As chamadas do espelho dentro de `liberarParcela`, `liberarRetencao`, `SupNotaService::lancar` e `PrjContratoService::acaoEtapa('lancar')` não rodaram de ponta a ponta.** Conferi variáveis, ordem (depois do lançamento no fluxo) e sintaxe, e o espelho em si foi exercitado pelo smoke. Rodar esses fluxos exigiria criar contrato, pedido e nota na cópia.
- **A tela não foi aberta no navegador.** Na base real ela mostraria "não instalado" até a migration ser aplicada. O JavaScript só passou em `node --check`.
- **A "queda" é simulada** (exceção sem compensação seguida de rollback manual), não um processo morto de verdade.
- **Concorrência** (duas pessoas baixando a mesma parcela) não foi testada; as travas `lockForUpdate` e as chaves únicas existem, mas o `fluxo` MyISAM não honra `lockForUpdate`. A proteção real contra duas escritas simultâneas no título é a conferência da imagem anterior na fase B.
- **O phpunit não foi rodado por mim.**

### 5. Pendências e bloqueios
1. **Aplicar a migration em `werk_prod_20261219`** (backup com SHA-256 antes e `--path`): `php artisan migrate --path=database/migrations/2026_12_30_100000_create_fin_pagar_tables.php --database=financeiro --force`. Rollback: restaurar o backup, ou apagar as duas tabelas (vazias) e restaurar as colunas de `fin_baixas*`.
2. **Rodar `MenuFinanceiroSeeder`** (insere 1 linha em `werk_acesso.menu`, "Contas a Pagar", ordem 04.010) e liberar o item para o usuário; dar as ações `fin_pagar_*` em `com_permissoes` aos demais usuários.
3. **`FIN_BAIXA_EFETIVA` continua desligada.** Só ligar depois de rodar o smoke contra uma cópia recente e de testar a tela com dois usuários.
4. **Sincronizar** os títulos que Suprimentos e Projetos já lançaram antes desta fase (a tela tem o botão; a base hoje não tem `sup_notas`, `sup_contratos` nem `prj_contratos`).
5. **Fora desta fase:** Terreno (os pagamentos do terreno 1 ficaram sem `fluxo_id`, pendência já registrada), tela de Contas a Receber, baixa efetiva a receber e reajuste (Fase 4B), segregação "quem libera não paga", e a aplicação das correções aprovadas da Conferência Financeira.
6. As cópias `werk_smoke_conf_20261219` e `werk_acesso_smoke_conf_20261219` continuam na 3308 e só são excluídas com autorização.

### 6. Ocorrência durante a obra
Ao criar `config/financeiro.php` sobrescrevi, sem ler antes, um arquivo que já existia e não está versionado (continha só a chave `pdftotext`, usada por `app/Services/Extrato/LeitorExtrato.php`). Recuperei o original (176 bytes) do histórico de arquivos do Claude e regravei com a chave preservada, junto das chaves novas. O teste `FinPagarIntegracaoTest` confere que `pdftotext` continua lá.

### 7. Arquivos
- **Novos:** `database/migrations/2026_12_30_100000_create_fin_pagar_tables.php`, `app/Services/Financeiro/{FinPagarService,FinPagarBaixaService,FinPagarPermissao,FinCrashSimulado,FinCompensacaoIncompleta}.php`, `app/Http/Controllers/financeiro/pagarFinanceiroController.php`, `resources/views/financeiro/pagar/index.blade.php`, `public/css/financeiro/pagar.css`, `public/js/financeiro/pagar.js`, `tests/Smoke/financeiro_pagar.php`, `tests/Unit/FinPagarIntegracaoTest.php`.
- **Alterados:** `app/Services/Integracao/FluxoPonte.php` (baixar e desbaixar), `SupFinanceiroService.php`, `SupNotaService.php`, `PrjContratoService.php`, `config/comercial.php`, `config/financeiro.php`, `routes/web.php`, `MenuFinanceiroSeeder.php` e `MenuSeeder.php`.

### Instalação local do Contas a Pagar em `werk_prod_20261219` (19/12/2026)
- **Backup antes:** `backup_3308_werk_prod_20261219_antes_contas_pagar_20261219.sql` (70.586.954 bytes, 332 tabelas), SHA-256 `3ec7a59a4a34d635118e27c0f178a522a79fd5527cb5633b5449cc84c02db10f`, conferido com `sha256sum -c`. O backup anterior não cobria a Conferência Financeira.
- **Migration:** só `2026_12_30_100000` via `--path` e `--database=financeiro`. A base foi de 332 para 334 tabelas e de 141 para 142 migrations. Criou `fin_pagar` e `fin_pagar_parcelas` (InnoDB, 0 linhas, 3 FKs novas, 341 no total) e as colunas novas em `fin_baixas` e `fin_baixas_vinculos`. Checksum de `fluxo`, `cli`, `ca` e `reservas` idêntico ao de antes.
- **Menu:** `MenuFinanceiroSeeder` inseriu 1 linha em `werk_acesso.menu` (id 64, 04.010, `pagarFinanceiro.index`); o menu foi de 63 para 64 e `menu_usuario` não mudou (275).
- **Permissões:** 5 linhas `fin_pagar_*` em `com_permissoes` para o usuário 1 (35 para 40). Só o usuário 1 tem permissões na base.
- **Testes:** `FinPagarIntegracaoTest` OK (6 testes, 45 asserções).
- **Tela:** a URL `/financeiro/pagar` respondeu 403, porque o item de menu 04.010 ainda não foi liberado para o usuário (falta liberar em "Menu Usuario"). A abertura da tela **não foi validada**.
- **Flag:** `FIN_BAIXA_EFETIVA` fora do `.env`, padrão `false`. Nenhuma baixa real foi feita.
- **Intactos:** `3308/financeiro` (331 tabelas, 76 migrations), `werk_acesso` (19 tabelas) e a produção.
- **Rollback:** restaurar o backup acima, ou apagar as duas tabelas vazias e restaurar as colunas de `fin_baixas*`.

### Contas a Pagar: validação ponta a ponta na cópia isolada (19/12/2026)
- **Ambiente:** servidor PHP temporário na porta 8095 (já encerrado), apontando para `werk_smoke_conf_20261219` e `werk_acesso_smoke_conf_20261219`. Origem controlada: 1 nota de compra de teste com 1 parcela ligada a um título que já existia no `fluxo` (nada foi escrito nele). Só na cópia: senha de teste do usuário 1, menu 04.010, 5 permissões `fin_pagar_*` e `ca_cod` 1001 no empreendimento 152.
- **Resultado:** com `ca_cod` 0 a sincronização foi recusada com a mensagem certa e sem gravar nada; com `ca_cod` válido criou 1 parcela (saldo R$ 2.125,94); repetir deu "0 criadas, 1 já existiam"; o detalhe mostrou origem, valores e título #109827; a Conferência respondeu "Sem divergências". Console do navegador sem erros. Baixa efetiva não executada.
- **Falhas achadas e corrigidas em `public/js/financeiro/pagar.js`:** (1) `customClass` passado como objeto quebrava o SweetAlert desta versão (`t.forEach is not a function`) e escondia os diálogos de resultado, detalhe, baixa e estorno; agora é texto; (2) a sincronização com falha aparecia com "✓ Concluído" verde, agora mostra aviso "Concluído com pendências"; (3) a contagem de obrigações no seletor ficava desatualizada depois de gravar, agora é atualizada. A correção (3) não foi vista em funcionamento; a (2) também não, porque o caso com falha só ocorreu antes da correção.
- **Não coberto:** Baixar e Estornar pela tela (exigem `FIN_BAIXA_EFETIVA`, mantida desligada), Capturar e Recuperar.
- **Bancos:** na cópia, checksum de `fluxo`, `cli`, `ca` e `reservas` idêntico ao do início; `fin_baixas` com 0 linhas. Nos reais, nada mudou (`werk_prod_20261219`: 334 tabelas, `fin_pagar` com 0, `fluxo` com 92.461; `financeiro` 331/76; `werk_acesso` 19).

---

## Lugano: proposta de cadastro e orçamento (19/12/2026)

Base: planilha `NA 2024 Viab.xlsx`, aba "RES MISTO 30 PAV" (posição de 13/08/2026), e o banco `werk_prod_20261219`, só leitura. Nada foi gravado em tabela. Proposta completa em `backups\fase0_dumps_20261219\lugano_proposta_cadastro_orcamento_20261219.json` (SHA-256 `bd385e1dcf7933f8432b4b9be127d820408036d693c6dae8026c81f27e56df31`, fora do git, com dados comerciais).

### Caminho de cadastro
- **Via oficial:** `EmpreendimentoService::constituir` parte de um terreno em `terreno_oportunidades` com status CONCLUIDA e `ca_cod`. O Lugano não tem terreno cadastrado (comprado antes do sistema, por permuta).
- **Proposta:** um método próprio e auditado, "constituir empreendimento a partir de centro de custo existente" (`ca_cod = 2014`, `oportunidade_id` NULL, que a coluna aceita), que reaproveita os mesmos passos de `constituir`: bloqueadores, liberações, disciplinas e licenças padrão. Ainda não implementado.
- **Orçamento executivo bloqueado:** `OrcService::criar` exige um Pacote de Orçamento Executivo liberado (`prj_pacotes` tem 0 linhas). A planilha não traz quantitativos, EAP nem composições. O que ela permite agora é a **viabilidade V1** (`emp_viabilidades`) e um custo paramétrico.

### Dados da planilha que servem ao cadastro
- **Estrutura:** bloco único, 30 pavimentos (térreo, G1 a G3, lazer, 9 de tipo 175, 8 de tipo 160, 4 de duplex inferior e 4 de duplex superior); 16.278,54 m² construídos; 126 vagas; terreno com escritura de 1.769,25 m² e área utilizada de 1.726,82 m²; I.A. 6 e T.O. 0,8.
- **Tipologias (R$ 10.700/m²):**
  - Tipo 160: 166,36 m² por R$ 1.780.052, 18 unidades.
  - Tipo 175: 177,02 m² por R$ 1.894.114, 16 unidades.
  - Duplex: 287,21 m² por R$ 3.073.147, 8 unidades.
  - Sala comercial: R$ 500.000, 6 unidades.
- **Viabilidade V1:**
  - VGV R$ 91.011.936.
  - Construção R$ 66.686.862,31 (16.278,54 m² x 1,3 x CUB R$ 3.151,24 de ago/26).
  - Outorga R$ 617.044,30.
  - Terreno (permuta) R$ 8.000.000.
  - A fórmula do custo da planilha foi conferida e fecha com R$ 67.303.906,61.
- **Margem:** 26,05% sem terreno, como na planilha, e 17,26% com a permuta no custo, no modelo do SisWerk. A margem mínima configurada é 18%.
- **Não há na planilha:** custo de projetos, comercial, tributos e financeiro, nem BDI, nem o mapa de qual unidade é de qual tipologia.

### Divergências a decidir antes de gravar
1. Unidades: 48 no mix, 46 em "vendidos + à venda" e 45 em `reservas`. Faltam no SisWerk as numerações 1902, 2602 e 2701.
2. Quantidades por tipo trocadas: Tipo 160 tem 8 pavimentos x 2 = 16 (planilha diz 18) e Tipo 175 tem 9 x 2 = 18 (planilha diz 16).
3. Vendidas: 22 unidades nas duas fontes, R$ 37.947.025,00 na planilha e R$ 37.943.595,02 no SisWerk. As unidades 1701, 1702 e 2201 estão "Vendido" com valor zero.
4. A planilha não desconta o terreno do resultado.
5. Aba principal com fator 1,3 e vagas extras de R$ 60.000; aba "(2)" com 1,4 e R$ 80.000, e `#DIV/0!` em P34.

Prompt para o Copilot ensinar o preenchimento campo a campo: [PROMPT-COPILOTO-LUGANO.md](PROMPT-COPILOTO-LUGANO.md).

### Limpeza do EMP-2026-001 e do terreno TR-2026-0001 em `werk_prod_20261219` (19/12/2026)
- **Autorizado pelo usuário:** apagar o empreendimento 152 (RESIDENCIAL JARDIM DAS ARAUCÁRIAS) e o terreno 1 que o originou, para cadastrar o Lugano completo antes de enviar à base oficial. Só na base local da porta 3308.
- **Backup antes:** `backup_3308_werk_prod_20261219_antes_limpar_emp152_20261219.sql` (70.592.003 bytes, 334 tabelas), SHA-256 `359e41cc5c1dcd74dc432df250e960d835385c331f28bb01406ec1b100224ac6`, conferido com `sha256sum -c`. É o único modo de desfazer.
- **Execução:** uma transação InnoDB, com as chaves estrangeiras ligadas, na ordem de dependência calculada pelas FKs (filhos antes dos pais; `orc_eap` e `emp_estrutura` por id decrescente por terem FK para si mesmas). Cada `DELETE` foi comparado com a contagem prevista, e o total e todas as tabelas foram comparados antes e depois do commit. Qualquer divergência desfaria tudo.
- **Removido:** 745 linhas em 44 tabelas. Empreendimento: 627 (orçamento com 143 itens de EAP, 87 itens e 17 quantitativos; projetos e pacote; 26 nós de estrutura, 51 unidades em `emp_unidades` e 51 em `com_unidades`; viabilidade; 171 históricos). Terreno: 118.
- **Resultado:** `emp_empreendimentos`, `com_unidades`, `emp_unidades`, `orc_eap`, `orc_orcamentos` e `prj_pacotes` com 0 linhas. Em `terreno_oportunidades` resta só o TR-2026-0002.
- **Preservado e conferido:**
  - Terreno 2 inteiro (13 análises, 9 documentos, 13 itens de parecer e 72 históricos), SINAPI (89 diferenças e 6 importações), 155 itens de modelos de EAP, `mig_vinculos_pendentes` (90) e `fin_conferencias` (13).
  - Legado: `fluxo` (92.461), `rec_parcelas` (5.922), `reservas` (343), `cli` (2.276) e `ca` (30), com checksum de `fluxo`, `cli`, `ca` e `reservas` idêntico ao anterior.
- **Outros bancos:** `3308/financeiro` (331 tabelas, 76 migrations, e o empreendimento 152 continua lá, por ser o laboratório) e `werk_acesso` (19 tabelas, 64 itens de menu, 276 vínculos) sem alteração. A produção não foi acessada.
- **Efeitos:** os contadores automáticos não voltam (próximo empreendimento id 153, próximo terreno id 3). Os 14 PDFs de `storage\app\terrenos` e a pasta vazia do 152 em `storage\app\empreendimentos` não foram tocados. Registros de `mig_vinculos_pendentes` que citam o 152 e o terreno 1 foram mantidos como histórico da migração.

### Limpeza do terreno TR-2026-0002 (North Residence) em `werk_prod_20261219` (19/12/2026)
- **Autorizado pelo usuário:** apagar também o último terreno, para deixar a base dos módulos novos limpa antes do cadastro completo do Lugano. Só na base local da porta 3308.
- **Backup antes:** `backup_3308_werk_prod_20261219_antes_limpar_terreno2_20261219.sql` (70.379.276 bytes, 334 tabelas), SHA-256 `a5feb25b99ad9d74f6c8136e7e405f26be1d98ced867e001f575070c6a8f20e7`, conferido com `sha256sum -c`. Desfazer só restaurando esse arquivo.
- **Mapeado antes (leitura):** 123 linhas em 7 tabelas. Sem ligação com `fluxo`, empreendimento, ativo (`terreno_ativos` 0) nem `ca_cod` (NULL), e sem pagamento com `fluxo_id`.
- **Execução:** uma transação InnoDB, FKs ligadas, cada `DELETE` comparado com a contagem mapeada e todas as 334 tabelas comparadas antes e depois. Removido: `terreno_parecer_itens` 14, `terreno_pareceres` 13, `terreno_analises` 13, `terreno_documentos` 9, `terreno_proprietarios` 1, `terreno_historicos` 72 e `terreno_oportunidades` 1.
- **Resultado:** `terreno_oportunidades`, `emp_empreendimentos`, `orc_orcamentos`, `prj_pacotes` e `com_unidades` com 0 linhas.
- **Preservado e conferido:** SINAPI (89 diferenças, 6 importações), 155 itens de modelos de EAP, `mig_vinculos_pendentes` (90), `fin_conferencias` (13), `fluxo` (92.461), `rec_parcelas` (5.922), `reservas` (343), `cli` (2.276) e `ca` (30). Checksum de `fluxo`, `cli`, `ca` e `reservas` idêntico ao anterior.
- **Outros bancos:** `3308/financeiro` (331 tabelas, 76 migrations, laboratório) e `werk_acesso` (19 tabelas, 64 itens de menu, 276 vínculos) sem alteração. A produção não foi acessada.
- **Arquivos em disco:** os 14 PDFs (3.427.452 bytes) em `storage\app\terrenos\financeiro` **não foram apagados**. As linhas de `terreno_documentos` do terreno 2 não citavam caminho de arquivo, então ficaram sem registro. Remoção do disco só com autorização separada.
- **Contadores:** não voltam (conferidos no `information_schema`). Próximo terreno id 3, empreendimento id 153, orçamento id 157 e pacote de projetos id 84.

### Remoção dos PDFs do terreno TR-2026-0002 do disco (19/12/2026)
- **Autorizado pelo usuário:** apagar os 14 PDFs que ficaram em `storage\app\terrenos\financeiro\2` depois da limpeza do terreno 2.
- **Antes:** conferi que eram exatamente 14 arquivos `.pdf`, nenhum rastreado pelo git (pasta ignorada) e nenhum citado por linha do banco, pois as linhas de `terreno_documentos` do terreno 2 já tinham sido removidas e não tinham caminho gravado.
- **Manifesto:** `backups\fase0_dumps_20261219\manifesto_pdfs_terreno2_apagados_20261219.txt`, com o SHA-256 e o tamanho de cada arquivo. Os PDFs em si não foram copiados, então não há como recuperá-los.
- **Execução:** a primeira tentativa foi bloqueada pela verificação de segurança do Claude Code, por usar variável no alvo do `rm`, e nada foi executado. Refiz com o caminho literal e apaguei só esses 14 arquivos e as três pastas que ficaram vazias (`terrenos\financeiro\2`, `terrenos\financeiro` e `terrenos`).
- **Resultado:** `storage\app\terrenos` não existe mais. As demais pastas de `storage\app` não foram tocadas. Banco e demais bancos sem alteração.

### Passo a passo manual do Lugano para o Copilot (19/12/2026)
- **Arquivo:** `PASSO-A-PASSO-LUGANO-MANUAL.md`, para colar no Copilot. O usuário cadastra pelas telas e o Copilot só ensina, em modo leitura.
- **Base:** regras lidas em `TerrenoService` (pendências por etapa), `TerrenoDecisaoService`, `TerrenoFechamentoService`, `EmpreendimentoService::constituir` e `config/terreno.php`. Os rótulos internos das abas de Estruturação vêm de `estruturacao.js`. Rótulos de campos que não confirmei estão marcados no arquivo para conferir na tela.
- **Risco encontrado:** a etapa 8, "Concluir aquisição", lança um DÉBITO no `fluxo` legado (MyISAM) por pagamento do cronograma, no centro de custo escolhido. No Lugano (`ca` 2014) isso entraria no financeiro real e pode duplicar o custo do terreno. O "Converter" também reaponta lançamentos abertos. O guia manda parar na etapa 7.
- **Controles frouxos hoje:** `TERRENO_SEGREGACAO=false` (quem prepara a aprovação também decide) e `TERRENO_BLOQUEAR_PENDENCIAS` desligada (avança com pendência e só registra no histórico).
- **Achado de praticidade (hipótese a testar):** para terreno já possuído, o caminho oficial exige 8 etapas, aprovação, contrato e cronograma que fecham com o valor, e o cadastro nasce com tipo "Residencial vertical" e padrão "Médio". Nenhuma gravação foi feita nesta tarefa.

### Proprietário original do terreno do Lugano (ca 2014), levantamento em leitura (19/12/2026)
- **Base e método:** `werk_prod_20261219`, só `SELECT`. Chaves usadas: `fluxo.CodCa = 2014`, `fluxo.Fornecedor → cli.Cod`, `fluxo.Desp → conta.Cod`, `reservas.centro_custo = 2014`, `reservas.cod_cli → cli.Cod`.
- **Comprovado (ligação por chave):** 9 lançamentos de DÉBITO no centro de custo 2014, conta 221 "AQUISICAO IMOVEL PERMUTA", descrição "Aquisição terreno Rua Dom Bosco 1.769,50m2", todos com o mesmo fornecedor: `cli.Cod = 1828`, ANDREON ADMINISTRADORA DE BENS LTDA., CNPJ 35.521.051/0001-43, Rio do Sul/SC. Não há outro fornecedor nessas contas e o cadastro não tem CNPJ duplicado.
- **Valores:** soma R$ 8.150.000. Sete parcelas pagas entre 04/04/2025 e 23/09/2025 (R$ 2.500.000) e duas em aberto para 31/12/2031: R$ 2.150.000 ("5 salas + 5 vagas") e R$ 3.500.000 ("02 aptos + 5 vagas de garagem"). A planilha de viabilidade diz R$ 8.000.000, diferença de R$ 150.000 a confirmar.
- **O mesmo cadastro 1828 também é comprador de 2 unidades do Lugano:** reservas 338 (1701) e 339 (1702), "Home", 200 m², Vendido, valor 0. É coerente com as "02 aptos" da permuta, mas a ligação é inferência, não chave.
- **NÃO comprovado:** percentual de propriedade (`terreno_proprietarios` e `permuta_dados` estão com 0 linhas, `ca.matricula_mae` vazio) e CPF de pessoa física. O campo `cli.Cont` traz o nome de um contato, que não prova ser sócio nem proprietário. As 5 salas da permuta não aparecem como reservas do 1828.
- **Outras evidências:** matrícula 63752 citada na descrição de uma despesa de certidão (fornecedor 96); área 1.769,50 m² na descrição contra 1.769,25 m² da escritura na planilha; assessoria jurídica da permuta (fornecedor 1494) não é proprietário.
- **Tabelas de permuta vazias:** `permutas`, `permuta_dados`, `permuta_documentos`, `permuta_vendas`, `com_permutas` e `terreno_proprietarios` têm 0 linhas, então não há documento nem contrato de permuta registrado no sistema.
- **Observação:** `terreno_oportunidades` já tem 1 linha (id 3, "Terreno Jardim América") e `terreno_historicos` 1 linha. Nada que eu tenha criado.

### Prévia HTML: Aquisição de Terreno com modo "Terreno já adquirido" (19/12/2026)
- **Arquivo:** `previa-terreno-ja-adquirido.html` (na raiz do projeto, um arquivo só, sem acesso a banco). Abre no navegador por duplo clique.
- **Pedido:** manter o fluxo atual para "Nova aquisição" e permitir "Terreno já adquirido", vinculando um centro de custo existente (referência: LUGANO, `ca.Cod` 2014), sem repetir negociação, contrato ou compra, e sem lançar nada no `fluxo`.
- **Proposta mostrada na prévia:** etapas `Vínculo → Regularização → Concluída`; leitura somente `SELECT` dos 9 lançamentos de aquisição (R$ 8.150.000, fornecedor 1828); abas Dados, Proprietários, Documentos, Valores e Histórico; pendências calculadas ao vivo; confirmação que lista o que grava (`terreno_oportunidades`, `terreno_proprietarios`, `terreno_documentos`, `terreno_ativos`, `terreno_historicos`) e o que não toca (`fluxo`, `ca`, `cli`, `reservas`, `rec_*`, `terreno_pagamentos`).
- **Plano técnico (não implementado):** migration aditiva (`terreno_oportunidades.modalidade`, índice único em `terreno_ativos.ca_cod`), `TerrenoRegularizacaoService` com `CentroCustoGuarda` e sem `FluxoPonte`, rotas e aba "Regularização", testes isolados e smoke em cópia. `concluir`, `converter` e as 8 etapas ficam só para a modalidade `NOVA`.
- **Decisões abertas:** valor oficial (R$ 8.150.000 do financeiro ou R$ 8.000.000 da planilha), percentual de cada proprietário (não comprovado), data da aquisição, quais documentos bloqueiam neste modo (proposta: matrícula, ônus reais e certidões dos proprietários), área (1.769,25 ou 1.769,50 m²) e permissão (reaproveitar `criar` e `fechar` ou criar `regularizar`).
- **Nenhum código, banco ou configuração foi alterado.**

---

## Aquisição de Terreno: modalidade "Terreno já adquirido" (19/12/2026)

**Situação:** implementado no código e validado em cópia descartável. A migration **não foi aplicada** em `werk_prod_20261219`, em `3308/financeiro` nem em `werk_acesso`. Sem commit, push ou deploy.

### O que mudou
- **Duas modalidades:** "Nova aquisição" (fluxo de 8 etapas, inalterado) e "Terreno já adquirido" (Vínculo e Regularização). O botão novo "Terreno já adquirido" fica ao lado de "Nova oportunidade".
- **Vínculo:** escolhe um centro de custo de obra livre (`ca` tipo D), com a `CentroCustoGuarda`. Bloqueia centro nulo, 0, negativo, inexistente, de outro tipo ou já vinculado a outro terreno ou empreendimento. A trava de duplicidade é `GET_LOCK` por base e centro.
- **Regularização:** abas Regularização, Proprietários, Documentos, Valores e Histórico. Só 3 documentos bloqueiam: matrícula atualizada, certidão de ônus reais e certidões dos proprietários. Dispensa exige justificativa de 10 caracteres ou mais, e documento vencido não vale.
- **Valores:** o valor declarado, as despesas, a data e a fonte são digitados. O financeiro aparece só como referência, somente leitura (SELECT no `fluxo`, contas 112, 191, 221 e 226). Nada é copiado.
- **Conclusão:** cria o `terreno_ativos` e marca a oportunidade como concluída, com `lancamentos_no_financeiro: 0` no histórico. **Não usa a `FluxoPonte`.**
- **Guardas:** `avancar`, `retornar`, `atualizar` e `converter` recusam terreno já adquirido, com mensagem clara.
- **Entrega:** o terreno concluído aparece como candidato a "Constituir empreendimento" e nasce com o mesmo `ca_cod`.

### Arquivos
- **Migration (não aplicada):** `database/migrations/2026_12_31_100000_add_modalidade_to_terreno.php`, aditiva. Colunas `modalidade` (padrão `NOVA`), `reg_valor_aquisicao`, `reg_despesas`, `reg_data_aquisicao` e `reg_valor_fonte`, mais os índices `idx_terreno_modalidade` e `idx_terreno_ca_cod`. Sem índice único em `ca_cod`.
- **Serviço novo:** `app/Services/Terreno/TerrenoRegularizacaoService.php`.
- **Editados:** `TerrenoService.php`, `TerrenoFechamentoService.php`, `TerrenoController.php`, `routes/web.php` (5 rotas `terrenos.regularizacao.*`), `config/terreno.php`, `resources/views/terrenos/index.blade.php` e `public/js/terrenos/aquisicao-terreno.js`.
- **Testes:** `tests/Unit/TerrenoRegularizacaoTest.php` e `tests/Smoke/terreno_regularizacao.php`.
- **Permissões:** reaproveitadas, sem ação nova. `criar` vincula e edita, `fechar` conclui, e documentos e proprietários usam as ações dos serviços existentes.

### Testes
- **Isolados (SQLite):** 31 testes e 114 asserções, todos OK. A suíte inteira tem 327 testes e 1 falha antiga (`ExampleTest`, rota `/` responde 302).
- **Smoke em MySQL 8.4 (cópia `werk_smoke_terreno_20261219`):** 55 ok e 0 falhas, com o Lugano (ca 2014) como referência. Tudo roda numa transação desfeita no fim, e o próprio smoke confere o rollback.
  - **Legado lido:** 9 lançamentos, R$ 8.150.000,00 (pago R$ 2.500.000,00, em aberto R$ 5.650.000,00), fornecedor `cli` 1828.
  - **Prova de integridade:** as 52 tabelas MyISAM (`fluxo`, `cli`, `ca`, `reservas`, `rec_*` e outras) ficaram idênticas em linhas e checksum, e o auto_increment do legado não mudou.
  - **Idempotência e duplicidade:** repetir o vínculo, repetir a conclusão e repetir o salvar não duplicam nada.
  - **Constituir empreendimento:** nasce com o centro de custo 2014 e a origem no terreno.
  - **Aquisição nova:** continua igual, com modalidade `NOVA`, e avança de Oportunidade para Triagem.
- **Tela, no navegador (servidor isolado na porta 8095 apontando para as cópias):**
  - O modal "Terreno já adquirido" lista 17 centros livres, e a busca "lugano" encontra o 2014. O nome, o município e a UF vêm preenchidos.
  - Após vincular: "Terreno TR-2026-0002 vinculado ao centro de custo. Nenhum lançamento foi gerado no financeiro."
  - Aparecem as 8 pendências, o botão "Concluir regularização" desabilitado e a aba Valores com R$ 8.150.000,00 lançado, em modo somente leitura.
  - Console sem erros. O servidor foi encerrado.

### Defeitos achados pelos testes e corrigidos
1. **Sinal do valor:** o `fluxo` grava débito com sinal negativo, e a tela mostrava total R$ -8.150.000,00. Agora o serviço usa o valor absoluto. Os testes isolados usavam valores positivos e não pegaram isso; foram ajustados para o formato real.
2. **Histórico espúrio:** no MySQL, `8150000.00` contra `8150000` gerava histórico sem mudança real. Criei `diferenca()`, com comparação numérica nos decimais.
3. **Teste do smoke:** a listagem padrão só traz terrenos em andamento, então o smoke passou a listar todas.

### Preservado
- `werk_prod_20261219`: 334 tabelas, 1 terreno (o seu `Terreno Jardim América`), 0 empreendimentos e `fluxo` com 92.461 linhas. A coluna `modalidade` não existe lá.
- `3308/financeiro` e `werk_acesso`: sem mudança. A produção não foi acessada.
- **Na cópia isolada `werk_smoke_terreno_20261219`:** a migration foi aplicada e a minha prática na tela deixou o terreno TR-2026-0002 (Lugano) vinculado. Isso é só da cópia.

### Evidências (em `backups\fase0_dumps_20261219`, fora do git)
- **Dump de origem:** `origem_werk_prod_20261219_para_smoke_terreno.sql`, 70.375.328 bytes, SHA-256 `df86eead8f8b4cd2084ddfef5da8bf015bef4eefc4f7c5947c84aef4cdba5cc5`, conferido.
- **Log do smoke:** `smoke_terreno_regularizacao_20261219.log`, SHA-256 `9597d79979eaf862372ab43189a839dbe00cec671bc07d0423f4919f9f397af8`.

### Limites
- **Concorrência:** a trava `GET_LOCK` não foi testada com dois usuários disputando o mesmo centro.
- **Telas não percorridas:** só vi o vínculo, a aba Regularização e a aba Valores. Não percorri Proprietários, Documentos, o diálogo "Concluir regularização" nem o usuário comum sem permissões.
- **Dados do Lugano:** o percentual do proprietário, a data da aquisição e o valor oficial ainda precisam de decisão sua. O guia usa o `cli` 1828 só como sugestão.
- **Orçamento e projetos:** não fazem parte desta etapa.

### Para usar na base `werk_prod_20261219` (precisa de autorização)
1. Backup com SHA-256 da base.
2. Aplicar só a migration `2026_12_31_100000` com `--path`.
3. O item de menu "Aquisição de Terreno" já existe, e as permissões `criar` e `fechar` já valem para o usuário 1.

**Desfazer:** restaurar o backup, ou remover as 5 colunas e os 2 índices e a linha da migration.

### Aplicação da migration `2026_12_31_100000` em `werk_prod_20261219` (19/12/2026)
- **Autorizado pelo usuário, sem novo backup** (decisão dele). O último backup da base é anterior a esta migration. O retrato de antes está em `backups\fase0_dumps_20261219\retrato_antes_migration_terreno_20261219.txt`.
- **Comando:** `artisan migrate --path=database/migrations/2026_12_31_100000_add_modalidade_to_terreno.php --force`. Nenhuma outra migration rodou.
- **Resultado em `werk_prod_20261219`:** 334 tabelas, como antes. A tabela `terreno_oportunidades` ganhou `modalidade` (varchar(12), padrão `NOVA`), `reg_valor_aquisicao`, `reg_despesas`, `reg_data_aquisicao` e `reg_valor_fonte`, mais os índices `idx_terreno_modalidade` e `idx_terreno_ca_cod`. O terreno 3 (TR-2026-0001, "Terreno Jardim América") ficou intacto e com `modalidade = NOVA`.
- **Legado:** o checksum de `fluxo`, `cli`, `ca` e `reservas` é idêntico ao de antes.
- **Registro da migration:** a linha foi para `werk_acesso.migrations` (57 para 58), que é a conexão padrão do `artisan`, e não para `werk_prod_20261219.migrations` (continua com 142). É a única alteração em `werk_acesso`.
- **Outros bancos:** `3308/financeiro` não mudou (a coluna não existe lá, 331 tabelas, 76 migrations). A produção não foi acessada.
- **Desfazer (sem backup novo):** remover as 5 colunas e os 2 índices de `terreno_oportunidades` em `werk_prod_20261219` e apagar a linha da migration em `werk_acesso.migrations`. Os dados do terreno 3 não são tocados.

### Lugano: remoção do TR-2026-0002 e vínculo do TR-2026-0001 ao centro de custo 2014 (19/12/2026)
- **Pedido do usuário:** o processo está certo, mas o terreno devia ser ligado ao projeto que já andava. Remover o `TR-2026-0002 • LUGANO` (modalidade "Já adquirido", criado por ele às 20:55) e vincular o `TR-2026-0001 • Terreno Jardim América`.
- **Retrato antes de apagar:** `backups\fase0_dumps_20261219\retrato_terreno4_lugano_removido_20261219.json`, SHA-256 `1eeb63c7d0f227ae93b20742cf035f40047d0f366bafd4366ededc8f13cc25db` (a oportunidade 4, as 9 linhas de documentos e a 1 de histórico, e a linha do terreno 3 antes do vínculo). Sem backup completo da base, por decisão do usuário.
- **Transação única em `werk_prod_20261219`:** apagou 9 documentos, 1 histórico e a oportunidade 4, conferindo cada contagem antes de confirmar. O script abortaria se o terreno 4 tivesse proprietário, ativo, pagamento ou empreendimento, e não abortou.
- **Vínculo:** `terreno_oportunidades.ca_cod` do terreno 3 passou de NULL para 2014, validado pela `CentroCustoGuarda` (centro de obra tipo D, sem outro terreno nem empreendimento nele). Histórico gravado: "VÍNCULO COM CENTRO DE CUSTO", sem lançamento no financeiro.
- **Resultado:** terrenos de 2 para 1 e documentos de 18 para 9. O terreno 3 mantém modalidade `NOVA`, etapa Triagem, 13 análises, 9 documentos e 1 proprietário. O histórico foi de 66 para 67 linhas, sem órfãos. O checksum de `fluxo`, `cli`, `ca` e `reservas` é idêntico.
- **Atenção:** a etapa 8 "Concluir aquisição" grava um débito no `fluxo` por pagamento do cronograma. Com o centro 2014, isso duplicaria os 9 lançamentos já existentes (R$ 8.150.000). O vínculo não gera lançamento, mas essa etapa não deve ser concluída sem uma decisão antes.

### Etapa Compra do terreno vinculado ao legado: sem duplicar o fluxo (19/12/2026)
- **Problema:** o TR-2026-0001 foi ligado ao centro de custo 2014 (Lugano), que já tem 9 lançamentos de aquisição (R$ 8.150.000). A etapa 8, "Concluir aquisição", gravaria um débito no `fluxo` por pagamento do cronograma e duplicaria o custo.
- **Regra nova, em `TerrenoFechamentoService`:** se o terreno já está ligado a um centro de custo e esse centro **já tem lançamentos de aquisição** (contas 112, 191, 221 e 226), a conclusão **não grava nada no `fluxo`**.
  - **Cria só o ativo Terreno** e conclui. Os pagamentos planejados passam a `VINCULADO`, como referência, sem `fluxo_id`.
  - **Centro fixo:** o centro é o do vínculo. O que vier no formulário (outro centro, "criar empreendimento") é ignorado, e a `CentroCustoGuarda` valida o centro.
  - **Pendências:** não exige mais pagamentos para gerar nem proprietário no cadastro `cli` (isso era só para o contas a pagar).
  - **Histórico:** `AQUISIÇÃO CONCLUÍDA` com `modo = VINCULADO_AO_LEGADO`, `lancamentos_no_financeiro = 0` e quantos lançamentos o centro já tinha.
  - **Converter:** "Converter em empreendimento" é recusado nesse caso (criaria outro `ca` e reapontaria lançamentos). O caminho é "Constituir empreendimento", que nasce no centro 2014.
- **Não muda:** terreno sem vínculo, ou ligado a um centro **sem** lançamentos de aquisição, gera no `fluxo` como antes.
- **Tela:** a aba Fechamento mostra o aviso do centro vinculado, o modal "Concluir aquisição" vira uma confirmação sem campos, e o botão "Converter" some. O detalhe passou a devolver `centro_vinculado`.
- **Arquivos:** `TerrenoFechamentoService.php`, `TerrenoService.php`, `public/js/terrenos/aquisicao-terreno.js`, `tests/Smoke/terreno_compra_vinculada.php`.
- **Testes:** suíte inteira com 327 testes e só a falha antiga do `ExampleTest`. Smoke na cópia `werk_smoke_terreno_20261219`: 23 ok e 0 falhas. Log: `smoke_terreno_compra_vinculada_20261219.log`.
  - **Bloco A (Lugano):** 0 linhas novas no fluxo, legado idêntico (`fluxo`, `cli`, `ca`, `reservas` e `rec_parcelas`), ativo no centro 2014 e "Constituir empreendimento" funcionando.
  - **Blocos B e C:** geram 2 lançamentos cada no fluxo da cópia, como antes. Esse resíduo de 4 linhas fica só na cópia.
- **Bancos reais:** `werk_prod_20261219` não foi tocado nesta etapa (92.461 linhas no `fluxo`, TR-2026-0001 com `ca_cod` 2014, já na etapa Aprovação, movido pelo usuário).
- **Defeito antigo encontrado, não corrigido:** `converter()` usa `$abertos` sem defini-la (linha 450). O "Converter em empreendimento" falha com "Não foi possível concluir a operação; nada foi gravado" em qualquer aquisição comum. Existia antes desta etapa, não afeta o Lugano e merece correção separada.
- **Limite:** a tela não foi aberta no navegador. O JavaScript só passou no `node --check`.

### Correção do "Converter em empreendimento" (19/12/2026)
- **Defeito:** em `TerrenoFechamentoService::converter()` a variável `$abertos` era usada no histórico sem nunca ser definida. A rotina criava o centro de custo e reapontava os lançamentos, mas falhava no fim, e o desfazer revertia tudo ("Não foi possível concluir a operação; nada foi gravado"). Nenhuma aquisição comum conseguia converter.
- **Correção:** uma linha: `$abertos = $ponte->abertos($fluxoIds, ['N', 'CodCa']);` e o laço passa a usar essa variável.
- **Prova na cópia `werk_smoke_terreno_20261219`** (`tests/Smoke/terreno_converter.php`):
  - **Antes:** 8 ok e 5 falhas. A conversão falhava, e a compensação já funcionava.
  - **Depois:** 13 ok e 0 falhas.
  - **Falha depois de gravar no legado:** com a tabela do ativo indisponível, o `ca` criado foi removido e os lançamentos voltaram ao centro anterior.
  - **Conversão normal:** criou 1 centro novo (2903), apontou oportunidade e ativo para ele e reapontou os 2 lançamentos em aberto. O histórico `EMPREENDIMENTO CRIADO` traz os lançamentos, e converter de novo é recusado sem duplicar.
- **Logs:** `smoke_terreno_converter_ANTES_20261219.log` e `smoke_terreno_converter_DEPOIS_20261219.log`.
- **Resíduo:** a cópia ficou com os terrenos, o centro 2903 e os lançamentos de teste. Os bancos reais não foram tocados.
- **Não coberto:** a tela do botão não foi aberta, e o terreno TR-2026-0001 do Lugano não usa esse caminho.

### Etapa Compra: pendências reais e atalho para a aba Fechamento (19/12/2026)
- **Queixa do usuário:** no Resumo da etapa Compra, a pendência dizia só `Use "Concluir aquisição" para finalizar (escritura, registro e imissão na posse)`, sem dizer onde ficam os botões (aba Fechamento).
- **Mudança:**
  - **Backend (`TerrenoService::pendencias`, caso FECHAMENTO):** passa a listar o que de fato bloqueia a conclusão, reaproveitando `TerrenoFechamentoService::pendenciasConclusao` (data da escritura, do registro, da imissão, matrícula resultante, documentos obrigatórios, pagamentos e a soma do contrato). Se não falta nada, diz "Tudo pronto: abra a aba Fechamento e clique em Concluir aquisição".
  - **Tela (`aquisicao-terreno.js`):** o aviso da etapa Compra ganhou o botão "Abrir a aba Fechamento" e a lembrança de que lá ficam "Escritura, registro e imissão" e "Concluir aquisição". Um clique troca a aba.
- **Testes:** no detalhe de um terreno em Fechamento, a lista mostra as 4 pendências reais, e depois de preenchê-las passa a mostrar só a soma do contrato. Smokes na cópia: `terreno_compra_vinculada` 23 ok e `terreno_converter` 13 ok, sem falhas. O JavaScript passou no `node --check`. A tela não foi aberta no navegador.
- **Fato novo no projeto, fora desta frente:** existe a migration `2026_12_19_110000_terreno_permuta_apartamentos.php` (colunas `permuta` e `permuta_descricao` em `terreno_propostas` e `terreno_contratos`), já presente em `werk_prod_20261219`, e `TerrenoFechamentoService`, `TerrenoDecisaoService` e `TerrenoService` foram editados por outra via às 21:20 e 21:23 para usá-la. Não são alterações minhas. A cópia `werk_smoke_terreno_20261219` não tinha essas colunas, e apliquei essa migration **só na cópia** para os testes rodarem.
- **Limite:** o smoke de regularização (`terreno_regularizacao`) falhou na cópia por resíduo de testes anteriores, não por regressão: o TR-2026-0002 da prática de tela ainda prende o centro 2014 lá. Ele não foi repetido. A suíte isolada tem 327 testes e só a falha antiga do `ExampleTest`.
- Bancos reais não tocados nesta etapa.

### Aquisição de Terreno: toda pendência e todo erro com link para onde se resolve (19/12/2026)
- **Pedido do usuário:** "isso tem que ficar claro, sempre com link para erro".
- **Mudança (só tela, `public/js/terrenos/aquisicao-terreno.js` e uma linha em `resources/views/terrenos/index.blade.php`):**
  - **Mapa de destinos (`alvoDe`):** associa cada mensagem à aba que a resolve (Documentos, Contrato e pagamentos, Proprietários, Análises, Viabilidade, Pareceres e aprovação, Negociação, Fechamento, Resumo; na regularização, Valores, Documentos, Proprietários e Regularização). Mensagens que mandam "Constituir empreendimento" levam à Estruturação do Empreendimento.
  - **Pendências do Resumo:** cada linha ganha "→ Abrir <aba>".
  - **Diálogo "Atenção" de erro:** cada mensagem ganha o mesmo link. O clique fecha o aviso e os modais abertos e troca de aba.
  - **Cartão "Pagamentos planejados" (Fechamento):** com o terreno vinculado a um centro que já tem os lançamentos, passa a "Não se aplica: já lançado no financeiro" e conta como concluído.
- **Verificação:** das 155 mensagens que os serviços do Terreno podem emitir, conferi o destino de cada uma e ajustei a ordem das regras. Por exemplo, "Registre a revisão jurídica das cláusulas…" leva a Contrato e pagamentos, e "Documento obrigatório pendente: Contrato assinado" leva a Documentos. O JavaScript passou no `node --check`, a view compila e a rota `emp.index` existe.
- **Sem link por desenho:** erros de validação de um campo que está no próprio modal aberto (data inválida, selecione a conta) e erros sem aba que os resolva (permissão, "nada foi gravado").
- **Limite:** a tela não foi aberta no navegador. O mapa usa palavras da mensagem, então uma mensagem nova pode ficar sem link até entrar uma regra.

---

## Assistente da estrutura física por intervalos DE/ATÉ (19/12/2026)

Substitui o gerador antigo ("Gerar unidades") da aba **Estrutura física** do Empreendimento. Implementado só no código local; **a migration NÃO foi aplicada em `werk_prod_20261219`**. Sem commit, push nem deploy.

**O que mudou**
- **Botão novo:** "Assistente da estrutura" (no lugar de "Gerar unidades") e "Lotes gerados" (aparece quando há lote).
- **5 passos:** 1 Edifício (obra, bloco, total de pavimentos, vagas, numeração), 2 Pavimentos (faixas De/Até: térreo, garagem, lazer, residencial, comercial, cobertura, técnico), 3 Unidades (tipologia por intervalo, unidades por andar, 1 ou 2 níveis para duplex), 4 Prévia por pavimento, 5 Conferir. Painel "Resumo" calculado pelo servidor.
- **Validações no servidor:** quantidade por tipologia, sobreposição de intervalos, unidade em garagem/técnico, duplex em quantidade par de pavimentos, vagas vs. total, área vs. quadro de áreas. Cada erro traz "→ Ir para <passo>".
- **Geração em lote** (uma transação) e **desfazer com justificativa (mín. 10 caracteres)**, com histórico de auditoria. Pavimentos e unidades que já existiam nunca entram no lote nem são removidos.
- **Arquivos:** `EstruturaFisicaService`, migration `2026_12_31_110000_create_estrutura_fisica_lotes` (tabela `emp_estrutura_lotes`; colunas `classe`, `nivel`, `lote_id` em `emp_estrutura`; `estrutura_sup_id`, `lote_id` em `emp_unidades`), 3 rotas `emp.fisica.*`, config `empreendimento.estrutura_fisica`, JS/CSS do assistente. Removida a rota `emp.unidades.gerar`.

**Validação**
- Testes isolados (SQLite): 21 testes, 149 asserções, OK. Suíte inteira: 348 testes, só a falha antiga do `ExampleTest` (rota `/` responde 302).
- Smoke na cópia descartável `werk_smoke_terreno_20261219` (com o Lugano copiado e a migration aplicada só nela): **28 ok, 0 falhas**. 30 pavimentos, 48 unidades (18 / 16 / 8 / 6), 8 duplex em 2 níveis, repetir a geração é recusado, desfazer remove só o lote, `fluxo`, `cli`, `ca` e `reservas` com checksum idêntico. Log: `backups\fase0_dumps_20261219\smoke_estrutura_fisica_20261219.log` (SHA-256 8c08741d075cf19e506a4b5e1713fdb974f3d1c98cef8e39a9c6ddc5d7613bae).
- Tela (Chrome, base real, só leitura): o assistente abre sem erro no console; com os dados do Lugano a prévia mostra 30 pavimentos, 8 duplex, 48/48 e 98 vagas; no passo 5 o botão **Gerar estrutura** fica desabilitado com o aviso de que a migration não está instalada.

**Achados**
- O roteiro do smoke tinha um erro meu (duplex "2 por par" em 23–28 dava 6 em vez de 8); o serviço bloqueou corretamente. Para 8 duplex em 2 níveis: andares 23–26, 4 por par.
- A sugestão inicial do assistente abria com 60/48; agora os intervalos encolhem para fechar a quantidade (48/48).
- A planilha numera `A-0101`; o SisWerk usa `A-101` (convenção do legado). Pavimentos 27 e 28 ficam residenciais sem unidade (aviso, não bloqueia).
- Não testei: gerar e desfazer pela tela (só pelo serviço), layout em tela estreita, usuário comum sem permissão `estruturar`/`excluir`.

**Para usar na base real:** aplicar só `php artisan migrate --path=database/migrations/2026_12_31_110000_create_estrutura_fisica_lotes.php` em `werk_prod_20261219` (a linha da migration vai para `werk_acesso.migrations`). Desfazer a migration: remover as 5 colunas, as FKs e a tabela `emp_estrutura_lotes`.

### Migration `2026_12_31_110000` aplicada em `werk_prod_20261219` (19/12/2026)
- **Autorizado pelo usuário**, só com `--path`. A base passou de 334 para 335 tabelas: nova `emp_estrutura_lotes` (InnoDB); colunas `classe`, `nivel`, `lote_id` em `emp_estrutura`; `estrutura_sup_id`, `lote_id` em `emp_unidades`; 3 chaves estrangeiras.
- **Dados:** Lugano (emp 153) com 4 tipologias, 0 nós, 0 unidades e 0 lotes, como antes. Checksum de `fluxo`, `cli`, `ca` e `reservas` idêntico.
- **Outros bancos:** `3308/financeiro` não tem a tabela; a produção não foi acessada. A linha da migration foi para `werk_acesso.migrations` (59 para 60).
- **Desfazer:** remover as 5 colunas, as FKs e a tabela `emp_estrutura_lotes`, e apagar a linha da migration em `werk_acesso.migrations`. Sem backup novo, a pedido.

### Ajuste de usabilidade do assistente da estrutura física (19/12/2026)
Pelos prints do usuário (Prévia com 0/48 e "4 pendência(s)", sem dizer quais): ao mudar **Total de pavimentos** para 30, a faixa Residencial seguia em 1–10, deixando 20 pavimentos sem classificação, e o resumo zerava.
- **Faixa acompanha o total:** a faixa que ia até o último andar passa a ir até o novo total (testado: 10 para 30 dá faixa 1–30 e resumo 48/48).
- **Prévia lista os erros com link:** cada pendência traz "→ Ir para <passo>", igual ao passo Conferir (função única `efErros`).
- **Distribuídas por tipologia:** o número fica verde quando a soma das linhas fecha com as previstas e vermelho quando não, com dica "Distribuídas 4 de 8 previstas" (testado: duplex em 2 níveis com 1 por par dá 4 de 8, vermelho).
- Só `public/js/empreendimentos/estruturacao.js` mudou (`node --check` ok); nenhum banco foi tocado. Não testei de novo a geração pela tela.

### Mensagem de "pavimento não recebe unidade" (19/12/2026)
Print do usuário: 4 erros iguais ("TIP-160: o(s) pavimento(s) 2 a 4 (Garagem) não recebe(m) unidade"). A validação estava certa (as 4 distribuições começavam no pavimento 1 e cruzavam a garagem 2–4), mas a mensagem não dizia o que mudar.
- **Agora:** "TIP-160: o intervalo 1 a 9 inclui o(s) pavimento(s) 2 a 4 (Garagem), que não recebe(m) unidade. Sugestão: use De 5 e Até 9 (ou mude a classificação no passo Pavimentos)". A sugestão é o maior trecho seguido de pavimentos que recebem unidade dentro do intervalo digitado.
- Só `EstruturaFisicaService` e um texto de teste mudaram: 21 testes, 149 asserções, OK. Nenhum banco foi tocado.

### Pendências no próprio passo do assistente (19/12/2026)
Print do usuário (34/48, "2 pendência(s)" no Resumo, sem dizer quais no passo 3). Agora cada passo 1 a 3 mostra no topo, em vermelho, "Corrija neste passo:" com as pendências daquele passo; as de outros passos aparecem em amarelo com "→ Ir para <passo>". Atualiza a cada prévia (função `efErrosPasso`). Testado no Chrome: o passo 3 listou as 4 mensagens, inclusive "o duplex ocupa 2 pavimentos por unidade, mas o intervalo 22 a 28 tem 7 pavimento(s) (precisa ser par)". Só o JavaScript mudou; nenhum banco foi tocado.

### Assistente da estrutura física: fluxo simplificado para o usuário comum (20/12/2026)
Reclamação do usuário ("não dá para entender", "imagina o usuário fazendo"): o passo 2 mostrava pavimentos sem classificação e o painel de pendências repetia 4 erros em cadeia.
- **Passo 2:** faixa colorida com os N pavimentos (cinza garagem, verde residencial, etc.; vermelho sem classe) e, quando faltam, "Faltam classificar os pavimentos 6 a 30. Classificar todos como [Residencial / duplex] [Classificar]" (um clique).
- **Passo 3:** botão **Sugerir distribuição automática**. Distribui as tipologias só sobre pavimentos que recebem unidade (sala comercial no térreo; residenciais em 2 por pavimento quando fecha; duplex em 2 níveis); se não couber, diz qual tipologia ficou de fora.
- **Pendências:** as de outros passos viram uma linha ("Também há 4 pendência(s) em Unidades" com link) e só aparecem quando o passo atual está limpo; some a mensagem repetida de pavimentos sem classificação.
- **Testado no Chrome (base real, só leitura):** só Térreo 1 e Garagem 2 a 5, depois Classificar e Sugerir, deu SALA 1-1 x6, TIP-160 6-14 x2, TIP-175 15-22 x2, TIP-DUP 23-30 x2 em 2 níveis, resumo 48/48, sem erro. Limite: com a classificação a 6-30 como Residencial, os pavimentos técnicos (29-30) precisam ser ajustados à mão no passo 2.
- **Arquivos:** `estruturacao.js`, `estruturacao.css`, `EmpreendimentoController` (expõe `classesPavimentoUnidades`) e `index.blade.php`. Nenhum banco foi tocado; os 21 testes do serviço seguem OK.

### Correção: duplex "4 por par" estava errado (20/12/2026)
O usuário apontou: "como o duplex é 4 por andar? são os maiores". Procede. Eu havia orientado "TIP-DUP 23–26, 4 por par, 2 níveis" só para a conta dar 8, sem conferir a área do andar.
- **Conta:** `Un. por pavimento` no duplex vale **por par de pavimentos** (cada duplex ocupa 2). TIP-DUP tem 287,21 m² privativos; 4 por par = 4 × 287,21 / 2 = **574 m² por andar**, contra 333 m² (2 × TIP-160) e 354 m² (2 × TIP-175) dos outros andares. Com **2 por par**: 287 m² por andar, coerente.
- **Consequência:** 8 duplex a 2 por par ocupam 4 pares = **8 pavimentos** (ex.: 23–30), que colide com Técnico em 29–30. Com Técnico 29–30 só cabem 6 duplex em 23–28. **Decisão em aberto, do projeto arquitetônico:** em quais pavimentos ficam os 8 duplex (e, se for 23–30, os pavimentos 29–30 não são técnicos).
- **Tela:** sob "Un. por pavimento", cada linha agora diz "por pavimento" ou "por par de pavimentos (cada duplex ocupa 2)" e a área privativa por andar; o duplex ganha alerta "⚠ andar bem maior que os dos apartamentos" quando passa de 125% do maior andar de apartamento. Só `estruturacao.js` mudou; nada em banco.
- **Estado do banco:** o Lugano continua sem estrutura gerada (0 nós, 0 unidades, 0 lotes); nada foi gerado com o valor errado.

### Duplex são as coberturas (20/12/2026)
Resposta do usuário: "são as coberturas". O botão **Sugerir distribuição automática** agora reserva os pavimentos classificados como **Cobertura** para a tipologia duplex (2 níveis); sem duplex pendente, esses pavimentos voltam ao pool residencial. Testado no Chrome (base real, só leitura) com Térreo 1, Garagem 2–4, Lazer 5, Residencial 6–22 e Cobertura 23–30: SALA 1-1 x6, TIP-160 6-14 x2, TIP-175 15-22 x2, TIP-DUP 23-30 x2 em 2 níveis, 48/48, sem erro. **Em aberto:** quantos pavimentos tem a cobertura (8 duplex a 2 por par ocupam 8 pavimentos; com Técnico em 29–30 só cabem 6). Só `estruturacao.js` mudou; nada em banco; nada foi gerado.

### Lugano gerado com 4 duplex por par: diagnóstico (22/12/2026, só leitura)
- **Gerado pelo usuário:** lote #1 (20/12), 30 pavimentos, 48 unidades "Planejada", sem espelho comercial, frações nem área comum. Duplex em 23–26 com **4 por par** (orientação errada minha, já corrigida acima); Técnico em 29–30.
- **Planilha `NA 2024 Viab.xlsx`, aba "RES MISTO 30 PAV":** 8 duplex, **2 por pavimento**, 4 inferiores + 4 superiores = **8 pavimentos**; térreo 1, garagem 2–4, lazer 5, tipos 160/175 em 17 pavimentos; **não há pavimento técnico** (só caixa d'água). O Técnico 29–30 veio dos valores de exemplo da prévia HTML.
- **Desenho que fecha:** Térreo 1 (6 salas), Garagem 2–4, Lazer 5, TIP-160 6–14, TIP-175 15–22, Cobertura 23–30 com duplex 2 por par (2301, 2302, 2501, 2502, 2701, 2702, 2901, 2902). Aguarda autorização para desfazer o lote #1 e gerar de novo.

### Validação da estrutura física: áreas, quadro da arquitetura e conclusão (22/12/2026)
- **Novo:** `EstruturaValidacaoService` (pendências com motivo, pavimentos e ação), áreas construídas/computáveis por intervalo DE/ATÉ no assistente, edição em lote em estrutura já gerada ("Áreas por pavimento (em lote)"), situação "Gerada" x "Validada e concluída", bloqueio do avanço da etapa Estrutura e bloqueador `ESTRUTURA_VALIDADA` na liberação (100% de frações não conclui).
- **Migration** `2026_12_31_120000_add_validacao_estrutura.php` (só acrescenta `area_computavel` e `estrutura_validada_em/por/hash`): aplicada **apenas** na cópia `werk_smoke_terreno_20261219`. **Não aplicada em `werk_prod_20261219`.** Sem ela, áreas construídas já podem ser gravadas; computável e "Validar e concluir" ficam indisponíveis.
- **Testes:** `EstruturaFisicaTest` 23/23; smoke `tests/Smoke/estrutura_validacao.php` 10 ok, 0 falhas (log em `backups/fase0_dumps_20261219/smoke_estrutura_validacao_20261222.log`). Suíte completa antes dos 2 testes novos: 348 testes, 29 erros e 2 falhas, em Cobrança (datas de vencimento fixas já passadas) e no `ExampleTest`.
- **Tela (base real, só leitura):** Lugano aparece "Gerada, com pendências" (30 pavimentos sem área; quadro da arquitetura não informado). Nenhuma área foi gravada.

### Migration da validação aplicada na base real (22/12/2026)
- Autorizada pelo usuário: `2026_12_31_120000_add_validacao_estrutura` em `werk_prod_20261219`, só ela e com `--path`, sem novo backup. Linha registrada em `werk_acesso.migrations` (60 → 61).
- Colunas novas: `emp_estrutura.area_computavel` e `emp_empreendimentos.estrutura_validada_em/por/hash`. Checksum de `fluxo`, `cli`, `ca` e `reservas` idêntico; Lugano com 48 unidades, frações 100% e 32 itens, sem área gravada. `financeiro` (laboratório) e produção não mudaram.

### "Salvando..." na prévia do assistente (22/12/2026)
- A prévia só calcula, mas o aviso global (`public/js/schmitt-salvando.js`) a tratava como gravação. A correção já tinha sido feita em outra conversa e desfeita a pedido do usuário; refeita com indicador discreto no botão "Continuar" ("Calculando…"), sem bloquear a tela. Testado no Chrome (sem gravar).
- Lentidão medida: prévia 14 ms no PHP em linha de comando e cerca de 1 s pelo Apache (porta 8082). O OPcache está comentado em `C:\xampp82\php\php.ini` (não alterado).
