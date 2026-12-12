<?php
require_once __DIR__ . '/doc_base.php';
registrarDocumentoNoHistorico('Carteira de Identificação', 'Carteira - ' . $assoc['nome'], 'carteira');
docHead('Carteira de Identificação – ' . $assoc['nome'], $autoprint);
docToolbar($assoc['id'], 'carteira');
$mat = $assoc['matricula'] ?: str_pad($assoc['id'], 4, '0', STR_PAD_LEFT);

// ════════════════════════════════════════════
//  VARIÁVEIS DE AJUSTE — edite aqui à vontade
// ════════════════════════════════════════════

// Dimensões do cartão (padrão CPF: 97 × 67 mm)
$card_w      = '97mm';
$card_h      = '67mm';
$card_radius = '3.5mm';

// Espaçamentos internos
$pad_body    = '2.5mm 3.5mm';   // padding do corpo principal
$gap_foto    = '3mm';           // espaço entre foto e dados

// Cabeçalho
$header_pad  = '2.5mm 3.5mm';
$logo_size   = '9mm';
$title_size  = '7.5pt';
$subtitle_size = '5.2pt';
$valid_size  = '4.8pt';

// Foto
$foto_w      = '16mm';
$foto_h      = '20mm';

// Tipografia — dados
$name_size   = '10pt';
$label_size  = '6pt';
$data_size   = '5.5pt';
$line_height = '1.5';
$grid_gap    = '1pt 3.5mm';

// Rodapé
$footer_pad  = '1.5mm 3.5mm';
$sign_w      = '30mm';
$president_size = '5.8pt';
$footer_label_size = '4.8pt';

// Cores
$c_primary   = '#278a06';
$c_accent    = '#549005';
$c_text      = '#1a1a1a';
$c_label     = '#555';
$c_light     = '#d2ffd4d1';
$c_border    = '#000000';
$c_bg_foto   = '#f0f4f8';
?>

<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@400;600;700&family=Barlow:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  * {
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
  }
</style>
<div class="doc-wrapper">
<table style="width:<?= $card_w ?>;height:<?= $card_h ?>;border-collapse:collapse;border:none;margin:auto;background:#fff;border-radius:<?= $card_radius ?>;box-shadow:0 2px 14px rgba(0,0,0,0.18);overflow:hidden;font-family:'Barlow',sans-serif;">
<tr><td style="padding:0;vertical-align:top">

  <!-- ── CABEÇALHO ── -->
  <div style="background:linear-gradient(135deg,<?= $c_primary ?> 0%,<?= $c_accent ?> 100%);padding:<?= $header_pad ?>;display:flex;align-items:center;gap:2.5mm;">
    <img src="../web-app-manifest-512x512.png" alt="Logo Colônia"
         style="height:<?= $logo_size ?>;width:<?= $logo_size ?>;object-fit:contain; invert(1);flex-shrink:0">
    <div>
      <div style="font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:<?= $title_size ?>;color:#fff;letter-spacing:0.3pt;line-height:1.2;">COLÔNIA DE PESCADORES Z-35 DE BAGRE</div>
      <div style="font-size:<?= $subtitle_size ?>;color:rgba(255,255,255,0.75);letter-spacing:0.2pt">CNPJ: 02.992.490/0001-85</div>
    </div>
    <div style="margin-left:auto;font-size:<?= $valid_size ?>;color:<?= $c_light ?>;font-weight:600;text-align:right;white-space:nowrap;">VÁLIDO EM TODO<br>TERRITÓRIO NACIONAL</div>
  </div>

  <!-- ── CORPO ── -->
  <div style="padding:<?= $pad_body ?>;display:flex;gap:<?= $gap_foto ?>;align-items:flex-start">

    <!-- FOTO + MATRÍCULA -->
    <div style="flex-shrink:0;text-align:center">
      <?php if (!empty($assoc['foto']) && file_exists(__DIR__.'/../'.$assoc['foto'])): ?>
        <img src="<?= htmlspecialchars('../' . $assoc['foto']) ?>"
             style="width:<?= $foto_w ?>;height:<?= $foto_h ?>;object-fit:cover;border:1.5px solid <?= $c_primary ?>;border-radius:1mm;display:block">
      <?php else: ?>
        <div style="width:<?= $foto_w ?>;height:<?= $foto_h ?>;border:1.5px solid <?= $c_primary ?>;border-radius:1mm;background:<?= $c_bg_foto ?>;display:flex;align-items:center;justify-content:center;font-size:4.5pt;color:#aaa;text-align:center;">FOTO</div>
      <?php endif; ?>
      <div style="margin-top:2pt;font-size:8pt;font-weight:700;color:<?= $c_primary ?>;font-family:'Barlow Condensed',sans-serif;letter-spacing:0.5pt;">
        Nº <?= htmlspecialchars($mat) ?>
      </div>
    </div>

    <!-- DADOS -->
    <div style="flex:1;color:<?= $c_text ?>">
      <div style="font-family:'Barlow Condensed',sans-serif;font-size:<?= $name_size ?>;font-weight:700;color:<?= $c_primary ?>;line-height:1.1;margin-bottom:2pt;letter-spacing:0.2pt;">
        <?= htmlspecialchars(strtoupper($assoc['nome'])) ?>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:<?= $grid_gap ?>;font-size:<?= $data_size ?>;line-height:<?= $line_height ?>;">
        <div><span style="font-size:<?= $label_size ?>;color:<?= $c_label ?>;font-weight:600;display:block;line-height:1">FILIAÇÃO</span><?= htmlspecialchars(strtoupper($assoc['filiacao'] ?? '')) ?></div>
        <div><span style="font-size:<?= $label_size ?>;color:<?= $c_label ?>;font-weight:600;display:block;line-height:1">NASC.</span><?= $assoc['data_nascimento'] ? date('d/m/Y', strtotime($assoc['data_nascimento'])) : '–' ?></div>
        <div><span style="font-size:<?= $label_size ?>;color:<?= $c_label ?>;font-weight:600;display:block;line-height:1">CPF</span><?= htmlspecialchars($assoc['cpf'] ?? '') ?></div>
        <div><span style="font-size:<?= $label_size ?>;color:<?= $c_label ?>;font-weight:600;display:block;line-height:1">RG</span><?= htmlspecialchars($assoc['rg'] ?? '') ?></div>
        <div><span style="font-size:<?= $label_size ?>;color:<?= $c_label ?>;font-weight:600;display:block;line-height:1">PIS</span><?= htmlspecialchars($assoc['pis'] ?? '') ?></div>
        <div><span style="font-size:<?= $label_size ?>;color:<?= $c_label ?>;font-weight:600;display:block;line-height:1">RGP</span><?= htmlspecialchars($assoc['rgp'] ?? '') ?></div>
        <?php if (!empty($assoc['nit'])): ?>
        <div><span style="font-size:<?= $label_size ?>;color:<?= $c_label ?>;font-weight:600;display:block;line-height:1">NIT</span><?= htmlspecialchars($assoc['nit']) ?></div>
        <?php endif; ?>
        <?php if (!empty($assoc['cei'])): ?>
        <div><span style="font-size:<?= $label_size ?>;color:<?= $c_label ?>;font-weight:600;display:block;line-height:1">CEI</span><?= htmlspecialchars($assoc['cei']) ?></div>
        <?php endif; ?>
        <?php if (!empty($assoc['titulo_eleitor'])): ?>
        <div style="grid-column:1/-1">
          <span style="font-size:<?= $label_size ?>;color:<?= $c_label ?>;font-weight:600;display:block;line-height:1">T.E.</span>
          <?= htmlspecialchars($assoc['titulo_eleitor']) ?>
          <?php if ($assoc['zona'] ?? ''): ?> · ZN <?= htmlspecialchars($assoc['zona']) ?><?php endif; ?>
          <?php if ($assoc['secao'] ?? ''): ?> · SC <?= htmlspecialchars($assoc['secao']) ?><?php endif; ?>
        </div>
        <?php endif; ?>
      </div>

      <div style="margin-top:2pt;font-size:<?= $data_size ?>;line-height:1">
        <span style="font-size:<?= $label_size ?>;color:<?= $c_label ?>;font-weight:600;">FILIADO EM: </span>
        <?= $assoc['data_matricula_colonia'] ? date('d/m/Y', strtotime($assoc['data_matricula_colonia'])) : '–' ?>
      </div>
    </div>

  </div>

  <!-- ── RODAPÉ ── -->
  <div style="border-top:0.5px solid <?= $c_border ?>;padding:<?= $footer_pad ?>;display:flex;justify-content:space-between;align-items:flex-end;">
    <div style="text-align:center">
      <div style="width:<?= $sign_w ?>;border-top:0.5px solid #666;margin-bottom:0pt"></div>
      <div style="font-size:<?= $footer_label_size ?>;color:<?= $c_label ?>">Assinatura do(a) Associado(a)</div>
    </div>
    <div style="text-align:center">
      <div style="font-weight:700;color:<?= $c_primary ?>;font-family:'Barlow Condensed',sans-serif;font-size:<?= $president_size ?>;">
        <?= htmlspecialchars(COL_PRESIDENTE) ?>
      </div>
      <div style="font-size:<?= $footer_label_size ?>;color:<?= $c_label ?>">PRESIDENTE</div>
    </div>
  </div>

</td></tr>
</table>
</div>
</body></html>