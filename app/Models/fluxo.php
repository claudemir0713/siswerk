<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class fluxo extends Model
{
    use HasFactory;
    public $timestamps      = false;
    protected $primaryKey   = 'N';
    protected $table        = 'fluxo';

    protected $fillable=[
        'N'
        , 'NF'
        , 'Dpl'
        , 'Fornecedor'
        , 'Desp'
        , 'Valor'
        , 'DataCom'
        , 'DataVenc'
        , 'DataPagto'
        , 'ValorPagto'
        , 'CodCa'
        , 'Obs'
        , 'Lanc'
        , 'CodBanco'
        , 'Cedente'
        , 'CPFCedente'
        , 'VenctoCh'
        , 'BaixaCh'
        , 'DestinoCh'
        , 'Tipo'
        , 'PrazoAcumP'
        , 'PrazoAcumR'
        , 'CodBancoMov'
        , 'CodSerie'
        , 'Doc'
        , 'DataConc'
        , 'DataOrigFluxo'
        , 'DataVencBaixa'
        , 'ValorVenc'
        , 'Saldo'
        , 'NPro'
        , 'Boleto'
        , 'Imprimir'
        , 'ValMoeda'
        , 'id_nfc'
        , 'id_reserva'
        , 'nr_fatura'
    ];

    public function getConnectionName()
    {
        // Se não houver sessão (ex.: jobs/CLI), use a default
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

}
