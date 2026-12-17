<?php
require_once __DIR__ . '/doc_base.php';
registrarDocumentoNoHistorico('Ficha Cadastral', 'Ficha Cadastral - ' . $assoc['nome'], 'ficha');
docHead('Ficha Cadastral – ' . $assoc['nome'], $autoprint);
docToolbar($assoc['id'], 'ficha');

$mat = $assoc['matricula'] ?: str_pad($assoc['id'], 4, '0', STR_PAD_LEFT);
$ano_inicio = isset($_GET['ano_inicio']) ? (int)$_GET['ano_inicio'] : 2024;


// ── Seletor de ano inicial ──────────────────────────────────────
$ano_inicio_sel = isset($_GET['ano_inicio']) ? (int)$_GET['ano_inicio'] : 2024;
$url_base = strtok($_SERVER['REQUEST_URI'], '?');
parse_str($_SERVER['QUERY_STRING'] ?? '', $qs);
?>
<div class="doc-toolbar" style="display:flex;align-items:center;gap:8px;padding:6px 12px;
            background:#f0f0f0;border-bottom:1px solid #ccc;font-family:Arial,sans-serif;font-size:13px">
    <label for="sel_ano_inicio"><strong>Ano inicial da tabela de pagamento:</strong></label>
    <select id="sel_ano_inicio" onchange="
        var qs = new URLSearchParams(location.search);
        qs.set('ano_inicio', this.value);
        location.search = qs.toString();
    " style="padding:3px 8px;font-size:13px">
        <?php for ($y = 2000; $y <= 2040; $y++): ?>
        <option value="<?= $y ?>" <?= $y === $ano_inicio_sel ? 'selected' : '' ?>><?= $y ?></option>
        <?php endfor; ?>
    </select>
    <span style="color:#666;font-size:11px">(exibe <?= $ano_inicio_sel ?> – <?= $ano_inicio_sel + 8 ?>)</span>
</div>
<?php
// ───────────────────────────────────────────────────────────────
$ano_inicio = max(2000, min($ano_inicio, 2090)); // sanidade
$anos = range($ano_inicio, $ano_inicio + 8);
$meses_nome = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho',
               'Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];

$logo_file = __DIR__ . '/../fepa-logo.png';
$logo_src  = '';
if (file_exists($logo_file)) {
    $logo_src = 'data:image/png;base64,' . base64_encode(file_get_contents($logo_file));
}

$foto_src = '';
if (!empty($assoc['foto'])) {
    $foto_file = __DIR__ . '/../' . ltrim($assoc['foto'], '/');
    if (file_exists($foto_file)) {
        $ext      = strtolower(pathinfo($foto_file, PATHINFO_EXTENSION));
        $mime     = ($ext === 'jpg' || $ext === 'jpeg') ? 'image/jpeg' : 'image/' . $ext;
        $foto_src = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($foto_file));
    }
}
?>
<style>
.doc-wrapper { max-width: 1050px !important; }

.doc-page {
    padding: 10mm 12mm !important;
    font-family: Arial, sans-serif !important;
    font-size: 12pt !important;
    min-height: 190mm !important;
}

/* Marca d'água */
.doc-page::before, .doc-page2::before {
    content: "COLÔNIA Z-35";
    position: absolute;
    top: 50%; left: 50%;
    transform: translate(-50%, -50%) rotate(-30deg);
    font-size: 72pt;
    font-weight: bold;
    color: rgba(180,180,180,0.15);
    white-space: nowrap;
    pointer-events: none;
    z-index: 0;
    font-family: Arial, sans-serif;
}

/* ── Cabeçalho ── */
.fic-header {
    display: flex;
    align-items: center;
    gap: 12pt;
    margin-bottom: 10pt;
    position: relative;
    z-index: 1;
}
.fic-logo {
    flex: 0 0 90pt;
    display: flex;
    align-items: center;
    justify-content: center;
}
.fic-logo img {
    width: 90pt;
    height: 110pt;
    object-fit: contain;
}
.fic-titles {
    flex: 1;
    text-align: center;
    line-height: 1.5;
}
.fic-titles .t1 { font-size: 13pt; text-decoration: underline; }
.fic-titles .t2 { font-size: 13pt; }
.fic-titles .t3 { font-size: 16pt; font-weight: bold; margin-top: 4pt; }
.fic-photo {
    flex: 0 0 90pt;
    width: 90pt;
    height: 110pt;
    border: 1.5pt solid #000;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 9pt;
    color: #999;
    overflow: hidden;
    background: #f5f5f5;
}
.fic-photo img { width: 100%; height: 100%; object-fit: cover; }

/* ── Tabela de campos ── */
.ft {
    align-self: center;
    width: 100%;
    border-collapse: collapse;
    border-spacing: 0;
    margin: 0 auto;
    font-size: 12pt;
    position: relative;
    z-index: 1;
    font-family: Arial, sans-serif;
    table-layout: auto;
}
.ft td {
    border: 0.75pt solid #555;
    padding: 4pt 4pt;
    vertical-align: middle;
    
}
.ft .lbl {
    white-space: nowrap;
    background: #f8f8f8;
    font-weight: normal;
    text-align: left;
}
.ft .val {
    background: #fff;
}

/* ── Tabela pagamento ── */
.ft-pag {
    align-self: center;
    width: 100%;
    border-collapse: collapse;
    border-spacing: 0;
    font-size: 11pt;
    font-family: Arial, sans-serif;
    position: relative;
    z-index: 1;
}
.ft-pag th, .ft-pag td {
    border: 0.75pt solid #555;
    padding: 4pt 2pt;
    text-align: center;
}
.ft-pag th { font-weight: bold; font-size: 10.5pt; }
.ft-pag td.mes { text-align: left; }

/* ── Página 2 (verso) ── */
.doc-page2 {
    background: #fff;
    padding: 10mm 12mm;
    min-height: 0;
    position: relative;
    box-shadow: 0 2px 20px rgba(0,0,0,.12);
    margin-top: 16px;
    font-family: Arial, sans-serif;
    font-size: 11pt;
    max-width: 1050px;
    margin-left: auto;
    margin-right: auto;
}
.sec-title {
    text-align: center;
    font-weight: bold;
    font-size: 11pt;
    margin: 0 0 4pt 0;
    position: relative;
    z-index: 1;
}
.termo {
    margin-top: 8pt;
    font-size: 9pt;
    line-height: 1.4;
    position: relative;
    z-index: 1;
}
.termo p { margin: 2pt 0; }
.sign2 { display: flex; justify-content: space-between; margin-top: 10pt; }
.sign2-col { width: 44%; }
.sign2-line { border-bottom: 1pt solid #000; margin: 3pt 0 2pt 0; }

/* ════ IMPRESSÃO ════ */
@media print {
    @page { size: A4 landscape; margin: 10mm 12mm; }

    body            { background: #fff !important; padding: 0 !important; }
    .doc-toolbar    { display: none !important; }
    .doc-wrapper    { max-width: 100% !important; }
      .fic-header {
        padding: 1mm 0 !important;
    }
    .doc-page, .doc-page2 {
        box-shadow : none !important;
        margin     : 0 !important;
        max-width  : 100% !important;
        padding: 8mm 30mm !important;
    }
    .doc-page  { page-break-after: always; }
    .doc-page2 { page-break-after: auto;   }
}
</style>

<div class="doc-wrapper">

<!-- ══════════════ PÁGINA 1 ══════════════ -->
<div class="doc-page">

<div class="fic-header">
    <div class="fic-logo">
        <?php if ($logo_src): ?>
            <img src="<?= $logo_src ?>" alt="Logo FEPA">
        <?php else: ?>
            <div style="width:90pt;height:110pt;border:1pt solid #aaa;display:flex;align-items:center;justify-content:center;font-size:8pt;color:#aaa">FEPA</div>
        <?php endif; ?>
    </div>
    <div class="fic-titles">
        <div class="t1">CONFEDERAÇÃO NACIONAL DOS PESCADORES – CNP</div>
        <div class="t2">FEDERAÇÃO DOS PESCADORES DO PARÁ – FEPA</div>
        <div class="t3">COLÔNIA DE PESCADORES Z – 35 DE BAGRE-PA</div>
    </div>
    <div class="fic-photo">
        <?php if ($foto_src): ?>
            <img src="<?= $foto_src ?>" alt="Foto">
        <?php else: ?>
            FOTO
        <?php endif; ?>
    </div>
</div>

<!--
    Tabela com 10 colunas (5 pares lbl/val).
    Linha Nome usa colspan="7" no val para cobrir cols 2-8, + lbl Mat + val Mat (cols 9-10).
    Linha Filiação usa colspan="9" no val para cobrir cols 2-10.
-->
<table class="ft" style="margin-bottom:0">
    <colgroup>
        <col style="width:1%"> <!-- col 1: lbl -->
        <col>                   <!-- col 2: val -->
        <col style="width:1%"> <!-- col 3: lbl -->
        <col>                   <!-- col 4: val -->
        <col style="width:1%"> <!-- col 5: lbl -->
        <col>                   <!-- col 6: val -->
        <col style="width:1%"> <!-- col 7: lbl -->
        <col>                   <!-- col 8: val -->
        <col style="width:1%"> <!-- col 9: lbl -->
        <col>                   <!-- col 10: val -->
    </colgroup>
    <tr>
        <td class="lbl">Nome:</td>
        <td class="val" colspan="7"><?= htmlspecialchars(strtoupper($assoc['nome'])) ?></td>
        <td class="lbl">Mat.:</td>
        <td class="val"><?= htmlspecialchars($mat) ?></td>
    </tr>
    <tr>
        <td class="lbl">Filia&ccedil;&atilde;o:</td>
        <td class="val" colspan="9"><?= htmlspecialchars($assoc['filiacao'] ?? '') ?></td>
    </tr>
    <tr>
        <td class="lbl">D. de nasc.</td>
        <td class="val"><?= $assoc['data_nascimento'] ? date('d/m/Y', strtotime($assoc['data_nascimento'])) : '' ?></td>
        <td class="lbl">NATURAL</td>
        <td class="val" colspan="3"><?= htmlspecialchars($assoc['naturalidade'] ?? 'BAGRE') ?></td>
        <td class="lbl">UF:</td>
        <td class="val" colspan="3"><?= htmlspecialchars($assoc['naturalidade_uf'] ?? 'PA') ?></td>
    </tr>
    <tr>
        <td class="lbl">Est. Civil:</td>
        <td class="val"><?= htmlspecialchars($assoc['estado_civil'] ?? '') ?></td>
        <td class="lbl">C&ocirc;njuge:</td>
        <td class="val" colspan="7"><?= htmlspecialchars($assoc['conjuge'] ?? '') ?></td>
    </tr>
    <tr>
        <td class="lbl">RG:</td>
        <td class="val"><?= htmlspecialchars($assoc['rg'] ?? '') ?></td>
        <td class="lbl">EX:</td>
        <td class="val"><?= htmlspecialchars($assoc['orgao_emissor_rg'] ?? '') ?></td>
        <td class="lbl">CPF:</td>
        <td class="val"><?= htmlspecialchars($assoc['cpf'] ?? '') ?></td>
        <td class="lbl">CTPS:</td>
        <td class="val"><?= htmlspecialchars($assoc['ctps'] ?? '') ?></td>
        <td class="lbl">S&eacute;rie:</td>
        <td class="val"><?= htmlspecialchars(strtoupper($assoc['serie_ctps'] ?? '')) ?></td>
    </tr>
    <tr>
        <td class="lbl">T. de Eleitor:</td>
        <td class="val"><?= htmlspecialchars($assoc['titulo_eleitor'] ?? '') ?></td>
        <td class="lbl">Se&ccedil;&atilde;o:</td>
        <td class="val"><?= htmlspecialchars($assoc['secao'] ?? '') ?></td>
        <td class="lbl">Zona:</td>
        <td class="val"><?= htmlspecialchars($assoc['zona'] ?? '') ?></td>
        <td class="lbl">PIS:</td>
        <td class="val" colspan="3"><?= htmlspecialchars($assoc['pis'] ?? '') ?></td>
    </tr>
    <tr>
        <td class="lbl">CEI:</td>
        <td class="val" colspan="3"><?= htmlspecialchars($assoc['cei'] ?? '') ?></td>
        <td class="lbl">NIT:</td>
        <td class="val" colspan="5"><?= htmlspecialchars($assoc['nit'] ?? '') ?></td>
    </tr>
    <tr>
        <td class="lbl">RGP:</td>
        <td class="val"><?= htmlspecialchars($assoc['rgp'] ?? '') ?></td>
        <td class="lbl">REG. CIVIL:</td>
        <td class="val" colspan="7"><?= htmlspecialchars($assoc['registro_civil'] ?? '') ?></td>
    </tr>
    <tr>
        <td class="lbl">Mat. Col&ocirc;nia:</td>
        <td class="val" colspan="3"><?= $assoc['data_matricula_colonia'] ? date('d/m/Y', strtotime($assoc['data_matricula_colonia'])) : '' ?></td>
        <td class="lbl">Apelido:</td>
        <td class="val" colspan="5"><?= htmlspecialchars($assoc['apelido'] ?? '') ?></td>
    </tr>
    <tr>
        <td class="lbl">Endere&ccedil;o:</td>
        <td class="val" colspan="9"><?= htmlspecialchars(trim(
            ($assoc['endereco'] ?? '') .
            ($assoc['numero'] ? ' '.$assoc['numero'] : ' S/N') .
            ($assoc['bairro'] ? ' – '.$assoc['bairro'] : '') .
            ' – ' . ($assoc['cidade'] ?? 'Bagre') . '/' . ($assoc['estado'] ?? 'PA')
        )) ?></td>
    </tr>

    <!-- ── DEPENDENTES logo abaixo, na mesma tabela ── -->
    <tr>
        <td colspan="5" style="font-weight:bold;text-align:center;background:#f8f8f8;padding:2pt 3pt">DEPENDENTES</td>
        <td colspan="5" style="font-weight:bold;text-align:center;background:#f8f8f8;padding:2pt 3pt">DEPENDENTES</td>
    </tr>
    <?php
    $deps = $assoc['dependentes'] ?? [];
    $half = (int) ceil(count($deps) / 2);
    $rows = max(3, $half);
    for ($i = 0; $i < $rows; $i++):
        $e = $deps[$i] ?? null;
        $d = $deps[$i + $half] ?? null;
    ?>
    <tr style="height:18pt">
        <td class="val" colspan="2"><?= htmlspecialchars($e['nome']       ?? '') ?></td>
        <td class="val"            ><?= htmlspecialchars($e['parentesco'] ?? '') ?></td>
        <td class="val" colspan="2"><?= !empty($e['nascimento']) ? date('d/m/Y', strtotime($e['nascimento'])) : '' ?></td>
        <td class="val" colspan="2"><?= htmlspecialchars($d['nome']       ?? '') ?></td>
        <td class="val"            ><?= htmlspecialchars($d['parentesco'] ?? '') ?></td>
        <td class="val" colspan="2"><?= !empty($d['nascimento']) ? date('d/m/Y', strtotime($d['nascimento'])) : '' ?></td>
    </tr>
    <?php endfor; ?>
</table>

</div><!-- /doc-page -->

<!-- ══════════════ PÁGINA 2 (VERSO) ══════════════ -->
<div class="doc-page2">

<p class="sec-title">Controle de Pagamento de Contribui&ccedil;&atilde;o Confederativa</p>

<table class="ft-pag">
    <tr>
        <th style="text-align:left;min-width:55pt">Meses/Ano</th>
        <?php foreach ($anos as $a): ?><th><?= $a ?></th><?php endforeach; ?>
    </tr>
    <?php foreach ($meses_nome as $mes): ?>
    <tr>
        <td class="mes"><?= $mes ?></td>
        <?php foreach ($anos as $a): ?>
        <td><?= htmlspecialchars($assoc['pagamentos'][$a][$mes] ?? '') ?></td>
        <?php endforeach; ?>
    </tr>
    <?php endforeach; ?>
</table>

<div class="termo">
    <p style="text-align:center;font-size:11pt;font-weight:bold;margin-bottom:4pt">Termo Matricula / Filia&ccedil;&atilde;o</p>
    <p>Declaro para todos os fins de direito que ao matricular-me na Col&ocirc;nia de Pescadores Z-35 de Bagre-PA, comprometo-me.</p>
    <p style="margin-left:16pt">Ao cumprimento dos seus estatutos e normais gerais da pesca.</p>
    <p style="text-align:right;margin-top:6pt">DATA:&nbsp;<?php
        $dm = $assoc['data_matricula_colonia'] ?? null;
        if ($dm) { $dt = new DateTime($dm); echo $dt->format('d').' / '.$dt->format('m').' / '.$dt->format('Y'); }
        else echo '____ / ____ / ________';
    ?></p>
    <p>TESTEMUNHAS:</p>
    <div class="sign2">
        <div class="sign2-col">
            <div class="sign2-line"></div>
            <div class="sign2-line" style="margin-top:20pt"></div>
        </div>
        <div class="sign2-col" style="text-align:center">
            <div class="sign2-line"></div>
            <div style="font-size:9pt;margin-top:2pt">Assinatura do Associado</div>
        </div>
    </div>
</div>

</div><!-- /doc-page2 -->
</div><!-- /doc-wrapper -->
</body></html>