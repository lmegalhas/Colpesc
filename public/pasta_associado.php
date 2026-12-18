<?php
require_once __DIR__ . '/../app/db.php';
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

include __DIR__ . '/../app/sidebar.php';

$can_edit = can_edit();

$id = isset($_GET['id']) && ctype_digit($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) { header('Location: index.php'); exit; }

$st = $pdo->prepare("SELECT * FROM associados WHERE id = ?");
$st->execute([$id]);
$assoc = $st->fetch();
if (!$assoc) { header('Location: index.php'); exit; }

$mat = $assoc['matricula'] ?: str_pad($assoc['id'], 4, '0', STR_PAD_LEFT);

// Garante que a pasta do associado exista
assoc_dir_ensure($id);
$pasta_base = assoc_dir($id);

// ── Arquivos enviados (tabela arquivos_assoc) ────────────────────────────────
$arqs = $pdo->prepare("
    SELECT id, nome_fantasia, nome_original, mime, tamanho, obs, caminho_arquivo, criado_em
    FROM arquivos_assoc
    WHERE associado_id = ?
    ORDER BY criado_em DESC
");
$arqs->execute([$id]);
$lista_arqs = $arqs->fetchAll();

// ── Documentos gerados (tabela documentos) ────────────────────────────────────
$docs_gerados = $pdo->prepare("
    SELECT id, tipo, titulo, conteudo, criado_em
    FROM documentos
    WHERE associado_id = ?
    ORDER BY criado_em DESC
");
$docs_gerados->execute([$id]);
$lista_docs = $docs_gerados->fetchAll();

$mime_icon = function(string $m): string {
    if (str_starts_with($m,'image/'))                       return 'fa-file-image';
    if ($m === 'application/pdf')                           return 'fa-file-pdf';
    if (str_contains($m,'word'))                            return 'fa-file-word';
    if (str_contains($m,'excel')||str_contains($m,'spreadsheet')) return 'fa-file-excel';
    return 'fa-file-alt';
};
$fmt_size = function(int $b): string {
    if ($b >= 1048576) return round($b/1048576,1).' MB';
    if ($b >= 1024)    return round($b/1024).' KB';
    return $b.' B';
};
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pasta — <?= htmlspecialchars($assoc['nome']) ?> — Colônia Z-35</title>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Noto+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
    <style>
        .pasta-card {
            background:#fff; border:1px solid var(--border); border-radius:12px;
            padding:20px 24px; margin-bottom:24px;
        }
        .pasta-card h3 {
            font-family:'Rajdhani',sans-serif; font-size:15px; font-weight:700;
            text-transform:uppercase; letter-spacing:.5px; margin:0 0 16px;
            display:flex; align-items:center; gap:8px; color:#1e3a5f;
        }
        .file-row {
            display:flex; align-items:center; gap:12px;
            padding:10px 12px; border-radius:8px; transition:background .15s;
            border-bottom:1px solid #f3f4f6;
        }
        .file-row:last-child { border-bottom:none; }
        .file-row:hover { background:#f9fafb; }
        .file-icon { font-size:22px; width:30px; text-align:center; flex-shrink:0; }
        .file-name { flex:1; font-size:13px; font-weight:600; word-break:break-all; }
        .file-meta { font-size:11px; color:#9ca3af; white-space:nowrap; }
        .file-obs  { font-size:11px; color:#6b7280; flex:1; }
        .file-actions { display:flex; gap:6px; flex-shrink:0; }
        .assoc-banner {
            display:flex; align-items:center; gap:20px; padding:20px 24px;
            background:#fff; border:1px solid var(--border); border-radius:12px;
            margin-bottom:24px; flex-wrap:wrap;
        }
        .assoc-foto {
            width:75px; height:100px; border-radius:6px; object-fit:cover;
            object-position:center top; border:3px solid var(--border); flex-shrink:0;
        }
        .assoc-foto-placeholder {
            width:75px; height:100px; border-radius:6px; background:#1e3a5f;
            color:#fff; display:flex; align-items:center; justify-content:center;
            font-family:'Rajdhani',sans-serif; font-size:32px; font-weight:700; flex-shrink:0;
        }
        .empty-hint { color:#9ca3af; font-size:13px; display:flex; align-items:center; gap:6px; }
        .doc-slug-badge {
            font-size:10px; background:#f3f4f6; color:#6b7280;
            padding:2px 7px; border-radius:20px; font-weight:600;
        }
        @media(max-width:640px){
            .file-row { flex-wrap:wrap; }
            .file-meta { width:100%; }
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
                <h2 class="page-title-h2"><i class="fas fa-folder-open"></i> Pasta do Associado</h2>
                <p class="page-subtitle-p">Foto, documentos enviados e histórico de documentos gerados</p>
            </div>
            <div style="display:flex;gap:8px">
                <a href="gerar_doc.php?associado_id=<?= $id ?>" class="btn btn-primary btn-sm">
                    <i class="fas fa-file-alt"></i> Gerar Documentos
                </a>
                <a href="cadastro.php?id=<?= $id ?>" class="btn btn-outline btn-sm">
                    <i class="fas fa-edit"></i> Editar Cadastro
                </a>
                <a href="index.php" class="btn btn-outline btn-sm">
                    <i class="fas fa-arrow-left"></i> Voltar
                </a>
            </div>
        </div>

        <!-- BANNER DO ASSOCIADO -->
        <?php $msg_pa = $_GET['msg'] ?? ''; ?>
        <?php if ($msg_pa === 'doc_del' || $msg_pa === 'doc_del_all'): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $msg_pa === 'doc_del_all' ? 'Todos os arquivos foram excluídos.' : 'Arquivo excluído com sucesso.' ?></div>
        <?php elseif ($msg_pa === 'doc_ok'): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> Arquivo enviado com sucesso.</div>
        <?php elseif ($msg_pa === 'foto_ok'): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> Foto atualizada com sucesso.</div>
        <?php elseif ($msg_pa === 'foto_fail'): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> Erro ao salvar a foto. Verifique o formato e tamanho (máx. 5 MB).</div>
        <?php elseif (in_array($msg_pa, ['doc_fail','doc_tipo','doc_nome_vazio'], true)): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> Erro ao enviar arquivo. Verifique nome, tipo e tamanho (máx. 15 MB).</div>
        <?php elseif ($msg_pa === 'doc_notfound'): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> Arquivo não encontrado.</div>
        <?php endif; ?>
        <div class="assoc-banner">
            <?php
            $foto_path = $assoc['foto'] ?? '';
            $foto_ok   = $foto_path !== '' && is_file(__DIR__ . '/' . $foto_path);
            ?>
            <?php if ($foto_ok): ?>
                <img src="<?= htmlspecialchars($foto_path) ?>" class="assoc-foto" alt="Foto">
            <?php else: ?>
                <div class="assoc-foto-placeholder"><?= htmlspecialchars(mb_strtoupper(mb_substr($assoc['nome'],0,1,'UTF-8'),'UTF-8')) ?></div>
            <?php endif; ?>
            <div style="flex:1">
                <div style="font-size:18px;font-weight:700"><?= htmlspecialchars($assoc['nome']) ?></div>
                <div style="font-size:12px;color:#6b7280;margin-top:4px">
                    Matrícula: <strong><?= htmlspecialchars($mat) ?></strong>
                    <?php if ($assoc['cpf']): ?> · CPF: <?= htmlspecialchars($assoc['cpf']) ?><?php endif; ?>
                    <?php if ($assoc['rgp']): ?> · RGP: <?= htmlspecialchars($assoc['rgp']) ?><?php endif; ?>
                    · <span class="badge badge-green"><?= htmlspecialchars($assoc['status_associado'] ?? 'ATIVO') ?></span>
                </div>
                <div style="font-size:11px;color:#9ca3af;margin-top:3px">
                    <i class="fas fa-folder" style="margin-right:4px"></i>
                    Pasta: <code>uploads/associados/<?= $id ?>/</code>
                </div>
            </div>
            <?php if ($can_edit): ?>
            <div style="text-align:right">
                <form method="post" action="update_foto.php" enctype="multipart/form-data" style="display:inline-flex;flex-direction:column;gap:6px">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(get_csrf_token()) ?>">
                    <input type="hidden" name="assoc_id" value="<?= $id ?>">
                    <label style="font-size:11px;color:#6b7280;text-align:center">Trocar foto</label>
                    <input type="file" name="foto" accept="image/*" class="form-input" style="font-size:11px;padding:4px 6px" required>
                    <button type="submit" class="btn btn-outline btn-sm"><i class="fas fa-camera"></i> Salvar foto</button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <!-- ARQUIVOS ENVIADOS -->
        <div class="pasta-card">
            <h3><i class="fas fa-paperclip"></i> Arquivos Enviados (<?= count($lista_arqs) ?>)</h3>

            <?php if ($msg_pa === 'doc_del'): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> Arquivo excluído com sucesso.</div>
            <?php elseif ($msg_pa === 'doc_del_all'): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> Todos os arquivos foram excluídos.</div>
            <?php elseif ($msg_pa === 'doc_notfound'): ?>
            <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> Arquivo não encontrado.</div>
            <?php endif; ?>

            <?php if (empty($lista_arqs)): ?>
            <p class="empty-hint"><i class="fas fa-info-circle"></i> Nenhum arquivo enviado para este associado.</p>
            <?php else: ?>
            <div>
                <?php foreach ($lista_arqs as $arq):
                    $nome_exib = $arq['nome_fantasia'] ?: $arq['nome_original'];
                    $icon      = $mime_icon($arq['mime'] ?? '');
                    $mid       = $arq['caminho_arquivo'] ?? '';
                ?>
                <div class="file-row">
                    <div class="file-icon"><i class="fas <?= $icon ?>"></i></div>
                    <div class="file-name">
                        <?= htmlspecialchars($nome_exib) ?>
                        <?php if ($arq['obs']): ?>
                        <div class="file-obs"><?= htmlspecialchars($arq['obs']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="file-meta">
                        <?= $fmt_size((int)$arq['tamanho']) ?><br>
                        <?= date('d/m/Y H:i', strtotime($arq['criado_em'])) ?>
                    </div>
                    <div class="file-actions">
                        <?php if ($mid !== ''): ?>
                        <a href="file.php?id=<?= urlencode($mid) ?>&assoc=<?= $id ?>&download=1"
                           class="btn btn-primary btn-sm" title="Baixar arquivo">
                            <i class="fas fa-download"></i> Baixar
                        </a>
                        <a href="file.php?id=<?= urlencode($mid) ?>&assoc=<?= $id ?>"
                           class="btn btn-outline btn-sm" target="_blank" title="Visualizar">
                            <i class="fas fa-eye"></i>
                        </a>
                        <?php endif; ?>
                        <?php if ($can_edit): ?>
                        <form method="post" action="delete_doc.php" onsubmit="return confirm('Excluir este arquivo permanentemente?')">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(get_csrf_token()) ?>">
                            <input type="hidden" name="assoc_id" value="<?= $id ?>">
                            <input type="hidden" name="doc_id"   value="<?= $arq['id'] ?>">
                            <input type="hidden" name="source"   value="pasta">
                            <button class="btn btn-danger btn-sm" title="Excluir"><i class="fas fa-trash"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if ($can_edit): ?>
            <div style="margin-top:16px;padding-top:14px;border-top:1px solid #f3f4f6">
                <form method="post" action="upload_doc.php" enctype="multipart/form-data"
                      style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(get_csrf_token()) ?>">
                    <input type="hidden" name="assoc_id" value="<?= $id ?>">
                                        <input type="hidden" name="source" value="pasta">
                    <div style="flex:2;min-width:180px">
                        <label style="font-size:12px;display:block;margin-bottom:4px">Nome do arquivo <span style="color:red">*</span></label>
                        <input type="text" name="new_name" class="form-input" placeholder="Ex: RGP 2024" required>
                    </div>
                    <div style="flex:3;min-width:200px">
                        <label style="font-size:12px;display:block;margin-bottom:4px">Selecionar arquivo <span style="color:#9ca3af">(PDF, imagem, Word, Excel, TXT — máx 15 MB)</span></label>
                        <input type="file" name="doc" class="form-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.heif,.doc,.docx,.xls,.xlsx,.txt" required>
                    </div>
                    <div style="flex:2;min-width:150px">
                        <label style="font-size:12px;display:block;margin-bottom:4px">Observação</label>
                        <input type="text" name="obs" class="form-input" placeholder="Opcional…">
                    </div>
                    <button type="submit" class="btn btn-primary" style="white-space:nowrap">
                        <i class="fas fa-upload"></i> Enviar
                    </button>
                </form>
            </div>
            <?php endif; ?>

            <?php if (!empty($_SESSION['is_super']) && !empty($lista_arqs)): ?>
            <div style="margin-top:10px;padding-top:10px;border-top:1px dashed #fca5a5">
                <form method="post" action="delete_all_docs.php"
                      onsubmit="return confirm('Apagar TODOS os <?= count($lista_arqs) ?> arquivo(s) deste associado? Esta ação é irreversível.')">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(get_csrf_token()) ?>">
                    <input type="hidden" name="assoc_id"   value="<?= $id ?>">
                    <button type="submit" class="btn btn-danger btn-sm">
                        <i class="fas fa-trash-alt"></i> Apagar todos os arquivos (super admin)
                    </button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <!-- DOCUMENTOS GERADOS -->
        <div class="pasta-card">
            <h3><i class="fas fa-file-alt"></i> Documentos Gerados (<?= count($lista_docs) ?>)</h3>

            <?php if (empty($lista_docs)): ?>
            <p class="empty-hint"><i class="fas fa-info-circle"></i> Nenhum documento gerado ainda.</p>
            <?php else: ?>
            <div>
                <?php
                $slug_map = [
                    'ficha'          => 'Ficha Cadastral',
                    'carteira'       => 'Carteira de Identificação',
                    'filiacao'       => 'Declaração de Filiação',
                    'residencia_mpa' => 'Declaração de Residência (MPA)',
                    'residencia_mte' => 'Declaração de Residência (MTE)',
                    'procuracao'     => 'Procuração – Seguro-Defeso',
                    'sdpa'           => 'Requerimento SDPA',
                    'termo_inss1'    => 'Termo INSS – Anexo VII',
                    'termo_inss2'    => 'Termo de Representação (INSS)',
                    'autorizacao'    => 'Termo de Autorização Gov.br',
                    'desligamento'   => 'Solicitação de Desligamento',
                ];
                foreach ($lista_docs as $doc):
                    // Extrai slug do campo conteudo (formato: "slug|Gerado em: ...")
                    $slug = '';
                    if (!empty($doc['conteudo']) && str_contains($doc['conteudo'], '|')) {
                        $slug = explode('|', $doc['conteudo'])[0];
                    }
                    $slug_label = $slug !== '' ? ($slug_map[$slug] ?? $slug) : '';
                ?>
                <div class="file-row">
                    <div class="file-icon"><i class="fas fa-file-alt" style="color:#1e3a5f"></i></div>
                    <div class="file-name">
                        <?= htmlspecialchars($doc['titulo']) ?>
                        <?php if ($slug_label && $slug_label !== $doc['titulo']): ?>
                        <span class="doc-slug-badge"><?= htmlspecialchars($slug_label) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="file-meta"><?= date('d/m/Y H:i', strtotime($doc['criado_em'])) ?></div>
                    <div class="file-actions">
                        <?php if ($slug !== ''): ?>
                        <a href="docs/doc_<?= htmlspecialchars($slug) ?>.php?id=<?= $id ?>"
                           class="btn btn-outline btn-sm" target="_blank" title="Visualizar">
                            <i class="fas fa-eye"></i> Ver
                        </a>
                        <a href="docs/doc_<?= htmlspecialchars($slug) ?>.php?id=<?= $id ?>&print=1"
                           class="btn btn-primary btn-sm" target="_blank" title="Imprimir / Exportar PDF">
                            <i class="fas fa-print"></i> Imprimir
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div style="margin-top:12px">
                <a href="gerar_doc.php?associado_id=<?= $id ?>" class="btn btn-primary btn-sm">
                    <i class="fas fa-plus"></i> Gerar novo documento
                </a>
            </div>
        </div>

    </div>
</div>
</body>
</html>
