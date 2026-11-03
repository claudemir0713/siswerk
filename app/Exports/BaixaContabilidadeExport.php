<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithMapping;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\{
    Exportable,
    FromView,
    WithTitle
};

class BaixaContabilidadeExport implements FromView
{
    use Exportable;
    private $resultado;

    public function __construct($resultado)
    {
        $this->resultado = $resultado;
    }

    public function view(): View
    {
        return view('financeiro.baixaContabilidade', ['resultado' => $this->resultado]);
    }
}
