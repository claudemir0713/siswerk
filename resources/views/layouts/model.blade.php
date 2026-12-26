<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('img/favicon.png') }}">
    @php
        $version_js = env('VERSAO_JS', time());
        $version_cs = env('VERSAO_CS', time());
        $nomeUsuario = Auth::user()->name;
        $partesNome = preg_split('/\\s+/', trim($nomeUsuario));
        $iniciaisUsuario = strtoupper(substr($partesNome[0] ?? 'U', 0, 1).substr($partesNome[1] ?? '', 0, 1));
    @endphp
    <link href="{{ asset('css/bootstrap-select.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/style.css') }}" rel="stylesheet">
    <link href="{{ asset('css/sweetalert2.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/chosen.css') }}" rel="stylesheet">
    <link href="{{ asset('css/custom.css?v='.$version_cs) }}" rel="stylesheet">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.7.0/css/all.css" integrity="sha384-lZN37f5QGtY3VHgisS14W3ExzMWZxybE1SJSEsQp9S+oqd12jhcu+A56Ebc1zFSJ" crossorigin="anonymous">
    <link href="{{ asset('css/native-scroll.css') }}" rel="stylesheet">
    <link href="{{ asset('css/schmitt-shell.css?v='.$version_cs) }}" rel="stylesheet">
    @stack('styles')
    <!-- SCHMITT_MENU_V4_CSS -->
    <link href="{{ asset('css/schmitt-menu-v4.css?v='.$version_cs) }}" rel="stylesheet">    <!-- SCHMITT_SCROLLBAR_V43 -->
    <link href="{{ asset('css/schmitt-scrollbar-v43.css?v='.$version_cs) }}" rel="stylesheet">
    <!-- SCHMITT_MENU_COMPACTO_V44 -->
    <link href="{{ asset('css/schmitt-menu-compacto-v44.css?v='.$version_cs) }}" rel="stylesheet">
    <!-- SCHMITT_TOPBAR_MODAL_FINANCEIRO_V46_CSS -->
    <link href="{{ asset('css/schmitt-topbar-modal-financeiro-v46.css?v='.$version_cs) }}" rel="stylesheet">
    <!-- SCHMITT_MODAIS_EMPILHAMENTO_V47_CSS -->
    <link href="{{ asset('css/schmitt-modais-empilhamento-v47.css?v='.$version_cs) }}" rel="stylesheet">
    <!-- SCHMITT_MODAL_FINANCEIRO_BAIXO_V48 -->
    <link href="{{ asset('css/schmitt-modal-financeiro-baixo-v48.css?v='.$version_cs) }}" rel="stylesheet">
    <link href="{{ asset('css/schmitt-swal.css?v='.$version_cs) }}" rel="stylesheet">
    <link href="{{ asset('css/schmitt-werk-visual.css?v='.$version_cs.'-4') }}" rel="stylesheet">
</head>
<body class="layout-model schmitt-layout">
<section id="container" class="schmitt-app">
    <input type="hidden" name="appurl" id="appurl" value="{{ url('/') }}">
    <header class="header schmitt-topbar">
        <button type="button" class="schmitt-nav-toggle toggle-nav" aria-label="Recolher ou expandir menu"><i class="fas fa-bars"></i></button>
        <a href="{{ route('home') }}" class="schmitt-brand">
            <span class="schmitt-brand-mark">S</span>
            <span class="schmitt-brand-copy"><strong>Werk</strong><small>SISTEMA DE GESTÃO</small></span>
        </a>
        <div class="schmitt-topbar-spacer"></div>
        @include('layouts.partials.company-switcher')
        <div class="schmitt-user dropdown">
            <button type="button" class="schmitt-user-trigger dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <span class="schmitt-avatar">{{ $iniciaisUsuario }}</span>
                <span class="schmitt-user-copy"><small>Usuário conectado</small><strong>{{ $nomeUsuario }}</strong></span>
                <i class="fas fa-chevron-down"></i>
            </button>
            <div class="dropdown-menu dropdown-menu-right schmitt-user-menu">
                <button type="button" class="dropdown-item" data-toggle="modal" data-target="#ModalSenha" data-backdrop="static" data-keyboard="false"><i class="fas fa-key"></i> Trocar senha</button>
                <a class="dropdown-item" href="{{ route('logout') }}" onclick="event.preventDefault();document.getElementById('logout-form').submit();"><i class="fas fa-door-open"></i> Sair</a>
                <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display:none;">@csrf</form>
            </div>
        </div>
    </header>
    <div class="schmitt-body">
        <aside class="schmitt-sidebar" id="schmittSidebar">
            <div class="schmitt-menu-scroll">{!! $menu !!}</div>
        </aside>
        <div class="schmitt-overlay" id="schmittOverlay"></div>
        <main id="main-content" class="schmitt-main hover_content">
            <section class="wrapper schmitt-wrapper" id="wrapper">
                <div id="wrapper-col-12" class="col-lg-12 schmitt-content-column">@yield('content')</div>
            </section>
        </main>
    </div>
</section>
@include('layouts.modalSenha')
<script src="{{ asset('js/jquery.min.js') }}"></script>
<script src="{{ asset('js/popper.min.js') }}"></script>
<script src="{{ asset('js/bootstrap4_5_0.min.js') }}"></script>
<script src="{{ asset('js/chosen.jquery.min.js') }}"></script>
<script src="{{ asset('js/chosen-busca-multipla.js') }}?v=1"></script>
<script src="{{ asset('js/jquery.scrollTo.min.js') }}"></script>
<script src="{{ asset('js/jquery.nicescroll.js') }}"></script>
<script src="{{ asset('js/bootstrap-select.min.js') }}"></script>
<script src="{{ asset('js/scripts.js?v='.$version_js) }}"></script>
<script src="{{ asset('js/sweetalert2.all.min.js') }}"></script>
<script src="{{ asset('js/schmitt-swal.js?v='.$version_js) }}"></script>
<script src="{{ asset('js/functions.js?v='.$version_js) }}"></script>
<script src="{{ asset('js/custom.js?v='.$version_js) }}"></script>
<script src="{{ asset('js/schmitt-enter-tab.js?v='.$version_js) }}"></script>
<script src="{{ asset('js/schmitt-salvando.js?v='.$version_js.'-'.@filemtime(public_path('js/schmitt-salvando.js'))) }}"></script>
<script src="{{ asset('ckeditor/ckeditor.js') }}"></script>
<script src="{{ asset('ckeditor/sample.js') }}"></script>
<script src="{{ asset('js/native-scroll.js') }}"></script>
<script src="{{ asset('js/schmitt-shell.js?v='.$version_js) }}"></script>
<script src="{{ asset('js/schmitt-company.js?v='.$version_js) }}"></script>
@stack('scripts')
<link href="{{ asset('css/solicitacao-compra-fluxo-individual.css?v='.$version_cs.'-v4') }}" rel="stylesheet">
<script src="{{ asset('js/projeto/solicitacao-compra-nota-manual.js?v='.$version_js.'-v5') }}"></script>
<script src="{{ asset('js/projeto/solicitacao-compra-fluxo-individual.js?v='.$version_js.'-v9') }}"></script>
    <!-- SCHMITT_MENU_V4_JS -->
    <script src="{{ asset('js/schmitt-menu-v4.js?v='.$version_js) }}"></script>    <!-- SCHMITT_TOPBAR_MODAL_FINANCEIRO_V46_JS -->
    <script src="{{ asset('js/schmitt-topbar-modal-financeiro-v46.js?v='.$version_js.'-'.@filemtime(public_path('js/schmitt-topbar-modal-financeiro-v46.js'))) }}"></script>
    <!-- SCHMITT_MODAIS_EMPILHAMENTO_V47_JS -->
    <script src="{{ asset('js/schmitt-modais-empilhamento-v47.js?v='.$version_js.'-'.@filemtime(public_path('js/schmitt-modais-empilhamento-v47.js'))) }}"></script>
</body>
</html>
