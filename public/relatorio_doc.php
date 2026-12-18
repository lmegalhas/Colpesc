<?php
require_once __DIR__ . '/../app/db.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$type = $_GET['type'] ?? 'periodo';
$data_ini = $_GET['data_ini'] ?? date('Y-m-d', strtotime('-30 days'));
$bairro_filtro = trim($_GET['bairro'] ?? '');
$logradouro_filtro = trim($_GET['logradouro'] ?? '');

// Valida data
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_ini)) {
    $data_ini = date('Y-m-d', strtotime('-30 days'));
}

$meses_pt = ['janeiro','fevereiro','marco','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'];
$data_ext = intval(date('d')) . ' de ' . $meses_pt[intval(date('m'))-1] . ' de ' . date('Y');

// Consultas
$dados = [
    'ativos' => 0,
    'novos' => 0,
    'lista' => [],
    'mulheres' => [],
    'homens' => [],
    'por_bairro' => [],
    'por_logradouro' => [],
    'result_bairro' => [],
    'result_logradouro' => [],
];

if ($type === 'periodo') {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM associados WHERE status_associado = 'ATIVO' AND criado_em >= ? AND criado_em <= NOW()");
    $stmt->execute([$data_ini]);
    $dados['ativos'] = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT nome, cpf, telefone FROM associados WHERE criado_em >= ? AND criado_em <= NOW() ORDER BY criado_em DESC");
    $stmt->execute([$data_ini]);
    $lista = $stmt->fetchAll();
    $dados['lista'] = $lista;
    $dados['novos'] = count($lista);
} elseif ($type === 'mulheres' || $type === 'homens') {
    $prefix = $type === 'mulheres' ? 'F' : 'M';
    $stmt = $pdo->prepare("SELECT nome, cpf, telefone, bairro, endereco FROM associados WHERE sexo ILIKE ? ORDER BY nome");
    $stmt->execute([$prefix . '%']);
    $dados[$type] = $stmt->fetchAll();
} elseif ($type === 'bairro_logradouro') {
    $dados['por_bairro'] = $pdo->query("SELECT COALESCE(NULLIF(TRIM(bairro), ''), 'Nao informado') AS bairro, COUNT(*) AS total FROM associados GROUP BY 1 ORDER BY total DESC, bairro")->fetchAll();
    $dados['por_logradouro'] = $pdo->query("SELECT COALESCE(NULLIF(TRIM(endereco), ''), 'Nao informado') AS logradouro, COUNT(*) AS total FROM associados GROUP BY 1 ORDER BY total DESC, logradouro")->fetchAll();

    if ($bairro_filtro !== '') {
        $stmt = $pdo->prepare("SELECT nome, cpf, telefone, bairro, endereco, cidade FROM associados WHERE bairro ILIKE ? ORDER BY nome");
        $stmt->execute(['%' . $bairro_filtro . '%']);
        $dados['result_bairro'] = $stmt->fetchAll();
    }
    if ($logradouro_filtro !== '') {
        $stmt = $pdo->prepare("SELECT nome, cpf, telefone, bairro, endereco, cidade FROM associados WHERE endereco ILIKE ? ORDER BY nome");
        $stmt->execute(['%' . $logradouro_filtro . '%']);
        $dados['result_logradouro'] = $stmt->fetchAll();
    }
}

function h($v) { return htmlspecialchars($v ?? ''); }
function printToolbar() { ?>
<div class="doc-toolbar">
    <button onclick="window.print()" class="btn-doc btn-print">🖨️ Imprimir / Salvar PDF</button>
    <a href="relatorios.php" class="btn-doc btn-back">← Voltar aos Relatórios</a>
</div>
<?php }
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Relatorio <?= h($type) ?> — Colonia Z-35</title>
<link rel="icon" type="image/svg+xml" href="favicon.svg">
<link rel="icon" type="image/png" href="favicon-96x96.png" sizes="96x96">
<link rel="shortcut icon" href="favicon.ico">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Times New Roman', Times, serif; background:#e5e7eb; padding:20px; }
.doc-wrapper { max-width: 900px; margin:0 auto; }
.doc-toolbar { display:flex; gap:10px; margin-bottom:16px; flex-wrap:wrap; }
.btn-doc { padding:8px 16px; border-radius:8px; font-size:13px; font-weight:600; border:none; cursor:pointer; text-decoration:none; display:inline-flex; align-items:center; gap:6px; }
.btn-print { background:#1e3a5f; color:#fff; }
.btn-back { background:#fff; color:#374151; border:1px solid #d1d5db; }
.doc-page { background:#fff; padding:18mm 16mm; min-height: 280mm; box-shadow:0 2px 16px rgba(0,0,0,.12); }
h1 { font-size:16pt; text-align:center; margin-bottom:4pt; text-transform:uppercase; }
h2 { font-size:13pt; text-align:center; margin-bottom:12pt; text-transform:uppercase; }
p.meta { text-align:center; font-size:10pt; margin-bottom:6pt; }
.table { width:100%; border-collapse:collapse; font-size:10pt; margin-top:10pt; }
.table th, .table td { border:1px solid #000; padding:6px 8px; text-align:left; }
.stat-box { display:flex; gap:12px; flex-wrap:wrap; margin:12pt 0; }
.stat { padding:10px 14px; border:1px solid #000; border-radius:8px; font-size:11pt; font-weight:bold; }
.section { margin-top:14pt; }
.subtitle { font-size:11pt; font-weight:bold; margin-bottom:6pt; }
@media print { body { background:#fff; padding:0; } .doc-toolbar { display:none !important; } .doc-page { box-shadow:none; } }
</style>
<link rel="manifest" href="site.webmanifest">
<meta name="theme-color" content="#0b3d24">
</head>
<body>
<div class="doc-wrapper">
<?php printToolbar(); ?>
<div class="doc-page">
    <h1>Colonia de Pescadores Z-35 de Bagre</h1>
    <p class="meta">Relatorio gerado em <?= h($data_ext) ?></p>
    <hr style="margin:8pt 0; border:none; border-top:1px solid #000;">
<?php if ($type === 'periodo'): ?>
    <h2>Relatorio por Periodo</h2>
    <p class="meta">A partir de <?= h(date('d/m/Y', strtotime($data_ini))) ?> ate hoje</p>
    <div class="stat-box">
        <div class="stat">Ativos desde a data: <?= (int)$dados['ativos'] ?></div>
        <div class="stat">Novos cadastrados: <?= (int)$dados['novos'] ?></div>
    </div>
    <div class="section">
        <div class="subtitle">Contatos cadastrados</div>
        <?php if (empty($dados['lista'])): ?>
            <p style="font-size:10pt;">Nenhum registro no periodo.</p>
        <?php else: ?>
        <table class="table">
            <thead><tr><th>Nome</th><th>CPF</th><th>Telefone</th></tr></thead>
            <tbody>
            <?php foreach ($dados['lista'] as $c): ?>
            <tr>
                <td><?= h($c['nome']) ?></td>
                <td><?= h($c['cpf'] ?: '—') ?></td>
                <td><?= h($c['telefone'] ?: '—') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
<?php elseif ($type === 'mulheres' || $type === 'homens'): ?>
    <h2><?= $type === 'mulheres' ? 'Relatorio de Mulheres' : 'Relatorio de Homens' ?></h2>
    <?php $lista = $dados[$type]; ?>
    <p class="meta">Total: <?= count($lista) ?></p>
    <?php if (empty($lista)): ?>
        <p style="font-size:10pt;">Nenhum registro encontrado.</p>
    <?php else: ?>
    <table class="table">
        <thead><tr><th>Nome</th><th>CPF</th><th>Contato</th><th>Bairro</th><th>Logradouro</th></tr></thead>
        <tbody>
        <?php foreach ($lista as $c): ?>
        <tr>
            <td><?= h($c['nome']) ?></td>
            <td><?= h($c['cpf'] ?: '—') ?></td>
            <td><?= h($c['telefone'] ?: '—') ?></td>
            <td><?= h($c['bairro'] ?: '—') ?></td>
            <td><?= h($c['endereco'] ?: '—') ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
<?php elseif ($type === 'bairro_logradouro'): ?>
    <h2>Relatorio por Bairro e Logradouro</h2>
    <p class="meta">Filtros aplicados: Bairro "<?= h($bairro_filtro) ?>" | Logradouro "<?= h($logradouro_filtro) ?>"</p>

    <?php if ($bairro_filtro === ''): ?>
    <div class="section">
        <div class="subtitle">Contagem por bairro</div>
        <?php if (empty($dados['por_bairro'])): ?>
            <p style="font-size:10pt;">Nenhum registro encontrado.</p>
        <?php else: ?>
        <table class="table">
            <thead><tr><th>Bairro</th><th>Total</th></tr></thead>
            <tbody>
            <?php foreach ($dados['por_bairro'] as $b): ?>
            <tr><td><?= h($b['bairro']) ?></td><td><?= (int)$b['total'] ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <div class="section">
        <div class="subtitle">Contagem por logradouro</div>
        <?php if (empty($dados['por_logradouro'])): ?>
            <p style="font-size:10pt;">Nenhum registro encontrado.</p>
        <?php else: ?>
        <table class="table">
            <thead><tr><th>Logradouro</th><th>Total</th></tr></thead>
            <tbody>
            <?php foreach ($dados['por_logradouro'] as $b): ?>
            <tr><td><?= h($b['logradouro']) ?></td><td><?= (int)$b['total'] ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($bairro_filtro !== ''): ?>
    <div class="section">
        <div class="subtitle">Filtrado por bairro: "<?= h($bairro_filtro) ?>" (<?= count($dados['result_bairro']) ?> encontrados)</div>
        <?php if (empty($dados['result_bairro'])): ?>
            <p style="font-size:10pt;">Nenhum associado encontrado para o bairro informado.</p>
        <?php else: ?>
        <table class="table">
            <thead><tr><th>Nome</th><th>CPF</th><th>Contato</th><th>Bairro</th><th>Logradouro</th><th>Cidade</th></tr></thead>
            <tbody>
            <?php foreach ($dados['result_bairro'] as $c): ?>
            <tr>
                <td><?= h($c['nome']) ?></td>
                <td><?= h($c['cpf'] ?: '—') ?></td>
                <td><?= h($c['telefone'] ?: '—') ?></td>
                <td><?= h($c['bairro'] ?: '—') ?></td>
                <td><?= h($c['endereco'] ?: '—') ?></td>
                <td><?= h($c['cidade'] ?: '—') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($logradouro_filtro !== ''): ?>
    <div class="section">
        <div class="subtitle">Filtrado por logradouro: "<?= h($logradouro_filtro) ?>" (<?= count($dados['result_logradouro']) ?> encontrados)</div>
        <?php if (empty($dados['result_logradouro'])): ?>
            <p style="font-size:10pt;">Nenhum associado encontrado para o logradouro informado.</p>
        <?php else: ?>
        <table class="table">
            <thead><tr><th>Nome</th><th>CPF</th><th>Contato</th><th>Bairro</th><th>Logradouro</th><th>Cidade</th></tr></thead>
            <tbody>
            <?php foreach ($dados['result_logradouro'] as $c): ?>
            <tr>
                <td><?= h($c['nome']) ?></td>
                <td><?= h($c['cpf'] ?: '—') ?></td>
                <td><?= h($c['telefone'] ?: '—') ?></td>
                <td><?= h($c['bairro'] ?: '—') ?></td>
                <td><?= h($c['endereco'] ?: '—') ?></td>
                <td><?= h($c['cidade'] ?: '—') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>
</div>
</div>
</body>
</html>
