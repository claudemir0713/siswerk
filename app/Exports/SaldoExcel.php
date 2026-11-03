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

class SaldoExcel implements FromView
{
    use Exportable;
    private $fluxo;
    private $saldoInicial;
    private $saldoInicialAc;
    private $movAcC;
    private $movAcD;
    private $saldoRel;
    private $banco;
    private $dateForm;

    public function __construct($fluxo,$saldoInicial,$saldoInicialAc,$movAcC,$movAcD,$saldoRel,$banco,$dateForm)
    {
        $this->fluxo = $fluxo;
        $this->saldoInicial = $saldoInicial;
        $this->saldoInicialAc = $saldoInicialAc;
        $this->movAcC = $movAcC;
        $this->movAcD = $movAcD;
        $this->saldoRel = $saldoRel;
        $this->banco = $banco;
        $this->dateForm = $dateForm;
    }

    public function view(): View
    {
        $fluxo          = $this->fluxo;
        $saldoInicial   = $this->saldoInicial;
        $saldoInicialAc = $this->saldoInicialAc;
        $movAcC         = $this->movAcC;
        $movAcD         = $this->movAcD;
        $saldoRel       = $this->saldoRel;
        $banco          = $this->banco;
        $dateForm       = $this->dateForm;


        return view('financeiro.saldoExcel', compact('fluxo','saldoInicial','saldoInicialAc','movAcC','movAcD','saldoRel','banco','dateForm'));
    }
}
