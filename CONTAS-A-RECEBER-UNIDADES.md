# Contas a receber das unidades

Documento de trabalho. Conversa iniciada em 07/12/2026. Nada implementado ainda.

**Ordem:** primeiro no `D:\web\werk` (sistema oficial, Laravel 8 / PHP 7.3+), depois no `D:\web\.laravel12\siswerk` (Laravel 13 / PHP 8.4).

## 1. Objetivo

- Relação do fim do mês com o que precisa ser cobrado, já reajustado, incluindo reforços.
- Filtro por empreendimento e por cliente (um ou vários empreendimentos).
- Extrato do cliente: só o que está em aberto ou todo o histórico.
- Histórico de renegociações, multas e juros.

## 2. Regras combinadas

### Reajuste
- Cada unidade tem índice de correção do contrato e índice após a entrega das chaves.
- O mês do índice é escolhido pelo usuário na hora de gerar.
- Acréscimo pós-entrega com juros compostos.

### Entrega das chaves (rotina nova, não existe hoje)
- A data pode ser retroativa (ex.: entregue em novembro, informada em dezembro); buscar os índices do mês informado.
- No mês da entrega o valor ainda é calculado pelo índice anterior.
- Nesse mês, congelar o saldo em aberto, para auditoria futura.
- O novo cálculo começa no mês seguinte.
- Na entrega retroativa as parcelas posteriores ainda não estarão pagas: basta recalcular.

### Atraso
- A parcela continua sendo corrigida pelo índice.
- Possibilidade (não obrigação) de cobrar juros e multa; percentuais por parâmetro.

### Renegociação
- De parcelas ou do contrato inteiro, podendo trocar o índice de reajuste, com motivo.
- Pode ter multa e juros. Manter histórico de tudo.

### Crédito do cliente
- Na baixa, mostrar se há crédito e deixar escolher se usa.
- O crédito vale **só para a própria unidade**.

### Cheques
- Controlar banco, conta, número, valor e vencimento.
- Cheque a prazo baixa a(s) parcela(s) no recebimento.
- No depósito, calcular pelo índice do mês do depósito e mostrar se ficou crédito ou débito.
- Levar esse valor ao Controle de Recebimentos (tela existente).
- Cheque devolvido: a parcela continua baixada e a dívida passa a ser o cheque, com possibilidade de cobrar juros e multa desde o vencimento do cheque.

## 3. Situação atual

### Como funciona no werk
- Unidade em `reservas`: `moeda_id`, `valor_cotacao`, `data_base`, `entrega_moeda_id`, `entrega_data`, `entrega_acrescimo`.
- Parcelas são títulos no `fluxo` (`id_reserva`, `valor_em_cub`, `valor_do_cub`, `moeda_id`, `valor_cotacao`, `valor_convertido`).
- Reforço é identificado só pelo `Dpl` (`/R1`); entrada por `/E1`.
- Índices em `moedas` + `moeda_ptax`; CUB também na tabela `cub`.
- Financeiro da unidade: `Reservas/ReservasProjetosController` (`gravaFinanceiroApto`, `processarFluxoUnidade`).
- `financeiro/listaRecebimento`: um empreendimento e um mês, valor sem reajuste, não traz atrasados de meses anteriores.
- Cheque: campos do próprio `fluxo` (`CodBanco`, `Cedente`, `CPFCedente`, `VenctoCh`, `BaixaCh`, `DestinoCh`); `baixaComCheque` replica o título por cheque.
- Não foi encontrado controle de crédito do cliente.

### Dados (cópia local `financeiro` do siswerk; conferir no servidor 192.168.2.254)
| Item | Quantidade |
|---|---|
| Unidades vendidas | 279 |
| Com índice de correção | 14 |
| Com índice pós-entrega | 12 |
| Com data de entrega | 3 |
| Vendidas sem título ligado à unidade | 217 |
| Títulos de receita em aberto | 2.581 |
| Desses, sem unidade | 731 |

- IGPM sem nenhuma cotação lançada (índice pós-entrega de 11 unidades).
- Contas de receita com títulos em aberto: 132, 133, 134, 193, 210.

### O que o siswerk já tem
Módulo Comercial (`app/Services/Comercial`): `ComReajusteService` (duas fases, multa, mora, memória de cálculo), `ComIndiceService`, `ComRecebivelService`, `ComCarteiraService`, `ComRenegociacaoService`, `ComLegadoService`. As tabelas de contratos e recebíveis estão vazias. Aproveitar a lógica, não as tabelas.

## 4. Desenho proposto (ainda não aprovado em detalhe)

O `fluxo` continua sendo o financeiro (baixa, banco, relatórios). Tabelas próprias, iguais nos dois sistemas (nomes provisórios):

| Tabela | Conteúdo |
|---|---|
| `rec_contratos` | cliente, unidade, índices, data-base, entrega, acréscimo, multa, mora |
| `rec_parcelas` | entrada, mensal, reforço ou permuta; valor original; ligação com `fluxo.N` |
| `rec_cobrancas` | o que foi cobrado no mês: índice, mês usado, fator, valor |
| `rec_congelamentos` | foto do saldo em aberto no mês da entrega |
| `rec_acordos` | renegociações: antes, depois, multa, juros, desconto, motivo, usuário |
| `rec_creditos` | conta corrente por unidade: origem e uso |
| `rec_cheques` | banco, conta, número, valor, vencimento, situação (em carteira, depositado, compensado, devolvido) |
| `rec_cheque_parcelas` | um cheque paga várias parcelas e vice-versa |

## 5. Etapas

1. Pendências de cadastro (o que falta em cada unidade) e criação dos contratos/parcelas a partir do que existe.
2. Cobrança do mês, em tela, PDF e Excel.
3. Extrato do cliente.
4. Entrega das chaves, com congelamento.
5. Baixa com multa, juros e crédito.
6. Cheques.
7. Renegociação.

Cada etapa é validada no werk antes de ir para o siswerk.

### Padrões de tela
- Indicador de processando nas ações (Swal).
- Selects de cadastro com Chosen e `search_contains`.

## 6. Pendências

Regras ainda sem resposta (levantadas em 07/12/2026):
- Fórmula do reajuste: valor original ÷ cotação-base × cotação do mês escolhido (CUB: qtd de CUB × CUB do mês)? Reforço e entrada reajustam igual à mensal?
- Acréscimo pós-entrega: % ao mês? Conta a partir do mês seguinte à entrega até o vencimento ou até o pagamento?
- Atraso: percentuais padrão de multa e juros; juros simples ou compostos; por dia ou por mês; sobre o valor corrigido?
- Quem pode dispensar multa/juros?
- Pagamento parcial e pagamento antecipado (há desconto? corrige até a data do pagamento?).
- Arredondamento (centavos).
- Entrega das chaves: data por empreendimento (habite-se) ou por unidade?
- Cheque: na baixa, a parcela é corrigida até a data do recebimento do cheque? A diferença no depósito compara o valor do cheque com a parcela corrigida no mês do depósito?
- Crédito: pode ser devolvido em dinheiro? Tem validade?
- Renegociação: quem aprova; precisa de documento assinado; a data-base do novo índice é a data da renegociação?
- Cobrança do mês: inclui vencidas de meses anteriores? Alterações de projeto (conta 193) entram? Saída: PDF por cliente, Excel, boleto, envio por e-mail/WhatsApp (campo tipo_envio do cliente)?
- Onde a baixa é feita: na tela atual do financeiro ou numa tela nova de recebimento?

- Taxa do acréscimo pós-entrega é ao mês ou ao ano? (considerado ao mês)
- Em produção, werk e siswerk usam o mesmo banco? Se não, qual é o oficial?
- Exemplo real de cálculo (um antes e um depois das chaves) para conferir a fórmula.
- Podem surgir novas regras.

## 7. Para levar ao siswerk

Registrar aqui, a cada etapa feita no werk: arquivos criados ou alterados, migrations e decisões tomadas.

### Etapa 1 — pendências e contratos (feita no werk em 07/12/2026, sem commit, não publicada)

Arquivos no werk:
- `database/migrations/2026_12_07_200000_create_rec_cadastro_tables.php` — `rec_contratos` e `rec_parcelas`
- `app/Services/Recebiveis/RecCadastroService.php`
- `app/Http/Controllers/financeiro/recebiveisController.php`
- `resources/views/financeiro/recebiveisCadastro.blade.php`
- `database/seeders/MenuRecebiveisSeeder.php` e item em `MenuSeeder.php`
- `routes/web.php`: `recebiveis.cadastro` e `recebiveis.gerar`

Decisões:
- Só cria tabelas novas; `reservas` e `fluxo` são apenas lidos.
- Contrato criado para unidade `Vendido` com cliente e parcelas; pendências de índice não impedem.
- Parcela = título com valor positivo em conta `RECEITA%` ligado à unidade. Tipo pelo `Dpl` (`/E`, `/R`, `/PMT`), definido só na criação.
- Atualizar copia de novo o cadastro da unidade para o contrato. **Rever quando entrega das chaves e renegociação passarem a alterar o contrato.**
- Título que sai da unidade é inativado, não apagado.

Teste (PHP 7.4, banco temporário copiado da base local): 62 contratos, 2.868 parcelas (21 entradas, 71 reforços), 217 unidades bloqueadas, 730 títulos sem unidade; segunda execução não duplicou nada. Não testado: botão de gerar pela tela com usuário logado.

Para publicar no servidor:
```
php artisan migrate --path=database/migrations/2026_12_07_200000_create_rec_cadastro_tables.php
php artisan db:seed --class=MenuRecebiveisSeeder
```
Depois liberar o menu em Menu Usuário.

Situação em 07/12/2026: backup em `D:\web\backups\werk_20261207_152421.sql` (sem funções/procedures: `mysql.proc` do servidor com erro) e migration executada no servidor 192.168.2.254. `MenuRecebiveisSeeder` **ainda não** executado: rodar só depois que o código novo estiver publicado onde os usuários acessam. Contratos ainda não gerados.

Código enviado ao GitHub (`claudemir0713/werk`, main, commit `fa60ffe`). Os usuários acessam pelo 192.168.2.254: falta o `git pull` lá e depois o menu.

`git pull` confirmado pelo usuário; menu "Contas a receber" inserido (04.011). Falta liberar em Menu Usuário, testar a tela e gerar os contratos.

Correção do menu lateral (commit `74c1b9a`): `public/css/werk-menu-rolagem.css` carregado em `layouts/model.blade.php`. Verificar se o siswerk tem o mesmo problema.

Commit `e7dc9f1`: novo layout da tela (`public/css/recebiveis.css`), correção em `editProjetos.blade.php` (filtros ausentes) e acentos em `layouts/model.blade.php`.

Servidor: código em `C:\planner\web\werk`; está com `APP_DEBUG=true` e acesso externo (recomendado desligar).
Commit `85f2003`: botão Abrir mostra `projetos/editar` em modal (iframe); fecha quando a tela sai da edição, recarrega a lista se salvou (endereço sem `Status=`).

Tela refeita para leigos (entrou no commit `ffe2273` "ajuste", feito pelo usuário junto com `.env`, `public/css/unidade.css` e `editProjetos.blade.php`): filtros na própria tela (empreendimento, unidade, cliente, situação); situações simples (`RecCadastroService::SITUACOES`: sem cliente, sem parcelas, falta completar, aguardando atualização, tudo certo) e coluna "O que falta" com os nomes dos campos do cadastro; ao salvar no modal, só aquela unidade é atualizada (`gerar(null, $reservaId)`); botão renomeado para "Atualizar contas a receber".

Ligar parcelas à unidade (commit `65d1769`; tabela `rec_ligacoes` criada no servidor em 07/12/2026): botões "Ligar parcelas" (unidade sem parcelas) e "Ligar à unidade" (aba Parcelas sem unidade). Mostra todas as receitas do cliente sem unidade no empreendimento, inclusive pagas; grava `fluxo.id_reserva` e histórico em `rec_ligacoes` (migration `2026_12_07_210000_create_rec_ligacoes_table.php`); depois atualiza as contas a receber da unidade. Só liga título sem unidade e do mesmo empreendimento.

Busca de índices oficiais (commit `65d1769`): `app/Services/Indices/IndicesOficiaisService.php`, botão "Buscar índices oficiais" em Cadastros › Moeda › cotações. IPCA/INPC = número-índice do IBGE (SIDRA 1737/2266, 1736/2289); IGP-M = variação mensal do Banco Central (SGS 189) encadeada e ajustada ao último mês já cadastrado. Nunca altera mês existente. CUB e INCC sem busca automática.
IGP-M a partir de 07/1994, na base da FGV (ago/1994 = 100): sem cadastro anterior gera 389 meses (07/1994 a 11/2026; nov/2026 = 1.259,65; 1,24% no mês, 6,28% no ano, 6,26% em 12 meses).

Correção em 07/12/2026 (commit `beef576`): alteração de projeto (conta `RECEITA ALTERA%`, 193) fica fora das parcelas da unidade, porque o werk a controla por `reservas_alteracao_projeto` e nunca liga ao `fluxo.id_reserva`. Os 4 títulos de alteração ligados por engano à unidade 1002 (Jardins de Monet, reserva 186) foram desligados e os registros removidos de `rec_ligacoes` e `rec_parcelas`. Removidos também 60 meses zerados do IPCA (12/1979 a 11/1984). Estado anterior guardado em `D:\web\backups\correcao_1002_*.txt`.

Índices (commit `9d5175f`): a lista de cotações mostra % do mês, % no ano e % em 12 meses, calculados a partir dos valores; o lançamento de um mês aceita valor ou % (valor = mês anterior × (1 + %)). O sistema continua guardando o valor (número-índice). IPCA buscado só a partir de 07/1994; no servidor foram apagados 115 meses anteriores (cópia em `D:\web\backups\ipca_pre_real_*.txt`). IPCA no servidor: 388 meses, de 07/1994 a 10/2026.

INCC (INCC-M, BCB SGS 7456) e CUB residencial médio (site do Sinduscon Grande Florianópolis) também têm busca: gravados pelo MÊS DE USO (decisão do usuário em 07/12/2026), só meses depois do último cadastrado; CUB grava também em `cub`. INCC dez/2025 não existe (troca de convenção). IPCA/IGP-M continuam pelo mês do próprio índice (confirmar com o financeiro).

Cadastros › Moeda lista o último mês, valor, % mês e % 12 meses de cada índice e tem o botão "Atualizar todos os índices" (chama a busca de cada moeda em sequência).

### Etapa 2 — cobrança do mês (feita no werk em 07/12/2026, sem commit)

Arquivos: `app/Services/Recebiveis/RecCobrancaService.php`, `app/Exports/RecCobrancaExport.php`, `recebiveisController` (`cobranca`, `cobrancaExportar`), views `recebiveisCobranca`, `recebiveisCobrancaTabela`, `recebiveisCobrancaPdf`, rotas `recebiveis.cobranca` e `recebiveis.cobrancaExportar`, `public/css/recebiveis.css`, seeders do menu. Sem tabela nova.

Regras aplicadas (sugestões aceitas pelo usuário):
- valor original ÷ cotação-base × cotação do mês; CUB com quantidade no título: quantidade × CUB do mês; entrada e reforço igual à mensal; permuta fora.
- Depois das chaves (a partir do mês seguinte): valor no mês da entrega × variação do índice pós-entrega × (1 + acréscimo ao mês)^meses.
- Mês sem cotação usa a última anterior, com aviso. Fator acima de 1,5 ou abaixo de 0,9 é marcado para conferir.
- Vencidas incluídas por padrão; alterações de projeto à parte, sem reajuste; sem multa e juros.
- Não grava histórico do que foi cobrado (`rec_cobrancas` ainda não criado).

Para publicar: `git pull`, `php artisan db:seed --class=MenuRecebiveisSeeder` (ou botão na tela Contas a receber) e liberar em Menu Usuário.

### Etapa 3 — extrato do cliente (feita no werk em 07/12/2026)

Arquivos: `RecExtratoService` (herda o reajuste de `RecCobrancaService`), `RecExtratoExport`, `recebiveisController` (`extrato`, `extratoExportar`), views `recebiveisExtrato`, `recebiveisExtratoTabela`, `recebiveisExtratoPdf`, rotas `recebiveis.extrato` e `recebiveis.extratoExportar`, seeders do menu; na cobrança, link "Extrato" no nome do cliente. Sem tabela nova.

- Só em aberto ou histórico completo; todas as receitas do cliente nos empreendimentos (CodCa 2000-2999), agrupadas por empreendimento/unidade, inclusive sem unidade ligada e alterações de projeto.
- Em aberto de unidade com o reajuste do mês escolhido; permuta não soma; sem multa e juros.
- Histórico de renegociação entra com a etapa 7.

### Etapa 4 — entrega das chaves (feita no werk em 07/12/2026, sem commit)

Decisão do usuário: a data é por unidade. Arquivos: migration `2026_12_07_220000_create_rec_entregas_tables.php` (`rec_entregas`, `rec_congelamentos`), `RecEntregaService`, `recebiveisController` (`entrega`, `entregaGravar`, `entregaCancelar`), view `recebiveisEntrega`, rotas `recebiveis.entrega*`, seeders do menu.

- Congela o que estava em aberto no fim do mês da entrega, pelo índice do contrato daquele mês; exige a cotação desse mês; data futura não é aceita.
- Grava entrega_data, entrega_moeda_id e entrega_acrescimo em `reservas` e `rec_contratos`.
- Cancelar exige motivo, mantém o histórico e devolve o cadastro ao que era.
- Há títulos com vencimento 0000-00-00: mostrados como "sem data".

Para publicar: `git pull`, `php artisan migrate --path=database/migrations/2026_12_07_220000_create_rec_entregas_tables.php`, `db:seed --class=MenuRecebiveisSeeder`, liberar em Menu Usuário.

Etapa 5 (07/12/2026): o usuário pediu para NÃO criar telas/abas novas; a baixa deve acontecer no Financeiro atual. Há no werk, sem commit, o cálculo (RecRecebimentoService, migration 230000, valor corrigido na lista do financeiro, bloqueio da baixa por CUB após as chaves) e uma tela de recebimento a descartar. Aguardando confirmação do desenho.

## Etapa 5 — baixa dentro do Financeiro (werk, 07/12/2026, ainda não publicado)
- Sem tela nova: na janela de baixa do Financeiro (lápis), título de unidade em aberto mostra o painel da unidade no lugar do CUB e da baixa antiga (`modalBaixaUnidade.blade.php`). Título sem contrato ou sem índice segue como antes.
- `fluxo.valor_correcao` e `fluxo.valor_juros` (positivo = multa e juros; negativo = desconto). Emissão + correção + juros = valor pago. Desconto e dispensa exigem motivo.
- Cheques na mesma janela, somando o valor da baixa (`rec_cheques`); o 1º preenche os campos de cheque do título.
- Parcial: o restante vira título em aberto. Sobra vira crédito da unidade. Estorno pela própria janela. (Padrões adotados; confirmar com o usuário.)
- Menu único "Contas a receber" (abre o que cobrar; botões para extrato, entrega e pendências).
- Falta (cheques): recálculo no depósito, Controle de Recebimentos, cheque devolvido. Depois: renegociação.
- Para publicar: backup do `fluxo`, migrations 230000 e 240000, ajustar o menu (um item só).

## Etapa 6 — cheques no Controle de recebimentos (werk, 07/12/2026, ainda não publicado)
- Tela existente `financeiro.listaRecebimento` ganhou o quadro "Cheques das unidades" (`RecChequeService`, `recChequeController`).
- Depósito: recalcula no mês do depósito. Débito vira parcela em aberto (`.../D`), que segue o índice; crédito vai para a unidade. Pode não lançar.
- Depósito não move saldo entre bancos (o dinheiro já entrou na baixa; usar Transferência como hoje).
- Devolução: parcela segue paga; lança saída no banco e um título `CH<número>` a receber, fora das parcelas da unidade. Multa e juros opcionais desde o vencimento do cheque.
- "Desfazer" volta o passo; estorno da baixa é bloqueado com cheque depositado/devolvido.
- O cheque devolvido ainda não aparece na Cobrança do mês nem no Extrato.
- Publicar: migration 250000 no servidor ANTES do git pull.
- Menu: o menu do werk ignora `menu.deleted_at`; para esconder item, apagar o vínculo em `menu_usuario`.

## Etapa 7 — renegociação e acabamentos (werk, 07/12/2026, sem commit)
- Contas a receber: ícone de aperto de mão na unidade abre a renegociação (parcelas marcadas ou todas), com desconto, multa/juros opcionais, nova quantidade, 1º vencimento, índice e acréscimo ao mês, motivo, histórico e desfazer.
- Parcelas novas `.../G<n>` com índice próprio em `rec_parcelas`; as antigas saem do `fluxo` e ficam guardadas em `rec_renegociacoes.antes`.
- "Baixar selecionados" recusa parcela de unidade com correção. Aviso de cheque devolvido em Contas a receber.
- Falta: cheque devolvido no Extrato (há alteração de terceiros nas views do Extrato).
- Publicar: migration 260000 ANTES do git pull.
- Próximo passo combinado: backup, rodar numa base local e guiar o usuário passo a passo; só depois publicar.
