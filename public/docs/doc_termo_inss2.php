<?php
require_once __DIR__ . '/../../app/db.php';

if (empty($_SESSION['admin_id'])) { header('Location: ../login.php'); exit; }
$id = isset($_GET['id']) && ctype_digit($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) { header('Location: ../gerar_doc.php'); exit; }
$st = $pdo->prepare("SELECT * FROM associados WHERE id = ?");
$st->execute([$id]);
$assoc = $st->fetch();
if (!$assoc) { header('Location: ../gerar_doc.php'); exit; }

$autoprint = isset($_GET['print']) && $_GET['print'] === '1';

try {
    $pdo->prepare("INSERT INTO documentos (associado_id, tipo, titulo, conteudo) VALUES (?, ?, ?, ?)")
        ->execute([$id, 'Termo de Representação', 'Termo de Representação - ' . $assoc['nome'], 'termo_inss2|Gerado em: ' . date('Y-m-d H:i:s')]);
} catch (Exception $e) { /* ignora erro */ }

$meses = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
$dia   = intval(date('d'));
$mes   = $meses[intval(date('m')) - 1];
$ano   = date('Y');

$nome      = strtoupper($assoc['nome']);
$cpf       = $assoc['cpf'] ?? '';
$rg        = $assoc['rg'] ?? '';
$endereco  = strtoupper($assoc['endereco'] ?? '');
$numero    = $assoc['numero'] ?: 'S/N';
$bairro    = strtoupper($assoc['bairro'] ?? '');
$cidade    = $assoc['cidade'] ?? 'Bagre';
$uf        = $assoc['estado'] ?? 'PA';
$cep       = $assoc['cep'] ?? '';

$itens = [
    ['label' => 'Aposentadoria por idade rural',               'checked' => false],
    ['label' => 'Pensão por Morte Previdenciária Rural',       'checked' => false],
    ['label' => 'Auxílio-Reclusão rural',                      'checked' => false],
    ['label' => 'Salário Maternidade rural',                   'checked' => false],
    ['label' => 'Benefício Assistencial ao idoso',             'checked' => false],
    ['label' => 'Seguro Defeso — Pescador artesanal',          'checked' => true],
    ['label' => 'Cópia de processos',                          'checked' => false],
    ['label' => 'Revisão de benefício',                        'checked' => false],
    ['label' => 'Recurso à JRPS',                              'checked' => false],
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<link rel="icon" type="image/svg+xml" href="/prog_colonia/favicon.svg">
<link rel="icon" type="image/png" href="/prog_colonia/favicon-96x96.png" sizes="96x96">
<link rel="shortcut icon" href="/prog_colonia/favicon.ico">
<title>Termo de Representação — <?= htmlspecialchars($nome) ?></title>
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
    font-family: Arial, sans-serif;
}
.btn-print {
    padding: 9px 20px; background: #1e3a5f; color: #fff;
    border: none; border-radius: 8px; font-size: 13px;
    font-weight: 600; cursor: pointer; display: flex;
    align-items: center; gap: 6px;
}
.btn-back {
    padding: 9px 20px; background: #fff; color: #374151;
    border: 1px solid #d1d5db; border-radius: 8px;
    font-size: 13px; font-weight: 600; cursor: pointer;
    text-decoration: none; display: flex; align-items: center; gap: 6px;
}

/* ─── Folha A4 ─── */
.page {
    width: 210mm;
    height: 297mm;
    margin: 0 auto;
    background: #fff;
    padding: 1.0cm 1.5cm 2.5cm; /* topo reduzido; laterais e base mantidas */
    box-shadow: 0 2px 20px rgba(0,0,0,.15);
    position: relative;
    overflow: hidden;
}

/* ─── Cabeçalho ─── */
.mte-header { display: flex; justify-content: center; margin-bottom: 6pt; }
.mte-header img { width: 88px; height: 89px; object-fit: contain; }
.section-title { text-align: center; margin-bottom: 3pt; font-size: 10.8pt; line-height: 1.05; font-weight: bold; font-family: Arial, sans-serif; }
.section-sub   { text-align: center; margin-bottom: 6pt; font-size: 10.8pt; font-weight: bold; line-height: 1.05; font-family: Arial, sans-serif; }
.h1 { text-align: center; font-size: 11.4pt; margin-bottom: 8pt; font-weight: bold; line-height: 1.05; font-family: Arial, sans-serif; }

/* ─── Corpo ─── */
.body-p {
    font-family: Arial, sans-serif;
    font-size: 12pt;
    text-align: justify;
    line-height: 156%;
    margin-left: 20pt;
    margin-right: 36pt;
    text-indent: 20pt;
    margin-bottom: 5pt;
}

.list {
    border: 1px solid #000;
    padding: 10pt 12pt;
    margin: 8pt 36pt 16pt 20pt;
    font-family: Arial, sans-serif;
    font-size: 10.5pt;
}
.list-row {
    display: flex;
    gap: 10px;
    align-items: flex-start;
    padding: 3px 0;
}
.check {
    width: 18px;
    height: 18px;
    border: 1px solid #111;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 10.5pt;
    line-height: 1;
    font-family: Arial, sans-serif;
    flex-shrink: 0;
}
.check.on { background: #0f172a; color: #fff; }
.list-text { line-height: 1.4; flex: 1; font-family: Arial, sans-serif; }

.date-right {
    text-align: right;
    font-family: Arial, sans-serif;
    font-size: 10.5pt;
    font-weight: bold;
    margin: 14pt 36pt 0 20pt;
}

.signature-row {
    display: flex;
    gap: 40pt;
    margin-top: 48pt;
    align-items: flex-start;
}
.sign-area { flex: 1; }
.sign-line { border-top: 0.75px solid #000; margin-bottom: 4pt; }
.sign-label { font-family: Arial, sans-serif; font-size: 10pt; text-align: center; line-height: 1.4; }

@media print {
    * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    body { background: #fff; padding: 0; }
    .toolbar { display: none !important; }
    .page {
        box-shadow: none;
        width: 210mm;
        height: 297mm;
        padding: 1.0cm 1.5cm 2.5cm;
        margin: 0;
        overflow: hidden;
    }
    .signature-row { gap: 32pt; }
}
</style>
</head>
<?php if ($autoprint): ?>
<script>window.onload = function(){ window.print(); };</script>
<?php endif; ?>
<body>

<div class="toolbar">
    <button class="btn-print" onclick="window.print()">🖨️ Imprimir / Salvar PDF</button>
    <a class="btn-back" href="../gerar_doc.php?associado_id=<?= $assoc['id'] ?>">← Voltar</a>
</div>

<div class="page">

    <div class="mte-header">
        <img src="../css/brasao.png" alt="Brasão do MTE" width="78" height="79">
    </div>
    <div class="section-title">ANEXO VI</div>
    <div class="section-title">PORTARIA CONJUNTA Nº 3 IDIRAT/DIRBEN/INSS, DE 8 DE DEZEMBRO DE 2017</div>
    <div class="section-sub"></div>
    <div class="h1">TERMO DE REPRESENTAÇÃO E AUTORIZAÇÃO DE ACESSO A</div>
    <div class="h1" style="margin-top:-6pt;">INFORMAÇÕES PREVIDENCIÁRIAS</div>

    <p class="body-p">Eu, <?= htmlspecialchars($nome) ?>, inscrito(a) no CPF nº <?= htmlspecialchars($cpf) ?>, RG nº <?= htmlspecialchars($rg) ?>, residente e domiciliado(a) em <?= htmlspecialchars($endereco) ?>, nº <?= htmlspecialchars($numero) ?>, Bairro <?= htmlspecialchars($bairro) ?>, Município de <?= htmlspecialchars($cidade) ?>, CEP <?= htmlspecialchars($cep) ?>, representado(a) pela <b>COLÔNIA DE PESCADORES Z-35 DE BAGRE</b>, CNPJ nº <b>02.992.490/0001-85</b>, CONFIRMO poderes específicos para me representar perante o INSS na solicitação do serviço ou benefício abaixo indicado e AUTORIZO a referida Entidade, na pessoa de seus agentes autorizados, a ter acesso apenas às informações pessoais necessárias a subsidiar o requerimento eletrônico do serviço ou benefício abaixo elencado:</p>

    <div class="list">
        <?php $romanos = ['I','II','III','IV','V','VI','VII','VIII','IX']; ?>
        <?php foreach ($itens as $idx => $item): ?>
            <div class="list-row">
                <div class="check <?= $item['checked'] ? 'on' : '' ?>"><?= $item['checked'] ? 'X' : '' ?></div>
                <div class="list-text"><strong><?= $romanos[$idx] ?>.)</strong> <?= htmlspecialchars($item['label']) ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <p class="body-p" style="margin-top:0;">Podendo, para tanto, praticar os atos necessários ao cumprimento deste mandato, em especial, prestar informações, acompanhar requerimentos, cumprir exigências, ter vistas e tomar ciência de decisões sobre processos de requerimento de benefícios operacionalizados pelo Instituto.</p>

    <p class="date-right"><?= htmlspecialchars($cidade) ?>, <?= $dia ?> de <?= $mes ?> de <?= $ano ?></p>

    <div class="signature-row">
        <div class="sign-area">
            <div class="sign-line"></div>
            <p class="sign-label">Assinatura do(a) Pescador(a) Profissional</p>
        </div>
        <div class="sign-area">
            <div class="sign-line"></div>
            <p class="sign-label">COLÔNIA DE PESCADORES Z-35 DE BAGRE<br>Representante autorizado</p>
        </div>
    </div>

</div>

</body>
</html>