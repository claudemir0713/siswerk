# Contratos da base histórica (cadastro antigo → novo processo)

Cada venda do cadastro antigo (`reservas` com Status "Vendido") de um empreendimento que já existe no novo processo vira um contrato **ATIVO** de origem **LEGADO**, ligado aos títulos que o `fluxo` já tem.

## O que a rotina grava

Por venda (cada uma na sua transação):

- `com_contratos`: origem `LEGADO`, `leg_reserva_id` = `reservas.Id`, sem proposta nem reserva do funil.
- `com_contrato_partes`: o comprador. O lead é reaproveitado pelo `cli_cod` ou criado com origem `LEGADO`, sem empreendimento, para não entrar no funil do CRM.
- `com_contrato_parcelas` e `com_recebiveis`: uma parcela por título do `fluxo`, com `fluxo_n`, valor, vencimento e a baixa que o título já tem.
- `com_unidades`: VENDIDA, para a principal e para as unidades vendidas junto (grupo, ex.: 701 + 702).
- `com_leg_contratos`: o vínculo entre a venda antiga e o contrato, com o hash da origem.
- `fin_receber` e `fin_receber_parcelas`: o Contas a Receber do contrato.

Nunca altera `reservas`, `fluxo` nem `cli`.

## Regras

| Situação | Regra |
|---|---|
| Pronta | A unidade existe na Estruturação e está DISPONIVEL no espelho, a venda tem comprador e valor, e os títulos fecham com o valor negociado (até R$ 1,00 de diferença). |
| Títulos sem `id_reserva` | Entram só se forem do mesmo cliente, da mesma obra e da conta 132, se o cliente tiver uma única venda na obra e se fecharem a diferença exatamente. |
| Venda sem títulos | Se não houver nenhum título e o cadastro antigo tiver permuta ou estiver sem valor, o contrato sai **100% em permuta**: uma parcela PERMUTA, já quitada (RECEBIDA_PERMUTA), sem título no fluxo. Se o cadastro antigo não tiver valor, ele é informado na geração (botão **Informar permuta**, já preenchido com o preço da tabela publicada, ou `--reserva=ID --valor=ID=VALOR` no comando). |
| Permuta parcial | Se a reserva tiver `vlrPermuta` e também títulos, os títulos precisam somar o valor negociado menos a permuta, e a permuta entra como parcela quitada. |
| Pendente | O motivo aparece na linha. Corrija na origem (cadastro antigo ou Estruturação) e simule de novo. A rotina não ajusta valor. |
| Já gerada | Rodar de novo não duplica: cada venda tem um contrato só, e cada título pertence a uma única parcela. |
| Desfazer | Só é aceito sem renegociação, reajuste, permuta, comissão, minuta, assinatura ou baixa no Contas a Receber. O histórico fica em `com_historicos`. |
| NF-e ABI | Se a reserva antiga já tem nota, o contrato gerado mostra essa nota e não oferece "Emitir NF-e". |

## Na tela

Abra Comercial › empreendimento › Contratos e clique em **Cadastro antigo**. A janela mostra a simulação, permite gerar todas ou uma venda de cada vez, desfazer e conferir os contratos gerados.

Permissões: `consultar_legado` para ver e conferir, e `contratos_legado` para gerar e desfazer.

## Na base oficial (passo a passo)

1. Fazer backup das tabelas `com_*` e `fin_receber*`.
2. Rodar a migration, sempre com `--path`:
   `php artisan migrate --path=database/migrations/2027_01_19_100000_comercial_contratos_legado.php`
   Ela deixa `reserva_id` e `proposta_id` aceitarem nulo, cria `origem`, `leg_reserva_id` e `com_leg_contratos`. Roda no MySQL 5.5: a chave estrangeira é derrubada e recriada.
3. Simular e gerar o CSV:
   `php artisan comercial:contratos-legado {base} {emp|todos} simular --csv=simulacao.csv`
4. Corrigir as pendências na origem e simular de novo.
5. Gerar (o comando pede confirmação):
   `php artisan comercial:contratos-legado {base} {emp|todos} gerar`
6. Conferir. O comando sai com código 1 se houver ERRO:
   `php artisan comercial:contratos-legado {base} {emp|todos} conferir`
7. Depois da geração, as baixas feitas no financeiro entram pela Carteira, no botão "Sincronizar baixas".

Para desfazer um contrato:
`php artisan comercial:contratos-legado {base} {emp} desfazer --contrato=ID --motivo="..."`

Use `--usuario=ID` para registrar quem executou. O padrão é o primeiro administrador do Comercial.

## Base de teste (werk_prod_20261219), 26/12/2026

- Backup antes de começar: `D:\web\backups\contratos_legado_antes_20261226_134408.sql`.
- LUGANO (emp 153, centro 2014): 20 vendas, 13 contratos gerados (CTR-153-00002 a 00014, R$ 28.671.936,02) e 7 pendentes:
  - 1201 e 1601: os títulos não fecham com o valor negociado.
  - 1202: dois títulos sem vencimento (50121/10 e 50121/34).
  - 1701 + 1702 e 2201: sem títulos e sem valor; viram contrato 100% em permuta quando o valor for informado (aguardando a Werk). A 2201 também precisa do comprador no cadastro antigo. Testado com a 1701 + 1702 (CTR-153-00015) e desfeito.
  - 2402 e 2802: não existem na Estruturação.
