<?php

namespace App\Services\Nfeabi;

/**
 * A SEFAZ não recebeu a mensagem: o servidor recusou antes de processar (HTTP 503 do Apache da SEFAZ) ou a conexão nem
 * abriu (endereço, rede, TLS). Diferente de queda no meio do envio ou de tempo esgotado, aqui é CERTO que nada chegou:
 * a nota pode voltar a rascunho e o evento pode ser apagado, sem risco de duplicidade.
 */
class NfeAbiForaDoAr extends \RuntimeException
{
}
