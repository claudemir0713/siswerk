<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'Werk') }} | Acesso</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('img/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/schmitt-login.css') }}?v={{ env('VERSAO_CS', time()) }}" rel="stylesheet">
</head>
<body>
<div class="login-page">
    <aside class="login-visual">
        <div class="login-brand"><img src="{{ asset('img/logo-werk-branco.png') }}" alt="Werk Empreendimentos"><small>SISTEMA DE GESTÃO</small></div>
        <div class="login-copy">
            <span class="login-eyebrow">Ambiente corporativo</span>
            <h1>Gestão integrada para decisões mais seguras.</h1>
            <p>Acesse informações financeiras, administrativas e operacionais das empresas do grupo em um único ambiente.</p>
            <div class="login-features"><span>✓ Acesso protegido</span><span>✓ Empresas integradas</span><span>✓ Dados centralizados</span></div>
        </div>
        <div class="login-footer"><span>© {{ date('Y') }} Werk</span><span>Ambiente seguro e monitorado</span></div>
    </aside>
    <main class="login-panel">
        <div class="login-status"><i></i> Ambiente operacional</div>
        <form id="formLogin" class="login-card" method="POST" action="{{ route('login') }}" novalidate>
            @csrf
            <input type="hidden" name="appurl" id="appurl" value="{{ url('/') }}">
            <div class="login-brand login-brand-mobile"><img src="{{ asset('img/logo-werk.png') }}" alt="Werk Empreendimentos"><small>SISTEMA DE GESTÃO</small></div>
            <h2>Bem-vindo</h2>
            <p class="login-subtitle">Informe suas credenciais para acessar o sistema. Você entra na sua primeira empresa liberada e pode trocar depois, pelo topo da tela.</p>
            <div class="login-field">
                <label for="email">E-mail</label>
                <div class="login-input"><span>✉</span><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" placeholder="seu@email.com" autofocus required></div>
            </div>
            <div class="login-field">
                <label for="password">Senha</label>
                <div class="login-input"><span>●</span><input id="password" name="password" type="password" autocomplete="current-password" required><button id="verSenha" type="button" aria-label="Mostrar senha">◉</button></div>
            </div>
            <button id="btnLogin" class="login-submit" type="submit"><span>Entrar no sistema</span></button>
            <div class="login-security">🔒 Seus dados são transmitidos com segurança</div>
        </form>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="{{ asset('js/schmitt-login.js') }}?v={{ env('VERSAO_JS', time()) }}"></script>
@if ($errors->any())<script>window.schmittLoginErrors=@json($errors->all());</script>@endif
</body>
</html>
