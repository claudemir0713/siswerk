<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Login</title>

    <link href="{{ asset('css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/style.css') }}" rel="stylesheet">

</head>
<body>
    <div class="container">
        <div class="row">
            <div class="col-12">
                <h1>Login</h1>
            </div>
        </div>
        <div class="row">
            <div class="col-12">
                <form action="/login" method="post">
                    {{ csrf_field() }}
                    <div class="form-group">
                        Usuário:
                        <input class="form-control" type="text" id="usuario" nome="usuario" required>
                    </div>
                    <div class="form-group">
                        senha:
                        <input class="form-control" type="password" id="senha" nome="senha" required>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary">Login</button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
