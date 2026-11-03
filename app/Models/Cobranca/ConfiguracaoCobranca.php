<?php

namespace App\Models\Cobranca;

/**
 * Conta de cobranca de um banco. `credenciais` (client_id/secret, certificados, chaves, hash) fica cifrado (Crypt)
 * e NUNCA sai para o navegador nem para o log: use ConfiguracaoService::publica().
 */
class ConfiguracaoCobranca extends ModeloCobranca
{
    protected $table = 'cobranca_configuracoes';

    protected $hidden = ['credenciais', 'webhook_token_hash'];

    protected $casts = ['credenciais' => 'encrypted:array', 'ativo' => 'boolean', 'baixa_automatica' => 'boolean', 'consulta_agendada' => 'boolean', 'webhook_ativo' => 'boolean', 'opcoes' => 'array'];

    public function cred(string $chave, mixed $padrao = null): mixed
    {
        return ((array) $this->credenciais)[$chave] ?? $padrao;
    }

    public function opcao(string $chave, mixed $padrao = null): mixed
    {
        return ((array) $this->opcoes)[$chave] ?? $padrao;
    }
}
