<?php
require_once __DIR__ . '/doc_base.php';
registrarDocumentoNoHistorico('Requerimento SDPA', 'SDPA - ' . $assoc['nome'], 'sdpa');
docHead('Requerimento SDPA – ' . $assoc['nome'], $autoprint);
?>
<div class="doc-wrapper">
<?php docToolbar($assoc['id'], 'sdpa'); ?>
<div class="doc-page">

<h1 class="doc-h1">Requerimento de Seguro-Desemprego do Pescador Artesanal</h1>
<h1 class="doc-h1" style="font-size:16pt">SDPA</h1>
<hr class="doc-divider">

<h3 class="doc-h3" style="margin-top:10pt">Requerente <span style="font-weight:normal;font-size:9.5pt">(apresentar documento de identificação com foto):</span></h3>

<table class="field-table" style="margin-top:8pt">
    <tr>
        <td class="fl">Nome do Requerente:</td>
        <td class="fv" colspan="3"><strong><?= htmlspecialchars(strtoupper($assoc['nome'])) ?></strong></td>
    </tr>
    <tr>
        <td class="fl">Data de Nascimento:</td>
        <td class="fv"><?= $assoc['data_nascimento'] ? date('d/m/Y', strtotime($assoc['data_nascimento'])) : '' ?></td>
        <td class="fl" style="padding-left:16pt">CPF:</td>
        <td class="fv"><strong><?= htmlspecialchars($assoc['cpf'] ?? '') ?></strong></td>
    </tr>
    <tr>
        <td class="fl">Nome da mãe:</td>
        <td class="fv" colspan="3"><?= htmlspecialchars(strtoupper($assoc['filiacao'] ?? '')) ?></td>
    </tr>
    <tr>
        <td class="fl">RG:</td>
        <td class="fv"><?= htmlspecialchars($assoc['rg'] ?? '') ?></td>
        <td class="fl" style="padding-left:16pt">PIS:</td>
        <td class="fv"><?= htmlspecialchars($assoc['pis'] ?? '') ?></td>
    </tr>
    <tr>
        <td class="fl">CEI:</td>
        <td class="fv"><?= htmlspecialchars($assoc['cei'] ?? '') ?></td>
        <td></td><td></td>
    </tr>
</table>

<h3 class="doc-h3" style="margin-top:14pt">Endereço:</h3>
<table class="field-table" style="margin-top:6pt">
    <tr>
        <td class="fl">Logradouro:</td>
        <td class="fv"><?= htmlspecialchars(strtoupper($assoc['endereco'] ?? '')) ?></td>
        <td class="fl" style="padding-left:16pt">Nº:</td>
        <td class="fv"><?= htmlspecialchars($assoc['numero'] ?: 'S/N') ?></td>
    </tr>
    <tr>
        <td class="fl">Complemento:</td>
        <td class="fv"><?= htmlspecialchars($assoc['complemento'] ?? '') ?></td>
        <td class="fl" style="padding-left:16pt">CEP:</td>
        <td class="fv"><?= htmlspecialchars($assoc['cep'] ?? '') ?></td>
    </tr>
    <tr>
        <td class="fl">Município:</td>
        <td class="fv"><?= htmlspecialchars($assoc['cidade'] ?? 'Bagre') ?></td>
        <td class="fl" style="padding-left:16pt">UF:</td>
        <td class="fv"><?= htmlspecialchars($assoc['estado'] ?? 'PA') ?></td>
    </tr>
    <tr>
        <td class="fl">Telefone:</td>
        <td class="fv"><?= htmlspecialchars($assoc['telefone'] ?? '') ?></td>
        <td></td><td></td>
    </tr>
</table>

<h3 class="doc-h3" style="margin-top:14pt">Períodos de Defeso e atividade do requerente:</h3>
<table class="field-table" style="margin-top:6pt">
    <tr>
        <td class="fl">Nº da publicação:</td>
        <td class="fv">___________________________</td>
        <td class="fl" style="padding-left:16pt">Data da publicação:</td>
        <td class="fv">____/____/________</td>
    </tr>
    <tr>
        <td class="fl">Área:</td>
        <td class="fv" colspan="3">___________________________</td>
    </tr>
    <tr>
        <td class="fl">1° Período – Início:</td>
        <td class="fv">____/____/________</td>
        <td class="fl" style="padding-left:16pt">Fim:</td>
        <td class="fv">____/____/________</td>
    </tr>
    <tr>
        <td class="fl">2° Período – Início:</td>
        <td class="fv">____/____/________</td>
        <td class="fl" style="padding-left:16pt">Fim:</td>
        <td class="fv">____/____/________</td>
    </tr>
    <tr>
        <td class="fl">Espécies capturadas proibidas:</td>
        <td class="fv" colspan="3">___________________________</td>
    </tr>
</table>

<h3 class="doc-h3" style="margin-top:14pt">Embarcação <span style="font-weight:normal;font-size:9.5pt">(caso embarcado, apresentar documento do barco):</span></h3>
<table class="field-table" style="margin-top:6pt">
    <tr>
        <td class="fl">Nº RGP:</td>
        <td class="fv"><?= htmlspecialchars($assoc['rgp'] ?? '') ?></td>
        <td class="fl" style="padding-left:16pt">UF:</td>
        <td class="fv"><?= htmlspecialchars($assoc['estado'] ?? 'PA') ?></td>
    </tr>
    <tr>
        <td class="fl">Nome embarcação:</td>
        <td class="fv"><?= htmlspecialchars($assoc['nome_embarcacao'] ?? '') ?></td>
        <td class="fl" style="padding-left:16pt">Tipo:</td>
        <td class="fv"><?= htmlspecialchars($assoc['tipo_embarcacao'] ?? '') ?></td>
    </tr>
    <tr>
        <td class="fl">AB:</td>
        <td class="fv">______________</td>
        <td class="fl" style="padding-left:16pt">Nº de Tripulantes:</td>
        <td class="fv">______________</td>
    </tr>
    <tr>
        <td class="fl">CPF do Proprietário:</td>
        <td class="fv" colspan="3">__________________________</td>
    </tr>
</table>

<h3 class="doc-h3" style="margin-top:14pt">Entidade Representativa:</h3>
<table class="field-table" style="margin-top:6pt">
    <tr>
        <td class="fl">Nome:</td>
        <td class="fv"><?= htmlspecialchars(COL_NOME) ?></td>
    </tr>
    <tr>
        <td class="fl">CNPJ:</td>
        <td class="fv"><?= htmlspecialchars(COL_CNPJ) ?></td>
    </tr>
</table>

<div class="sign-area" style="margin-top:20pt">
    <div class="sign-line-wrap">
        <div class="sign-block">
            <div style="font-size:10pt;text-align:center;margin-bottom:28pt">DIGITAL / POLEGAR DIREITO</div>
            <div class="sign-line"></div>
            <div class="sign-label">Assinatura do(a) Requerente</div>
        </div>
        <div class="sign-block">
            <div class="sign-line" style="margin-top:58pt"></div>
            <div class="sign-label">Assinatura do(a) Responsável pela Entidade<br><?= htmlspecialchars(COL_PRESIDENTE) ?></div>
        </div>
    </div>
</div>

</div></div>
</body></html>
