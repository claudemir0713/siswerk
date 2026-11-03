# Laravel 13: o que muda para você, Claudemir

O sistema saiu do **Laravel 8 com PHP 8.1** e foi para o **Laravel 13 com PHP 8.4**.
O Laravel 8 não recebe mais correção de segurança; o 13 recebe até 2028.

Para quem usa, nada muda: as mesmas telas, os mesmos PDFs e planilhas. Isso foi
conferido rota por rota, comparando o sistema antigo com o novo sobre os mesmos
dados (detalhes no PR e em `tests/regressao/README.md`).

---

## 1. Na sua máquina, uma vez só

1. **PHP 8.4.** O sistema não roda mais no 8.1 nem no 8.3. Confira com
   `php -v`. Extensões necessárias (as mesmas de hoje): gd, zip, intl, bcmath,
   exif, pdo_mysql, mbstring e fileinfo. Confira com `php -m`.
2. Depois de puxar a `main` com o upgrade:

   ```bash
   composer install
   php artisan optimize:clear
   ```

   O `composer install` refaz a pasta `vendor/` quase inteira. O
   `optimize:clear` apaga o cache que apontava para os pacotes antigos.

**Não rode `composer update`** sem motivo: o `composer.lock` é exatamente o
que foi testado. Para incluir um pacote novo, use `composer require pacote`.

## 2. Como conferir que deu certo

Na sua máquina:

- `php artisan --version` mostra **Laravel Framework 13.x**.
- O sistema abre, você entra numa empresa, e funcionam:
  - um PDF (por exemplo, o de pedido);
  - uma exportação para Excel;
  - a importação de um XML de nota.
- `storage/logs/laravel.log` não ganhou erro novo.

Em produção o Coolify refaz tudo sozinho no deploy. Depois dele, o Leonardo
confere a mesma lista. Como em todo deploy, quem estiver logado precisa entrar
de novo.

## 3. O que muda quando você escrever código

Quase nada. Controllers, models, views, rotas e consultas continuam iguais.
Os pontos de atenção:

- **Middleware novo** se registra em `$middlewareAliases`, no
  `app/Http/Kernel.php`. O nome antigo era `$routeMiddleware`.
- **Datas (Carbon 3):** `diffInDays()`, `diffInMonths()` e afins agora
  devolvem número com casas decimais e **com sinal** (negativo se a data for
  anterior). Para ter o número inteiro e positivo de antes, use
  `(int) $a->diffInDays($b, true)`.
- **Pacotes que saíram:** não use mais `Fideloper\Proxy`, `Fruitcake\Cors` nem
  `Facade\Ignition`. O próprio Laravel faz o mesmo papel.
- **Páginas de erro e paginação:** ficaram em `resources/views/errors/` e
  `resources/views/vendor/pagination/`, copiadas do Laravel 8 para o visual não
  mudar. Para mudar o visual, edite lá.
- **CSRF:** continua igual. Todo POST precisa do token (`@csrf` no formulário
  ou `X-CSRF-TOKEN` no AJAX). Sem token, 419, como sempre.
- **Documentação:** ao pesquisar, use a do Laravel 13
  (`laravel.com/docs/13.x`). Exemplos do Laravel 11 em diante usam uma
  estrutura nova (`bootstrap/app.php` com rotas e middleware). Este projeto
  manteve a estrutura antiga, que continua suportada. Não precisa migrar.

Os arquivos de framework que mudaram, caso você tenha mexido em algum:
`composer.json`, `composer.lock`, `app/Http/Kernel.php`,
`app/Http/Middleware/TrustProxies.php`, `app/Http/Middleware/VerifyCsrfToken.php`,
`app/Exceptions/Handler.php`, `config/filesystems.php`, `config/hashing.php`,
`public/index.php`, `phpunit.xml` e `Dockerfile`.

## 4. Se você tinha um upgrade próprio em andamento

Sua pasta aparece como `D:\web\.laravel12\schmitt`. Se for um upgrade para o
Laravel 12, combine com o Leonardo antes do merge. Este já cobre o 12 e o 13,
e os dois juntos dariam conflito no `composer.json` e no `composer.lock`.

## 5. Para mudanças grandes no futuro

A pasta `tests/regressao/` tem a rede de testes usada neste upgrade. Ela
compara duas versões do sistema pelo lado de fora: todas as telas, os fluxos
que gravam, os PDFs, as planilhas e o banco no fim. Serve para atualizar pacote,
trocar a versão do PHP ou refatorar. Ela precisa de Docker e de uma cópia local
dos bancos, que **nunca vai para o Git**. Como rodar está no README de lá.
