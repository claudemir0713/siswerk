<?php

namespace App\Services\NovaBase;

use Illuminate\Support\Facades\DB;

/**
 * Rotina "Criar nova base": clona SOMENTE a estrutura de uma base modelo.
 *
 * Protecao das bases existentes (ver config/nova_base.php):
 *  - leitura: so passa por ler(), que aceita apenas SELECT/SHOW;
 *  - escrita no banco novo: so passa por gravarNovo(), que aceita apenas
 *    CREATE/DROP DATABASE do banco novo, INSERT INTO `novo`.* e SET FOREIGN_KEY_CHECKS;
 *  - escrita no central: so passa por gravarCentral(), restrita a bases,
 *    usuario_base e base_criacoes;
 *  - DROP DATABASE so ocorre para o banco criado por esta propria operacao.
 * O modelo e abertos apenas por mysqldump (somente leitura) e por SELECT.
 */
class NovaBaseService
{
    const ETAPAS = [
        'validacao' => 'Validação prévia',
        'backup_modelo' => 'Backup completo da base modelo',
        'backup_central' => 'Backup do banco central de acesso',
        'exportar_estrutura' => 'Exportação da estrutura (sem dados)',
        'criar_banco' => 'Criação do novo banco',
        'importar_estrutura' => 'Importação da estrutura',
        'dados_padrao' => 'Dados-padrão autorizados',
        'validar_clone' => 'Validação do clone (estrutura e migrations)',
        'registrar_central' => 'Cadastro da base, vínculos e auditoria',
    ];

    const LOCK = 'schmitt_nova_base';

    /** @var \PDO */
    private $pdo;
    private $cfg;
    private $senha = '';
    private $op = [];
    private $etapas = [];
    private $criado = false;
    private $cnf = null;
    private $dirBackup = null;
    private $inicio = 0.0;
    private $backups = [];
    private $relatorio = [];
    /** @var string[] bancos que ja existiam no servidor antes desta operacao criar o novo */
    private $bancosAntes = [];

    public function __construct()
    {
        $this->cfg = config('nova_base');
        $this->pdo = DB::connection($this->cfg['conexao_central'])->getPdo();
        $this->senha = (string) config('database.connections.' . $this->cfg['conexao_central'] . '.password');
    }

    /* ------------------------------------------------------------------ */
    /* Consultas para a tela                                               */
    /* ------------------------------------------------------------------ */

    /** Bases que podem ser modelo: lista fechada do config que realmente existe no servidor. */
    public function modelos(): array
    {
        $nomes = array_column($this->ler('SELECT base, nome FROM bases'), 'nome', 'base');
        $lista = [];
        foreach ($this->cfg['modelos'] as $base) {
            $sch = $this->ler('SELECT DEFAULT_CHARACTER_SET_NAME AS cs, DEFAULT_COLLATION_NAME AS co FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$base]);
            if (!$sch) continue;
            $qtd = $this->ler("SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [$base]);
            $lista[] = ['base' => $base, 'nome' => $nomes[$base] ?? strtoupper($base), 'charset' => $sch[0]['cs'], 'collation' => $sch[0]['co'], 'tabelas' => (int) $qtd[0]['n']];
        }
        return $lista;
    }

    public function usuarios(): array
    {
        return $this->ler('SELECT id, name, email, ativo FROM users ORDER BY name');
    }

    public function classificacao(): array
    {
        return ['dados_padrao' => $this->cfg['dados_padrao'], 'cadastros_basicos' => $this->cfg['cadastros_basicos']];
    }

    /* ------------------------------------------------------------------ */
    /* Etapas 1 a 3: validacao e preparo da solicitacao                    */
    /* ------------------------------------------------------------------ */

    /** Valida a identificacao (etapa 1) sem gravar nada. Devolve os dados normalizados. */
    public function validarIdentificacao(array $d, ?string $operacaoAtual = null): array
    {
        $erros = [];
        $nome = trim((string) ($d['nome_exibicao'] ?? ''));
        $codigo = (string) ($d['codigo'] ?? '');
        $banco = (string) ($d['banco_novo'] ?? '');
        $modelo = (string) ($d['base_modelo'] ?? '');

        if (mb_strlen($nome) < 3 || mb_strlen($nome) > 120) $erros[] = 'Informe o nome de exibição (3 a 120 caracteres).';
        if (!preg_match('/^[a-z0-9_]{2,20}$/', $codigo)) $erros[] = 'O código curto deve ter de 2 a 20 caracteres: letras minúsculas, números e sublinhado.';
        if (!preg_match('/^[a-z][a-z0-9_]{2,47}$/', $banco)) $erros[] = 'O nome técnico do banco deve começar com letra e ter de 3 a 48 caracteres: somente letras minúsculas, números e sublinhado.';
        if (!in_array($modelo, $this->cfg['modelos'], true)) $erros[] = 'A base modelo não está na lista permitida.';
        if ($erros) throw NovaBaseException::com($erros);

        if ($banco === $modelo) $erros[] = 'Origem e destino não podem ser iguais.';
        if (in_array($banco, $this->cfg['nomes_reservados'], true)) $erros[] = 'Este nome técnico é reservado.';
        if (in_array($banco, $this->cfg['modelos'], true) || config('database.connections.' . $banco)) $erros[] = 'O nome técnico coincide com uma conexão/base existente.';
        if ($this->ler('SELECT 1 FROM information_schema.SCHEMATA WHERE LOWER(SCHEMA_NAME) = ?', [$banco])) $erros[] = 'Já existe um banco MySQL com este nome (information_schema). Nada será sobrescrito.';
        if ($this->ler('SELECT 1 FROM bases WHERE LOWER(base) = ?', [$banco])) $erros[] = 'Este nome já está cadastrado como base.';
        if ($this->ler('SELECT 1 FROM bases WHERE LOWER(nome) = ?', [mb_strtolower($nome)])) $erros[] = 'Já existe uma base com este nome de exibição.';
        $dup = $this->ler("SELECT operacao FROM base_criacoes WHERE banco_novo = ? AND status IN ('executando','concluida')", [$banco]);
        foreach ($dup as $linha) {
            if ($linha['operacao'] !== $operacaoAtual) { $erros[] = 'Já existe uma operação em andamento ou concluída para este banco.'; break; }
        }
        if (!$this->ler('SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$modelo])) $erros[] = 'A base modelo não existe neste servidor MySQL.';
        if ($erros) throw NovaBaseException::com($erros);

        return ['nome_exibicao' => $nome, 'codigo' => $codigo, 'banco_novo' => $banco, 'base_modelo' => $modelo];
    }

    /** Normaliza as opcoes das etapas 2 e 3. */
    public function normalizarOpcoes(array $d): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($d['usuarios'] ?? [])))));
        $usuarios = [];
        if ($ids) {
            $marcas = implode(',', array_fill(0, count($ids), '?'));
            $usuarios = $this->ler("SELECT id, name, email FROM users WHERE id IN ($marcas) ORDER BY name", $ids);
            if (count($usuarios) !== count($ids)) throw NovaBaseException::com(['Um ou mais usuários selecionados não existem.']);
        }
        return [
            'opcoes' => [
                'copiar_estrutura' => true,
                'dados_padrao' => true,
                'validar_estrutura_migrations' => true,
                'cadastros_basicos' => !empty($d['cadastros_basicos']),
            ],
            'usuarios' => $usuarios,
        ];
    }

    /** Grava a solicitacao (status pendente) e devolve o resumo para a revisao. */
    public function preparar(array $d, int $usuarioId, ?string $ip): array
    {
        $id = $this->validarIdentificacao($d);
        $extra = $this->normalizarOpcoes($d);
        $this->gravarCentral("UPDATE base_criacoes SET status = 'cancelada', updated_at = NOW() WHERE usuario_id = ? AND banco_novo = ? AND status = 'pendente'", [$usuarioId, $id['banco_novo']]);

        $operacao = $this->uuid();
        $this->gravarCentral(
            'INSERT INTO base_criacoes (operacao, usuario_id, ip, base_modelo, nome_exibicao, codigo, banco_novo, opcoes, usuarios, status, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),NOW())',
            [$operacao, $usuarioId, $ip, $id['base_modelo'], $id['nome_exibicao'], $id['codigo'], $id['banco_novo'], json_encode($extra['opcoes']), json_encode($extra['usuarios'], JSON_UNESCAPED_UNICODE), 'pendente']
        );

        $tabelas = $this->ler("SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [$id['base_modelo']]);
        return [
            'operacao' => $operacao,
            'identificacao' => $id,
            'opcoes' => $extra['opcoes'],
            'usuarios' => $extra['usuarios'],
            'dados_padrao' => array_keys($this->cfg['dados_padrao']),
            'cadastros_basicos' => $extra['opcoes']['cadastros_basicos'] ? array_keys($this->cfg['cadastros_basicos']) : [],
            'tabelas_modelo' => (int) $tabelas[0]['n'],
            'etapas' => self::ETAPAS,
        ];
    }

    public function andamento(string $operacao, int $usuarioId): array
    {
        $this->carregarOperacao($operacao, $usuarioId);
        return [
            'status' => $this->op['status'],
            'etapas' => json_decode((string) $this->op['etapas'], true) ?: [],
            'mensagem' => $this->op['status'] === 'falha' || $this->op['status'] === 'revertida' ? $this->op['mensagem_tecnica'] : null,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Etapa 4: execucao                                                   */
    /* ------------------------------------------------------------------ */

    public function executar(string $operacao, int $usuarioId, string $confirmacao): array
    {
        $this->carregarOperacao($operacao, $usuarioId);
        if ($this->op['status'] !== 'pendente') {
            throw NovaBaseException::com(['Esta solicitação já foi processada (situação: ' . $this->op['status'] . '). Para criar outra base, reinicie o assistente.']);
        }
        if ($confirmacao !== $this->op['banco_novo']) {
            throw NovaBaseException::com(['Confirmação incorreta: digite exatamente o nome técnico do novo banco.']);
        }

        @set_time_limit(0);
        @ignore_user_abort(true);

        $trava = $this->ler('SELECT GET_LOCK(?, 0) AS l', [self::LOCK]);
        if ((int) $trava[0]['l'] !== 1) {
            throw NovaBaseException::com(['Outra criação de base está em andamento. Aguarde e tente novamente.']);
        }
        try {
            $n = $this->gravarCentral("UPDATE base_criacoes SET status = 'executando', iniciado_em = NOW(), updated_at = NOW() WHERE operacao = ? AND status = 'pendente'", [$operacao]);
            if ($n !== 1) throw NovaBaseException::com(['Esta solicitação já está sendo processada.']);
            return $this->rodar();
        } finally {
            $this->ler('SELECT RELEASE_LOCK(?) AS l', [self::LOCK]);
            $this->apagarCnf();
        }
    }

    private function rodar(): array
    {
        $this->inicio = microtime(true);
        $this->etapas = [];
        foreach (self::ETAPAS as $chave => $titulo) $this->etapas[$chave] = ['chave' => $chave, 'titulo' => $titulo, 'status' => 'pendente', 'detalhe' => null];
        $this->salvarProgresso();

        $modelo = $this->op['base_modelo'];
        $novo = $this->op['banco_novo'];
        $opcoes = json_decode($this->op['opcoes'], true);
        $usuarios = json_decode($this->op['usuarios'], true) ?: [];
        $atual = null;

        try {
            $atual = 'validacao';
            $this->etapa($atual, function () use ($modelo, $novo) { return $this->passoValidacao($modelo, $novo); });

            $atual = 'backup_modelo';
            $this->etapa($atual, function () use ($modelo) { return $this->passoBackup($modelo, 'modelo_' . $modelo, 'modelo'); });

            $atual = 'backup_central';
            $this->etapa($atual, function () { return $this->passoBackup(DB::connection($this->cfg['conexao_central'])->getDatabaseName(), 'central', 'central'); });

            $atual = 'exportar_estrutura';
            $arquivoEstrutura = null;
            $this->etapa($atual, function () use ($modelo, &$arquivoEstrutura) { return $this->passoExportar($modelo, $arquivoEstrutura); });

            $atual = 'criar_banco';
            $this->etapa($atual, function () use ($modelo, $novo) { return $this->passoCriarBanco($modelo, $novo); });

            $atual = 'importar_estrutura';
            $this->etapa($atual, function () use ($modelo, $novo, &$arquivoEstrutura) { return $this->passoImportar($modelo, $novo, $arquivoEstrutura); });

            $atual = 'dados_padrao';
            $this->etapa($atual, function () use ($modelo, $novo, $opcoes) { return $this->passoDados($modelo, $novo, !empty($opcoes['cadastros_basicos'])); });

            $atual = 'validar_clone';
            $this->etapa($atual, function () use ($modelo, $novo, $opcoes) { return $this->passoValidarClone($modelo, $novo, !empty($opcoes['cadastros_basicos'])); });

            $atual = 'registrar_central';
            $this->etapa($atual, function () use ($usuarios) { return $this->passoRegistrar($usuarios); });
        } catch (\Throwable $e) {
            return $this->falhar($e, $atual);
        }

        $this->relatorio['operacao'] = $this->op['operacao'];
        $this->relatorio['status'] = 'concluida';
        $this->relatorio['banco_novo'] = $novo;
        $this->relatorio['duracao_ms'] = (int) round((microtime(true) - $this->inicio) * 1000);
        $this->relatorio['etapas'] = array_values($this->etapas);
        $this->relatorio['backups'] = $this->backups;
        return $this->relatorio;
    }

    private function etapa(string $chave, callable $fn): void
    {
        $this->etapas[$chave]['status'] = 'andamento';
        $this->etapas[$chave]['inicio'] = date('H:i:s');
        $this->salvarProgresso();
        $detalhe = $fn();
        $this->etapas[$chave]['status'] = 'ok';
        $this->etapas[$chave]['fim'] = date('H:i:s');
        $this->etapas[$chave]['detalhe'] = $detalhe;
        $this->salvarProgresso();
    }

    private function falhar(\Throwable $e, ?string $etapa): array
    {
        $mensagem = $this->limpar(get_class($e) . ': ' . $e->getMessage());
        if ($etapa && isset($this->etapas[$etapa])) {
            $this->etapas[$etapa]['status'] = 'erro';
            $this->etapas[$etapa]['detalhe'] = $this->limpar($e->getMessage());
        }
        $status = 'falha';
        $rollback = 'Nenhum banco novo havia sido criado; nada precisou ser revertido.';
        if ($this->criado) {
            try {
                $this->descartarBancoNovo();
                $status = 'revertida';
                $rollback = 'O banco novo parcialmente criado foi excluído. Backups e auditoria foram preservados.';
            } catch (\Throwable $r) {
                $rollback = 'ATENÇÃO: não foi possível excluir o banco novo (' . $this->limpar($r->getMessage()) . '). Verifique manualmente.';
                $mensagem .= ' | ' . $rollback;
            }
        }
        $duracao = (int) round((microtime(true) - $this->inicio) * 1000);
        $this->gravarCentral(
            'UPDATE base_criacoes SET status = ?, mensagem_tecnica = ?, etapas = ?, backups = ?, finalizado_em = NOW(), duracao_ms = ?, updated_at = NOW() WHERE operacao = ?',
            [$status, $mensagem, json_encode(array_values($this->etapas), JSON_UNESCAPED_UNICODE), json_encode($this->backups), $duracao, $this->op['operacao']]
        );
        $ex = NovaBaseException::com(['Falha na etapa "' . ($etapa ? self::ETAPAS[$etapa] : '?') . '": ' . $this->limpar($e->getMessage()), $rollback]);
        throw $ex;
    }

    /* ------------------------------------------------------------------ */
    /* Passos                                                              */
    /* ------------------------------------------------------------------ */

    private function passoValidacao(string $modelo, string $novo): string
    {
        $this->validarIdentificacao([
            'nome_exibicao' => $this->op['nome_exibicao'], 'codigo' => $this->op['codigo'],
            'banco_novo' => $novo, 'base_modelo' => $modelo,
        ], $this->op['operacao']);
        foreach (['mysqldump', 'mysql'] as $bin) {
            if (!is_file($this->cfg[$bin])) throw new \RuntimeException("Binário $bin não encontrado: configure NOVA_BASE_" . strtoupper($bin) . ' no .env.');
        }
        $this->bancosAntes = array_column($this->ler('SELECT SCHEMA_NAME AS s FROM information_schema.SCHEMATA'), 's');
        $this->dirBackup = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, rtrim($this->cfg['backup_dir'], '/\\')) . DIRECTORY_SEPARATOR . date('Ymd_His') . '_' . $this->op['operacao'];
        if (!is_dir($this->dirBackup) && !@mkdir($this->dirBackup, 0700, true)) throw new \RuntimeException('Não foi possível criar a pasta de backup protegida.');
        $this->criarCnf();
        $this->ler('SELECT 1 FROM ' . $this->ident($modelo) . '.migrations LIMIT 1');
        return 'Identificação válida; ferramentas e pasta de backup disponíveis.';
    }

    /** mysqldump completo (estrutura + dados + views, triggers, routines e events). */
    private function passoBackup(string $schema, string $rotulo, string $tipo): string
    {
        $cs = $this->charsetDe($schema);
        $arquivo = $this->dirBackup . DIRECTORY_SEPARATOR . $rotulo . '_' . date('Ymd_His') . '_' . substr($this->op['operacao'], 0, 8) . '.sql';
        $this->executarBinario('backup_' . $tipo, array_merge(
            [$this->cfg['mysqldump'], '--defaults-extra-file=' . $this->cnf],
            ['--single-transaction', '--routines', '--events', '--triggers', '--hex-blob', '--default-character-set=' . $cs, '--databases', $schema, '--result-file=' . $arquivo]
        ));
        $info = $this->verificarDump($arquivo, $schema, true);
        $info['tipo'] = $tipo;
        $info['schema'] = $schema;
        $this->backups[] = $info;
        $this->gravarCentral('UPDATE base_criacoes SET backups = ?, updated_at = NOW() WHERE operacao = ?', [json_encode($this->backups), $this->op['operacao']]);
        return basename($arquivo) . ' — ' . number_format($info['bytes'], 0, ',', '.') . ' bytes — sha256 ' . substr($info['sha256'], 0, 16) . '…';
    }

    private function passoExportar(string $modelo, &$arquivo): string
    {
        $cs = $this->charsetDe($modelo);
        $arquivo = $this->dirBackup . DIRECTORY_SEPARATOR . 'estrutura_' . $modelo . '_' . substr($this->op['operacao'], 0, 8) . '.sql';
        // Acesso (users, menu, menu_usuario, usuario_base, bases) e centralizado: nunca entra na base operacional.
        $ignorar = [];
        foreach ($this->cfg['tabelas_acesso'] as $t) $ignorar[] = '--ignore-table=' . $modelo . '.' . $t;
        $this->executarBinario('estrutura', array_merge([
            $this->cfg['mysqldump'], '--defaults-extra-file=' . $this->cnf,
            '--no-data', '--routines', '--events', '--triggers', '--skip-add-drop-table', '--no-create-db', '--default-character-set=' . $cs],
            $ignorar, [$modelo, '--result-file=' . $arquivo]));
        $sql = (string) file_get_contents($arquivo);
        // O contador de AUTO_INCREMENT da base modelo nao deve vazar para a nova.
        $sql = preg_replace('/\sAUTO_INCREMENT=\d+/i', '', $sql);
        $this->escanearEstrutura($sql, $modelo);
        file_put_contents($arquivo, $sql);
        $info = $this->verificarDump($arquivo, $modelo, false);
        $info['tipo'] = 'estrutura';
        $info['schema'] = $modelo;
        $this->backups[] = $info;
        $this->gravarCentral('UPDATE base_criacoes SET backups = ?, updated_at = NOW() WHERE operacao = ?', [json_encode($this->backups), $this->op['operacao']]);
        return basename($arquivo) . ' — sem dados, sem DROP/USE/CREATE DATABASE.';
    }

    private function passoCriarBanco(string $modelo, string $novo): string
    {
        if ($this->ler('SELECT 1 FROM information_schema.SCHEMATA WHERE LOWER(SCHEMA_NAME) = ?', [$novo])) {
            throw new \RuntimeException('O banco novo passou a existir antes da criação. Operação cancelada sem alterações.');
        }
        $sch = $this->ler('SELECT DEFAULT_CHARACTER_SET_NAME AS cs, DEFAULT_COLLATION_NAME AS co FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$modelo]);
        $cs = $sch[0]['cs'];
        $co = $sch[0]['co'];
        if (!preg_match('/^[a-z0-9_]+$/', $cs) || !preg_match('/^[a-z0-9_]+$/', $co)) throw new \RuntimeException('Charset/collation da base modelo em formato inesperado.');
        $this->gravarNovo('CREATE DATABASE ' . $this->ident($novo) . " CHARACTER SET $cs COLLATE $co");
        $this->criado = true;
        $this->gravarCentral('UPDATE base_criacoes SET mensagem_tecnica = ?, updated_at = NOW() WHERE operacao = ?', ['Banco ' . $novo . ' criado por esta operação.', $this->op['operacao']]);
        return "Banco $novo criado com $cs / $co (igual ao modelo).";
    }

    private function passoImportar(string $modelo, string $novo, string $arquivo): string
    {
        $cs = $this->charsetDe($modelo);
        $this->executarBinario('importar', [
            $this->cfg['mysql'], '--defaults-extra-file=' . $this->cnf, '--default-character-set=' . $cs, '--database=' . $novo,
        ], $arquivo);
        $t = $this->ler("SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [$novo]);
        return $t[0]['n'] . ' tabelas importadas.';
    }

    private function passoDados(string $modelo, string $novo, bool $basicos): string
    {
        $tabelas = array_keys($this->cfg['dados_padrao']);
        if ($basicos) $tabelas = array_merge($tabelas, array_keys($this->cfg['cadastros_basicos']));
        $this->relatorio['dados'] = [];
        $this->gravarNovo('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tabelas as $tabela) {
                if (in_array($tabela, $this->cfg['tabelas_acesso'], true)) throw new \RuntimeException("Tabela de acesso $tabela não pode ser copiada.");
                $colsM = $this->colunas($modelo, $tabela);
                $colsN = $this->colunas($novo, $tabela);
                if (!$colsM || $colsM !== $colsN) throw new \RuntimeException("Tabela autorizada $tabela inexistente ou com colunas diferentes entre modelo e novo.");
                $lista = implode(', ', array_map([$this, 'ident'], $colsM));
                $this->gravarNovo('INSERT INTO ' . $this->ident($novo) . '.' . $this->ident($tabela) . " ($lista) SELECT $lista FROM " . $this->ident($modelo) . '.' . $this->ident($tabela));
                $n = $this->ler('SELECT COUNT(*) AS n FROM ' . $this->ident($novo) . '.' . $this->ident($tabela));
                $this->relatorio['dados'][] = ['tabela' => $tabela, 'linhas' => (int) $n[0]['n'], 'grupo' => isset($this->cfg['dados_padrao'][$tabela]) ? 'padrão' : 'cadastro básico'];
            }
        } finally {
            $this->gravarNovo('SET FOREIGN_KEY_CHECKS = 1');
        }
        return count($tabelas) . ' tabelas autorizadas copiadas: ' . implode(', ', $tabelas) . '.';
    }

    private function passoValidarClone(string $modelo, string $novo, bool $basicos): string
    {
        $m = $this->assinaturas($modelo);
        $n = $this->assinaturas($novo);
        $dif = [];
        // O modelo pode ter tabelas de acesso legadas (ex.: menu em schmitt): fora da comparacao, e proibidas no novo.
        $acesso = $this->cfg['tabelas_acesso'];
        foreach ($m as $tipo => $itens) {
            $m[$tipo] = array_values(array_filter($itens, function ($i) use ($acesso, $tipo) {
                $partes = preg_split('/[.|]/', $i);
                return !in_array($tipo === 'triggers' ? $partes[1] : $partes[0], $acesso, true);
            }));
        }
        foreach ($acesso as $t) {
            if ($this->ler('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$novo, $t])) $dif[] = "tabela de acesso indevida no novo: $t";
        }
        foreach ($m as $tipo => $itens) {
            foreach (array_diff($itens, $n[$tipo]) as $x) $dif[] = "faltando no novo [$tipo]: $x";
            foreach (array_diff($n[$tipo], $itens) as $x) $dif[] = "sobrando no novo [$tipo]: $x";
        }
        $resumo = [];
        foreach ($m as $tipo => $itens) $resumo[$tipo] = ['modelo' => count($itens), 'novo' => count($n[$tipo])];

        // Dados: tudo vazio, exceto as tabelas autorizadas (mesma contagem do modelo).
        $autorizadas = array_keys($this->cfg['dados_padrao']);
        if ($basicos) $autorizadas = array_merge($autorizadas, array_keys($this->cfg['cadastros_basicos']));
        $comLinhas = [];
        $tabelas = $this->ler("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [$novo]);
        foreach ($tabelas as $linha) {
            $t = $linha['t'];
            $qtd = (int) $this->ler('SELECT COUNT(*) AS n FROM ' . $this->ident($novo) . '.' . $this->ident($t))[0]['n'];
            if (in_array($t, $autorizadas, true)) {
                $esperado = (int) $this->ler('SELECT COUNT(*) AS n FROM ' . $this->ident($modelo) . '.' . $this->ident($t))[0]['n'];
                if ($qtd !== $esperado) $dif[] = "dados: $t tem $qtd linhas, modelo tem $esperado";
            } elseif ($qtd !== 0) {
                $comLinhas[] = "$t=$qtd";
            }
        }
        if ($comLinhas) $dif[] = 'dados indevidos em: ' . implode(', ', $comLinhas);

        // Migrations: apenas confere; nunca executa migrations.
        $aplicadas = array_column($this->ler('SELECT migration FROM ' . $this->ident($novo) . '.migrations'), 'migration');
        if (!$aplicadas) $dif[] = 'tabela migrations do banco novo está vazia';
        $arquivos = array_map(function ($f) { return basename($f, '.php'); }, glob(database_path('migrations') . '/*.php') ?: []);
        $pendentes = array_values(array_diff($arquivos, $aplicadas));
        $desconhecidas = array_values(array_diff($aplicadas, $arquivos));
        $this->relatorio['migrations'] = ['aplicadas' => count($aplicadas), 'arquivos' => count($arquivos), 'pendentes' => $pendentes, 'sem_arquivo' => $desconhecidas];
        $this->relatorio['comparacao'] = $resumo;
        $this->relatorio['avisos'] = [];
        if ($pendentes) $this->relatorio['avisos'][] = count($pendentes) . ' migration(s) do código ainda não aplicada(s) — iguais ao modelo; nada foi executado.';

        if ($dif) throw new \RuntimeException('Divergências entre modelo e novo (' . count($dif) . '): ' . implode(' | ', array_slice($dif, 0, 15)));
        return $resumo['tabelas']['novo'] . ' tabelas, ' . $resumo['colunas']['novo'] . ' colunas, ' . $resumo['indices']['novo'] . ' índices, ' . $resumo['chaves']['novo'] . ' chaves, ' . $resumo['views']['novo'] . ' views, ' . $resumo['triggers']['novo'] . ' triggers, ' . $resumo['routines']['novo'] . ' routines, ' . $resumo['events']['novo'] . ' events conferidos.';
    }

    /** Transacao no central: base, vinculos e auditoria. Nao concede menus. */
    private function passoRegistrar(array $usuarios): string
    {
        $novo = $this->op['banco_novo'];
        $vinculados = [];
        $temSoftDelete = (bool) $this->ler("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario_base' AND COLUMN_NAME = 'deleted_at'");
        $this->pdo->beginTransaction();
        try {
            if ($this->ler('SELECT 1 FROM bases WHERE LOWER(base) = ?', [$novo])) throw new \RuntimeException('A base já está cadastrada.');
            $this->gravarCentral('INSERT INTO bases (nome, base, created_at, updated_at) VALUES (?, ?, NOW(), NOW())', [$this->op['nome_exibicao'], $novo]);
            $baseId = (int) $this->pdo->lastInsertId();
            foreach ($usuarios as $u) {
                // Somente o vinculo usuario x nova base; vinculos de outras bases jamais sao lidos para alteracao.
                $existe = $this->ler('SELECT id' . ($temSoftDelete ? ', deleted_at' : '') . ' FROM usuario_base WHERE usuario_id = ? AND base_id = ?', [$u['id'], $baseId]);
                if ($existe && $temSoftDelete && $existe[0]['deleted_at'] !== null) {
                    $this->gravarCentral('UPDATE usuario_base SET deleted_at = NULL, updated_at = NOW() WHERE id = ?', [$existe[0]['id']]);
                    $vinculados[] = ['id' => $u['id'], 'name' => $u['name']];
                } elseif (!$existe) {
                    $this->gravarCentral('INSERT INTO usuario_base (usuario_id, base_id, base, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())', [$u['id'], $baseId, $novo]);
                    $vinculados[] = ['id' => $u['id'], 'name' => $u['name']];
                }
            }
            $this->etapas['registrar_central']['status'] = 'ok';
            $this->etapas['registrar_central']['detalhe'] = 'Base id ' . $baseId . '; ' . count($vinculados) . ' vínculo(s).';
            $duracao = (int) round((microtime(true) - $this->inicio) * 1000);
            $this->relatorio['base_id'] = $baseId;
            $this->relatorio['usuarios_vinculados'] = $vinculados;
            $this->gravarCentral(
                "UPDATE base_criacoes SET status = 'concluida', base_id = ?, etapas = ?, backups = ?, relatorio = ?, mensagem_tecnica = NULL, finalizado_em = NOW(), duracao_ms = ?, updated_at = NOW() WHERE operacao = ?",
                [$baseId, json_encode(array_values($this->etapas), JSON_UNESCAPED_UNICODE), json_encode($this->backups), json_encode($this->relatorio, JSON_UNESCAPED_UNICODE), $duracao, $this->op['operacao']]
            );
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        return 'Base cadastrada (id ' . $baseId . '), ' . count($vinculados) . ' usuário(s) vinculado(s), nenhum menu concedido.';
    }

    /* ------------------------------------------------------------------ */
    /* Protecoes de SQL                                                    */
    /* ------------------------------------------------------------------ */

    private function ident(string $nome): string
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $nome)) throw new \RuntimeException('Identificador SQL inválido.');
        return '`' . $nome . '`';
    }

    /** Somente leitura. */
    private function ler(string $sql, array $p = []): array
    {
        if (!preg_match('/^\s*(SELECT|SHOW)\b/i', $sql) || strpos($sql, ';') !== false) throw new \RuntimeException('Consulta de leitura recusada.');
        $st = $this->pdo->prepare($sql);
        $st->execute($p);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Unica porta de escrita fora do central: restrita ao banco novo desta operacao. */
    private function gravarNovo(string $sql): void
    {
        $novo = $this->ident($this->op['banco_novo']);
        $ok = $sql === 'SET FOREIGN_KEY_CHECKS = 0' || $sql === 'SET FOREIGN_KEY_CHECKS = 1'
            || strpos($sql, 'CREATE DATABASE ' . $novo . ' CHARACTER SET ') === 0
            || strpos($sql, 'INSERT INTO ' . $novo . '.') === 0;
        if (!$ok || strpos($sql, ';') !== false) throw new \RuntimeException('Escrita recusada: fora do banco novo desta operação.');
        $this->pdo->exec($sql);
    }

    /** Escrita no central: INSERT em bases/usuario_base/base_criacoes; UPDATE em bases/base_criacoes. Devolve linhas afetadas. */
    private function gravarCentral(string $sql, array $p = []): int
    {
        // Nunca DELETE. usuario_base: so INSERT (novo vinculo) ou restaurar soft delete; menu_usuario, users e menu: jamais.
        $permitido = preg_match('/^\s*INSERT INTO\s+(bases|usuario_base|base_criacoes)\b/i', $sql)
            || preg_match('/^\s*UPDATE\s+(bases|base_criacoes)\b/i', $sql)
            || preg_match('/^\s*UPDATE usuario_base SET deleted_at = NULL, updated_at = NOW\(\) WHERE id = \?$/', $sql);
        if (!$permitido || strpos($sql, ';') !== false) {
            throw new \RuntimeException('Escrita no banco central recusada.');
        }
        $st = $this->pdo->prepare($sql);
        $st->execute($p);
        return $st->rowCount();
    }

    /** Exclui o banco novo SOMENTE se foi criado por esta operacao e nao e nenhuma base existente. */
    private function descartarBancoNovo(): void
    {
        $novo = $this->op['banco_novo'];
        $protegidos = array_merge($this->cfg['modelos'], $this->cfg['nomes_reservados'], [$this->op['base_modelo'], DB::connection($this->cfg['conexao_central'])->getDatabaseName()]);
        $cadastradas = array_column($this->ler('SELECT base FROM bases'), 'base');
        // Foto dos bancos tirada na validacao previa, ANTES de criar o novo: so pode ser
        // excluido um nome que nao constava nela (ou seja, que esta operacao criou).
        if (!$this->criado || !$this->bancosAntes || in_array($novo, $this->bancosAntes, true) || !preg_match('/^[a-z][a-z0-9_]{2,47}$/', $novo) || in_array($novo, $protegidos, true) || in_array($novo, $cadastradas, true) || config('database.connections.' . $novo)) {
            throw new \RuntimeException('Exclusão recusada: o banco não é um banco novo criado por esta operação.');
        }
        $this->pdo->exec('DROP DATABASE ' . $this->ident($novo));
        $this->criado = false;
    }

    /* ------------------------------------------------------------------ */
    /* Utilitarios                                                         */
    /* ------------------------------------------------------------------ */

    private function carregarOperacao(string $operacao, int $usuarioId): void
    {
        if (!preg_match('/^[0-9a-f-]{36}$/', $operacao)) throw NovaBaseException::com(['Solicitação inválida.']);
        $l = $this->ler('SELECT * FROM base_criacoes WHERE operacao = ? AND usuario_id = ?', [$operacao, $usuarioId]);
        if (!$l) throw NovaBaseException::com(['Solicitação não encontrada.']);
        $this->op = $l[0];
    }

    private function salvarProgresso(): void
    {
        $this->gravarCentral('UPDATE base_criacoes SET etapas = ?, updated_at = NOW() WHERE operacao = ?', [json_encode(array_values($this->etapas), JSON_UNESCAPED_UNICODE), $this->op['operacao']]);
    }

    private function charsetDe(string $schema): string
    {
        $r = $this->ler('SELECT DEFAULT_CHARACTER_SET_NAME AS cs FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$schema]);
        if (!$r || !preg_match('/^[a-z0-9_]+$/', $r[0]['cs'])) throw new \RuntimeException('Charset do schema não identificado.');
        return $r[0]['cs'];
    }

    private function colunas(string $schema, string $tabela): array
    {
        return array_column($this->ler('SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$schema, $tabela]), 'c');
    }

    /** Arquivo de opcoes com as credenciais: nunca vai para a linha de comando. */
    private function criarCnf(): void
    {
        $c = config('database.connections.' . $this->cfg['conexao_central']);
        $this->cnf = $this->dirBackup . DIRECTORY_SEPARATOR . '.opt_' . bin2hex(random_bytes(6)) . '.cnf';
        $conteudo = "[client]\nhost=\"" . addcslashes((string) $c['host'], '\\"') . "\"\nport=" . (int) $c['port'] . "\nuser=\"" . addcslashes((string) $c['username'], '\\"') . "\"\npassword=\"" . addcslashes((string) $c['password'], '\\"') . "\"\n";
        file_put_contents($this->cnf, $conteudo);
        @chmod($this->cnf, 0600);
    }

    private function apagarCnf(): void
    {
        if ($this->cnf && is_file($this->cnf)) @unlink($this->cnf);
        $this->cnf = null;
    }

    private function executarBinario(string $rotulo, array $cmd, ?string $stdin = null): void
    {
        $err = $this->dirBackup . DIRECTORY_SEPARATOR . $rotulo . '.err';
        $desc = [0 => $stdin ? ['file', $stdin, 'r'] : ['pipe', 'r'], 1 => ['file', $err . '.out', 'w'], 2 => ['file', $err, 'w']];
        $proc = proc_open($cmd, $desc, $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($proc)) throw new \RuntimeException("Não foi possível iniciar $rotulo.");
        if (isset($pipes[0])) fclose($pipes[0]);
        $exit = null;
        $limite = microtime(true) + 3600;
        while (true) {
            $s = proc_get_status($proc);
            if (!$s['running']) { $exit = $s['exitcode']; break; }
            if (microtime(true) > $limite) { proc_terminate($proc); $exit = -1; break; }
            usleep(200000);
        }
        proc_close($proc);
        $msg = trim($this->limpar((string) @file_get_contents($err)));
        @unlink($err . '.out');
        if ($exit !== 0) throw new \RuntimeException("$rotulo terminou com código $exit. " . substr($msg, 0, 600));
        if ($msg === '') @unlink($err);
    }

    /** Existe, tem tamanho, termina com "Dump completed" e tem todas as tabelas. */
    private function verificarDump(string $arquivo, string $schema, bool $comDados): array
    {
        if (!is_file($arquivo)) throw new \RuntimeException('Arquivo de dump não foi gerado: ' . basename($arquivo));
        $bytes = filesize($arquivo);
        if ($bytes < 500) throw new \RuntimeException('Arquivo de dump vazio ou muito pequeno: ' . basename($arquivo));
        $fh = fopen($arquivo, 'rb');
        fseek($fh, max(0, $bytes - 600));
        $fim = (string) fread($fh, 600);
        fclose($fh);
        if (strpos($fim, 'Dump completed') === false) throw new \RuntimeException('Dump incompleto (sem rodapé "Dump completed"): ' . basename($arquivo));
        $esperadas = (int) $this->ler("SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [$schema])[0]['n'];
        $criadas = 0;
        $fh = fopen($arquivo, 'rb');
        while (($linha = fgets($fh)) !== false) if (strncmp($linha, 'CREATE TABLE', 12) === 0) $criadas++;
        fclose($fh);
        if ($criadas < $esperadas) throw new \RuntimeException("Dump com $criadas de $esperadas tabelas: " . basename($arquivo));
        return ['arquivo' => $arquivo, 'bytes' => $bytes, 'sha256' => hash_file('sha256', $arquivo), 'tabelas' => $criadas, 'completo' => $comDados, 'resultado' => 'ok'];
    }

    /** O dump de estrutura nao pode conter DROP/USE/CREATE DATABASE, INSERT nem referencias a outras bases. */
    private function escanearEstrutura(string $sql, string $modelo): void
    {
        if (preg_match('/^\s*(USE\s|DROP\s+(DATABASE|SCHEMA|TABLE)|CREATE\s+(DATABASE|SCHEMA)|INSERT\s+INTO|TRUNCATE|DELETE\s+FROM|UPDATE\s)/im', $sql, $m)) {
            throw new \RuntimeException('Dump de estrutura contém comando proibido: ' . trim($m[0]));
        }
        foreach ($this->cfg['tabelas_acesso'] as $t) {
            if (preg_match('/^\s*CREATE TABLE `' . preg_quote($t, '/') . '`/im', $sql)) throw new \RuntimeException('Dump de estrutura contém a tabela de acesso ' . $t . '. Operação bloqueada.');
        }
        $bancos = array_column($this->ler('SELECT SCHEMA_NAME AS s FROM information_schema.SCHEMATA'), 's');
        foreach ($bancos as $b) {
            if (stripos($sql, '`' . $b . '`.') !== false) throw new \RuntimeException('Dump de estrutura referencia o banco "' . $b . '" (objeto com nome qualificado). Operação bloqueada.');
        }
    }

    private function assinaturas(string $s): array
    {
        $q = function ($sql) use ($s) { return $this->ler($sql, [$s]); };
        $n = function ($v) { return $v === null ? 'NULL' : (string) $v; };
        $out = ['tabelas' => [], 'colunas' => [], 'indices' => [], 'chaves' => [], 'views' => [], 'triggers' => [], 'routines' => [], 'events' => []];
        foreach ($q('SELECT TABLE_NAME a, TABLE_TYPE b, ENGINE c, TABLE_COLLATION d FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?') as $r) $out['tabelas'][] = "$r[a]|$r[b]|" . $n($r['c']) . '|' . $n($r['d']);
        foreach ($q('SELECT TABLE_NAME a, COLUMN_NAME b, ORDINAL_POSITION c, COLUMN_TYPE d, IS_NULLABLE e, COLUMN_DEFAULT f, COLUMN_KEY g, EXTRA h, CHARACTER_SET_NAME i, COLLATION_NAME j FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?') as $r) $out['colunas'][] = "$r[a].$r[b]|$r[c]|$r[d]|$r[e]|" . $n($r['f']) . "|$r[g]|$r[h]|" . $n($r['i']) . '|' . $n($r['j']);
        foreach ($q('SELECT TABLE_NAME a, INDEX_NAME b, SEQ_IN_INDEX c, COLUMN_NAME d, NON_UNIQUE e, INDEX_TYPE f FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ?') as $r) $out['indices'][] = "$r[a].$r[b]|$r[c]|$r[d]|$r[e]|$r[f]";
        foreach ($q('SELECT k.TABLE_NAME a, k.CONSTRAINT_NAME b, k.COLUMN_NAME c, k.REFERENCED_TABLE_NAME d, k.REFERENCED_COLUMN_NAME e, r.UPDATE_RULE f, r.DELETE_RULE g FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME WHERE k.TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL') as $r) $out['chaves'][] = "$r[a].$r[b]|$r[c]|$r[d]|$r[e]|$r[f]|$r[g]";
        foreach ($q('SELECT TABLE_NAME a FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?') as $r) $out['views'][] = $r['a'];
        foreach ($q('SELECT TRIGGER_NAME a, EVENT_OBJECT_TABLE b, EVENT_MANIPULATION c, ACTION_TIMING d FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?') as $r) $out['triggers'][] = "$r[a]|$r[b]|$r[c]|$r[d]";
        foreach ($q('SELECT ROUTINE_NAME a, ROUTINE_TYPE b FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ?') as $r) $out['routines'][] = "$r[a]|$r[b]";
        foreach ($q('SELECT EVENT_NAME a FROM information_schema.EVENTS WHERE EVENT_SCHEMA = ?') as $r) $out['events'][] = $r['a'];
        return $out;
    }

    private function limpar(string $texto): string
    {
        return $this->senha !== '' ? str_replace($this->senha, '***', $texto) : $texto;
    }

    private function uuid(): string
    {
        return \Ramsey\Uuid\Uuid::uuid4()->toString();
    }
}
