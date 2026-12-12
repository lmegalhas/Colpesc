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

$assoc_id = isset($_POST['assoc_id']) && ctype_digit($_POST['assoc_id']) ? (int)$_POST['assoc_id'] : 0;
$doc_id   = isset($_POST['doc_id'])   && ctype_digit($_POST['doc_id'])   ? (int)$_POST['doc_id']   : 0;

if ($assoc_id <= 0 || $doc_id <= 0) {
    header('Location: index.php');
    exit;
}

$st = $pdo->prepare('SELECT caminho_arquivo FROM arquivos_assoc WHERE id = ? AND associado_id = ?');
$st->execute([$doc_id, $assoc_id]);
$doc = $st->fetch();
if (!$doc) {
    header("Location: cadastro.php?id={$assoc_id}&msg=doc_notfound#docs");
    exit;
}

if (!empty($doc['caminho_arquivo'])) {
    delete_file($doc['caminho_arquivo'], $assoc_id);
}

$pdo->prepare('DELETE FROM arquivos_assoc WHERE id = ? AND associado_id = ?')->execute([$doc_id, $assoc_id]);

$source = trim($_POST['source'] ?? '');
if ($source === 'pasta') {
    header("Location: pasta_associado.php?id={$assoc_id}&msg=doc_del");
} else {
    header("Location: cadastro.php?id={$assoc_id}&msg=doc_del#docs");
}
exit;
