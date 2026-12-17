<?php
// =============================================
// CONEXÃO — PostgreSQL + bootstrap compartilhado
// Credenciais: variáveis de ambiente DB_* ou arquivo .env (raiz do projeto)
// =============================================

if (session_status() === PHP_SESSION_NONE) {
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    // Recusa IDs de sessão não emitidos pelo servidor (evita fixação de sessão)
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Incrementar sempre que o schema ou as migrações abaixo mudarem.
const COLPESC_SCHEMA_VERSION = '3';

// ── Auditoria de sessão ─────────────────────────────────────────────────────-
function encerrar_sessao_e_redirecionar(string $msg): void {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php?msg=' . $msg);
    exit;
}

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
        encerrar_sessao_e_redirecionar('sessao_encerrada');
    }

    // Recarrega o estado do admin a cada requisição: bloqueio, exclusão e
    // mudanças de permissão passam a valer imediatamente, sem novo login.
    $adm = $pdo->prepare("SELECT bloqueado, is_super, permissao FROM admins WHERE id = ? LIMIT 1");
    $adm->execute([$_SESSION['admin_id']]);
    $estado = $adm->fetch(PDO::FETCH_ASSOC);
    if (!$estado || !empty($estado['bloqueado'])) {
        encerrar_sessao_e_redirecionar('acesso_bloqueado');
    }
    $_SESSION['is_super']   = !empty($estado['is_super']);
    $_SESSION['perm_nivel'] = ($estado['permissao'] ?? 'edit') === 'read' ? 'read' : 'edit';
    if (!$_SESSION['is_super']) {
        unset($_SESSION['super_admin_id']);
    }

    if ($row) {
        $upd = $pdo->prepare("UPDATE admin_sessions SET last_seen = ?, ip = ?, user_agent = ? WHERE id = ?");
        $upd->execute([$now, $ip, $ua, $row['id']]);
    } else {
        $ins = $pdo->prepare("INSERT INTO admin_sessions (admin_id, session_id, ip, user_agent, created_at, last_seen) VALUES (?, ?, ?, ?, ?, ?)");
        $ins->execute([$_SESSION['admin_id'], $sid, $ip, $ua, $now, $now]);
    }

    // Limpeza periódica (≈1% das requisições) para não pesar em toda página
    if (random_int(1, 100) === 1) {
        $pdo->exec("DELETE FROM admin_sessions WHERE created_at < NOW() - INTERVAL '90 days'");
        $pdo->exec("DELETE FROM admin_sessions WHERE logout_at IS NOT NULL AND logout_at < NOW() - INTERVAL '120 days'");
        $pdo->exec("DELETE FROM login_attempts WHERE criado_em < NOW() - INTERVAL '1 day'");
    }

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

function verify_csrf_token(mixed $token): bool {
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function require_csrf_token(): void {
    $token = $_SERVER['REQUEST_METHOD'] === 'POST'
        ? ($_POST['csrf_token'] ?? null)
        : null;
    if (!verify_csrf_token($token)) {
        http_response_code(403);
        exit('Falha de validação CSRF. Recarregue a página e tente novamente.');
    }
}

// ── Limite de tentativas de login (persistido no banco) ─────────────────────
// Ao contrário do contador em sessão, não é contornado abrindo uma nova sessão.
const LOGIN_JANELA_MIN     = 5;  // minutos
const LOGIN_MAX_POR_LOGIN  = 5;  // falhas por conta na janela
const LOGIN_MAX_POR_IP     = 20; // falhas por IP na janela (vários usuários atrás do mesmo NAT)

function login_bloqueado_temporariamente(PDO $pdo, string $login): bool {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $st = $pdo->prepare(
        "SELECT
            COUNT(*) FILTER (WHERE ip = ?)                AS por_ip,
            COUNT(*) FILTER (WHERE lower(login) = lower(?)) AS por_login
           FROM login_attempts
          WHERE criado_em > NOW() - make_interval(mins => ?)"
    );
    $st->execute([$ip, $login, LOGIN_JANELA_MIN]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    return (int)$c['por_ip'] >= LOGIN_MAX_POR_IP || (int)$c['por_login'] >= LOGIN_MAX_POR_LOGIN;
}

function login_registrar_falha(PDO $pdo, string $login): void {
    $pdo->prepare("INSERT INTO login_attempts (ip, login) VALUES (?, ?)")
        ->execute([$_SERVER['REMOTE_ADDR'] ?? '', mb_substr($login, 0, 120)]);
}

function login_limpar_falhas(PDO $pdo, string $login): void {
    $pdo->prepare("DELETE FROM login_attempts WHERE lower(login) = lower(?)")->execute([$login]);
}

/** Compara a senha digitada aceitando hashes antigos gerados com trim(). */
function senha_confere(string $senha, string $hash): bool {
    if (password_verify($senha, $hash)) {
        return true;
    }
    $aparada = trim($senha);
    return $aparada !== $senha && password_verify($aparada, $hash);
}

// ── Configurações de conexão ──────────────────
$required_db_env = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'];
$needs_dotenv = false;
foreach ($required_db_env as $env_name) {
    $value = getenv($env_name);
    if ($value === false || trim($value) === '') {
        $needs_dotenv = true;
        break;
    }
}

$dotenv_values = [];
$dotenv_path = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
if ($needs_dotenv && is_file($dotenv_path)) {
    $dotenv_values = @parse_ini_file($dotenv_path, false, INI_SCANNER_RAW);
    if ($dotenv_values === false) {
        error_log('Unable to parse local database environment file: .env');
        http_response_code(500);
        exit('Não foi possível ler a configuração local do banco de dados.');
    }
}

$db_config = [];
foreach ($required_db_env as $env_name) {
    $value = getenv($env_name);
    if (($value === false || trim($value) === '') && isset($dotenv_values[$env_name])) {
        $value = (string) $dotenv_values[$env_name];
    }
    if ($value === false || trim($value) === '') {
        error_log("Missing required database environment variable: {$env_name}");
        http_response_code(500);
        exit('Configuração do banco de dados incompleta.');
    }
    $db_config[$env_name] = $value;
}

$db_host = $db_config['DB_HOST'];
$db_port = $db_config['DB_PORT'];
$db_name = $db_config['DB_NAME'];
$db_user = $db_config['DB_USER'];
$db_pass = $db_config['DB_PASSWORD'];
unset($dotenv_values, $db_config);

$dsn = "pgsql:host={$db_host};port={$db_port};dbname={$db_name}";

try {
    $pdo = new PDO($dsn, $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Detalhes (host, usuário, motivo) vão só para o log do servidor
    error_log('Falha ao conectar ao PostgreSQL: ' . $e->getMessage());
    http_response_code(503);
    exit('<h2 style="font-family:sans-serif;color:#b91c1c">Banco de dados indisponível no momento. Tente novamente em instantes.</h2>');
}

// ── Bloqueio por IP (aplica em todas as páginas) ───────────────────────────
function ip_bloqueado(PDO $pdo, string $ip): bool {
    if ($ip === '') { return false; }
    $st = $pdo->prepare("SELECT 1 FROM blocked_ips WHERE ip = ? LIMIT 1");
    $st->execute([$ip]);
    return (bool)$st->fetchColumn();
}

// ── Criação/migração do schema ──────────────────────────────────────────────
// Roda apenas quando a versão gravada em app_meta difere de COLPESC_SCHEMA_VERSION
// (primeira execução, atualização do código ou após o DROP do painel admin).
function colpesc_schema_atualizado(PDO $pdo): bool {
    try {
        $v = $pdo->query("SELECT valor FROM app_meta WHERE chave = 'schema_version'")->fetchColumn();
        return $v === COLPESC_SCHEMA_VERSION;
    } catch (PDOException $e) {
        return false; // tabela app_meta ainda não existe
    }
}

function colpesc_setup_schema(PDO $pdo): void {
    try { $pdo->exec("CREATE EXTENSION IF NOT EXISTS unaccent"); }
    catch (PDOException $e) { error_log('Extensão unaccent indisponível: ' . $e->getMessage()); }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS app_meta (
            chave TEXT PRIMARY KEY,
            valor TEXT NOT NULL
        );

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

        CREATE TABLE IF NOT EXISTS arquivos_assoc (
            id            SERIAL PRIMARY KEY,
            associado_id  INTEGER NOT NULL,
            admin_id      INTEGER,
            nome_original TEXT NOT NULL,
            nome_fantasia TEXT,
            mime          TEXT,
            tamanho       BIGINT,
            caminho_arquivo TEXT,
            obs           TEXT,
            criado_em     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY(associado_id) REFERENCES associados(id) ON DELETE CASCADE,
            FOREIGN KEY(admin_id) REFERENCES admins(id) ON DELETE SET NULL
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

        CREATE TABLE IF NOT EXISTS login_attempts (
            id        SERIAL PRIMARY KEY,
            ip        TEXT NOT NULL,
            login     TEXT,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        );
    ");

    // Migrações para bancos pré-existentes. Falhas são registradas no log.
    $migracoes = [
        "ALTER TABLE admins      ADD COLUMN IF NOT EXISTS criado_em              TIMESTAMP DEFAULT CURRENT_TIMESTAMP",
        "ALTER TABLE admins      ADD COLUMN IF NOT EXISTS is_super               BOOLEAN DEFAULT FALSE",
        "ALTER TABLE admins      ADD COLUMN IF NOT EXISTS permissao              TEXT DEFAULT 'edit'",
        "ALTER TABLE admins      ADD COLUMN IF NOT EXISTS bloqueado              BOOLEAN DEFAULT FALSE",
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
        "ALTER TABLE arquivos_assoc ADD COLUMN IF NOT EXISTS caminho_arquivo TEXT",
        "ALTER TABLE arquivos_assoc ADD COLUMN IF NOT EXISTS nome_fantasia   TEXT",
        // Índices para as consultas mais frequentes
        "CREATE INDEX IF NOT EXISTS idx_documentos_associado     ON documentos (associado_id)",
        "CREATE INDEX IF NOT EXISTS idx_arquivos_assoc_associado ON arquivos_assoc (associado_id)",
        "CREATE INDEX IF NOT EXISTS idx_login_attempts_janela    ON login_attempts (criado_em)",
        // Normalizações
        "UPDATE admins SET permissao = 'edit' WHERE permissao IS NULL OR permissao = ''",
        "UPDATE admins SET bloqueado = FALSE WHERE bloqueado IS NULL",
        "DELETE FROM blocked_ips a USING blocked_ips b WHERE a.ip = b.ip AND a.id > b.id",
        // Corrige a sequência de admins após restauração/importação manual
        "SELECT setval(pg_get_serial_sequence('admins', 'id'), COALESCE((SELECT MAX(id) FROM admins), 0) + 1, false)",
        // Compatibilidade: preenche nome_mae/nome_pai a partir de filiacao em bases antigas
        "UPDATE associados
            SET nome_mae = NULLIF(TRIM(SPLIT_PART(COALESCE(filiacao, ''), '/', 1)), '')
          WHERE (nome_mae IS NULL OR nome_mae = '') AND COALESCE(filiacao, '') <> ''",
        "UPDATE associados
            SET nome_pai = NULLIF(TRIM(SPLIT_PART(COALESCE(filiacao, ''), '/', 2)), '')
          WHERE (nome_pai IS NULL OR nome_pai = '') AND POSITION('/' IN COALESCE(filiacao, '')) > 0",
    ];
    foreach ($migracoes as $sql) {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            error_log('Migração falhou: ' . $e->getMessage() . ' | SQL: ' . preg_replace('/\s+/', ' ', $sql));
        }
    }

    $pdo->prepare("INSERT INTO app_meta (chave, valor) VALUES ('schema_version', ?)
                   ON CONFLICT (chave) DO UPDATE SET valor = EXCLUDED.valor")
        ->execute([COLPESC_SCHEMA_VERSION]);
}

if (!colpesc_schema_atualizado($pdo)) {
    // Trava consultiva: evita duas requisições migrando ao mesmo tempo
    $pdo->exec("SELECT pg_advisory_lock(73500135)");
    try {
        if (!colpesc_schema_atualizado($pdo)) {
            colpesc_setup_schema($pdo);
        }
    } finally {
        $pdo->exec("SELECT pg_advisory_unlock(73500135)");
    }
}

// ── Garante admin inicial e ao menos um super administrador ─────────────────
$admins_info = $pdo->query("SELECT COUNT(*) AS total, COUNT(*) FILTER (WHERE is_super) AS supers FROM admins")->fetch();
if ((int)$admins_info['total'] === 0) {
    $senha_inicial = bin2hex(random_bytes(8));
    $pdo->prepare("INSERT INTO admins (nome, login, senha, is_super, permissao) VALUES (?, ?, ?, TRUE, 'edit')")
        ->execute(['Administrador', 'admin', password_hash($senha_inicial, PASSWORD_BCRYPT)]);

    // Fica em storage/ (bloqueado para HTTP) e legível só pelo usuário do servidor
    $dir_cred = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage';
    if (!is_dir($dir_cred)) { @mkdir($dir_cred, 0750, true); }
    $destino_cred = $dir_cred . DIRECTORY_SEPARATOR . 'admin_password.txt';
    $mensagem_cred = "Login inicial: admin\nSenha inicial: {$senha_inicial}\nGerado em: " . date('Y-m-d H:i:s')
                   . "\nTroque esta senha no primeiro acesso e apague este arquivo.\n";
    if (@file_put_contents($destino_cred, $mensagem_cred, LOCK_EX) !== false) {
        @chmod($destino_cred, 0600);
    }
} elseif ((int)$admins_info['supers'] === 0) {
    $pdo->exec("UPDATE admins SET is_super = TRUE WHERE id = (SELECT MIN(id) FROM admins)");
}
unset($admins_info);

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

/** Extensão gravada em disco para cada MIME aceito (não confia no nome enviado). */
const UPLOAD_EXT_POR_MIME = [
    'application/pdf'  => 'pdf',
    'image/jpeg'       => 'jpg',
    'image/png'        => 'png',
    'image/webp'       => 'webp',
    'image/heic'       => 'heic',
    'image/heif'       => 'heif',
    'application/msword' => 'doc',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    'application/vnd.ms-excel' => 'xls',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    'text/plain'       => 'txt',
];

/** Limpa um nome de arquivo para exibição/download. */
function sanitizar_nome_arquivo(string $nome, string $padrao = 'documento'): string {
    $nome = basename(str_replace('\\', '/', $nome));
    $nome = preg_replace('#[\x00-\x1F\x7F"*/:<>?\\\\|]+#u', '_', $nome) ?? '';
    $nome = trim($nome, " .");
    if ($nome === '') { $nome = $padrao; }
    return mb_substr($nome, 0, 140);
}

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
        return mkdir($docs, 0750, true);
    }
    return true;
}

/**
 * Apaga do disco a pasta inteira do associado (foto e documentos).
 * Usado ao excluir o associado, para não deixar dados pessoais órfãos.
 */
function delete_assoc_dir(int $assoc_id): void {
    if ($assoc_id <= 0) { return; }
    $dir = rtrim(assoc_dir($assoc_id), DIRECTORY_SEPARATOR);
    if (!is_dir($dir)) { return; }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
}

/**
 * Salva um arquivo binário em uploads/associados/{assoc_id}/docs/.
 * Retorna o caminho relativo a partir de public/ (ex.: uploads/associados/7/docs/doc_xxx.pdf)
 * ou null em caso de falha. A extensão vem do MIME validado, nunca do nome enviado.
 */
function store_file(string $bin, string $orig_name, string $mime, int $assoc_id, ?int $admin_id): ?string {
    if (!assoc_dir_ensure($assoc_id)) {
        return null;
    }
    $dir   = assoc_dir($assoc_id) . 'docs' . DIRECTORY_SEPARATOR;
    $ext   = UPLOAD_EXT_POR_MIME[$mime] ?? 'bin';
    $fname = 'doc_' . bin2hex(random_bytes(12)) . '.' . $ext;
    $dest  = $dir . $fname;
    if (@file_put_contents($dest, $bin, LOCK_EX) === false) {
        return null;
    }
    return 'uploads/associados/' . $assoc_id . '/docs/' . $fname;
}

/** Remove um arquivo armazenado, desde que esteja dentro da pasta do associado. */
function delete_file(string $path, int $assoc_id): void {
    if (!preg_match('#^uploads/associados/' . $assoc_id . '/docs/[^/]+$#', $path)) {
        return;
    }
    $full = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public'
          . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    if (is_file($full)) {
        @unlink($full);
    }
}
