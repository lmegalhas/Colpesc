<?php
require_once __DIR__ . '/../app/db.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}
if (is_readonly()) {
    header('Location: cadastro.php?id=' . urlencode($_POST['assoc_id'] ?? '') . '&msg=readonly');
    exit;
}

$assoc_id = isset($_POST['assoc_id']) && ctype_digit($_POST['assoc_id']) ? (int)$_POST['assoc_id'] : 0;
$doc_id   = isset($_POST['doc_id'])   && ctype_digit($_POST['doc_id'])   ? (int)$_POST['doc_id']   : 0;
$new_name = trim($_POST['new_name'] ?? '');

if ($assoc_id <= 0 || $doc_id <= 0) {
    header('Location: index.php');
    exit;
}
if ($new_name === '') {
    header("Location: cadastro.php?id={$assoc_id}&msg=doc_nome_vazio#docs");
    exit;
}

$st = $pdo->prepare('SELECT caminho_arquivo, nome_original, nome_fantasia FROM arquivos_assoc WHERE id = ? AND associado_id = ?');
$st->execute([$doc_id, $assoc_id]);
$doc = $st->fetch();
if (!$doc) {
    header("Location: cadastro.php?id={$assoc_id}&msg=doc_notfound#docs");
    exit;
}

$base_name = basename($new_name);
$base_name = preg_replace('/[\r\n\\\/:"\*\?\<\>\|]+/', '_', $base_name);
if ($base_name === '') { $base_name = $doc['nome_fantasia'] ?: ($doc['nome_original'] ?: 'documento'); }
if (strpos($base_name, '.') === false && strpos($doc['nome_original'], '.') !== false) {
    $ext = pathinfo($doc['nome_original'], PATHINFO_EXTENSION);
    if ($ext !== '') { $base_name .= '.' . $ext; }
}
if (strlen($base_name) > 140) {
    $base_name = substr($base_name, 0, 140);
}

// Atualiza nome fantasia; se a coluna não existir, cai para nome_original
try {
    $upd = $pdo->prepare('UPDATE arquivos_assoc SET nome_fantasia = ? WHERE id = ? AND associado_id = ?');
    $upd->execute([$base_name, $doc_id, $assoc_id]);
    $ok = $upd->rowCount();
} catch (Throwable $e) {
    // Fallback: mantém compatibilidade com bancos sem a coluna ainda migrada
    $upd = $pdo->prepare('UPDATE arquivos_assoc SET nome_original = ? WHERE id = ? AND associado_id = ?');
    $upd->execute([$base_name, $doc_id, $assoc_id]);
    $ok = $upd->rowCount();
}

if ($ok === 0) {
    header("Location: cadastro.php?id={$assoc_id}&msg=doc_notfound#docs");
    exit;
}

header("Location: cadastro.php?id={$assoc_id}&msg=doc_ren#docs");
exit;
