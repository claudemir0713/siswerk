<!DOCTYPE html>
<html lang="pt">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <link rel="shortcut icon" href=" {{ asset('img/LOGO_02.png') }} ">
        <!-- CSRF Token -->
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name') }}</title>

        <link href="{{ asset('css/bootstrap-select.min.css') }}" rel="stylesheet">
        <link href="{{ asset('css/custom.css') }}" rel="stylesheet">

        <!--external css-->
        <link href="{{ asset('css/bootstrap.min.css') }}" rel="stylesheet">
        <link href="{{ asset('css/style.css') }}" rel="stylesheet">
        <link href="{{ asset('css/sweetalert2.min.css') }}" rel="stylesheet">

        <script src="https://kit.fontawesome.com/a076d05399.js"></script>
        <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.7.0/css/all.css" integrity="sha384-lZN37f5QGtY3VHgisS14W3ExzMWZxybE1SJSEsQp9S+oqd12jhcu+A56Ebc1zFSJ" crossorigin="anonymous">

        <script src="{{ asset('js/jquery.min.js')}}"></script>
        <script src="{{ asset('js/popper.min.js')}}"></script>
        <script src="{{ asset('js/bootstrap4_5_0.min.js') }}"></script>


        <!-- javascripts -->
        <script src="{{ asset('js/bootstrap-select.min.js') }}"></script>
        <script src="{{ asset('js/scripts.js') }}"></script>

        <!-- nice scroll -->
        <script src="{{ asset('js/jquery.scrollTo.min.js') }}"></script>
        <script src="{{ asset('js/jquery.nicescroll.js') }}" type="text/javascript"></script>

        <script src="{{ asset('js/sweetalert2.all.min.js') }}" type="text/javascript"></script>

        <script src="{{ asset('js/functions.js') }}" type="text/javascript"></script>
        <script src="{{ asset('js/custom.js') }}" type="text/javascript"></script>

        <script src="{{ asset('ckeditor/ckeditor.js') }}" type="text/javascript"></script>
        <script src="{{ asset('ckeditor/sample.js') }}" type="text/javascript"></script>

        <!-- Chosen -->
        <script src="{{ asset('js/chosen.jquery.min.js') }}" type="text/javascript"></script>
        <link href="{{ asset('css/chosen.css') }}" rel="stylesheet">

    </head>

    <body>
        <!-- container section start -->
        <section id="container" class="">
            <input type="hidden" name="appurl" id="appurl" value="{{ url('/') }}" >

            <header class="header dark-bg">
                <div class="toggle-nav">
                <div class="icon-reorder tooltips" data-original-title="Toggle Navigation" data-placement="bottom"><i class="icon_menu"></i></div>
                </div>

                <!--logo start-->

                <a href="#" class="logo"><img src=" {{asset('img/logo.png')}} " height="40"> &nbsp; &nbsp;<span style="color: #07a29a">{{ '' }}</span></a>
                <!--logo end-->


                <div class="top-nav notification-row">
                <!-- notificatoin dropdown start-->
                <ul class="nav pull-right top-menu">
                    <li class="dropdown">
                    <a data-toggle="dropdown" class="dropdown-toggle" href="#">
                                    <span class="profile-ava">
                                        <i class="fas fa-user"></i>
                                    </span>
                                    <span class="username"> {{ Auth::user()->usuario }} </span>
                                    <b class="caret"></b>
                                </a>
                    <ul class="dropdown-menu extended logout">
                        <div class="log-arrow-up"></div>
                        <li>
                            <a class="dropdown-item" href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                                <i class="fas fa-door-open"> Sair</i>
                            </a>
                            <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display: none;">
                                @csrf
                            </form>
                        </li>
                    </ul>
                    </li>
                    <!-- user login dropdown end -->
                </ul>
                <!-- notificatoin dropdown end-->
                </div>
            </header>
            <!--header end-->

            <!--sidebar start-->
            <aside>
                <div id="sidebar" class="nav-collapse ">
                <!-- sidebar menu start-->
                <ul class="sidebar-menu">
                    <li class="active">
                        <a class="" href="{{ route('inicio')  }}">
                            <i class="fas fa-tachometer-alt"></i>
                            <span>Dashboard</span>

                        </a>
                    </li>
                    <li class="sub-menu">
                        <a href="javascript:;" class="">
                            <i class="fa fa-angle-double-down"></i>
                            <span>Cadastros</span>
                            <span class="menu-arrow arrow_carrot-right"></span>
                        </a>
                        <ul class="sub">
                            <li>
                                <a class="" href="{{ route('prod.listAll')  }}">
                                    <i class="fa fa-bars"></i>
                                    <span>Produto</span>
                                </a>
                            </li>
                            <li>
                                <a class="" href="{{ route('clientes.listAll')  }}">
                                    <i class="fa fa-user"></i>
                                    <span>Clientes</span>
                                </a>
                            </li>
                            <li>
                                <a class="" href="{{ route('ca.listAll')  }}">
                                    <i class="fa fa-hotel"></i>
                                    <span>Empreendimentos</span>
                                </a>
                            </li>
                            <li>
                                <a class="" href="{{ route('projetos.listAll')  }}">
                                    <i class="fa fa-pencil-ruler"></i>
                                    <span>Unidades</span>
                                </a>
                            </li>
                            <li>
                                <a class="" href="{{ route('cub.listAll')  }}">
                                    <i class="fa fa-dollar-sign"></i>
                                    <span>Cub</span>
                                </a>
                            <li>
                                <a class="" href="{{ route('servico.listAll')  }}">
                                    <i class="fa fa-hard-hat"></i>
                                    <span>Serviço</span>
                                </a>
                            </li>
                            <li>
                                <a class="" href="{{ route('projetos.listServicosObras')  }}">
                                    <i class="fa fa-edit"></i>
                                    <span>Serviços Obras</span>
                                </a>
                            </li>
                            <li>
                                <a class="" href="{{ route('projetos.diario')  }}">
                                    <i class="fa fa-edit"></i>
                                    <span>Diário</span>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <li class="sub-menu">
                        <a href="javascript:;" class="">
                            <i class="fa fa-angle-double-down"></i>
                            <span>Movimento</span>
                            <span class="menu-arrow arrow_carrot-right"></span>
                        </a>
                        <ul class="sub">
                            <li>
                                <a class="" href="{{ route('nfc.listAll')  }}">
                                    <i class="fa fa-shopping-cart"></i>
                                    <span>Notas de Compra</span>
                                </a>
                            </li>
                            <li>
                                <a class="" href="{{ route('nfc.listAllNfcItem')  }}">
                                    <i class="fa fa-shopping-cart"></i>
                                    <span>Consulta Compras</span>
                                </a>
                            </li>
                            <li>
                                <a class="" href="{{ route('requisicao.listAll')  }}">
                                    <i class="fa fa-cogs"></i>
                                    <span>Requisição</span>
                                </a>
                            </li>

                        </ul>
                    </li>
                    <li class="sub-menu">
                        <a href="javascript:;" class="">
                            <i class="fa fa-angle-double-down"></i>
                            <span>Financeiro</span>
                            <span class="menu-arrow arrow_carrot-right"></span>
                        </a>
                        <ul class="sub">
                            <li>
                                <a class="" href="{{ route('financeiro.vinculaFinanceiro')  }}">
                                    <i class="fa fa-dollar"></i>
                                    <span>Vincula Financeiro</span>
                                </a>
                            </li>
                            <li>
                                <a class="" href="{{ route('financeiro.baixaCaConta')  }}">
                                    <i class="fa fa-dollar"></i>
                                    <span>Baixas Ca/Conta</span>
                                </a>
                            </li>
                            <li>
                                <a class="" href="{{ route('financeiro.listBaixaContabilidade')  }}">
                                    <i class="fa fa-dollar"></i>
                                    <span>Baixas Contabilidade</span>
                                </a>
                            </li>
                        </ul>
                    </li>
                </ul>
                <!-- sidebar menu end-->
                </div>
            </aside>
            <!--sidebar end-->
        </section>
        <section id="main-content">
            <section class="wrapper">
                <div class="col-lg-12">
                    @yield('content')
            </section>
        </section>


    </body>

</html>

<script>
    function number_format(number, decimals, dec_point, thousands_sep) {
        number = number.toFixed(decimals);

        var nstr = number.toString()
        nstr += '';
        x = nstr.split('.')
        x1 = x[0]
        x2 = x.length > 1 ? dec_point + x[1] : ''
        var rgx = /(\d+)(\d{3})/

        while (rgx.test(x1))
            x1 = x1.replace(rgx, '$1' + thousands_sep + '$2')

        return x1 + x2
    }
</script>

