<?php
// IMPORTANTE: Processar backup e download SEM output antes de incluir qualquer HTML
require_once __DIR__ . '/../app/db.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$is_super = !empty($_SESSION['is_super']);

$csrf_token = get_csrf_token();
$backup_dir  = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR;
$docs_backup_dir = $backup_dir . 'docs' . DIRECTORY_SEPARATOR;

// ── Ações de backup (somente super) ─────────────────────────────────────────-
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_token();
    if (!$is_super) {
        http_response_code(403);
        exit('Apenas o super administrador pode executar ações de backup.');
    }

    // Fazer backup
    if (isset($_POST['fazer_backup'])) {
        $dir_backup = $backup_dir;
        if (!is_dir($dir_backup)) mkdir($dir_backup, 0755, true);

        $arquivo = $dir_backup . 'backup_' . date('Y-m-d_H-i-s') . '.sql';

        try {
            $conteudo = "-- ============================================================\n";
            $conteudo .= "-- BACKUP COLÔNIA Z-35 — " . date('d/m/Y H:i:s') . "\n";
            $conteudo .= "-- ============================================================\n\n";

            $tabelas = ['admins', 'associados', 'documentos', 'arquivos_assoc', 'chat_messages', 'blocked_ips'];

            // Descobre as colunas booleanas de cada tabela via information_schema
            $bool_cols_stmt = $pdo->prepare(
                "SELECT column_name FROM information_schema.columns
                 WHERE table_schema = 'public' AND table_name = ? AND data_type = 'boolean'"
            );

            foreach ($tabelas as $tabela) {
                $conteudo .= "\n-- TABELA: $tabela\n";
                $conteudo .= "TRUNCATE TABLE $tabela RESTART IDENTITY CASCADE;\n\n";

                $bool_cols_stmt->execute([$tabela]);
                $bool_cols = array_flip($bool_cols_stmt->fetchAll(PDO::FETCH_COLUMN));

                $rows = $pdo->query("SELECT * FROM $tabela")->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($rows as $row) {
                    $cols = [];
                    $vals = [];
                    foreach ($row as $col => $val) {
                        $cols[] = '"' . str_replace('"', '""', $col) . '"';

                        if (isset($bool_cols[$col])) {
                            // Coluna booleana: PDO retorna 't'/'f', '1'/'0', '' ou null
                            if ($val === null) {
                                $vals[] = 'NULL';
                            } else {
                                $vals[] = ($val === 't' || $val === '1' || $val === true) ? 'TRUE' : 'FALSE';
                            }
                            continue;
                        }

                        if ($val === null) {
                            $vals[] = 'NULL';
                        } elseif (is_numeric($val) && !is_string($val)) {
                            $vals[] = (string)$val;
                        } else {
                            $vals[] = $pdo->quote($val);
                        }
                    }
                    $conteudo .= "INSERT INTO $tabela (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
                }
            }

            foreach ($tabelas as $tabela) {
                $conteudo .= "\nSELECT setval(pg_get_serial_sequence('$tabela', 'id'), "
                    . "COALESCE((SELECT MAX(id) FROM $tabela), 0) + 1, false);\n";
            }

            $bytes_written = file_put_contents($arquivo, $conteudo, LOCK_EX);
            if ($bytes_written === false) {
                throw new Exception('Erro ao salvar o arquivo');
            }

            // Copia automática para pasta de cópias
            $dir_copia = $backup_dir . 'copias' . DIRECTORY_SEPARATOR;
            if (!is_dir($dir_copia)) mkdir($dir_copia, 0755, true);
            $arquivo_copia = $dir_copia . basename($arquivo);
            if (!copy($arquivo, $arquivo_copia)) {
                throw new Exception('Backup principal salvo, mas falhou ao salvar a cópia');
            }

            header('Location: backup.php?msg=sucesso');
            exit;
        } catch (Exception $ex) {
            header('Location: backup.php?msg=erro&texto=' . urlencode($ex->getMessage()));
            exit;
        }
    }

    // Download de backup via POST para exigir CSRF
    if (isset($_POST['download']) && preg_match('/^backup_[\d_\-]+\.sql$/', $_POST['download'])) {
        $arquivo = $backup_dir . $_POST['download'];
        if (file_exists($arquivo)) {
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . basename($arquivo) . '"');
            header('Content-Length: ' . filesize($arquivo));
            readfile($arquivo);
            exit;
        }
    }

    // Excluir backup SQL
    if (isset($_POST['del']) && preg_match('/^backup_[\d_\-]+\.sql$/', $_POST['del'])) {
        $arquivo = $backup_dir . $_POST['del'];
        if (file_exists($arquivo)) {
            unlink($arquivo);
            header('Location: backup.php?msg=excluido');
            exit;
        }
    }

    // Fazer backup de documentos (ZIP)
    if (isset($_POST['fazer_backup_docs'])) {
        if (!class_exists('ZipArchive')) {
            header('Location: backup.php?msg=erro&texto=' . urlencode('ZipArchive não disponível. Habilite ext-zip no php.ini'));
            exit;
        }
        if (!is_dir($docs_backup_dir)) mkdir($docs_backup_dir, 0755, true);
        $uploads_base = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'associados';
        $zip_name     = $docs_backup_dir . 'docs_backup_' . date('Y-m-d_H-i-s') . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($zip_name, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            header('Location: backup.php?msg=erro&texto=' . urlencode('Não foi possível criar o arquivo ZIP'));
            exit;
        }
        // Mapeia id => nome para renomear as pastas dentro do ZIP
        $nomes_map = [];
        $rows_nomes = $pdo->query("SELECT id, nome FROM associados")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows_nomes as $r) {
            // Sanitiza o nome para uso seguro em caminhos de arquivo
            $nome_seguro = preg_replace('/[\\\\\/\:\*\?\"\<\>\|]/', '', $r['nome']);
            $nome_seguro = trim($nome_seguro);
            $nomes_map[(int)$r['id']] = $nome_seguro;
        }

        $total = 0;
        if (is_dir($uploads_base)) {
            $uploads_base_real = realpath($uploads_base);
            $base_unix = str_replace('\\', '/', $uploads_base_real);
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploads_base_real, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $real     = $file->getRealPath();
                    $rel_unix = ltrim(substr(str_replace('\\', '/', $real), strlen($base_unix)), '/');
                    // $rel_unix começa com "{id}/..." — extrai o id para renomear a pasta
                    $parts = explode('/', $rel_unix, 2);
                    $pasta_id = $parts[0];
                    $resto    = isset($parts[1]) ? $parts[1] : '';
                    if (is_numeric($pasta_id) && isset($nomes_map[(int)$pasta_id])) {
                        $pasta = $pasta_id . ' - ' . $nomes_map[(int)$pasta_id];
                    } else {
                        $pasta = $pasta_id;
                    }
                    $rel = 'associados/' . $pasta . ($resto !== '' ? '/' . $resto : '');
                    $zip->addFile($real, $rel);
                    $total++;
                }
            }
        }
        $zip->close();
        if ($total === 0) {
            @unlink($zip_name);
            header('Location: backup.php?msg=docs_vazio');
            exit;
        }
        header('Location: backup.php?msg=docs_ok&n=' . $total);
        exit;
    }

    // Download de backup de documentos ZIP
    if (isset($_POST['download_docs']) && preg_match('/^docs_backup_[\d_\-]+\.zip$/', $_POST['download_docs'])) {
        $arquivo = $docs_backup_dir . $_POST['download_docs'];
        if (is_file($arquivo)) {
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . basename($arquivo) . '"');
            header('Content-Length: ' . filesize($arquivo));
            readfile($arquivo);
            exit;
        }
    }

    // Excluir backup de documentos ZIP
    if (isset($_POST['del_docs']) && preg_match('/^docs_backup_[\d_\-]+\.zip$/', $_POST['del_docs'])) {
        $arquivo = $docs_backup_dir . $_POST['del_docs'];
        if (is_file($arquivo)) {
            unlink($arquivo);
            header('Location: backup.php?msg=excluido_docs');
            exit;
        }
    }

    // Restaurar backup de documentos ZIP
    if (isset($_POST['restaurar_docs']) && preg_match('/^docs_backup_[\d_\-]+\.zip$/', $_POST['restaurar_docs'])) {
        $arquivo = $docs_backup_dir . $_POST['restaurar_docs'];
        if (!is_file($arquivo)) {
            header('Location: backup.php?msg=erro&texto=' . urlencode('Arquivo de backup não encontrado.'));
            exit;
        }
        if (!class_exists('ZipArchive')) {
            header('Location: backup.php?msg=erro&texto=' . urlencode('ZipArchive não disponível. Habilite ext-zip no php.ini'));
            exit;
        }
        $zip = new ZipArchive();
        if ($zip->open($arquivo) !== true) {
            header('Location: backup.php?msg=erro&texto=' . urlencode('Não foi possível abrir o arquivo ZIP.'));
            exit;
        }
        $uploads_base = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'associados';
        if (!is_dir($uploads_base)) mkdir($uploads_base, 0755, true);
        $uploads_real = realpath($uploads_base);
        $base_norm    = rtrim(str_replace('\\', '/', $uploads_real), '/');
        $restaurados  = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            // Entradas no ZIP: associados/{id} - {nome}/caminho/arquivo
            if (!preg_match('#^associados/(\d+)[^/]*/(.+)$#u', $entry, $m)) continue;
            $id   = $m[1];
            $rest = $m[2];
            // Bloqueia path traversal
            if (strpos($rest, '..') !== false) continue;
            $dest      = $uploads_base . DIRECTORY_SEPARATOR . $id . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rest);
            $dest_norm = str_replace('\\', '/', $dest);
            // Garante que o destino está dentro da pasta base
            if (strpos($dest_norm, $base_norm . '/') !== 0) continue;
            $dest_dir = dirname($dest);
            if (!is_dir($dest_dir)) mkdir($dest_dir, 0755, true);
            $content = $zip->getFromIndex($i);
            if ($content !== false) {
                file_put_contents($dest, $content, LOCK_EX);
                $restaurados++;
            }
        }
        $zip->close();
        header('Location: backup.php?msg=restaurado_docs&n=' . $restaurados);
        exit;
    }
}

// ── Só daqui pra baixo é HTML (sidebar e página) ─────────────────────────────
$msg = '';
$erro = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'sucesso') {
        $msg = 'Backup realizado com sucesso!';
    } elseif ($_GET['msg'] === 'erro') {
        $erro = isset($_GET['texto']) ? $_GET['texto'] : 'Erro ao criar backup';
    } elseif ($_GET['msg'] === 'excluido') {
        $msg = 'Backup deletado!';
    } elseif ($_GET['msg'] === 'docs_ok') {
        $n = isset($_GET['n']) ? (int)$_GET['n'] : 0;
        $msg = "Backup de documentos criado com sucesso! ({$n} arquivo(s))";
    } elseif ($_GET['msg'] === 'docs_vazio') {
        $msg = 'Nenhum arquivo encontrado para fazer backup.';
    } elseif ($_GET['msg'] === 'excluido_docs') {
        $msg = 'Backup de documentos excluído.';
    } elseif ($_GET['msg'] === 'restaurado_docs') {
        $n = isset($_GET['n']) ? (int)$_GET['n'] : 0;
        $msg = "Restauração concluída! {$n} arquivo(s) restaurado(s) com sucesso.";
    }
}

include __DIR__ . '/../app/sidebar.php';

// ── Listar backups SQL existentes ─────────────────────────────────────────────
$dir_backup = $backup_dir;
$backups = [];
if (is_dir($dir_backup)) {
    $arquivos = glob($dir_backup . 'backup_*.sql');
    if ($arquivos) {
        rsort($arquivos); // mais recente primeiro
        foreach ($arquivos as $f) {
            $backups[] = [
                'nome'     => basename($f),
                'tamanho'  => filesize($f),
                'data'     => filemtime($f),
            ];
        }
    }
}

// ── Listar backups de documentos existentes ───────────────────────────────────
$docs_backups = [];
if (is_dir($docs_backup_dir)) {
    $zips = glob($docs_backup_dir . 'docs_backup_*.zip');
    if ($zips) {
        rsort($zips);
        foreach ($zips as $f) {
            $docs_backups[] = [
                'nome'    => basename($f),
                'tamanho' => filesize($f),
                'data'    => filemtime($f),
            ];
        }
    }
}

// ── Contagem de arquivos enviados ─────────────────────────────────────────────
$total_arquivos = (int)$pdo->query("SELECT COUNT(*) FROM arquivos_assoc")->fetchColumn();
$total_tam_row  = $pdo->query("SELECT COALESCE(SUM(tamanho),0) FROM arquivos_assoc")->fetchColumn();
$total_tam_arq  = (int)$total_tam_row;

// ── Estatísticas do banco ─────────────────────────────────────────────────────
$stats = [
    'associados' => (int)$pdo->query("SELECT COUNT(*) FROM associados")->fetchColumn(),
    'documentos' => (int)$pdo->query("SELECT COUNT(*) FROM documentos")->fetchColumn(),
    'admins'     => (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn(),
    'arquivos'   => $total_arquivos,
];

function formatBytes($bytes) {
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1048576) return round($bytes/1024, 1) . ' KB';
    return round($bytes/1048576, 2) . ' MB';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="favicon.ico">
    <title>Backup — Colônia Z-35</title>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Noto+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
    <style>
        .backup-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 24px;
        }
        .backup-stat {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 20px 24px;
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .backup-stat-icon {
            width: 48px; height: 48px;
            border-radius: 12px;
            background: #1e3a5f;
            color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-size: 20px; flex-shrink: 0;
        }
        .backup-stat-num { font-family: 'Rajdhani',sans-serif; font-size: 28px; font-weight: 700; }
        .backup-stat-label { font-size: 12px; color: #6b7280; }
        .backup-row {
            display: flex; align-items: center; gap: 14px;
            padding: 14px 20px; border-bottom: 1px solid #f3f4f6;
        }
        .backup-row:last-child { border-bottom: none; }
        .backup-icon {
            width: 40px; height: 40px; border-radius: 10px;
            background: #f0fdf4; color: #16a34a;
            display: flex; align-items: center; justify-content: center;
            font-size: 18px; flex-shrink: 0;
        }
        .instrucoes {
            background: #fffbeb; border: 1px solid #fde68a;
            border-radius: 10px; padding: 16px 20px;
            font-size: 13px; color: #92400e; margin-bottom: 20px;
        }
        .instrucoes h4 { font-size: 13px; font-weight: 700; margin-bottom: 8px; }
        .instrucoes ol { padding-left: 18px; line-height: 2; }
        code {
            background: #f3f4f6; padding: 2px 6px;
            border-radius: 4px; font-family: monospace; font-size: 12px;
        }
        @media(max-width: 700px) { .backup-grid { grid-template-columns: 1fr; } }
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
                <h2 class="page-title-h2"><i class="fas fa-database"></i> Backup do Sistema</h2>
                <p class="page-subtitle-p">Faça backup dos dados para não perder informações</p>
            </div>
            <?php if ($is_super): ?>
            <div style="display:flex;gap:10px;flex-wrap:wrap">
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <button type="submit" name="fazer_backup" class="btn btn-success btn-lg">
                        <i class="fas fa-database"></i> Backup do Banco
                    </button>
                </form>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <button type="submit" name="fazer_backup_docs" class="btn btn-lg" style="background:#d97706;color:#fff;border-color:#d97706">
                        <i class="fas fa-folder-open"></i> Backup de Documentos
                    </button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($msg): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>
        <?php if ($erro): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($erro) ?></div>
        <?php endif; ?>

        <!-- ESTATÍSTICAS DO BANCO -->
        <div class="backup-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr))">
            <div class="backup-stat">
                <div class="backup-stat-icon"><i class="fas fa-users"></i></div>
                <div>
                    <div class="backup-stat-num"><?= $stats['associados'] ?></div>
                    <div class="backup-stat-label">Associados cadastrados</div>
                </div>
            </div>
            <div class="backup-stat">
                <div class="backup-stat-icon" style="background:#16a34a"><i class="fas fa-file-alt"></i></div>
                <div>
                    <div class="backup-stat-num"><?= $stats['documentos'] ?></div>
                    <div class="backup-stat-label">Documentos gerados</div>
                </div>
            </div>
            <div class="backup-stat">
                <div class="backup-stat-icon" style="background:#d97706"><i class="fas fa-paperclip"></i></div>
                <div>
                    <div class="backup-stat-num"><?= $stats['arquivos'] ?></div>
                    <div class="backup-stat-label">Arquivos enviados &middot; <?= formatBytes($total_tam_arq) ?></div>
                </div>
            </div>
        </div>

        <!-- INSTRUCOES DE RESTAURAÇÃO -->
        <div class="instrucoes">
            <h4><i class="fas fa-info-circle"></i> Como restaurar um backup</h4>
            <strong>Banco de dados (.sql):</strong>
            <ol>
                <li>Baixe o arquivo <code>.sql</code> desejado</li>
                <li>Abra o <strong>pgAdmin</strong> e selecione o banco <code>colonia_z35</code></li>
                <li>Clique em <strong>Query Tool</strong></li>
                <li>Abra o arquivo <code>.sql</code> baixado</li>
                <li>Pressione <strong>F5</strong> para executar</li>
            </ol>
            <strong>Documentos (ZIP):</strong>
            <ol>
                <li>Na lista de backups de documentos abaixo, clique em <strong>Restaurar</strong> no arquivo desejado</li>
                <li>Confirme a operação — os arquivos serão copiados automaticamente de volta para a pasta de uploads</li>
            </ol>
        </div>

        <!-- LISTA DE BACKUPS -->
        <div class="card">
            <div class="card-toolbar">
                <span><?= count($backups) ?> backup(s) disponível(is)</span>
            </div>

            <?php if (empty($backups)): ?>
            <div class="empty-state">
                <i class="fas fa-database"></i>
                <h3>Nenhum backup ainda</h3>
                <p>Clique em "Fazer Backup Agora" para criar o primeiro backup.</p>
            </div>
            <?php else: ?>
            <?php foreach ($backups as $b): ?>
            <div class="backup-row">
                <div class="backup-icon"><i class="fas fa-file-code"></i></div>
                <div style="flex:1">
                    <strong><?= htmlspecialchars($b['nome']) ?></strong>
                    <div style="font-size:12px;color:#6b7280;margin-top:2px">
                        <?= date('d/m/Y H:i:s', $b['data']) ?> ·
                        <?= formatBytes($b['tamanho']) ?>
                    </div>
                </div>
                <div class="actions">
                    <?php if ($is_super): ?>
                    <form method="post" style="display:inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="download" value="<?= htmlspecialchars($b['nome']) ?>">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fas fa-download"></i> Baixar
                        </button>
                    </form>
                    <form method="post" style="display:inline" onsubmit="return confirm('Excluir este backup?');">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="del" value="<?= htmlspecialchars($b['nome']) ?>">
                        <button type="submit" class="btn btn-danger btn-sm">
                            <i class="fas fa-trash"></i>
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- BACKUP DE DOCUMENTOS -->
        <div class="card" style="margin-top:24px">
            <div class="card-toolbar">
                <span style="display:flex;align-items:center;gap:8px">
                    <i class="fas fa-folder-open" style="color:#d97706"></i>
                    <strong>Backups de Documentos (ZIP)</strong>
                </span>
                <span style="font-size:12px;color:#6b7280"><?= count($docs_backups) ?> arquivo(s)</span>
            </div>

            <?php if (empty($docs_backups)): ?>
            <div class="empty-state">
                <i class="fas fa-folder-open"></i>
                <h3>Nenhum backup de documentos ainda</h3>
                <p>Clique em "Backup de Documentos" para criar um arquivo ZIP com todas as fotos e documentos dos associados.</p>
            </div>
            <?php else: ?>
            <?php foreach ($docs_backups as $b): ?>
            <div class="backup-row">
                <div class="backup-icon" style="background:#fff7ed;color:#d97706"><i class="fas fa-file-zipper"></i></div>
                <div style="flex:1">
                    <strong><?= htmlspecialchars($b['nome']) ?></strong>
                    <div style="font-size:12px;color:#6b7280;margin-top:2px">
                        <?= date('d/m/Y H:i:s', $b['data']) ?> &middot;
                        <?= formatBytes($b['tamanho']) ?>
                    </div>
                </div>
                <div class="actions">
                    <?php if ($is_super): ?>
                    <form method="post" style="display:inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="download_docs" value="<?= htmlspecialchars($b['nome']) ?>">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fas fa-download"></i> Baixar
                        </button>
                    </form>
                    <form method="post" style="display:inline" onsubmit="return confirm('Restaurar este backup? Os arquivos serão copiados de volta para a pasta de uploads.')">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="restaurar_docs" value="<?= htmlspecialchars($b['nome']) ?>">
                        <button type="submit" class="btn btn-sm" style="background:#16a34a;color:#fff;border-color:#16a34a">
                            <i class="fas fa-rotate-left"></i> Restaurar
                        </button>
                    </form>
                    <form method="post" style="display:inline" onsubmit="return confirm('Excluir este backup de documentos?')">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="del_docs" value="<?= htmlspecialchars($b['nome']) ?>">
                        <button type="submit" class="btn btn-danger btn-sm">
                            <i class="fas fa-trash"></i>
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>

    </div>
</div>
</body>
</html>
