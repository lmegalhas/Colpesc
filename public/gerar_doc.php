<?php
require_once __DIR__ . '/../app/db.php';

if (is_readonly()) {
    header('Location: documentos.php?msg=readonly');
    exit;
}

include __DIR__ . '/../app/sidebar.php';

$busca_assoc = trim($_GET['q'] ?? '');
if ($busca_assoc !== '') {
    $like = "%$busca_assoc%";
    // Busca acento-insensível em nome/apelido e por matrícula
    $st = $pdo->prepare("
        SELECT id, matricula, nome
        FROM associados
        WHERE unaccent(nome)    ILIKE unaccent(?)
           OR unaccent(apelido) ILIKE unaccent(?)
           OR matricula         ILIKE ?
        ORDER BY nome
    ");
    $st->execute([$like, $like, $like]);
    $lista_assoc = $st->fetchAll();
} else {
    $lista_assoc = $pdo->query("SELECT id, matricula, nome FROM associados ORDER BY nome")->fetchAll();
}
$assoc_id    = isset($_GET['associado_id']) && ctype_digit($_GET['associado_id'])
             ? (int)$_GET['associado_id'] : 0;

$assoc = null;
if ($assoc_id) {
    $s = $pdo->prepare("SELECT * FROM associados WHERE id = ?");
    $s->execute([$assoc_id]);
    $assoc = $s->fetch();
}

// Documentos disponíveis com ícone, cor e descrição
$documentos = [
    // Identificação
    ['slug'=>'ficha',         'icon'=>'fa-id-card',      'cor'=>'blue',   'titulo'=>'Ficha Cadastral',                 'desc'=>'Dados completos do associado'],
    ['slug'=>'carteira',      'icon'=>'fa-address-card', 'cor'=>'navy',   'titulo'=>'Carteira de Identificação',       'desc'=>'Carteirinha com foto e dados'],
    // Declarações
    ['slug'=>'filiacao',      'icon'=>'fa-file-signature','cor'=>'green', 'titulo'=>'Declaração de Filiação',          'desc'=>'MAPA – para RGP e seguro-defeso'],
    ['slug'=>'residencia_mpa','icon'=>'fa-home',         'cor'=>'green',  'titulo'=>'Declaração de Residência (MPA)',  'desc'=>'Ministério da Pesca e Aquicultura'],
    ['slug'=>'residencia_mte','icon'=>'fa-home',         'cor'=>'teal',   'titulo'=>'Declaração de Residência (MTE)',  'desc'=>'Ministério do Trabalho e Emprego'],
    // Seguro-Defeso
    ['slug'=>'procuracao',    'icon'=>'fa-gavel',        'cor'=>'gold',   'titulo'=>'Procuração – Seguro-Defeso',      'desc'=>'Para requerimento 2025/2026'],
    ['slug'=>'sdpa',          'icon'=>'fa-file-alt',     'cor'=>'gold',   'titulo'=>'Requerimento SDPA',               'desc'=>'Seguro-desemprego pescador artesanal'],
    // INSS
    ['slug'=>'termo_inss1',   'icon'=>'fa-building',     'cor'=>'red',    'titulo'=>'Termo INSS – Anexo VII',          'desc'=>'Portaria 1/DIRAT/DIRBEN/INSS 2017'],
    ['slug'=>'termo_inss2',   'icon'=>'fa-building',     'cor'=>'red',    'titulo'=>'Termo de Representação (INSS)',  'desc'=>'Portaria 3/DIRAT/DIRBEN/INSS 2017'],
    // Outros
    ['slug'=>'autorizacao',   'icon'=>'fa-laptop',       'cor'=>'purple', 'titulo'=>'Termo de Autorização Gov.br',     'desc'=>'Acesso sistemas: INSS, e-Social, ECAC'],
    ['slug'=>'desligamento',  'icon'=>'fa-user-minus',   'cor'=>'orange', 'titulo'=>'Solicitação de Desligamento',     'desc'=>'Pedido de saída da colônia'],
];

$cor_map = [
    'blue'  =>'#2563eb','navy'=>'#1e3a5f','green'=>'#16a34a','teal'=>'#0d9488',
    'gold'  =>'#d97706','red' =>'#dc2626','purple'=>'#7c3aed','orange'=>'#ea580c',
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="favicon.ico">
    <title>Gerar Documentos — Colônia Z-35</title>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Noto+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
    <style>
        .assoc-picker {
            background: #fff; border: 1px solid var(--border); border-radius: var(--radius);
            padding: 20px 24px; margin-bottom: 24px;
            display: flex; align-items: center; gap: 16px; flex-wrap: wrap;
        }
        .assoc-picker label { font-weight: 600; font-size: 13px; color: #374151; white-space: nowrap; }
        .assoc-picker select { flex: 1; min-width: 260px; }
        .assoc-info-bar {
            background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px;
            padding: 12px 18px; margin-bottom: 24px; display: flex; align-items: center;
            gap: 14px; flex-wrap: wrap;
        }
        .assoc-info-bar .ai-avatar {
            width: 44px; height: 44px; border-radius: 50%; background: #1e3a5f;
            color: #fff; display: flex; align-items: center; justify-content: center;
            font-family: 'Rajdhani',sans-serif; font-weight: 700; font-size: 18px; flex-shrink: 0;
        }
        .assoc-info-bar .ai-name { font-weight: 700; font-size: 14px; }
        .assoc-info-bar .ai-meta { font-size: 12px; color: #6b7280; margin-top: 2px; }
        .docs-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 14px;
        }
        .doc-card {
            background: #fff; border: 1px solid var(--border); border-radius: 12px;
            padding: 18px 20px; cursor: pointer; transition: all .15s;
            display: flex; align-items: flex-start; gap: 14px;
            text-decoration: none; color: inherit;
        }
        .doc-card:hover { box-shadow: 0 4px 16px rgba(0,0,0,.1); transform: translateY(-1px); border-color: #cbd5e1; }
        .doc-card.disabled { opacity: .45; pointer-events: none; cursor: default; }
        .doc-icon {
            width: 44px; height: 44px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 18px; color: #fff; flex-shrink: 0;
        }
        .doc-title { font-weight: 700; font-size: 13.5px; line-height: 1.3; margin-bottom: 4px; }
        .doc-desc  { font-size: 11.5px; color: #6b7280; line-height: 1.4; }
        .doc-arrow { margin-left: auto; color: #d1d5db; font-size: 12px; align-self: center; flex-shrink: 0; }
        .section-label-docs {
            font-family: 'Rajdhani',sans-serif; font-weight: 700; font-size: 11px;
            text-transform: uppercase; letter-spacing: 1px; color: #9ca3af;
            margin: 20px 0 10px; grid-column: 1/-1;
        }
        .hint-box {
            background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px;
            padding: 14px 18px; font-size: 12.5px; color: #92400e;
            display: flex; align-items: center; gap: 10px; margin-bottom: 20px;
        }
    </style>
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
                <h2 class="page-title-h2"><i class="fas fa-file-alt"></i> Gerar Documentos</h2>
                <p class="page-subtitle-p">Selecione o associado, depois clique no documento desejado</p>
            </div>
            <a href="documentos.php" class="btn btn-outline"><i class="fas fa-history"></i> Histórico</a>
        </div>

        <!-- SELEÇÃO DO ASSOCIADO -->
        <form method="get" class="assoc-picker">
            <label><i class="fas fa-user" style="color:#f59e0b;margin-right:6px"></i> Associado:</label>

            <div class="form-input" style="display:flex;align-items:center;gap:8px;max-width:420px;padding:0 0 0 12px">
                <i class="fas fa-search" style="color:#9ca3af"></i>
                <input type="text" name="q" value="<?= htmlspecialchars($busca_assoc) ?>" placeholder="Buscar por nome ou matrícula" style="border:none;outline:none;background:transparent;width:100%;padding:10px 6px;font-size:13px">
                <?php if ($busca_assoc !== ''): ?>
                <a href="gerar_doc.php" class="btn btn-outline btn-sm" style="margin-right:6px"><i class="fas fa-times"></i></a>
                <?php endif; ?>
            </div>

            <select name="associado_id" class="form-input" style="max-width:400px">
                <option value="">— Selecione o associado —</option>
                <?php foreach ($lista_assoc as $al): ?>
                <option value="<?= $al['id'] ?>" <?= $assoc_id===$al['id']?'selected':'' ?>>
                    <?php if ($al['matricula']): ?>[<?= htmlspecialchars($al['matricula']) ?>] <?php endif; ?>
                    <?= htmlspecialchars($al['nome']) ?>
                </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn btn-primary btn-sm">
                <i class="fas fa-search"></i> Buscar
            </button>

            <?php if ($assoc): ?>
            <a href="cadastro.php?id=<?= $assoc['id'] ?>" class="btn btn-outline btn-sm">
                <i class="fas fa-edit"></i> Editar dados
            </a>
            <?php endif; ?>
        </form>

        <?php if ($assoc): ?>
        <!-- Info do associado selecionado -->
        <div class="assoc-info-bar">
            <?php
            $letra = strtoupper(mb_substr($assoc['nome'], 0, 1, 'UTF-8'));
            $mat   = $assoc['matricula'] ?: str_pad($assoc['id'], 4, '0', STR_PAD_LEFT);
            ?>
            <div class="ai-avatar">
                <?php if (!empty($assoc['foto']) && file_exists(__DIR__.'/'.$assoc['foto'])): ?>
                    <img src="<?= htmlspecialchars($assoc['foto']) ?>" style="width:44px;height:44px;border-radius:50%;object-fit:cover">
                <?php else: ?>
                    <?= $letra ?>
                <?php endif; ?>
            </div>
            <div>
                <div class="ai-name"><?= htmlspecialchars($assoc['nome']) ?></div>
                <div class="ai-meta">
                    Mat.: <strong><?= htmlspecialchars($mat) ?></strong>
                    <?php if ($assoc['cpf']): ?> · CPF: <?= htmlspecialchars($assoc['cpf']) ?><?php endif; ?>
                    <?php if ($assoc['rgp']): ?> · RGP: <?= htmlspecialchars($assoc['rgp']) ?><?php endif; ?>
                    · <span class="badge badge-green" style="font-size:10px"><?= htmlspecialchars($assoc['status_associado']) ?></span>
                </div>
            </div>
        </div>

        <?php else: ?>
        <div class="hint-box">
            <i class="fas fa-arrow-up" style="font-size:18px"></i>
            <span>Selecione um associado acima para habilitar a geração de documentos.</span>
        </div>
        <?php endif; ?>

        <!-- GRADE DE DOCUMENTOS -->
        <div class="docs-grid">
            <?php
            $grupos = [
                'Identificação'     => ['ficha','carteira'],
                'Declarações'       => ['filiacao','residencia_mpa','residencia_mte'],
                'Seguro-Defeso'     => ['procuracao','sdpa'],
                'INSS'              => ['termo_inss1','termo_inss2'],
                'Outros'            => ['autorizacao','desligamento'],
            ];
            foreach ($grupos as $grupo_nome => $slugs_grupo):
            ?>
            <div class="section-label-docs"><?= $grupo_nome ?></div>
            <?php foreach ($documentos as $doc):
                if (!in_array($doc['slug'], $slugs_grupo)) continue;
                $url = $assoc ? "docs/doc_{$doc['slug']}.php?id={$assoc['id']}" : '#';
                $disabled = $assoc ? '' : 'disabled';
                $cor = $cor_map[$doc['cor']] ?? '#1e3a5f';
            ?>
            <a href="<?= $url ?>" class="doc-card <?= $disabled ?>" target="_blank">
                <div class="doc-icon" style="background:<?= $cor ?>">
                    <i class="fas <?= $doc['icon'] ?>"></i>
                </div>
                <div style="flex:1">
                    <div class="doc-title"><?= htmlspecialchars($doc['titulo']) ?></div>
                    <div class="doc-desc"><?= htmlspecialchars($doc['desc']) ?></div>
                </div>
                <i class="fas fa-external-link-alt doc-arrow"></i>
            </a>
            <?php endforeach; ?>
            <?php endforeach; ?>
        </div>

    </div>
</div>
    </body>
    </html>
