<?php
// Captura qualquer saída acidental (notices/warnings de db.php) para não corromper o binário
ob_start();

require_once __DIR__ . '/../app/db.php';

if (empty($_SESSION['admin_id'])) {
    ob_end_clean();
    http_response_code(401);
    exit('Login necessário.');
}

$id    = isset($_GET['id'])    ? trim($_GET['id'])    : '';
$assoc = isset($_GET['assoc']) && ctype_digit($_GET['assoc']) ? (int)$_GET['assoc'] : 0;

if ($id === '' || $assoc <= 0) {
    ob_end_clean();
    http_response_code(400);
    exit('Parâmetros inválidos.');
}

// ── Proteção contra path traversal ──────────────────────────────────────────
// O caminho deve apontar para um arquivo na pasta do associado informado.
if (!preg_match('#^uploads/associados/(\d+)/docs/[^/]+$#', $id, $path_parts)
    || (int)$path_parts[1] !== $assoc) {
    ob_end_clean();
    http_response_code(400);
    exit('Caminho de arquivo inválido.');
}

// Resolve o caminho completo do arquivo no filesystem
$full_path = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public'
           . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $id);

if (!is_file($full_path)) {
    ob_end_clean();
    http_response_code(404);
    exit('Arquivo não encontrado.');
}

// Detecta MIME pelo conteúdo real do arquivo
$finfo   = new finfo(FILEINFO_MIME_TYPE);
$mime    = $finfo->file($full_path) ?: 'application/octet-stream';
$tamanho = (int)filesize($full_path);

// Só serve arquivos registrados e vinculados ao associado informado.
$st = $pdo->prepare(
    'SELECT nome_fantasia, nome_original FROM arquivos_assoc
      WHERE caminho_arquivo = ? AND associado_id = ? LIMIT 1'
);
$st->execute([$id, $assoc]);
$row = $st->fetch();
if (!$row) {
    ob_end_clean();
    http_response_code(404);
    exit('Arquivo não encontrado.');
}

$nome = basename($id);
$nome_db = trim((string)($row['nome_fantasia'] ?? ''));
if ($nome_db === '') {
    $nome_db = trim((string)($row['nome_original'] ?? ''));
}
if ($nome_db !== '') {
    $nome = $nome_db;
}

$nome = str_replace(['"', "\n", "\r", '\\'], '', $nome);
$disp = (isset($_GET['download']) && $_GET['download'] === '1') ? 'attachment' : 'inline';

// Descarta qualquer saída acumulada antes de enviar o arquivo
while (ob_get_level() > 0) { ob_end_clean(); }

// Desativa compressão para não corromper binários nem invalidar o Content-Length
@ini_set('zlib.output_compression', 'Off');
@apache_setenv('no-gzip', '1');

header('Content-Type: ' . $mime);
header('Content-Length: ' . $tamanho);
$nome_ascii = preg_replace('/[^\x20-\x7E]/', '_', $nome);
header('Content-Disposition: ' . $disp . '; filename="' . $nome_ascii . '"; filename*=UTF-8\'\'' . rawurlencode($nome));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');

readfile($full_path);
exit;
