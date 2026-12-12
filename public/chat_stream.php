<?php
require_once __DIR__ . '/../app/db.php';

if (empty($_SESSION['admin_id'])) {
    http_response_code(401);
    exit('nao_autenticado');
}

// Libera o lock de sessão para não travar outras páginas enquanto o SSE fica aberto
session_write_close();

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');

ignore_user_abort(true);
set_time_limit(0);

$lastId = 0;
if (!empty($_SERVER['HTTP_LAST_EVENT_ID']) && ctype_digit($_SERVER['HTTP_LAST_EVENT_ID'])) {
    $lastId = (int)$_SERVER['HTTP_LAST_EVENT_ID'];
} elseif (!empty($_GET['last_id']) && ctype_digit((string)$_GET['last_id'])) {
    $lastId = (int)$_GET['last_id'];
}

// Envia retry para clientes re-tentarem rápido
echo "retry: 3000\n\n";
@ob_flush();
@flush();

$startedAt = microtime(true);
$heartbeatEvery = 15; // segundos
$lastBeat = $startedAt;

while (true) {
    $msgs = [];

    if ($lastId === 0) {
        // Carrega histórico inicial (últimos 50) para não inundar com tudo
        $sql = "SELECT * FROM (SELECT id, autor_nome, mensagem, criado_em, admin_id, associado_id, associado_nome, arquivo_path, arquivo_nome FROM chat_messages ORDER BY id DESC LIMIT 50) sub ORDER BY id ASC";
        $stmt = $pdo->query($sql);
        $msgs = $stmt->fetchAll();
    } else {
        $stmt = $pdo->prepare("SELECT id, autor_nome, mensagem, criado_em, admin_id, associado_id, associado_nome, arquivo_path, arquivo_nome FROM chat_messages WHERE id > ? ORDER BY id ASC LIMIT 100");
        $stmt->execute([$lastId]);
        $msgs = $stmt->fetchAll();
    }

    foreach ($msgs as $m) {
        $lastId = (int)$m['id'];
        $payload = [
            'id'             => $lastId,
            'autor'          => $m['autor_nome'],
            'mensagem'       => $m['mensagem'],
            'criado_em'      => $m['criado_em'],
            'is_me'          => ((int)$m['admin_id'] === (int)($_SESSION['admin_id'] ?? 0)),
            'associado_id'   => $m['associado_id'] ?? null,
            'associado_nome' => $m['associado_nome'] ?? null,
            'arquivo_path'   => $m['arquivo_path'] ?? null,
            'arquivo_nome'   => $m['arquivo_nome'] ?? null,
        ];
        echo 'id: ' . $lastId . "\n";
        echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n\n";
    }

    @ob_flush();
    @flush();

    if (connection_aborted()) {
        break;
    }

    $now = microtime(true);
    if ($now - $startedAt > 25) { // mantém conexões curtas para evitar timeouts do servidor
        break;
    }

    if ($now - $lastBeat >= $heartbeatEvery) {
        echo ": heartbeat\n\n";
        @ob_flush();
        @flush();
        $lastBeat = $now;
    }

    sleep(1);
}
