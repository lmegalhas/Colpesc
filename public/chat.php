<?php
require_once __DIR__ . '/../app/db.php';
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$admin_nome = $_SESSION['admin_nome'] ?? 'Usuário';
$can_edit   = can_edit();
$is_super   = !empty($_SESSION['is_super']);
$csrf_token = get_csrf_token();

// Limpar histórico do chat (apenas super admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['limpar_chat'])) {
    require_csrf_token();
    if ($is_super) {
        $pdo->exec("TRUNCATE TABLE chat_messages RESTART IDENTITY CASCADE");
        header('Location: chat.php?msg=chat_limpo');
        exit;
    } else {
        header('Location: chat.php?msg=sem_perm');
        exit;
    }
}

include __DIR__ . '/../app/sidebar.php';

$busca_assoc    = trim($_GET['q_assoc'] ?? '');
$status_assoc   = trim($_GET['status_assoc'] ?? '');
$ordem_assoc_in = $_GET['ordem_assoc'] ?? 'nome';
$assoc_id_sel   = (!empty($_GET['associado_id']) && ctype_digit((string)$_GET['associado_id'])) ? (int)$_GET['associado_id'] : null;

$ordem_permitida = ['nome','matricula','criado_em'];
$ordem_assoc     = in_array($ordem_assoc_in, $ordem_permitida, true) ? $ordem_assoc_in : 'nome';

$assoc_where  = [];
$assoc_params = [];
if ($busca_assoc !== '') {
    $assoc_where[] = "(unaccent(nome) ILIKE unaccent(?) OR cpf ILIKE ? OR matricula ILIKE ? OR telefone ILIKE ? OR unaccent(apelido) ILIKE unaccent(?))";
    $like = "%$busca_assoc%";
    array_push($assoc_params, $like, $like, $like, $like, $like);
}
if ($status_assoc !== '') {
    $assoc_where[] = "status_associado = ?";
    $assoc_params[] = $status_assoc;
}
$sqlAssoc = "SELECT id, nome, matricula, status_associado FROM associados";
if ($assoc_where) { $sqlAssoc .= ' WHERE ' . implode(' AND ', $assoc_where); }
$sqlAssoc .= " ORDER BY {$ordem_assoc} ASC LIMIT 200";
$stmtAssoc = $pdo->prepare($sqlAssoc);
$stmtAssoc->execute($assoc_params);
$assoc_list = $stmtAssoc->fetchAll();

$assoc_sel = null;
if ($assoc_id_sel) {
    $stmtSel = $pdo->prepare("SELECT id, nome, matricula, status_associado FROM associados WHERE id = ?");
    $stmtSel->execute([$assoc_id_sel]);
    $assoc_sel = $stmtSel->fetch();
    if ($assoc_sel) {
        $exists = array_filter($assoc_list, fn($a) => (int)$a['id'] === $assoc_id_sel);
        if (!$exists) { array_unshift($assoc_list, $assoc_sel); }
    }
}

$stmt = $pdo->query("SELECT id, autor_nome, mensagem, criado_em, admin_id, associado_id, associado_nome FROM chat_messages ORDER BY id DESC LIMIT 50");
$hist = array_reverse($stmt->fetchAll());
$last_id = $hist ? (int)end($hist)['id'] : 0;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="favicon.ico">
    <title>Chat — Colônia Z-35</title>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Noto+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
<link rel="manifest" href="site.webmanifest">
<meta name="theme-color" content="#0b3d24">
</head>
<body>

<div class="main">
    <header class="topbar">
        <div class="topbar-brand">
            <div class="topbar-hf">Z-35</div>
            <span class="topbar-title">CHAT INTERNO — REDE LOCAL</span>
        </div>
        <div class="topbar-actions">
            <button type="button" class="theme-toggle" onclick="toggleTheme()" aria-pressed="false" title="Modo escuro" aria-label="Modo escuro">
                <i class="fas fa-moon"></i>
            </button>
            <div class="topbar-user">
                <div class="user-avatar"><i class="fas fa-user-circle"></i></div>
                <?= htmlspecialchars(strtoupper($admin_nome)) ?>
            </div>
        </div>
    </header>

    <div class="content">
            <?php if (isset($_GET['msg']) && $_GET['msg'] === 'chat_limpo'): ?>
            <div class="alert alert-success" style="margin-bottom:10px"><i class="fas fa-check-circle"></i> Histórico do chat apagado.</div>
            <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'sem_perm'): ?>
            <div class="alert alert-danger" style="margin-bottom:10px"><i class="fas fa-ban"></i> Apenas o super admin pode limpar o chat.</div>
            <?php endif; ?>
        <div class="card chat-card">
            <div class="chat-header">
                <div>
                    <div class="chat-title"><i class="fas fa-comments"></i> Chat interno</div>
                    <div class="chat-sub">Mensagens circulam apenas na rede local. Mantenha a página aberta para receber em tempo real.</div>
                </div>
                    <div class="chat-status">
                        <span id="chat-status-text">Conectando…</span>
                        <?php if ($is_super): ?>
                        <form method="post" style="display:inline" onsubmit="return confirm('Apagar todo o histórico do chat?');">
                            <input type="hidden" name="limpar_chat" value="1">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                            <button type="submit" class="btn btn-outline btn-sm" style="margin-left:10px"><i class="fas fa-trash"></i> Limpar chat</button>
                        </form>
                        <?php endif; ?>
                    </div>
            </div>

            <div class="chat-attach">
                <form method="get" class="chat-attach-form">
                    <div class="chat-attach-label">
                        <strong>Anexar associado (opcional)</strong>
                        <span class="chat-hint">Filtre e selecione para vincular às mensagens enviadas.</span>
                    </div>
                    <div class="chat-attach-controls">
                        <div class="search-input-wrap chat-attach-search" data-search-submit>
                            <i class="fas fa-search" aria-hidden="true"></i>
                            <input type="search" name="q_assoc" value="<?= htmlspecialchars($busca_assoc) ?>"
                                   class="search-input" maxlength="120" autocomplete="off"
                                   aria-label="Pesquisar associado para anexar"
                                   placeholder="Pesquisar por nome, matrícula ou CPF…">
                        </div>
                        <select name="status_assoc" aria-label="Status">
                            <option value="">Todos os status</option>
                            <option value="ATIVO"   <?= $status_assoc==='ATIVO'  ?'selected':'' ?>>Ativo</option>
                            <option value="INATIVO" <?= $status_assoc==='INATIVO'?'selected':'' ?>>Inativo</option>
                        </select>
                        <select name="ordem_assoc" aria-label="Ordenar">
                            <option value="nome"      <?= $ordem_assoc==='nome'     ?'selected':'' ?>>Ordenar: Nome</option>
                            <option value="matricula" <?= $ordem_assoc==='matricula'?'selected':'' ?>>Ordenar: Matrícula</option>
                            <option value="criado_em" <?= $ordem_assoc==='criado_em'?'selected':'' ?>>Ordenar: Cadastro</option>
                        </select>
                        <select name="associado_id" id="assoc-select">
                            <option value="">— Sem anexo —</option>
                            <?php foreach ($assoc_list as $al):
                                $mat = $al['matricula'] ?: str_pad($al['id'], 4, '0', STR_PAD_LEFT);
                                $label = '[' . $mat . '] ' . $al['nome'] . ' — ' . ($al['status_associado'] ?: 'ATIVO');
                            ?>
                            <option value="<?= (int)$al['id'] ?>" <?= $assoc_id_sel===(int)$al['id']?'selected':'' ?>><?= htmlspecialchars($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Filtrar</button>
                        <?php if ($busca_assoc !== '' || $assoc_id_sel): ?>
                        <a href="chat.php" class="btn btn-outline btn-sm"><i class="fas fa-times"></i> Limpar</a>
                        <?php endif; ?>
                    </div>
                </form>
                <?php if ($assoc_sel):
                    $matSel = $assoc_sel['matricula'] ?: str_pad($assoc_sel['id'], 4, '0', STR_PAD_LEFT);
                    $badge  = '[' . $matSel . '] ' . $assoc_sel['nome'];
                ?>
                <div class="chat-attach-selected">
                    <div class="chat-attach-pill"><i class="fas fa-user"></i> <?= htmlspecialchars($badge) ?></div>
                    <span class="chat-hint">Será anexado nas mensagens que você enviar.</span>
                </div>
                <?php endif; ?>
            </div>

            <div class="chat-body" id="chat-body">
                <?php if (!$hist): ?>
                    <div class="chat-empty">
                        <i class="fas fa-comment-dots"></i>
                        <div>Nenhuma mensagem ainda. Dê o primeiro alô!</div>
                    </div>
                <?php else: ?>
                    <?php foreach ($hist as $m): ?>
                        <div class="chat-row <?= (int)$m['admin_id'] === (int)($_SESSION['admin_id'] ?? 0) ? 'me' : '' ?>" data-id="<?= (int)$m['id'] ?>">
                            <div class="chat-meta">
                                <strong><?= htmlspecialchars($m['autor_nome']) ?></strong>
                                <span><?= date('d/m H:i', strtotime($m['criado_em'])) ?></span>
                            </div>
                            <?php if (trim($m['mensagem']) !== ''): ?>
                            <div class="chat-msg"><?= nl2br(htmlspecialchars($m['mensagem'])) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($m['associado_nome'])): ?>
                            <div class="chat-attach-pill"><i class="fas fa-user"></i> <?= htmlspecialchars($m['associado_nome']) ?></div>
                            <div class="chat-actions">
                                <a class="action-btn btn-edit" href="cadastro.php?id=<?= (int)$m['associado_id'] ?>" title="Editar associado">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <a class="action-btn btn-doc" href="gerar_doc.php?associado_id=<?= (int)$m['associado_id'] ?>" title="Gerar documentos">
                                    <i class="fas fa-file-alt"></i>
                                </a>
                                <?php if ($can_edit): ?>
                                 <a class="action-btn btn-delete" href="index.php?del=<?= (int)$m['associado_id'] ?>" title="Excluir"
                                     onclick="return confirm('Excluir o associado vinculado? Esta ação não pode ser desfeita.')">
                                    <i class="fas fa-trash"></i>
                                </a>
                                <?php else: ?>
                                <span class="badge badge-gray">Somente leitura</span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <form class="chat-form" id="chat-form" autocomplete="off">
                <div class="chat-form-left">
                    <div class="chat-you">Você: <?= htmlspecialchars($admin_nome) ?></div>
                    <div class="chat-hint">Enter envia · Shift+Enter quebra linha</div>
                </div>
                <input type="hidden" name="associado_id" id="chat-assoc-id" value="<?= $assoc_id_sel ?: '' ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <textarea name="mensagem" id="chat-input" rows="2" <?= $can_edit ? 'placeholder="Escreva uma mensagem…"' : 'placeholder="Sua conta é somente leitura: você pode acompanhar o chat, mas não enviar mensagens." disabled' ?>></textarea>
                <label class="btn btn-outline" id="chat-file-label" title="Anexar arquivo (requer associado selecionado)" style="cursor:pointer;display:inline-flex;align-items:center;padding:8px 10px">
                    <i class="fas fa-paperclip"></i>
                    <input type="file" name="arquivo" id="chat-file-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.txt" style="display:none" <?= $can_edit ? '' : 'disabled' ?>>
                </label>
                <span id="chat-file-name" style="font-size:11px;color:#6b7280;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:inline-block;vertical-align:middle"></span>
                <button type="submit" class="btn btn-success" <?= $can_edit ? '' : 'disabled title="Conta somente leitura"' ?>><i class="fas fa-paper-plane"></i> Enviar</button>
            </form>
        </div>
    </div>
</div>

<script>
(() => {
    const bodyEl = document.getElementById('chat-body');
    const form = document.getElementById('chat-form');
    const input = document.getElementById('chat-input');
    const statusEl = document.getElementById('chat-status-text');
    const assocHidden = document.getElementById('chat-assoc-id');
    const assocSelect = document.getElementById('assoc-select');
    const csrfInput = form.querySelector('input[name="csrf_token"]');
    const fileInput = document.getElementById('chat-file-input');
    const fileNameEl = document.getElementById('chat-file-name');
    const canEdit = <?= $can_edit ? 'true' : 'false' ?>;
    let lastId = <?= $last_id ?>;
    let es = null;
    let reconnectTimer = null;

    const scrollToBottom = (force = false) => {
        const nearBottom = bodyEl.scrollHeight - bodyEl.scrollTop - bodyEl.clientHeight < 120;
        if (force || nearBottom) {
            bodyEl.scrollTop = bodyEl.scrollHeight;
        }
    };

    const renderMessage = (data) => {
        const row = document.createElement('div');
        row.className = 'chat-row' + (data.is_me ? ' me' : '');
        row.dataset.id = data.id;

        const meta = document.createElement('div');
        meta.className = 'chat-meta';
        const name = document.createElement('strong');
        name.textContent = data.autor;
        const time = document.createElement('span');
        const dt = new Date((data.criado_em || '').replace(' ', 'T'));
        time.textContent = dt.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
        meta.appendChild(name);
        meta.appendChild(time);

        row.appendChild(meta);
        if ((data.mensagem || '').trim() !== '') {
            const msg = document.createElement('div');
            msg.className = 'chat-msg';
            msg.textContent = data.mensagem;
            row.appendChild(msg);
        }
        if (data.arquivo_nome && data.arquivo_path) {
            const filePill = document.createElement('div');
            filePill.className = 'chat-attach-pill';
            const fileIcon = document.createElement('i');
            fileIcon.className = 'fas fa-paperclip';
            filePill.appendChild(fileIcon);
            const fileLink = document.createElement('a');
            fileLink.href = 'file.php?id=' + encodeURIComponent(data.arquivo_path)
                + '&assoc=' + encodeURIComponent(data.associado_id);
            fileLink.target = '_blank';
            fileLink.textContent = ' ' + data.arquivo_nome;
            fileLink.style.cssText = 'color:inherit;text-decoration:underline';
            filePill.appendChild(fileLink);
            row.appendChild(filePill);
        }
        if (data.associado_nome) {
            const pill = document.createElement('div');
            pill.className = 'chat-attach-pill';
            const icon = document.createElement('i');
            icon.className = 'fas fa-user';
            pill.appendChild(icon);
            pill.appendChild(document.createTextNode(' ' + data.associado_nome));
            row.appendChild(pill);

            const actions = document.createElement('div');
            actions.className = 'chat-actions';

            const edit = document.createElement('a');
            edit.className = 'action-btn btn-edit';
            edit.href = 'cadastro.php?id=' + data.associado_id;
            edit.title = 'Editar associado';
            edit.innerHTML = '<i class="fas fa-edit"></i>';
            actions.appendChild(edit);

            const doc = document.createElement('a');
            doc.className = 'action-btn btn-doc';
            doc.href = 'gerar_doc.php?associado_id=' + data.associado_id;
            doc.title = 'Gerar documentos';
            doc.innerHTML = '<i class="fas fa-file-alt"></i>';
            actions.appendChild(doc);

            if (canEdit) {
                const del = document.createElement('button');
                del.type = 'button';
                del.className = 'action-btn btn-delete';
                del.title = 'Excluir';
                del.addEventListener('click', () => {
                    if (!confirm('Excluir o associado vinculado? Esta ação não pode ser desfeita.')) return;
                    // A exclusão exige POST + CSRF (um link GET não exclui nada)
                    const delForm = document.createElement('form');
                    delForm.method = 'post';
                    delForm.action = 'index.php';
                    [['del', data.associado_id], ['csrf_token', csrfInput?.value || '']].forEach(([n, v]) => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = n;
                        input.value = v;
                        delForm.append(input);
                    });
                    document.body.append(delForm);
                    delForm.submit();
                });
                del.innerHTML = '<i class="fas fa-trash"></i>';
                actions.appendChild(del);
            } else {
                const badge = document.createElement('span');
                badge.className = 'badge badge-gray';
                badge.textContent = 'Somente leitura';
                actions.appendChild(badge);
            }

            row.appendChild(actions);
        }
        bodyEl.appendChild(row);
        scrollToBottom();
    };

    const setStatus = (text, isWarn = false) => {
        statusEl.textContent = text;
        statusEl.dataset.state = isWarn ? 'warn' : 'ok';
    };

    if (fileInput) {
        fileInput.addEventListener('change', () => {
            fileNameEl.textContent = fileInput.files[0]?.name || '';
        });
    }

    if (assocSelect && assocHidden) {
        const syncAssoc = () => { assocHidden.value = assocSelect.value; };
        assocSelect.addEventListener('change', syncAssoc);
        syncAssoc();
    }

    const startStream = () => {
        if (es) es.close();
        setStatus('Conectando…');
        es = new EventSource('chat_stream.php?last_id=' + lastId);

        es.onmessage = (ev) => {
            try {
                const data = JSON.parse(ev.data);
                lastId = data.id;
                renderMessage(data);
            } catch (e) {
                console.error('Erro ao ler mensagem', e);
            }
            setStatus('Conectado');
        };

        es.onerror = () => {
            setStatus('Reconectando…', true);
            if (es) es.close();
            if (reconnectTimer) clearTimeout(reconnectTimer);
            reconnectTimer = setTimeout(startStream, 1500);
        };
    };

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        if (!canEdit) {
            setStatus('Sua conta é somente leitura: não é possível enviar mensagens.', true);
            return;
        }
        const text = input.value.trim();
        const assoc = (assocHidden?.value || '').trim();
        const hasFile = fileInput?.files?.length > 0;
        if (!text && !assoc && !hasFile) return;
        if (hasFile && !assoc) {
            setStatus('Selecione um associado para enviar arquivo', true);
            return;
        }
        const payload = new FormData();
        payload.append('mensagem', text);
        if (assoc) payload.append('associado_id', assoc);
        if (csrfInput?.value) payload.append('csrf_token', csrfInput.value);
        if (hasFile) payload.append('arquivo', fileInput.files[0]);
        input.value = '';
        if (fileInput) { fileInput.value = ''; fileNameEl.textContent = ''; }
        fetch('chat_send.php', { method: 'POST', body: payload })
            .then(r => r.json())
            .then(res => {
                if (!res.ok) {
                    const erros = {
                        rate_limit: 'Muitas mensagens seguidas. Aguarde alguns segundos.',
                        tipo_invalido: 'Tipo de arquivo não permitido.',
                        arquivo_grande: 'Arquivo acima de 15 MB.',
                        readonly: 'Sua conta é somente leitura: não é possível enviar mensagens.',
                        assoc_obrigatorio_para_arquivo: 'Selecione um associado para enviar arquivo.',
                    };
                    setStatus(erros[res.error] || 'Erro ao enviar', true);
                } else {
                    setStatus('Enviado');
                    scrollToBottom(true);
                }
            })
            .catch(() => setStatus('Falha de rede', true));
    });

    input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            form.requestSubmit();
        }
    });

    if (!bodyEl.dataset.empty) {
        scrollToBottom(true);
    }

    startStream();
})();
</script>
</body>
</html>
