@extends('layouts.model')
@section('content')
    <hr>
    <form action="{{ route('uploadDoc') }}" method="post" enctype="multipart/form-data">
        @csrf
        <div class="row">
            <div class="form-group col-md-4">
                Arquivo:<br>
                <div class="input-group mb-3">
                    <div class="">
                        <input type="file" class="custom-file-input" name="arquivo" id="arquivo" aria-describedby="">
                        <label class="custom-file-label" for="validatedCustomFile">Selecione....</label>
                    </div>
                </div>
            </div>

            <div class="form-group col-md-4">
                <br>
                <button type="submit" class="btn btn-primary">Enviar arquivo</button>
            </div>
        </div>
    </form><hr>

@endsection
