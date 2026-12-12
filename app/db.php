<?php
// =============================================
// CONEXÃO — PostgreSQL
// Edite as variáveis abaixo com seus dados
// =============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ── Auditoria de sessão ─────────────────────────────────────────────────────-
function track_admin_session(PDO $pdo): void {
    static $done = false; // evita múltiplas execuções na mesma requisição
    if ($done) { return; }
    if (empty($_SESSION['admin_id'])) { return; }

    $sid = session_id();
    if ($sid === '') { return; }

    $now  = date('Y-m-d H:i:s');
    $ip   = $_SERVER['REMOTE_ADDR']      ?? '';
    $ua   = $_SERVER['HTTP_USER_AGENT']  ?? '';

    // Busca a sessão atual e verifica revogação
    $st = $pdo->prepare("SELECT id, logout_at FROM admin_sessions WHERE session_id = ? LIMIT 1");
    $st->execute([$sid]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    if ($row && !empty($row['logout_at'])) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php?msg=sessao_encerrada');
        exit;
    }

    // Se o admin foi bloqueado, encerra imediatamente
    $bloq = $pdo->prepare("SELECT bloqueado FROM admins WHERE id = ? LIMIT 1");
    $bloq->execute([$_SESSION['admin_id']]);
    if ($bloq->fetchColumn()) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php?msg=acesso_bloqueado');
        exit;
    }

    if ($row) {
        $upd = $pdo->prepare("UPDATE admin_sessions SET last_seen = ?, ip = ?, user_agent = ? WHERE id = ?");
        $upd->execute([$now, $ip, $ua, $row['id']]);
    } else {
        $ins = $pdo->prepare("INSERT INTO admin_sessions (admin_id, session_id, ip, user_agent, created_at, last_seen) VALUES (?, ?, ?, ?, ?, ?)");
        $ins->execute([$_SESSION['admin_id'], $sid, $ip, $ua, $now, $now]);
    }

    // Limpa sessões muito antigas (90 dias) para evitar inchaço
    $pdo->exec("DELETE FROM admin_sessions WHERE created_at < NOW() - INTERVAL '90 days'");
    // Remove sessões já encerradas há mais de 120 dias para manter a tabela enxuta
    $pdo->exec("DELETE FROM admin_sessions WHERE logout_at IS NOT NULL AND logout_at < NOW() - INTERVAL '120 days'");

    $done = true;
}

// ── Helpers de permissão ────────────────────────────────────────────────────
function can_edit(): bool {
    if (!empty($_SESSION['is_super'])) {
        return true; // super admin sempre pode editar
    }
    return ($_SESSION['perm_nivel'] ?? 'edit') === 'edit';
}

function is_readonly(): bool {
    return !can_edit();
}

function require_edit_permission(): void {
    if (can_edit()) {
        return;
    }
    http_response_code(403);
    exit('Ação bloqueada: usuário em modo somente leitura.');
}

// ── CSRF helpers ───────────────────────────────────────────────────────────
function get_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_token(?string $token): bool {
    return $token !== null && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function require_csrf_token(): void {
    $token = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? null;
    if (!verify_csrf_token($token)) {
        http_response_code(403);
        exit('Falha de validação CSRF. Recarregue a página e tente novamente.');
    }
}

// ── Configurações de conexão ──────────────────
$db_host = getenv('DB_HOST');
$db_port = getenv('DB_PORT');
$db_name = getenv('DB_NAME');
$db_user = getenv('DB_USER');
$db_pass = getenv('DB_PASSWORD');

foreach ([
    'DB_HOST' => $db_host,
    'DB_PORT' => $db_port,
    'DB_NAME' => $db_name,
    'DB_USER' => $db_user,
    'DB_PASSWORD' => $db_pass,
] as $env_name => $value) {
    if ($value === false || trim($value) === '') {
        error_log("Missing required database environment variable: {$env_name}");
        http_response_code(500);
        exit('Configuração do banco de dados incompleta.');
    }
}

$dsn = "pgsql:host={$db_host};port={$db_port};dbname={$db_name}";

try {
    $pdo = new PDO($dsn, $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die('<h2 style="font-family:sans-serif;color:red">Erro ao conectar ao banco de dados:<br>'
        . htmlspecialchars($e->getMessage()) . '<br><br>'
        . '<small>Verifique as configurações em db.php</small></h2>');
}

// Habilita busca sem acento
try { $pdo->exec("CREATE EXTENSION IF NOT EXISTS unaccent"); } catch (PDOException $e) { /* ignora se já existir */ }

// ── Bloqueio por IP (aplica em todas as páginas) ───────────────────────────
function ip_bloqueado(PDO $pdo, string $ip): bool {
    if ($ip === '') { return false; }
    $st = $pdo->prepare("SELECT 1 FROM blocked_ips WHERE ip = ? LIMIT 1");
    $st->execute([$ip]);
    return (bool)$st->fetchColumn();
}

// ── Criação das tabelas (só cria se não existir) ──────────────────────────────
$pdo->exec("
    CREATE TABLE IF NOT EXISTS admins (
        id         SERIAL PRIMARY KEY,
        nome       TEXT NOT NULL,
        login      TEXT NOT NULL UNIQUE,
        senha      TEXT NOT NULL,
        is_super   BOOLEAN DEFAULT FALSE,
        permissao  TEXT DEFAULT 'edit',
        bloqueado  BOOLEAN DEFAULT FALSE,
        criado_em  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    );

    CREATE TABLE IF NOT EXISTS associados (
        id                     SERIAL PRIMARY KEY,
        matricula              TEXT,
        apelido                TEXT,
        nome                   TEXT NOT NULL,
        nome_mae               TEXT,
        nome_pai               TEXT,
        filiacao               TEXT,
        data_nascimento        TEXT,
        naturalidade           TEXT,
        naturalidade_uf        TEXT DEFAULT 'PA',
        estado_civil           TEXT,
        conjuge                TEXT,
        sexo                   TEXT,
        data_matricula_colonia TEXT,
        status_associado       TEXT DEFAULT 'ATIVO',
        rg                     TEXT,
        orgao_emissor_rg       TEXT,
        cpf                    TEXT,
        ctps                   TEXT,
        serie_ctps             TEXT,
        titulo_eleitor         TEXT,
        zona                   TEXT,
        secao                  TEXT,
        pis                    TEXT,
        cei                    TEXT,
        nit                    TEXT,
        caepf                  TEXT,
        rgp                    TEXT,
        data_rgp               TEXT,
        situacao_rgp           TEXT DEFAULT 'Ativo',
        registro_civil         TEXT,
        email                  TEXT,
        telefone               TEXT,
        cep                    TEXT,
        endereco               TEXT,
        numero                 TEXT,
        complemento            TEXT,
        bairro                 TEXT,
        cidade                 TEXT DEFAULT 'Bagre',
        estado                 TEXT DEFAULT 'PA',
        profissao              TEXT,
        tipo_embarcacao        TEXT,
        nome_embarcacao        TEXT,
        foto                   TEXT,
        observacoes            TEXT,
        criado_em              TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    );

    CREATE TABLE IF NOT EXISTS documentos (
        id           SERIAL PRIMARY KEY,
        associado_id INTEGER NOT NULL,
        tipo         TEXT NOT NULL,
        titulo       TEXT NOT NULL,
        conteudo     TEXT,
        criado_em    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(associado_id) REFERENCES associados(id)
    );

    CREATE TABLE IF NOT EXISTS chat_messages (
        id              SERIAL PRIMARY KEY,
        admin_id        INTEGER NOT NULL,
        autor_nome      TEXT NOT NULL,
        mensagem        TEXT NOT NULL,
        associado_id    INTEGER,
        associado_nome  TEXT,
        criado_em       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(admin_id) REFERENCES admins(id) ON DELETE CASCADE,
        FOREIGN KEY(associado_id) REFERENCES associados(id) ON DELETE SET NULL
    );

    CREATE TABLE IF NOT EXISTS admin_sessions (
        id         SERIAL PRIMARY KEY,
        admin_id   INTEGER NOT NULL,
        session_id TEXT NOT NULL UNIQUE,
        ip         TEXT,
        user_agent TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        last_seen  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        logout_at  TIMESTAMP,
        FOREIGN KEY(admin_id) REFERENCES admins(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS blocked_ips (
        id        SERIAL PRIMARY KEY,
        ip        TEXT NOT NULL UNIQUE,
        motivo    TEXT,
        criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    );
");

// ── Migração: adiciona colunas em bancos pré-existentes ──────────────────────
$migracoes = [
    "ALTER TABLE admins      ADD COLUMN IF NOT EXISTS criado_em              TIMESTAMP DEFAULT CURRENT_TIMESTAMP",
    "ALTER TABLE admins      ADD COLUMN IF NOT EXISTS is_super               BOOLEAN DEFAULT FALSE",
    "ALTER TABLE admins      ADD COLUMN IF NOT EXISTS permissao             TEXT DEFAULT 'edit'",
    "ALTER TABLE admins      ADD COLUMN IF NOT EXISTS bloqueado             BOOLEAN DEFAULT FALSE",
    "CREATE TABLE IF NOT EXISTS blocked_ips (\n        id        SERIAL PRIMARY KEY,\n        ip        TEXT NOT NULL UNIQUE,\n        motivo    TEXT,\n        criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP\n    )",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS apelido                TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS nome_mae               TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS nome_pai               TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS filiacao               TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS naturalidade           TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS naturalidade_uf        TEXT DEFAULT 'PA'",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS conjuge                TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS orgao_emissor_rg       TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS ctps                   TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS serie_ctps             TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS titulo_eleitor         TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS zona                   TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS secao                  TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS cei                    TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS caepf                  TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS nit                    TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS rgp                    TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS data_rgp               TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS situacao_rgp           TEXT DEFAULT 'Ativo'",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS registro_civil         TEXT",
    "ALTER TABLE associados  ADD COLUMN IF NOT EXISTS data_matricula_colonia TEXT",
    "ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS associado_id   INTEGER",
    "ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS associado_nome TEXT",
    "ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS arquivo_path   TEXT",
    "ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS arquivo_nome   TEXT",
    "CREATE TABLE IF NOT EXISTS admin_sessions (
        id         SERIAL PRIMARY KEY,
        admin_id   INTEGER NOT NULL,
        session_id TEXT NOT NULL UNIQUE,
        ip         TEXT,
        user_agent TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        last_seen  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        logout_at  TIMESTAMP,
        FOREIGN KEY(admin_id) REFERENCES admins(id) ON DELETE CASCADE
    )"
];
foreach ($migracoes as $sql) {
    try { $pdo->exec($sql); } catch (PDOException $e) { /* ignora */ }
}

// Corrige sequência de IDs de admins quando houver restauração/importação manual
try {
    $pdo->exec("\n        SELECT setval(\n            pg_get_serial_sequence('admins', 'id'),\n            COALESCE((SELECT MAX(id) FROM admins), 0) + 1,\n            false\n        )\n    ");
} catch (PDOException $e) { /* ignora */ }

// Migração de compatibilidade: preenche nome_mae/nome_pai a partir de filiacao em bases antigas
try {
    $pdo->exec("\n        UPDATE associados\n           SET nome_mae = NULLIF(TRIM(SPLIT_PART(COALESCE(filiacao, ''), '/', 1)), '')\n         WHERE (nome_mae IS NULL OR nome_mae = '')\n           AND COALESCE(filiacao, '') <> ''\n    ");
    $pdo->exec("\n        UPDATE associados\n           SET nome_pai = NULLIF(TRIM(SPLIT_PART(COALESCE(filiacao, ''), '/', 2)), '')\n         WHERE (nome_pai IS NULL OR nome_pai = '')\n           AND POSITION('/' IN COALESCE(filiacao, '')) > 0\n    ");
} catch (PDOException $e) { /* ignora */ }

// Garante que exista ao menos um super administrador
$tem_super = (int)$pdo->query("SELECT COUNT(*) FROM admins WHERE is_super = TRUE")->fetchColumn();
if ($tem_super === 0) {
    $id_primeiro = $pdo->query("SELECT id FROM admins ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($id_primeiro) {
        $pdo->prepare("UPDATE admins SET is_super = TRUE WHERE id = ?")->execute([$id_primeiro]);
    }
}

// ── Admin padrão (só se o banco estiver vazio) ────────────────────────────────
if ((int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn() === 0) {
    $senha_inicial = bin2hex(random_bytes(6));
    $pdo->prepare("INSERT INTO admins (nome, login, senha, is_super, permissao) VALUES (?, ?, ?, TRUE, 'edit')")
        ->execute(['Administrador', 'admin', password_hash($senha_inicial, PASSWORD_BCRYPT)]);

    $destino_cred = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'admin_password.txt';
    $mensagem_cred = "Login inicial: admin\nSenha inicial: {$senha_inicial}\nGerado em: " . date('Y-m-d H:i:s') . "\n";
    @file_put_contents($destino_cred, $mensagem_cred, LOCK_EX);
}

// Normaliza permissao nula ou vazia
$pdo->exec("UPDATE admins SET permissao = 'edit' WHERE permissao IS NULL OR permissao = ''");
// Normaliza flag de bloqueio
$pdo->exec("UPDATE admins SET bloqueado = FALSE WHERE bloqueado IS NULL");
// Remove IPs duplicados mantendo o mais antigo
$pdo->exec("DELETE FROM blocked_ips a USING blocked_ips b WHERE a.ip = b.ip AND a.id > b.id");

// Se IP bloqueado, nega acesso imediatamente
$client_ip = $_SERVER['REMOTE_ADDR'] ?? '';
if (ip_bloqueado($pdo, $client_ip)) {
    http_response_code(403);
    echo '<h2 style="font-family:sans-serif;color:red">Acesso bloqueado para este IP.</h2>';
    session_destroy();
    exit;
}

// Registra/atualiza presença da sessão atual (se autenticado)
track_admin_session($pdo);

// ── Armazenamento de arquivos por associado (filesystem) ─────────────────────

/**
 * Retorna o caminho absoluto da pasta raiz de uploads dentro de public/.
 */
function _uploads_base(): string {
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads';
}

/**
 * Retorna o caminho absoluto da pasta do associado (uploads/associados/{id}/).
 */
function assoc_dir(int $assoc_id): string {
    return _uploads_base()
        . DIRECTORY_SEPARATOR . 'associados'
        . DIRECTORY_SEPARATOR . $assoc_id
        . DIRECTORY_SEPARATOR;
}

/**
 * Cria a pasta do associado (com subpasta docs/) se ainda não existir.
 */
function assoc_dir_ensure(int $assoc_id): bool {
    $base = assoc_dir($assoc_id);
    $docs = $base . 'docs' . DIRECTORY_SEPARATOR;
    if (!is_dir($docs)) {
        return mkdir($docs, 0755, true);
    }
    return true;
}

/** MongoDB está "sempre disponível" — usamos sistema de arquivos. */
function mongo_enabled(): bool {
    return true;
}

/**
 * Salva um arquivo binário em uploads/associados/{assoc_id}/docs/.
 * Retorna o caminho relativo a partir de public/ (ex.: uploads/associados/7/docs/doc_xxx.pdf)
 * ou null em caso de falha.
 */
function mongo_store_file(string $bin, string $orig_name, string $mime, int $assoc_id, ?int $admin_id): ?string {
    assoc_dir_ensure($assoc_id);
    $dir = assoc_dir($assoc_id) . 'docs' . DIRECTORY_SEPARATOR;
    $ext = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));
    $fname = uniqid('doc_', true) . ($ext !== '' ? '.' . $ext : '');
    $dest  = $dir . $fname;
    if (@file_put_contents($dest, $bin, LOCK_EX) === false) {
        return null;
    }
    return 'uploads/associados/' . $assoc_id . '/docs/' . $fname;
}

    function fetch_file(string $path, int $assoc_id): ?array {
        $full = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public'
              . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        if (!is_file($full)) {
            return null;
        }
        $bin = @file_get_contents($full);
        if ($bin === false) {
            return null;
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->buffer($bin) ?: 'application/octet-stream';
        return [
            'dados'   => $bin,
            'mime'    => $mime,
            'tamanho' => strlen($bin),
            'nome'    => basename($path),
        ];
    }

    function delete_file(string $path, int $assoc_id): void {
        $full = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public'
              . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        if (is_file($full)) {
            @unlink($full);
        }
    }
