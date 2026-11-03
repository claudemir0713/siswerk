<?php

namespace App\Services\Cobranca;

use App\Models\Cobranca\ConfiguracaoCobranca;

/**
 * Cadastro das contas de cobranca (uma ou mais por banco, em cada empresa). Segredos so entram (campo em branco = mantem o
 * que existe) e nunca saem: a tela recebe apenas publica(), com a lista do que esta definido.
 */
class ConfiguracaoService
{
    public function __construct(private FabricaProvedores $fabrica, private EventoService $eventos, private Normalizador $n)
    {
    }

    /** Colunas comuns a todos os bancos (alem das que o adaptador declara). */
    private const COMUNS = ['apelido', 'banco_cod', 'multa_percentual', 'juros_percentual', 'baixa_automatica', 'consulta_agendada', 'ativo'];

    public function lista(): array
    {
        return ConfiguracaoCobranca::orderBy('provedor')->orderBy('id')->get()->map(fn ($c) => $this->publica($c))->all();
    }

    /** O que vai para a tela: sem nenhum segredo. */
    public function publica(ConfiguracaoCobranca $c): array
    {
        $p = $this->fabrica->daConfig($c);
        $cred = array_keys(array_filter((array) $c->credenciais, fn ($v) => $v !== null && $v !== ''));
        $validade = null;
        if ($pem = $c->cred('certificado_pem')) {
            $validade = ArquivosTls::validade((string) $pem);
        }

        return $c->toArray() + [
            'rotulo' => $p->rotulo(),
            'faltando' => $p->faltando($c),
            'credenciais_definidas' => $cred,
            'opcoes' => (array) $c->opcoes,
            'certificado_valido_ate' => $validade?->format('d/m/Y'),
            'certificado_vence_em_dias' => $validade ? (int) floor(($validade->getTimestamp() - time()) / 86400) : null,
        ];
    }

    /**
     * @param  array  $in  campos do formulario (nomes do adaptador + comuns)
     *
     * @throws CobrancaException
     */
    public function salvar(string $provedor, array $in, ?int $id = null): ConfiguracaoCobranca
    {
        $p = $this->fabrica->para($provedor);
        $c = $id ? ConfiguracaoCobranca::findOrFail($id) : new ConfiguracaoCobranca(['provedor' => $provedor, 'ambiente' => 'sandbox']);
        if ($id && $c->provedor !== $provedor) {
            throw new CobrancaException('O banco de uma conta existente não pode ser trocado.');
        }

        $cred = (array) $c->credenciais;
        $opcoes = (array) $c->opcoes;
        foreach ($p->campos() as $campo) {
            $nome = $campo['nome'];
            $tem = array_key_exists($nome, $in);
            if (! $tem && $campo['tipo'] !== 'bool') {
                continue;
            }
            $valor = $in[$nome] ?? null;
            switch ($campo['grupo']) {
                case 'coluna':
                    if ($nome === 'ambiente') {
                        $valor = $valor === 'producao' ? 'producao' : 'sandbox';
                    } elseif (in_array($nome, ['cnpj_beneficiario', 'agencia', 'conta', 'codigo_beneficiario'], true)) {
                        $valor = $this->n->digitos((string) $valor);
                    }
                    $c->{$nome} = $valor === '' ? null : $valor;
                    break;
                case 'cred':
                    if ($valor !== null && trim((string) $valor) !== '') {   // em branco = mantem
                        $cred[$nome] = $campo['tipo'] === 'arquivo' ? $this->validarPem($nome, (string) $valor, (string) ($in['senha_chave'] ?? ($cred['senha_chave'] ?? ''))) : trim((string) $valor);
                    }
                    break;
                case 'opcao':
                    $opcoes[$nome] = $campo['tipo'] === 'bool' ? filter_var($valor, FILTER_VALIDATE_BOOLEAN) : trim((string) $valor);
                    break;
            }
        }
        foreach (self::COMUNS as $k) {
            if (! array_key_exists($k, $in)) {
                continue;
            }
            $c->{$k} = in_array($k, ['baixa_automatica', 'consulta_agendada', 'ativo'], true) ? filter_var($in[$k], FILTER_VALIDATE_BOOLEAN)
                : (($in[$k] === '' || $in[$k] === null) ? (str_ends_with($k, 'percentual') ? 0 : null) : $in[$k]);
        }
        if (! empty($in['remover_credenciais']) && is_array($in['remover_credenciais'])) {
            foreach ($in['remover_credenciais'] as $k) {
                unset($cred[$k]);
            }
        }
        $c->credenciais = $cred;
        $c->opcoes = $opcoes;
        $c->user_id = auth()->id();
        $c->provedor = $provedor;
        if ($c->ativo && ($f = $p->faltando($c))) {
            throw new CobrancaException('Não é possível ativar a conta. Falta: '.implode('; ', $f).'.');
        }
        $c->save();
        $this->eventos->registrar(['config_id' => $c->id, 'provedor' => $provedor, 'operacao' => 'config', 'mensagem' => ($id ? 'Conta alterada' : 'Conta criada').' ('.$c->ambiente.', '.($c->ativo ? 'ativa' : 'inativa').').',
            'requisicao' => ['campos' => array_keys($in)]]);

        return $c;
    }

    private function validarPem(string $nome, string $pem, string $senha): string
    {
        $pem = trim(str_replace("\r\n", "\n", $pem))."\n";
        if (! str_contains($pem, '-----BEGIN')) {
            throw new CobrancaException('O conteúdo enviado em "'.$nome.'" não é um arquivo PEM (texto começando por -----BEGIN).');
        }
        if (str_contains($nome, 'chave')) {
            if (! @openssl_pkey_get_private($pem, $senha)) {
                throw new CobrancaException('Não foi possível ler a chave privada de "'.$nome.'" (formato inválido ou senha incorreta).');
            }
        } elseif ($nome === 'certificado_pem' && ! @openssl_x509_read($pem)) {
            throw new CobrancaException('O certificado enviado não é válido.');
        }

        return $pem;
    }

    /**
     * Gera (ou troca) o token do webhook. O texto devolvido aparece UMA vez; so o hash fica guardado.
     * Formato: {base}.{id da conta}.{segredo}. A base vai no token porque o webhook chega sem sessao.
     */
    public function gerarWebhook(ConfiguracaoCobranca $c): string
    {
        $segredo = bin2hex(random_bytes(20));
        $c->webhook_token_hash = hash('sha256', $segredo);
        $c->webhook_ativo = true;
        $c->save();
        $this->eventos->registrar(['config_id' => $c->id, 'provedor' => $c->provedor, 'operacao' => 'config', 'mensagem' => 'Token do webhook gerado.']);

        return $c->getConnectionName().'.'.$c->id.'.'.$segredo;
    }

    public function segredoConfere(ConfiguracaoCobranca $c, string $segredo): bool
    {
        return $c->webhook_ativo && $c->webhook_token_hash && hash_equals((string) $c->webhook_token_hash, hash('sha256', $segredo));
    }
}
