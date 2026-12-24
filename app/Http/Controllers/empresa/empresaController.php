<?php

namespace App\Http\Controllers\empresa;

use App\Http\Controllers\Controller;
use App\Models\empresa;
use App\Services\Financeiro\FinanceiroEscopo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Dados da empresa (registro unico da tabela empresa da base ativa): usados nos documentos em PDF,
 * nas autorizacoes e nos relatorios. A tela exige o item "Dados da empresa" liberado em Menu Usuario.
 */
class empresaController extends Controller
{
    const ROTA_MENU = 'empresa.edit';
    const LOGO_EXTENSOES = ['png', 'jpg', 'jpeg'];

    public function edit()
    {
        FinanceiroEscopo::autorizar(self::ROTA_MENU);
        $empresa = empresa::first() ?: new empresa();
        $logoOk = $this->logoExiste($empresa->logo);
        return view('empresa.edit', compact('empresa', 'logoOk'));
    }

    public function update(Request $request)
    {
        FinanceiroEscopo::autorizar(self::ROTA_MENU);

        $validator = Validator::make($request->all(), [
            'razao'               => 'required|string|max:255',
            'fantasia'            => 'nullable|string|max:255',
            'cnpj'                => 'nullable|string|max:20',
            'insc_est'            => 'nullable|string|max:20',
            'cep'                 => 'nullable|string|max:15',
            'endereco'            => 'nullable|string|max:255',
            'bairro'              => 'nullable|string|max:50',
            'numero'              => 'nullable|string|max:20',
            'complemento'         => 'nullable|string|max:60',
            'cod_municipio_ibge'  => 'nullable|digits:7',
            'cidade'              => 'nullable|string|max:100',
            'uf'                  => 'nullable|string|size:2',
            'pais'                => 'nullable|string|max:50',
            'telefone'            => 'nullable|string|max:100',
            'email'               => 'nullable|string|max:255',
            'representante_legal' => 'nullable|string|max:255',
            'logo'                => 'nullable|file|max:2048|mimes:png,jpg,jpeg',
        ], [
            'razao.required' => 'Informe a razão social.',
            'razao.max'      => 'A razão social deve ter no máximo 255 caracteres.',
            'cnpj.max'       => 'O CNPJ deve ter no máximo 20 caracteres.',
            'insc_est.max'   => 'A inscrição estadual deve ter no máximo 20 caracteres.',
            'cod_municipio_ibge.digits' => 'O código IBGE do município tem 7 números.',
            'uf.size'        => 'A UF deve ter 2 letras.',
            'logo.max'       => 'A logo deve ter no máximo 2 MB.',
            'logo.mimes'     => 'A logo deve ser PNG ou JPG.',
            'logo.uploaded'  => 'Falha no envio da logo. Verifique o tamanho e tente novamente.',
        ]);
        if ($validator->fails()) {
            return $this->aviso($validator->errors()->first());
        }

        $email = trim((string) $request->email);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->aviso('E-mail inválido.');
        }

        $arquivo = $request->file('logo');
        if ($arquivo && !in_array(strtolower($arquivo->getClientOriginalExtension()), self::LOGO_EXTENSOES, true)) {
            return $this->aviso('A logo deve ser PNG ou JPG.');
        }

        $empresa = empresa::first() ?: new empresa();
        $logoAntiga = $empresa->logo;
        $removerLogo = $request->boolean('remover_logo');
        $novaLogo = null;

        try {
            if ($arquivo) {
                $nome = 'logo_' . time() . '.' . strtolower($arquivo->getClientOriginalExtension());
                Storage::disk('public')->putFileAs($this->logoDir(), $arquivo, $nome);
                $novaLogo = $nome;
            }

            $empresa->fill([
                'razao'               => trim($request->razao),
                'fantasia'            => $request->fantasia,
                'cnpj'                => $request->cnpj,
                'insc_est'            => $request->insc_est,
                'cep'                 => $request->cep,
                'endereco'            => $request->endereco,
                'bairro'              => $request->bairro,
                'numero'              => $request->numero,
                'complemento'         => $request->complemento,
                'cod_municipio_ibge'  => $request->cod_municipio_ibge,
                'cidade'              => $request->cidade,
                'uf'                  => $request->uf ? strtoupper($request->uf) : null,
                'pais'                => $request->pais,
                'telefone'            => $request->telefone,
                'email'               => $email !== '' ? strtolower($email) : null,
                'representante_legal' => $request->representante_legal,
            ]);

            // parametros da CBS (so grava se a base ja tem as colunas)
            if (\Illuminate\Support\Facades\Schema::connection($empresa->getConnectionName())->hasColumn('empresa', 'cbs_aliquota')) {
                $aliq = (float) str_replace(',', '.', (string) $request->input('cbs_aliquota', '8.8'));
                $empresa->cbs_aliquota = max(0, min(50, $aliq));
                $empresa->cbs_credita = $request->boolean('cbs_credita');
            }

            if ($novaLogo) {
                $empresa->logo = $novaLogo;
            } elseif ($removerLogo) {
                $empresa->logo = null;
            }

            if (!$empresa->exists) {
                $empresa->perc_lucro = 0; // coluna obrigatoria na tabela
            }
            $empresa->save();
        } catch (\Exception $e) {
            if ($novaLogo) {
                Storage::disk('public')->delete($this->logoDir() . '/' . $novaLogo); // nao deixa arquivo orfao
            }
            report($e);
            return $this->erro('Não foi possível salvar os dados da empresa.');
        }

        // Troca/remocao concluida: apaga o arquivo anterior (somente dentro da pasta da base).
        if ($logoAntiga && ($novaLogo || $removerLogo)) {
            Storage::disk('public')->delete($this->logoDir() . '/' . basename($logoAntiga));
        }

        return response()->json([
            'message' => 'Success', 'title' => 'Sucesso', 'type' => 'success',
            'acao' => 'atualizar', 'html' => 'Dados da empresa salvos com sucesso!', 'timer' => 1200,
        ], 200);
    }

    /** Entrega a logo somente a usuario autenticado. */
    public function logo()
    {
        $empresa = empresa::first();
        $caminho = $empresa && $empresa->logo
            ? Storage::disk('public')->path($this->logoDir() . '/' . basename($empresa->logo))
            : null;

        if (!$caminho || !is_file($caminho)) {
            abort(404);
        }

        return response()->file($caminho);
    }

    /** Uma pasta por base: as bases do Schmitt nao compartilham arquivos da empresa. */
    private function logoDir(): string
    {
        $base = preg_replace('/[^A-Za-z0-9_-]/', '', (string) (session('base') ?: config('database.default')));
        return 'empresa/' . $base;
    }

    private function logoExiste($logo): bool
    {
        return $logo && is_file(Storage::disk('public')->path($this->logoDir() . '/' . basename($logo)));
    }

    private function aviso($mensagem)
    {
        return response()->json(['message' => 'Error', 'title' => 'Atenção', 'type' => 'warning', 'acao' => '', 'html' => $mensagem, 'timer' => 3000], 200);
    }

    private function erro($mensagem)
    {
        return response()->json(['message' => 'Error', 'title' => 'Erro', 'type' => 'error', 'acao' => '', 'html' => $mensagem, 'timer' => 3000], 200);
    }
}
