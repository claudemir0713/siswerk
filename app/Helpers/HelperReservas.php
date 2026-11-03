<?php
namespace App\Helpers;
use App\Models\reservas;

class HelperReservas{
    public static function editReserva($id_reserva,$vlrTotalNf,$vlrPermuta,$cubs)
    {
        $reserva = reservas::find($id_reserva);
        $reserva->vl_negociado = $vlrTotalNf;
        $reserva->vlrPermuta = $vlrPermuta;
        $reserva->cubs = $cubs;
        $reserva->save();
    }

}

