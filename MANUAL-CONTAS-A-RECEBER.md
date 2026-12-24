# Manual — Contas a receber das unidades (Werk)

> Em montagem: cada passo é preenchido depois de testado e conferido com o print do usuário.
> Prints e testes feitos na base local (cópia do servidor de 07/12/2026).

## Roteiro
| Nº | Passo | Onde | Situação |
|---|---|---|---|
| 1 | Índices atualizados | Cadastros › Moeda | conferido 07/12/2026 |
| 2 | Índice e cotação-base da unidade | Comercial › Unidades | conferido 07/12/2026 |
| 3 | Pendências: gerar contas a receber e ligar títulos | Financeiro › Contas a receber › Pendências | conferido 07/12/2026 |
| 4 | Conferir o que cobrar (PDF e Excel) | Financeiro › Contas a receber | conferido 07/12/2026 |
| 5 | Extrato do cliente | Contas a receber › Extrato | conferido 07/12/2026 |
| 6 | Entrega das chaves | Contas a receber › Entrega das chaves | conferido 07/12/2026 |
| 7 | Baixa de parcela (dinheiro) e estorno | Financeiro › Financeiro (lápis) | aguardando print |
| 8 | Baixa com cheques | Financeiro › Financeiro (lápis) | aguardando print |
| 9 | Depósito e devolução de cheque | Comercial › Lista receb. | |
| 10 | Renegociação | Contas a receber (aperto de mão) | |

## Passo 1 — Índices atualizados
Fazer no começo de cada mês, antes de cobrar ou dar baixa.

1. Abrir **Cadastros › Moeda**.
2. Clicar em **Atualizar todos os índices** e aguardar o aviso "Índices atualizados".
3. Conferir o último mês de cada índice. Referência em 07/12/2026:

| Índice | Último mês esperado | Por quê |
|---|---|---|
| CUB | 12/2026 (mês atual) | guardado pelo mês de uso |
| INCC | 12/2026 (mês atual) | guardado pelo mês de uso |
| IGP-M | 11/2026 | guardado pelo mês a que se refere |
| IPCA | 10/2026 | o de novembro sai por volta do dia 10 de dezembro |

Se o índice do mês ainda não saiu, o sistema usa o último lançado e avisa na observação.

## Passo 2 — Cadastro da unidade
Fazer uma vez, na venda. É daqui que sai o reajuste.

1. Abrir **Comercial › Unidades** e entrar na unidade.
2. Em **Dados de venda**: cliente, **data base p/ índices** (data da venda) e **R$ negociado**.
3. Em **Índice de correção do contrato**: o índice. A cotação da moeda é a do mês da data base, e "Valor em..." = negociado ÷ cotação.
4. Em **Índice após a entrega**: índice e acréscimo ao mês. A data da entrega **não** é digitada aqui (ver passo 6).
5. **Salvar**.

Exemplo (Jardins de Monet 1401): data base 30/10/2025, R$ 3.248.000,00, CUB 2.999,38 → 1.082,89 CUBs; após a entrega, IGP-M + 0,70% ao mês.

Conferência: a soma dos títulos da unidade deve ser igual ao valor negociado (no exemplo, 38 títulos = 3.248.000,00).

O selo "CUB pendente em N títulos" se refere a um campo antigo e não interfere no reajuste.

## Passo 3 — Pendências de cadastro
1. **Financeiro › Contas a receber › Pendências**.
2. Clicar em **Atualizar contas a receber** (copia os dados das unidades para a cobrança; não altera o financeiro).
3. Aba **Unidades vendidas**: os quadros mostram a situação e os botões "O que falta" filtram. O botão **Abrir** leva à correção.
4. Aba **Parcelas sem unidade**: parcelas que estão no financeiro sem unidade ficam **fora da cobrança**. Usar **Ligar à unidade**.

Situação em 07/12/2026: 279 unidades vendidas, sendo 18 prontas, 52 com cadastro incompleto, 204 sem parcelas no financeiro e 5 sem cliente. Há 649 parcelas sem unidade.

### 3b — Ligar parcelas à unidade
1. Aba **Parcelas sem unidade** › **Ligar à unidade** na linha do cliente.
2. Escolher a unidade.
3. Conferir a lista (inclui as já pagas) e desmarcar o que não for desta unidade. Cliente com mais de uma unidade exige atenção.
4. Conferir o total do rodapé contra o **R$ negociado** da unidade; se não bater, verificar antes.
5. **Ligar parcelas**.

Exemplo (Jardins de Monet 1201): 63 parcelas, R$ 1.980.304,60 (500.000,20 + 600.000,00 + 60 × 14.671,74), contra R$ 1.929.100,00 negociado.

### Completar uma unidade sem índice
1. Data base p/ índices = data do contrato; índice e índice após a entrega = os do contrato.
2. Conferir se o campo **Cubs** bate com negociado ÷ cotação da data base.
3. **Salvar** e clicar em **Vincular moeda ao Financeiro** (só preenche o que está vazio).
4. Em Pendências, **Atualizar contas a receber**.

## Passo 4 — O que cobrar
1. **Financeiro › Contas a receber**.
2. Escolher **Vencimentos até** e **Mês do índice**; filtrar empreendimento, cliente ou unidade; **Mostrar**.
3. Passar o mouse no **valor a cobrar** mostra a conta (ex.: 5,5926 CUB × 3.195,36).
4. **PDF** abre em outra aba; **Excel** é baixado. Valores sem multa e juros.
5. O aviso amarelo mostra parcelas em aberto que estão fora da lista.

### Corrigir um vencimento
Clicar no **lápis ao lado da data**, informar a nova data e **Salvar**. A data anterior fica no histórico. Se passar do mês filtrado, a parcela sai da lista (aumentar "Vencimentos até").

## Observações e ajustes pedidos durante os testes
- A confirmar com o financeiro: para IPCA e IGP-M, o contrato usa o índice do próprio mês ou o do mês anterior?
- O selo "CUB pendente" da unidade confunde; avaliar retirar.
- Resolvido (1201 do Jardins de Monet): os R$ 51.204,60 acima do negociado são o CUB já aplicado nas 60 mensais na emissão (13.818,33 -> 14.671,74). O sistema reajusta pela quantidade de CUB de cada título, sem corrigir duas vezes. Parcela de 12/2026: R$ 17.870,37.
- Publicar no servidor: criar antes do git pull as migrations 260000 e 270000.

## Passo 5 — Extrato do cliente
1. Em **Contas a receber**, clicar em **Extrato** ao lado do nome do cliente (ou no botão **Extrato do cliente**).
2. Campo **Mostrar**: **Só em aberto** ou **Histórico completo**. Depois, botão **Mostrar**.
3. Quadros: Em aberto (atualizado), Vencido, A vencer e, no histórico, Já pago. Alterações de projeto aparecem em grupo separado.

Exemplo (1201): em aberto 53.611,11; já pago 2.064.479,12 (63 títulos da unidade + 11 de alterações de projeto, estes R$ 40.581,06).

## Passo 6 — Entrega das chaves
1. **Contas a receber** › botão **Entrega das chaves**.
2. Escolher **Empreendimento** e **Unidade** (ou **Cliente**).
3. Informar **Data da entrega**, conferir **Índice após a entrega** e **Acréscimo ao mês (%)**.
4. **Conferir**: mostra o saldo congelado, sem gravar.
5. Estando certo, **Confirmar entrega**. Para desfazer, **Cancelar** na lista "Entregas registradas".

Exemplo (1201, entrega de teste em 30/11/2026): 3 parcelas congeladas em 17.800,97 (CUB 11/2026), saldo 53.402,91. Em 12/2026, cada uma passa a 17.889,97 (IPCA + 0,50%).

## Baixar e alterar no Financeiro
- Botão verde **Baixar**: baixa do título (parcela de unidade abre o painel com correção, multa e juros).
- Botão azul **Alterar** (lápis): só os dados do título.

## Cheques: CMC7 e foto
1. Na baixa, escolher **Cheque**.
2. Passar o leitor ou digitar os 30 números no campo **CMC7**; Banco, Agência, Conta e Número são preenchidos.
3. Ou usar **Foto da frente**: o sistema guarda a imagem e tenta ler o CMC7. Fotografar o cheque de perto, reto, ocupando toda a largura.
   Ao escolher a foto, dá para **Girar**, **Alinhar** e puxar os cantos do quadro para cortar; depois **Usar foto**. **Cortar / girar**, ao lado da miniatura, reabre o ajuste.
   O sistema já tenta **alinhar e cortar sozinho** (botão **Automático**). Fotografar sobre um fundo escuro e liso ajuda.
4. Só a frente do cheque é fotografada. Valor, data e emitente são digitados.
5. As fotos são vistas depois em **Comercial › Lista receb.**, na coluna Cheque.

Observações: leitura da foto testada só com imagens geradas (falta cheque real). As fotos ficam em `storage/app/cheques` no servidor e precisam entrar no backup; o banco de dados não as inclui.

## Cheques pelo celular (link do WhatsApp)
1. Na parcela, **Baixar** › escolher **Cheque** › **Enviar link no WhatsApp** (depois **Abrir o WhatsApp**) ou **Copiar link**.
2. No celular: **Tirar foto da frente**, conferir **Valor do cheque** (vem com o saldo da parcela) e **Bom para**, **Enviar para conferência**.
3. Na baixa da mesma parcela aparece "Chegaram N cheque(s) pelo link": **Conferir**, ver as fotos, escolher o banco, **Dar baixa**.

O link vale 48 horas e é usado uma vez; um link novo cancela o anterior. Nada é baixado sem conferência e não há aviso automático de que as fotos chegaram.
Antes de publicar: `APP_DEBUG=false` e `https`. O link usa o endereço pelo qual o usuário está acessando o sistema.

## Controle do mês

Como abrir:

1. Menu **Financeiro** > **Contas a receber**.
2. Clique em **Controle do mês**.

Como usar:

1. Em **Mês**, escolha o mês.
2. Se quiser, escolha **Empreendimento** e **Cliente**.
3. Clique em **Mostrar**.

Totais do alto:

- **Previsto**: parcelas que vencem no mês, pagas ou não.
- **Recebido**: o que foi baixado no mês, inclusive cheque pré-datado ainda não depositado.
- **Falta receber**: em aberto no mês mais as vencidas de meses anteriores.
- **Cheques a depositar**: cheques em carteira com data até o fim do mês.

A lista traz as parcelas que vencem no mês, as baixadas no mês e as vencidas em aberto. "outro mês" marca as que não vencem no mês escolhido.

Situação: **Pago**, **Parcial**, **Vencida** ou **Em aberto**.

Os cheques são depositados, devolvidos ou desfeitos no bloco **Cheques das unidades**. Em cada linha:

- Botão azul **Alterar**: muda **Valor Emissão**, vencimento e **Lançamento** (CONTA ou CAIXA). Depois clique em **Salvar**.

São as mesmas janelas do Financeiro. Cada linha é um título do Financeiro, então o que for gravado aqui aparece lá.


### Valores da lista

- **Original**: valor de emissão da parcela.
- **Reajuste**: diferença entre o Previsto e o Original.
- **Previsto**: valor já reajustado. A baixa continua no Financeiro.

### Cobrança e envio por unidade

1. Na coluna **Cobrança / envio**, clique em **Definir**.
2. Em **Cobrança por**, escolha **Boleto** ou **Na empresa**.
3. Em **Envio por**, escolha **E-mail**, **WhatsApp** ou **E-mail e WhatsApp**.
4. Clique em **Salvar**.

Vale para todas as parcelas da unidade. É só a informação: o sistema ainda não gera boleto nem envia mensagem.
