# Deploy do sistema D. Schmitt em sistema.dschmitt.com.br (Coolify)

Estado em 12/09/2026, dia da virada (sabado).

---

## 1. O que e o sistema

Laravel 13 e PHP 8.4 desde o upgrade de 10/2026 (antes: Laravel 8.83.29, fora de
suporte, e PHP 8.1; ver secao 5), Apache. PDF (mpdf), Excel,
importacao de XML de NF-e. Front-end ja compilado e commitado — **nao ha build
de node no deploy**. Hoje roda num servidor Windows na rede do escritorio.

**O ponto mais importante: sao quatro bancos**, no mesmo servidor MySQL/MariaDB.

| Banco | Papel |
|---|---|
| `schmitt_acesso` | conexao padrao: `users`, `menu`, `bases`, `usuario_base` |
| `schmitt` / `dma` / `dsz` | dados operacionais das tres empresas |

No login o usuario escolhe a base, o controller grava `session('base')`, e cada
model devolve esse valor em `getConnectionName()` — o **nome da conexao** em
`config/database.php`. Logo: o dump tem que ser dos quatro, todos no mesmo
servidor de banco. E nao existe migration que crie o schema do zero (as 36 sao
incrementais, para 46 models) — **o schema so existe no dump**.

---

## 2. Os dados do escritorio (recuperados em 12/09)

O que veio do escritorio **nao foi um dump**: foi a pasta de dados crua do MySQL
5.1 (`.frm`/`.MYD`/`.MYI` + `ibdata1`), copiada com o servidor no ar. Isso nao
serve para restaurar direto, porque `schmitt_acesso` inteiro (users, menu,
bases, `usuario_base`) e as tabelas do modulo novo (`solicitacao_compras`,
`pedido`, `pedido_items`) sao **InnoDB** — o conteudo delas mora dentro do
`ibdata1`, nao nos arquivos por tabela.

**Como foi recuperado:** a pasta subiu para a `vps-catedral` e foi montada num
container `mysql:5.5` isolado (`--skip-networking`, sem porta). O 5.5 le o
datadir do 5.1: a recuperacao de crash do InnoDB rodou e o banco abriu. De la
saiu um `mysqldump` de verdade.

Resultado, em `/root/dschmitt-recover/` na VPS:

| Arquivo | O que e |
|---|---|
| `schmitt_full_12set.sql` | 5,9 MB, 219 tabelas, os 4 bancos — **e este que restaura** |
| `financeiro_12set.sql` | 42 MB, o 5º banco (ver abaixo), so para nao se perder |
| `anexos_nfc.tgz` | 311 arquivos de `storage/app/public` |

**Conferido, nao suposto:**

- **Contagem de linhas identica em todas as 219 tabelas** entre o servidor
  recuperado e o banco restaurado. Zero divergencia.
- `schmitt.fluxo` e `dsz.fluxo` vieram com a marca de "tabela nao fechada
  corretamente" (efeito de copiar MyISAM com o banco no ar). `REPAIR TABLE`
  resolveu as duas, sem perda.
- 10 arquivos `.frm` orfaos em `dma`/`dsz` (`diarioobra`, `failed_jobs`, `menu`,
  `menu_usuario`, `produto_fornecedor`) **nao sao corrupcao**: o dump limpo de
  26/08 tambem nao tem essas tabelas nesses bancos. Sao restos no disco do
  escritorio. Ficaram de fora do dump.
- Nao existe procedure, function nem trigger em lugar nenhum (`mysql.proc` e
  `mysql.event` estao vazios desde 2010).
- **As 4 migrations do modulo novo ja estao aplicadas nas 3 bases** (batch 26,
  rodadas pelo escritorio). No go-live, `artisan migrate` nao faz nada — que e
  o esperado.

### Os anexos: 101 de 305 quebrariam calados

O banco guarda o nome do arquivo em **UTF-8 NFC** (`ã` = um caractere). Ao
descompactar o zip no macOS, os nomes viraram **NFD** (`a` + til combinante) —
bytes diferentes, mesmo texto na tela. No Windows isso nunca apareceu; no Linux,
`file_exists()` compara byte a byte e **101 dos 305 anexos dariam 404**, sem
erro nenhum no log.

Corrigido na hora de empacotar: os nomes foram normalizados de volta para NFC.
Conferido no container Linux, arquivo por arquivo, com os 305 nomes exatamente
como o banco os guarda: **0 faltando, 0 orfaos**.

### O quinto banco e da WERK, nao da D. Schmitt (identificado em 12/09)

`financeiro`, 41 MB, nao esta no `config/database.php`. A tabela `empresa`
identifica: **WERK EMPREENDIMENTOS IMOBILIARIOS LTDA** — mesmo sistema, outra
empresa.

| | fluxo | clientes | periodo |
|---|---|---|---|
| `financeiro` (WERK) | 81.861 | 1.968 | 2011-11-30 -> **2026-01-14** |
| `schmitt` | 5.679 | 360 | 2021 -> hoje |
| `dma` | 802 | 43 | 2023 -> hoje |
| `dsz` | 8.457 | 499 | 2021 -> hoje |

Quinze anos de historico, dez vezes o volume das tres bases da D. Schmitt
somadas, parando uma semana antes do refactor de 21/01/2026. Fecha com a conta
`werkcomercial@gmail.com` que estava no `.env` — o "projeto anterior" e este.

**Nao subiu para producao, e nao deve subir.** Mas guardar tambem e decisao:
sao dados financeiros e pessoais de 1.968 clientes de uma terceira empresa, hoje
num dump sem criptografia em `/root/dschmitt-recover/` na VPS (diretorio `700`).
Devolver a quem e de direito, apagar, ou manter com alguem assumindo essa
responsabilidade — e conversa com o desenvolvedor e, conforme a relacao entre as
empresas, com a propria WERK. **Pendente de decisao.**

---

### A main do desenvolvedor foi integrada (12/09)

O escritorio **ja roda** o modulo de solicitacao de compra, publicado pelo
desenvolvedor em 08/09 — confirmado na pasta do projeto no Windows. Sem
integrar, a virada tiraria a tela do ar. A `main` foi mesclada nesta branch:
modulo inteiro (controller, 2 models, 4 views), 4 migrations, o
`pedidoController` reescrito, o relatorio de fornecedor e a renomeacao das
imagens de `public/img`.

Dois conflitos, os dois resolvidos a favor desta branch: o `.env` (eles ainda
versionam; aqui fica fora, as variaveis vem do Coolify) e a rota
`base/buscaBase` (mantida removida). O resto do `routes/web.php` foi
reorganizado por eles e o merge preservou as correcoes daqui — conferido: os 25
imports `App\` batem com o filesystem case-sensitive, e o
`Auth::routes(['register' => false])` continua de pe.

Corrigido junto: dois controllers apontavam para `img/logo1.png`, que a propria
`main` renomeou para `logo.png`. Como o codigo faz `file_exists()` antes de usar,
os PDFs de pedido e de solicitacao sairiam **sem logo, em silencio**.

Conferido depois do merge, com PHP 8.1 no container: 360 arquivos sem erro de
sintaxe, as rotas do modulo registram, e as **4 migrations rodam limpas nas 3
bases**.

### Varredura autenticada (12/09, com os dados reais)

Usuario de teste sintetico, login nas 3 bases, 69 rotas GET sem parametro cada.
**62 de 69 respondem 200 em todas as bases**, sem perder sessao. As 7 restantes:

| Rota | Erro | E regressao? |
|---|---|---|
| `/nfc/gerarNfContabilidade` | `pcre.backtrack_limit` estourado no mpdf | **era, e foi corrigido** |
| `/usuario` | `Target class [nivel]` | nao, secao 6 |
| `/financeiro/controleRecebimento` | metodo nao existe | nao, secao 6 |
| `/pedido/editar` | metodo nao existe | nao, secao 6 |
| `/financeiro/baixaContabildiade` | erro de sintaxe SQL | nao — a rota espera `ano`/`mes` no request |
| `/financeiro/ImprimirbaixaCaConta` | `foreach` em null | nao — idem |
| `/projetos/formListComissao/...` | propriedade em null | nao — a rota foi escrita com segmentos literais (`routes/web.php:162`), sem `{}`; so funciona com query string |

**O achado que valeu a varredura:** a tela de gerar NF para a contabilidade
estourava o `pcre.backtrack_limit` do PHP (1 MB, o padrao) dentro do mpdf, e
devolvia 500 — **so em `schmitt` e `dsz`**, as bases com mais dado; em `dma`
passava. Corrigido em `docker/php.ini`. Depois do ajuste, as tres bases dao o
mesmo resultado.

Duas armadilhas de metodo, para quem repetir isso:

- **`/limpar-sessao`** (`routes/web.php`) faz `session()->flush()`. Varrer as
  rotas em ordem alfabetica derruba a sessao no meio e faz as 40 rotas seguintes
  responderem 302 para o login — que parece "tudo bem" se o script so conta
  status 500. Fica de fora da varredura.
- **opcache** com `validate_timestamps=0`: trocar arquivo dentro do container em
  execucao nao muda nada ate reiniciar. Rotas novas dao 404 e o codigo velho
  continua rodando. No deploy real nao acontece (a imagem e construida do zero),
  mas em ensaio engana.

## 3. Deploy, passo a passo

### 3.1 DNS — feito

`sistema.dschmitt.com.br` -> `179.197.234.77`, registro A na Cloudflare,
**sem proxy** (o Let's Encrypt do Coolify valida por HTTP-01).

### 3.2 Recurso no Coolify

**New Resource > Docker Compose > Based on Git repository.** Repositorio
`https://github.com/leonardotemochko/dschmitt-deploy`, branch `main` (desde
29/09/2026; antes era `claudemir0713/shmitt`, branch `deploy/coolify`; privado:
conectar a GitHub App do Coolify ou usar deploy key), compose
`docker-compose.yaml`, domain do servico `app` = `https://sistema.dschmitt.com.br`.

Variaveis de ambiente: usar `coolify.env.example` como checklist (`APP_KEY`,
`DB_ROOT_PASSWORD`, `DB_USERNAME`, `DB_PASSWORD`, `MAIL_*`). O entrypoint aborta
o start se `APP_KEY` estiver vazia ou `APP_DEBUG=true` — e proposital.

> **Atencao:** o volume do MariaDB precisa **nascer** com
> `--lower-case-table-names=1` (ja esta no compose). O codigo consulta `Cli` e
> `Ca`, as tabelas chamam-se `cli` e `ca` — no Windows isso passava, no Linux
> derruba Financeiro, NF de Compra, Pedido e Projetos inteiros. Mudar a opcao
> depois nao adianta: tem que recriar o volume.

### 3.3 Restaurar os bancos

```bash
# o dump recuperado esta em /root/dschmitt-recover/ na propria VPS
docker cp /root/dschmitt-recover/schmitt_full_12set.sql <container-mariadb>:/tmp/
docker exec -i <container-mariadb> \
  sh -c 'mysql -uroot -p"$MARIADB_ROOT_PASSWORD" < /tmp/schmitt_full_12set.sql'

# usuario de aplicacao, com acesso aos 4 bancos (nao usar root — ver secao 4)
docker exec -i <container-mariadb> mysql -uroot -p"<DB_ROOT_PASSWORD>" <<'SQL'
CREATE USER IF NOT EXISTS 'schmitt_app'@'%' IDENTIFIED BY '<DB_PASSWORD>';
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,DROP,REFERENCES ON schmitt_acesso.* TO 'schmitt_app'@'%';
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,DROP,REFERENCES ON schmitt.* TO 'schmitt_app'@'%';
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,DROP,REFERENCES ON dma.* TO 'schmitt_app'@'%';
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,DROP,REFERENCES ON dsz.* TO 'schmitt_app'@'%';
FLUSH PRIVILEGES;
SQL
```

Conferir que a tabela `bases` aponta para `schmitt`, `dma` e `dsz` — a coluna
`base` precisa bater com o nome da conexao em `config/database.php`.

### 3.4 Restaurar os anexos

O `anexos_nfc.tgz` ja sai com os nomes em NFC e com dono `www-data` gravado no
proprio arquivo — **nao repita o caminho do zip do macOS**, ou 101 anexos
somem (ver secao 2).

```bash
docker cp /root/dschmitt-recover/anexos_nfc.tgz <container-app>:/tmp/
docker exec <container-app> tar -xzf /tmp/anexos.tgz -C /var/www/html/storage/app/public
docker exec <container-app> chown -R www-data:www-data /var/www/html/storage
```

Conferir depois: 311 arquivos, e os 305 nomes de `reservas_anexos` resolvendo
com `test -f` dentro do container.

### 3.5 Migrations — as 4 novas do modulo de solicitacao de compra

**Nao rode `php artisan migrate` puro.** As migrations estao em duas pastas para
bancos diferentes; o comando padrao roda a pasta errada no banco errado — por
isso o entrypoint nao roda migration automatica.

```bash
docker exec <container-app> php artisan migrate \
  --path=database/migrations/acesso --database=mysql --force
docker exec <container-app> php artisan migrate --database=schmitt --force
docker exec <container-app> php artisan migrate --database=dma --force
docker exec <container-app> php artisan migrate --database=dsz --force
```

Com o dump restaurado, as 8 migrations de acesso ja chegam marcadas. Nas bases
operacionais, **conferir com `migrate:status` antes**: se o escritorio ja rodou
as 4 migrations do modulo novo (`alterar_fornecedor_id_nullable`,
`create_solicitacao_compras`, `create_solicitacao_compra_items`,
`add_solicitacao_compra_links_to_pedido_tables`), elas chegam marcadas no dump e
o comando nao faz nada — que e o esperado. Se aparecerem como pendentes em
alguma base, e porque o escritorio rodou so em uma: rodar nas outras duas.

### 3.6 Backup no Cloudflare R2 — **configurado e testado em 12/09**

**Correcao do que este documento dizia antes:** recurso do tipo Docker Compose
**nao tem backup de banco** no Coolify — a aba Backups dele so faz backup de
*volume*. Backup de banco existe so para banco criado como recurso proprio do
Coolify, que nao e o nosso caso.

E backup de volume do MariaDB seria copiar os arquivos do banco com ele no ar —
exatamente o que quase custou os dados do escritorio (secao 2). Entao o desenho
e outro:

| O que | Onde | Quando |
|---|---|---|
| `mysqldump` dos 4 bancos -> `/dumps` | Scheduled Task `dump-diario-dos-4-bancos`, no container `mariadb` | 02:00 |
| volume `mariadb-dumps` -> R2 | backup de volume do Coolify | 03:00 |
| volume `app-storage` (anexos) -> R2 | backup de volume do Coolify | 03:30 |

O script esta em `/dumps/backup.sh`, **dentro do volume** (sobrevive a redeploy),
e uma copia versionada fica em `docker/backup-mariadb.sh`. Usa
`--lock-all-tables` de proposito: o schema mistura MyISAM e InnoDB, e so assim o
dump sai consistente entre os dois. Retencao: 14 dias de `.sql.gz` no volume, 3
copias locais do tar e 30 dias no R2.

**Teste de restauracao, feito de verdade (12/09):** o backup foi **baixado do
R2**, descompactado e restaurado num MariaDB descartavel. Comparado com a
producao tabela por tabela: **219 tabelas, zero divergencias**. Depois o
ambiente de teste foi derrubado.

### 3.7 Testes antes de liberar

Login em cada uma das tres bases; um relatorio em PDF; uma exportacao Excel;
importacao de XML de NF-e; upload e download de anexo; uma tela de gravacao do
financeiro.

Sempre por `https://`. Com `SESSION_SECURE_COOKIE=true`, quem acessar por IP ou
`http://` ve a tela de login normalmente e o login simplesmente nao completa
(419, "page expired") — o navegador nao devolve o cookie.

---

## 4. Seguranca

O sistema foi escrito assumindo rede interna confiavel. Nada disso era problema
no escritorio; tudo passa a ser com o dominio publico.

**Ja corrigido nesta branch** — docroot em `public/` (antes `https://.../.env`
era baixavel), `APP_DEBUG=false` com guarda no entrypoint, throttle de login de
volta, `/register` desativado, a tela de login sem a lista de funcionarios e sem
a rota `base/buscaBase` (que dizia, sem login, quais empresas um e-mail
acessava), e a caixa de nomes de classe/arquivo/view mais a pasta `tmp` do mpdf,
que no Linux derrubavam 20 telas e todo PDF. Cada mudanca esta no historico do
Git; o resumo para o desenvolvedor esta no `CONVERSA-COM-O-DESENVOLVEDOR.md`.

O mais serio estava escondido: **`usuario_base` so preenchia o select do login,
nada no sistema conferia**. Qualquer um que conseguisse logar alcancava as tres
empresas trocando um campo do formulario — **isso vale hoje, na rede do
escritorio**. Agora a permissao e checada antes de criar a sessao (os 6 usuarios
atuais tem as 3 bases, ninguem fica de fora), e `ativo='S'` virou credencial:
antes so escondia o desligado da lista, `Auth::attempt()` nunca olhou o campo.

### Revisao do sistema no ar (12/09, depois da virada)

Testado, nao presumido: so 80 e 443 abertos de fora (3306, 8000, 8080 e 6001
filtrados); `/.env` e `/.git/config` dao **403**; `composer.json`, `vendor/`,
logs e `/register` dao **404**; `APP_DEBUG=false` e `APP_ENV=production`; o app
conecta como `schmitt_app`, nao root; o Apache roda como `www-data`; o cookie de
sessao sai `secure`+`httponly`+`samesite`; HSTS, nosniff, SAMEORIGIN e noindex
presentes; e o throttle de login bloqueia de verdade ("Muitas tentativas...").

**O achado que a revisao pegou.** Ligar a "Predefined network" do Coolify — que
foi o que fez o proxy enxergar o app — pos **tambem o MariaDB** na rede
`coolify`, compartilhada com os outros sistemas da VPS. E a imagem do MariaDB
cria `root@'%'`. Ou seja: qualquer container da maquina podia tentar entrar como
root no banco financeiro. Na direcao contraria, o app alcancava `coolify-db` e os
bancos dos outros clientes — relevante porque o Laravel 8 tem CVE de bypass na
validacao de upload sem correcao.

Corrigido em 12/09, e conferido depois do redeploy:

| Correcao | Verificacao |
|---|---|
| `root@'%'` removido (so `root@localhost`) | de outro container: `ERROR 1045 Access denied` |
| Redes separadas: so o `app` na `coolify`, banco na `interna` | da rede `coolify` o nome do banco **nem resolve** |
| `MARIADB_ROOT_HOST=localhost` no compose | volume novo nunca mais cria `root@'%'` |
| `GRANT ALL` do `schmitt_app` estreitado | mesmo conjunto das outras 3 bases |
| Rota publica `/limpar-sessao` removida | responde **404** |
| `ServerTokens Prod` | header agora e so `Server: Apache` |
| Ambiente de ensaio `dschmitt-teste` derrubado (`down -v`) | nenhum container nem volume restante |

Depois de tudo isso: 62 de 69 rotas em 200 nas 3 bases, 311 anexos e os dados
intactos. **O app continua na rede compartilhada** — ele precisa estar, para o
proxy alcanca-lo. Quem saiu de la foi o banco.

**Falta:**

1. **Rotacionar os segredos do `.env` que estava commitado** — senha do root do
   MySQL do escritorio, senha de app do Gmail de `werkcomercial@gmail.com`,
   `PUSHER_APP_SECRET` e a chave AWS. Estao em **todo o historico do Git**:
   trocar o arquivo nao basta, os valores ja vazaram. Vale hoje, independente da
   migracao.
2. **Backup agendado e restauracao testada** (3.6).
3. `DB_USERNAME=root` -> usuario de aplicacao (o grant do 3.3 ja cria).

---

## 5. Laravel 8 -> 13 (upgrade de 10/2026)

O Laravel 8 (`8.83.29`) nao recebe mais correcao e tinha **3 vulnerabilidades
sem patch** no `composer audit` (CRLF na validacao `email`, bypass na validacao
de upload). O upgrade foi para o **Laravel 13** (correcao de seguranca ate o
1o trimestre de 2028), com **PHP 8.4** (ate 12/2028), um commit por versao:
9, 10, 11, 12 e 13. Depois dele o `composer audit` sai limpo.

- `mpdf`, `phpspreadsheet` e `maatwebsite/excel` ficaram nas **mesmas versoes**:
  o codigo de PDF, Excel e XML nao mudou.
- Sairam `fideloper/proxy`, `fruitcake/laravel-cors` e `facade/ignition`; o
  framework faz o mesmo papel.
- Controllers, models e views do sistema nao mudaram. Mudaram so arquivos de
  framework: `composer.*`, `app/Http/Kernel.php`, `TrustProxies.php`,
  `VerifyCsrfToken.php`, `app/Exceptions/Handler.php`, `config/filesystems.php`,
  `config/hashing.php`, `phpunit.xml`, `public/index.php`, `Dockerfile`, e as
  views publicadas em `resources/views/errors` e
  `resources/views/vendor/pagination` (copias do Laravel 8, para o HTML sair
  igual).
- Como nao ha testes no projeto, a garantia veio de uma **rede de regressao**
  caixa-preta (`tests/regressao/`, ver o README de la): todas as rotas nas 3
  bases, os fluxos que gravam, os PDFs/planilhas e o estado final dos 4 bancos,
  comparados entre o Laravel 8 e o 13 com os mesmos dados e o relogio parado,
  e tambem os erros que o app registra no log.
  As diferencas que sobraram estao listadas e explicadas no PR do upgrade.

Continua valendo **nao deixar o sistema aberto para a internet inteira** (VPN,
Cloudflare Access ou lista de IPs): e um sistema financeiro, e as consultas
montadas por concatenacao da secao 6 seguem la.

---

## 6. Bugs que NAO sao da migracao

Quebram igual no Windows, ja estao quebrados hoje no escritorio, e nao mexi
neles porque nao sei qual era a intencao: `/usuario` (middleware `nivel` nunca
registrado, `routes/web.php:65`), `/pedido/editar` e
`/financeiro/controleRecebimento` (metodos que nao existem nos controllers,
`routes/web.php:408` e `:346`). Ha tambem **dois arquivos com a mesma classe**
`ReservervasServicosController` — o autoloader carrega sempre o de nome errado,
e editar o "certo" nao surte efeito — e consultas montadas por concatenacao do
request (ex. `financeiroController::baixaContabildiade`), que o usuario de
aplicacao do 3.3 mitiga mas nao corrige.

Estao detalhados, com o que falar sobre cada um, no
`CONVERSA-COM-O-DESENVOLVEDOR.md` (itens 3.3 e 4.2). **Vale confirmar se a tela
de Usuarios funciona hoje:** se nao funciona, os usuarios vem sendo criados
direto no banco, e isso muda o combinado do go-live.

---

## 7. Divida registrada (nao bloqueia a virada)

1. Limpar o historico do Git para remover o `.env`.
2. Storage local (volume `app-storage`) -> R2 como armazenamento **primario**, e
   nao so destino de backup: pede `league/flysystem-aws-s3-v3`, ajuste em
   `config/filesystems.php`, migrar os 304 anexos e revisar quem monta caminho na
   mao (`Helper.php:120`, `PdfController.php:190`). Decidido em 10/09 ficar so
   com backup por agora.
3. Dump em **MyISAM** (191 tabelas), sem transacao nem integridade referencial.
   Para um sistema financeiro, InnoDB e melhoria real — mas muda comportamento.
4. Tres blades de anexo (`projetos/reservaAnexo.blade.php:55`,
   `projetos/orcamentoAnexo.blade.php:53`, `projetos1/orcamentoAnexo.blade.php:49`)
   montam `/storage/app/public/...`, que so funcionava com o docroot na raiz, e
   usam uma variavel `$url` inexistente — devem estar quebradas hoje. Formato
   certo em `projetos1/listAlteracaoApto.blade.php:142`.

---

## 8. Acesso remoto ao banco (dev / Power BI)

O desenvolvedor precisa de dado real e a empresa quer usar o Power BI. A porta
3306 e publicada no host (`docker-compose.yaml`), e o acesso e fechado por IP.

**Nao basta o ufw.** Porta publicada pelo Docker passa por DNAT e nunca chega na
chain `INPUT` do ufw. E a chain `DOCKER-USER` estava **vazia** (sem DROP) em
29/09: publicar a porta sem regra deixaria o banco aberto para a internet, com
`schmitt_app@'%'` tendo escrita. Por isso a regra vai numa cadeia propria
(`DSCHMITT-DB`: ACCEPT dos IPs liberados, DROP do resto), so para trafego que
entra por `eth0` — o trafego app -> banco, pela bridge interna, nao e afetado.

Liberar um IP (ou rodar de novo para trocar a senha), da sua maquina:

```bash
ssh vps-catedral 'sudo bash -s -- <IP>' < docker/liberar-ip-dev.sh
```

O script cria `schmitt_dev`@<IP> com **SELECT** em `schmitt`, `dma` e `dsz`
(`schmitt_acesso` fica de fora: tem hash de senha), grava o IP em
`/etc/dschmitt/db-ips-liberados`, instala o servico systemd
`dschmitt-db-firewall` (sobrevive a reboot) e imprime a senha uma unica vez.
Escrita em producao continua so pelo fluxo normal (`git push` -> deploy).

**Ordem:** rodar o script **antes** do deploy que publica a porta.

**IP:** `187.108.210.180` (Unifique) foi liberado para o desenvolvedor. Se a
operadora nao garantir IP fixo, o acesso quebra quando mudar — nesse caso, VPN
(WireGuard). A conexao MySQL trafega em texto claro.

---

## 9. Modulo Carimbo de Notas (02/10/2026)

Tela para carimbar notas fiscais em PDF em lote: reduz a 1a pagina da nota e
desenha o carimbo de recebimento (obra, C/NC de quantidade/nota/qualidade,
observacoes, data e assinatura) numa faixa no rodape. Codigo em
`app/Services/CarimboNota.php` (o PDF) e `app/Http/Controllers/carimbo/`.

**Feito em producao em 02/10/2026** (registrado aqui para um ambiente novo):

1. Migration nas tres bases (as tabelas sao por empresa; rodar em todas evita
   erro se alguem abrir a tela com outra empresa ativa):

   ```bash
   docker exec <container-app> php artisan migrate --database=schmitt --force
   docker exec <container-app> php artisan migrate --database=dma --force
   docker exec <container-app> php artisan migrate --database=dsz --force
   ```

2. Menu: em Cadastros > Menu, novo item `Link`, ordem `03.009`, descricao
   `Carimbo de Notas`, rota `carimbo.index`, icone `fas fa-stamp`. Depois liberar
   para quem vai usar em Menu Usuario. Em producao e o menu id 38, liberado
   para a Eduarda.

Na mesma data rodou tambem, nas tres bases, a migration
`2026_09_30_130000_create_permutas_tables`, que estava pendente desde o deploy
de 01/10: sem ela, `gravaFinanceiroApto` dava erro em toda venda com valor de
permuta. A tela `/permutas` ainda nao tem item de menu.

**Arquivos:** ficam em `storage/app/public/carimbo/<base>/<ano-mes>/` com nome
aleatorio — e o volume `app-storage`, que ja tem backup no R2. A pasta
`carimbo/` recebe um `.htaccess` com `Require all denied` (o vhost tem
`AllowOverride All`), entao as notas so saem pelas rotas do sistema, com login.
A assinatura de cada usuario fica em `carimbo/assinaturas/<usuario_id>.png`.

**qpdf no Dockerfile:** o parser gratuito do FPDI (dentro do mPDF) nao le PDF
com *object streams* (compressao do PDF 1.5+), comum em DANFE. Quando isso
acontece o servico reescreve a nota com `qpdf --object-streams=disable` e tenta
de novo.

**Obras** = centros de atividade com `tipo_ca = 'D'`, mesmo criterio da
solicitacao de compra. Obra cadastrada sem tipo nao aparece na lista.

---

## 10. Bot de compras no Telegram (03/10/2026)

Quem esta na obra manda o pedido em texto livre para um bot no Telegram. A IA
transforma o texto em itens; o bot pergunta obra e data com botoes, mostra o
resumo e, na confirmacao, grava uma solicitacao de compra na base da obra
(status SOLICITADO, no nome de quem pediu, texto original na observacao). Quem
compra recebe aviso no Telegram com link para a Analise; quem pediu e avisado
quando a solicitacao muda de status. Codigo em `app/Services/BotCompras/` (a
conversa esta em `Conversa.php`), webhook em `routes/api.php`, tela de acessos
em `/bot-compras`.

Junto veio a **conta contabil por item na Analise**: a solicitacao pode chegar
sem conta (do bot ou do formulario, onde a conta virou opcional). Na Analise ha
uma conta padrao e uma conta por item, como o fornecedor, e "Gerar Pedidos" faz
um pedido por fornecedor **e por conta**, porque cada nota tem uma conta so.
"Receber Nota + Financeiro" da solicitacao inteira recusa pedidos de contas
diferentes (usar o Receber Nota de cada pedido).

**Para ligar em producao:**

1. Migrations (acesso + as tres bases):

   ```bash
   docker exec <container-app> php artisan migrate --path=database/migrations/acesso --database=mysql --force
   docker exec <container-app> php artisan migrate --database=schmitt --force
   docker exec <container-app> php artisan migrate --database=dma --force
   docker exec <container-app> php artisan migrate --database=dsz --force
   ```

2. Menu: em Cadastros > Menu, novo item `Link`, ordem `03.010`, descricao
   `Bot de Compras`, rota `botCompras.acessos`, icone `fab fa-telegram-plane`.
   Liberar em Menu Usuario para quem cuida das compras.
3. Criar o bot: no Telegram, conversar com o @BotFather, `/newbot`, escolher
   nome e usuario (terminado em `bot`) e copiar o token.
4. Coolify > Environment Variables (lista em `coolify.env.example`):
   `TELEGRAM_BOT_TOKEN`, `TELEGRAM_WEBHOOK_SECRET` (`openssl rand -hex 24`),
   `BOT_COMPRAS_IA` (`claude` ou `gemini`) e a chave da IA escolhida
   (`ANTHROPIC_API_KEY` ou `GEMINI_API_KEY`); `BOT_COMPRAS_MODELO` so se quiser
   outro modelo que nao o padrao. Redeploy.
5. Registrar o webhook (mostra o link do bot no final):

   ```bash
   docker exec <container-app> php artisan bot-compras:webhook --url=https://sistema.dschmitt.com.br/api/telegram/compras
   ```

   O `--url` e necessario enquanto o `APP_URL` do container nao apontar para o
   dominio (sem ele o comando acusa que o Telegram so aceita https).

6. Na tela Bot de Compras: cadastrar o celular de quem pede e marcar **Avisos**
   para quem compra. Cada pessoa abre o link do bot e toca em "Compartilhar meu
   numero".

**Escolher a IA:** `php artisan bot-compras:testar` roda os 16 casos de
`tests/BotCompras/casos.json` (feitos a partir das solicitacoes reais de 02/10)
na IA configurada e mostra acertos, tempo e tokens. Roda local, com a chave no
`.env.carimbo` (a pasta `tests/` nao entra na imagem). Para comparar, trocar
`BOT_COMPRAS_MODELO` e rodar de novo. Cada rodada chama a IA de verdade
(centavos). O credito do Google Cloud cobre o Gemini (modelos do proprio
Google), nao a API da Anthropic.

**Em producao desde 02/10/2026:** bot `@compras_dschmitt_bot`, IA Gemini com o
modelo padrao `gemini-3.8-flash` (16 de 16 nos casos; o `gemini-3.5-flash-lite`
fez 15 de 16 e chutou uma obra ambigua em vez de perguntar). Custo: so a
mensagem de texto livre chama a IA, uns US$ 0,002 cada; botoes e avisos nao
gastam nada. O credito do Gemini e pre-pago: se acabar, o bot responde "nao
consegui ler sua mensagem" (erro 402 no log). O preco do 3.8 flash dobra em
01/01/2027. Para testar na IA de producao, copiar `tests/BotCompras/casos.json`
para o container (a pasta `tests/` nao entra na imagem), rodar
`bot-compras:testar` (com `docker exec -e BOT_COMPRAS_MODELO=...` para outro
modelo) e apagar a pasta depois.

**Seguranca:** o webhook so aceita chamada com o segredo no cabecalho
`X-Telegram-Bot-Api-Secret-Token`; o bot so conversa no privado e so com quem
tem celular cadastrado num usuario ativo e compartilha o proprio contato (o
Telegram nao mostra o numero sozinho). Trocar o celular na tela desliga o
Telegram antigo daquele usuario. Sem a chave da IA o bot ainda liga os numeros
e responde `/minhas`, mas nao le pedidos. Falha do Telegram nunca trava as telas
de compra: vai para o log.
