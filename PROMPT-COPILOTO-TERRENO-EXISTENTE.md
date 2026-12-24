# Prompt para o Copilot: revisar o fluxo "Terreno já adquirido" do SisWerk

Cole este arquivo inteiro no Copilot, com o projeto `d:\web\.laravel12\siswerk` aberto.

---

## Seu papel
Você é um revisor técnico e de processo. **Somente leitura e análise.** Não altere código, banco, migrations nem configurações. Não execute migrate, seeders nem testes que gravem no banco. Responda em português, uma ideia por linha, com os nomes exatos de telas, campos e botões.

## Contexto
O SisWerk é um ERP de construtora (Laravel, MySQL). O módulo **Aquisição de Terreno** tem hoje um fluxo de 8 etapas para comprar um terreno: Oportunidade, Triagem inicial, Due diligence, Viabilidade, Aprovação, Negociação, Contrato e Compra. A última etapa ("Concluir aquisição") grava débitos no `fluxo` legado, que é MyISAM e não desfaz.

O usuário precisa cadastrar o **Lugano**, um terreno que a empresa **já possui**: centro de custo `ca.Cod = 2014`, com 9 lançamentos de aquisição já no `fluxo` (R$ 8.150.000, contas 112, 191, 221 e 226), proprietário `cli.Cod 1828` (ANDREON ADMINISTRADORA DE BENS LTDA.), 45 unidades em `reservas` e carteira em `rec_*`. Refazer as 8 etapas duplicaria o custo do terreno no financeiro.

## O que eu (Claude) implementei, e o usuário achou que o fluxo "não tem nada a ver"
Eu desenhei um **fluxo paralelo**, com uma modalidade nova:

- **Modalidade:** `terreno_oportunidades.modalidade` = `NOVA` (padrão, fluxo de 8 etapas, inalterado) ou `EXISTENTE`.
- **Ponto de entrada:** botão **Terreno já adquirido** no **Painel** da tela Aquisição de Terrenos, ao lado de **Nova oportunidade**. Ele abre um modal: **Centro de custo existente** (só centros de obra tipo D, livres), **Nome do terreno**, **Município**, **UF**, e o botão **Vincular e abrir**.
- **Etapas da modalidade EXISTENTE:** só duas, **1. Vínculo** e **2. Regularização**, fora da lista das 8.
- **Abas da regularização:** Regularização (pendências e dados cadastrais), Proprietários, Documentos, Valores e Histórico.
- **Documentos que bloqueiam a conclusão:** apenas Matrícula atualizada, Certidão de ônus reais e Certidões dos proprietários.
- **Valores:** o usuário digita valor declarado, despesas, data da aquisição e a fonte. Os lançamentos do `fluxo` aparecem só como referência, em modo somente leitura (SELECT). Nada é copiado.
- **Conclusão:** botão **Concluir regularização**. Cria o `terreno_ativos`, marca a oportunidade como concluída e grava no histórico `lancamentos_no_financeiro: 0`. **Não usa a `FluxoPonte`**, então nada vai para o `fluxo`.
- **Guardas:** em terreno `EXISTENTE`, `avancar`, `retornar`, `atualizar` e `converter` são recusados com mensagem clara.
- **Entrega:** o terreno concluído vira candidato a "Constituir empreendimento" (Estruturação do Empreendimento) e nasce com o mesmo `ca_cod`.

### Arquivos (nada commitado)
- `app/Services/Terreno/TerrenoRegularizacaoService.php` (novo)
- `app/Services/Terreno/TerrenoService.php` e `TerrenoFechamentoService.php` (guardas e detalhe)
- `app/Http/Controllers/Terrenos/TerrenoController.php` (5 ações `reg*`)
- `routes/web.php` (5 rotas `terrenos.regularizacao.*`)
- `config/terreno.php` (chaves `modalidades`, `etapas_existente`, `regularizacao`)
- `resources/views/terrenos/index.blade.php` e `public/js/terrenos/aquisicao-terreno.js`
- `database/migrations/2026_12_31_100000_add_modalidade_to_terreno.php`
- `tests/Unit/TerrenoRegularizacaoTest.php` (31 testes) e `tests/Smoke/terreno_regularizacao.php`
- `previa-terreno-ja-adquirido.html` (a prévia que o usuário aprovou)

## Estado real dos bancos (porta 3308)
- **`werk_prod_20261219` (a base de trabalho):** a migration `2026_12_31_100000` **foi aplicada**. A tabela `terreno_oportunidades` ganhou as colunas `modalidade` (padrão `NOVA`), `reg_valor_aquisicao`, `reg_despesas`, `reg_data_aquisicao`, `reg_valor_fonte` e os índices `idx_terreno_modalidade` e `idx_terreno_ca_cod`. O único terreno é o `TR-2026-0001` ("Terreno Jardim América", criado pelo usuário), com `modalidade = NOVA`. **Nenhum terreno `EXISTENTE` foi criado nessa base.**
- **Registro da migration:** a linha está em `werk_acesso.migrations` (a conexão padrão do `artisan`), não em `werk_prod_20261219.migrations`.
- **`3308/financeiro`:** sem a migration. **Produção (192.168.2.254):** não acessada.
- **Cópia descartável `werk_smoke_terreno_20261219`:** tem a migration e um terreno `EXISTENTE` do Lugano criado na prática de tela. Só existe para teste.
- **Legado intacto:** `fluxo`, `cli`, `ca`, `reservas` e `rec_*` não foram alterados (checksum igual ao de antes).

## Validação feita
31 testes isolados OK. Smoke em MySQL 8.4 na cópia: 55 ok e 0 falhas. Tela aberta no navegador: vínculo, aba Regularização e aba Valores funcionam, console sem erros. **Isso prova que o código funciona, mas não prova que o processo faz sentido para o usuário.**

## O problema
O usuário disse: **"nada a ver esse fluxo"** e que o **planejamento foi ruim**. Ele não explicou ainda o que esperava. Hipóteses a investigar, sem presumir:

1. O ponto de entrada devia ser a própria **Nova oportunidade**, com uma escolha "terreno já adquirido", e não um botão separado.
2. O usuário esperava as **mesmas 8 etapas**, já preenchidas a partir do que existe, e não um fluxo à parte com 2 etapas.
3. O usuário queria ir **direto ao cadastro do empreendimento** (blocos, unidades, orçamento), sem passar por Terreno.
4. Os nomes, campos ou telas não correspondem ao jeito de trabalhar da empresa.

## O que eu preciso de você
**A. Diagnóstico do processo (leia o código e as telas, sem alterar):**
1. Percorra, em leitura, o caminho do usuário com o Lugano e aponte onde o fluxo atual destoa do que um incorporador esperaria. Cite arquivo e linha.
2. Diga qual das 4 hipóteses acima é a mais provável e o que mais deveria ser perguntado ao usuário.
3. Verifique se o botão **Terreno já adquirido** está visível no Painel (`resources/views/terrenos/index.blade.php`, id `tzExistente`) e se há algo que o esconda, como permissão ou cache.

**B. Proposta de processo melhor.** Desenhe, em passos curtos, como cadastrar um terreno já adquirido com o mínimo de cliques, reaproveitando o que já existe:
- `EmpreendimentoService::constituir` (exige terreno concluído e `ca_cod`);
- `CentroCustoGuarda` (valida `ca_cod`);
- os documentos, proprietários e histórico do módulo de Terreno;
- o `FluxoPonte`, que **não** pode ser usado nesse caso.

**C. Inventário de remoção, se o usuário decidir recomeçar.** Liste, sem executar:
1. O que pode ser removido do código com segurança, em ordem.
2. O que é **aditivo e inofensivo** se ficar (a migration, as colunas, o serviço), e por quê.
3. Como desfazer no banco: remover as 5 colunas e os 2 índices de `terreno_oportunidades` em `werk_prod_20261219` e apagar a linha `2026_12_31_100000_add_modalidade_to_terreno` de `werk_acesso.migrations`. Os dados do `TR-2026-0001` não são tocados.
4. O risco de remover agora versus manter e esconder o botão.

## Restrições permanentes
- Nunca rodar `migrate` sem `--path`.
- Nunca alterar `fluxo`, `cli`, `ca`, `reservas` nem `rec_*`.
- Preservar `3308/financeiro`, `werk_acesso` e a produção 192.168.2.254.
- Sem commit, push ou deploy.
- Se faltar informação, escreva **CONFIRMAR** em vez de inventar.

## Entrega
1. Resposta para a hipótese mais provável e as perguntas que faltam ao usuário.
2. O processo proposto, em passos numerados.
3. O inventário de remoção, em tabela: item, arquivo ou tabela, ação, risco.
4. Uma recomendação em uma linha: **manter e ajustar**, **esconder o botão** ou **remover**.
