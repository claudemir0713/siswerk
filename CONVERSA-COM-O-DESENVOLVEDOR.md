# O que conversar com o Claudemir para fechar a migração

Documento para o Leonardo. Está em ordem de conversa, não de importância
técnica: começa pelo que destrava a migração e termina pelo que precisa de
decisão de vocês dois.

Cada item tem **o que dizer** (em português normal, sem jargão) e **por que
importa**. Onde a conversa pode ficar delicada, isso está sinalizado.

---

## Parte 1 — O que você precisa dele para terminar (bloqueadores)

Isso já foi na mensagem que te passei. Repetindo aqui para ficar tudo num
lugar só.

### 1.1 O dump do banco `schmitt_acesso`

**O que dizer:** "O dump que você mandou veio com o schmitt, o dma e o dsz,
mas faltou o schmitt_acesso. Consegue rodar de novo incluindo ele?"

**Por que importa:** é o banco que guarda os usuários, as senhas e quem pode
ver o quê. Sem ele, ninguém consegue entrar no sistema. Os outros três bancos
restauraram perfeitamente — o problema é só esse.

**Status:** sem isso a migração não termina. É o único bloqueador real.

### 1.2 A pasta `storage/app/public` do servidor

**O que dizer:** "Manda também um zip da pasta storage/app/public do servidor,
por favor."

**Por que importa:** são os anexos de projeto, os XMLs de nota fiscal e os
arquivos de reserva. O banco guarda só o *nome* do arquivo, não o arquivo em
si. São 304 anexos: sem essa pasta, todos viram link quebrado.

**Status:** não bloqueia (o sistema funciona), mas dá para ir junto.

---

## Parte 2 — O que ele precisa saber para continuar trabalhando

Nada aqui é pedido: é informação, para ele não tropeçar.

### 2.1 Um comando, uma vez só

**O que dizer:** "Quando você puxar a branch nova, roda um `composer install`.
Só na primeira vez."

**Por que:** as bibliotecas do sistema subiram de versão (foi obrigatório, ver
item 4.1). A pasta dessas bibliotecas não vai pelo Git — cada máquina monta a
sua. O comando é para a máquina dele, não para o deploy.

### 2.2 O deploy é automático — menos as migrations

**O que dizer:** "Mudou tela, controller, consulta? É só commit e push, o
resto é automático. Mas se você criar migration nova, avisa, porque ela
precisa rodar uma vez em cada empresa."

**Por que:** as migrations dele não dizem em qual banco rodar, então usam o
padrão, que é o `schmitt_acesso`. Um `artisan migrate` comum criaria a tabela
**no banco errado**. Isso já vale hoje — as 4 migrations da solicitação de
compra que ele acabou de publicar precisam rodar em `schmitt`, `dma` e `dsz`,
uma de cada vez.

Não é erro dele; é consequência de o sistema ter três bancos. Só precisa ser
combinado.

### 2.3 O `.env` saiu do Git

**O que dizer:** "Tirei o .env do repositório. O arquivo da tua máquina
continua lá, só não sobe mais para o GitHub."

**Por que:** ver o item 3.1 — é a parte delicada.

### 2.4 Maiúscula e minúscula passam a importar

**O que dizer:** "O servidor novo é Linux, e Linux diferencia maiúscula de
minúscula em nome de arquivo e de tabela. No Windows dá na mesma, no Linux
não. Se escrever `App\http\` em vez de `App\Http\`, a tela quebra."

**Por que importa mais do que parece:** foi disso que veio quase tudo que
quebrou na migração. Quatro caminhos de arquivo, um nome de tela e as
consultas que escreviam `Cli` quando a tabela é `cli`. Isso derrubava o
Financeiro, as Notas de Compra, o Pedido e os Projetos **inteiros**.

Já está tudo corrigido, e o banco foi configurado para tolerar o caso das
tabelas. Mas **cada arquivo novo que ele criar pode reintroduzir isso**, e só
aparece depois de estar no ar. É o item mais útil de toda essa conversa.

Boa notícia para dizer a ele: verifiquei o código novo da solicitação de
compra e **não tem nenhum caso novo**. Ele já está escrevendo certo.

### 2.5 A tela de login mudou

**O que dizer:** "A tela de login agora pede o e-mail digitado em vez de
escolher o nome numa lista."

**Por que:** ver item 3.2.

---

## Parte 3 — Assuntos delicados (segurança)

Estes três são sobre coisas que estão erradas no sistema hoje. Sugiro tratar
como "achei isso preparando a migração", não como cobrança — porque é
exatamente o que foi.

### 3.1 As senhas que vazaram no GitHub

**O que dizer:** "Preparando a migração vi que o arquivo .env estava indo para
o GitHub, e ele tem a senha de root do banco e a senha de e-mail do Gmail
dentro. Tirei do repositório, mas como já ficou gravado no histórico, o certo
é trocar essas senhas."

**Por que importa:** quem teve acesso ao repositório em algum momento teve
acesso a essas senhas. Trocar o arquivo não resolve — o histórico do Git
guarda tudo. As senhas precisam ser **trocadas**:

- senha de root do MySQL do escritório
- senha de aplicativo do Gmail de `werkcomercial@gmail.com`

**Isso vale independente da migração**, e vale hoje.

### 3.2 Qualquer funcionário alcança as três empresas

**Este é o mais importante da lista, e não tem nada a ver com internet.**

**O que dizer:** "Descobri que a empresa que a pessoa escolhe no login não é
conferida em lugar nenhum. Quem consegue entrar no sistema consegue abrir
qualquer uma das três empresas mudando o campo do formulário. Já corrigi na
branch, mas queria te avisar porque vale hoje, aí no escritório."

**Por que importa:** a tabela `usuario_base`, que diz quem pode ver qual
empresa, servia **só para montar a listinha na tela**. Nada verificava de
fato. Não precisa saber programar para explorar — dá para fazer pelo próprio
navegador.

**O que já foi feito:** a permissão passou a ser verificada antes de a sessão
ser criada. Testado: um usuário com acesso só à DMA entra na DMA e é barrado
nas outras duas.

**O que pedir a ele:** que confira, quando mandar o `schmitt_acesso`, se os
vínculos da tabela estão certos. Agora que a regra é aplicada de verdade, um
vínculo faltando vira "não tenho acesso" para alguém que deveria ter.

### 3.3 A tela de Usuários está quebrada

**O que dizer:** "A tela de Usuários dá erro. Ela usa um controle de nível de
permissão que não existe no projeto. Isso é de antes da migração — quebra no
Windows também. Como vocês vêm cadastrando usuário?"

**Por que importa:** se essa tela nunca funcionou, é provável que usuário e
senha venham sendo criados direto no banco. Isso muda o combinado do go-live:
alguém precisa conseguir cadastrar e resetar senha de funcionário **sem
depender dele**.

Junto disso, duas rotas apontam para funções que não existem e dão erro:
`pedido/editar` e `financeiro/controleRecebimento`. São de antes também.

---

## Parte 4 — A conversa maior (não bloqueia a virada)

### 4.1 O Laravel está fora de suporte

**O que dizer:** "O Laravel do sistema é a versão 8, que não recebe mais
correção de segurança. Hoje tem 3 falhas conhecidas sem conserto possível.
Quanto tempo você acha que levaria para subir para a versão 12?"

**O que você já sabe (e ele talvez não):** eu medi. O código dele é **pouco
acoplado** ao framework — procurei os padrões que costumam quebrar numa
migração dessas e a maioria deu **zero ocorrências**. E o mais importante:
as bibliotecas de PDF, Excel e planilha **ficam exatamente na mesma versão**,
então todo esse código não muda.

A estimativa realista é **1 a 2 semanas** de trabalho dele. Não é refazer
nada; é trocar dependências e testar.

O que encarece: o projeto tem **2 arquivos de teste**, os dois de exemplo do
Laravel. Sem teste automatizado, cada tela precisa ser aberta na mão. (A
varredura das 161 telas nas 3 empresas eu já deixei pronta, então essa parte
é rápida — o que sobra é testar os fluxos de gravação.)

**Por que insistir:** não é sobre "estar atualizado". É que enquanto ficar na
versão 8, **não existe caminho para corrigir falha nenhuma**. Hoje são 3; ano
que vem podem ser 8, e a resposta vai continuar sendo "não tem versão para
atualizar".

Sugestão: não travar a virada por causa disso. Subir agora e combinar uma
data para a migração.

### 4.2 Tem um controller duplicado

**O que dizer:** "Tem dois arquivos com o mesmo controller de serviços:
`ReservasServicosController.php` e `ReservervasServicosController.php`. O
sistema usa sempre o segundo. Qual dos dois vale?"

**Por que importa:** é uma armadilha — editar o arquivo de nome "certo" não
surte efeito nenhum. E eles não são iguais: a paginação e o retorno são
diferentes.

---

## Parte 5 — Combinados operacionais

Menos técnico, mais organização. Vale fechar antes da virada.

### 5.1 Como o código vai andar entre vocês

Você já tem permissão de escrita no repositório dele. A proposta é: a branch
`deploy/coolify` vai para o repositório dele, ele continua no `main`, e o
servidor publica a partir da branch. Quando ele publicar algo novo, a gente
junta as duas.

Testei o encontro das duas versões: **1 conflito só, e trivial**. O código
novo dele (solicitação de compra) sobrevive inteiro.

**O que combinar:** que ele passe a trabalhar com o repositório como fonte
única. Sem isso, correção feita de um lado se perde no outro — e as correções
de maiúscula/minúscula voltam a acontecer.

### 5.2 Data de virada, e o que acontece com o servidor do escritório

**O que combinar:** uma data em que todo mundo passa a usar o
`sistema.dschmitt.com.br`, e o servidor do escritório é desligado (ou fica só
para consulta).

**Por que importa:** se os dois rodarem em paralelo, os dados divergem em
poucos dias e não tem como juntar depois. É a decisão mais importante da
migração e não é técnica — é de vocês com a contabilidade.

### 5.3 Quem roda as migrations

Ver 2.2. Combinar se é ele, se é você, ou se ele avisa e eu rodo.

### 5.4 Backup

Não é com ele, é com você — mas anoto para não passar batido: **configurar
backup automático diário com destino fora da VPS, e testar uma restauração
antes de liberar para os funcionários.** Sistema financeiro em servidor sem
backup testado é questão de tempo.

---

## Resumo de uma linha

| # | Assunto | Bloqueia a virada? |
|---|---|---|
| 1.1 | Dump do `schmitt_acesso` | **Sim** |
| 1.2 | Pasta `storage/app/public` | Não |
| 3.1 | Trocar as senhas que vazaram | Não, mas é urgente |
| 3.2 | Acesso entre empresas | Corrigido; conferir vínculos |
| 3.3 | Tela de Usuários quebrada | Não, mas afeta o dia a dia |
| 4.1 | Migrar o Laravel | Não — marcar data |
| 5.2 | Data de virada | **Sim, é decisão de vocês** |
| 5.4 | Backup | **Sim, antes de liberar** |

O detalhamento técnico de tudo isso está no `DEPLOY.md`, caso ele queira ver.
