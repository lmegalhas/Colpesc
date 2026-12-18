<?php
require_once __DIR__ . '/../../app/db.php';

// Verificação de login sem imprimir o sidebar
if (empty($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

if (is_readonly()) {
    header('Location: ../documentos.php?msg=readonly');
    exit;
}

$id = isset($_GET['id']) && ctype_digit($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) { header('Location: ../gerar_doc.php'); exit; }

$st = $pdo->prepare("SELECT * FROM associados WHERE id = ?");
$st->execute([$id]);
$assoc = $st->fetch();
if (!$assoc) { header('Location: ../gerar_doc.php'); exit; }

// Parâmetro para abrir impressão automática
$autoprint = isset($_GET['print']) && $_GET['print'] === '1';

// Maiúsculas com acento (strtoupper do PHP só trata ASCII: "joão" virava "JOãO")
function up(?string $v): string {
    return mb_strtoupper((string)$v, 'UTF-8');
}

// Dados da Colônia — fonte única para todos os documentos
define('COL_NOME',      'COLÔNIA DE PESCADORES Z-35 DE BAGRE');
define('COL_CNPJ',      '02.992.490/0001-85');
define('COL_END',       'AVENIDA FERNANDO GUILHON S/N');
define('COL_CIDADE',    'Bagre');
define('COL_UF',        'PA');
define('COL_CEP',       '68475-000');
define('COL_BAIRRO',    'CENTRO');
define('COL_PRESIDENTE','ANTONIO EUCLIZANOR ALVES PANTOJA');
define('COL_CPF_PRES',  '371.019.512-87');

// Datas
$meses_pt = ['janeiro','fevereiro','março','abril','maio','junho',
             'julho','agosto','setembro','outubro','novembro','dezembro'];
$dia      = (int)date('d');
$mes      = ucfirst($meses_pt[(int)date('m') - 1]);
$ano      = date('Y');
$data_ext = $dia . ' de ' . $meses_pt[(int)date('m') - 1] . ' de ' . $ano;

// Campos do associado já normalizados
$nome      = up($assoc['nome']);
$profissao = up($assoc['profissao'] ?: 'PESCADOR(A)');
$cpf       = $assoc['cpf'] ?? '';
$rg        = $assoc['rg']  ?? '';
$endereco  = up($assoc['endereco'] ?? '');
$numero    = $assoc['numero'] ?: 'S/N';
$bairro    = up($assoc['bairro'] ?? '');
$cidade    = $assoc['cidade'] ?: 'Bagre';
$uf        = $assoc['estado'] ?: 'PA';
$cep       = $assoc['cep'] ?? '';
$telefone  = $assoc['telefone'] ?? '';
$email     = $assoc['email'] ?? '';

$cidade_uf    = $cidade . ' – ' . $uf;
$end_num      = trim(($assoc['endereco'] ?? '') . ' ' . ($assoc['numero'] ? 'Nº ' . $assoc['numero'] : 'S/N'));
$end_bairro   = $assoc['bairro'] ? ', Bairro ' . $assoc['bairro'] : '';
$end_completo = up($end_num . $end_bairro);

// Registra o documento no histórico. Reabrir o mesmo documento do mesmo
// associado em menos de 10 minutos (ex.: visualizar e depois imprimir)
// não cria uma entrada duplicada.
function registrarDocumentoNoHistorico(string $tipo, string $titulo, string $slug = ''): void {
    global $pdo, $id;
    try {
        $dup = $pdo->prepare("
            SELECT 1 FROM documentos
            WHERE associado_id = ? AND tipo = ?
              AND criado_em > NOW() - INTERVAL '10 minutes'
            LIMIT 1
        ");
        $dup->execute([$id, $tipo]);
        if ($dup->fetchColumn()) return;

        $conteudo = ($slug ? $slug . '|' : '') . 'Gerado em: ' . date('Y-m-d H:i:s');
        $pdo->prepare("INSERT INTO documentos (associado_id, tipo, titulo, conteudo) VALUES (?, ?, ?, ?)")
            ->execute([$id, $tipo, $titulo, $conteudo]);
    } catch (PDOException $e) {
        // Não interrompe a exibição do documento
        error_log('Erro ao registrar documento: ' . $e->getMessage());
    }
}

// CSS base compartilhado para todos os documentos
function docHead(string $titulo, bool $autoprint = false): void { ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="icon" type="image/svg+xml" href="../favicon.svg">
<link rel="icon" type="image/png" href="../favicon-96x96.png" sizes="96x96">
<link rel="shortcut icon" href="../favicon.ico">
<title><?= htmlspecialchars($titulo) ?> — Colônia Z-35</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body {
    font-family: 'Times New Roman', Times, serif;
    font-size: 12pt;
    color: #000;
    background: #e5e7eb;
    padding: 20px;
}
.doc-wrapper { max-width: 820px; margin: 0 auto; }
.doc-toolbar {
    display: flex; gap: 10px; margin-bottom: 16px; flex-wrap: wrap;
    font-family: 'Noto Sans', sans-serif;
}
.btn-doc {
    padding: 8px 18px; border-radius: 8px; font-size: 13px; font-weight: 600;
    cursor: pointer; border: none; display: flex; align-items: center; gap: 6px;
    text-decoration: none;
}
.btn-print { background: #1e3a5f; color: #fff; }
.btn-print:hover { background: #162d4a; }
.btn-back  { background: #fff; color: #374151; border: 1px solid #d1d5db; }
.btn-back:hover  { background: #f3f4f6; }
.doc-page {
    background: #fff;
    padding: 25mm 20mm;
    min-height: 290mm;
    position: relative;
    box-shadow: 0 2px 20px rgba(0,0,0,.12);
}
h1.doc-h1 { font-size: 13pt; font-weight: bold; text-align: center; text-transform: uppercase; margin-bottom: 4pt; }
h2.doc-h2 { font-size: 12pt; font-weight: bold; text-align: center; text-transform: uppercase; margin-bottom: 12pt; }
h3.doc-h3 { font-size: 11pt; font-weight: bold; margin-bottom: 6pt; }
.doc-subtitle { font-size: 10pt; text-align: center; margin-bottom: 3pt; }
.doc-divider { border: none; border-top: 1.5px solid #000; margin: 6pt 0; }
.doc-divider-thin { border: none; border-top: 0.5px solid #000; margin: 4pt 0; }
p.doc-p { text-align: justify; line-height: 1.6; margin-bottom: 8pt; }
p.doc-p.indent { text-indent: 40pt; }
p.doc-p.center { text-align: center; }
.doc-bold { font-weight: bold; }
.doc-upper { text-transform: uppercase; }
.sign-area { margin-top: 28pt; }
.sign-line-wrap { display: flex; gap: 24pt; margin-top: 16pt; }
.sign-block { flex: 1; text-align: center; }
.sign-line { border-top: 1px solid #000; margin-bottom: 4pt; }
.sign-label { font-size: 10pt; line-height: 1.4; }
.witness-title { font-size: 9pt; margin-top: 14pt; margin-bottom: 6pt; }
.witness-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16pt; }
.witness-block .wf { font-size: 10pt; line-height: 2.2; }
.field-table { width: 100%; border-collapse: collapse; font-size: 10pt; margin-bottom: 10pt; }
.field-table td { padding: 3pt 5pt; vertical-align: top; }
.field-table .fl { font-weight: bold; white-space: nowrap; width: 1%; }
.field-table .fv { border-bottom: 0.5px solid #555; width: 99%; }
.legal-box { border: 0.5px solid #888; padding: 6pt 8pt; margin: 8pt 0; font-size: 9.5pt; line-height: 1.5; font-style: italic; }
@media print {
    body { background: #fff; padding: 0; }
    .doc-toolbar { display: none !important; }
    .doc-wrapper { max-width: 100%; }
    .doc-page { box-shadow: none; padding: 15mm 15mm; }
}
</style>
<?php if ($autoprint): ?>
<script>
window.onload = function(){ 
    window.print();
    window.addEventListener('afterprint', function() {
        window.close();
    });
};
</script>
<?php endif; ?>
</head>
<body>
<?php
}

function docToolbar(int $id, string $slug): void { ?>
<div class="doc-toolbar">
    <button onclick="handlePrint()" class="btn-doc btn-print">
        🖨️ Imprimir / Salvar PDF
    </button>
    <a href="#" onclick="handleClose()" class="btn-doc btn-back">
        ← Voltar aos Documentos
    </a>
</div>
<script>
function handlePrint() {
    window.print();
    window.addEventListener('afterprint', function() {
        window.close();
    });
}
function handleClose() {
    if (window.opener) {
        window.opener.focus();
    }
    window.close();
    return false;
}
</script>
<?php
}
