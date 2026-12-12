<?php
require_once __DIR__ . '/doc_base.php';
registrarDocumentoNoHistorico('Procuração Seguro-Defeso', 'Procuração - ' . $assoc['nome'], 'procuracao');
docHead('Procuração Seguro-Defeso – ' . $assoc['nome'], $autoprint);
?>
<div class="doc-wrapper">
<?php docToolbar($assoc['id'], 'procuracao'); ?>
<div class="doc-page">

<h1 class="doc-h1"><?= htmlspecialchars(COL_NOME) ?></h1>
<hr class="doc-divider">
<h2 class="doc-h2">PROCURAÇÃO PARA REQUERIMENTO DO SEGURO-DESEMPREGO DO<br>
PESCADOR-ARTESANAL — SEGURO-DEFESO (2025/2026)</h2>

<h3 class="doc-h3" style="margin-top:14pt">OUTORGANTE:</h3>
<p class="doc-p" style="padding-left:20pt">
    <strong><?= htmlspecialchars(strtoupper($assoc['nome'])) ?></strong>,
    brasileiro(a), estado civil: <strong><?= htmlspecialchars(strtoupper($assoc['estado_civil'] ?? '')) ?></strong>,
    pescador(a) artesanal, portador(a) do RG nº <strong><?= htmlspecialchars($assoc['rg'] ?? '') ?></strong>,
    devidamente inscrito(a) no CPF nº <strong><?= htmlspecialchars($assoc['cpf'] ?? '') ?></strong>,
    residente e domiciliado(a)
    <strong><?= htmlspecialchars(strtoupper($assoc['endereco'] ?? '')) ?></strong>,
    nº <strong><?= htmlspecialchars($assoc['numero'] ?: 'S/N') ?></strong>,
    <?php if ($assoc['bairro']): ?>bairro: <strong><?= htmlspecialchars(strtoupper($assoc['bairro'])) ?></strong>, <?php endif; ?>
    CEP nº <strong><?= htmlspecialchars($assoc['cep'] ?? '') ?></strong>,
    município: <strong><?= htmlspecialchars(strtoupper($assoc['cidade'] ?? 'BAGRE')) ?></strong>.
</p>

<h3 class="doc-h3" style="margin-top:14pt">OUTORGADO:</h3>
<p class="doc-p" style="padding-left:20pt">
    <strong><?= htmlspecialchars(COL_NOME) ?></strong>, inscrito(a) no CNPJ nº
    <strong><?= htmlspecialchars(COL_CNPJ) ?></strong>,
    representado(a) por seu(sua) presidente
    <strong><?= htmlspecialchars(COL_PRESIDENTE) ?></strong>,
    com endereço profissional em: <strong><?= htmlspecialchars(COL_END) ?></strong>,
    bairro: <strong><?= htmlspecialchars(COL_BAIRRO) ?></strong>,
    CEP nº <strong><?= htmlspecialchars(COL_CEP) ?></strong>,
    município: <strong><?= htmlspecialchars(strtoupper(COL_CIDADE)) ?></strong>.
</p>

<h3 class="doc-h3" style="margin-top:14pt">PODERES:</h3>
<p class="doc-p indent">
    Pelo presente instrumento particular, o(a) outorgante nomeia e constitui seu(sua)
    procurador(a) outorgado(a) acima identificado(a), a quem confere poderes específicos, nos termos
    do art. 28 da Resolução CODEFAT/MTE nº 1.027/2025, para <strong>requerer</strong>, junto ao
    Ministério do Trabalho e Emprego, o benefício de Seguro-Desemprego do Pescador Artesanal —
    Seguro-Defeso — biênio 2025/2026; acompanhar o processo, apresentar documentos, assinar
    declarações, cumprir exigências, prestar informações e praticar todos os atos necessários à
    habilitação do benefício; receber notificações e comunicados em nome do outorgante; interpor
    recurso administrativo, se necessário.
</p>

<p style="text-align:right;font-size:11pt;margin-top:16pt">
    <?= htmlspecialchars(COL_CIDADE) ?>, <?= $data_ext ?>
</p>

<div class="sign-area">
    <div class="sign-line-wrap">
        <div class="sign-block">
            <div style="font-size:10pt;text-align:center;margin-bottom:30pt">POLEGAR DIREITO</div>
            <div class="sign-line"></div>
            <div class="sign-label">OUTORGANTE<br><?= htmlspecialchars($assoc['nome']) ?></div>
        </div>
    </div>
</div>

</div></div>
</body></html>
