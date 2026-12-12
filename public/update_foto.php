<?php
require_once __DIR__ . '/../app/db.php';

if (empty($_SESSION['admin_id'])) { header('Location: login.php'); exit; }
if (is_readonly()) { header('Location: pasta_associado.php?msg=readonly'); exit; }

require_csrf_token();

$assoc_id = isset($_POST['assoc_id']) && ctype_digit($_POST['assoc_id']) ? (int)$_POST['assoc_id'] : 0;
if ($assoc_id <= 0) { header('Location: index.php'); exit; }

// Verifica se associado existe
$chk = $pdo->prepare('SELECT id FROM associados WHERE id = ?');
$chk->execute([$assoc_id]);
if (!$chk->fetchColumn()) { header('Location: index.php'); exit; }

if (empty($_FILES['foto']['name']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
    header("Location: pasta_associado.php?id={$assoc_id}&msg=foto_fail");
    exit;
}

$tmp  = $_FILES['foto']['tmp_name'];
$size = (int)($_FILES['foto']['size'] ?? 0);

if ($size <= 0 || $size > 5 * 1024 * 1024) {
    header("Location: pasta_associado.php?id={$assoc_id}&msg=foto_fail");
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = $finfo->file($tmp) ?: '';
if (!in_array($mime, ['image/jpeg','image/png','image/webp'], true)) {
    header("Location: pasta_associado.php?id={$assoc_id}&msg=foto_fail");
    exit;
}

$imgData = file_get_contents($tmp);
$img = @imagecreatefromstring($imgData);
if ($img === false) {
    header("Location: pasta_associado.php?id={$assoc_id}&msg=foto_fail");
    exit;
}

assoc_dir_ensure($assoc_id);
$dest = assoc_dir($assoc_id) . 'foto.png';
imagepng($img, $dest);
imagedestroy($img);

if (!is_file($dest)) {
    header("Location: pasta_associado.php?id={$assoc_id}&msg=foto_fail");
    exit;
}

$pdo->prepare("UPDATE associados SET foto = ? WHERE id = ?")
    ->execute(['uploads/associados/' . $assoc_id . '/foto.png', $assoc_id]);

header("Location: pasta_associado.php?id={$assoc_id}&msg=foto_ok");
exit;
