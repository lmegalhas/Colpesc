<?php

require_once __DIR__ . '/../app/db.php';
$can_edit = can_edit();
$csrf_token = get_csrf_token();
$colonia_nome = 'COLÔNIA DE PESCADORES Z-35 DE BAGRE';
$colonia_cnpj = '02.992.490/0001-85';
$colonia_logo = 'css/brasao.png';

// ── Exclusão ─────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['del']) && ctype_digit((string)$_POST['del'])) {
    require_csrf_token();
    if (!$can_edit) {
        header('Location: index.php?msg=readonly');
        exit;
    }
    $id_del = (int)$_POST['del'];
    try {
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM documentos WHERE associado_id = ?")->execute([$id_del]);
        $pdo->prepare("DELETE FROM associados WHERE id = ?")->execute([$id_del]);
        $pdo->commit();
        header('Location: index.php?msg=excluido');
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        header('Location: index.php?msg=erro');
        exit;
    }
}

include __DIR__ . '/../app/sidebar.php';

// ── Filtros e busca ───────────────────────────────────────────────────────────
$busca  = trim($_GET['q']      ?? '');
$status = trim($_GET['status'] ?? '');
$ordem  = in_array($_GET['ordem'] ?? '', ['nome','matricula','criado_em']) ? ($_GET['ordem'] ?? 'nome') : 'nome';
$pp_raw = isset($_GET['pp']) ? (int)$_GET['pp'] : 10;
$pp     = in_array($pp_raw, [10,25,50,100]) ? $pp_raw : 10;
$pagina = max(1, (int)($_GET['p'] ?? 1));

$where  = [];
$params = [];

if ($busca !== '') {
    $where[]  = "(unaccent(nome) ILIKE unaccent(?) OR cpf ILIKE ? OR matricula ILIKE ? OR telefone ILIKE ? OR unaccent(apelido) ILIKE unaccent(?))";
    $like     = "%$busca%";
    array_push($params, $like, $like, $like, $like, $like);
}
if ($status !== '') {
    $where[]  = "status_associado = ?";
    $params[] = $status;
}

$sql_where = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM associados $sql_where");
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();

$total_pags = max(1, (int)ceil($total / $pp));
$pagina     = min($pagina, $total_pags);
$offset     = ($pagina - 1) * $pp;

$stmtList = $pdo->prepare("SELECT * FROM associados $sql_where ORDER BY $ordem ASC LIMIT ? OFFSET ?");
$stmtList->execute(array_merge($params, [$pp, $offset]));
$associados = $stmtList->fetchAll();

$stats = $pdo->query("
    SELECT
        COUNT(*) as total,
        SUM(CASE WHEN status_associado = 'ATIVO'   THEN 1 ELSE 0 END) as ativos,
        SUM(CASE WHEN status_associado = 'INATIVO' THEN 1 ELSE 0 END) as inativos
    FROM associados
")->fetch();

$qs = http_build_query(['q'=>$busca,'status'=>$status,'ordem'=>$ordem,'pp'=>$pp]);

function render_results(array $stats, string $busca, string $status, string $ordem, int $pp, int $pagina, int $total_pags, int $offset, int $total, array $associados, string $qs, bool $can_edit, string $csrf_token): string {
    ob_start();
    ?>
    <!-- STATS -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="fas fa-users"></i></div>
            <div class="stat-info">
                <div class="stat-num"><?= (int)$stats['total'] ?></div>
                <div class="stat-label">Total de Associados</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green"><i class="fas fa-user-check"></i></div>
            <div class="stat-info">
                <div class="stat-num"><?= (int)$stats['ativos'] ?></div>
                <div class="stat-label">Ativos</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon red"><i class="fas fa-user-times"></i></div>
            <div class="stat-info">
                <div class="stat-num"><?= (int)$stats['inativos'] ?></div>
                <div class="stat-label">Inativos</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon gold"><i class="fas fa-fish"></i></div>
            <div class="stat-info">
                <div class="stat-num">Z-35</div>
                <div class="stat-label">Bagre — Pará</div>
            </div>
        </div>
    </div>

    <!-- RESULTADOS TABELA -->
    <div class="card">
        <div class="card-toolbar">
            <div class="table-info">
                <?php if ($busca || $status): ?>
                    <span class="badge badge-info">
                        <i class="fas fa-filter"></i>
                        <?= $total ?> resultado(s)
                        <?php if ($busca): ?> para "<strong><?= htmlspecialchars($busca) ?></strong>"<?php endif; ?>
                    </span>
                <?php else: ?>
                    Mostrando <?= $total === 0 ? 0 : $offset+1 ?>–<?= min($offset+$pp,$total) ?>
                    de <strong><?= $total ?></strong> associado(s)
                <?php endif; ?>
            </div>
            <button onclick="window.print()" class="btn btn-outline btn-sm">
                <i class="fas fa-print"></i> Imprimir lista
            </button>
        </div>

        <?php if (empty($associados)): ?>
        <div class="empty-state">
            <i class="fas fa-users"></i>
            <h3><?= $busca || $status ? 'Nenhum resultado encontrado' : 'Nenhum associado cadastrado' ?></h3>
            <p><?= $busca || $status ? 'Tente outro termo ou remova os filtros.' : 'Comece cadastrando o primeiro associado.' ?></p>
            <?php if ($busca || $status): ?>
                <a href="index.php" class="btn btn-outline"><i class="fas fa-times"></i> Limpar filtros</a>
            <?php else: ?>
                <a href="cadastro.php" class="btn btn-success"><i class="fas fa-plus"></i> Cadastrar Associado</a>
            <?php endif; ?>
        </div>

        <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th class="col-mat">Matrícula</th>
                        <th class="col-assoc">Associado</th>
                        <th class="col-cpf">CPF</th>
                        <th class="col-contato">Contato</th>
                        <th class="col-rgp">RGP</th>
                        <th class="col-status">Status</th>
                        <th class="col-cad">Cadastro</th>
                        <th class="col-acoes">Ações</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($associados as $a):
                    $mat     = $a['matricula'] ?: str_pad($a['id'], 4, '0', STR_PAD_LEFT);
                    $inicial = strtoupper(mb_substr($a['nome'], 0, 1, 'UTF-8'));
                    $status_badge = $a['status_associado'] === 'ATIVO' ? 'badge-green' : 'badge-red';
                    $rgp_badge    = $a['situacao_rgp'] === 'Ativo' ? 'badge-green' : ($a['situacao_rgp'] === 'Suspenso' ? 'badge-yellow' : 'badge-gray');
                ?>
                <tr>
                        <td class="col-mat">
                        <span class="matricula-badge"><?= htmlspecialchars($mat) ?></span>
                    </td>
                        <td class="col-assoc">
                        <div class="assoc-nome">
                            <div class="assoc-avatar">
                                <?php if (!empty($a['foto']) && file_exists(__DIR__ . '/' . $a['foto'])): ?>
                                    <img src="<?= htmlspecialchars($a['foto']) ?>" alt="">
                                <?php else: ?>
                                    <?= $inicial ?>
                                <?php endif; ?>
                            </div>
                            <div>
                                <strong><?= htmlspecialchars($a['nome']) ?></strong>
                                <?php if ($a['cidade']): ?>
                                <div class="assoc-cidade">
                                    <?= htmlspecialchars($a['cidade'] . ($a['estado'] ? '/' . $a['estado'] : '')) ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>
                        <td class="col-cpf"><?= htmlspecialchars($a['cpf'] ?: '—') ?></td>
                        <td class="col-contato">
                        <?= htmlspecialchars($a['telefone'] ?: '—') ?>
                        <?php if ($a['email']): ?>
                        <div style="font-size:11px;color:#6b7280;margin-top:2px">
                            <?= htmlspecialchars($a['email']) ?>
                        </div>
                        <?php endif; ?>
                    </td>
                        <td class="col-rgp">
                        <span class="badge <?= $rgp_badge ?>">
                            <?= htmlspecialchars($a['situacao_rgp'] ?: 'Não inf.') ?>
                        </span>
                    </td>
                        <td class="col-status">
                        <span class="badge <?= $status_badge ?>">
                            <?= htmlspecialchars($a['status_associado'] ?: 'ATIVO') ?>
                        </span>
                    </td>
                        <td class="col-cad" style="font-size:11px;color:#6b7280;white-space:nowrap">
                        <?= date('d/m/Y', strtotime($a['criado_em'])) ?>
                    </td>
                        <td class="col-acoes">
                        <div class="actions">
                            <?php if ($can_edit): ?>
                                <a href="cadastro.php?id=<?= $a['id'] ?>"
                                   class="action-btn btn-edit" title="Editar associado">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <a href="pasta_associado.php?id=<?= $a['id'] ?>"
                                   class="action-btn" title="Pasta do associado" style="color:#d97706">
                                    <i class="fas fa-folder-open"></i>
                                </a>
                                <a href="gerar_doc.php?associado_id=<?= $a['id'] ?>"
                                   class="action-btn btn-doc" title="Gerar documentos">
                                    <i class="fas fa-file-alt"></i>
                                </a>
                                <form method="post" class="form-excluir-assoc" style="display:inline">
                                    <input type="hidden" name="del" value="<?= $a['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                    <button type="button" class="action-btn btn-delete" title="Excluir" data-nome="<?= htmlspecialchars(addslashes($a['nome'])) ?>">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>

                            <!-- Modal de confirmação de exclusão -->
                            <div id="modal-excluir" class="modal-excluir-bg" style="display:none;position:fixed;z-index:9999;top:0;left:0;width:100vw;height:100vh;background:rgba(30,41,59,0.45);align-items:center;justify-content:center;">
                                <div class="modal-excluir-box" style="background:#fff;padding:32px 24px 20px 24px;border-radius:10px;box-shadow:0 8px 32px #0002;max-width:95vw;width:350px;text-align:center;">
                                    <div style="font-size:32px;color:#e11d48;margin-bottom:10px"><i class="fas fa-trash"></i></div>
                                    <div id="modal-excluir-msg" style="font-size:17px;font-weight:600;margin-bottom:18px;">Tem certeza que deseja excluir este associado?</div>
                                    <div style="display:flex;gap:12px;justify-content:center;">
                                        <button id="modal-excluir-cancelar" type="button" class="btn btn-outline">Cancelar</button>
                                        <button id="modal-excluir-confirmar" type="button" class="btn btn-danger">Sim, excluir</button>
                                    </div>
                                </div>
                            </div>
                            <?php else: ?>
                                <a href="cadastro.php?id=<?= $a['id'] ?>" class="action-btn btn-doc" title="Ver dados">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <a href="pasta_associado.php?id=<?= $a['id'] ?>"
                                   class="action-btn" title="Pasta do associado" style="color:#d97706">
                                    <i class="fas fa-folder-open"></i>
                                </a>
                                <span class="badge badge-gray">Somente leitura</span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pags > 1): ?>
        <div class="pagination-bar">
            <div class="pagination-info">Página <?= $pagina ?> de <?= $total_pags ?></div>
            <div class="pagination">
                <?php if ($pagina > 1): ?>
                    <a href="?<?= $qs ?>&p=1"           class="page-btn" title="Primeira"><i class="fas fa-angle-double-left"></i></a>
                    <a href="?<?= $qs ?>&p=<?= $pagina-1 ?>" class="page-btn" title="Anterior"><i class="fas fa-angle-left"></i></a>
                <?php endif; ?>

                <?php for ($i = max(1,$pagina-2); $i <= min($total_pags,$pagina+2); $i++): ?>
                    <a href="?<?= $qs ?>&p=<?= $i ?>" class="page-btn <?= $i===$pagina?'active':'' ?>"><?= $i ?></a>
                <?php endfor; ?>

                <?php if ($pagina < $total_pags): ?>
                    <a href="?<?= $qs ?>&p=<?= $pagina+1 ?>"    class="page-btn" title="Próxima"><i class="fas fa-angle-right"></i></a>
                    <a href="?<?= $qs ?>&p=<?= $total_pags ?>"  class="page-btn" title="Última"><i class="fas fa-angle-double-right"></i></a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

// Resposta parcial para fetch (busca em tempo real)
if (isset($_GET['ajax'])) {
    echo render_results($stats, $busca, $status, $ordem, $pp, $pagina, $total_pags, $offset, $total, $associados, $qs, $can_edit, $csrf_token);
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <link rel="icon" href="favicon.ico">
    <title>Associados — Colônia Z-35</title>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Noto+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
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

        <?php if (isset($_GET['msg'])): ?>
        <?php
            $msg_tipo = 'success';
            if ($_GET['msg'] === 'excluido')      $msg_tipo = 'danger';
            elseif ($_GET['msg'] === 'erro')      $msg_tipo = 'warning';
            elseif ($_GET['msg'] === 'readonly') $msg_tipo = 'warning';
        ?>
        <div class="alert alert-<?= $msg_tipo ?>">
            <?php if ($_GET['msg'] === 'excluido'): ?>
                <i class="fas fa-trash"></i> Associado excluído com sucesso.
            <?php elseif ($_GET['msg'] === 'erro'): ?>
                <i class="fas fa-exclamation-circle"></i> Erro ao excluir associado. Verifique se há dados vinculados.
            <?php elseif ($_GET['msg'] === 'readonly'): ?>
                <i class="fas fa-lock"></i> Sua conta está em modo somente leitura. Contate o administrador para liberar edição.
            <?php else: ?>
                <i class="fas fa-check-circle"></i> Operação realizada com sucesso!
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- BUSCA -->
        <div class="search-bar-card">
            <form method="get" id="form-busca">
                <div class="search-row">
                    <div class="search-input-wrap">
                        <i class="fas fa-search"></i>
                        <input type="text" name="q"
                               value="<?= htmlspecialchars($busca) ?>"
                               placeholder="Buscar por nome, CPF, matrícula ou telefone…"
                               class="search-input">
                        <?php if ($busca): ?>
                        <a href="index.php" class="search-clear" title="Limpar busca"><i class="fas fa-times"></i></a>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-search"></i> Buscar
                    </button>

                    <select name="status" class="filter-select">
                        <option value="">Todos os status</option>
                        <option value="ATIVO"   <?= $status==='ATIVO'  ?'selected':'' ?>>Ativo</option>
                        <option value="INATIVO" <?= $status==='INATIVO'?'selected':'' ?>>Inativo</option>
                    </select>

                    <select name="ordem" class="filter-select">
                        <option value="nome"      <?= $ordem==='nome'      ?'selected':'' ?>>Ordenar: Nome</option>
                        <option value="matricula" <?= $ordem==='matricula' ?'selected':'' ?>>Ordenar: Matrícula</option>
                        <option value="criado_em" <?= $ordem==='criado_em' ?'selected':'' ?>>Ordenar: Cadastro</option>
                    </select>

                    <select name="pp" class="filter-select">
                        <option value="10"  <?= $pp===10 ?'selected':'' ?>>10 / pág.</option>
                        <option value="25"  <?= $pp===25 ?'selected':'' ?>>25 / pág.</option>
                        <option value="50"  <?= $pp===50 ?'selected':'' ?>>50 / pág.</option>
                        <option value="100" <?= $pp===100?'selected':'' ?>>100 / pág.</option>
                    </select>

                    <input type="hidden" name="p" value="<?= $pagina ?>">

                    <a href="cadastro.php" class="btn btn-success">
                        <i class="fas fa-plus"></i> Novo Associado
                    </a>
                </div>
            </form>
        </div>

        <div id="results-root">
            <div class="print-header" aria-hidden="true">
                <img src="<?= htmlspecialchars($colonia_logo) ?>" alt="Logo da colônia" class="print-header-logo">
                <div class="print-header-texto">
                    <div class="print-header-nome"><?= htmlspecialchars($colonia_nome) ?></div>
                    <div class="print-header-cnpj">CNPJ: <?= htmlspecialchars($colonia_cnpj) ?></div>
                </div>
            </div>
            <?= render_results($stats, $busca, $status, $ordem, $pp, $pagina, $total_pags, $offset, $total, $associados, $qs, $can_edit, $csrf_token) ?>
        </div>

    </div>
</div>

<script>
(function() {
    // Modal de confirmação de exclusão
    let formToSubmit = null;
    const modal = document.getElementById('modal-excluir');
    const msg = document.getElementById('modal-excluir-msg');
    const btnCancelar = document.getElementById('modal-excluir-cancelar');
    const btnConfirmar = document.getElementById('modal-excluir-confirmar');
    document.querySelectorAll('.form-excluir-assoc .btn-delete').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const nome = this.getAttribute('data-nome') || '';
            msg.innerHTML = 'Tem certeza que deseja excluir <br><strong>' + nome + '</strong>?';
            modal.style.display = 'flex';
            formToSubmit = this.closest('form');
        });
    });
    btnCancelar.addEventListener('click', function() {
        modal.style.display = 'none';
        formToSubmit = null;
    });
    btnConfirmar.addEventListener('click', function() {
        if (formToSubmit) formToSubmit.submit();
        modal.style.display = 'none';
        formToSubmit = null;
    });
    // Fecha modal ao clicar fora
    modal.addEventListener('click', function(e) {
        if (e.target === modal) {
            modal.style.display = 'none';
            formToSubmit = null;
        }
    });
})();
(function() {
    const form = document.getElementById('form-busca');
    const results = document.getElementById('results-root');
    const inputBusca = form.querySelector('input[name="q"]');
    let typingTimer;

    const serialize = () => {
        const data = new FormData(form);
        return new URLSearchParams(data);
    };

    const setPage = (p) => {
        form.querySelector('[name="p"]').value = p;
    };

    const fetchResults = (params) => {
        params.set('ajax', '1');
        const url = 'index.php?' + params.toString();
        return fetch(url, { headers: { 'X-Requested-With': 'fetch' } })
            .then(r => r.text())
            .then(html => { results.innerHTML = html; });
    };

    inputBusca.addEventListener('input', () => {
        clearTimeout(typingTimer);
        typingTimer = setTimeout(() => {
            setPage(1);
            fetchResults(serialize());
        }, 350);
    });

    form.addEventListener('change', (e) => {
        if (['status','ordem','pp'].includes(e.target.name)) {
            setPage(1);
            fetchResults(serialize());
        }
    });

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        setPage(1);
        fetchResults(serialize()).catch(() => {
            form.submit();
        });
    });

    results.addEventListener('click', (e) => {
        const link = e.target.closest('.page-btn');
        if (link) {
            e.preventDefault();
            const url = new URL(link.href, window.location.origin);
            const p = url.searchParams.get('p') || '1';
            setPage(p);
            const params = serialize();
            params.set('p', p);
            fetchResults(params);
        }
    });
})();
</script>

<style>
.print-header {
    display: none;
}

@media print {
    @page { margin: 12mm; }

    html, body {
        background: #fff !important;
        color: #000 !important;
        font-family: Arial, sans-serif !important;
        font-size: 12px !important;
    }

    .sidebar,
    .topbar,
    .search-bar-card,
    .stats-grid,
    .card-toolbar,
    .pagination-bar,
    .actions,
    .theme-toggle,
    .alert,
    .empty-state {
        display: none !important;
    }

    .main,
    .content,
    #results-root,
    .card,
    .table-wrapper {
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        box-shadow: none !important;
        background: transparent !important;
    }

    .print-header {
        display: flex !important;
        align-items: center;
        gap: 10px;
        margin: 0 0 8px 0 !important;
        padding-bottom: 6px;
        border-bottom: 1px solid #000;
    }

    .print-header-logo {
        width: 44px;
        height: 44px;
        object-fit: contain;
    }

    .print-header-nome {
        font-size: 13px;
        font-weight: 700;
        line-height: 1.2;
    }

    .print-header-cnpj {
        font-size: 11px;
        margin-top: 2px;
    }

    table {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 11px !important;
    }

    thead th,
    tbody td {
        border: 1px solid #000 !important;
        background: #fff !important;
        color: #000 !important;
        padding: 4px 6px !important;
        text-transform: none !important;
        letter-spacing: normal !important;
        font-weight: 600 !important;
    }

    tbody td {
        font-weight: 400 !important;
    }

    .assoc-avatar,
    .assoc-cidade {
        display: none !important;
    }

    .assoc-nome {
        display: block !important;
    }

    .badge,
    .matricula-badge {
        background: transparent !important;
        color: #000 !important;
        border: 0 !important;
        border-radius: 0 !important;
        padding: 0 !important;
        font-size: 11px !important;
        font-weight: 400 !important;
    }
}
</style>
</body>
</html>
