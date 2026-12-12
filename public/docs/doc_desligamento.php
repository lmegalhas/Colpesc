<?php
require_once __DIR__ . '/doc_base.php';
registrarDocumentoNoHistorico('Solicitação de Desligamento', 'Desligamento - ' . $assoc['nome'], 'desligamento');
docHead('Solicitação de Desligamento – ' . $assoc['nome'], $autoprint);
?>
<div class="doc-wrapper">
<?php docToolbar($assoc['id'], 'desligamento'); ?>
<div class="doc-page">

<h1 class="doc-h1">SOLICITAÇÃO DE DESLIGAMENTO</h1>
<hr class="doc-divider">

<p class="doc-p indent" style="margin-top:20pt">
    Eu, <strong><?= htmlspecialchars(strtoupper($assoc['nome'])) ?></strong>,
    inscrito no CPF/MF sob o nº <strong><?= htmlspecialchars($assoc['cpf'] ?? '') ?></strong>,
    residente e domiciliado <strong><?= htmlspecialchars(strtoupper($assoc['endereco'] ?? '')) ?></strong>
    nº <strong><?= htmlspecialchars($assoc['numero'] ?: 'S/N') ?></strong>
    <?php if ($assoc['bairro']): ?>Bairro <strong><?= htmlspecialchars(strtoupper($assoc['bairro'])) ?></strong>, <?php endif; ?>
    venho através deste, solicitar o meu desligamento junto ao
    <strong><?= htmlspecialchars(COL_NOME) ?></strong>,
    CNPJ nº <strong><?= htmlspecialchars(COL_CNPJ) ?></strong>
    por motivo pessoal. Desde já estou ciente que deverei, neste ato, quitar todas as obrigações
    financeiras, conforme previsto no estatuto social.
</p>

<p style="text-align:right;font-size:11pt;margin-top:30pt">
    <?= htmlspecialchars(COL_CIDADE) ?>, <?= $data_ext ?>
</p>

<div class="sign-area">
    <div class="sign-line-wrap">
        <div class="sign-block">
            <div class="sign-line"></div>
            <div class="sign-label">Assinatura do(a) Pescador(a) Profissional<br><?= htmlspecialchars($assoc['nome']) ?></div>
        </div>
    </div>
</div>

<p class="witness-title">No caso de requerente analfabeto, é obrigatória a assinatura de duas
testemunhas (anexar documento de identificação com foto e CPF):</p>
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

</div></div>
</body></html>
