<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'Grupo D. Schmitt') }} | Acesso</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/schmitt-login.css') }}?v={{ env('VERSAO_CS', time()) }}" rel="stylesheet">
</head>
<body>
<div class="login-page">
    <aside class="login-visual">
        <div class="login-brand"><span class="login-brand-mark">S</span><span>Grupo D. Schmitt<small>SISTEMA DE GESTÃO</small></span></div>
        <div class="login-copy">
            <span class="login-eyebrow">Ambiente corporativo</span>
            <h1>Gestão integrada para decisões mais seguras.</h1>
            <p>Acesse informações financeiras, administrativas e operacionais das empresas do grupo em um único ambiente.</p>
            <div class="login-features"><span>✓ Acesso protegido</span><span>✓ Empresas integradas</span><span>✓ Dados centralizados</span></div>
        </div>
        <div class="login-footer"><span>© {{ date('Y') }} Grupo D. Schmitt</span><span>Ambiente seguro e monitorado</span></div>
    </aside>
    <main class="login-panel">
        <div class="login-status"><i></i> Ambiente operacional</div>
        <form id="formLogin" class="login-card" method="POST" action="{{ route('login') }}" novalidate>
            @csrf
            <input type="hidden" name="appurl" id="appurl" value="{{ url('/') }}">
            <div class="login-brand login-brand-mobile"><span class="login-brand-mark">S</span><span>Grupo D. Schmitt<small>SISTEMA DE GESTÃO</small></span></div>
            <h2>Bem-vindo</h2>
            <p class="login-subtitle">Informe suas credenciais e selecione a empresa para acessar o sistema.</p>
            <div class="login-field">
                <label for="email">E-mail</label>
                <div class="login-input"><span>✉</span><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" placeholder="seu.email@dschmitt.com.br" autofocus required></div>
            </div>
            <div class="login-field">
                <label for="base">Empresa</label>
                <div class="login-input login-select"><span>▦</span><select id="base" name="base" required><option value="">Selecione a empresa</option>@foreach ($bases as $item)<option value="{{ $item->base }}" @if(old('base') === $item->base) selected @endif>{{ $item->nome }}</option>@endforeach</select></div>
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
