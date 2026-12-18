<?php
require_once __DIR__ . '/../app/db.php';
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

include __DIR__ . '/../app/sidebar.php';
$can_edit = can_edit();

// Excluir
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['del']) && ctype_digit((string)$_POST['del'])) {
    require_csrf_token();
    if (!$can_edit) {
        header('Location: documentos.php?msg=readonly');
        exit;
    }
    $pdo->prepare("DELETE FROM documentos WHERE id = ?")->execute([$_POST['del']]);
    header('Location: documentos.php?msg=excluido');
    exit;
}

// Ver conteúdo
$doc_ver = null;
if (isset($_GET['ver']) && ctype_digit($_GET['ver'])) {
    $sv = $pdo->prepare("SELECT d.*, a.nome as assoc_nome FROM documentos d
                         JOIN associados a ON a.id = d.associado_id WHERE d.id = ?");
    $sv->execute([$_GET['ver']]);
    $doc_ver = $sv->fetch();
}

$busca = trim($_GET['q'] ?? '');
if ($busca) {
    $st = $pdo->prepare("SELECT d.*, a.nome as assoc_nome FROM documentos d
                         JOIN associados a ON a.id = d.associado_id
                         WHERE a.nome LIKE ? OR d.titulo LIKE ? OR d.tipo LIKE ?
                         ORDER BY d.criado_em DESC");
    $st->execute(["%$busca%","%$busca%","%$busca%"]);
} else {
    $st = $pdo->query("SELECT d.*, a.nome as assoc_nome FROM documentos d
                       JOIN associados a ON a.id = d.associado_id
                       ORDER BY d.criado_em DESC");
}
$docs  = $st->fetchAll();
$total = count($docs);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="favicon.ico">
    <title>Histórico de Documentos — Colônia Z-35</title>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Noto+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
    <style>
        .modal-overlay { position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:300;display:flex;align-items:center;justify-content:center;padding:30px; }
        .modal-box { background:#fff;border-radius:12px;width:100%;max-width:740px;max-height:88vh;overflow:auto; }
        .modal-head { padding:18px 22px;border-bottom:1px solid #e5e7eb;display:flex;align-items:flex-start;justify-content:space-between; gap:12px; }
        .modal-body { padding:22px; }
        .doc-sm { background:#f9fafb;font-family:'Courier New',monospace;font-size:12px;line-height:1.75;padding:26px;border-radius:6px;white-space:pre-wrap;max-height:58vh;overflow:auto;border:1px solid #e5e7eb; }
        @media print {
            body > *:not(.modal-overlay) { display:none !important; }
            .modal-overlay { position:static;background:none;padding:0; }
            .modal-box { max-height:none;overflow:visible;box-shadow:none;border:none; }
            .modal-head .btn { display:none !important; }
            .doc-sm { font-size:11pt;max-height:none; }
        }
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
                <h2 class="page-title-h2"><i class="fas fa-history"></i> Histórico de Documentos</h2>
                <p class="page-subtitle-p"><?= $total ?> documento(s) gerado(s)</p>
            </div>
            <?php if ($can_edit): ?>
                <a href="gerar_doc.php" class="btn btn-success"><i class="fas fa-plus"></i> Novo Documento</a>
            <?php endif; ?>
        </div>

        <?php if (isset($_GET['msg'])): ?>
        <div class="alert alert-<?= $_GET['msg'] === 'readonly' ? 'warning' : 'danger' ?>">
            <?php if ($_GET['msg'] === 'readonly'): ?>
                <i class="fas fa-lock"></i> Sua conta está em modo somente leitura. Exclusões e geração de documentos estão bloqueadas.
            <?php else: ?>
                <i class="fas fa-trash"></i> Documento excluído.
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="search-bar-card">
            <form method="get" class="search-form">
                <div class="search-input-wrap" data-search-submit>
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <input type="search" name="q" value="<?= htmlspecialchars($busca) ?>"
                           class="search-input" maxlength="120" autocomplete="off"
                           aria-label="Pesquisar documentos"
                           placeholder="Pesquisar por associado, tipo ou título…">
                </div>
                <button type="submit" class="btn btn-outline"><i class="fas fa-search"></i> Pesquisar</button>
            </form>
        </div>

        <div class="card">
            <?php if (empty($docs)): ?>
            <div class="empty-state">
                <i class="fas fa-file-alt"></i>
                <h3><?= $busca ? 'Nenhum resultado' : 'Nenhum documento gerado ainda' ?></h3>
                <p><?= $busca ? 'Tente outro termo.' : 'Os documentos gerados ficam salvos aqui.' ?></p>
                <a href="gerar_doc.php" class="btn btn-success"><i class="fas fa-plus"></i> Gerar Documento</a>
            </div>
            <?php else: ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr><th>Título</th><th>Associado</th><th>Tipo</th><th>Data</th><th>Ações</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($docs as $d): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($d['titulo']) ?></strong></td>
                        <td><?= htmlspecialchars($d['assoc_nome']) ?></td>
                        <td><span class="badge badge-blue"><?= htmlspecialchars($d['tipo']) ?></span></td>
                        <td style="font-size:12px;color:#6b7280;white-space:nowrap">
                            <?= date('d/m/Y H:i', strtotime($d['criado_em'])) ?>
                        </td>
                        <td>
                            <a href="?ver=<?= $d['id'] ?><?= $busca ? '&q='.urlencode($busca) : '' ?>" class="btn btn-primary btn-sm">
                                <i class="fas fa-eye"></i> Ver
                            </a>
                            <?php if ($can_edit): ?>
                                <form method="post" style="display:inline" onsubmit="return confirm('Excluir este documento?')">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(get_csrf_token()) ?>">
                                    <input type="hidden" name="del" value="<?= (int)$d['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" title="Excluir">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="badge badge-gray">Somente leitura</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($doc_ver): ?>
<div class="modal-overlay" onclick="if(event.target===this)location='documentos.php'">
    <div class="modal-box">
        <div class="modal-head">
            <div>
                <strong><?= htmlspecialchars($doc_ver['titulo']) ?></strong>
                <div style="font-size:12px;color:#6b7280;margin-top:2px">
                    <?= htmlspecialchars($doc_ver['assoc_nome']) ?> ·
                    <?= date('d/m/Y H:i', strtotime($doc_ver['criado_em'])) ?>
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-shrink:0">
                <?php
                // Extrair slug do conteúdo (formato: "slug|dados")
                $conteudo = $doc_ver['conteudo'];
                $slug = '';
                if (strpos($conteudo, '|') !== false) {
                    list($slug, $conteudo) = explode('|', $conteudo, 2);
                }
                ?>
                <?php if ($slug): ?>
                <a href="docs/doc_<?= htmlspecialchars($slug) ?>.php?id=<?= $doc_ver['associado_id'] ?>&print=1" target="_blank" class="btn btn-primary btn-sm">
                    <i class="fas fa-print"></i> Imprimir / PDF
                </a>
                <?php endif; ?>
                <a href="documentos.php" class="btn btn-outline btn-sm"><i class="fas fa-times"></i> Fechar</a>
            </div>
        </div>
        <div class="modal-body">
            <div class="doc-sm"><?= htmlspecialchars($conteudo) ?></div>
        </div>
    </div>
</div>
<?php endif; ?>

</body>
</html>
