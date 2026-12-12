<?php
require_once __DIR__ . '/../app/db.php';

// Exclusivo para super admin
if (empty($_SESSION['admin_id']) || empty($_SESSION['is_super'])) {
    http_response_code(403);
    exit('Acesso negado.');
}

require_csrf_token();

$assoc_id = isset($_POST['assoc_id']) && ctype_digit($_POST['assoc_id']) ? (int)$_POST['assoc_id'] : 0;
if ($assoc_id <= 0) { header('Location: index.php'); exit; }

// Verifica se associado existe
$chk = $pdo->prepare('SELECT id FROM associados WHERE id = ?');
$chk->execute([$assoc_id]);
if (!$chk->fetchColumn()) { header('Location: index.php'); exit; }

// Carrega todos os caminhos de arquivos para remover os arquivos físicos
$arqs = $pdo->prepare('SELECT caminho_arquivo FROM arquivos_assoc WHERE associado_id = ?');
$arqs->execute([$assoc_id]);
foreach ($arqs->fetchAll(PDO::FETCH_COLUMN) as $caminho_arquivo) {
    if ($caminho_arquivo !== '') {
        delete_file($caminho_arquivo, $assoc_id);
    }
}

// Remove todos os registros do banco
$pdo->prepare('DELETE FROM arquivos_assoc WHERE associado_id = ?')->execute([$assoc_id]);

header("Location: pasta_associado.php?id={$assoc_id}&msg=doc_del_all");
exit;
