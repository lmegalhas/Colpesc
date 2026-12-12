<?php
require_once __DIR__ . '/../app/db.php';

// Se já estiver logado como super admin, vai direto para o painel
if (!empty($_SESSION['super_admin_id'])) {
    header('Location: painel_admin.php');
    exit;
}

$erro = '';

// Limite simples contra força bruta (super admin)
function super_rate_limited(): bool {
    $limite = 5;
    $janela = 300; // segundos
    $now = time();
    $_SESSION['super_login_attempts'] = array_filter($_SESSION['super_login_attempts'] ?? [], fn($t) => ($now - $t) < $janela);
    return count($_SESSION['super_login_attempts']) >= $limite;
}

function registrar_super_tentativa(): void {
    $_SESSION['super_login_attempts'][] = time();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (super_rate_limited()) {
        $erro = 'Muitas tentativas. Aguarde 5 minutos.';
    } else {
    $login = trim($_POST['login'] ?? '');
    $senha = trim($_POST['senha'] ?? '');

    if ($login === '' || $senha === '') {
        $erro = 'Preencha todos os campos.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM admins WHERE login = ? AND is_super = TRUE");
        $stmt->execute([$login]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($senha, $admin['senha'])) {
            session_regenerate_id(true);
            if (!empty($admin['bloqueado'])) {
                $erro = 'Acesso bloqueado pelo super administrador.';
            } else {
                // Limpa registro antigo desta session_id para evitar bloqueio por logout_at anterior
                $pdo->prepare("DELETE FROM admin_sessions WHERE session_id = ?")->execute([session_id()]);
                $_SESSION['super_admin_id'] = $admin['id'];
                $_SESSION['admin_id']       = $admin['id'];
                $_SESSION['admin_nome']     = $admin['nome'];
                $_SESSION['is_super']       = true;
                $_SESSION['perm_nivel']     = $admin['permissao'] === 'read' ? 'read' : 'edit';
                $_SESSION['super_login_attempts'] = [];
                // Registra sessão crítica do super admin
                track_admin_session($pdo);
                header('Location: painel_admin.php');
                exit;
            }
        } else {
            $erro = 'Acesso restrito: credenciais de super administrador inválidas.';
            registrar_super_tentativa();
            usleep(300000);
        }
    }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="favicon.ico">
    <title>Login — Painel do Sistema</title>
    <script>
    (() => {
        const root = document.documentElement;
        const saved = localStorage.getItem('theme');
        const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        root.dataset.theme = saved || (prefersDark ? 'dark' : 'light');
    })();
    </script>
    <link rel="stylesheet" href="css/stylelogin.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Noto+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
</head>
<body>
<button type="button" class="theme-toggle-fab" onclick="toggleLoginTheme()" aria-pressed="false" title="Modo escuro" aria-label="Modo escuro">
    <i class="fas fa-moon"></i>
</button>

<div class="left-panel">
    <div class="brand">
        <div class="brand-logo"><img src="web-app-manifest-512x512.png" alt="Z-35" class="brand-logo-img"></div>
        <div class="brand-name">PESCA <span>1.0</span></div>
            <button type="button" class="theme-toggle-fab" onclick="toggleLoginTheme()" aria-pressed="false" title="Modo escuro" aria-label="Modo escuro">
    <i class="fas fa-moon"></i>
</button>
            Área crítica. Somente o administrador principal tem acesso.
        </div>
    </div>
</div>

<div class="right-panel">
    <div class="login-card">
        <div class="card-topbar">
            <div class="hf-badge">Z-35</div>
            <div class="card-topbar-title">PAINEL DE CONTROLE — SUPER ADMIN</div>
        </div>

        <div class="login-title">Acesso restrito</div>
        <div class="login-subtitle">Use as credenciais do administrador do sistema</div>

        <?php if ($erro): ?>
        <div class="erro-msg">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($erro) ?>
        </div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <div class="form-group">
                <label>Usuário (super admin)</label>
                <div class="input-wrap">
                    <i class="fas fa-user-shield"></i>
                    <input type="text" name="login" placeholder="Digite seu usuário" required
                           value="<?= htmlspecialchars($_POST['login'] ?? '') ?>">
                </div>
            </div>
            <div class="form-group">
                <label>Senha</label>
                <div class="input-wrap">
                    <i class="fas fa-lock"></i>
                    <input type="password" id="senha" name="senha" placeholder="Digite sua senha" required>
                    <button type="button" class="toggle-senha" onclick="toggleSenha()">
                        <i class="fas fa-eye" id="eye-icon"></i>
                    </button>
                </div>
            </div>
            <button type="submit" class="btn-login" style="background:#0f172a">
                <i class="fas fa-screwdriver-wrench"></i> ENTRAR NO PAINEL
            </button>
        </form>

        <div class="login-footer">
            Acesso exclusivo — qualquer tentativa não autorizada será registrada.
        </div>
    </div>
</div>

<script>
function toggleSenha() {
    const i = document.getElementById('senha');
    const e = document.getElementById('eye-icon');
    if (i.type === 'password') { i.type = 'text';     e.className = 'fas fa-eye-slash'; }
    else                       { i.type = 'password'; e.className = 'fas fa-eye'; }
}

function toggleLoginTheme() {
    const root = document.documentElement;
    const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
    root.dataset.theme = next;
    localStorage.setItem('theme', next);
    updateLoginToggle();
}

function updateLoginToggle() {
    const btn = document.querySelector('.theme-toggle-fab');
    if (!btn) return;
    const icon = btn.querySelector('i');
    const isDark = document.documentElement.dataset.theme === 'dark';
    if (icon) icon.className = isDark ? 'fas fa-sun' : 'fas fa-moon';
    btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
    btn.setAttribute('title', isDark ? 'Modo claro' : 'Modo escuro');
    btn.setAttribute('aria-label', isDark ? 'Modo claro' : 'Modo escuro');
}

document.addEventListener('DOMContentLoaded', updateLoginToggle);
const mqLogin = window.matchMedia('(prefers-color-scheme: dark)');
const syncLoginPref = (e) => {
    if (!localStorage.getItem('theme')) {
        document.documentElement.dataset.theme = e.matches ? 'dark' : 'light';
        updateLoginToggle();
    }
};
if (mqLogin.addEventListener) mqLogin.addEventListener('change', syncLoginPref);
else if (mqLogin.addListener) mqLogin.addListener(syncLoginPref);
</script>
</body>
</html>
