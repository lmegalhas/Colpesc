<?php
require_once __DIR__ . '/../app/db.php';

// ── [FIX 1] Guard de sessão — antes de qualquer output ───────────────────────
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

// ── [FIX 3] Token CSRF ────────────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_super = !empty($_SESSION['is_super']);
$erros    = [];
$sucesso  = '';
$editando = null;

// ── Excluir admin ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['del']) && ctype_digit($_POST['del'])) {
    // [FIX 3] Valida token CSRF
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        die('Token CSRF inválido.');
    }

    if (!$is_super) {
        $erros[] = 'Apenas o super administrador pode excluir administradores.';
    } else {
        $del_id = (int)$_POST['del'];

        if ($del_id === (int)$_SESSION['admin_id']) {
            $erros[] = 'Você não pode excluir o seu próprio usuário.';
        } else {
            $total_adm = (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();
            if ($total_adm <= 1) {
                $erros[] = 'Não é possível excluir o último administrador do sistema.';
            } else {
                $pdo->prepare("DELETE FROM admins WHERE id = ?")->execute([$del_id]);
                header('Location: admins.php?msg=excluido');
                exit;
            }
        }
    }
}

// ── Carregar dados para edição ────────────────────────────────────────────────
if (isset($_GET['editar']) && ctype_digit($_GET['editar'])) {
    $st = $pdo->prepare("SELECT * FROM admins WHERE id = ?");
    $st->execute([$_GET['editar']]);
    $editando = $st->fetch();
}

// ── Salvar (novo ou edição) ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['del'])) {
    // [FIX 3] Valida token CSRF
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        die('Token CSRF inválido.');
    }

    if (!$is_super) {
        $erros[] = 'Apenas o super administrador pode criar ou alterar administradores.';
    } else {
        $modo       = $_POST['modo']      ?? 'novo';
        $edit_id    = isset($_POST['edit_id']) && ctype_digit($_POST['edit_id']) ? (int)$_POST['edit_id'] : null;
        $nome       = trim($_POST['nome']  ?? '');
        $login      = trim($_POST['login'] ?? '');
        // [FIX 4] Sem trim() em senhas
        $senha      = $_POST['senha']      ?? '';
        $senha_conf = $_POST['senha_conf'] ?? '';

        // Validações
        if ($nome  === '') $erros[] = 'Nome é obrigatório.';
        if ($login === '') $erros[] = 'Login é obrigatório.';
        if (strlen($login) < 3) $erros[] = 'Login deve ter ao menos 3 caracteres.';

        if ($login !== '') {
            $chk = $pdo->prepare("SELECT id FROM admins WHERE login = ? AND id != ?");
            $chk->execute([$login, $edit_id ?? 0]);
            if ($chk->fetch()) $erros[] = "O login \"$login\" já está em uso.";
        }

        if ($modo === 'novo') {
            if ($senha === '')          $erros[] = 'A senha é obrigatória para novos admins.';
            if (strlen($senha) < 6)     $erros[] = 'A senha deve ter ao menos 6 caracteres.';
            if ($senha !== $senha_conf) $erros[] = 'As senhas não coincidem.';
        } elseif ($senha !== '') {
            if (strlen($senha) < 6)     $erros[] = 'A nova senha deve ter ao menos 6 caracteres.';
            if ($senha !== $senha_conf) $erros[] = 'As senhas não coincidem.';
        }

        if (empty($erros)) {
            if ($modo === 'novo') {
                $hash = password_hash($senha, PASSWORD_BCRYPT);
                $pdo->prepare("INSERT INTO admins (nome, login, senha) VALUES (?, ?, ?)")
                    ->execute([$nome, $login, $hash]);
                $sucesso = "Admin \"$login\" criado com sucesso!";
            } else {
                if ($senha !== '') {
                    $hash = password_hash($senha, PASSWORD_BCRYPT);
                    $pdo->prepare("UPDATE admins SET nome = ?, login = ?, senha = ? WHERE id = ?")
                        ->execute([$nome, $login, $hash, $edit_id]);
                } else {
                    $pdo->prepare("UPDATE admins SET nome = ?, login = ? WHERE id = ?")
                        ->execute([$nome, $login, $edit_id]);
                }
                $sucesso  = "Admin \"$login\" atualizado com sucesso!";
                $editando = null;
            }
        } else {
            $editando = ['id' => $edit_id, 'nome' => $nome, 'login' => $login];
        }
    }
}

// ── Lista de admins ───────────────────────────────────────────────────────────
$admins = $pdo->query("SELECT * FROM admins ORDER BY nome ASC")->fetchAll();

// sidebar incluído aqui — depois de toda lógica que usa header()
include __DIR__ . '/../app/sidebar.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="favicon-96x96.png" sizes="96x96" />
    <link rel="shortcut icon" href="favicon.ico" />
    <title>Administradores — Colônia Z-35</title>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Noto+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
    <style>
        .admins-layout {
            display: grid;
            grid-template-columns: 1fr 380px;
            gap: 20px;
            align-items: start;
        }
        .admin-row {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 14px 20px;
            border-bottom: 1px solid #f3f4f6;
        }
        .admin-row:last-child { border-bottom: none; }
        .admin-avatar {
            width: 40px; height: 40px; border-radius: 50%;
            background: #1e3a5f; color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-family: 'Rajdhani', sans-serif; font-weight: 700; font-size: 16px;
            flex-shrink: 0;
        }
        .admin-avatar.me { background: #f59e0b; }
        .admin-info strong { display: block; font-size: 14px; }
        .admin-info small { color: #6b7280; font-size: 12px; }
        .admin-login {
            background: #f3f4f6; border: 1px solid #e5e7eb;
            border-radius: 6px; padding: 2px 10px;
            font-family: monospace; font-size: 13px;
            color: #374151;
        }
        .form-card { background: #fff; border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; }
        .form-card-header {
            padding: 14px 20px; background: #f9fafb;
            border-bottom: 1px solid var(--border);
            font-family: 'Rajdhani', sans-serif;
            font-weight: 700; font-size: 15px; color: #1e3a5f;
            display: flex; align-items: center; gap: 8px;
            justify-content: space-between;
        }
        .form-card-body { padding: 20px; display: flex; flex-direction: column; gap: 14px; }
        .senha-hint { font-size: 11.5px; color: #6b7280; margin-top: 3px; font-style: italic; }
        @media(max-width: 800px) { .admins-layout { grid-template-columns: 1fr; } }
    </style>
<link rel="manifest" href="site.webmanifest">
<meta name="theme-color" content="#0b3d24">
</head>
<body>

<div class="main">
    <header class="topbar">
        <div class="topbar-brand">
            <div class="topbar-hf">Z-35</div>
            <span class="topbar-title">COLÔNIA DE PESCADORES — BAGRE/PA</span>
        </div>
        <div class="topbar-actions">
            <button type="button" class="theme-toggle" onclick="toggleTheme()" aria-pressed="false" title="Modo escuro" aria-label="Modo escuro">
                <i class="fas fa-moon"></i>
            </button>
            <div class="topbar-user">
                <div class="user-avatar"><i class="fas fa-user-circle"></i></div>
                <?= htmlspecialchars(strtoupper($_SESSION['admin_nome'] ?? '')) ?>
            </div>
        </div>
    </header>

    <div class="content">

        <div class="page-header-row">
            <div>
                <h2 class="page-title-h2"><i class="fas fa-user-shield"></i> Administradores</h2>
                <p class="page-subtitle-p">Gerencie os usuários com acesso ao sistema</p>
            </div>
            <div class="actions" style="gap:8px">
                <a href="login_super.php" class="btn btn-outline btn-sm" title="Acessar login do super admin" style="opacity:0.7">
                    <i class="fas fa-key"></i> Super
                </a>
            </div>
        </div>

        <?php foreach ($erros as $e): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($e) ?></div>
        <?php endforeach; ?>
        <?php if ($sucesso): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($sucesso) ?></div>
        <?php endif; ?>
        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'excluido'): ?>
        <div class="alert alert-danger"><i class="fas fa-trash"></i> Administrador excluído.</div>
        <?php endif; ?>

        <div class="admins-layout">

            <!-- ── LISTA DE ADMINS ─────────────────────────────────────── -->
            <div class="card">
                <div class="card-toolbar">
                    <span><?= count($admins) ?> administrador(es) cadastrado(s)</span>
                </div>

                <?php if (empty($admins)): ?>
                <div class="empty-state">
                    <i class="fas fa-user-shield"></i>
                    <h3>Nenhum administrador</h3>
                </div>
                <?php else: ?>
                <?php foreach ($admins as $adm):
                    $isMe  = (int)$adm['id'] === (int)$_SESSION['admin_id'];
                    $letra = strtoupper(mb_substr($adm['nome'], 0, 1, 'UTF-8'));
                ?>
                <div class="admin-row">
                    <div class="admin-avatar <?= $isMe ? 'me' : '' ?>"><?= $letra ?></div>
                    <div class="admin-info" style="flex:1">
                        <strong>
                            <?= htmlspecialchars($adm['nome']) ?>
                            <?php if ($isMe): ?>
                            <span class="badge badge-yellow" style="margin-left:6px">Você</span>
                            <?php endif; ?>
                        </strong>
                        <small>
                            Login: <span class="admin-login"><?= htmlspecialchars($adm['login']) ?></span>
                            <?php if (!empty($adm['criado_em'])): ?>
                            · Criado em <?= date('d/m/Y', strtotime($adm['criado_em'])) ?>
                            <?php endif; ?>
                        </small>
                    </div>
                    <div class="actions">
                        <?php if ($is_super): ?>
                            <a href="admins.php?editar=<?= $adm['id'] ?>"
                               class="action-btn btn-edit" title="Editar">
                                <i class="fas fa-edit"></i>
                            </a>
                            <?php if (!$isMe): ?>
                            <!-- [FIX 3] Exclusão via POST + CSRF; [FIX 2] Nome seguro via data-* -->
                            <form method="post" action="admins.php" style="display:inline"
                                  onsubmit="return confirmarExclusao(this)">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="del"        value="<?= $adm['id'] ?>">
                                <button type="submit" class="action-btn btn-delete" title="Excluir"
                                        data-nome="<?= htmlspecialchars($adm['nome'], ENT_QUOTES) ?>">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                            <?php else: ?>
                            <span class="action-btn" style="cursor:default;opacity:.3" title="Não é possível excluir a si mesmo">
                                <i class="fas fa-lock"></i>
                            </span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="action-btn" style="cursor:default;opacity:.35" title="Somente o super admin pode editar administradores">
                                <i class="fas fa-ban"></i>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- ── FORMULÁRIO (novo / edição) ─────────────────────────── -->
            <div class="form-card">
                <div class="form-card-header">
                    <?php if ($is_super): ?>
                        <?php if ($editando): ?>
                            <span><i class="fas fa-user-edit" style="color:#f59e0b"></i> Editar Admin</span>
                            <a href="admins.php" class="btn btn-outline btn-sm"><i class="fas fa-times"></i> Cancelar</a>
                        <?php else: ?>
                            <span><i class="fas fa-user-plus" style="color:#f59e0b"></i> Novo Administrador</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span><i class="fas fa-lock"></i> Acesso restrito</span>
                    <?php endif; ?>
                </div>
                <?php if ($is_super): ?>
                    <form method="post" class="form-card-body" autocomplete="off">
                        <!-- [FIX 3] Token CSRF no formulário de salvar -->
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <input type="hidden" name="modo"       value="<?= $editando ? 'editar' : 'novo' ?>">
                        <input type="hidden" name="edit_id"    value="<?= $editando['id'] ?? '' ?>">

                        <div class="form-group">
                            <label>Nome Completo <span class="required">*</span></label>
                            <input type="text" name="nome" class="form-input"
                                   value="<?= htmlspecialchars($editando['nome'] ?? '') ?>"
                                   placeholder="Nome do administrador" required>
                        </div>

                        <div class="form-group">
                            <label>Login (usuário) <span class="required">*</span></label>
                            <div style="position:relative">
                                <span style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#9ca3af">
                                    <i class="fas fa-at"></i>
                                </span>
                                <input type="text" name="login" class="form-input" style="padding-left:32px"
                                       value="<?= htmlspecialchars($editando['login'] ?? '') ?>"
                                       placeholder="ex: joao.silva" required minlength="3"
                                       autocomplete="new-password">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>
                                Senha <?= $editando ? '' : '<span class="required">*</span>' ?>
                            </label>
                            <div style="position:relative">
                                <span style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#9ca3af">
                                    <i class="fas fa-lock"></i>
                                </span>
                                <input type="password" name="senha" id="campo-senha" class="form-input"
                                       style="padding-left:32px;padding-right:38px"
                                       placeholder="<?= $editando ? 'Deixe em branco para não alterar' : 'Mínimo 6 caracteres' ?>"
                                       <?= $editando ? '' : 'required minlength="6"' ?>
                                       autocomplete="new-password">
                                <button type="button" onclick="toggleSenha('campo-senha','eye1')"
                                        style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#9ca3af">
                                    <i class="fas fa-eye" id="eye1"></i>
                                </button>
                            </div>
                            <?php if ($editando): ?>
                            <div class="senha-hint">Deixe em branco para manter a senha atual.</div>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label>Confirmar Senha <?= $editando ? '' : '<span class="required">*</span>' ?></label>
                            <div style="position:relative">
                                <span style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#9ca3af">
                                    <i class="fas fa-lock"></i>
                                </span>
                                <input type="password" name="senha_conf" id="campo-senha2" class="form-input"
                                       style="padding-left:32px;padding-right:38px"
                                       placeholder="Repita a senha"
                                       autocomplete="new-password">
                                <button type="button" onclick="toggleSenha('campo-senha2','eye2')"
                                        style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#9ca3af">
                                    <i class="fas fa-eye" id="eye2"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Aviso de segurança -->
                        <div style="background:#fefce8;border:1px solid #fef08a;border-radius:8px;padding:12px 14px;font-size:12px;color:#854d0e;display:flex;gap:8px">
                            <i class="fas fa-shield-alt" style="margin-top:2px;flex-shrink:0"></i>
                            <span>Senhas são armazenadas com criptografia <strong>bcrypt</strong> — nunca em texto puro.</span>
                        </div>

                        <button type="submit" class="btn btn-success" style="width:100%;justify-content:center">
                            <i class="fas fa-save"></i>
                            <?= $editando ? 'Salvar Alterações' : 'Criar Administrador' ?>
                        </button>
                    </form>
                <?php else: ?>
                    <div class="form-card-body" style="color:#6b7280">
                        <div class="alert alert-warning"><i class="fas fa-lock"></i> Somente o super administrador pode criar ou alterar acessos.</div>
                        <p style="margin:0">Entre com a conta de super administrador para gerenciar usuários do sistema.</p>
                    </div>
                <?php endif; ?>
            </div>

        </div><!-- /admins-layout -->
    </div><!-- /content -->
</div><!-- /main -->

<script>
// [FIX 2] Confirmação via data-nome — sem interpolação PHP dentro do JS
function confirmarExclusao(form) {
    const nome = form.querySelector('[data-nome]').dataset.nome;
    return confirm('Excluir o admin «' + nome + '»?\n\nEsta ação não pode ser desfeita.');
}

function toggleSenha(inputId, iconId) {
    const i = document.getElementById(inputId);
    const e = document.getElementById(iconId);
    if (i.type === 'password') { i.type = 'text';     e.className = 'fas fa-eye-slash'; }
    else                       { i.type = 'password'; e.className = 'fas fa-eye'; }
}
</script>
</body>
</html>