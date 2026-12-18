<?php
// sidebar.php — incluído em todas as páginas autenticadas
// db.php já foi carregado antes (sessão iniciada)

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$current    = basename($_SERVER['PHP_SELF']);
$admin_nome = $_SESSION['admin_nome'] ?? 'Admin';
$can_edit   = can_edit();

function sideLink(string $file, string $label, string $icon, string $current): void {
    $active = $current === $file ? 'active' : '';
    echo "<a href=\"$file\" class=\"nav-link $active\"><i class=\"$icon\"></i> $label</a>";
}
// ...existing code...
?>
<script>
(() => {
    const root = document.documentElement;
    const saved = localStorage.getItem('theme');
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    root.dataset.theme = saved || (prefersDark ? 'dark' : 'light');

    const updateToggle = () => {
        const btn = document.querySelector('.theme-toggle');
        if (!btn) return;
        const icon = btn.querySelector('i');
        const isDark = root.dataset.theme === 'dark';
        if (icon) icon.className = isDark ? 'fas fa-sun' : 'fas fa-moon';
        btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
        btn.setAttribute('title', isDark ? 'Modo claro' : 'Modo escuro');
        btn.setAttribute('aria-label', isDark ? 'Modo claro' : 'Modo escuro');
    };

    window.toggleTheme = function() {
        const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
        root.dataset.theme = next;
        localStorage.setItem('theme', next);
        updateToggle();
    };

    document.addEventListener('DOMContentLoaded', updateToggle);

    const mq = window.matchMedia('(prefers-color-scheme: dark)');
    const syncPref = (e) => {
        if (!localStorage.getItem('theme')) {
            root.dataset.theme = e.matches ? 'dark' : 'light';
            updateToggle();
        }
    };
    if (mq.addEventListener) mq.addEventListener('change', syncPref);
    else if (mq.addListener) mq.addListener(syncPref);
})();

// Toggle lateral (mobile)
document.addEventListener('DOMContentLoaded', () => {
    const topActions = document.querySelector('.topbar-actions');
    const body = document.body;
    if (topActions) {
        const btn = document.createElement('button');
        btn.className = 'menu-toggle';
        btn.type = 'button';
        btn.innerHTML = '<i class="fas fa-bars"></i>';
        btn.setAttribute('aria-label', 'Abrir menu');
        btn.setAttribute('aria-expanded', 'false');
        btn.setAttribute('aria-controls', 'mobile-sidebar');
        btn.addEventListener('click', () => {
            const opened = body.classList.toggle('sidebar-open');
            btn.setAttribute('aria-pressed', opened ? 'true' : 'false');
            btn.setAttribute('aria-expanded', opened ? 'true' : 'false');
            btn.setAttribute('aria-label', opened ? 'Fechar menu' : 'Abrir menu');
        });
        topActions.insertBefore(btn, topActions.firstChild);
    }

    const overlay = document.createElement('div');
    overlay.className = 'mobile-overlay';
    overlay.setAttribute('aria-hidden', 'true');
    overlay.addEventListener('click', () => {
        body.classList.remove('sidebar-open');
        document.querySelector('.menu-toggle')?.setAttribute('aria-expanded', 'false');
    });
    document.body.appendChild(overlay);

    // Fecha ao clicar em links da sidebar em telas pequenas
    const nav = document.querySelector('.sidebar-nav');
    if (nav) {
        nav.addEventListener('click', (e) => {
            if (window.innerWidth <= 900 && e.target.closest('a')) {
                body.classList.remove('sidebar-open');
            }
        });
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            body.classList.remove('sidebar-open');
            document.querySelector('.menu-toggle')?.setAttribute('aria-expanded', 'false');
        }
    });

    // Remove estado aberto ao voltar para desktop
    window.addEventListener('resize', () => {
        if (window.innerWidth > 900) {
            body.classList.remove('sidebar-open');
        }
        document.querySelector('.menu-toggle')?.setAttribute(
            'aria-expanded',
            body.classList.contains('sidebar-open') ? 'true' : 'false'
        );
    });

    // Preserva posição de scroll ao submeter formulários GET de busca
    const scrollKey = 'scrollY_' + location.pathname;
    const savedScroll = sessionStorage.getItem(scrollKey);
    if (savedScroll !== null && location.search) {
        window.scrollTo({ top: parseInt(savedScroll), behavior: 'instant' });
        sessionStorage.removeItem(scrollKey);
    }
    document.querySelectorAll('form[method="get"]').forEach(form => {
        form.addEventListener('submit', () => {
            sessionStorage.setItem(scrollKey, window.scrollY);
        });
    });
});
</script>
<script src="js/glass.js?v=<?= @filemtime(__DIR__ . '/../public/js/glass.js') ?>" defer></script>
<script src="js/search.js?v=<?= @filemtime(__DIR__ . '/../public/js/search.js') ?>" defer></script>
<aside class="sidebar" id="mobile-sidebar">
     
    <div class="sidebar-logo">
        <div class="logo-icon"><img src="web-app-manifest-512x512.png" alt="Logo" style="width: 48px; height: 48px;"></div>
        <div class="logo-text">COLPESC <span>2.0</span></div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section-label">Associados</div>
        <?php sideLink('index.php',           'Lista de Associados', 'fas fa-users',         $current); ?>
        <?php if ($can_edit): ?>
            <?php sideLink('cadastro.php',         'Novo Associado',      'fas fa-user-plus',     $current); ?>
        <?php endif; ?>
        <?php sideLink('aniversariantes.php',  'Aniversariantes',     'fas fa-birthday-cake', $current); ?>

        <div class="nav-section-label">Documentos</div>
        <?php if ($can_edit): ?>
            <?php sideLink('gerar_doc.php',  'Gerar Documento', 'fas fa-file-alt', $current); ?>
        <?php endif; ?>
        <?php sideLink('documentos.php', 'Histórico',       'fas fa-history',  $current); ?>

        <div class="nav-section-label">Sistema</div>
        <?php sideLink('chat.php', 'Chat interno', 'fas fa-comments', $current); ?>
        <?php sideLink('relatorios.php', 'Relatórios', 'fas fa-clipboard-list', $current); ?>
        <?php sideLink('admins.php',  'Administradores', 'fas fa-user-shield', $current); ?>
        <?php sideLink('backup.php',  'Backup',          'fas fa-database',    $current); ?>
        <?php if (!empty($_SESSION['is_super'])): ?>
            <?php sideLink('painel_admin.php', 'Painel do Sistema', 'fas fa-screwdriver-wrench', $current); ?>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <i class="fas fa-user-circle"></i>
            <span><?= htmlspecialchars(strtoupper($admin_nome)) ?></span>
        </div>
        <a href="logout.php" class="logout-btn">
            <i class="fas fa-sign-out-alt"></i> Sair
        </a>
    </div>
    </aside>

