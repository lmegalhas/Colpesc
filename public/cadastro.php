<?php
require_once __DIR__ . '/../app/db.php';

// Verificação de autenticação antes de qualquer output
if (empty($_SESSION['admin_id'])) { header('Location: login.php'); exit; }

$can_edit  = can_edit();
$read_only = !$can_edit;

$id      = isset($_GET['id']) && ctype_digit($_GET['id']) ? (int)$_GET['id'] : null;
$assoc   = [];
$erros   = [];
$sucesso = (isset($_GET['msg']) && $_GET['msg'] === 'sucesso');

if ($id) {
    $st = $pdo->prepare("SELECT * FROM associados WHERE id = ?");
    $st->execute([$id]);
    $assoc = $st->fetch();
    if (!$assoc) { header('Location: index.php'); exit; }

    if (empty($assoc['nome_mae']) && empty($assoc['nome_pai']) && !empty($assoc['filiacao'])) {
        $partes_filiacao = preg_split('/\s*\/\s*/', (string)($assoc['filiacao'] ?? ''), 2);
        $assoc['nome_mae'] = trim($partes_filiacao[0] ?? '');
        $assoc['nome_pai'] = trim($partes_filiacao[1] ?? '');
    }
}

$todos_campos = [
    'matricula','apelido','nome','nome_mae','nome_pai','filiacao','data_nascimento',
    'naturalidade','naturalidade_uf','estado_civil','conjuge','sexo',
    'data_matricula_colonia','status_associado',
    'rg','orgao_emissor_rg','cpf','ctps','serie_ctps','titulo_eleitor','zona','secao',
    'pis','cei','nit','caepf','rgp','data_rgp','situacao_rgp','registro_civil',
    'email','telefone',
    'cep','endereco','numero','complemento','bairro','cidade','estado',
    'profissao','tipo_embarcacao','nome_embarcacao',
    'observacoes'
];

function cpf_valido(?string $cpf): bool {
    if ($cpf === null) return false;
    $dig = preg_replace('/\D+/', '', $cpf);
    if (strlen($dig) !== 11) return false;
    if (preg_match('/^(\d)\1{10}$/', $dig)) return false;
    for ($t = 9; $t < 11; $t++) {
        $s = 0;
        for ($i = 0; $i < $t; $i++) {
            $s += (int)$dig[$i] * (($t + 1) - $i);
        }
        $d = ((10 * $s) % 11) % 10;
        if ((int)$dig[$t] !== $d) return false;
    }
    return true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($read_only) {
        header('Location: index.php?msg=readonly');
        exit;
    }

    // Validação de token CSRF no formulário principal
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        header('Location: index.php?msg=csrf');
        exit;
    }

    $nome     = trim($_POST['nome'] ?? '');
    $nome_mae = trim($_POST['nome_mae'] ?? '');
    $nome_pai = trim($_POST['nome_pai'] ?? '');
    if ($nome === '') $erros[] = 'O nome é obrigatório.';

    $data_cadastro = trim($_POST['data_cadastro'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_cadastro)) {
        $data_cadastro = date('Y-m-d');
    }

    if (empty($erros)) {
        $dados = [];
        foreach ($todos_campos as $c) {
            $dados[$c] = trim($_POST[$c] ?? '');
        }
        if ($dados['data_nascimento'] !== '') {
            $nascimento = DateTime::createFromFormat('!Y-m-d', $dados['data_nascimento']);
            if (!$nascimento || $nascimento->format('Y-m-d') !== $dados['data_nascimento']) {
                $erros[] = 'Data de nascimento inválida.';
            }
        }
        if ($nome_mae !== '' && $nome_pai !== '') {
            $dados['filiacao'] = $nome_mae . ' / ' . $nome_pai;
        } elseif ($nome_mae !== '') {
            $dados['filiacao'] = $nome_mae;
        } elseif ($nome_pai !== '') {
            $dados['filiacao'] = $nome_pai;
        } else {
            $dados['filiacao'] = '';
        }
        $dados['nome_mae'] = $nome_mae;
        $dados['nome_pai'] = $nome_pai;
        unset($dados['id']);
        if ($dados['cpf'] !== '' && !cpf_valido($dados['cpf'])) {
            $erros[] = 'CPF inválido.';
        }
        if ($dados['cidade']           === '') $dados['cidade']           = 'Bagre';
        if ($dados['estado']           === '') $dados['estado']           = 'PA';
        if ($dados['naturalidade_uf']  === '') $dados['naturalidade_uf']  = 'PA';
        if ($dados['situacao_rgp']     === '') $dados['situacao_rgp']     = 'Ativo';
        if ($dados['status_associado'] === '') $dados['status_associado'] = 'ATIVO';

    }

    // Só grava se CPF, data de nascimento e demais validações passaram
    if (empty($erros)) {
        $foto_gd = null;
        if (!empty($_FILES['foto']['name']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
            $tmp        = $_FILES['foto']['tmp_name'];
            $size       = (int)($_FILES['foto']['size'] ?? 0);
            $finfo_foto = new finfo(FILEINFO_MIME_TYPE);
            $mime_foto  = $finfo_foto->file($tmp) ?: '';
            $permitidos = ['image/jpeg','image/png','image/webp'];

            if ($size > 0 && $size <= 5 * 1024 * 1024 && in_array($mime_foto, $permitidos, true)) {
                $img = @imagecreatefromstring(file_get_contents($tmp));
                if ($img !== false) {
                    if ($id) {
                        assoc_dir_ensure($id);
                        $dest_foto = assoc_dir($id) . 'foto.png';
                        imagepng($img, $dest_foto);
                        imagedestroy($img);
                        if (is_file($dest_foto)) {
                            $dados['foto'] = 'uploads/associados/' . $id . '/foto.png';
                        }
                    } else {
                        $foto_gd = $img;
                    }
                }
            }
        }

        if ($id) {
            $sets     = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($dados)));
            $dados['id'] = $id;
            $pdo->prepare("UPDATE associados SET $sets WHERE id = :id")->execute($dados);
            // FIX #7: exit após header no update
            header("Location: cadastro.php?id=$id&msg=sucesso");
            exit;
        } else {
            $dados['criado_em'] = $data_cadastro;
            $cols = implode(', ', array_keys($dados));
            $phs  = implode(', ', array_map(fn($k) => ":$k", array_keys($dados)));
            $stmt = $pdo->prepare("INSERT INTO associados ($cols) VALUES ($phs) RETURNING id");
            $stmt->execute($dados);
            $novo = (int)$stmt->fetchColumn();

            assoc_dir_ensure($novo);
            if ($foto_gd !== null) {
                $dest_foto = assoc_dir($novo) . 'foto.png';
                imagepng($foto_gd, $dest_foto);
                imagedestroy($foto_gd);
                if (is_file($dest_foto)) {
                    $pdo->prepare("UPDATE associados SET foto = ? WHERE id = ?")
                        ->execute(['uploads/associados/' . $novo . '/foto.png', $novo]);
                }
            }
            // FIX #3: redirect sempre, independente de haver foto
            header("Location: cadastro.php?id=$novo&msg=sucesso");
            exit;
        }
    }
    $assoc = array_merge($assoc ?: [], $_POST);
}


$lista_arqs = [];
if ($id) {
    $arqs_st = $pdo->prepare(
        "SELECT id, nome_fantasia, nome_original, mime, tamanho, obs, criado_em
         FROM arquivos_assoc WHERE associado_id = ? ORDER BY criado_em DESC"
    );
    $arqs_st->execute([$id]);
    $lista_arqs = $arqs_st->fetchAll();
}

$mime_icon = function(string $m): string {
    if (str_starts_with($m, 'image/'))                               return 'fa-file-image';
    if ($m === 'application/pdf')                                    return 'fa-file-pdf';
    if (str_contains($m, 'word'))                                    return 'fa-file-word';
    if (str_contains($m, 'excel') || str_contains($m, 'spreadsheet')) return 'fa-file-excel';
    return 'fa-file-alt';
};
$fmt_size = function(int $b): string {
    if ($b >= 1048576) return round($b / 1048576, 1) . ' MB';
    if ($b >= 1024)    return round($b / 1024) . ' KB';
    return $b . ' B';
};

$v = fn($campo) => htmlspecialchars($assoc[$campo] ?? '');
$s = fn($campo, $val) => (($assoc[$campo] ?? '') === $val) ? 'selected' : '';

$data_cadastro_val = htmlspecialchars(
    $_POST['data_cadastro'] ??
    (!empty($assoc['criado_em']) ? date('Y-m-d', strtotime($assoc['criado_em'])) : date('Y-m-d'))
);

$estados_br = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG',
               'PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];

$uf_assoc   = $assoc['estado']          ?? 'PA';
$uf_nat     = $assoc['naturalidade_uf'] ?? 'PA';
$cidade_val = htmlspecialchars(array_key_exists('cidade', $assoc) ? (string)$assoc['cidade'] : 'BAGRE');

include __DIR__ . '/../app/sidebar.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="favicon.ico">
    <title><?= $id ? 'Editar' : 'Novo' ?> Associado — Colônia Z-35</title>
    <link rel="stylesheet" href="css/style.css?v=<?= filemtime(__DIR__ . '/css/style.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;600;700&family=Noto+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'">
    <style>
        .form-tab { padding:8px 16px; border-radius:8px; font-size:12.5px; font-weight:600; cursor:pointer; border:1px solid var(--border); background:#fff; color:var(--text-dim); transition:all .15s; text-decoration:none; display:flex; align-items:center; gap:6px; }
        .form-tab:hover { background:#f3f4f6; }
        .form-tab.active { background:#1e3a5f; color:#fff; border-color:#1e3a5f; }
        .foto-preview { width:75px; height:100px; border-radius:6px; border:3px solid var(--border); object-fit:cover; object-position:center top; display:block; margin:0 auto 10px; }
        .foto-placeholder { width:75px; height:100px; border-radius:6px; border:2px dashed var(--border); background:#f9fafb; display:flex; align-items:center; justify-content:center; margin:0 auto 10px; color:#d1d5db; font-size:32px; }
        .field-hint { font-size:10.5px; color:#9ca3af; margin-top:3px; font-style:italic; }
        .sec-divider { grid-column: span 12; border-top: 1px solid #e5e7eb; margin: 4px 0 8px; }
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
                <h2 class="page-title-h2">
                    <?= $id ? '<i class="fas fa-user-edit"></i> Editar Associado'
                            : '<i class="fas fa-user-plus"></i> Novo Associado' ?>
                </h2>
                <?php if ($id && !empty($assoc['nome'])): ?>
                <p class="page-subtitle-p">
                    Editando: <strong><?= htmlspecialchars($assoc['nome']) ?></strong>
                    <?php if (!empty($assoc['matricula'])): ?>
                    — Matrícula <strong><?= htmlspecialchars($assoc['matricula']) ?></strong>
                    <?php endif; ?>
                </p>
                <?php endif; ?>
            </div>
            <div style="display:flex;gap:8px">
                <a href="index.php" class="btn btn-outline"><i class="fas fa-arrow-left"></i> Voltar</a>
            </div>
        </div>

        <?php foreach ($erros as $e): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($e) ?></div>
        <?php endforeach; ?>
        <?php if ($sucesso): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> Associado salvo com sucesso!</div>
        <?php endif; ?>
        <?php if ($read_only): ?>
        <div class="alert alert-warning"><i class="fas fa-lock"></i> Sua conta está em modo somente leitura. Campos e gravações foram desabilitados.</div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" autocomplete="off" id="form-cadastro">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(get_csrf_token()) ?>">
        <fieldset <?= $read_only ? 'disabled' : '' ?>>

            <!-- SEÇÃO 1 — IDENTIFICAÇÃO -->
            <div class="form-section">
                <div class="form-section-header"><i class="fas fa-id-card"></i> Identificação</div>
                <div class="form-grid">
                    <div class="form-group col-2" style="align-items:center;text-align:center">
                        <label style="text-align:center;display:block">Foto</label>
                        <?php if (!empty($assoc['foto']) && file_exists(__DIR__.'/'.$assoc['foto'])): ?>
                            <img src="<?= htmlspecialchars($assoc['foto']) ?>" class="foto-preview" id="foto-prev">
                        <?php else: ?>
                            <div class="foto-placeholder" id="foto-prev"><i class="fas fa-user"></i></div>
                        <?php endif; ?>
                        <input type="file" name="foto" accept="image/*" class="form-input" style="font-size:11px" onchange="previewFoto(this)">
                    </div>

                    <div class="form-grid col-10" style="padding:0;gap:14px">
                        <div class="form-group col-2">
                            <label>Matrícula</label>
                            <input type="text" name="matricula" class="form-input" value="<?= $v('matricula') ?>" placeholder="0001">
                        </div>
                        <div class="form-group col-6">
                            <label>Nome Completo <span class="required">*</span></label>
                            <input type="text" name="nome" class="form-input" value="<?= $v('nome') ?>" required
                                   placeholder="Nome completo do associado" style="text-transform:uppercase"
                                   oninput="this.value=this.value.toUpperCase()">
                        </div>
                        <div class="form-group col-2">
                            <label>Apelido</label>
                            <input type="text" name="apelido" class="form-input" value="<?= $v('apelido') ?>" placeholder="Apelido">
                        </div>
                        <div class="form-group col-2">
                            <label>Status</label>
                            <select name="status_associado" class="form-input">
                                <option value="ATIVO"   <?= $s('status_associado','ATIVO') ?>>ATIVO</option>
                                <option value="INATIVO" <?= $s('status_associado','INATIVO') ?>>INATIVO</option>
                            </select>
                        </div>
                        <div class="form-group col-3">
                            <label>Data do Cadastro</label>
                            <input type="date" name="data_cadastro" class="form-input" value="<?= $data_cadastro_val ?>">
                        </div>
                        <div class="form-group col-3">
                            <label>Situação RGP</label>
                            <select name="situacao_rgp" class="form-input">
                                <?php foreach (['Ativo','Suspenso','Cancelado','Pendente'] as $sit): ?>
                                <option value="<?= $sit ?>" <?= $s('situacao_rgp',$sit) ?>><?= $sit ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SEÇÃO 2 — DADOS PESSOAIS -->
            <!-- FIX #1: Seção única (removida a duplicata) -->
            <div class="form-section">
                <div class="form-section-header"><i class="fas fa-user"></i> Dados Pessoais</div>
                <div class="form-grid">
                    <div class="form-group col-4">
                        <label>Nome da Mãe</label>
                        <input type="text" name="nome_mae" class="form-input" value="<?= $v('nome_mae') ?>" placeholder="Nome da mãe" style="text-transform:uppercase" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group col-4">
                        <label>Nome do Pai</label>
                        <input type="text" name="nome_pai" class="form-input" value="<?= $v('nome_pai') ?>" placeholder="Nome do pai" style="text-transform:uppercase" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group col-3">
                        <label>Data de Nascimento</label>
                        <input type="date" name="data_nascimento" class="form-input" value="<?= $v('data_nascimento') ?>">
                    </div>
                    <div class="form-group col-3">
                        <!-- FIX #5: value corrigido para $v('naturalidade') em vez de hardcoded "BAGRE" -->
                        <label>Naturalidade</label>
                        <input type="text" name="naturalidade" class="form-input" value="<?= $v('naturalidade') ?: 'BAGRE' ?>" placeholder="Cidade natal" style="text-transform:uppercase" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group col-2">
                        <label>UF Naturalidade</label>
                        <select name="naturalidade_uf" class="form-input">
                            <?php foreach ($estados_br as $uf): ?>
                            <option value="<?= $uf ?>" <?= ($uf_nat === $uf) ? 'selected' : '' ?>><?= $uf ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group col-3">
                        <label>Estado Civil</label>
                        <select name="estado_civil" class="form-input">
                            <option value="">Selecione</option>
                            <?php foreach (['Solteiro(a)','Casado(a)','Divorciado(a)','Viúvo(a)','União Estável'] as $ec): ?>
                            <option value="<?= $ec ?>" <?= $s('estado_civil',$ec) ?>><?= $ec ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group col-4">
                        <label>Cônjuge</label>
                        <input type="text" name="conjuge" class="form-input" value="<?= $v('conjuge') ?>" placeholder="Nome do cônjuge" style="text-transform:uppercase" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group col-2">
                        <label>Sexo</label>
                        <select name="sexo" class="form-input">
                            <option value="">Selecione</option>
                            <option value="M" <?= $s('sexo','M') ?>>Masculino</option>
                            <option value="F" <?= $s('sexo','F') ?>>Feminino</option>
                        </select>
                    </div>
                    <div class="form-group col-3">
                        <label>Data Matrícula Colônia</label>
                        <input type="date" name="data_matricula_colonia" class="form-input" value="<?= $v('data_matricula_colonia') ?>">
                    </div>
                </div>
            </div>

            <!-- SEÇÃO 3 — DOCUMENTOS -->
            <!-- FIX #2: IDs únicos por campo, sem duplicatas -->
            <div class="form-section">
                <div class="form-section-header"><i class="fas fa-file-alt"></i> Documentos</div>
                <div class="form-grid">
                    <div class="form-group col-3">
                        <label>RG</label>
                        <input type="text" name="rg" class="form-input" value="<?= $v('rg') ?>" placeholder="0000000">
                    </div>
                    <div class="form-group col-3">
                        <label>Órgão Emissor RG</label>
                        <input type="text" name="orgao_emissor_rg" class="form-input" value="<?= $v('orgao_emissor_rg') ?>" placeholder="PC/PA" style="text-transform:uppercase" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group col-3">
                        <label>CPF</label>
                        <input type="text" name="cpf" id="campo-cpf" class="form-input" value="<?= $v('cpf') ?>" placeholder="000.000.000-00" maxlength="14">
                    </div>
                    <div class="form-group col-3">
                        <label>CTPS</label>
                        <input type="text" name="ctps" class="form-input" value="<?= $v('ctps') ?>" placeholder="Nº da CTPS">
                    </div>
                    <div class="form-group col-3">
                        <label>Série CTPS</label>
                        <input type="text" name="serie_ctps" class="form-input" value="<?= $v('serie_ctps') ?>" placeholder="Série" style="text-transform:uppercase" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group col-3">
                        <label>Título de Eleitor</label>
                        <input type="text" name="titulo_eleitor" id="campo-titulo" class="form-input" value="<?= $v('titulo_eleitor') ?>" placeholder="Nº do título" style="text-transform:uppercase" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group col-2">
                        <label>Zona</label>
                        <input type="text" name="zona" class="form-input" value="<?= $v('zona') ?>" placeholder="Zona">
                    </div>
                    <div class="form-group col-2">
                        <label>Seção</label>
                        <input type="text" name="secao" class="form-input" value="<?= $v('secao') ?>" placeholder="Seção">
                    </div>
                    <div class="form-group col-4">
                        <label>Registro Civil</label>
                        <input type="text" name="registro_civil" class="form-input" value="<?= $v('registro_civil') ?>" placeholder="Nº do registro " oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="sec-divider"></div>
                    <div class="form-group col-3">
                        <label>PIS / PASEP</label>
                        <input type="text" name="pis" id="campo-pis" class="form-input" value="<?= $v('pis') ?>" placeholder="000.00000.00-0" maxlength="14">
                    </div>
                    <div class="form-group col-3">
                        <label>NIT</label>
                        <input type="text" name="nit" id="campo-nit" class="form-input" value="<?= $v('nit') ?>" placeholder="000.00000.00-0" maxlength="14">
                    </div>
                    <div class="form-group col-3">
                        <label>CEI</label>
                        <input type="text" name="cei" id="campo-cei" class="form-input" value="<?= $v('cei') ?>" placeholder="00.000.00000/00" maxlength="17">
                    </div>
                    <div class="form-group col-3">
                        <label>CAEPF</label>
                        <input type="text" name="caepf" id="campo-caepf" class="form-input" value="<?= $v('caepf') ?>" placeholder="000.000.000/000-00" maxlength="19">
                    </div>
                    <div class="sec-divider"></div>
                    <div class="form-group col-3">
                        <label>RGP (Registro de Pescador)</label>
                        <input type="text" name="rgp" class="form-input" value="<?= $v('rgp') ?>" placeholder="Nº RGP" style="text-transform:uppercase" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group col-3">
                        <label>Data do RGP</label>
                        <input type="date" name="data_rgp" class="form-input" value="<?= $v('data_rgp') ?>">
                    </div>
                </div>
            </div>

            <!-- SEÇÃO 4 — CONTATO E ENDEREÇO -->
            <div class="form-section">
                <div class="form-section-header"><i class="fas fa-map-marker-alt"></i> Contato e Endereço</div>
                <div class="form-grid">
                    <div class="form-group col-4">
                        <label>E-mail</label>
                        <input type="email" name="email" class="form-input" value="<?= $v('email') ?>" placeholder="exemplo@email.com">
                    </div>
                    <div class="form-group col-3">
                        <label>Telefone / Celular</label>
                        <input type="text" name="telefone" id="campo-tel" class="form-input" value="<?= $v('telefone') ?>" placeholder="(91) 90000-0000" maxlength="16">
                    </div>
                    <div class="sec-divider"></div>
                    <div class="form-group col-2">
                        <label>CEP</label>
                        <input type="text" name="cep" id="campo-cep" class="form-input" value="<?= $v('cep') ?: '68475-000' ?>" maxlength="9" onblur="buscarCEP(this.value)">
                    </div>
                    <div class="form-group col-7">
                        <label>Endereço (Logradouro)</label>
                        <input type="text" name="endereco" id="campo-end" class="form-input" value="<?= $v('endereco') ?>" placeholder="Rua, Avenida, Travessa…" style="text-transform:uppercase" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group col-3">
                        <label>Número</label>
                        <input type="text" name="numero" class="form-input" value="<?= $v('numero') ?: 'S/N' ?>" style="text-transform:uppercase" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group col-3">
                        <label>Complemento</label>
                        <input type="text" name="complemento" class="form-input" value="<?= $v('complemento') ?>" placeholder="Apto, Casa…">
                    </div>
                    <div class="form-group col-3">
                        <label>Bairro</label>
                        <input type="text" name="bairro" id="campo-bairro" class="form-input" value="<?= $v('bairro') ?>" placeholder="Bairro" style="text-transform:uppercase" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group col-4">
                        <label>Cidade</label>
                        <input type="text" name="cidade" id="campo-cidade" class="form-input" value="<?= $cidade_val ?>" style="text-transform:uppercase" oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="form-group col-2">
                        <label>UF</label>
                        <select name="estado" id="campo-estado" class="form-input">
                            <?php foreach ($estados_br as $uf): ?>
                            <option value="<?= $uf ?>" <?= ($uf_assoc === $uf) ? 'selected' : '' ?>><?= $uf ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <!-- SEÇÃO 5 — PESCA / PROFISSÃO -->
            <div class="form-section">
                <div class="form-section-header"><i class="fas fa-fish"></i> Pesca / Profissão</div>
                <div class="form-grid">
                    <div class="form-group col-4">
                        <label>Profissão</label>
                        <input type="text" name="profissao" class="form-input" value="<?= $v('profissao') ?>" placeholder="Pescador(a) Artesanal">
                    </div>
                    <div class="form-group col-3">
                        <label>Tipo de Embarcação</label>
                        <select name="tipo_embarcacao" class="form-input">
                            <option value="">Selecione</option>
                            <?php foreach (['Canoa','Barco a Motor','Bote','Lancha','Rabeta','Outro'] as $te): ?>
                            <option value="<?= $te ?>" <?= $s('tipo_embarcacao',$te) ?>><?= $te ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group col-5">
                        <label>Nome da Embarcação</label>
                        <input type="text" name="nome_embarcacao" class="form-input" value="<?= $v('nome_embarcacao') ?>" placeholder="Nome da embarcação">
                    </div>
                </div>
            </div>

            <!-- SEÇÃO 6 — OBSERVAÇÕES -->
            <div class="form-section">
                <div class="form-section-header"><i class="fas fa-sticky-note"></i> Observações</div>
                <div class="form-grid">
                    <div class="form-group col-12">
                        <textarea name="observacoes" class="form-input" rows="3" placeholder="Informações adicionais…"><?= $v('observacoes') ?></textarea>
                    </div>
                </div>
            </div>

            <!-- BOTÕES -->
            <div class="form-actions">
                <button type="submit" class="btn btn-success btn-lg">
                    <i class="fas fa-save"></i>
                    <?= $id ? 'Atualizar Associado' : 'Cadastrar Associado' ?>
                </button>
                <a href="index.php" class="btn btn-outline btn-lg">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>

        </fieldset>
        </form>

        <!-- SEÇÃO 7 — ARQUIVOS DO ASSOCIADO (fora do form principal para evitar form aninhado) -->
        <!-- FIX #4: Bloco único de arquivos, código morto com $mostrar_arquivos_associado removido -->
        <?php if ($id): ?>
        <div class="form-section" id="docs" style="margin-top:24px">
            <div class="form-section-header"><i class="fas fa-folder-open"></i> Arquivos do Associado</div>
            <div class="form-grid" style="gap:18px;align-items:flex-start;">
                <div class="form-group col-12">

                    <?php
                    $msg_doc = $_GET['msg'] ?? '';
                    if ($msg_doc === 'doc_ok'): ?>
                    <div class="alert alert-success"><i class="fas fa-check-circle"></i> Arquivo enviado com sucesso!</div>
                    <?php elseif ($msg_doc === 'doc_del'): ?>
                    <div class="alert alert-success"><i class="fas fa-check-circle"></i> Arquivo excluído.</div>
                    <?php elseif (in_array($msg_doc, ['doc_fail','doc_tipo','doc_nome_vazio'])): ?>
                    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> Erro ao processar o arquivo. Verifique o tipo e tamanho (máx. 15 MB).</div>
                    <?php endif; ?>

                    <?php if (!empty($lista_arqs)): ?>
                    <div style="overflow-x:auto;">
                        <table class="table" style="font-size:13px;min-width:600px;">
                            <thead>
                            <tr>
                                <th style="width:36px"></th>
                                <th>Nome</th>
                                <th style="width:80px">Tamanho</th>
                                <th style="width:130px">Enviado em</th>
                                <th style="width:130px">Observação</th>
                                <th style="width:110px"></th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($lista_arqs as $arq):
                                $nome_exib = $arq['nome_fantasia'] ?: $arq['nome_original'];
                                $icon      = $mime_icon($arq['mime'] ?? '');
                                $arq_id    = $arq['id'];
                            ?>
                            <tr>
                                <td style="text-align:center"><i class="fas <?= $icon ?>"></i></td>
                                <td><?= htmlspecialchars($nome_exib) ?></td>
                                <td><?= $fmt_size((int)$arq['tamanho']) ?></td>
                                <td><?= date('d/m/Y H:i', strtotime($arq['criado_em'])) ?></td>
                                <td style="color:#6b7280;font-size:11.5px"><?= htmlspecialchars($arq['obs'] ?? '') ?></td>
                                <td style="text-align:right;white-space:nowrap">
                                    <?php if ($arq_id): ?>
                                    <a href="file.php?id=<?= urlencode($arq_id) ?>&assoc=<?= $id ?>&download=1"
                                       class="btn btn-outline btn-sm" title="Baixar"><i class="fas fa-download"></i></a>
                                    <a href="file.php?id=<?= urlencode($arq_id) ?>&assoc=<?= $id ?>"
                                       class="btn btn-outline btn-sm" target="_blank" title="Visualizar"><i class="fas fa-eye"></i></a>
                                    <?php endif; ?>
                                    <?php if ($can_edit): ?>
                                    <form method="post" action="delete_doc.php" style="display:inline"
                                          onsubmit="return confirm('Excluir este arquivo?')">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(get_csrf_token()) ?>">
                                        <input type="hidden" name="assoc_id"   value="<?= $id ?>">
                                        <input type="hidden" name="doc_id"     value="<?= $arq['id'] ?>">
                                        <button class="btn btn-danger btn-sm" title="Excluir"><i class="fas fa-trash"></i></button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <p style="color:#9ca3af;font-size:13px;margin-bottom:16px"><i class="fas fa-info-circle"></i> Nenhum arquivo enviado ainda.</p>
                    <?php endif; ?>
                </div>

                <?php if ($can_edit): ?>
                <div class="form-group col-12">
                    <form method="post" action="upload_doc.php" enctype="multipart/form-data"
                          style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(get_csrf_token()) ?>">
                        <input type="hidden" name="assoc_id"   value="<?= $id ?>">
                        <div class="form-group" style="flex:2;min-width:200px;margin:0">
                            <label style="font-size:12px;margin-bottom:4px;display:block">Nome do arquivo</label>
                            <input type="text" name="new_name" class="form-input" placeholder="Ex: RGP 2024" required>
                        </div>
                        <div class="form-group" style="flex:3;min-width:200px;margin:0">
                            <label style="font-size:12px;margin-bottom:4px;display:block">Arquivo <span style="color:#9ca3af">(PDF, imagem, Word, Excel, TXT — máx. 15 MB)</span></label>
                            <input type="file" name="doc" class="form-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.heif,.doc,.docx,.xls,.xlsx,.txt">
                        </div>
                        <div class="form-group" style="flex:2;min-width:160px;margin:0">
                            <label style="font-size:12px;margin-bottom:4px;display:block">Observação (opcional)</label>
                            <input type="text" name="obs" class="form-input" placeholder="Breve descrição…">
                        </div>
                        <button type="submit" class="btn btn-primary" style="white-space:nowrap;align-self:flex-end">
                            <i class="fas fa-upload"></i> Enviar Arquivo
                        </button>
                    </form>
                </div>
                <?php endif; ?>

                <div class="form-group col-12" style="display:flex;justify-content:flex-end">
                    <a href="pasta_associado.php?id=<?= $id ?>" class="btn btn-outline btn-sm">
                        <i class="fas fa-folder-open"></i> Ver pasta completa do associado
                    </a>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </div>
</div>

<script>
function previewFoto(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const prev = document.getElementById('foto-prev');
            if (prev.tagName === 'IMG') {
                prev.src = e.target.result;
            } else {
                const img = document.createElement('img');
                img.src = e.target.result;
                img.className = 'foto-preview';
                img.id = 'foto-prev';
                prev.parentNode.replaceChild(img, prev);
            }
        };
        reader.readAsDataURL(input.files[0]);
    }
}

document.getElementById('campo-cpf')?.addEventListener('input', function () {
    let v = this.value.replace(/\D/g,'').slice(0,11);
    if      (v.length > 9) v = v.replace(/(\d{3})(\d{3})(\d{3})(\d{1,2})/,'$1.$2.$3-$4');
    else if (v.length > 6) v = v.replace(/(\d{3})(\d{3})(\d{0,3})/,'$1.$2.$3');
    else if (v.length > 3) v = v.replace(/(\d{3})(\d{0,3})/,'$1.$2');
    this.value = v;
});

// Título de Eleitor — formata em blocos de 4 (ex: 0000 0000 0000)
document.getElementById('campo-titulo')?.addEventListener('input', function () {
    let v = this.value.replace(/\D/g,'').slice(0,12);
    if      (v.length > 8) v = v.replace(/(\d{4})(\d{4})(\d{0,4})/,'$1 $2 $3');
    else if (v.length > 4) v = v.replace(/(\d{4})(\d{0,4})/,'$1 $2');
    this.value = v.trim();
});

document.getElementById('campo-tel')?.addEventListener('input', function () {
    let v = this.value.replace(/\D/g,'').slice(0,11);
    if      (v.length > 10) v = v.replace(/(\d{2})(\d{5})(\d{4})/,'($1) $2-$3');
    else if (v.length >  6) v = v.replace(/(\d{2})(\d{4,5})(\d{0,4})/,'($1) $2-$3');
    else if (v.length >  2) v = v.replace(/(\d{2})(\d{0,5})/,'($1) $2');
    this.value = v;
});

document.getElementById('campo-cep')?.addEventListener('input', function () {
    let v = this.value.replace(/\D/g,'').slice(0,8);
    if (v.length > 5) v = v.replace(/(\d{5})(\d{1,3})/,'$1-$2');
    this.value = v;
});

async function buscarCEP(cep) {
    cep = cep.replace(/\D/g,'');
    if (cep.length !== 8) return;
    try {
        const d = await (await fetch('https://viacep.com.br/ws/' + cep + '/json/')).json();
        if (!d.erro) {
            const ue = (s) => s ? s.toUpperCase() : '';
            document.getElementById('campo-end').value    = ue(d.logradouro);
            document.getElementById('campo-bairro').value = ue(d.bairro);
            document.getElementById('campo-cidade').value = ue(d.localidade);
            document.getElementById('campo-estado').value = d.uf || '';
        }
    } catch(e) {}
}

// PIS e NIT — 000.00000.00-0 (11 dígitos)
['campo-pis','campo-nit'].forEach(function(id) {
    document.getElementById(id)?.addEventListener('input', function () {
        let v = this.value.replace(/\D/g,'').slice(0,11);
        if      (v.length > 9) v = v.replace(/(\d{3})(\d{5})(\d{2})(\d{1,2})/,'$1.$2.$3-$4');
        else if (v.length > 7) v = v.replace(/(\d{3})(\d{5})(\d{0,2})/,'$1.$2.$3');
        else if (v.length > 3) v = v.replace(/(\d{3})(\d{0,5})/,'$1.$2');
        this.value = v;
    });
});

// CEI — 12.123.12345/83 (12 dígitos)
document.getElementById('campo-cei')?.addEventListener('input', function () {
    let v = this.value.replace(/\D/g,'').slice(0,12);
    if      (v.length > 9) v = v.replace(/(\d{2})(\d{3})(\d{5})(\d{1,2})/,'$1.$2.$3/$4');
    else if (v.length > 5) v = v.replace(/(\d{2})(\d{3})(\d{0,5})/,'$1.$2.$3');
    else if (v.length > 2) v = v.replace(/(\d{2})(\d{0,3})/,'$1.$2');
    this.value = v;
});

// CAEPF — 123.123.123/123-12 (14 dígitos)
document.getElementById('campo-caepf')?.addEventListener('input', function () {
    let v = this.value.replace(/\D/g,'').slice(0,14);
    if      (v.length > 12) v = v.replace(/(\d{3})(\d{3})(\d{3})(\d{3})(\d{1,2})/,'$1.$2.$3/$4-$5');
    else if (v.length >  9) v = v.replace(/(\d{3})(\d{3})(\d{3})(\d{1,3})/,'$1.$2.$3/$4');
    else if (v.length >  6) v = v.replace(/(\d{3})(\d{3})(\d{0,3})/,'$1.$2.$3');
    else if (v.length >  3) v = v.replace(/(\d{3})(\d{0,3})/,'$1.$2');
    this.value = v;
});
</script>
</body>
</html>