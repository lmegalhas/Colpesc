<?php
require_once __DIR__ . '/../app/db.php';

header('Content-Type: application/json');

if (empty($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'nao_autenticado']);
    exit;
}

require_csrf_token();

// Contas somente leitura podem acompanhar o chat, mas não enviar mensagens
if (!can_edit()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'readonly']);
    exit;
}

$janela = 10;
$limite = 20;
$agora = time();
$_SESSION['chat_times'] = array_filter(
    $_SESSION['chat_times'] ?? [],
    fn($t) => ($agora - $t) < $janela
);
if (count($_SESSION['chat_times']) >= $limite) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'rate_limit']);
    exit;
}
$_SESSION['chat_times'][] = $agora;
session_write_close();

$mensagem = trim($_POST['mensagem'] ?? '');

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

$temArquivo = !empty($_FILES['arquivo']['tmp_name']) && ($_FILES['arquivo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;

if ($mensagem === '' && !$assocId && !$temArquivo) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'mensagem_vazia']);
    exit;
}

// Valida o anexo ANTES de gravar a mensagem, para não deixar mensagens órfãs
$anexo = null;
if ($temArquivo) {
    $erroAnexo = null;
    $size = (int)($_FILES['arquivo']['size'] ?? 0);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['arquivo']['tmp_name']) ?: 'application/octet-stream';
    $permitidos = [
        'application/pdf', 'image/jpeg', 'image/png', 'image/webp',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/plain',
    ];
    if (!$assocId) {
        $erroAnexo = 'assoc_obrigatorio_para_arquivo';
    } elseif (!in_array($mime, $permitidos, true)) {
        $erroAnexo = 'tipo_invalido';
    } elseif ($size <= 0 || $size > 15 * 1024 * 1024) {
        $erroAnexo = 'arquivo_grande';
    }
    if ($erroAnexo !== null) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => $erroAnexo]);
        exit;
    }
    $anexo = [
        'tmp'  => $_FILES['arquivo']['tmp_name'],
        'mime' => $mime,
        'size' => $size,
        'nome' => sanitizar_nome_arquivo((string)($_FILES['arquivo']['name'] ?? ''), 'arquivo'),
    ];
}

try {
    $path = null;
    if ($anexo) {
        $bin = file_get_contents($anexo['tmp']);
        $path = $bin === false ? null : store_file($bin, $anexo['nome'], $anexo['mime'], $assocId, (int)$_SESSION['admin_id']);
        if (!$path) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'falha_ao_salvar_arquivo']);
            exit;
        }
    }

    $pdo->beginTransaction();
    $stmt = $pdo->prepare("INSERT INTO chat_messages (admin_id, autor_nome, mensagem, associado_id, associado_nome, arquivo_path, arquivo_nome) VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id");
    $stmt->execute([
        $_SESSION['admin_id'],
        $_SESSION['admin_nome'] ?? 'Usuário',
        $mensagem,
        $assocId,
        $assocNome,
        $path,
        $anexo['nome'] ?? null,
    ]);
    $id = (int)$stmt->fetchColumn();

    if ($anexo) {
        $pdo->prepare("INSERT INTO arquivos_assoc (associado_id, admin_id, nome_original, nome_fantasia, mime, tamanho, caminho_arquivo) VALUES (?, ?, ?, ?, ?, ?, ?)")
            ->execute([$assocId, (int)$_SESSION['admin_id'], $anexo['nome'], $anexo['nome'], $anexo['mime'], $anexo['size'], $path]);
    }
    $pdo->commit();

    echo json_encode(['ok' => true, 'id' => $id]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    if (!empty($path)) { delete_file($path, (int)$assocId); }
    error_log('chat_send: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'erro_interno']);
}
