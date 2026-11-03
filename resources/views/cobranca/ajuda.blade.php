@extends('layouts.model')
@section('content')
<div class="container py-3" style="max-width:900px">
    <div class="d-flex justify-content-between"><h4><i class="fas fa-question-circle"></i> Ajuda — Cobrança Bancária</h4><a href="{{ route('cobranca.index') }}" class="btn btn-outline-secondary btn-sm">Voltar</a></div>

    <h5 class="mt-3">Como funciona</h5>
    <p>Cada boleto nasce de um <strong>título a receber em aberto</strong> do Financeiro (crédito, com cliente, sem baixa). O título continua sendo o do Financeiro: o boleto só aponta para ele. Cada título tem no máximo um boleto ativo.</p>
    <ol>
        <li><strong>Gerar boleto:</strong> na lista "Títulos a receber sem boleto", escolha a conta, confira o que será enviado ao banco (o sistema avisa o que o banco recusaria) e emita.</li>
        <li><strong>Em processamento:</strong> a emissão vai para uma fila. Em alguns bancos (Inter, e Itaú quando responde "em andamento") o banco só conclui depois; o boleto fica "Em processamento" até a consulta trazer a linha digitável. Isso é normal.</li>
        <li><strong>Indefinido:</strong> se o banco não respondeu, ou deu erro de servidor, o sistema <em>não reenvia às cegas</em>: ele consulta o banco antes. Use "Consultar" ou "Reenviar" (que também consulta primeiro) para não gerar boleto duplicado.</li>
        <li><strong>Registrado:</strong> o boleto existe no banco. Use "2ª via" para ver linha digitável, código de barras e Pix. O PDF do banco só existe no Inter.</li>
        <li><strong>Cancelar</strong> cancela o <em>boleto no banco</em> (ele deixa de poder ser pago). Não baixa o título: o valor continua a receber no Financeiro.</li>
    </ol>

    <h5 class="mt-3">Baixa de recebimento</h5>
    <ul>
        <li><strong>Inter e Bradesco:</strong> o banco avisa por webhook. O aviso só faz o sistema <em>consultar</em> o boleto; a baixa só acontece depois que a consulta confirma o pagamento.</li>
        <li><strong>Itaú:</strong> não há webhook. O sistema consulta de 15 em 15 minutos (comando agendado). Pix aparece no Itaú como "Baixada por ter sido liquidado" e é tratado como pago.</li>
        <li><strong>Caixa:</strong> não há webhook nem lista de pagos. A consulta por título detecta "liquidado", mas não traz valor e data. Por padrão abre uma pendência; a baixa por arquivo de retorno CNAB é a segunda etapa.</li>
        <li>A baixa usa a conta bancária configurada, a data do pagamento e o valor do boleto, igual à baixa da tela Financeiro. A <strong>conciliação</strong> continua no processo normal de Saldo Bancos.</li>
        <li>O botão "Consultar recebimentos" faz a consulta na hora.</li>
    </ul>

    <h5 class="mt-3">Pendências (pagamento que não foi baixado sozinho)</h5>
    <p>Nada é baixado automaticamente quando há dúvida: valor diferente do boleto, pagamento parcial, título já baixado no Financeiro, boleto cancelado mas pago, ou banco sem valor/data do pagamento. O sistema abre uma pendência, no topo da tela. Você confere no banco e então baixa (informando data e valor confirmados) ou descarta.</p>

    <h5 class="mt-3">Contas e bancos (permissão própria)</h5>
    <p>Em "Contas e bancos" ficam as credenciais por empresa e por banco. Segredos, certificados e chaves são gravados cifrados e nunca voltam para a tela. Há o botão "Testar conexão" (só obtém o token, não envia boleto) e a geração da URL do webhook (aparece uma vez).</p>
    <ul>
        <li><strong>Sandbox × Produção:</strong> o servidor bloqueia chamadas à produção até a liberação por quem administra o sistema. Teste sempre no sandbox/homologação.</li>
        <li><strong>Itaú:</strong> a etapa "Validação" apenas simula a emissão (nada é registrado). A emissão real só é liberada à parte.</li>
        <li>Itens que o banco ainda não confirmou (URLs, carteira contratada, formato de autenticação) são campos configuráveis, para não assumir valores.</li>
    </ul>

    <h5 class="mt-3">Histórico</h5>
    <p>Cada boleto tem um histórico de tudo que o sistema trocou com o banco (quem fez, quando, resultado), sem segredos.</p>

    <h5 class="mt-3">Instalação (equipe técnica)</h5>
    <pre class="small bg-light p-2">php artisan migrate                                           # tabelas cobranca_* em cada empresa
php artisan migrate --path=database/migrations/acesso         # itens de menu (banco schmitt_acesso)
QUEUE_CONNECTION=database (ou redis) + php artisan queue:work  # fila de emissão/consulta
php artisan schedule:run  (a cada minuto no cron)              # consulta de recebimentos a cada 15 min</pre>
    <p class="small text-muted">Depois da migration de menu, libere "Cobrança Bancária" e "Cobrança - Contas e Bancos" para os usuários em Menu &gt; Permissões.</p>
</div>
@endsection
