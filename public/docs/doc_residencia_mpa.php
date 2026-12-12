<?php
require_once __DIR__ . '/../../app/db.php';
if (empty($_SESSION['admin_id'])) { header('Location: ../login.php'); exit; }
$id = isset($_GET['id']) && ctype_digit($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) { header('Location: ../gerar_doc.php'); exit; }
$st = $pdo->prepare("SELECT * FROM associados WHERE id = ?");
$st->execute([$id]);
$assoc = $st->fetch();
if (!$assoc) { header('Location: ../gerar_doc.php'); exit; }

// Parâmetro para abrir impressão automática
$autoprint = isset($_GET['print']) && $_GET['print'] === '1';

// Registrar no histórico
try {
    $pdo->prepare("INSERT INTO documentos (associado_id, tipo, titulo, conteudo) VALUES (?, ?, ?, ?)")
        ->execute([$id, 'Declaração de Residência (MPA)', 'Residência MPA - ' . $assoc['nome'], 'residencia_mpa|Gerado em: ' . date('Y-m-d H:i:s')]);
} catch (Exception $e) { /* ignora erro */ }

// Data por extenso
$meses = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho',
          'Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
$dia   = intval(date('d'));
$mes   = $meses[intval(date('m')) - 1];
$ano   = date('Y');

// Dados do associado
$nome      = strtoupper($assoc['nome']);
$profissao = strtoupper($assoc['profissao'] ?: 'PESCADOR(A)');
$cpf       = $assoc['cpf'] ?? '';
$rg        = $assoc['rg']  ?? '';
$endereco  = strtoupper($assoc['endereco'] ?? '');
$numero    = $assoc['numero'] ?: 'S/N';
$bairro    = strtoupper($assoc['bairro'] ?? '');
$cidade    = $assoc['cidade'] ?? 'Bagre';
$uf        = $assoc['estado'] ?? 'PA';
$cep       = $assoc['cep'] ?? '';
$telefone  = $assoc['telefone'] ?? '';
$email     = $assoc['email'] ?? '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<link rel="icon" type="image/svg+xml" href="/prog_colonia/favicon.svg">
<link rel="icon" type="image/png" href="/prog_colonia/favicon-96x96.png" sizes="96x96">
<link rel="shortcut icon" href="/prog_colonia/favicon.ico">
<title>Declaração de Residência — <?= htmlspecialchars($nome) ?></title>
<style>
/* Reset e configuração de página */
* { margin: 0; padding: 0; box-sizing: border-box; }

body {
    background: #e5e7eb;
    padding: 10px;
    font-family: Arial, sans-serif;
}

/* Barra de ferramentas — some ao imprimir */
.toolbar {
    max-width: 820px;
    margin: 0 auto 16px;
    display: flex;
    gap: 10px;
    font-family: 'Times New Roman', Times, serif;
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

/* Folha A4 */
.page {
    max-width: 820px;
    margin: 10px auto;
    background: #fff;
    padding: 18pt 46pt 40pt 46pt; /* sobe mais e enxuga topo/base */
    min-height: 1010px;
    box-shadow: 0 2px 20px rgba(0,0,0,.15);
    position: relative;
}

/* === CABEÇALHO === */
.header-wrap {
    position: relative;
    padding-left: 100px;        /* espaço para o brasão */
    min-height: 78px;
    margin-bottom: 10px;
    line-height: 230%;
}
.brasao {
    position: absolute;
    left: 0;
    top: 0;
    width: 78px;
    height: 79px;
    background: transparent; /* já garante sem fundo */
}
.header-title {
    font-family: Arial, sans-serif;
    font-size: 14pt;
    font-weight: bold;
    text-transform: uppercase;
    line-height: 1.4;
    padding-top: 6px;
}

/* === CORPO === */
.spacer { height: 8pt; }

.body-p {
    font-family: Arial, sans-serif;
    font-size: 10pt;
    text-align: justify;
    line-height: 156%;
    margin-left: 2.25pt;
    margin-right: 0.56pt;
}
.body-p b {
    font-family: 'Times New Roman', Times, serif;
    font-size: 10pt;
    font-weight: bold;
}

.body-p-2 {
    font-family: Arial, sans-serif;
    font-size: 12pt;
    text-align: justify;
    line-height: 156%;
    margin-left: 2.25pt;
    margin-right: 0.56pt;
    margin-top: 9.5pt;
}

.art-p {
    font-family: 'Times New Roman', Times, serif;
    font-size: 12pt;
    font-weight: bold;
    text-align: justify;
    line-height: 156%;
    margin-left: 2.25pt;
    margin-right: 0.56pt;
    margin-top: 10.3pt;
}

.pena-p {
    font-family: Arial, sans-serif;
    font-size: 10pt;
    text-align: justify;
    line-height: 156%;
    margin-left: 2.25pt;
    margin-right: 0.56pt;
    margin-top: 9.6pt;
}

.verdade-p {
    font-family: Arial, sans-serif;
    font-size: 10pt;
    text-align: justify;
    margin-left: 2.25pt;
    margin-top: 9.6pt;
}

.date-space { height: 18pt; }

.date-p {
    font-family: Arial, sans-serif;
    font-size: 10pt;
    margin-left: 2.25pt;
    margin-top: -12pt;
}

.sign-space { height: 22pt; }

.sign-area {
    margin-top: 8pt;
    text-align: center;
    margin-left: auto;
    margin-right: auto;
    width: 295pt;
}
.sign-line {
    border-top: 0.75px solid #000;
    margin-bottom: 4pt;
}
.sign-label {
    font-family: Arial, sans-serif;
    font-size: 10pt;
    text-align: center;
}

.signature-row {
    display: flex;
    align-items: flex-end;
    gap: 18pt;
    margin-top: -14pt;
    flex-wrap: wrap;
}
.thumb-area {
    width: 120pt;
    text-align: center;
}
.thumb-box {
    border: 1px solid #000;
    height: 70pt;
    width: 88%;
    background: #fff;
}

.witness {
    margin-top: 10pt;
    font-family: Arial, sans-serif;
    font-size: 10pt;
    line-height: 1.45;
}
.witness-title {
    font-weight: bold;
    margin-bottom: 8pt;
}
.witness-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 10pt;
}
.witness-block {
    border: 1px dashed #aaa;
    padding: 8pt 10pt;
    min-height: 72pt;
}

@media print {
    body { background: #fff; padding: 0; }
    .toolbar { display: none !important; }
    .page {
        box-shadow: none;
        max-width: 100%;
        padding: 1.7cm 1.6cm;
        min-height: auto;
    }
    .sign-area {
        margin: 0 auto;
        width: 56%;
    }
    .signature-row { justify-content: flex-start; gap: 14pt; }
    .thumb-area { width: 120pt; }
}
</style>
</head>
<?php if ($autoprint): ?>
<script>window.onload = function(){ window.print(); }</script>
<?php endif; ?>
<body>

<!-- BARRA DE FERRAMENTAS -->
<div class="toolbar">
    <button class="btn-print" onclick="window.print()">🖨️ Imprimir / Salvar PDF</button>
    <a class="btn-back" href="../gerar_doc.php?associado_id=<?= $assoc['id'] ?>">← Voltar</a>
</div>

<!-- FOLHA A4 -->
<div class="page">

    <!-- CABEÇALHO com brasão + título -->
    <div class="header-wrap">
        <img class="brasao" src="../css/brasao.png" alt="Brasão" width="78" height="79">
        <div class="header-title">
            MINISTÉRIO DA PESCA E AQUICULTURA - MPA<br>
            DECLARAÇÃO DE RESIDÊNCIA
        </div>
    </div>

        <!-- Espaços reduzidos entre cabeçalho e corpo -->
        <div class="spacer" style="height:8pt"></div>

    <!-- Parágrafo principal com dados do associado -->
    <p class="body-p">Na falta de documentos próprios, aptos a comprovarem a minha residência e
    domicílio, eu, <b><?= htmlspecialchars($nome) ?></b>, Nacionalidade:
    <b>BRASILEIRO(A)</b>, Profissão: <b><?= htmlspecialchars($profissao) ?></b>,
    Inscrito no (CPF) Sob o nº <b><?= htmlspecialchars($cpf) ?></b>,
    portador(a) da carteira de identidade: <b><?= htmlspecialchars($rg) ?></b>
    Declaro ser residente e domiciliado(a) no endereço:
    <b><?= htmlspecialchars($endereco) ?> </b>Número:
    <b><?= htmlspecialchars($numero) ?> </b>Bairro:
    <b><?= htmlspecialchars($bairro) ?> </b>Município:
    <b><?= htmlspecialchars($cidade) ?> </b>UF:<b><?= htmlspecialchars($uf) ?>
    </b>CEP: <b><?= htmlspecialchars($cep) ?> </b>Telefone:
    <b><?= htmlspecialchars($telefone) ?> </b>E-mail:
    <b><?= htmlspecialchars($email) ?></b></p>

    <!-- Parágrafo de declaração de responsabilidade -->
    <p class="body-p-2">Declaro sob responsabilidade civil e penal, que as
    informações declaradas acima são verdadeiras e que estou ciente que as
    informações não verificadas declaradas implicarão em penalidades previstas no
    Artigo 299 do Código Penal (Falsidade Ideológica), além de sanções civis e
    administrativas cabíveis, conforme dispõe a Lei nº 7.115, de 29 de agosto de 1983.</p>

    <!-- Art. 299 em negrito -->
    <p class="art-p">"Art. 299 - Omitir, em documento público ou
    particular, declaração que dele devia constar, ou nele inserir ou fazer inserir
    declaração falsa ou diversa da que devia ser escrita, com o fim de prejudicar
    direito, criar obrigação ou alterar a verdade sobre fato juridicamente
    relevante."</p>

    <!-- Parágrafo da pena -->
    <p class="pena-p">Pena – reclusão, de um a cinco anos, e multa, se o
    documento é público, e reclusão de um a três anos, e multa, de quinhentos réis
    a cinco contos de réis, se o documento é particular.</p>

    <!-- Por ser verdade -->
    <p class="verdade-p">Por ser verdade, assino esta declaração:</p>

    <!-- Espaços em branco antes da data -->
    <div class="date-space"></div>

    <!-- Data -->
    <p class="date-p"><?= htmlspecialchars($cidade) ?>,
    <?= $dia ?> de <?= $mes ?> de <?= $ano ?></p>

    <!-- Espaços antes da linha de assinatura -->
    <div class="sign-space"></div>

    <!-- Linha de assinatura + polegar -->
    <div class="signature-row">
        <div class="thumb-area">
            <div class="thumb-box"></div>
            <div class="sign-label" style="margin-top:6pt;">Polegar Direito</div>
        </div>
        <div class="sign-area">
            <div class="sign-line"></div>
            <p class="sign-label">Assinatura do(a) Pescador(a) Profissional</p>
        </div>
    </div>

    <!-- Testemunhas para analfabetos -->
    <div class="witness">
        <div class="witness-title">Se o requerente for analfabeto, são obrigatórias duas testemunhas (anexar documento com foto e CPF):</div>
        <div class="witness-grid">
            <div class="witness-block">
                <div>Nome: __________________________________</div>
                <div>CPF: ___________________________________</div>
                <div>Assinatura: _____________________________</div>
            </div>
            <div class="witness-block">
                <div>Nome: __________________________________</div>
                <div>CPF: ___________________________________</div>
                <div>Assinatura: _____________________________</div>
            </div>
        </div>
    </div>

</div><!-- /page -->

</body>
</html>
