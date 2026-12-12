<?php
require_once __DIR__ . '/../app/db.php';

if (empty($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'nao_autenticado']);
    exit;
}

header('Content-Type: application/json');
require_csrf_token();
// Libera lock de sessão após validar (não precisa mantê-la aberta durante o envio)
session_write_close();

$mensagem = trim($_POST['mensagem'] ?? '');

// Rate limit simples (janela curta, limite alto)
$janela = 10; // segundos
$limite = 20; // mensagens por janela
$agora = time();
$_SESSION['chat_times'] = array_filter($_SESSION['chat_times'] ?? [], fn($t) => ($agora - $t) < $janela);
if (count($_SESSION['chat_times']) >= $limite) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'rate_limit']);
    exit;
}

// Limita tamanho e quebra linhas extras
$mensagem = mb_substr($mensagem, 0, 800);
$mensagem = preg_replace('/\r\n?/', "\n", $mensagem);

$assocId = null;
$assocNome = null;
$assocRaw = trim($_POST['associado_id'] ?? '');
if ($assocRaw !== '' && ctype_digit($assocRaw)) {
    $assocId = (int)$assocRaw;
    $stmtA = $pdo->prepare("SELECT id, nome, matricula FROM associados WHERE id = ?");
    $stmtA->execute([$assocId]);
    if ($assoc = $stmtA->fetch()) {
        $mat = $assoc['matricula'] ?: str_pad($assoc['id'], 4, '0', STR_PAD_LEFT);
        $assocNome = $assoc['nome'] . ' (' . $mat . ')';
    } else {
        $assocId = null;
    }
}

if ($mensagem === '' && !$assocId && empty($_FILES['arquivo']['tmp_name'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'mensagem_vazia']);
    exit;
}

try {
    $stmt = $pdo->prepare("INSERT INTO chat_messages (admin_id, autor_nome, mensagem, associado_id, associado_nome) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([
        $_SESSION['admin_id'],
        $_SESSION['admin_nome'] ?? 'Usuário',
        $mensagem,
        $assocId,
        $assocNome
    ]);
    $_SESSION['chat_times'][] = $agora;
    $id = (int)$pdo->lastInsertId();

    // Arquivo anexado ao chat
    if (!empty($_FILES['arquivo']['tmp_name']) && $_FILES['arquivo']['error'] === UPLOAD_ERR_OK) {
        if (!$assocId) {
            echo json_encode(['ok' => false, 'error' => 'assoc_obrigatorio_para_arquivo']);
            exit;
        }
        $finfo   = new finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($_FILES['arquivo']['tmp_name']) ?: 'application/octet-stream';
        $allowed = [
            'application/pdf', 'image/jpeg', 'image/png', 'image/webp',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'text/plain',
        ];
        if (!in_array($mime, $allowed, true)) {
            echo json_encode(['ok' => false, 'error' => 'tipo_invalido']);
            exit;
        }
        $size = (int)$_FILES['arquivo']['size'];
        if ($size <= 0 || $size > 15 * 1024 * 1024) {
            echo json_encode(['ok' => false, 'error' => 'arquivo_grande']);
            exit;
        }
        $bin      = file_get_contents($_FILES['arquivo']['tmp_name']);
        $origName = basename($_FILES['arquivo']['name'] ?? 'arquivo');
        if ($origName === '') { $origName = 'arquivo'; }
        $path = store_file($bin, $origName, $mime, $assocId, (int)$_SESSION['admin_id']);
        if ($path) {
            $pdo->prepare("UPDATE chat_messages SET arquivo_path = ?, arquivo_nome = ? WHERE id = ?")
                ->execute([$path, $origName, $id]);
            $pdo->prepare("INSERT INTO arquivos_assoc (associado_id, admin_id, nome_original, nome_fantasia, mime, tamanho, caminho_arquivo) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$assocId, (int)$_SESSION['admin_id'], $origName, $origName, $mime, $size, $path]);
        }
    }

    echo json_encode(['ok' => true, 'id' => $id]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'erro_interno']);
}
