<?php
require_once __DIR__ . '/../app/db.php';
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

include __DIR__ . '/../app/sidebar.php';

$mes_atual = (int)date('m');
$mes_sel   = isset($_GET['mes']) && ctype_digit($_GET['mes']) ? (int)$_GET['mes'] : $mes_atual;
$mes_sel   = max(1, min(12, $mes_sel));

$meses = ['','Janeiro','Fevereiro','Março','Abril','Maio','Junho',
          'Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];

// PostgreSQL: EXTRACT(MONTH FROM ...) em vez de strftime('%m', ...)
$stmt = $pdo->prepare("
    SELECT * FROM associados
    WHERE data_nascimento IS NOT NULL AND data_nascimento != ''
      AND data_nascimento ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'
      AND EXTRACT(MONTH FROM TO_DATE(data_nascimento, 'YYYY-MM-DD')) = :mes
    ORDER BY EXTRACT(DAY FROM TO_DATE(data_nascimento, 'YYYY-MM-DD'))
");
$stmt->execute([':mes' => $mes_sel]);
$lista = $stmt->fetchAll();

// Aniversariantes de hoje
$hoje_stmt = $pdo->prepare("
    SELECT * FROM associados
    WHERE data_nascimento IS NOT NULL AND data_nascimento != ''
      AND data_nascimento ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'
      AND TO_CHAR(TO_DATE(data_nascimento, 'YYYY-MM-DD'), 'MM-DD') = :hoje
");
$hoje_stmt->execute([':hoje' => date('m-d')]);
$hoje = $hoje_stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="favicon.ico">
    <title>Aniversariantes — Colônia Z-35</title>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Noto+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
    <style>
        .mes-tabs { display:flex; gap:6px; flex-wrap:wrap; margin-bottom:20px; }
        .mes-tab { padding:6px 14px; border-radius:20px; font-size:12.5px; font-weight:600; text-decoration:none; border:1px solid var(--border); color:var(--text-dim); background:#fff; transition:all .15s; }
        .mes-tab:hover { background:#f3f4f6; }
        .mes-tab.atual { border-color:#f59e0b; color:#d97706; }
        .mes-tab.active { background:#1e3a5f; color:#fff; border-color:#1e3a5f; }
        .mes-tab.active.atual { background:#f59e0b; border-color:#f59e0b; }
        .bday-row { display:flex; align-items:center; gap:14px; padding:14px 20px; border-bottom:1px solid #f3f4f6; }
        .bday-row:last-child { border-bottom:none; }
        .bday-dia { min-width:44px; height:44px; border-radius:10px; background:#1e3a5f; color:#fff; display:flex; flex-direction:column; align-items:center; justify-content:center; font-family:'Rajdhani',sans-serif; font-size:19px; font-weight:700; line-height:1; flex-shrink:0; }
        .bday-dia small { font-size:9px; font-weight:400; opacity:.7; }
        .bday-row.hoje-row .bday-dia { background:#f59e0b; }
        .today-banner { background:linear-gradient(135deg,#f59e0b,#d97706); color:#fff; border-radius:12px; padding:16px 20px; margin-bottom:20px; display:flex; align-items:center; gap:14px; }
        .today-banner i { font-size:28px; }
        .today-banner h3 { font-size:16px; font-weight:700; margin-bottom:2px; }
        .today-banner p  { font-size:13px; opacity:.9; }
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
                <h2 class="page-title-h2"><i class="fas fa-birthday-cake"></i> Aniversariantes</h2>
                <p class="page-subtitle-p">Mês de <?= $meses[$mes_sel] ?> — <?= count($lista) ?> aniversariante(s)</p>
            </div>
        </div>

        <?php if (!empty($hoje)): ?>
        <div class="today-banner">
            <i class="fas fa-birthday-cake"></i>
            <div>
                <h3>🎉 Aniversariante(s) de HOJE — <?= date('d/m') ?>!</h3>
                <p><?= implode(', ', array_map(fn($a) => htmlspecialchars($a['nome']), $hoje)) ?></p>
            </div>
        </div>
        <?php endif; ?>

        <div class="mes-tabs">
            <?php for ($m = 1; $m <= 12; $m++): ?>
            <a href="?mes=<?= $m ?>" class="mes-tab <?= $m===$mes_sel?'active':'' ?> <?= $m===$mes_atual?'atual':'' ?>">
                <?= mb_substr($meses[$m], 0, 3, 'UTF-8') ?>
            </a>
            <?php endfor; ?>
        </div>

        <div class="card">
            <?php if (empty($lista)): ?>
            <div class="empty-state">
                <i class="fas fa-birthday-cake"></i>
                <h3>Nenhum aniversariante em <?= $meses[$mes_sel] ?></h3>
                <p>Os associados com data de nascimento preenchida aparecem aqui.</p>
            </div>
            <?php else:
                foreach ($lista as $a):
                    $d_num  = date('d', strtotime($a['data_nascimento']));
                    $isHoje = date('m-d') === date('m-d', strtotime($a['data_nascimento']));
                    $idade  = (int)date('Y') - (int)date('Y', strtotime($a['data_nascimento']));
            ?>
            <div class="bday-row <?= $isHoje ? 'hoje-row' : '' ?>">
                <div class="bday-dia">
                    <?= $d_num ?>
                    <small><?= strtoupper(mb_substr($meses[$mes_sel],0,3,'UTF-8')) ?></small>
                </div>
                <div style="flex:1">
                    <strong><?= htmlspecialchars($a['nome']) ?></strong>
                    <div style="font-size:12px;color:#6b7280;margin-top:2px">
                        <?php if ($a['cpf']): ?>CPF: <?= htmlspecialchars($a['cpf']) ?> · <?php endif; ?>
                        <?= $idade ?> anos
                        <?php if ($isHoje): ?>
                            <span class="badge badge-yellow" style="margin-left:6px"><i class="fas fa-star"></i> Hoje!</span>
                        <?php endif; ?>
                    </div>
                </div>
                <a href="cadastro.php?id=<?= $a['id'] ?>" class="btn btn-outline btn-sm">
                    <i class="fas fa-user"></i> Ver
                </a>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>
</body>
</html>
