<?php
require_once __DIR__ . '/../app/db.php';
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

include __DIR__ . '/../app/sidebar.php';

// Data inicial padrão: últimos 30 dias
$hoje = date('Y-m-d');
$default_ini = date('Y-m-d', strtotime('-30 days'));
$data_ini = $_GET['data_ini'] ?? $default_ini;
$erros = [];

$mulheres = [];
$homens = [];
$por_bairro = [];
$por_logradouro = [];
$bairro_filtro = trim($_GET['bairro'] ?? '');
$logradouro_filtro = trim($_GET['logradouro'] ?? '');
$result_bairro = [];
$result_logradouro = [];
$zona_rural_total = 0;

// Validação simples de data
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_ini)) {
    $erros[] = 'Data inválida. Use o formato AAAA-MM-DD.';
    $data_ini = $default_ini;
}

$ativos_no_periodo = 0;
$lista_contatos = [];
$novos_cadastrados = [];

if (empty($erros)) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM associados WHERE status_associado = 'ATIVO' AND criado_em >= ? AND criado_em <= NOW()");
    $stmt->execute([$data_ini]);
    $ativos_no_periodo = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT nome, cpf, telefone FROM associados WHERE criado_em >= ? AND criado_em <= NOW() ORDER BY criado_em DESC");
    $stmt->execute([$data_ini]);
    $lista_contatos = $stmt->fetchAll();

    $novos_cadastrados = $lista_contatos; // mesma lista de quem entrou no período

    $mulheres = $pdo->query("SELECT nome, cpf, telefone, bairro, endereco, cidade FROM associados WHERE sexo ILIKE 'F%' ORDER BY nome")->fetchAll();
    $homens   = $pdo->query("SELECT nome, cpf, telefone, bairro, endereco, cidade FROM associados WHERE sexo ILIKE 'M%' ORDER BY nome")->fetchAll();

    $por_bairro = $pdo->query("SELECT COALESCE(NULLIF(TRIM(bairro), ''), 'Não informado') AS bairro, COUNT(*) AS total FROM associados GROUP BY 1 ORDER BY total DESC, bairro")->fetchAll();
    $por_logradouro = $pdo->query("SELECT COALESCE(NULLIF(TRIM(endereco), ''), 'Não informado') AS logradouro, COUNT(*) AS total FROM associados GROUP BY 1 ORDER BY total DESC, logradouro")->fetchAll();

    $zona_rural_total = (int)$pdo->query("SELECT COUNT(*) FROM associados WHERE lower(TRIM(bairro)) LIKE 'zona rural%'")->fetchColumn();

    if ($bairro_filtro !== '') {
        $stmt = $pdo->prepare("SELECT nome, cpf, telefone, bairro, endereco, cidade FROM associados WHERE bairro ILIKE ? ORDER BY nome");
        $stmt->execute(['%' . $bairro_filtro . '%']);
        $result_bairro = $stmt->fetchAll();
    }

    if ($logradouro_filtro !== '') {
        $stmt = $pdo->prepare("SELECT nome, cpf, telefone, bairro, endereco, cidade FROM associados WHERE endereco ILIKE ? ORDER BY nome");
        $stmt->execute(['%' . $logradouro_filtro . '%']);
        $result_logradouro = $stmt->fetchAll();
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="favicon.ico">
    <title>Relatórios — Colônia Z-35</title>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Noto+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
    <style>
        .report-grid { display:grid; grid-template-columns: repeat(auto-fit,minmax(240px,1fr)); gap:12px; margin:18px 0; }
        .report-card { background:#fff; border:1px solid var(--border); border-radius:var(--radius); padding:16px; }
        .report-card h4 { margin:0 0 8px; font-size:15px; display:flex; align-items:center; gap:8px; }
        .report-table { width:100%; border-collapse:collapse; margin-top:10px; }
        .report-table th, .report-table td { padding:8px 10px; border-bottom:1px solid #f3f4f6; text-align:left; }
        .report-table th { background:#f9fafb; font-size:12px; text-transform:uppercase; letter-spacing:.02em; }
        .split-two { display:grid; grid-template-columns: repeat(auto-fit,minmax(320px,1fr)); gap:16px; }
        .pill { display:inline-flex; align-items:center; gap:6px; padding:6px 10px; border-radius:999px; background:#eef2ff; color:#4338ca; font-weight:600; font-size:13px; }
        @media print {
            body { background:#fff; }
            .sidebar, .topbar, .no-print, .menu-toggle, .theme-toggle { display:none !important; }
            .content { margin:0; padding:0; }
            .card { box-shadow:none; border:1px solid #e5e7eb; }
            .page-header-row { margin-top:0; }
            .report-table th { background:#f3f4f6 !important; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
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
            <span class="topbar-title">RELATÓRIOS</span>
        </div>
        <div class="topbar-actions">
            <button type="button" class="theme-toggle" onclick="toggleTheme()" aria-pressed="false" title="Modo escuro" aria-label="Modo escuro">
                <i class="fas fa-moon"></i>
            </button>
            <div class="topbar-user">
                <div class="user-avatar"><i class="fas fa-user-shield"></i></div>
                <?= htmlspecialchars(strtoupper($_SESSION['admin_nome'] ?? '')) ?>
            </div>
        </div>
    </header>

    <div class="content">
        <div class="page-header-row">
            <div>
                <h2 class="page-title-h2"><i class="fas fa-clipboard-list"></i> Relatórios por período</h2>
                <p class="page-subtitle-p">Filtre a partir de uma data específica até hoje.</p>
            </div>
        </div>

        <?php foreach ($erros as $e): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($e) ?></div>
        <?php endforeach; ?>

        <form method="get" class="card" style="padding:16px; display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap">
            <div style="flex:1; min-width:220px">
                <label>Data inicial</label>
                <input type="date" name="data_ini" class="form-input" value="<?= htmlspecialchars($data_ini) ?>" required>
            </div>
            <div>
                <button class="btn btn-success" type="submit"><i class="fas fa-filter"></i> Gerar</button>
            </div>
        </form>

        <div class="card no-print" style="margin-top:10px; padding:12px; display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap">
            <div>
                <strong>Imprimir relatórios</strong>
                <div style="color:#6b7280; font-size:13px;">Use o botão para gerar uma visualização limpa e imprimir.</div>
            </div>
            <div style="display:flex; gap:8px; align-items:center;">
                <button class="btn" type="button" onclick="window.print()" style="background:#111827; color:#fff;"><i class="fas fa-print"></i> Imprimir página</button>
            </div>
        </div>

        <div class="report-grid">
            <div class="report-card">
                <h4><i class="fas fa-user-check"></i> Ativos desde <?= date('d/m/Y', strtotime($data_ini)) ?></h4>
                <div class="stat-num" style="font-size:28px; font-weight:700;"><?= $ativos_no_periodo ?></div>
                <div style="color:#6b7280; font-size:13px;">Status ATIVO com cadastro no período.</div>
            </div>
            <div class="report-card">
                <h4><i class="fas fa-user-plus"></i> Novos cadastrados</h4>
                <div class="stat-num" style="font-size:28px; font-weight:700;"><?= count($novos_cadastrados) ?></div>
                <div style="color:#6b7280; font-size:13px;">Total de associados criados no período.</div>
            </div>
        </div>

        <div class="card no-print" style="margin-top:10px; padding:12px; display:flex; gap:8px; align-items:center; flex-wrap:wrap">
            <button class="btn" type="button" onclick="window.open('relatorio_doc.php?type=periodo&data_ini=<?= urlencode($data_ini) ?>','_blank')" style="background:#1f2937; color:#fff;"><i class="fas fa-file-alt"></i> Documento do período</button>
            <button class="btn" type="button" onclick="window.open('relatorio_doc.php?type=mulheres','_blank')" style="background:#be185d; color:#fff;"><i class="fas fa-venus"></i> Documento Mulheres</button>
            <button class="btn" type="button" onclick="window.open('relatorio_doc.php?type=homens','_blank')" style="background:#1d4ed8; color:#fff;"><i class="fas fa-mars"></i> Documento Homens</button>
            <button class="btn" type="button" onclick="window.open('relatorio_doc.php?type=bairro_logradouro&bairro=<?= urlencode($bairro_filtro) ?>&logradouro=<?= urlencode($logradouro_filtro) ?>','_blank')" style="background:#065f46; color:#fff;"><i class="fas fa-map-marked-alt"></i> Documento Bairro/Logradouro</button>
        </div>

        <div class="card" style="margin-top:14px; overflow:auto">
            <div class="card-toolbar"><strong>Contatos cadastrados no período</strong></div>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>CPF</th>
                        <th>Telefone</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($lista_contatos)): ?>
                    <tr><td colspan="3" style="text-align:center; color:#6b7280; padding:14px;">Nenhum registro no período.</td></tr>
                <?php else: ?>
                    <?php foreach ($lista_contatos as $c): ?>
                    <tr>
                        <td><?= htmlspecialchars($c['nome']) ?></td>
                        <td><?= htmlspecialchars($c['cpf'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($c['telefone'] ?: '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="page-header-row" style="margin-top:24px;">
            <div>
                <h2 class="page-title-h2"><i class="fas fa-venus-mars"></i> Relatórios por sexo</h2>
                <p class="page-subtitle-p">Listas completas de mulheres e homens, prontas para impressão.</p>
            </div>
        </div>
        <div class="report-grid">
            <div class="report-card">
                <h4><i class="fas fa-venus"></i> Mulheres cadastradas</h4>
                <div class="stat-num" style="font-size:28px; font-weight:700;"><?= count($mulheres) ?></div>
                <div style="color:#6b7280; font-size:13px;">Total de registros com sexo iniciado por "F".</div>
            </div>
            <div class="report-card">
                <h4><i class="fas fa-mars"></i> Homens cadastrados</h4>
                <div class="stat-num" style="font-size:28px; font-weight:700;"><?= count($homens) ?></div>
                <div style="color:#6b7280; font-size:13px;">Total de registros com sexo iniciado por "M".</div>
            </div>
        </div>

        <div class="split-two" style="margin-top:10px;">
            <div class="card" style="overflow:auto;">
                <div class="card-toolbar" style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                    <strong>Mulheres (<?= count($mulheres) ?>)</strong>
                    <a class="btn no-print" href="relatorio_doc.php?type=mulheres" target="_blank" style="background:#be185d; color:#fff; padding:6px 10px;"><i class="fas fa-file-alt"></i> Documento</a>
                </div>
                <div class="pill" style="margin:8px 0 0 0;">Pronto para imprimir</div>
                <table class="report-table" style="margin-top:10px;">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>CPF</th>
                            <th>Contato</th>
                            <th>Bairro</th>
                            <th>Logradouro</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($mulheres)): ?>
                        <tr><td colspan="5" style="text-align:center; color:#6b7280; padding:14px;">Nenhuma mulher cadastrada.</td></tr>
                    <?php else: ?>
                        <?php foreach ($mulheres as $c): ?>
                        <tr>
                            <td><?= htmlspecialchars($c['nome']) ?></td>
                            <td><?= htmlspecialchars($c['cpf'] ?: '—') ?></td>
                            <td><?= htmlspecialchars($c['telefone'] ?: '—') ?></td>
                            <td><?= htmlspecialchars($c['bairro'] ?: '—') ?></td>
                            <td><?= htmlspecialchars($c['endereco'] ?: '—') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="card" style="overflow:auto;">
                <div class="card-toolbar" style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                    <strong>Homens (<?= count($homens) ?>)</strong>
                    <a class="btn no-print" href="relatorio_doc.php?type=homens" target="_blank" style="background:#1d4ed8; color:#fff; padding:6px 10px;"><i class="fas fa-file-alt"></i> Documento</a>
                </div>
                <div class="pill" style="margin:8px 0 0 0;">Pronto para imprimir</div>
                <table class="report-table" style="margin-top:10px;">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>CPF</th>
                            <th>Contato</th>
                            <th>Bairro</th>
                            <th>Logradouro</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($homens)): ?>
                        <tr><td colspan="5" style="text-align:center; color:#6b7280; padding:14px;">Nenhum homem cadastrado.</td></tr>
                    <?php else: ?>
                        <?php foreach ($homens as $c): ?>
                        <tr>
                            <td><?= htmlspecialchars($c['nome']) ?></td>
                            <td><?= htmlspecialchars($c['cpf'] ?: '—') ?></td>
                            <td><?= htmlspecialchars($c['telefone'] ?: '—') ?></td>
                            <td><?= htmlspecialchars($c['bairro'] ?: '—') ?></td>
                            <td><?= htmlspecialchars($c['endereco'] ?: '—') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="page-header-row" style="margin-top:24px;">
            <div>
                <h2 class="page-title-h2"><i class="fas fa-map-marker-alt"></i> Distribuição por bairro e logradouro</h2>
                <p class="page-subtitle-p">Conte quantos associados moram em cada região ou filtre um endereço específico.</p>
            </div>
        </div>

        <form method="get" class="card no-print" style="padding:16px; display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap">
            <input type="hidden" name="data_ini" value="<?= htmlspecialchars($data_ini) ?>">
            <div style="flex:1; min-width:220px">
                <label for="f-bairro">Filtrar por bairro</label>
                <div class="search-input-wrap" data-search-submit>
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <input type="search" id="f-bairro" name="bairro" class="search-input" maxlength="120" autocomplete="off"
                           value="<?= htmlspecialchars($bairro_filtro) ?>" placeholder="Pesquisar bairro… (ex.: Centro)">
                </div>
            </div>
            <div style="flex:1; min-width:220px">
                <label for="f-logradouro">Filtrar por logradouro</label>
                <div class="search-input-wrap" data-search-submit>
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <input type="search" id="f-logradouro" name="logradouro" class="search-input" maxlength="120" autocomplete="off"
                           value="<?= htmlspecialchars($logradouro_filtro) ?>" placeholder="Pesquisar rua, travessa, vicinal…">
                </div>
            </div>
            <div style="display:flex; gap:8px;">
                <button class="btn btn-success" type="submit"><i class="fas fa-search"></i> Aplicar</button>
                <a class="btn" href="relatorios.php" style="background:#e5e7eb; color:#111827;">Limpar</a>
            </div>
        </form>

        <div class="split-two">
            <div class="card" style="overflow:auto;">
                <div class="card-toolbar"><strong>Contagem por bairro</strong></div>
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Bairro</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($por_bairro)): ?>
                        <tr><td colspan="2" style="text-align:center; color:#6b7280; padding:14px;">Nenhum registro encontrado.</td></tr>
                    <?php else: ?>
                        <?php foreach ($por_bairro as $b): ?>
                        <tr>
                            <td><?= htmlspecialchars($b['bairro']) ?></td>
                            <td><?= (int)$b['total'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="card" style="overflow:auto;">
                <div class="card-toolbar"><strong>Contagem por logradouro</strong></div>
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Logradouro</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($por_logradouro)): ?>
                        <tr><td colspan="2" style="text-align:center; color:#6b7280; padding:14px;">Nenhum registro encontrado.</td></tr>
                    <?php else: ?>
                        <?php foreach ($por_logradouro as $b): ?>
                        <tr>
                            <td><?= htmlspecialchars($b['logradouro']) ?></td>
                            <td><?= (int)$b['total'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card" style="margin-top:12px; overflow:auto;">
            <div class="card-toolbar"><strong>Documento por bairro</strong></div>
            <div style="padding:10px 12px; color:#374151; font-size:14px; display:flex; flex-wrap:wrap; gap:12px; align-items:center;">
                <form class="no-print" method="get" action="relatorio_doc.php" target="_blank" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
                    <input type="hidden" name="type" value="bairro_logradouro">
                    <label for="bairro_doc" style="color:#374151; font-size:13px;">Selecione um bairro:</label>
                    <select id="bairro_doc" name="bairro" style="min-width:220px; padding:8px; border:1px solid #d1d5db; border-radius:6px;">
                        <option value="">-- escolha --</option>
                        <?php foreach ($por_bairro as $b): ?>
                        <option value="<?= htmlspecialchars($b['bairro']) ?>"><?= htmlspecialchars($b['bairro']) ?> (<?= (int)$b['total'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn" type="submit" style="background:#111827; color:#fff;">
                        <i class="fas fa-file-alt"></i> Gerar documento
                    </button>
                </form>
                <div style="color:#6b7280; font-size:13px;">Gera o documento com contagens e listas apenas do bairro escolhido.</div>
            </div>
        </div>

        <?php if ($bairro_filtro !== ''): ?>
        <div class="card" style="margin-top:12px; overflow:auto;">
            <div class="card-toolbar" style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                <strong>Bairro filtrado: "<?= htmlspecialchars($bairro_filtro) ?>" (<?= count($result_bairro) ?> encontrados)</strong>
                <a class="btn no-print" href="relatorio_doc.php?type=bairro_logradouro&bairro=<?= urlencode($bairro_filtro) ?>&logradouro=" target="_blank" style="background:#111827; color:#fff; padding:6px 10px;"><i class="fas fa-file-alt"></i> Documento deste bairro</a>
            </div>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>CPF</th>
                        <th>Contato</th>
                        <th>Bairro</th>
                        <th>Logradouro</th>
                        <th>Cidade</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($result_bairro)): ?>
                    <tr><td colspan="6" style="text-align:center; color:#6b7280; padding:14px;">Nenhum associado encontrado para o bairro informado.</td></tr>
                <?php else: ?>
                    <?php foreach ($result_bairro as $c): ?>
                    <tr>
                        <td><?= htmlspecialchars($c['nome']) ?></td>
                        <td><?= htmlspecialchars($c['cpf'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($c['telefone'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($c['bairro'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($c['endereco'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($c['cidade'] ?: '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if ($logradouro_filtro !== ''): ?>
        <div class="card" style="margin-top:12px; overflow:auto;">
            <div class="card-toolbar" style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                <strong>Logradouro filtrado: "<?= htmlspecialchars($logradouro_filtro) ?>" (<?= count($result_logradouro) ?> encontrados)</strong>
                <a class="btn no-print" href="relatorio_doc.php?type=bairro_logradouro&bairro=&logradouro=<?= urlencode($logradouro_filtro) ?>" target="_blank" style="background:#111827; color:#fff; padding:6px 10px;"><i class="fas fa-file-alt"></i> Documento deste logradouro</a>
            </div>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>CPF</th>
                        <th>Contato</th>
                        <th>Bairro</th>
                        <th>Logradouro</th>
                        <th>Cidade</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($result_logradouro)): ?>
                    <tr><td colspan="6" style="text-align:center; color:#6b7280; padding:14px;">Nenhum associado encontrado para o logradouro informado.</td></tr>
                <?php else: ?>
                    <?php foreach ($result_logradouro as $c): ?>
                    <tr>
                        <td><?= htmlspecialchars($c['nome']) ?></td>
                        <td><?= htmlspecialchars($c['cpf'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($c['telefone'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($c['bairro'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($c['endereco'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($c['cidade'] ?: '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if ($bairro_filtro !== '' || $logradouro_filtro !== ''): ?>
        <div class="no-print" style="margin-top:12px; display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
            <button class="btn" type="button" onclick="window.open('relatorio_doc.php?type=bairro_logradouro&bairro=<?= urlencode($bairro_filtro) ?>&logradouro=<?= urlencode($logradouro_filtro) ?>','_blank')" style="background:#111827; color:#fff;">
                <i class="fas fa-file-alt"></i> Documento por bairro/logradouro
            </button>
            <span style="color:#6b7280; font-size:13px;">Gera o documento com contagens e listas filtradas.</span>
        </div>
        <?php else: ?>
        <div class="no-print" style="margin-top:12px; color:#6b7280; font-size:13px;">Informe um bairro ou logradouro para habilitar o documento.</div>
        <?php endif; ?>

    </div>
</div>

</body>
</html>
