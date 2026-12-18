<?php
require_once __DIR__ . '/../app/db.php';

// Bloqueia acesso se não for super admin autenticado via login dedicado
if (empty($_SESSION['super_admin_id'])) {
    header('Location: login_super.php');
    exit;
}

$msg_ok = '';
$msg_err = '';
$csrf_token = get_csrf_token();

// Mensagens via redirect
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'encerrada') {
        $msg_ok = 'Sessão encerrada com sucesso.';
    } elseif ($_GET['msg'] === 'nao_encontrada') {
        $msg_err = 'Sessão não encontrada ou já encerrada.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    // Ações destrutivas
    if (!empty($_POST['acao_admin'])) {
        $acao = $_POST['acao_admin'];
        $senha_confirm = trim($_POST['senha_confirm'] ?? '');
        if ($senha_confirm === '') {
            $msg_err = 'Informe sua senha para confirmar a ação.';
        } else {
            $hash = $pdo->prepare("SELECT senha FROM admins WHERE id = ?");
            $hash->execute([$_SESSION['admin_id']]);
            $hash = $hash->fetchColumn();
            if (!$hash || !password_verify($senha_confirm, $hash)) {
                $msg_err = 'Senha incorreta. Ação cancelada.';
            } else {
                try {
                    if ($acao === 'wipe_docs') {
                        // Apaga arquivos físicos de uploads/associados/*/docs/ antes do TRUNCATE
                        $ids_arqs = $pdo->query("SELECT caminho_arquivo FROM arquivos_assoc")->fetchAll(PDO::FETCH_COLUMN);
                        foreach ($ids_arqs as $caminho_arquivo) {
                            $fpath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public'
                                   . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $caminho_arquivo);
                            if (is_file($fpath)) { @unlink($fpath); }
                        }
                        $pdo->exec("TRUNCATE TABLE documentos, arquivos_assoc RESTART IDENTITY CASCADE");
                        $msg_ok = 'Histórico de documentos e arquivos enviados excluídos com sucesso.';
                    } elseif ($acao === 'wipe_assoc') {
                        $pdo->beginTransaction();
                        // Trunca as duas tabelas juntas para respeitar FKs (documentos -> associados)
                        $ids_assoc = $pdo->query("SELECT id FROM associados")->fetchAll(PDO::FETCH_COLUMN);
                        $pdo->exec("TRUNCATE TABLE documentos, associados RESTART IDENTITY CASCADE");
                        $pdo->commit();
                        // Remove fotos e documentos enviados, que ficariam órfãos no disco
                        foreach ($ids_assoc as $id_assoc) {
                            delete_assoc_dir((int)$id_assoc);
                        }
                        $msg_ok = 'Todos os associados e documentos foram excluídos.';
                    } elseif ($acao === 'drop_db') {
                        $confirm = trim($_POST['confirm_text'] ?? '');
                        if ($confirm !== 'APAGAR TUDO') {
                            $msg_err = 'Digite APAGAR TUDO para confirmar o DROP.';
                        } else {
                            // DERRUBA TODO O ESQUEMA public. Próximo acesso recria tabelas via db.php
                            $pdo->exec("DROP SCHEMA IF EXISTS public CASCADE;");
                            $pdo->exec("CREATE SCHEMA public;");
                            $pdo->exec('GRANT ALL ON SCHEMA public TO "' . str_replace('"', '""', $db_user) . '";');
                            $pdo->exec("GRANT ALL ON SCHEMA public TO public;");
                            session_destroy();
                            header('Location: login.php');
                            exit;
                        }
                    }
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) { $pdo->rollBack(); }
                    error_log('painel_admin ' . $acao . ': ' . $e->getMessage());
                    $msg_err = 'Erro ao executar a ação. Detalhes registrados no log do servidor.';
                }
            }
        }
    }
    // Bloquear / desbloquear IP
    elseif (isset($_POST['ip_addr'])) {
        $ip_addr = trim($_POST['ip_addr'] ?? '');
        $motivo  = trim($_POST['ip_motivo'] ?? '');
        if ($ip_addr === '') {
            $msg_err = 'Informe um IP para bloquear.';
        } elseif (!filter_var($ip_addr, FILTER_VALIDATE_IP)) {
            $msg_err = 'IP inválido. Use formato IPv4/IPv6 (sem CIDR).';
        } else {
            $stmt = $pdo->prepare("INSERT INTO blocked_ips (ip, motivo, criado_em) VALUES (?, ?, NOW()) ON CONFLICT (ip) DO UPDATE SET motivo = EXCLUDED.motivo, criado_em = NOW()");
            $stmt->execute([$ip_addr, $motivo]);
            $msg_ok = 'IP bloqueado/atualizado.';
        }
    }
    elseif (isset($_POST['remover_ip']) && ctype_digit((string)$_POST['remover_ip'])) {
        $id_ip = (int)$_POST['remover_ip'];
        $pdo->prepare("DELETE FROM blocked_ips WHERE id = ?")
            ->execute([$id_ip]);
        $msg_ok = 'IP removido da lista de bloqueio.';
    }
    // Atualização de permissões (somente super)
    elseif (isset($_POST['permissao']) && is_array($_POST['permissao'])) {
        foreach ($_POST['permissao'] as $id => $nivel) {
            if (!ctype_digit((string)$id)) { continue; }
            $nivel = $nivel === 'read' ? 'read' : 'edit';
            $stmt = $pdo->prepare("UPDATE admins SET permissao = ? WHERE id = ?");
            $stmt->execute([$nivel, (int)$id]);
        }
        $msg_ok = 'Permissões atualizadas.';
    }
    // Encerrar sessão específica (super admin)
    elseif (isset($_POST['encerrar_sessao']) && ctype_digit((string)$_POST['encerrar_sessao'])) {
        $sess_id = (int)$_POST['encerrar_sessao'];
        $st = $pdo->prepare("UPDATE admin_sessions SET logout_at = NOW() WHERE id = ? AND logout_at IS NULL");
        $st->execute([$sess_id]);

        if ($st->rowCount() === 0) {
            // Já estava encerrada? Trata como sucesso silencioso para tirar da lista
            $chk = $pdo->prepare("SELECT 1 FROM admin_sessions WHERE id = ? LIMIT 1");
            $chk->execute([$sess_id]);
            if ($chk->fetchColumn()) {
                header('Location: painel_admin.php?msg=encerrada');
                exit;
            }
            header('Location: painel_admin.php?msg=nao_encontrada');
            exit;
        }

        header('Location: painel_admin.php?msg=encerrada');
        exit;
    }
}

$admins     = $pdo->query("SELECT id, nome, login, is_super, permissao, criado_em FROM admins ORDER BY nome")->fetchAll();
$qt_admins  = count($admins);
$qt_assoc   = (int)$pdo->query("SELECT COUNT(*) FROM associados")->fetchColumn();
$qt_docs    = (int)$pdo->query("SELECT COUNT(*) FROM documentos")->fetchColumn();

// Estatísticas de backup (conta arquivos em /backups/ e pega o mais recente)
$dir_bk     = __DIR__ . '/backups';
$bk_files   = is_dir($dir_bk) ? (glob($dir_bk . '/backup_*.sql') ?: []) : [];
$qt_backups = count($bk_files);
$latest_ts  = 0;
foreach ($bk_files as $f) {
    $ts = @filemtime($f);
    if ($ts && $ts > $latest_ts) { $latest_ts = $ts; }
}
// Fallback para backup.sql na raiz
if (file_exists(__DIR__ . '/backup.sql')) {
    $qt_backups = max($qt_backups, 1);
    $ts = filemtime(__DIR__ . '/backup.sql');
    if ($ts > $latest_ts) { $latest_ts = $ts; }
}
$ultimo_bk = $latest_ts ? date('d/m/Y H:i', $latest_ts) : 'Nunca gerado';
$super_nome = $_SESSION['admin_nome'] ?? 'Administrador';

// IPs bloqueados
$blocked_ips = $pdo->query("SELECT * FROM blocked_ips ORDER BY criado_em DESC, id DESC")->fetchAll();

// Sessões ativas e histórico
$janela_min = 20; // minutos
$stActive = $pdo->prepare("SELECT s.*, a.nome, a.login FROM admin_sessions s JOIN admins a ON a.id = s.admin_id WHERE (s.logout_at IS NULL) AND s.last_seen >= NOW() - INTERVAL '{$janela_min} minutes' ORDER BY s.last_seen DESC");
$stActive->execute();
$active_sessions = $stActive->fetchAll();
$qt_sessoes_ativas = count($active_sessions);

$historico_sessions = $pdo->query("SELECT s.*, a.nome, a.login FROM admin_sessions s JOIN admins a ON a.id = s.admin_id ORDER BY s.created_at DESC LIMIT 30")->fetchAll();

include __DIR__ . '/../app/sidebar.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="favicon.ico">
    <title>Painel do Sistema — Colônia Z-35</title>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Noto+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
    <style>
        .sys-grid { display:grid; grid-template-columns: repeat(auto-fit,minmax(240px,1fr)); gap:16px; margin:18px 0; }
        .sys-card { background:#fff; border:1px solid var(--border); border-radius:var(--radius); padding:18px; display:flex; align-items:center; gap:14px; }
        .sys-icon { width:44px; height:44px; border-radius:12px; display:flex; align-items:center; justify-content:center; color:#fff; font-size:18px; }
        .sys-icon.blue { background:#1d4ed8; }
        .sys-icon.green { background:#15803d; }
        .sys-icon.orange { background:#c2410c; }
        .sys-icon.gray { background:#111827; }
        .sys-icon.purple { background:#6b21a8; }
        .sys-card strong { display:block; font-size:16px; }
        .sys-actions { display:grid; grid-template-columns: repeat(auto-fit,minmax(260px,1fr)); gap:14px; margin-top:14px; }
        .sys-action { background:#0f172a; color:#e5e7eb; padding:14px 16px; border-radius:var(--radius); display:flex; justify-content:space-between; align-items:center; text-decoration:none; border:1px solid #1f2937; transition:transform .08s ease, box-shadow .08s ease; }
        .sys-action:hover { transform:translateY(-1px); box-shadow:0 8px 20px rgba(0,0,0,0.08); }
        .sys-action span { display:block; font-size:13px; color:#cbd5e1; }
        .sys-warning { background:#fefce8; border:1px solid #fef08a; color:#854d0e; padding:14px; border-radius:10px; margin-top:18px; display:flex; gap:10px; align-items:flex-start; }
        .perm-card { margin-top:20px; background:#fff; border:1px solid var(--border); border-radius:var(--radius); overflow:hidden; }
        .perm-head { padding:14px 18px; background:#f9fafb; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; gap:10px; }
        .perm-table { width:100%; border-collapse:collapse; }
        .perm-table th, .perm-table td { padding:10px 12px; border-bottom:1px solid #f3f4f6; text-align:left; }
        .perm-table th { background:#f9fafb; font-size:13px; text-transform:uppercase; letter-spacing:.02em; }
        .badge-super { background:#1d4ed8; color:#fff; padding:2px 8px; border-radius:12px; font-size:11px; }
        .badge-read { background:#e0f2fe; color:#075985; padding:2px 8px; border-radius:12px; font-size:11px; }
        .badge-edit { background:#ecfdf3; color:#166534; padding:2px 8px; border-radius:12px; font-size:11px; }
        .reports-grid { display:grid; grid-template-columns: repeat(auto-fit,minmax(220px,1fr)); gap:12px; margin-top:14px; }
        .report-link { display:flex; align-items:center; gap:10px; padding:12px 14px; background:#fff; border:1px solid var(--border); border-radius:var(--radius); text-decoration:none; color:#111827; }
        .report-link i { color:#0f172a; }
        .report-link small { color:#6b7280; display:block; margin-top:2px; }
        .sess-card { margin-top:16px; background:#fff; border:1px solid var(--border); border-radius:var(--radius); overflow:hidden; }
        .sess-head { padding:12px 16px; display:flex; align-items:center; justify-content:space-between; gap:10px; background:#f9fafb; border-bottom:1px solid var(--border); }
        .sess-table { width:100%; border-collapse:collapse; }
        .sess-table th, .sess-table td { padding:10px 12px; border-bottom:1px solid #f3f4f6; text-align:left; }
        .sess-table th { background:#fff; font-size:12px; text-transform:uppercase; letter-spacing:.02em; color:#6b7280; }
        .pill { display:inline-flex; align-items:center; gap:6px; padding:4px 8px; border-radius:999px; font-size:12px; }
        .pill.green { background:#ecfdf3; color:#166534; }
        .pill.gray { background:#f3f4f6; color:#374151; }
        .pill.red { background:#fef2f2; color:#991b1b; }
        .danger-card { background:#fef2f2; border:1px solid #fecdd3; border-radius:var(--radius); padding:16px; margin-top:16px; }
        .danger-card h4 { margin:0 0 10px; color:#991b1b; display:flex; align-items:center; gap:8px; }
        .danger-actions { display:flex; flex-wrap:wrap; gap:10px; }
        .btn-danger { background:#b91c1c; color:#fff; border:1px solid #991b1b; }
        .btn-danger:hover { background:#991b1b; }
    </style>
<link rel="manifest" href="site.webmanifest">
<meta name="theme-color" content="#0b3d24">
</head>
<body>

<div class="main">
    <header class="topbar">
        <div class="topbar-brand">
            <div class="topbar-hf">Z-35</div>
            <span class="topbar-title">PAINEL DO SISTEMA — ACESSO SUPER ADMIN</span>
        </div>
        <div class="topbar-actions">
            <button type="button" class="theme-toggle" onclick="toggleTheme()" aria-pressed="false" title="Modo escuro" aria-label="Modo escuro">
                <i class="fas fa-moon"></i>
            </button>
            <div class="topbar-user">
                <div class="user-avatar"><i class="fas fa-user-shield"></i></div>
                <?= htmlspecialchars(strtoupper($super_nome)) ?>
            </div>
        </div>
    </header>

    <div class="content">
        <div class="page-header-row">
            <div>
                <h2 class="page-title-h2"><i class="fas fa-screwdriver-wrench"></i> Controle do Sistema</h2>
                <p class="page-subtitle-p">Área crítica: somente o administrador principal pode acessar.</p>
            </div>
            <div class="actions">
                <a href="logout.php" class="btn btn-outline"><i class="fas fa-sign-out-alt"></i> Sair</a>
                <a href="index.php" class="btn btn-success"><i class="fas fa-arrow-right"></i> Ir para o sistema</a>
            </div>
        </div>

        <?php if ($msg_ok): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg_ok) ?></div>
        <?php endif; ?>
        <?php if ($msg_err): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($msg_err) ?></div>
        <?php endif; ?>

        <div class="sys-grid">
            <div class="sys-card">
                <div class="sys-icon blue"><i class="fas fa-user-shield"></i></div>
                <div>
                    <strong><?= $qt_admins ?> administradores</strong>
                    <small>Inclui super e administradores comuns</small>
                </div>
            </div>
            <div class="sys-card">
                <div class="sys-icon green"><i class="fas fa-users"></i></div>
                <div>
                    <strong><?= $qt_assoc ?> associados</strong>
                    <small>Cadastro ativo na base</small>
                </div>
            </div>
            <div class="sys-card">
                <div class="sys-icon orange"><i class="fas fa-file-alt"></i></div>
                <div>
                    <strong><?= $qt_docs ?> documentos</strong>
                    <small>Gerados e armazenados</small>
                </div>
            </div>
            <div class="sys-card">
                <div class="sys-icon gray"><i class="fas fa-database"></i></div>
                <div>
                    <strong><?= $qt_backups ?> backup(s)</strong>
                    <small>Último: <?= htmlspecialchars($ultimo_bk) ?></small>
                </div>
            </div>
            <div class="sys-card">
                <div class="sys-icon purple"><i class="fas fa-desktop"></i></div>
                <div>
                    <strong><?= $qt_sessoes_ativas ?> máquina(s) conectada(s)</strong>
                    <small>Janela de <?= $janela_min ?> minutos para considerar ativo</small>
                </div>
            </div>
        </div>

        <h3 class="page-title-h2" style="font-size:18px;margin-top:10px"><i class="fas fa-terminal"></i> Ações críticas</h3>
        <div class="sys-actions">
            <a class="sys-action" href="admins.php">
                <div>
                    <strong>Gerenciar administradores</strong>
                    <span>Incluir, editar ou remover acessos</span>
                </div>
                <i class="fas fa-user-gear"></i>
            </a>
            <a class="sys-action" href="backup.php">
                <div>
                    <strong>Backup do banco</strong>
                    <span>Gerar e baixar cópia de segurança</span>
                </div>
                <i class="fas fa-database"></i>
            </a>
            <a class="sys-action" href="setup_banco.sql">
                <div>
                    <strong>Script de estrutura</strong>
                    <span>DDL referência do banco (somente leitura)</span>
                </div>
                <i class="fas fa-file-code"></i>
            </a>
            <a class="sys-action" href="documentos.php">
                <div>
                    <strong>Histórico de documentos</strong>
                    <span>Auditoria rápida dos registros</span>
                </div>
                <i class="fas fa-history"></i>
            </a>
        </div>

        <div class="perm-card">
            <div class="perm-head">
                <div><i class="fas fa-user-lock"></i> Permissões de administradores</div>
                <div class="badge-read">somente leitura</div>
            </div>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <table class="perm-table">
                    <thead>
                        <tr>
                            <th>Administrador</th>
                            <th>Login</th>
                            <th>Criado em</th>
                            <th style="width:220px">Permissão</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($admins as $adm): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars($adm['nome']) ?>
                                <?php if ($adm['is_super']): ?>
                                    <span class="badge-super">SUPER</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($adm['login']) ?></td>
                            <td><?= $adm['criado_em'] ? date('d/m/Y', strtotime($adm['criado_em'])) : '—' ?></td>
                            <td>
                                <?php if ($adm['is_super']): ?>
                                    <span class="badge-edit">Edição total</span>
                                <?php else: ?>
                                    <label style="margin-right:10px;display:inline-flex;align-items:center;gap:4px">
                                        <input type="radio" name="permissao[<?= $adm['id'] ?>]" value="edit" <?= ($adm['permissao'] ?? 'edit') === 'edit' ? 'checked' : '' ?>> Edição
                                    </label>
                                    <label style="display:inline-flex;align-items:center;gap:4px">
                                        <input type="radio" name="permissao[<?= $adm['id'] ?>]" value="read" <?= ($adm['permissao'] ?? 'edit') === 'read' ? 'checked' : '' ?>> Somente leitura
                                    </label>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div style="padding:12px 16px; display:flex; justify-content:flex-end; gap:10px;">
                    <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Salvar permissões</button>
                </div>
            </form>
        </div>

        <h3 class="page-title-h2" style="font-size:18px;margin-top:16px"><i class="fas fa-clipboard-list"></i> Listas e relatórios</h3>
        <div class="reports-grid">
            <a class="report-link" href="index.php">
                <i class="fas fa-users"></i>
                <div>
                    <strong>Lista de associados</strong>
                    <small>Consultar base completa</small>
                </div>
            </a>
            <a class="report-link" href="relatorios.php">
                <i class="fas fa-clipboard-list"></i>
                <div>
                    <strong>Relatórios por período</strong>
                    <small>Ativos e contatos por data inicial</small>
                </div>
            </a>
            <a class="report-link" href="aniversariantes.php">
                <i class="fas fa-cake-candles"></i>
                <div>
                    <strong>Aniversariantes</strong>
                    <small>Relatório mensal automático</small>
                </div>
            </a>
            <a class="report-link" href="documentos.php">
                <i class="fas fa-file-alt"></i>
                <div>
                    <strong>Documentos gerados</strong>
                    <small>Histórico e auditoria</small>
                </div>
            </a>
            <a class="report-link" href="backup.php">
                <i class="fas fa-database"></i>
                <div>
                    <strong>Exportar backup</strong>
                    <small>Cópia do banco em SQL</small>
                </div>
            </a>
        </div>

        <div class="sys-warning">
            <i class="fas fa-triangle-exclamation"></i>
            <div>
                <strong>Responsabilidade do super administrador</strong><br>
                Manter as credenciais seguras, gerar backups frequentes e revisar usuários ativos.
            </div>
        </div>

        <div class="sess-card" style="margin-top:14px">
            <div class="sess-head">
                <div><i class="fas fa-ban"></i> Bloqueio de IP</div>
            </div>
            <div style="padding:14px 16px; display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end; border-bottom:1px solid var(--border)">
                <form method="post" style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; width:100%">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <div style="flex:1; min-width:200px">
                        <label style="display:block; font-size:12px; color:#6b7280; margin-bottom:4px">IP para bloquear (IPv4 ou IPv6)</label>
                        <input type="text" name="ip_addr" class="form-input" placeholder="ex: 192.168.0.10" required>
                    </div>
                    <div style="flex:2; min-width:260px">
                        <label style="display:block; font-size:12px; color:#6b7280; margin-bottom:4px">Motivo (opcional)</label>
                        <input type="text" name="ip_motivo" class="form-input" placeholder="Ex: uso indevido ou brute force">
                    </div>
                    <div>
                        <button class="btn btn-danger" type="submit"><i class="fas fa-ban"></i> Bloquear IP</button>
                    </div>
                </form>
            </div>
            <div class="table-wrapper" style="overflow-x:auto">
                <table class="sess-table">
                    <thead>
                        <tr>
                            <th>IP</th>
                            <th>Motivo</th>
                            <th>Desde</th>
                            <th style="width:120px">Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($blocked_ips)): ?>
                            <tr><td colspan="4" style="color:#6b7280">Nenhum IP bloqueado.</td></tr>
                        <?php else: ?>
                            <?php foreach ($blocked_ips as $ip): ?>
                                <tr>
                                    <td><?= htmlspecialchars($ip['ip']) ?></td>
                                    <td><?= $ip['motivo'] ? htmlspecialchars($ip['motivo']) : '—' ?></td>
                                    <td><?= $ip['criado_em'] ? date('d/m/Y H:i', strtotime($ip['criado_em'])) : '—' ?></td>
                                    <td>
                                        <form method="post" onsubmit="return confirm('Remover este IP da lista de bloqueio?');" style="margin:0">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="remover_ip" value="<?= (int)$ip['id'] ?>">
                                            <button class="btn btn-outline" type="submit" style="padding:6px 10px;font-size:12px"><i class="fas fa-trash"></i> Remover</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="sess-card">
            <div class="sess-head">
                <div><i class="fas fa-desktop"></i> Sessões ativas (janela <?= $janela_min ?> min)</div>
                <span class="pill <?= $qt_sessoes_ativas > 0 ? 'green' : 'gray' ?>">Ativas: <?= $qt_sessoes_ativas ?></span>
            </div>
            <div class="table-wrapper" style="overflow-x:auto">
                <table class="sess-table">
                    <thead>
                        <tr>
                            <th>Admin</th>
                            <th>Login</th>
                            <th>IP</th>
                            <th>Início</th>
                            <th>Última atividade</th>
                            <th>Agente</th>
                            <th>Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($active_sessions)): ?>
                            <tr><td colspan="7" style="color:#6b7280">Nenhuma sessão ativa na janela.</td></tr>
                        <?php else: ?>
                            <?php foreach ($active_sessions as $s): ?>
                                <tr>
                                    <td><?= htmlspecialchars($s['nome']) ?></td>
                                    <td><?= htmlspecialchars($s['login']) ?></td>
                                    <td><?= htmlspecialchars($s['ip'] ?? '—') ?></td>
                                    <td><?= $s['created_at'] ? date('d/m H:i', strtotime($s['created_at'])) : '—' ?></td>
                                    <td><?= $s['last_seen'] ? date('d/m H:i:s', strtotime($s['last_seen'])) : '—' ?></td>
                                    <td style="max-width:320px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?= htmlspecialchars($s['user_agent'] ?? '') ?>">
                                        <?= htmlspecialchars($s['user_agent'] ?? '—') ?>
                                    </td>
                                    <td>
                                        <form method="post" onsubmit="return confirm('Encerrar esta sessão?');" style="margin:0">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="encerrar_sessao" value="<?= (int)$s['id'] ?>">
                                            <button class="btn btn-outline" type="submit" style="padding:6px 10px; font-size:12px"><i class="fas fa-power-off"></i> Encerrar</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="sess-card">
            <div class="sess-head">
                <div><i class="fas fa-clock"></i> Histórico de acessos (últimos 30 registros)</div>
            </div>
            <div class="table-wrapper" style="overflow-x:auto">
                <table class="sess-table">
                    <thead>
                        <tr>
                            <th>Admin</th>
                            <th>Login</th>
                            <th>IP</th>
                            <th>Início</th>
                            <th>Última atividade</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($historico_sessions)): ?>
                            <tr><td colspan="6" style="color:#6b7280">Sem registros.</td></tr>
                        <?php else: ?>
                            <?php foreach ($historico_sessions as $s):
                                $status = 'Ativa';
                                $pill   = 'green';
                                if (!empty($s['logout_at'])) { $status = 'Encerrada'; $pill = 'gray'; }
                                elseif (!empty($s['last_seen']) && strtotime($s['last_seen']) < time() - ($janela_min * 60)) { $status = 'Inativa'; $pill = 'red'; }
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($s['nome']) ?></td>
                                    <td><?= htmlspecialchars($s['login']) ?></td>
                                    <td><?= htmlspecialchars($s['ip'] ?? '—') ?></td>
                                    <td><?= $s['created_at'] ? date('d/m/Y H:i', strtotime($s['created_at'])) : '—' ?></td>
                                    <td><?= $s['last_seen'] ? date('d/m/Y H:i:s', strtotime($s['last_seen'])) : '—' ?></td>
                                    <td><span class="pill <?= $pill ?>"><?= $status ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="danger-card">
            <h4><i class="fas fa-skull-crossbones"></i> Ações destrutivas</h4>
            <p style="margin:0 0 12px; color:#7f1d1d">Use somente após gerar um backup. Estas operações removem dados de forma irreversível.</p>
            <div class="danger-actions">
                <form method="post" onsubmit="return confirm('Apagar TODO o histórico de documentos? Esta ação é irreversível.');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="acao_admin" value="wipe_docs">
                    <input type="password" name="senha_confirm" class="form-input" placeholder="Digite sua senha" required style="min-width:220px">
                    <button class="btn btn-danger" type="submit"><i class="fas fa-trash"></i> Apagar histórico de documentos</button>
                </form>
                <form method="post" onsubmit="return confirm('Apagar TODOS os associados e documentos? Esta ação é irreversível.');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="acao_admin" value="wipe_assoc">
                    <input type="password" name="senha_confirm" class="form-input" placeholder="Digite sua senha" required style="min-width:220px">
                    <button class="btn btn-danger" type="submit"><i class="fas fa-ban"></i> Apagar associados e documentos</button>
                </form>
                <form method="post" onsubmit="return confirm('DERRUBAR O BANCO DE DADOS? Digite APAGAR TUDO e confirme sua senha. Isto remove TODAS as tabelas.');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="acao_admin" value="drop_db">
                    <input type="text" name="confirm_text" class="form-input" placeholder="Digite APAGAR TUDO" required style="min-width:180px">
                    <input type="password" name="senha_confirm" class="form-input" placeholder="Senha do super admin" required style="min-width:220px">
                    <button class="btn btn-danger" type="submit"><i class="fas fa-bomb"></i> Drop database (apagar tudo)</button>
                </form>
            </div>
            <p style="margin-top:10px;color:#7f1d1d;font-size:12px">Após o DROP, será preciso rodar o setup novamente (db.php já recria tabelas básicas automaticamente).</p>
        </div>
    </div>
</div>

</body>
</html>
