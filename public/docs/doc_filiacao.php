<?php
// CORREÇÃO 1: garantir sessão iniciada antes de qualquer uso de $_SESSION
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../app/db.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

$id = isset($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;
if (!$id) {
    header('Location: ../gerar_doc.php');
    exit;
}

$st = $pdo->prepare("SELECT * FROM associados WHERE id = ?");
$st->execute([$id]);
$assoc = $st->fetch();
if (!$assoc) {
    header('Location: ../gerar_doc.php');
    exit;
}

$autoprint = isset($_GET['print']) && $_GET['print'] === '1';

try {
    $pdo->prepare("INSERT INTO documentos (associado_id, tipo, titulo, conteudo) VALUES (?, ?, ?, ?)")
        ->execute([$id, 'Declaração de Filiação', 'Filiação - ' . $assoc['nome'], 'filiacao|Gerado em: ' . date('Y-m-d H:i:s')]);
} catch (Exception $e) { /* ignora erro */ }

$meses = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
$dia = intval(date('d'));
$mes = $meses[intval(date('m')) - 1];
$ano = date('Y');

// CORREÇÃO 2: usar mb_strtoupper para suporte correto a UTF-8 com acentos (ç, ã, etc.)
$nome         = mb_strtoupper($assoc['nome'], 'UTF-8');
$cpf          = $assoc['cpf'] ?? '';
$rg           = $assoc['rg'] ?? '';
$endereco     = mb_strtoupper($assoc['endereco'] ?? '', 'UTF-8');
$numero       = $assoc['numero'] ?: 'S/N';
$bairro       = mb_strtoupper($assoc['bairro'] ?? '', 'UTF-8');
$cidade       = $assoc['cidade'] ?? 'Bagre';
$uf           = $assoc['estado'] ?? 'PA';
$cep          = $assoc['cep'] ?? '';

// CORREÇÃO 3: preparar cidade formatada antecipadamente, sem lógica embutida no template
$cidade_formatada = mb_convert_case($cidade, MB_CASE_TITLE, 'UTF-8');

$data_filiacao = $assoc['data_matricula_colonia']
    ? date('d/m/Y', strtotime($assoc['data_matricula_colonia']))
    : '____/____/________';

// CORREÇÃO 4: proteger defines com defined() para evitar erro em inclusões múltiplas
if (!defined('COL_NOME'))       define('COL_NOME',       'COLÔNIA DE PESCADORES Z-35 DE BAGRE');
if (!defined('COL_CNPJ'))       define('COL_CNPJ',       '02.992.490/0001-85');
if (!defined('COL_END'))        define('COL_END',        'AVENIDA FERNANDO GUILHON S/N');
if (!defined('COL_CIDADE'))     define('COL_CIDADE',     'Bagre');
if (!defined('COL_UF'))         define('COL_UF',         'PA');
if (!defined('COL_CEP'))        define('COL_CEP',        '68475-000');
if (!defined('COL_PRESIDENTE')) define('COL_PRESIDENTE', 'ANTONIO EUCLIZANOR ALVES PANTOJA');
if (!defined('COL_CPF_PRES'))   define('COL_CPF_PRES',   '371.019.512-87');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<link rel="icon" type="image/svg+xml" href="/prog_colonia/favicon.svg">
<link rel="icon" type="image/png" href="/prog_colonia/favicon-96x96.png" sizes="96x96">
<link rel="shortcut icon" href="/prog_colonia/favicon.ico">
<title>Declaração de Filiação — <?= htmlspecialchars($nome) ?></title>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }

body {
    background: #e5e7eb;
    padding: 24px;
    font-family: Arial, sans-serif;
}

.toolbar {
    max-width: 820px;
    margin: 0 auto 16px;
    display: flex;
    gap: 10px;
}
.btn-print {
    padding: 9px 20px; background: #1e3a5f; color: #fff;
    border: none; border-radius: 8px; font-size: 13px;
    font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 6px;
}
.btn-back {
    padding: 9px 20px; background: #fff; color: #374151;
    border: 1px solid #d1d5db; border-radius: 8px; font-size: 13px;
    font-weight: 600; cursor: pointer; text-decoration: none;
    display: flex; align-items: center; gap: 6px;
}

/* ─── Folha A4 ─── */
.page {
    width: 210mm;
    height: 297mm;
    margin: 0 auto;
    background: #fff;
    padding: 1.0cm 1.5cm 2.5cm;
    box-shadow: 0 2px 20px rgba(0,0,0,.15);
    position: relative;
    overflow: hidden;
}

/* ─── CABEÇALHO ─── */
.header-wrap {
    display: flex;
    justify-content: center;
    align-items: center;
    margin-bottom: 10pt;
    padding-bottom: 10pt;
    border-bottom: 1px solid #ccc;
}

.header-inner {
    display: inline-flex;
    align-items: center;
    gap: 14pt;
}

.brasao {
    flex-shrink: 0;
    width: 78px;
    height: 79px;
    object-fit: contain;
}

.header-titles {
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 3pt;
}

.header-title {
    font-family: Arial, sans-serif;
    font-size: 11pt;
    font-weight: bold;
    text-transform: uppercase;
    line-height: 1.3;
    text-align: left;
}

/* ─── Título do documento ─── */
.header-main {
    text-align: center;
    margin: 8pt 0 6pt;
}
.header-main-title {
    font-family: Arial, sans-serif;
    font-size: 12pt;
    font-weight: bold;
    text-transform: uppercase;
    line-height: 1.4;
}

/* ─── Corpo ─── */
.spacer { height: 2pt; }

.body-p {
    font-family: Arial, sans-serif;
    font-size: 12pt;
    text-align: justify;
    line-height: 156%;
    margin-left: 20pt;
    margin-right: 51.25pt;
    text-indent: 20pt;
}
.body-p b { font-family: 'Times New Roman', Times, serif; font-size: 12pt; font-weight: bold; }

.body-p-2 {
    font-family: Arial, sans-serif;
    font-size: 12pt;
    text-align: justify;
    line-height: 156%;
    margin-left: 20pt;
    margin-right: 51.25pt;
    margin-top: 4pt;
    text-indent: 20pt;
}

.filiacao-table {
    width: calc(100% - 71.25pt);
    border-collapse: collapse;
    margin: 10pt 0 10pt 20pt;
    font-family: Arial, sans-serif;
    font-size: 10pt;
}
.filiacao-table td {
    border: 1px solid #000;
    padding: 4pt 5pt;
    font-weight: bold;
    line-height: normal;
}

.date-right {
    text-align: right;
    font-family: Arial, sans-serif;
    font-size: 10pt;
    font-weight: bold;
    margin: 6pt 51.25pt 9pt 20pt;
}

.sign-space { height: 60pt; }

.signature-row {
    display: flex;
    gap: 50pt;
    margin-top: 8pt;
    align-items: flex-end;
}
.thumb-area { flex: 0 0 auto; text-align: center; }
.thumb-box {
    border: 1px solid #000;
    width: 120px; height: 120px;
    background: #f5f5f5;
    margin: -50pt auto 0 auto;
}
.sign-area {
    flex: 1;
    margin-left: auto;
    margin-right: auto;
    min-width: 250pt;
}
.sign-line { border-top: 0.75px solid #000; margin-bottom: 4pt; }
.sign-label { font-family: Arial, sans-serif; font-size: 10pt; text-align: center; }

.witness-title {
    font-family: Arial, sans-serif;
    font-size: 10pt;
    margin: 8pt 51.25pt 4pt 20pt;
    font-style: italic;
}
.witness-grid {
    display: flex;
    gap: 20pt;
    margin: 6pt 51.25pt 10pt 20pt;
}
.witness-block { flex: 1; font-family: Arial, sans-serif; font-size: 10pt; line-height: 1.8; }
.wf { margin: 2pt 0; }

/* ─── Print ─── */
@media print {
    * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    body { background: #fff; padding: 0; }
    .toolbar { display: none !important; }
    .page {
        box-shadow: none;
        width: 210mm; height: 297mm;
        padding: 1.0cm 1.5cm 2.5cm;
        margin: 0; overflow: hidden;
    }
    .signature-row { gap: 40pt; align-items: flex-start; }
    .sign-area { margin: 0; width: auto; }
}
</style>
</head>
<?php if ($autoprint): ?>
<script>window.onload = function(){ window.print(); }</script>
<?php endif; ?>
<body>

<div class="toolbar">
    <button class="btn-print" onclick="window.print()">🖨️ Imprimir / Salvar PDF</button>
    <a class="btn-back" href="../gerar_doc.php?associado_id=<?= $assoc['id'] ?>">← Voltar</a>
</div>

<div class="page">

    <!-- CABEÇALHO -->
    <div class="header-wrap">
        <div class="header-inner">
            <!-- CORREÇÃO 5: caminho corrigido com barras normais (compatível com Linux/Apache) -->
            <img class="brasao" src="/prog_colonia/public/web-app-manifest-512x512.png" alt="Brasão" width="78" height="79">
            <div class="header-titles">
                <p class="header-title">MINISTÉRIO DA AGRICULTURA, PECUÁRIA E ABASTECIMENTO</p>
                <p class="header-title">SECRETARIA DE AQUICULTURA E PESCA</p>
            </div>
        </div>
    </div>

    <div class="header-main">
        <p class="header-main-title">DECLARAÇÃO DE FILIAÇÃO PARA PESCADOR PROFISSIONAL</p>
    </div>

    <div class="spacer"></div>
    <p class="body-p">Eu, <b><?= htmlspecialchars($nome) ?></b>, CPF
        <b><?= htmlspecialchars($cpf) ?></b>, RG <b><?= htmlspecialchars($rg) ?></b>,
        residente no endereço <b><?= htmlspecialchars($endereco) ?> </b>Número:
        <b><?= htmlspecialchars($numero) ?> </b>Bairro: <b><?= htmlspecialchars($bairro) ?> </b>CEP:
        <b><?= htmlspecialchars($cep) ?> </b>no Município de <b><?= htmlspecialchars($cidade) ?> </b>no Estado:
        <b><?= htmlspecialchars($uf) ?> </b><b>DECLARO</b> ser filiado(a) à Entidade abaixo especificada:
    </p>

    <table class="filiacao-table">
        <tr><td><strong>Nome da Entidade:</strong> <?= htmlspecialchars(COL_NOME) ?></td></tr>
        <tr><td><strong>CNPJ da Entidade:</strong> <?= htmlspecialchars(COL_CNPJ) ?></td></tr>
        <tr><td><strong>Nome Completo do Presidente:</strong> <?= htmlspecialchars(COL_PRESIDENTE) ?></td></tr>
        <tr><td><strong>CPF do Presidente:</strong> <?= htmlspecialchars(COL_CPF_PRES) ?></td></tr>
        <tr><td><strong>Endereço da Entidade:</strong> <?= htmlspecialchars(COL_END) ?></td></tr>
        <tr><td><strong>Município:</strong> <?= htmlspecialchars(COL_CIDADE) ?></td></tr>
        <tr><td><strong>UF:</strong> <?= htmlspecialchars(COL_UF) ?></td></tr>
        <tr><td><strong>Data de Filiação:</strong> <?= htmlspecialchars($data_filiacao) ?></td></tr>
    </table>

    <!-- CORREÇÃO 6: variável preparada antes do template, sem lógica embutida no echo -->
    <p class="date-right">
        <?= htmlspecialchars($cidade_formatada) ?>, <?= $dia ?> de <?= $mes ?> de <?= $ano ?>
    </p>

    <p class="body-p-2">Declaro que o pescador(a) acima especificado(a) é filiado(a) à Entidade em questão
        e exerce a atividade de pesca profissional.</p>

    <p class="witness-title">No caso de requerente analfabeto, é obrigatória a assinatura de duas testemunhas
        (anexar documento de identificação com foto e CPF):</p>
    <div class="witness-grid">
        <div class="witness-block">
            <div class="wf">Nome:__________________________________</div>
            <div class="wf">CPF:___________________________________</div>
            <div class="wf">Assinatura:_____________________________</div>
        </div>
        <div class="witness-block">
            <div class="wf">Nome:__________________________________</div>
            <div class="wf">CPF:___________________________________</div>
            <div class="wf">Assinatura:_____________________________</div>
        </div>
    </div>

    <div class="sign-space"></div>
    <div class="signature-row">
        <div class="sign-area">
            <div class="sign-line"></div>
            <p class="sign-label">Assinatura do(a) Pescador(a) Profissional</p>
        </div>
        <div class="thumb-area">
            <div class="thumb-box"></div>
        </div>
    </div>

    <div class="sign-space"></div>
    <div class="sign-area">
        <div class="sign-line"></div>
        <p class="sign-label">Assinatura do Presidente<br><?= htmlspecialchars(COL_PRESIDENTE) ?></p>
    </div>

</div>
</body>
</html>