<?php
require_once __DIR__ . '/../app/db.php';
// Marca término da sessão atual para auditoria
$sid = session_id();
if ($sid) {
	try {
		$pdo->prepare("UPDATE admin_sessions SET logout_at = NOW() WHERE session_id = ?")
			->execute([$sid]);
	} catch (Exception $e) {
		// ignora falha silenciosamente
	}
}

$_SESSION = [];
session_destroy();
header('Location: login.php');
exit;
