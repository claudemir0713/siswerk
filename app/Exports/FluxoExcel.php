<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;

class FluxoExcel implements FromView
{
    use Exportable;

    private $fluxo;
    private $titulosOutrasNfs;

    public function __construct($fluxo, $titulosOutrasNfs)
    {
        $this->fluxo = $fluxo;
        $this->titulosOutrasNfs = $titulosOutrasNfs;
    }

    public function view(): View
    {
        return view(
            'financeiro.fluxoExcel',
            [
                'resultado' => $this->fluxo,
                'titulosOutrasNfs' => $this->titulosOutrasNfs
            ]
        );
    }
}
