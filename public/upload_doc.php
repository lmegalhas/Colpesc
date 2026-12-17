<?php
require_once __DIR__ . '/../app/db.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}
if (is_readonly()) {
    header('Location: documentos.php?msg=readonly');
    exit;
}

// Proteção CSRF
require_csrf_token();

$assoc_id   = isset($_POST['assoc_id']) && ctype_digit($_POST['assoc_id']) ? (int)$_POST['assoc_id'] : 0;
$obs        = trim($_POST['obs'] ?? '');
$customName = trim($_POST['new_name'] ?? '');
$source     = (string)($_POST['source'] ?? 'cadastro');

$redirect_base = "cadastro.php?id={$assoc_id}";
if ($source === 'pasta') {
    $redirect_base = "pasta_associado.php?id={$assoc_id}";
}

if ($assoc_id <= 0) {
    header('Location: index.php');
    exit;
}

if ($customName === '') {
    header("Location: {$redirect_base}&msg=doc_nome_vazio#docs");
    exit;
}

// Verifica se associado existe
$chk = $pdo->prepare('SELECT 1 FROM associados WHERE id = ?');
$chk->execute([$assoc_id]);
if (!$chk->fetchColumn()) {
    header('Location: index.php');
    exit;
}

if (empty($_FILES['doc']['name']) || $_FILES['doc']['error'] !== UPLOAD_ERR_OK) {
    header("Location: {$redirect_base}&msg=doc_fail#docs");
    exit;
}

$max_bytes = 15 * 1024 * 1024; // 15 MB
$size = (int)($_FILES['doc']['size'] ?? 0);
if ($size <= 0 || $size > $max_bytes) {
    header("Location: {$redirect_base}&msg=doc_fail#docs");
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$tmp   = $_FILES['doc']['tmp_name'];
$mime  = $finfo->file($tmp) ?: 'application/octet-stream';
$allowed = [
    'application/pdf','image/jpeg','image/png','image/webp','image/heic','image/heif',
    'application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'text/plain'
];
if (!in_array($mime, $allowed, true)) {
    header("Location: {$redirect_base}&msg=doc_tipo#docs");
    exit;
}

$orig_name = sanitizar_nome_arquivo((string)($_FILES['doc']['name'] ?? ''));

$bin = file_get_contents($tmp);
if ($bin === false) {
    header("Location: {$redirect_base}&msg=doc_fail#docs");
    exit;
}

// Nome de exibição (ponteiro no Postgres)
$display_name = sanitizar_nome_arquivo($customName, $orig_name);
if (strpos($display_name, '.') === false) {
    $display_name .= '.' . (UPLOAD_EXT_POR_MIME[$mime] ?? 'bin');
}

// Salva o arquivo no sistema de arquivos
$caminho_arquivo = store_file($bin, $orig_name, $mime, $assoc_id, $_SESSION['admin_id'] ?? null);
if (!$caminho_arquivo) {
    header("Location: {$redirect_base}&msg=doc_fail#docs");
    exit;
}

$pdo->prepare('INSERT INTO arquivos_assoc (associado_id, admin_id, nome_original, nome_fantasia, mime, tamanho, caminho_arquivo, obs) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute([
        $assoc_id,
        $_SESSION['admin_id'] ?? null,
        $orig_name,
        $display_name,
        $mime,
        $size,
        $caminho_arquivo,
        $obs !== '' ? $obs : null,
    ]);

header("Location: {$redirect_base}&msg=doc_ok#docs");
exit;
