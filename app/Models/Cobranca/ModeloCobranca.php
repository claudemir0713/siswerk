<?php

namespace App\Models\Cobranca;

use App\Support\BaseEmpresa;
use Illuminate\Database\Eloquent\Model;

/** Base dos models da cobranca bancaria: cada empresa (base MySQL) tem as suas tabelas cobranca_*. */
abstract class ModeloCobranca extends Model
{
    protected $guarded = [];

    public function getConnectionName()
    {
        return BaseEmpresa::nome();
    }
}
