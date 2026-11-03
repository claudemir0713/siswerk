# Rede de regressão

Esta pasta compara duas versões do sistema pelo lado de fora, via HTTP, contra a imagem Docker real. Ela foi feita para o upgrade do Laravel 8 → 13 e serve para qualquer mudança grande: atualização de pacote, troca de versão do PHP ou refatoração.

O teste não usa PHPUnit. Os scripts são PHP puro (curl, PDO, zip), então os **mesmos** scripts testam as duas versões, sem depender da versão do framework.

## O que uma rodada faz

1. Restaura o banco descartável a partir do snapshot.
2. Sobe o app (a mesma imagem da produção, em `linux/amd64`) com o relógio parado em 27/08/2026 10:00. Quem faz isso é a libfaketime, numa imagem de teste derivada. O `Dockerfile` da produção não é tocado.
3. **Varredura**: acessa todas as rotas GET, primeiro sem login, depois logado em cada uma das 3 bases. As rotas com parâmetro recebem ids tirados do banco (mapa em `rotas.php`).
4. **Fluxos** (`fluxos.php`): faz as mesmas requisições que as telas fazem para gravar:
   - login, troca de empresa, bloqueio por tentativas e CSRF sem token;
   - solicitação de compra até o pedido e a nota com financeiro;
   - pedido manual e importação de planilha;
   - entrada de nota;
   - importação de XML de NF-e, edição da nota e devolução;
   - financeiro: lançamento, baixa, conciliação e transferência, e em lote (baixa, conciliação, fatura, cheque, exclusão);
   - previsão financeira;
   - carimbo de notas;
   - alteração de projeto com permuta, custos, cópia, financeiro da alteração e "refazer financeiro";
   - reserva nova com anexo;
   - cadastros sincronizados entre as bases, com edição, exclusão e a auditoria de sincronização recriando o que falta;
   - cadastros simples (CUB, modelo de documento, serviço, menu, requisição);
   - usuários: cadastro, ativação, menus liberados, celular do bot e troca de senha;
   - webhook do bot.

   Os fluxos só excluem registros que eles mesmos criaram.
5. Varre de novo todas as telas, já com os dados que os fluxos criaram.
6. Faz um **POST vazio** em cada rota de escrita (validação, 404, 419, 500).
7. Gera um dump normalizado dos 4 bancos, uma tabela por arquivo.
8. Guarda o log do app (`app.log`), para comparar os erros que ele registrou.

Tudo vai para `saida/<rótulo>/`. **`saida/` tem dados reais e nunca vai para o Git** (ver `.gitignore`).

Nenhum passo chama serviço externo. O Telegram e as IAs ficam sem chave, e as rotas que consultam CEP ou CNPJ na internet ficam de fora.

## Como rodar

Pré-requisitos: Docker com suporte a `linux/amd64`. No Mac: Colima com Rosetta, `colima start --vm-type vz --vz-rosetta`.

```bash
# 1. Uma vez: monta o snapshot a partir dos dumps (que ficam fora do repositório)
tests/regressao/preparar-snapshot.sh dschmitt:l8 /caminho/dump-empresas.sql /caminho/dump-acesso.sql

# 2. Uma rodada por versão. <ref> pode ser commit, branch, "." (diretório de trabalho) ou uma imagem dschmitt:<tag>
tests/regressao/rede.sh origin/main antes
tests/regressao/rede.sh HEAD depois

# 3. Comparar
php tests/regressao/comparar.php tests/regressao/saida/antes tests/regressao/saida/depois
```

O `comparar.php` grava `saida/comparacao-antes-depois/RELATORIO.md` e o diff de cada diferença. O relatório traz só rotas, status e contagens, nunca conteúdo de tela ou de banco, então pode ser colado num PR. O comando sai com código 0 quando não há diferença.

Uma rodada completa leva uns 3 minutos.

## Como ler o relatório

- **Status diferente / conteúdo diferente / só em A ou B**: são as diferenças que contam. Cada uma precisa de explicação ou correção.
- **Erros no log do app**: quantos erros o app registrou, por classe de exceção. O relatório traz só o nome da classe, nunca a mensagem, porque ela pode conter dado (SQL com valores). Uma contagem diferente também conta como diferença, a não ser que case com `EXPLICADAS_LOG`. É o que pega um erro que não aparece na tela, como um PDF que chega certo mas deixa um erro no log.
- **Diferença explicada**: diferenças entre versões que já foram entendidas e não têm efeito visível, listadas em `EXPLICADAS` (`comparar.php`) com o motivo. Cada regra é aplicada aos dois lados; a chamada só cai aqui se os dois ficarem iguais depois disso.
- **Mesmas linhas em outra ordem**: consultas que ordenam por uma coluna com empates. O MariaDB devolve os empatados em ordem variável, e isso já acontece entre duas rodadas da mesma versão. O comparador confere que o conteúdo é o mesmo, só reordenado.
- **Instável já no L8**: chamadas listadas em `INSTAVEIS` (`comparar.php`), com o motivo. O conteúdo delas muda entre duas rodadas da mesma versão. Para elas só o status e o tipo contam.

Antes de comparar, o normalizador apaga o que muda a cada rodada: token CSRF, a data e hora "de agora", metadados de PDF e XLSX, nomes de arquivo aleatórios e hashes de senha recém-gravados. A lista completa sai no fim de todo relatório (`Normalizador::REGRAS`).

Para conferir se a rede está estável, rode duas vezes a mesma versão e compare: o resultado tem que ser 0.

## Arquivos

| arquivo | o que é |
|---|---|
| `rede.sh` | uma rodada completa (sobe, roda, despeja, derruba) |
| `rodar.php` | varredura, fluxos e dump, contra um app já no ar |
| `fluxos.php` | os fluxos que gravam e o POST vazio |
| `rotas.php` | valores dos parâmetros de rota, variantes de filtro e rotas fora da varredura |
| `comparar.php` | compara duas rodadas e escreve o relatório |
| `lib/` | cliente HTTP, registro e normalização das respostas, acesso ao banco |
| `fixtures/` | arquivos sintéticos enviados nos fluxos (XML de NF-e, PDF, PNG, XLSX), gerados por `fixtures/gerar.php`. CNPJ e produtos são fictícios |
| `docker-compose.yaml` | app e MariaDB 10.6 com os mesmos flags da produção, portas só em 127.0.0.1 |
| `Dockerfile.relogio` | imagem de teste com o relógio parado |
| `preparar-snapshot.sh` | importa os dumps, roda as migrations, cria os usuários sintéticos e grava o snapshot |
