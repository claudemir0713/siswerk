@extends('layouts.model')

@section('content')
<style>
    .usuario-page{padding:28px 22px 45px}.usuario-wrap{max-width:960px;margin:0 auto}.usuario-breadcrumb{font-size:13px;color:#83909a;margin-bottom:14px}.usuario-card{background:#fff;border:1px solid #e1e5e8;border-radius:8px;box-shadow:0 8px 24px rgba(25,42,55,.10);overflow:hidden}.usuario-head{display:flex;justify-content:space-between;align-items:center;padding:23px 27px;border-bottom:1px solid #e8ebee;background:#fcfcfc}.usuario-head h3{margin:0 0 5px;font-size:25px;font-weight:400;color:#37434c}.usuario-head p{margin:0;color:#77838d;font-size:14px}.usuario-badge{padding:8px 13px;border-radius:18px;background:#12b9b2;color:#fff;font-size:12px;font-weight:700}.usuario-body{padding:27px}.usuario-info{display:flex;gap:12px;padding:15px 17px;margin-bottom:24px;border:1px solid #cbe8e8;border-left:4px solid #12b9b2;border-radius:5px;background:#f1fbfb;color:#385b5c;font-size:14px;line-height:1.45}.usuario-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}.usuario-field{margin-bottom:20px}.usuario-field label,.usuario-bases-title{display:block;margin-bottom:7px;color:#46535d;font-size:14px;font-weight:600}.usuario-input{width:100%;height:45px;padding:0 13px;border:1px solid #ccd3d8;border-radius:5px;background:#fff;font-size:15px;transition:.2s}.usuario-input:focus{outline:none;border-color:#12b9b2;box-shadow:0 0 0 3px rgba(18,185,178,.14)}.usuario-password{display:flex;align-items:center;justify-content:space-between;height:45px;padding:0 13px;border:1px solid #d6dce0;border-radius:5px;background:#f7f8f9}.usuario-password strong{font-family:Consolas,monospace;color:#29343c}.usuario-copy{border:0;background:transparent;color:#0b8f8a;font-weight:700;cursor:pointer}.usuario-help{margin-top:6px;color:#7c8790;font-size:12px}.usuario-bases{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;padding:15px;border:1px solid #d9dee2;border-radius:6px;background:#fafbfc}.usuario-base{display:flex;align-items:center;gap:10px;margin:0;padding:13px;border:1px solid #dce1e4;border-radius:6px;background:#fff;cursor:pointer;transition:.2s}.usuario-base:hover{border-color:#12b9b2}.usuario-base input{width:17px;height:17px;accent-color:#12b9b2}.usuario-base-nome{display:block;color:#3c4851;font-size:14px;font-weight:700}.usuario-base-id{display:block;margin-top:2px;color:#879199;font-size:11px}.usuario-warning{margin-top:18px;padding:12px 14px;border:1px solid #ecd98c;border-radius:5px;background:#fff8d8;color:#675719;font-size:13px}.usuario-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:25px;padding-top:20px;border-top:1px solid #edf0f2}.usuario-actions .btn{padding:10px 18px}.invalid-feedback{display:block}.usuario-base-error{margin-top:7px;color:#dc3545;font-size:13px}@media(max-width:700px){.usuario-grid,.usuario-bases{grid-template-columns:1fr}.usuario-head{align-items:flex-start;gap:12px}.usuario-page{padding:18px 12px}}
</style>

<div class="usuario-page">
    <div class="usuario-wrap">
        <div class="usuario-breadcrumb">Início / Usuários / Novo usuário</div>

        <div class="usuario-card">
            <div class="usuario-head">
                <div>
                    <h3>Cadastro de usuário</h3>
                    <p>Crie o usuário e defina as bases disponíveis para acesso.</p>
                </div>
                <span class="usuario-badge">Acesso protegido</span>
            </div>

            <div class="usuario-body">
                @if(session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif

                <div class="usuario-info">
                    <span>ⓘ</span>
                    <span>O usuário será criado com a senha inicial <strong>schmmit@123</strong>. Apenas as bases selecionadas serão vinculadas. Os menus continuarão bloqueados até a liberação administrativa.</span>
                </div>

                <form method="POST" action="{{ route('usuario.store') }}" autocomplete="off">
                    @csrf

                    <div class="usuario-grid">
                        <div class="usuario-field">
                            <label for="name">Nome completo</label>
                            <input type="text" id="name" name="name" value="{{ old('name') }}" class="usuario-input @error('name') is-invalid @enderror" maxlength="255" required autofocus>
                            @error('name')<span class="invalid-feedback"><strong>{{ $message }}</strong></span>@enderror
                        </div>

                        <div class="usuario-field">
                            <label for="email">E-mail</label>
                            <input type="email" id="email" name="email" value="{{ old('email') }}" class="usuario-input @error('email') is-invalid @enderror" maxlength="255" required autocomplete="off">
                            @error('email')<span class="invalid-feedback"><strong>{{ $message }}</strong></span>@enderror
                        </div>
                    </div>

                    <div class="usuario-field">
                        <label>Senha inicial</label>
                        <div class="usuario-password">
                            <strong id="senhaInicial">schmmit@123</strong>
                            <button type="button" class="usuario-copy" id="copiarSenha">Copiar senha</button>
                        </div>
                        <div class="usuario-help">Oriente o usuário a alterar a senha depois do primeiro acesso.</div>
                    </div>

                    <div class="usuario-bases-title">Bases permitidas</div>
                    <div class="usuario-bases">
                        @foreach($bases as $base)
                            <label class="usuario-base" for="base_{{ $base->id }}">
                                <input type="checkbox" id="base_{{ $base->id }}" name="bases[]" value="{{ $base->id }}" {{ in_array((string)$base->id, old('bases', [])) ? 'checked' : '' }}>
                                <span>
                                    <span class="usuario-base-nome">{{ strtoupper($base->base) }}</span>
                                    <span class="usuario-base-id">Base #{{ $base->id }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('bases')<div class="usuario-base-error"><strong>{{ $message }}</strong></div>@enderror
                    @error('bases.*')<div class="usuario-base-error"><strong>{{ $message }}</strong></div>@enderror

                    <div class="usuario-warning"><strong>Importante:</strong> selecionar uma base permite o login nessa base, mas não libera menus automaticamente.</div>

                    <div class="usuario-actions">
                        <a href="{{ route('home') }}" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-info">Cadastrar usuário</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function(){
    var botao = document.getElementById('copiarSenha');
    if(botao){
        botao.addEventListener('click', function(){
            var senha = document.getElementById('senhaInicial').textContent;
            if(navigator.clipboard){
                navigator.clipboard.writeText(senha).then(function(){
                    botao.textContent = 'Copiada!';
                    setTimeout(function(){ botao.textContent = 'Copiar senha'; }, 1800);
                });
            }
        });
    }
});
</script>
@endsection
